<?php

namespace App\Services\Tax;

use App\Models\TaxPeriod;

class TaxExportService
{
    public function __construct(private readonly TaxCalculationService $calculator) {}

    /**
     * @return array{
     *     meta: list<array{0: string, 1: string}>,
     *     summary: list<array{0: string, 1: string}>,
     *     lines: list<list<string>>,
     *     adjustments: list<list<string>>
     * }
     */
    public function document(TaxPeriod $period): array
    {
        $period->loadMissing('branch');
        $summary = $this->calculator->summarize($period);
        $items = $this->calculator->items($period);
        $adjustments = $this->calculator->adjustments($period);

        $meta = [
            ['Badan usaha', $period->legal_name],
            ['Cakupan', $period->scopeLabel()],
            ['Periode', $period->period_start->format('d/m/Y').' – '.$period->period_end->format('d/m/Y')],
            ['Skema', $period->schemeLabel()],
            ['Dasar hitungan', $period->baseLabel()],
            ['Tarif PPh', TaxFigures::percentLabel($period->pph_rate)],
            ['Mode PPN', $period->ppnModeLabel()],
            ['Tarif PPN', TaxFigures::percentLabel($period->ppn_rate)],
            ['Status', $period->statusLabel().($period->isLocked() ? ' (terkunci)' : '')],
            ['NTPN', (string) ($period->payment_reference ?? '')],
        ];

        $summaryRows = [
            ['Omzet kotor', $summary['omzet_kotor']],
            ['Potongan', $summary['potongan']],
            ['Retur', $summary['retur']],
            ['Penjualan POS tertarik', $summary['penjualan_tertarik']],
            ['Pengecualian', $summary['pengecualian']],
            ['Penyesuaian omzet', $summary['penyesuaian_omzet']],
            ['Omzet bersih', $summary['omzet_bersih']],
            ['DPP efektif', $summary['dpp_efektif']],
            ['PPN', $summary['ppn']],
            ['Dasar pajak', $summary['dasar']],
            ['Estimasi pajak terutang', $summary['estimasi_pph']],
        ];

        $lines = [[
            'Tanggal', 'Nomor', 'Jenis', 'Peran', 'Kotor', 'Potongan', 'Bersih', 'DPP', 'PPN', 'Status', 'Catatan',
        ]];
        foreach ($items as $item) {
            $lines[] = [
                $item->document_date->format('Y-m-d'),
                $item->document_number,
                $item->sourceLabel(),
                $item->isReturn() ? 'Retur' : 'Penjualan',
                $item->adjusted_gross,
                $item->adjusted_discount,
                $item->adjusted_net,
                $item->adjusted_dpp,
                $item->adjusted_tax,
                $item->isIncluded() ? 'Masuk' : 'Dikecualikan',
                (string) ($item->adjustment_reason ?: $item->exclusion_reason ?: $item->description),
            ];
        }

        $adjustmentRows = [['Arah', 'Jumlah', 'Dampak', 'Alasan']];
        foreach ($adjustments as $adjustment) {
            $adjustmentRows[] = [
                $adjustment->direction === 'decrease' ? 'Pengurang' : 'Penambah',
                $adjustment->amount,
                $adjustment->effectLabel(),
                $adjustment->reason,
            ];
        }

        return [
            'meta' => $meta,
            'summary' => $summaryRows,
            'lines' => $lines,
            'adjustments' => $adjustmentRows,
            'money' => $summary,
        ];
    }
}
