<?php

namespace App\Services\Tax;

use App\Models\Branch;
use App\Models\TaxAdjustment;
use App\Models\TaxPeriod;
use App\Models\TaxPeriodItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaxWorkspaceService
{
    public function __construct(private readonly TaxAuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(TaxPeriod $period, array $data, User $actor): TaxPeriod
    {
        $this->guardUnlocked($period);

        return DB::transaction(function () use ($period, $data, $actor): TaxPeriod {
            $before = $this->settingsSnapshot($period);
            $period->fill([
                'legal_name' => trim((string) $data['legal_name']),
                'scheme' => $data['scheme'],
                'base_mode' => $data['base_mode'],
                'pph_rate' => TaxFigures::rate($data['pph_rate']),
                'ppn_rate' => TaxFigures::rate($data['ppn_rate']),
                'ppn_mode' => $data['ppn_mode'],
            ])->save();

            $this->auditLogger->record($period, $actor, 'settings_updated', $period, $before, $this->settingsSnapshot($period));

            return $period->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(TaxPeriod $period, TaxPeriodItem $item, array $data, User $actor): TaxPeriodItem
    {
        $this->guardUnlocked($period);
        $this->guardItem($period, $item);

        return DB::transaction(function () use ($period, $item, $data, $actor): TaxPeriodItem {
            $before = $this->itemSnapshot($item);
            $item->fill([
                'adjusted_gross' => TaxFigures::money($data['adjusted_gross']),
                'adjusted_discount' => TaxFigures::money($data['adjusted_discount']),
                'adjusted_net' => TaxFigures::money($data['adjusted_net']),
                'adjusted_dpp' => TaxFigures::money($data['adjusted_dpp']),
                'adjusted_tax' => TaxFigures::money($data['adjusted_tax']),
                'adjusted_exempt' => TaxFigures::money($data['adjusted_exempt'] ?? 0),
                'adjustment_reason' => trim((string) $data['reason']),
                'is_user_touched' => true,
            ])->save();

            $this->auditLogger->record($period, $actor, 'item_updated', $item, $before, $this->itemSnapshot($item));

            return $item->refresh();
        });
    }

    /**
     * @param  list<int>  $itemIds
     */
    public function setInclusion(TaxPeriod $period, array $itemIds, string $action, ?string $reason, User $actor): void
    {
        $this->guardUnlocked($period);

        DB::transaction(function () use ($period, $itemIds, $action, $reason, $actor): void {
            $items = $this->itemsForIds($period, $itemIds);
            $included = $action === 'include';

            foreach ($items as $item) {
                $before = [
                    'inclusion_status' => $item->inclusion_status,
                    'exclusion_reason' => $item->exclusion_reason,
                ];
                $item->forceFill([
                    'inclusion_status' => $included ? TaxPeriodItem::INCLUDED : TaxPeriodItem::EXCLUDED,
                    'exclusion_reason' => $included ? null : trim((string) $reason),
                    'is_user_touched' => true,
                ])->save();

                $this->auditLogger->record(
                    $period,
                    $actor,
                    $included ? 'item_included' : 'item_excluded',
                    $item,
                    $before,
                    [
                        'inclusion_status' => $item->inclusion_status,
                        'exclusion_reason' => $item->exclusion_reason,
                    ],
                );
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeManualItem(TaxPeriod $period, array $data, User $actor): TaxPeriodItem
    {
        $this->guardUnlocked($period);
        $branchId = $this->resolveBranchId($period, $data['branch_id'] ?? null);

        return DB::transaction(function () use ($period, $data, $actor, $branchId): TaxPeriodItem {
            $figures = [
                'gross' => TaxFigures::money($data['gross']),
                'discount' => TaxFigures::money($data['discount'] ?? 0),
                'net' => TaxFigures::money($data['net']),
                'dpp' => TaxFigures::money($data['dpp'] ?? 0),
                'tax' => TaxFigures::money($data['tax'] ?? 0),
                'exempt' => TaxFigures::money($data['exempt'] ?? 0),
            ];

            $attributes = [
                'tax_period_id' => $period->id,
                'branch_id' => $branchId,
                'source_type' => TaxPeriodItem::SOURCE_MANUAL,
                'source_id' => null,
                'line_role' => $data['line_role'],
                'document_number' => trim((string) ($data['document_number'] ?? '')) ?: $this->manualNumber($period),
                'document_date' => $data['document_date'],
                'customer_name' => $this->blankToNull($data['customer_name'] ?? null),
                'description' => $this->blankToNull($data['description'] ?? null) ?: 'Catatan manual',
                'inclusion_status' => TaxPeriodItem::INCLUDED,
                'adjustment_reason' => trim((string) $data['reason']),
                'is_user_touched' => true,
                'sync_status' => 'synced',
            ];

            foreach (['gross', 'discount', 'net', 'dpp', 'tax', 'exempt'] as $key) {
                $attributes['original_'.$key] = $figures[$key];
                $attributes['adjusted_'.$key] = $figures[$key];
            }

            $item = TaxPeriodItem::query()->create($attributes);
            $this->auditLogger->record($period, $actor, 'manual_item_created', $item, null, $this->itemSnapshot($item));

            return $item;
        });
    }

    public function deleteManualItem(TaxPeriod $period, TaxPeriodItem $item, User $actor): void
    {
        $this->guardUnlocked($period);
        $this->guardItem($period, $item);

        if (! $item->isManual()) {
            throw ValidationException::withMessages([
                'item' => 'Baris dari kasir tidak bisa dihapus. Gunakan Kecualikan agar nilainya nol, lalu masukkan lagi bila diperlukan.',
            ]);
        }

        DB::transaction(function () use ($period, $item, $actor): void {
            $before = $this->itemSnapshot($item);
            $item->delete();
            $this->auditLogger->record($period, $actor, 'manual_item_deleted', $item, $before, ['deleted_at' => now()->toDateTimeString()]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeAdjustment(TaxPeriod $period, array $data, User $actor): TaxAdjustment
    {
        $this->guardUnlocked($period);
        $branchId = $this->resolveBranchId($period, $data['branch_id'] ?? null, allowConsolidatedWithoutBranch: true);

        return DB::transaction(function () use ($period, $data, $actor, $branchId): TaxAdjustment {
            $adjustment = TaxAdjustment::query()->create([
                'tax_period_id' => $period->id,
                'branch_id' => $branchId,
                'direction' => $data['direction'],
                'amount' => TaxFigures::money($data['amount']),
                'effect' => $data['effect'],
                'reason' => trim((string) $data['reason']),
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->record($period, $actor, 'adjustment_created', $adjustment, null, $adjustment->only([
                'direction', 'amount', 'effect', 'reason',
            ]));

            return $adjustment;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAdjustment(TaxPeriod $period, TaxAdjustment $adjustment, array $data, User $actor): TaxAdjustment
    {
        $this->guardUnlocked($period);
        $this->guardAdjustment($period, $adjustment);

        return DB::transaction(function () use ($period, $adjustment, $data, $actor): TaxAdjustment {
            $before = $adjustment->only(['direction', 'amount', 'effect', 'reason']);
            $adjustment->fill([
                'direction' => $data['direction'],
                'amount' => TaxFigures::money($data['amount']),
                'effect' => $data['effect'],
                'reason' => trim((string) $data['reason']),
            ])->save();

            $this->auditLogger->record(
                $period,
                $actor,
                'adjustment_updated',
                $adjustment,
                $before,
                $adjustment->only(['direction', 'amount', 'effect', 'reason']),
            );

            return $adjustment->refresh();
        });
    }

    public function deleteAdjustment(TaxPeriod $period, TaxAdjustment $adjustment, User $actor): void
    {
        $this->guardUnlocked($period);
        $this->guardAdjustment($period, $adjustment);

        DB::transaction(function () use ($period, $adjustment, $actor): void {
            $before = $adjustment->only(['direction', 'amount', 'effect', 'reason']);
            $adjustment->delete();
            $this->auditLogger->record($period, $actor, 'adjustment_deleted', $adjustment, $before, ['deleted_at' => now()->toDateTimeString()]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStatus(TaxPeriod $period, array $data, User $actor): TaxPeriod
    {
        return DB::transaction(function () use ($period, $data, $actor): TaxPeriod {
            $before = $period->only(['status', 'payment_reference', 'payment_note', 'reported_note']);
            $status = (string) $data['status'];
            $period->fill([
                'status' => $status,
                'payment_reference' => $this->blankToNull($data['payment_reference'] ?? null),
                'payment_note' => $this->blankToNull($data['payment_note'] ?? null),
                'reported_note' => $this->blankToNull($data['reported_note'] ?? null),
            ]);

            if ($status === 'paid' && $period->paid_at === null) {
                $period->paid_at = now();
            }
            if ($status === 'reported' && $period->reported_at === null) {
                $period->reported_at = now();
            }

            $period->save();
            $this->auditLogger->record(
                $period,
                $actor,
                'status_updated',
                $period,
                $before,
                $period->only(['status', 'payment_reference', 'payment_note', 'reported_note']),
            );

            return $period->refresh();
        });
    }

    public function lock(TaxPeriod $period, User $actor): TaxPeriod
    {
        if ($period->isLocked()) {
            throw ValidationException::withMessages([
                'period' => 'Periode ini sudah terkunci.',
            ]);
        }

        return DB::transaction(function () use ($period, $actor): TaxPeriod {
            $period->forceFill([
                'locked_at' => now(),
                'locked_by' => $actor->id,
            ])->save();
            $this->auditLogger->record($period, $actor, 'period_locked', $period, ['locked_at' => null], [
                'locked_at' => $period->locked_at?->toDateTimeString(),
            ]);

            return $period->refresh();
        });
    }

    public function reopen(TaxPeriod $period, User $actor): TaxPeriod
    {
        $this->guardReopen($period, $actor);

        if (! $period->isLocked()) {
            throw ValidationException::withMessages([
                'period' => 'Periode ini belum terkunci.',
            ]);
        }

        return DB::transaction(function () use ($period, $actor): TaxPeriod {
            $before = $period->locked_at?->toDateTimeString();
            $period->forceFill([
                'locked_at' => null,
                'locked_by' => null,
            ])->save();
            $this->auditLogger->record($period, $actor, 'period_reopened', $period, ['locked_at' => $before], ['locked_at' => null]);

            return $period->refresh();
        });
    }

    public function resolveConflict(TaxPeriod $period, TaxPeriodItem $item, string $decision, User $actor): void
    {
        $this->guardUnlocked($period);
        $this->guardItem($period, $item);

        if ($item->sync_status === 'synced') {
            throw ValidationException::withMessages([
                'item' => 'Baris ini tidak memiliki selisih dengan kasir.',
            ]);
        }

        DB::transaction(function () use ($period, $item, $decision, $actor): void {
            $before = $this->itemSnapshot($item);

            if ($decision === 'accept') {
                if ($item->pending_net === null) {
                    throw ValidationException::withMessages([
                        'item' => 'Angka kasir yang baru tidak tersedia untuk baris ini.',
                    ]);
                }

                foreach (['gross', 'discount', 'net', 'dpp', 'tax', 'exempt'] as $key) {
                    $value = TaxFigures::money($item->getAttribute('pending_'.$key));
                    $item->setAttribute('original_'.$key, $value);
                    $item->setAttribute('adjusted_'.$key, $value);
                    $item->setAttribute('pending_'.$key, null);
                }
                $item->is_user_touched = false;
            } else {
                foreach (['gross', 'discount', 'net', 'dpp', 'tax', 'exempt'] as $key) {
                    $item->setAttribute('pending_'.$key, null);
                }
            }

            $item->sync_status = 'synced';
            $item->save();
            $this->auditLogger->record($period, $actor, $decision === 'accept' ? 'conflict_accepted' : 'conflict_kept', $item, $before, $this->itemSnapshot($item));
        });
    }

    private function guardUnlocked(TaxPeriod $period): void
    {
        if ($period->isLocked()) {
            throw ValidationException::withMessages([
                'period' => 'Periode sudah terkunci. Buka kembali sebelum mengubah angka.',
            ]);
        }
    }

    private function guardReopen(TaxPeriod $period, User $actor): void
    {
        if ($actor->isMaster()) {
            return;
        }

        if ($actor->isBranchAdmin() && $period->branch_id !== null && (int) $period->branch_id === (int) $actor->branch_id) {
            return;
        }

        throw ValidationException::withMessages([
            'period' => 'Anda tidak berwenang membuka kembali periode ini.',
        ]);
    }

    private function guardItem(TaxPeriod $period, TaxPeriodItem $item): void
    {
        if ((int) $item->tax_period_id !== (int) $period->id || $item->trashed()) {
            throw ValidationException::withMessages([
                'item' => 'Baris kertas kerja tidak ditemukan.',
            ]);
        }
    }

    private function guardAdjustment(TaxPeriod $period, TaxAdjustment $adjustment): void
    {
        if ((int) $adjustment->tax_period_id !== (int) $period->id || $adjustment->trashed()) {
            throw ValidationException::withMessages([
                'adjustment' => 'Penyesuaian tidak ditemukan.',
            ]);
        }
    }

    /**
     * @param  list<int>  $itemIds
     * @return \Illuminate\Support\Collection<int, TaxPeriodItem>
     */
    private function itemsForIds(TaxPeriod $period, array $itemIds): \Illuminate\Support\Collection
    {
        $ids = array_values(array_unique(array_map('intval', $itemIds)));
        $items = TaxPeriodItem::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->when($period->branch_id, fn ($query) => $query->where('branch_id', $period->branch_id))
            ->get();

        if ($items->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'item_ids' => 'Ada baris yang tidak termasuk kertas kerja ini.',
            ]);
        }

        return $items;
    }

    private function resolveBranchId(TaxPeriod $period, mixed $requested, bool $allowConsolidatedWithoutBranch = false): ?int
    {
        if ($period->branch_id !== null) {
            return (int) $period->branch_id;
        }

        if ($requested === null || $requested === '') {
            if ($allowConsolidatedWithoutBranch) {
                return null;
            }

            throw ValidationException::withMessages([
                'branch_id' => 'Pilih cabang untuk catatan pada kertas kerja gabungan.',
            ]);
        }

        $branchId = (int) $requested;
        if (! Branch::query()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => 'Cabang tidak ditemukan.',
            ]);
        }

        return $branchId;
    }

    private function manualNumber(TaxPeriod $period): string
    {
        return 'MANUAL-'.$period->id.'-'.now()->format('YmdHis');
    }

    private function blankToNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsSnapshot(TaxPeriod $period): array
    {
        return $period->only(['legal_name', 'scheme', 'base_mode', 'pph_rate', 'ppn_rate', 'ppn_mode']);
    }

    /**
     * @return array<string, mixed>
     */
    private function itemSnapshot(TaxPeriodItem $item): array
    {
        return $item->only([
            'adjusted_gross',
            'adjusted_discount',
            'adjusted_net',
            'adjusted_dpp',
            'adjusted_tax',
            'adjusted_exempt',
            'original_net',
            'original_dpp',
            'original_tax',
            'inclusion_status',
            'adjustment_reason',
            'sync_status',
        ]);
    }
}
