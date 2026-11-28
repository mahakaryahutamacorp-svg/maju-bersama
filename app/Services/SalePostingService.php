<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashRegisterShift;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\JournalHeader;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\DecimalQuantity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Posts a point of sale transaction.
 *
 * Stock deduction, the sale records and the four line double entry journal are all
 * written inside one database transaction. Either every one of them is committed, or
 * none of them is, so stock can never be deducted without its journal counterpart.
 */
class SalePostingService
{
    private const ACCOUNT_CASH = '1110';

    private const ACCOUNT_BANK = '1120';

    private const ACCOUNT_AR = '1130';

    private const ACCOUNT_INVENTORY = '1210';

    private const ACCOUNT_REVENUE = '4110';

    private const ACCOUNT_DISCOUNT = '4130';

    private const ACCOUNT_PPN = '2130';

    private const ACCOUNT_COGS = '5100';

    /**
     * sale_items.subtotal is net of the line discount; sales.discount_amount holds only the
     * transaction-level discount. Revenue is credited gross and every discount is debited to 4130.
     *
     * @param  array{items:array<int,array{product_id:int,quantity:int,discount_amount?:float|int|numeric|null,price?:float|int|numeric|null}>,payment_method?:string|null,receipt_number?:string|null,discount_amount?:float|int|numeric|null}  $data
     */
    public function post(array $data, User $actor): Sale
    {
        return $this->persist($data, $actor, null);
    }

    /**
     * Koreksi nota yang salah. Stok barang lama dikembalikan ke gudang cabang asal,
     * lalu nota dan jurnal dihitung ulang dari isinya yang baru.
     *
     * @param  array<string, mixed>  $data
     */
    public function reviseSale(Sale $sale, array $data, User $actor): Sale
    {
        $this->ensureMaster($actor);

        return DB::transaction(function () use ($sale, $data, $actor): Sale {
            $locked = Sale::withoutGlobalScopes()->lockForUpdate()->findOrFail($sale->id);
            $locked->load('items');
            $this->assertCorrectable($locked);

            $data['receipt_number'] = $locked->receipt_number;
            $data['branch_id'] = $locked->branch_id;

            if (empty($data['customer_id'])) {
                $data['customer_group_id'] = $locked->customer_group_id;
            }

            $this->restorePostedStock($locked);
            $this->removePosJournal($locked);
            $locked->items()->delete();
            $locked->unsetRelation('items');

            return $this->persist($data, $actor, $locked);
        });
    }

    /**
     * Batalkan nota yang salah. Seluruh kuantitas kembali ke stok cabang yang menjualnya,
     * dan jurnal penjualan ditarik dari buku.
     */
    public function voidSale(Sale $sale, User $actor): void
    {
        $this->ensureMaster($actor);

        DB::transaction(function () use ($sale): void {
            $locked = Sale::withoutGlobalScopes()->lockForUpdate()->findOrFail($sale->id);
            $locked->load('items');
            $this->assertCorrectable($locked);
            $this->restorePostedStock($locked);
            $this->removePosJournal($locked);
            $locked->items()->delete();
            $locked->delete();
        });
    }

