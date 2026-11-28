@php
    $printFormat = $printFormat ?? 'thermal_24x14';
    $isThermal = $printFormat === 'thermal_24x14';
    $isDocument = in_array($printFormat, ['a4', 'letter', 'legal'], true);
    $pageTitle = $isThermal ? 'Struk' : 'Faktur';

    $rupiah = function ($amount): string {
        $value = number_format((float) $amount, 2, '.', '');
        $decimals = str_ends_with($value, '.00') ? 0 : 2;

        return number_format((float) $value, $decimals, ',', '.');
    };

    $calculatedTotal = '0.00';
    $itemDiscountTotal = '0.00';
    $lineItems = [];

    foreach ($sale->items as $index => $item) {
        $unitPrice = (string) $item->price;
        $itemDiscount = (string) ($item->discount_amount ?? '0.00');
        $itemGross = bcmul($unitPrice, (string) $item->quantity, 2);
        $calculatedTotal = bcadd($calculatedTotal, $itemGross, 2);
        $itemDiscountTotal = bcadd($itemDiscountTotal, $itemDiscount, 2);

        $lineItems[] = [
            'no' => $index + 1,
            'name' => $item->product?->name ?? 'Item Produk',
            'qty' => $item->quantity,
            'unit_price' => $unitPrice,
            'gross' => $itemGross,
            'discount' => $itemDiscount,
        ];
    }

    $realTotal = (string) $sale->total_amount;
    $cash = $cashTendered ? number_format((float) $cashTendered, 2, '.', '') : $realTotal;
    $change = $changeDue !== null
        ? number_format((float) $changeDue, 2, '.', '')
        : (bccomp($cash, $realTotal, 2) === 1 ? bcsub($cash, $realTotal, 2) : '0.00');
    $hasSaleDiscount = bccomp((string) ($sale->discount_amount ?? '0.00'), '0.00', 2) === 1;
    $hasItemDiscount = bccomp($itemDiscountTotal, '0.00', 2) === 1;

    $receiptCustomer = $sale->customer;
    $customerTypeName = $sale->customerGroup?->name ?? 'Umum';
    $methodKey = strtolower((string) ($sale->payment_method ?? 'cash'));
    $isSplitCashTransfer = $methodKey === 'split_cash_transfer';
    $paymentLabel = match ($methodKey) {
        'partial_tempo' => 'SEBAGIAN BAYAR (SISA TEMPO)',
        'split_cash_transfer' => 'TUNAI + TRANSFER',
        'qris' => 'QRIS',
        'transfer' => 'TRANSFER',
        'tempo', 'piutang', 'kredit' => 'TEMPO / PIUTANG',
        default => 'TUNAI',
    };
