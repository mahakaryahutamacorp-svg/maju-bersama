<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Katalog Produk — {{ collect($catalogPrices)->pluck('label')->join(', ') }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #0f172a; font-family: "Segoe UI", Arial, sans-serif; font-size: 12px; }
        .toolbar { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 16px; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 12px; background: #f8fafc; }
        .toolbar p { margin: 0; color: #475569; font-size: 12px; }
        .toolbar button { border: 0; border-radius: 8px; background: #0284c7; color: #fff; font-weight: 700; padding: 8px 14px; cursor: pointer; }
        h1 { margin: 0; font-size: 22px; }
        .kicker { margin: 0 0 4px; color: #b45309; font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .meta { margin: 6px 0 0; color: #475569; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        thead { display: table-header-group; }
        th { background: #0f172a; color: #fff; font-size: 11px; letter-spacing: 0.04em; text-transform: uppercase; }
        td.num, th.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tbody tr:nth-child(even) td { background: #f8fafc; }
        .name { font-weight: 700; }
        .sku { color: #0369a1; font-family: ui-monospace, Consolas, monospace; font-size: 11px; }
        .empty { padding: 28px 8px; text-align: center; color: #64748b; }
        @media print {
            .toolbar { display: none; }
            body { font-size: 11px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <p>Harga yang belum diatur khusus mengikuti harga yang dikenakan kasir. Filter pencarian, kategori, dan cabang dari katalog ikut terbawa.</p>
        <button type="button" onclick="window.print()">Cetak / simpan PDF</button>
    </div>

    <p class="kicker">CV. Maju Bersama</p>
    <h1>Katalog Produk</h1>
    <p class="meta">
        {{ $printBranchName }}
        · {{ $printCategoryName }}
        @if ($search)
            · Pencarian “{{ $search }}”
        @endif
        · Harga {{ collect($catalogPrices)->pluck('label')->join(' + ') }}
        · {{ $products->count() }} produk
        · Dicetak {{ $printedAt->format('d/m/Y H:i') }}
    </p>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Produk</th>
                <th>SKU</th>
                <th>Kategori</th>
                <th>Satuan</th>
                @if ($showPrintBranchColumn)
                    <th>Cabang</th>
                @endif
                @foreach ($catalogPrices as $column)
                    <th class="num">Harga {{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($products as $product)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="name">{{ $product->name }}</td>
                    <td class="sku">{{ $product->sku }}</td>
                    <td>{{ $product->category?->name ?? '-' }}</td>
                    <td>{{ $product->unit ?: '-' }}</td>
                    @if ($showPrintBranchColumn)
                        <td>{{ $product->branch?->name ?? 'Pusat' }}</td>
                    @endif
                    @foreach ($catalogPrices as $column)
                        <td class="num">{{ \App\Support\CatalogSellingPrices::format(\App\Support\CatalogSellingPrices::amount($product, $column)) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="{{ 5 + ($showPrintBranchColumn ? 1 : 0) + count($catalogPrices) }}">Tidak ada produk untuk filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
