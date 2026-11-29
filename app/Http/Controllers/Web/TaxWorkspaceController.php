<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tax\ResolveTaxItemRequest;
use App\Http\Requests\Tax\StoreTaxAdjustmentRequest;
use App\Http\Requests\Tax\StoreTaxManualItemRequest;
use App\Http\Requests\Tax\StoreTaxPeriodRequest;
use App\Http\Requests\Tax\UpdateTaxAdjustmentRequest;
use App\Http\Requests\Tax\UpdateTaxInclusionRequest;
use App\Http\Requests\Tax\UpdateTaxPeriodItemRequest;
use App\Http\Requests\Tax\UpdateTaxPeriodStatusRequest;
use App\Http\Requests\Tax\UpdateTaxSettingsRequest;
use App\Models\Branch;
use App\Models\TaxAdjustment;
use App\Models\TaxPeriod;
use App\Models\TaxPeriodItem;
use App\Models\User;
use App\Services\Tax\TaxCalculationService;
use App\Services\Tax\TaxExportService;
use App\Services\Tax\TaxFigures;
use App\Services\Tax\TaxSnapshotService;
use App\Services\Tax\TaxWorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxWorkspaceController extends Controller
{
    public function __construct(
        private readonly TaxSnapshotService $snapshots,
        private readonly TaxCalculationService $calculator,
        private readonly TaxWorkspaceService $workspace,
        private readonly TaxExportService $exports,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->actor($request);
        $branches = $this->branchesFor($user);

        $periods = TaxPeriod::query()
            ->with('branch')
            ->when($user->isMaster() && $request->filled('branch_id'), function ($query) use ($request): void {
                $branchId = (int) $request->input('branch_id');
                $query->where('scope_key', TaxPeriod::scopeKeyFor($branchId));
            })
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('backoffice.tax.index', [
            'periods' => $periods,
            'branches' => $branches,
            'isMaster' => $user->isMaster(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $this->actor($request);

        return view('backoffice.tax.create', [
            'branches' => $this->branchesFor($user),
            'isMaster' => $user->isMaster(),
        ]);
    }

    public function store(StoreTaxPeriodRequest $request): RedirectResponse
    {
        $user = $this->actor($request);
        $branchId = $user->isMaster()
            ? ($request->filled('branch_id') ? (int) $request->input('branch_id') : null)
            : (int) $user->branch_id;

        [$start, $end] = $this->range($request);
        $scopeKey = TaxPeriod::scopeKeyFor($branchId);
        $existing = TaxPeriod::withoutGlobalScopes()
            ->where('scope_key', $scopeKey)
            ->whereDate('period_start', $start)
            ->whereDate('period_end', $end)
            ->first();

        if ($existing !== null) {
            $this->authorizePeriod($user, $existing);

            return redirect()
                ->route('backoffice.tax.show', $existing)
                ->with('success', 'Kertas kerja untuk periode ini sudah ada.');
        }

        $branch = $branchId !== null ? Branch::query()->find($branchId) : null;
        $scheme = (string) $request->input('scheme');
        $defaults = $this->schemeDefaults($scheme, $branch);

        $period = TaxPeriod::query()->create([
            'legal_name' => TaxPeriod::LEGAL_NAME,
            'branch_id' => $branchId,
            'scope_key' => $scopeKey,
            'period_start' => $start,
            'period_end' => $end,
            'scheme' => $scheme,
            'base_mode' => $request->input('base_mode', $defaults['base_mode']),
            'pph_rate' => TaxFigures::rate($request->input('pph_rate', $defaults['pph_rate'])),
            'ppn_rate' => TaxFigures::rate($request->input('ppn_rate', $defaults['ppn_rate'])),
            'ppn_mode' => $request->input('ppn_mode', $defaults['ppn_mode']),
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        $stats = $this->snapshots->pull($period, $user);

        return redirect()
            ->route('backoffice.tax.show', $period)
            ->with('success', 'Kertas kerja pajak CV. Maju Bersama siap. '.$stats['added'].' baris ditarik dari kasir.');
    }

    public function show(Request $request, TaxPeriod $taxPeriod): View
    {
        $user = $this->actor($request);
        $this->authorizePeriod($user, $taxPeriod);
        $taxPeriod->load('branch');

        $summary = $this->calculator->summarize($taxPeriod);
        $items = $this->visibleItems($request, $taxPeriod);
        $adjustments = $this->calculator->adjustments($taxPeriod);

        return view('backoffice.tax.show', [
            'period' => $taxPeriod,
            'summary' => $summary,
            'items' => $items,
            'adjustments' => $adjustments,
            'branches' => $this->branchesFor($user),
            'isMaster' => $user->isMaster(),
            'viewMode' => $request->input('view') === 'daily' ? 'daily' : 'lines',
        ]);
    }

    public function updateSettings(UpdateTaxSettingsRequest $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->updateSettings($taxPeriod, $request->validated(), $request->user());

        return redirect()
            ->route('backoffice.tax.show', $taxPeriod)
            ->with('success', 'Tarif dan skema diperbarui. Estimasi pajak sudah dihitung ulang.');
    }

    public function sync(Request $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $stats = $this->snapshots->pull($taxPeriod, $request->user());

        return redirect()
            ->route('backoffice.tax.show', $taxPeriod)
            ->with('success', 'Sinkron selesai. Baru: '.$stats['added'].', diperbarui: '.$stats['refreshed'].', perlu keputusan: '.$stats['conflicts'].'.');
    }

    public function updateItem(UpdateTaxPeriodItemRequest $request, TaxPeriod $taxPeriod, int $item): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->updateItem($taxPeriod, $this->findItem($taxPeriod, $item), $request->validated(), $request->user());

        return back()->with('success', 'Nilai baris diperbarui. Angka kasir asli tidak berubah.');
    }

    public function updateInclusion(UpdateTaxInclusionRequest $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->setInclusion(
            $taxPeriod,
            $request->validated('item_ids'),
            (string) $request->validated('action'),
            $request->validated('reason'),
            $request->user(),
        );

        $message = $request->input('action') === 'exclude'
            ? 'Baris dikecualikan dari hitungan pajak.'
            : 'Baris dimasukkan kembali ke hitungan pajak.';

        return back()->with('success', $message);
    }

    public function storeManualItem(StoreTaxManualItemRequest $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->storeManualItem($taxPeriod, $request->validated(), $request->user());

        return redirect()
            ->route('backoffice.tax.show', $taxPeriod)
            ->with('success', 'Catatan manual ditambahkan ke kertas kerja.');
    }

    public function destroyItem(Request $request, TaxPeriod $taxPeriod, int $item): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->deleteManualItem($taxPeriod, $this->findItem($taxPeriod, $item), $request->user());

        return back()->with('success', 'Catatan manual dihapus dari kertas kerja.');
    }

    public function storeAdjustment(StoreTaxAdjustmentRequest $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->storeAdjustment($taxPeriod, $request->validated(), $request->user());

        return redirect()
            ->route('backoffice.tax.show', $taxPeriod)
            ->with('success', 'Penyesuaian ditambahkan.');
    }

    public function updateAdjustment(UpdateTaxAdjustmentRequest $request, TaxPeriod $taxPeriod, int $adjustment): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->updateAdjustment($taxPeriod, $this->findAdjustment($taxPeriod, $adjustment), $request->validated(), $request->user());

        return back()->with('success', 'Penyesuaian diperbarui.');
    }

    public function destroyAdjustment(Request $request, TaxPeriod $taxPeriod, int $adjustment): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->deleteAdjustment($taxPeriod, $this->findAdjustment($taxPeriod, $adjustment), $request->user());

        return back()->with('success', 'Penyesuaian dihapus dari kertas kerja.');
    }

    public function updateStatus(UpdateTaxPeriodStatusRequest $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->updateStatus($taxPeriod, $request->validated(), $request->user());

        return back()->with('success', 'Status periode diperbarui.');
    }

    public function lock(Request $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->lock($taxPeriod, $request->user());

        return back()->with('success', 'Periode dikunci. Angka kertas kerja tidak bisa diubah sampai dibuka kembali.');
    }

    public function reopen(Request $request, TaxPeriod $taxPeriod): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->reopen($taxPeriod, $request->user());

        return back()->with('success', 'Periode dibuka kembali. Anda bisa menyesuaikan angka.');
    }

    public function resolveItem(ResolveTaxItemRequest $request, TaxPeriod $taxPeriod, int $item): RedirectResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $this->workspace->resolveConflict($taxPeriod, $this->findItem($taxPeriod, $item), (string) $request->validated('decision'), $request->user());

        return back()->with('success', $request->input('decision') === 'accept'
            ? 'Angka kasir yang baru dipakai di kertas kerja.'
            : 'Suntingan Anda dipertahankan.');
    }

    public function export(Request $request, TaxPeriod $taxPeriod): StreamedResponse
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $document = $this->exports->document($taxPeriod);
        $filename = 'kertas-kerja-pajak-'.$taxPeriod->period_start->format('Ymd').'-'.$taxPeriod->period_end->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($document): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            foreach ($document['meta'] as $row) {
                fputcsv($output, $row);
            }
            fputcsv($output, []);
            fputcsv($output, ['Ringkasan']);
            foreach ($document['summary'] as $row) {
                fputcsv($output, $row);
            }
            fputcsv($output, []);
            foreach ($document['lines'] as $row) {
                fputcsv($output, $row);
            }
            fputcsv($output, []);
            fputcsv($output, ['Penyesuaian manual']);
            foreach ($document['adjustments'] as $row) {
                fputcsv($output, $row);
            }
            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function print(Request $request, TaxPeriod $taxPeriod): View
    {
        $this->authorizePeriod($this->actor($request), $taxPeriod);
        $taxPeriod->load('branch');

        return view('backoffice.tax.print', [
            'period' => $taxPeriod,
            'document' => $this->exports->document($taxPeriod),
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if ($user === null || $user->isCashier()) {
            abort(403);
        }

        return $user;
    }

    private function authorizePeriod(User $user, TaxPeriod $period): void
    {
        if ($user->isMaster()) {
            return;
        }

        if ($period->branch_id !== null && (int) $period->branch_id === (int) $user->branch_id) {
            return;
        }

        abort(403);
    }

    /**
     * @return \Illuminate\Support\Collection<int, Branch>
     */
    private function branchesFor(User $user)
    {
        if ($user->isMaster()) {
            return Branch::query()->orderBy('name')->get();
        }

        return Branch::query()->whereKey($user->branch_id)->get();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(StoreTaxPeriodRequest $request): array
    {
        if ($request->input('period_mode') === 'custom') {
            return [
                Carbon::parse($request->input('start_date'))->toDateString(),
                Carbon::parse($request->input('end_date'))->toDateString(),
            ];
        }

        $start = Carbon::create((int) $request->input('year'), (int) $request->input('month'), 1);

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }

    /**
     * @return array{base_mode: string, pph_rate: string, ppn_rate: string, ppn_mode: string}
     */
    private function schemeDefaults(string $scheme, ?Branch $branch): array
    {
        $branchRate = TaxFigures::rate($branch?->tax_rate ?? '11');

        return match ($scheme) {
            TaxPeriod::SCHEME_BOOKS => [
                'base_mode' => TaxPeriod::BASE_DPP,
                'pph_rate' => '0.0000',
                'ppn_rate' => $branchRate,
                'ppn_mode' => TaxPeriod::PPN_STORED,
            ],
            TaxPeriod::SCHEME_CUSTOM => [
                'base_mode' => TaxPeriod::BASE_TURNOVER,
                'pph_rate' => '0.0000',
                'ppn_rate' => '0.0000',
                'ppn_mode' => TaxPeriod::PPN_NONE,
            ],
            default => [
                'base_mode' => TaxPeriod::BASE_TURNOVER,
                'pph_rate' => '0.5000',
                'ppn_rate' => '0.0000',
                'ppn_mode' => TaxPeriod::PPN_NONE,
            ],
        };
    }

    /**
     * @return \Illuminate\Support\Collection<int, TaxPeriodItem>
     */
    private function visibleItems(Request $request, TaxPeriod $period)
    {
        $items = $this->calculator->items($period);

        if ($request->filled('q')) {
            $needle = mb_strtolower((string) $request->input('q'));
            $items = $items->filter(function (TaxPeriodItem $item) use ($needle): bool {
                $haystack = mb_strtolower($item->document_number.' '.(string) $item->customer_name.' '.(string) $item->description);

                return str_contains($haystack, $needle);
            })->values();
        }

        if (in_array($request->input('inclusion'), [TaxPeriodItem::INCLUDED, TaxPeriodItem::EXCLUDED], true)) {
            $items = $items->where('inclusion_status', $request->input('inclusion'))->values();
        }

        if ($request->input('kind') === 'manual') {
            $items = $items->where('source_type', TaxPeriodItem::SOURCE_MANUAL)->values();
        } elseif ($request->input('kind') === 'pos') {
            $items = $items->whereIn('source_type', [TaxPeriodItem::SOURCE_SALE, TaxPeriodItem::SOURCE_RETURN])->values();
        }

        return $items;
    }

    private function findItem(TaxPeriod $period, int $itemId): TaxPeriodItem
    {
        $item = TaxPeriodItem::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->whereKey($itemId)
            ->when($period->branch_id, fn ($query) => $query->where('branch_id', $period->branch_id))
            ->first();

        if ($item === null) {
            abort(404);
        }

        return $item;
    }

    private function findAdjustment(TaxPeriod $period, int $adjustmentId): TaxAdjustment
    {
        $adjustment = TaxAdjustment::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->whereKey($adjustmentId)
            ->when($period->branch_id, fn ($query) => $query->where('branch_id', $period->branch_id))
            ->first();

        if ($adjustment === null) {
            abort(404);
        }

        return $adjustment;
    }
}