    /**
     * Gudang dan cabang tempat stok penjualan ini dipotong, sekaligus tempat stok dikembalikan.
     */
    public function stockOrigin(Sale $sale): string
    {
        $sale->loadMissing('branch');
        $warehouse = $this->resolveWarehouseForBranch((int) $sale->branch_id);

        return ($warehouse?->name ?? 'Gudang cabang').' — '.($sale->branch?->name ?? 'cabang transaksi');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persist(array $data, User $actor, ?Sale $existing): Sale
    {
        $items = $this->normaliseItems($data['items']);
        $paymentMethod = $data['payment_method'] ?? 'cash';
        $receiptNumber = $data['receipt_number'] ?? $this->generateReceiptNumber();

        return DB::transaction(function () use ($items, $actor, $receiptNumber, $paymentMethod, $data, $existing): Sale {
            $accounts = $this->resolveAccounts();
            $operatingBranchId = $this->operatingBranchId($actor, $data);
            $tax = new InclusiveTaxCalculator;
            $branch = Branch::query()->find($operatingBranchId);
            $taxEnabled = (bool) ($branch?->tax_enabled);
            $taxRate = $tax->money($branch?->tax_rate ?? '11.00');
            if (bccomp($taxRate, '0.00', 2) !== 1) {
                $taxRate = '11.00';
            }

            $productQuery = $existing
                ? Product::withoutGlobalScopes()->withTrashed()
                : Product::query();

            $products = $productQuery
                ->whereIn('id', $items->pluck('product_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $items->count()) {
                throw ValidationException::withMessages([
                    'items' => ['One or more products are not available at your branch.'],
                ]);
            }

            $totalPrice = '0.00';
            $totalItemDiscount = '0.00';
            $totalCost = '0.00';
            $preparedLines = [];

            $customerId = ! empty($data['customer_id']) ? (int) $data['customer_id'] : null;
            $customerGroupId = ! empty($data['customer_group_id']) ? (int) $data['customer_group_id'] : null;
            if ($customerGroupId === null && $customerId) {
                $customer = Customer::find($customerId);
                $customerGroupId = $customer?->customer_group_id;
            }

            foreach ($items as $item) {
                $product = $products->get($item['product_id']);
                $branchId = $operatingBranchId;
                $initialQty = ((int) $product->branch_id === $branchId) ? $product->stock : 0;
                $inventory = $this->lockInventory($branchId, (int) $product->id, $initialQty);
                $quantity = DecimalQuantity::normalize($item['quantity']);
                $available = DecimalQuantity::normalize($inventory->quantity);
                $cachedStock = ((int) $product->branch_id === $branchId)
                    ? DecimalQuantity::normalize($product->stock)
                    : $available;

                if (DecimalQuantity::compare($available, $quantity) < 0
                    || DecimalQuantity::compare($available, '0') <= 0
                    || DecimalQuantity::compare($cachedStock, $quantity) < 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Stok tidak mencukupi untuk {$product->name}. Stok tersedia: {$inventory->quantity}."],
                    ]);
                }

                $inventory->decrement('quantity', $quantity);
                $product->decrement('stock', $quantity);

                $unitPrice = $item['price'] !== null
                    ? $item['price']
                    : $this->money($customerGroupId !== null
                        ? $product->getPriceForGroup($customerGroupId)
                        : $product->selling_price);

                $unitCost = $this->money($product->purchase_price);

                $grossLine = $this->money(bcmul($unitPrice, $quantity, 6));
                $cost = $this->money(bcmul($unitCost, $quantity, 6));
                $lineDiscount = $this->money($item['discount_amount']);

                if (bccomp($lineDiscount, '0.00', 2) < 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Diskon untuk {$product->name} tidak boleh bernilai negatif."],
                    ]);
                }

                if (bccomp($lineDiscount, $grossLine, 2) > 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Diskon untuk {$product->name} tidak boleh lebih besar dari harga barisnya."],
                    ]);
                }

                $totalPrice = bcadd($totalPrice, $grossLine, 2);
                $totalItemDiscount = bcadd($totalItemDiscount, $lineDiscount, 2);
                $totalCost = bcadd($totalCost, $cost, 2);

