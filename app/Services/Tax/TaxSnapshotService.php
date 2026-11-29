<?php

namespace App\Services\Tax;

use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\TaxPeriod;
use App\Models\TaxPeriodItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaxSnapshotService
{
    public function __construct(private readonly TaxAuditLogger $auditLogger) {}

    /**
     * Salin penjualan dan retur ke kertas kerja. Tabel kasir dan jurnal hanya dibaca.
     *
     * @return array{added: int, refreshed: int, conflicts: int, missing: int}
     */
    public function pull(TaxPeriod $period, User $actor): array
    {
        if ($period->isLocked()) {
            throw ValidationException::withMessages([
                'period' => 'Periode sudah terkunci. Buka kembali sebelum menarik data baru.',
            ]);
        }

        return DB::transaction(function () use ($period, $actor): array {
            $documents = $this->documents($period);
            $stats = ['added' => 0, 'refreshed' => 0, 'conflicts' => 0, 'missing' => 0];

            foreach ($documents as $document) {
                $outcome = $this->upsert($period, $document);
                if (isset($stats[$outcome])) {
                    $stats[$outcome]++;
                }
            }

            $stats['missing'] += $this->markMissing($period, $documents);

            $action = $period->pulled_at === null ? 'snapshot_pulled' : 'snapshot_synced';
            $period->forceFill([
                'pulled_at' => now(),
                'pulled_by' => $actor->id,
            ])->save();

            $this->auditLogger->record($period, $actor, $action, $period, null, $stats);

            return $stats;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documents(TaxPeriod $period): array
    {
        $start = Carbon::parse($period->period_start)->startOfDay();
        $end = Carbon::parse($period->period_end)->endOfDay();
        $documents = [];

        $sales = Sale::withoutGlobalScopes()
            ->with(['items', 'customer'])
            ->whereBetween('created_at', [$start, $end])
            ->when($period->branch_id, fn ($query) => $query->where('branch_id', $period->branch_id))
            ->orderBy('id')
            ->get();

        foreach ($sales as $sale) {
            $documents[] = $this->saleDocument($sale);
        }

        $returns = SalesReturn::withoutGlobalScopes()
            ->with('items')
            ->whereDate('return_date', '>=', $start->toDateString())
            ->whereDate('return_date', '<=', $end->toDateString())
            ->when($period->branch_id, fn ($query) => $query->where('branch_id', $period->branch_id))
            ->orderBy('id')
            ->get();

        foreach ($returns as $return) {
            $documents[] = $this->returnDocument($return);
        }

        return $documents;
    }

    /**
     * @return array<string, mixed>
     */
    private function saleDocument(Sale $sale): array
    {
        $discount = TaxFigures::money($sale->discount_amount);
        foreach ($sale->items as $item) {
            $discount = TaxFigures::add($discount, $item->discount_amount);
        }

        $net = TaxFigures::money($sale->total_amount);

        return [
            'branch_id' => (int) $sale->branch_id,
            'source_type' => TaxPeriodItem::SOURCE_SALE,
            'source_id' => (int) $sale->id,
            'line_role' => TaxPeriodItem::ROLE_INCOME,
            'document_number' => (string) $sale->receipt_number,
            'document_date' => $sale->created_at?->toDateString() ?? now()->toDateString(),
            'customer_name' => $sale->customer?->name,
            'description' => 'Penjualan kasir',
            'gross' => TaxFigures::add($net, $discount),
            'discount' => $discount,
            'net' => $net,
            'dpp' => TaxFigures::money($sale->dpp_taxable),
            'tax' => TaxFigures::money($sale->tax_total),
            'exempt' => TaxFigures::money($sale->subtotal_non_tax),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function returnDocument(SalesReturn $return): array
    {
        $dpp = '0.00';
        $tax = '0.00';
        foreach ($return->items as $item) {
            $dpp = TaxFigures::add($dpp, $item->dpp_amount);
            $tax = TaxFigures::add($tax, $item->tax_amount);
        }

        $net = TaxFigures::money($return->total_amount);
        $composed = TaxFigures::add($dpp, $tax);
        $exempt = bccomp($net, $composed, 2) > 0 ? TaxFigures::sub($net, $composed) : '0.00';

        return [
            'branch_id' => (int) $return->branch_id,
            'source_type' => TaxPeriodItem::SOURCE_RETURN,
            'source_id' => (int) $return->id,
            'line_role' => TaxPeriodItem::ROLE_RETURN,
            'document_number' => (string) $return->reference_number,
            'document_date' => $return->return_date?->toDateString() ?? now()->toDateString(),
            'customer_name' => $return->customer_name,
            'description' => $return->reason ?: 'Retur penjualan',
            'gross' => $net,
            'discount' => '0.00',
            'net' => $net,
            'dpp' => $dpp,
            'tax' => $tax,
            'exempt' => $exempt,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function upsert(TaxPeriod $period, array $document): string
    {
        $existing = TaxPeriodItem::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->where('source_type', $document['source_type'])
            ->where('source_id', $document['source_id'])
            ->whereNull('deleted_at')
            ->first();

        if ($existing === null) {
            TaxPeriodItem::query()->create($this->freshAttributes($period, $document));

            return 'added';
        }

        if ($this->isUntouched($existing)) {
            if (! $this->matchesOriginal($existing, $document)) {
                $existing->fill(array_merge(
                    $this->moneyColumns($document, 'original'),
                    $this->moneyColumns($document, 'adjusted'),
                    [
                        'document_number' => $document['document_number'],
                        'document_date' => $document['document_date'],
                        'customer_name' => $document['customer_name'],
                        'description' => $document['description'],
                        'sync_status' => 'synced',
                    ],
                ))->save();

                return 'refreshed';
            }

            return 'unchanged';
        }

        if (! $this->matchesOriginal($existing, $document)) {
            $existing->fill(array_merge($this->moneyColumns($document, 'pending'), [
                'sync_status' => 'conflict',
            ]))->save();

            return 'conflicts';
        }

        return 'unchanged';
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     */
    private function markMissing(TaxPeriod $period, array $documents): int
    {
        $present = [];
        foreach ($documents as $document) {
            $present[$document['source_type'].':'.$document['source_id']] = true;
        }

        $rows = TaxPeriodItem::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->whereIn('source_type', [TaxPeriodItem::SOURCE_SALE, TaxPeriodItem::SOURCE_RETURN])
            ->whereNull('deleted_at')
            ->get();

        $missing = 0;
        foreach ($rows as $row) {
            $key = $row->source_type.':'.$row->source_id;
            if (isset($present[$key])) {
                continue;
            }

            $missing++;
            if ($this->isUntouched($row)) {
                $row->forceFill([
                    'inclusion_status' => TaxPeriodItem::EXCLUDED,
                    'exclusion_reason' => 'Transaksi sudah tidak ada di kasir',
                    'sync_status' => 'missing_source',
                    'is_user_touched' => true,
                ])->save();

                continue;
            }

            if ($row->sync_status !== 'missing_source') {
                $row->forceFill(['sync_status' => 'missing_source'])->save();
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function freshAttributes(TaxPeriod $period, array $document): array
    {
        return array_merge([
            'tax_period_id' => $period->id,
            'branch_id' => $document['branch_id'],
            'source_type' => $document['source_type'],
            'source_id' => $document['source_id'],
            'line_role' => $document['line_role'],
            'document_number' => $document['document_number'],
            'document_date' => $document['document_date'],
            'customer_name' => $document['customer_name'],
            'description' => $document['description'],
            'inclusion_status' => TaxPeriodItem::INCLUDED,
            'is_user_touched' => false,
            'sync_status' => 'synced',
        ], $this->moneyColumns($document, 'original'), $this->moneyColumns($document, 'adjusted'));
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, string>
     */
    private function moneyColumns(array $document, string $prefix): array
    {
        $columns = [];
        foreach (['gross', 'discount', 'net', 'dpp', 'tax', 'exempt'] as $key) {
            $columns[$prefix.'_'.$key] = TaxFigures::money($document[$key]);
        }

        return $columns;
    }

    private function isUntouched(TaxPeriodItem $item): bool
    {
        return ! $item->is_user_touched
            && $item->inclusion_status === TaxPeriodItem::INCLUDED
            && $item->sync_status === 'synced';
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function matchesOriginal(TaxPeriodItem $item, array $document): bool
    {
        return TaxFigures::same($item->original_gross, $document['gross'])
            && TaxFigures::same($item->original_discount, $document['discount'])
            && TaxFigures::same($item->original_net, $document['net'])
            && TaxFigures::same($item->original_dpp, $document['dpp'])
            && TaxFigures::same($item->original_tax, $document['tax'])
            && TaxFigures::same($item->original_exempt, $document['exempt']);
    }
}
