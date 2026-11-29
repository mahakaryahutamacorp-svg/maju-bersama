@php
    $rupiah = fn (mixed $amount): string => \App\Support\Money::rupiah($amount);
    $money = $document['money'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kertas Kerja Pajak {{ $period->legal_name }}</title>
    <style>
        body { font-family: Georgia, "Times New Roman", serif; color: #1c1917; margin: 24px; }
        h1 { font-size: 22px; margin-bottom: 0; }
        .gold { color: #92400e; letter-spacing: 0.08em; font-size: 12px; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 12px; }
        th, td { border-bottom: 1px solid #e7e5e4; padding: 6px 4px; text-align: left; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; font-family: ui-monospace, monospace; }
        .toolbar { margin-bottom: 16px; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Cetak / simpan PDF</button>
    </div>
    <p class="gold">Kertas kerja pajak</p>
    <h1>{{ $period->legal_name }}</h1>
    <p>{{ $period->scopeLabel() }}</p>
    <p>{{ $period->period_start->format('d/m/Y') }} – {{ $period->period_end->format('d/m/Y') }}</p>
    <p>{{ $period->schemeLabel() }} · {{ $period->baseLabel() }} · tarif {{ \App\Services\Tax\TaxFigures::percentLabel($period->pph_rate) }} · {{ $period->ppnModeLabel() }}</p>

    <table>
        <tbody>
            <tr><td>Omzet kotor</td><td class="num">{{ $rupiah($money['omzet_kotor']) }}</td></tr>
            <tr><td>Potongan</td><td class="num">{{ $rupiah($money['potongan']) }}</td></tr>
            <tr><td>Retur</td><td class="num">{{ $rupiah($money['retur']) }}</td></tr>
            <tr><td>Omzet bersih</td><td class="num">{{ $rupiah($money['omzet_bersih']) }}</td></tr>
            <tr><td>DPP efektif</td><td class="num">{{ $rupiah($money['dpp_efektif']) }}</td></tr>
            <tr><td>PPN</td><td class="num">{{ $rupiah($money['ppn']) }}</td></tr>
            <tr><td>Estimasi pajak terutang</td><td class="num">{{ $rupiah($money['estimasi_pph']) }}</td></tr>
        </tbody>
    </table>

    <h2>Rincian</h2>
    <table>
        <thead>
            <tr>
                @foreach ($document['lines'][0] as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach (array_slice($document['lines'], 1) as $line)
                <tr>
                    @foreach ($line as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Penyesuaian manual</h2>
    <table>
        <tbody>
            @foreach (array_slice($document['adjustments'], 1) as $line)
                <tr>
                    @foreach ($line as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