                $preparedLines[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'price' => $unitPrice,
                    'discount_amount' => $lineDiscount,
                    'gross_line' => $grossLine,
                    'line_net' => bcsub($grossLine, $lineDiscount, 2),
                    'is_taxable' => $taxEnabled && (bool) $product->is_taxable,
                ];
            }

            $netSubtotal = bcsub($totalPrice, $totalItemDiscount, 2);

            // Validasi & kalkulasi diskon transaksi nominal
            $discountAmount = $this->money($data['discount_amount'] ?? 0);

            if (bccomp($discountAmount, '0.00', 2) < 0) {
                throw ValidationException::withMessages([
                    'discount_amount' => ['Diskon tidak boleh bernilai negatif.'],
                ]);
            }

            if (bccomp($discountAmount, $netSubtotal, 2) > 0) {
                throw ValidationException::withMessages([
                    'discount_amount' => ['Diskon tidak boleh lebih besar dari Subtotal.'],
                ]);
            }

            $grandTotal = bcsub($netSubtotal, $discountAmount, 2);
            $discountShares = $tax->allocateDiscount(
                $discountAmount,
                array_map(fn (array $line) => $line['line_net'], $preparedLines),
            );

            $subtotalNonTax = '0.00';
            $dppTaxable = '0.00';
            $taxTotal = '0.00';
            $nonTaxGross = '0.00';
            $nonTaxDiscount = '0.00';
            $taxableDppGross = '0.00';
            $taxableDppDiscount = '0.00';
            $saleItems = [];

            foreach ($preparedLines as $index => $line) {
                $share = $discountShares[$index] ?? '0.00';
                $netAfterDiscount = bcsub($line['line_net'], $share, 2);
                if (bccomp($netAfterDiscount, '0.00', 2) === -1) {
                    $netAfterDiscount = '0.00';
                }

                if ($line['is_taxable']) {
                    $grossSplit = $tax->split($line['gross_line'], $taxRate);
                    $netSplit = $tax->split($netAfterDiscount, $taxRate);
                    $dppDiscount = bcsub($grossSplit['dpp'], $netSplit['dpp'], 2);
                    if (bccomp($dppDiscount, '0.00', 2) === -1) {
                        $dppDiscount = '0.00';
                    }

                    $taxableDppGross = bcadd($taxableDppGross, $grossSplit['dpp'], 2);
                    $taxableDppDiscount = bcadd($taxableDppDiscount, $dppDiscount, 2);
                    $dppTaxable = bcadd($dppTaxable, $netSplit['dpp'], 2);
                    $taxTotal = bcadd($taxTotal, $netSplit['tax'], 2);
                    $itemRate = $taxRate;
                    $itemDpp = $netSplit['dpp'];
                    $itemTax = $netSplit['tax'];
                } else {
                    $nonTaxGross = bcadd($nonTaxGross, $line['gross_line'], 2);
                    $nonTaxDiscount = bcadd($nonTaxDiscount, bcadd($line['discount_amount'], $share, 2), 2);
                    $subtotalNonTax = bcadd($subtotalNonTax, $netAfterDiscount, 2);
                    $itemRate = '0.00';
                    $itemDpp = '0.00';
                    $itemTax = '0.00';
                }

                $saleItems[] = [
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                    'discount_amount' => $line['discount_amount'],
                    'subtotal' => $line['line_net'],
                    'is_taxable' => $line['is_taxable'],
                    'tax_rate' => $itemRate,
                    'dpp_amount' => $itemDpp,
                    'tax_amount' => $itemTax,
                ];
            }

            $composed = bcadd(bcadd($subtotalNonTax, $dppTaxable, 2), $taxTotal, 2);
            if (bccomp($composed, $grandTotal, 2) !== 0) {
                throw ValidationException::withMessages([
                    'items' => ["Rincian pajak tidak seimbang dengan total bayar ({$composed} vs {$grandTotal})."],
                ]);
            }

            $revenueCredit = bcadd($nonTaxGross, $taxableDppGross, 2);
            $discountCredit = bcadd($nonTaxDiscount, $taxableDppDiscount, 2);

            // Nota baru mengikuti shift kasir yang sedang buka. Koreksi mempertahankan shift semula.
            $activeShift = null;
            if ($existing === null) {
                $activeShift = CashRegisterShift::where('user_id', $actor->id)
                    ->where('status', 'open')
                    ->latest('opened_at')
                    ->first();
            }

            $methodKey = strtolower($paymentMethod);
            $isSplitCashTransfer = $methodKey === 'split_cash_transfer';
            $isTempo = in_array($methodKey, ['tempo', 'piutang', 'kredit', 'partial_tempo'], true);

            $cashPaidAmount = null;
            $transferPaidAmount = null;

            if ($isSplitCashTransfer) {
                $cashPaidAmount = $this->money($data['cash_paid_amount'] ?? 0);
                $transferPaidAmount = $this->money($data['transfer_paid_amount'] ?? 0);
                $paidAmount = bcadd($cashPaidAmount, $transferPaidAmount, 2);

                if (bccomp($cashPaidAmount, '0.00', 2) !== 1 && bccomp($transferPaidAmount, '0.00', 2) !== 1) {
                    throw ValidationException::withMessages([
                        'cash_paid_amount' => ['Masukkan nominal tunai dan/atau transfer.'],
                    ]);
                }

                if (bccomp($paidAmount, $grandTotal, 2) !== 0) {
                    throw ValidationException::withMessages([
                        'cash_paid_amount' => ['Jumlah tunai + transfer harus sama dengan total belanja.'],
                    ]);
                }
            } elseif ($isTempo) {
                $paidAmount = $this->money($data['paid_amount'] ?? 0);

                if ($methodKey === 'partial_tempo') {
                    if (! $customerId) {
                        throw ValidationException::withMessages([
                            'customer_id' => ['Pilih pelanggan untuk transaksi sebagian bayar (sisa tempo).'],
                        ]);
                    }
                    if (empty($data['due_date'])) {
                        throw ValidationException::withMessages([
                            'due_date' => ['Tanggal jatuh tempo wajib diisi.'],
                        ]);
                    }
                    if (bccomp($paidAmount, '0.00', 2) !== 1 || bccomp($paidAmount, $grandTotal, 2) >= 0) {
                        throw ValidationException::withMessages([
                            'paid_amount' => ['Nominal bayar sekarang harus lebih dari 0 dan lebih kecil dari total belanja.'],
                        ]);
                    }
                }

                if (bccomp($paidAmount, $grandTotal, 2) === 1) {
                    throw ValidationException::withMessages([
                        'paid_amount' => ['Uang muka (DP) tidak boleh melebihi total belanja.'],
                    ]);
                }
            } else {
                $paidAmount = $grandTotal;
            }

            $paymentStatus = match (true) {
                $isSplitCashTransfer, ! $isTempo, bccomp($paidAmount, $grandTotal, 2) === 0 => 'PAID',
                bccomp($paidAmount, '0.00', 2) === 1 => 'PARTIAL',
                default => 'UNPAID',
            };

            $attributes = [
                'branch_id' => $operatingBranchId,
                'customer_id' => $customerId,
                'customer_group_id' => $customerGroupId,
                'cash_register_shift_id' => $existing
                    ? $existing->cash_register_shift_id
                    : ($activeShift?->id ?? ($data['cash_register_shift_id'] ?? null)),
                'created_by' => $existing ? $existing->created_by : $actor->id,
                'receipt_number' => $receiptNumber,
                'total_amount' => $grandTotal,
                'subtotal_non_tax' => $subtotalNonTax,
                'dpp_taxable' => $dppTaxable,
                'tax_total' => $taxTotal,
                'discount_amount' => $discountAmount,
                'paid_amount' => $paidAmount,
                'cash_paid_amount' => $isSplitCashTransfer ? $cashPaidAmount : null,
                'transfer_paid_amount' => $isSplitCashTransfer ? $transferPaidAmount : null,
                'payment_status' => $paymentStatus,
                'payment_method' => $paymentMethod,
                'due_date' => $data['due_date'] ?? null,
                'status' => 'completed',
            ];

            if ($existing) {
                $existing->update($attributes);
                $sale = $existing->fresh() ?? $existing;
            } else {
                $sale = Sale::create($attributes);
            }

            $sale->items()->createMany($saleItems);

            $this->recordJournal($sale, $accounts, $grandTotal, $discountCredit, $revenueCredit, $taxTotal, $totalCost, $actor);

            return $sale->load('items.product');
        });
    }

    /**
     * Cabang tanpa barang kena pajak:
     *
     *   Dr Kas / Piutang        (uang yang dibayar)
     *   Dr Potongan Penjualan   (diskon, bila ada)
     *     Cr Pendapatan         (harga kotor)
     *   Dr HPP / Cr Persediaan
     *
     * Cabang berpajak (harga sudah termasuk PPN):
     *
     *   Dr Kas / Piutang
     *   Dr Potongan Penjualan   (diskon bebas pajak + porsi DPP dari diskon kena pajak)
     *     Cr Pendapatan         (penjualan bebas pajak kotor + DPP kotor)
     *     Cr PPN Keluaran       (PPN dari uang neto barang kena pajak)
     *   Dr HPP / Cr Persediaan
     *
     * @param  Collection<string,ChartOfAccount>  $accounts
     */
    private function recordJournal(
        Sale $sale,
        Collection $accounts,
        string $grandTotal,
        string $discountAmount,
        string $revenueCredit,
        string $taxCredit,
        string $cost,
        User $actor,
    ): void {
        $journal = JournalHeader::create([
            'branch_id' => $sale->branch_id,
            'user_id' => $actor->id,
            'transaction_date' => ($sale->created_at ?? now())->toDateString(),
            'reference_number' => $sale->receipt_number,
            'description' => 'POS Sale',
        ]);

        $methodKey = strtolower($sale->payment_method ?? '');
        $isTempo = in_array($methodKey, ['tempo', 'piutang', 'kredit', 'partial_tempo'], true);
        $isSplitCashTransfer = $methodKey === 'split_cash_transfer';

        if ($isSplitCashTransfer) {
            $cashPaid = $this->money($sale->cash_paid_amount ?? 0);
            $transferPaid = $this->money($sale->transfer_paid_amount ?? 0);
            $lines = [];

            if (bccomp($cashPaid, '0.00', 2) === 1) {
                $lines[] = [
                    'chart_of_account_id' => $accounts[self::ACCOUNT_CASH]->id,
                    'debit' => $cashPaid,
                    'credit' => 0,
                    'memo' => 'Penjualan POS — bagian tunai',
                ];
            }

            if (bccomp($transferPaid, '0.00', 2) === 1) {
                $bankAccount = ChartOfAccount::firstOrCreate(
                    ['code' => self::ACCOUNT_BANK],
                    ['name' => 'Bank', 'type' => 'asset']
                );

                $lines[] = [
                    'chart_of_account_id' => $bankAccount->id,
                    'debit' => $transferPaid,
                    'credit' => 0,
                    'memo' => 'Penjualan POS — bagian transfer',
                ];
            }
        } elseif ($isTempo) {
            $downPayment = $this->money($sale->paid_amount ?? 0);
            $receivable = bcsub($grandTotal, $downPayment, 2);
            $lines = [];

            if (bccomp($downPayment, '0.00', 2) === 1) {
                $lines[] = [
                    'chart_of_account_id' => $accounts[self::ACCOUNT_CASH]->id,
                    'debit' => $downPayment,
                    'credit' => 0,
                    'memo' => 'Uang muka (DP) penjualan tempo POS',
                ];
            }

            if (bccomp($receivable, '0.00', 2) === 1) {
                $lines[] = [
                    'chart_of_account_id' => $accounts[self::ACCOUNT_AR]->id,
                    'debit' => $receivable,
                    'credit' => 0,
                    'memo' => 'Piutang penjualan POS (Tempo)',
                ];
            }
        } else {
            $lines = [
                [
                    'chart_of_account_id' => $accounts[self::ACCOUNT_CASH]->id,
                    'debit' => $grandTotal,
                    'credit' => 0,
                    'memo' => 'Penjualan tunai POS',
                ],
            ];
        }

        // Jika ada diskon, debit akun Potongan Penjualan
        if (bccomp($discountAmount, '0.00', 2) === 1) {
            $lines[] = [
                'chart_of_account_id' => $accounts[self::ACCOUNT_DISCOUNT]->id,
                'debit' => $discountAmount,
                'credit' => 0,
                'memo' => 'Potongan penjualan POS',
            ];
        }

        $lines[] = [
            'chart_of_account_id' => $accounts[self::ACCOUNT_REVENUE]->id,
            'debit' => 0,
            'credit' => $revenueCredit,
            'memo' => 'Pendapatan penjualan POS',
        ];

        if (bccomp($taxCredit, '0.00', 2) === 1) {
            $ppnAccount = ChartOfAccount::firstOrCreate(
                ['code' => self::ACCOUNT_PPN],
                ['name' => 'PPN Keluaran', 'type' => 'liability']
            );

            $lines[] = [
                'chart_of_account_id' => $ppnAccount->id,
                'debit' => 0,
                'credit' => $taxCredit,
                'memo' => 'PPN keluaran penjualan POS',
            ];
        }

        // A sale of zero-cost items still balances, but posting empty COGS lines only
        // adds noise to the ledger, so they are skipped.
        if (bccomp($cost, '0.00', 2) === 1) {
            $lines[] = [
                'chart_of_account_id' => $accounts[self::ACCOUNT_COGS]->id,
                'debit' => $cost,
                'credit' => 0,
                'memo' => 'Harga pokok penjualan (HPP)',
            ];

            $lines[] = [
                'chart_of_account_id' => $accounts[self::ACCOUNT_INVENTORY]->id,
                'debit' => 0,
                'credit' => $cost,
                'memo' => 'Barang keluar untuk penjualan',
            ];
        }

        $totalDebit = '0.00';
        $totalCredit = '0.00';
        foreach ($lines as $line) {
            $totalDebit = bcadd($totalDebit, (string) $line['debit'], 2);
            $totalCredit = bcadd($totalCredit, (string) $line['credit'], 2);
        }

        if (bccomp($totalDebit, $totalCredit, 2) !== 0) {
            throw ValidationException::withMessages([
                'items' => ["Jurnal penjualan tidak seimbang. Debit {$totalDebit} kredit {$totalCredit}."],
            ]);
        }

        $journal->journalLines()->createMany($lines);
    }

    /**
     * @return Collection<string,ChartOfAccount>
     */
    private function resolveAccounts(): Collection
    {
        $required = [
            self::ACCOUNT_CASH,
            self::ACCOUNT_INVENTORY,
            self::ACCOUNT_REVENUE,
            self::ACCOUNT_COGS,
        ];

        // Pastikan akun Potongan Penjualan & Piutang Usaha tersedia di sistem akuntansi
        ChartOfAccount::firstOrCreate(
            ['code' => self::ACCOUNT_DISCOUNT],
            ['name' => 'Potongan Penjualan', 'type' => 'revenue']
        );

        ChartOfAccount::firstOrCreate(
            ['code' => self::ACCOUNT_AR],
            ['name' => 'Piutang Usaha', 'type' => 'asset']
        );

        $accounts = ChartOfAccount::query()
            ->whereIn('code', [...$required, self::ACCOUNT_DISCOUNT, self::ACCOUNT_AR])
            ->get()
            ->keyBy('code');

        foreach ($required as $code) {
            if (! $accounts->has($code)) {
                throw ValidationException::withMessages([
                    'items' => ["Required POS ledger account ({$code}) is not configured."],
                ]);
            }
        }

        return $accounts;
    }

    /**
     * Read the stock row for locking, seeding it from the legacy products.stock column
     * the first time a product is sold after the inventory table was introduced.
     * Also ensures warehouse_id is populated for new rows (Phase-2 forward compat).
     */
    private function lockInventory(int $branchId, int $productId, int|string|float $fallbackQuantity): Inventory
    {
        $warehouse = $this->resolveWarehouseForBranch($branchId);

        Inventory::withoutGlobalScopes()->firstOrCreate(
            ['branch_id' => $branchId, 'product_id' => $productId],
            ['quantity' => $fallbackQuantity, 'warehouse_id' => $warehouse?->id],
        );

        return Inventory::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Resolve the "Gudang Utama" warehouse for a given branch.
     * Returns null gracefully when the warehouses table has no row yet
     * (e.g. during test bootstrap before the migration has seeded data).
     */
    private function resolveWarehouseForBranch(int $branchId): ?Warehouse
    {
        return Warehouse::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('name', 'Gudang Utama')
            ->first()
            ?? Warehouse::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->orderBy('id')
                ->first();
    }

    /**
     * @param  array<int,array{product_id:int|string,quantity:int|string,discount_amount?:float|int|string|null,price?:float|int|string|null}>  $items
     * @return Collection<int,array{product_id:int,quantity:string,discount_amount:string,price:?string}>
     */
    private function normaliseItems(array $items): Collection
    {
        return collect($items)
            ->groupBy('product_id')
            ->map(fn (Collection $lines) => [
                'product_id' => (int) $lines->first()['product_id'],
                'quantity' => DecimalQuantity::sum($lines->pluck('quantity')),
                'discount_amount' => $lines->reduce(
                    fn (string $carry, array $line) => bcadd($carry, $this->money($line['discount_amount'] ?? 0), 2),
                    '0.00',
                ),
                'price' => $this->sharedLinePrice($lines),
            ])
            ->values();
    }

    /**
     * Harga eksplisit dipakai saat koreksi nota, supaya perubahan katalog tidak mengubah harga historis.
     * Checkout kasir tidak mengirim harga, jadi nilainya tetap diambil dari katalog.
     *
     * @param  Collection<int, array<string, mixed>>  $lines
     */
    private function sharedLinePrice(Collection $lines): ?string
    {
        $specified = $lines->filter(function (array $line): bool {
            return array_key_exists('price', $line) && $line['price'] !== null && $line['price'] !== '';
        });

        if ($specified->isEmpty()) {
            return null;
        }

        if ($specified->count() !== $lines->count()) {
            throw ValidationException::withMessages([
                'items' => ['Harga jual harus diisi di setiap baris produk yang sama.'],
            ]);
        }

        $prices = $specified
            ->map(fn (array $line) => $this->money($line['price']))
            ->unique()
            ->values();

        if ($prices->count() !== 1) {
            throw ValidationException::withMessages([
                'items' => ['Satu produk tidak boleh punya dua harga berbeda dalam nota yang sama.'],
            ]);
        }

        return $prices->first();
    }

    private function ensureMaster(User $actor): void
    {
        if (! $actor->isMaster()) {
            throw ValidationException::withMessages([
                'sale' => ['Hanya akun master yang dapat memperbaiki transaksi penjualan.'],
            ]);
        }
    }

    private function assertCorrectable(Sale $sale): void
    {
        $reason = $sale->correctionLockReason();

        if ($reason !== null) {
            throw ValidationException::withMessages([
                'sale' => [$reason],
            ]);
        }
    }

    /**
     * Kembalikan kuantitas nota ke baris stok cabang yang sama dengan saat barang keluar.
     */
    private function restorePostedStock(Sale $sale): void
    {
        foreach ($sale->items as $item) {
            $quantity = DecimalQuantity::normalize($item->quantity);

            if (DecimalQuantity::compare($quantity, '0') <= 0) {
                continue;
            }

            $product = Product::withoutGlobalScopes()
                ->withTrashed()
                ->whereKey($item->product_id)
                ->lockForUpdate()
                ->first();

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => ['Produk pada nota ini sudah tidak ada, sehingga stok tidak bisa dikembalikan.'],
                ]);
            }

            $inventory = $this->lockInventory((int) $sale->branch_id, (int) $product->id, 0);
            $inventory->increment('quantity', $quantity);
            $product->increment('stock', $quantity);
        }
    }

    private function removePosJournal(Sale $sale): void
    {
        $headers = JournalHeader::query()
            ->where('branch_id', $sale->branch_id)
            ->where('reference_number', $sale->receipt_number)
            ->where('description', 'POS Sale')
            ->get();

        if ($headers->isEmpty()) {
            return;
        }

        if (Schema::hasTable('journal_entries') && Schema::hasColumn('journal_entries', 'legacy_journal_header_id')) {
            $linked = DB::table('journal_entries')
                ->whereIn('legacy_journal_header_id', $headers->pluck('id'))
                ->exists();

            if ($linked) {
                throw ValidationException::withMessages([
                    'sale' => ['Jurnal penjualan ini sudah masuk buku besar tetap, sehingga nota tidak bisa diubah atau dihapus dari riwayat.'],
                ]);
            }
        }

        foreach ($headers as $header) {
            $header->journalLines()->delete();
            $header->delete();
        }
    }

    /**
     * Kasir memakai cabang sendiri. Master boleh menunjuk cabang kasir yang sedang dioperasikan.
     *
     * @param  array<string, mixed>  $data
     */
    private function operatingBranchId(User $actor, array $data): int
    {
        $branchId = (int) $actor->branch_id;

        if ($actor->isMaster() && ! empty($data['branch_id'])) {
            $branchId = (int) $data['branch_id'];
        }

        if ($branchId <= 0 || ! Branch::query()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => ['Pilih cabang sebelum mencatat penjualan.'],
            ]);
        }

        return $branchId;
    }

    public function generateReceiptNumber(): string
    {
        do {
            $receipt = 'INV-'.now()->format('Ymd').'-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        } while (Sale::withoutGlobalScopes()->where('receipt_number', $receipt)->exists());

        return $receipt;
    }

    /**
     * Normalise a price or amount to a DECIMAL(15,2) string, rounding half away from zero.
     */
    private function money(string|int|float|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '0.00';
        }

        $value = is_float($amount)
            ? number_format($amount, 3, '.', '')
            : trim((string) $amount);

        $half = str_starts_with($value, '-') ? '-0.005' : '0.005';

        return bcadd(bcadd($value, $half, 3), '0', 2);
    }

    private function toCents(string|int|float $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function fromCents(int $cents): string
    {
        return bcdiv((string) $cents, '100', 2);
    }
}