@endphp
<!DOCTYPE html>
<html lang="id" class="format-{{ $printFormat }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pageTitle }} #{{ $sale->receipt_number }} | Maju Bersama POS</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            color: #000;
            background: #f1f5f9;
            padding: 16px 10px;
        }

        .no-print-bar {
            margin: 0 auto 15px auto;
            display: flex;
            gap: 8px;
            max-width: 620px;
        }

        .btn {
            flex: 1;
            padding: 8px 12px;
            font-family: system-ui, sans-serif;
            font-size: 12px;
            font-weight: bold;
            border-radius: 6px;
            cursor: pointer;
            border: none;
            text-align: center;
            text-decoration: none;
        }

        .btn-print { background: #0284c7; color: #fff; }
        .btn-back { background: #64748b; color: #fff; }

        .receipt-container {
            margin: 0 auto;
            background: #fff;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .uppercase { text-transform: uppercase; }

        .divider {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }

        .divider-double {
            border-top: 2px double #000;
            margin: 6px 0;
        }

        /* —— Thermal 24 × 14 cm (landscape) —— */
        html.format-thermal_24x14 body {
            font-family: 'Courier New', Courier, ui-monospace, monospace;
            font-size: 11px;
            line-height: 1.3;
        }

        html.format-thermal_24x14 .receipt-container {
            width: 100%;
            max-width: 620px;
            aspect-ratio: 24 / 14;
            padding: 10px 12px;
        }

        html.format-thermal_24x14 .shop-title {
            font-size: 14px;
            font-weight: bold;
            line-height: 1.25;
        }

        html.format-thermal_24x14 .shop-meta {
            font-size: 10px;
            overflow-wrap: anywhere;
        }

        html.format-thermal_24x14 .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4px 16px;
            font-size: 10px;
            margin: 6px 0;
        }

        html.format-thermal_24x14 .meta-grid .meta-col p {
            margin-bottom: 2px;
        }

        html.format-thermal_24x14 .items-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 10px;
            margin-top: 4px;
        }

        html.format-thermal_24x14 .items-table thead {
            display: table-header-group;
        }

        html.format-thermal_24x14 .items-table th {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9px;
            border-bottom: 1px solid #000;
            padding: 3px 2px;
            vertical-align: bottom;
        }

        html.format-thermal_24x14 .items-table td {
            padding: 3px 2px;
            vertical-align: top;
            border-bottom: 1px dotted #ccc;
        }

        html.format-thermal_24x14 .items-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        html.format-thermal_24x14 .col-no { width: 6%; text-align: center; }
        html.format-thermal_24x14 .col-name { width: 46%; word-break: break-word; }
        html.format-thermal_24x14 .col-qty { width: 10%; text-align: center; }
        html.format-thermal_24x14 .col-price,
        html.format-thermal_24x14 .col-amount {
            width: 19%;
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        html.format-thermal_24x14 .item-discount td {
            font-size: 9px;
            border-bottom: none;
            padding-top: 0;
        }

        html.format-thermal_24x14 .receipt-summary {
            margin-top: 6px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        html.format-thermal_24x14 .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 2px;
            font-size: 11px;
        }

        html.format-thermal_24x14 .summary-row.total-row {
            font-size: 13px;
            font-weight: bold;
            margin: 4px 0;
        }

        html.format-thermal_24x14 .footer-text {
            font-size: 9px;
            margin-top: 6px;
            text-align: center;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        html.format-thermal_24x14 .receipt-shop-header {
            break-after: avoid;
            page-break-after: avoid;
        }

        html.format-thermal_24x14 .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px 40px;
            margin-top: 10px;
            text-align: center;
            font-size: 10px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        html.format-thermal_24x14 .signature-space {
            height: 38px;
        }

        html.format-thermal_24x14 .signature-line {
            border-top: 1px solid #000;
            margin: 0 auto;
            width: 78%;
            padding-top: 3px;
            font-size: 8px;
        }

        @media print {
            html.format-thermal_24x14 {
                @page {
                    size: 240mm 140mm;
                    margin: 10mm 5mm 5mm 5mm;
                }
            }

            html.format-thermal_24x14 body {
                background: #fff;
                padding: 0;
            }

            html.format-thermal_24x14 .receipt-container {
                box-shadow: none;
                max-width: none;
                width: 100%;
                aspect-ratio: auto;
                padding: 4mm 0 0 0;
            }
        }

        /* —— Printer rumahan A4 / Letter / Legal —— */
        html.format-a4 body,
        html.format-letter body,
        html.format-legal body {
            font-family: system-ui, -apple-system, 'Segoe UI', sans-serif;
            font-size: 12px;
            line-height: 1.45;
        }

        html.format-a4 .receipt-container,
        html.format-letter .receipt-container,
        html.format-legal .receipt-container {
            max-width: 720px;
            padding: 24px 28px;
        }

        html.format-a4 .shop-title,
        html.format-letter .shop-title,
        html.format-legal .shop-title {
            font-size: 20px;
            font-weight: 700;
        }

        html.format-a4 .doc-badge,
        html.format-letter .doc-badge,
        html.format-legal .doc-badge {
            font-size: 11px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #334155;
            margin-bottom: 4px;
        }

        html.format-a4 .meta-grid,
        html.format-letter .meta-grid,
        html.format-legal .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px 24px;
            margin: 16px 0;
            padding: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 12px;
        }

        html.format-a4 .items-table,
        html.format-letter .items-table,
        html.format-legal .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0;
            font-size: 12px;
        }

        html.format-a4 .items-table thead,
        html.format-letter .items-table thead,
        html.format-legal .items-table thead {
            display: table-header-group;
        }

        html.format-a4 .items-table th,
        html.format-letter .items-table th,
        html.format-legal .items-table th {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 8px 6px;
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
        }

        html.format-a4 .items-table td,
        html.format-letter .items-table td,
        html.format-legal .items-table td {
            border: 1px solid #e2e8f0;
            padding: 7px 6px;
            vertical-align: top;
        }

        html.format-a4 .items-table tr,
        html.format-letter .items-table tr,
        html.format-legal .items-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        html.format-a4 .col-no,
        html.format-letter .col-no,
        html.format-legal .col-no { width: 5%; text-align: center; }
        html.format-a4 .col-qty,
        html.format-letter .col-qty,
        html.format-legal .col-qty { width: 10%; text-align: center; }
        html.format-a4 .col-price,
        html.format-a4 .col-amount,
        html.format-letter .col-price,
        html.format-letter .col-amount,
        html.format-legal .col-price,
        html.format-legal .col-amount {
            width: 14%;
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        html.format-a4 .receipt-summary,
        html.format-letter .receipt-summary,
        html.format-legal .receipt-summary {
            margin-top: 16px;
            margin-left: auto;
            width: min(100%, 280px);
            break-inside: avoid;
            page-break-inside: avoid;
        }

        html.format-a4 .summary-row,
        html.format-letter .summary-row,
        html.format-legal .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
        }

        html.format-a4 .summary-row.total-row,
        html.format-letter .summary-row.total-row,
        html.format-legal .summary-row.total-row {
            font-size: 15px;
            font-weight: 700;
            border-top: 2px solid #0f172a;
            padding-top: 8px;
            margin-top: 8px;
        }

        html.format-a4 .footer-text,
        html.format-letter .footer-text,
        html.format-legal .footer-text {
            margin-top: 24px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            font-size: 11px;
            color: #475569;
            text-align: center;
        }

        html.format-a4 .signature-grid,
        html.format-letter .signature-grid,
        html.format-legal .signature-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 32px 80px;
            margin-top: 36px;
            text-align: center;
            font-size: 12px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        html.format-a4 .signature-space,
        html.format-letter .signature-space,
        html.format-legal .signature-space {
            height: 72px;
        }

        html.format-a4 .signature-line,
        html.format-letter .signature-line,
        html.format-legal .signature-line {
            border-top: 1px solid #0f172a;
            margin: 0 auto;
            width: 70%;
            padding-top: 6px;
            font-size: 11px;
            color: #334155;
        }

        @media print {
            html.format-a4 {
                @page { size: A4 portrait; margin: 12mm; }
            }

            html.format-letter {
                @page { size: letter portrait; margin: 12mm; }
            }

            html.format-legal {
                @page { size: legal portrait; margin: 12mm; }
            }

            html.format-a4 body,
            html.format-letter body,
            html.format-legal body {
                background: #fff;
                padding: 0;
            }

            html.format-a4 .receipt-container,
            html.format-letter .receipt-container,
            html.format-legal .receipt-container {
                box-shadow: none;
                max-width: none;
                padding: 0;
            }

            .no-print-bar {
                display: none !important;
            }
        }

        @media print {
            html.format-thermal_24x14 .no-print-bar {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="no-print-bar">
        <button type="button" class="btn btn-print" onclick="window.print()">Cetak Ulang</button>
        <a href="/pos" class="btn btn-back">Kembali ke Kasir</a>
    </div>

    <div class="receipt-container">
        <div class="receipt-shop-header">
            @if ($isDocument)
                <p class="doc-badge">Faktur penjualan</p>
            @endif
            <div class="text-center">
                <h1 class="shop-title">{{ $sale->branch?->name }}</h1>
                @if ($sale->branch?->address)
                    <p class="shop-meta">{{ $sale->branch->address }}</p>
                @endif
                @if ($sale->branch?->phone)
                    <p class="shop-meta">Telp: {{ $sale->branch->phone }}</p>
                @endif
            </div>

            <div class="divider"></div>

            <div class="meta-grid">
                <div class="meta-col">
                    <p><span class="font-bold">No. Faktur:</span> {{ $sale->receipt_number }}</p>
                    <p><span class="font-bold">Kasir:</span> {{ $sale->creator?->name ?? 'Kasir' }}</p>
                    @if ($receiptCustomer)
                        <p><span class="font-bold">Pelanggan:</span> {{ $receiptCustomer->name }}</p>
                        @if ($receiptCustomer->phone)
                            <p>Telp: {{ $receiptCustomer->phone }}</p>
                        @endif
                    @else
                        <p><span class="font-bold">Pelanggan:</span> {{ $customerTypeName }}</p>
                    @endif
                </div>
                <div class="meta-col text-right">
                    <p>{{ $sale->created_at?->format('d/m/Y H:i') }}</p>
                    <p class="uppercase"><span class="font-bold">Bayar:</span> {{ $paymentLabel }}</p>
                </div>
            </div>

            <div class="divider"></div>
        </div>

        <table class="items-table">
            <thead>
                <tr>
                    <th class="col-no">No</th>
                    <th class="col-name">Barang</th>
                    <th class="col-qty">Qty</th>
                    <th class="col-price">Harga</th>
                    <th class="col-amount">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lineItems as $row)
                    <tr>
                        <td class="col-no">{{ $row['no'] }}</td>
                        <td class="col-name">{{ $row['name'] }}</td>
                        <td class="col-qty">{{ $row['qty'] }}</td>
                        <td class="col-price">{{ $rupiah($row['unit_price']) }}</td>
                        <td class="col-amount font-bold">{{ $rupiah($row['gross']) }}</td>
                    </tr>
                    @if (bccomp($row['discount'], '0.00', 2) === 1)
                        <tr class="item-discount">
                            <td></td>
                            <td colspan="3">Diskon baris</td>
                            <td class="col-amount">-{{ $rupiah($row['discount']) }}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>

        <div class="receipt-summary">
            @if ($hasSaleDiscount || $hasItemDiscount)
                <div class="summary-row">
                    <span>Subtotal</span>
                    <span>Rp {{ $rupiah($calculatedTotal) }}</span>
                </div>
                @if ($hasItemDiscount)
                    <div class="summary-row">
                        <span>Diskon produk</span>
                        <span>- Rp {{ $rupiah($itemDiscountTotal) }}</span>
                    </div>
                @endif
                @if ($hasSaleDiscount)
                    <div class="summary-row">
                        <span>Diskon transaksi</span>
                        <span>- Rp {{ $rupiah($sale->discount_amount) }}</span>
                    </div>
                @endif
            @endif

            <div class="summary-row total-row">
                <span>TOTAL</span>
                <span>Rp {{ $rupiah($realTotal) }}</span>
            </div>

            @if ($isTempo ?? false)
                <div class="summary-row">
                    <span>Pembayaran</span>
                    <span>TEMPO / PIUTANG</span>
                </div>
                <div class="summary-row">
                    <span>Uang muka (DP)</span>
                    <span>Rp {{ $rupiah($downPayment) }}</span>
                </div>
                <div class="summary-row total-row">
                    <span>Sisa piutang</span>
                    <span>Rp {{ $rupiah($remainingReceivable) }}</span>
                </div>
                @if ($sale->due_date)
                    <div class="summary-row">
                        <span>Jatuh tempo</span>
                        <span>{{ \Illuminate\Support\Carbon::parse($sale->due_date)->format('d/m/Y') }}</span>
                    </div>
                @endif
            @elseif ($isSplitCashTransfer)
                <div class="summary-row">
                    <span>Tunai</span>
                    <span>Rp {{ $rupiah($sale->cash_paid_amount ?? 0) }}</span>
                </div>
                <div class="summary-row">
                    <span>Transfer</span>
                    <span>Rp {{ $rupiah($sale->transfer_paid_amount ?? 0) }}</span>
                </div>
                <div class="summary-row total-row">
                    <span>Total dibayar</span>
                    <span>Rp {{ $rupiah($realTotal) }}</span>
                </div>
            @else
                <div class="summary-row">
                    <span>Tunai / dibayar</span>
                    <span>Rp {{ $rupiah($cash) }}</span>
                </div>
                <div class="summary-row">
                    <span>Kembalian</span>
                    <span>Rp {{ $rupiah($change) }}</span>
                </div>
            @endif
        </div>

        <div class="footer-text">
            <p class="font-bold">TERIMA KASIH</p>
            <p>Atas kunjungan dan belanja Anda.</p>
            <p style="margin-top: 4px;">Barang yang sudah dibeli tidak dapat ditukar/dikembalikan.</p>
        </div>

        <div class="signature-grid">
            <div class="signature-col">
                <p class="font-bold">CV Maju Bersama</p>
                <div class="signature-space"></div>
                <p class="signature-line">( ...................... )</p>
            </div>
            <div class="signature-col">
                <p class="font-bold">Pembeli</p>
                <div class="signature-space"></div>
                <p class="signature-line">( ...................... )</p>
            </div>
        </div>
    </div>

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => {
                window.print();
            }, 300);
        });
    </script>
</body>
</html>