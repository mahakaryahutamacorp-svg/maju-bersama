<?php

namespace App\Services\Tax;

use App\Models\TaxAdjustment;
use App\Models\TaxPeriod;
use App\Models\TaxPeriodItem;
use Illuminate\Support\Collection;

class TaxCalculationService
{
    /**
     * Angka dihitung dari salinan kertas kerja. Nilai bersih baris yang masuk
     * menjadi omzet. DPP dan PPN memakai kolomnya sendiri, tanpa saling menimpa.
     *
     * @return array<string, string>
     */
    public function summarize(TaxPeriod $period): array
    {
        $items = $this->items($period);
        $adjustments = $this->adjustments($period);

        $omzetKotor = '0.00';
        $potongan = '0.00';
        $retur = '0.00';
        $penjualan = '0.00';
        $pengecualian = '0.00';
        $omzetBersih = '0.00';
        $dpp = '0.00';
        $ppnTercatat = '0.00';

        foreach ($items as $item) {
            if (! $item->isIncluded()) {
                $pengecualian = TaxFigures::add($pengecualian, $item->original_net);

                continue;
            }

            if ($item->isReturn()) {
                $retur = TaxFigures::add($retur, $item->adjusted_net);
                $omzetBersih = TaxFigures::sub($omzetBersih, $item->adjusted_net);
                $dpp = TaxFigures::sub($dpp, $item->adjusted_dpp);
                $ppnTercatat = TaxFigures::sub($ppnTercatat, $item->adjusted_tax);

                continue;
            }

            $omzetKotor = TaxFigures::add($omzetKotor, $item->adjusted_gross);
            $potongan = TaxFigures::add($potongan, $item->adjusted_discount);
            $omzetBersih = TaxFigures::add($omzetBersih, $item->adjusted_net);
            $dpp = TaxFigures::add($dpp, $item->adjusted_dpp);
            $ppnTercatat = TaxFigures::add($ppnTercatat, $item->adjusted_tax);

            if ($item->source_type === TaxPeriodItem::SOURCE_SALE) {
                $penjualan = TaxFigures::add($penjualan, $item->adjusted_net);
            }
        }

        $penyesuaianOmzet = '0.00';
        $penyesuaianDpp = '0.00';
        $penyesuaianPpn = '0.00';

        foreach ($adjustments as $adjustment) {
            $signed = $this->signed($adjustment);
            if ($adjustment->effect === TaxAdjustment::EFFECT_DPP) {
                $penyesuaianDpp = TaxFigures::add($penyesuaianDpp, $signed);
            } elseif ($adjustment->effect === TaxAdjustment::EFFECT_PPN) {
                $penyesuaianPpn = TaxFigures::add($penyesuaianPpn, $signed);
            } else {
                $penyesuaianOmzet = TaxFigures::add($penyesuaianOmzet, $signed);
            }
        }

        $omzetBersih = TaxFigures::add($omzetBersih, $penyesuaianOmzet);
        $dpp = TaxFigures::add($dpp, $penyesuaianDpp);

        $ppn = '0.00';
        if ($period->ppn_mode === TaxPeriod::PPN_STORED) {
            $ppn = TaxFigures::add($ppnTercatat, $penyesuaianPpn);
        } elseif ($period->ppn_mode === TaxPeriod::PPN_RECALCULATED) {
            $ppn = TaxFigures::add(TaxFigures::percentOf($dpp, $period->ppn_rate), $penyesuaianPpn);
        }

        $dasar = $period->base_mode === TaxPeriod::BASE_DPP ? $dpp : $omzetBersih;

        return [
            'omzet_kotor' => $omzetKotor,
            'potongan' => $potongan,
            'retur' => $retur,
            'penjualan_tertarik' => $penjualan,
            'pengecualian' => $pengecualian,
            'penyesuaian_omzet' => $penyesuaianOmzet,
            'penyesuaian_dpp' => $penyesuaianDpp,
            'penyesuaian_ppn' => $penyesuaianPpn,
            'omzet_bersih' => $omzetBersih,
            'dpp_efektif' => $dpp,
            'ppn' => $ppn,
            'dasar' => $dasar,
            'estimasi_pph' => TaxFigures::percentOf($dasar, $period->pph_rate),
        ];
    }

    /**
     * @return Collection<int, TaxPeriodItem>
     */
    public function items(TaxPeriod $period): Collection
    {
        return TaxPeriodItem::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->whereNull('deleted_at')
            ->when($period->branch_id, fn ($query) => $query->where('branch_id', $period->branch_id))
            ->orderBy('document_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, TaxAdjustment>
     */
    public function adjustments(TaxPeriod $period): Collection
    {
        return TaxAdjustment::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->whereNull('deleted_at')
            ->when($period->branch_id, fn ($query) => $query->where('branch_id', $period->branch_id))
            ->orderBy('id')
            ->get();
    }

    private function signed(TaxAdjustment $adjustment): string
    {
        $amount = TaxFigures::money($adjustment->amount);

        return $adjustment->direction === TaxAdjustment::DECREASE
            ? TaxFigures::sub('0.00', $amount)
            : $amount;
    }
}
