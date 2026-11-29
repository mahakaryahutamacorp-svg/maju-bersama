<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\JournalHeader;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\TaxAuditLog;
use App\Models\TaxPeriod;
use App\Models\TaxPeriodItem;
use App\Models\User;
use App\Services\Tax\TaxCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $otherBranch;

    private User $master;

    private User $admin;

    private User $cashier;

    private Product $product;

    private ChartOfAccount $account;

    private Sale $sale;

    private SalesReturn $salesReturn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'code' => 'CBG-PAJAK',
            'name' => 'Toko Maju Bersama Mama',
            'is_active' => true,
            'tax_enabled' => true,
            'tax_rate' => '11.00',
        ]);
        $this->otherBranch = Branch::create([
            'code' => 'CBG-LAIN',
            'name' => 'Toko Maju Bersama ABI',
            'is_active' => true,
        ]);

        $this->master = User::factory()->create(['role' => 'master', 'branch_id' => $this->branch->id]);
        $this->admin = User::factory()->create(['role' => 'admin', 'branch_id' => $this->branch->id]);
        $this->cashier = User::factory()->create(['role' => 'cashier', 'branch_id' => $this->branch->id]);

        $category = Category::create(['name' => 'Pupuk Pajak', 'catalog' => 'pupuk']);
        $this->product = Product::create([
            'branch_id' => $this->branch->id,
            'category_id' => $category->id,
            'sku' => 'PAJAK-1',
            'name' => 'Pupuk Uji Pajak',
            'unit' => 'sak',
            'purchase_price' => 10000,
            'selling_price' => 111000,
            'is_taxable' => true,
        ]);
        $this->account = ChartOfAccount::create([
            'code' => '1110',
            'name' => 'Kas',
            'type' => 'asset',
        ]);

        $this->sale = $this->makeSale($this->branch, 'INV-PAJAK-1', '111000.00', '500.00', '1500.00', '100000.00', '11000.00');
        $this->salesReturn = $this->makeReturn($this->branch, $this->sale);

        $header = JournalHeader::create([
            'branch_id' => $this->branch->id,
            'user_id' => $this->master->id,
            'transaction_date' => '2026-11-10',
            'reference_number' => 'INV-PAJAK-1',
            'description' => 'POS Sale',
        ]);
        JournalLine::create([
            'journal_header_id' => $header->id,
            'chart_of_account_id' => $this->account->id,
            'debit' => '111000.00',
            'credit' => '0.00',
            'memo' => 'Kas',
        ]);

        $entity = Entity::create([
            'code' => 'MB-PAJAK',
            'legal_name' => 'Maju Bersama – Jaringan Ritel Pupuk',
        ]);
        DB::table('accounting_periods')->insert([
            'entity_id' => $entity->id,
            'branch_id' => $this->branch->id,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_snapshot_splits_gross_discount_return_and_umkm_half_percent(): void
    {
        $period = $this->openPeriod();
        $summary = app(TaxCalculationService::class)->summarize($period);

        $this->assertSame('113000.00', $summary['omzet_kotor']);
        $this->assertSame('2000.00', $summary['potongan']);
        $this->assertSame('11100.00', $summary['retur']);
        $this->assertSame('99900.00', $summary['omzet_bersih']);
        $this->assertSame('90000.00', $summary['dpp_efektif']);
        $this->assertSame('0.00', $summary['ppn']);
        $this->assertSame('499.50', $summary['estimasi_pph']);
        $this->assertSame('CV. Maju Bersama', $period->legal_name);

        $this->actingAs($this->master)
            ->get(route('backoffice.tax.show', $period))
            ->assertOk()
            ->assertSee('CV. Maju Bersama')
            ->assertSee('Toko Maju Bersama Mama')
            ->assertSee('Rp 499,50')
            ->assertSee('INV-PAJAK-1');
    }

    public function test_value_edits_keep_original_snapshot_and_do_not_touch_live_books(): void
    {
        $before = $this->liveTables();
        $period = $this->openPeriod();
        $item = $this->saleLine($period);

        $this->actingAs($this->master)->put(route('backoffice.tax.items.update', [$period, $item]), [
            'adjusted_gross' => '113000',
            'adjusted_discount' => '2000',
            'adjusted_net' => '111000',
            'adjusted_dpp' => '50000',
            'adjusted_tax' => '11000',
            'adjusted_exempt' => '0',
            'reason' => 'Koreksi DPP simulasi',
        ])->assertRedirect();

        $item->refresh();
        $this->assertSame('100000.00', $item->original_dpp);
        $this->assertSame('50000.00', $item->adjusted_dpp);
        $this->assertSame($before, $this->liveTables());

        $this->actingAs($this->master)->put(route('backoffice.tax.settings.update', $period), [
            'legal_name' => 'CV. Maju Bersama',
            'scheme' => 'custom',
            'base_mode' => 'dpp',
            'pph_rate' => '1',
            'ppn_rate' => '0',
            'ppn_mode' => 'none',
        ])->assertRedirect();

        $summary = app(TaxCalculationService::class)->summarize($period->refresh());
        $this->assertSame('40000.00', $summary['dpp_efektif']);
        $this->assertSame('400.00', $summary['estimasi_pph']);
        $this->assertTrue(TaxAuditLog::query()->where('action', 'settings_updated')->exists());
        $this->assertSame($before, $this->liveTables());
    }

    public function test_manual_rows_and_adjustments_can_be_added_and_soft_deleted(): void
    {
        $before = $this->liveTables();
        $period = $this->openPeriod();

        $this->actingAs($this->master)->post(route('backoffice.tax.manual-items.store', $period), [
            'line_role' => 'income',
            'document_date' => '2026-11-20',
            'document_number' => 'CATATAN-1',
            'gross' => '10000',
            'discount' => '0',
            'net' => '10000',
            'dpp' => '8000',
            'tax' => '0',
            'reason' => 'Pemasukan di luar nota',
        ])->assertRedirect();

        $this->actingAs($this->master)->post(route('backoffice.tax.adjustments.store', $period), [
            'direction' => 'increase',
            'amount' => '5000',
            'effect' => 'omzet',
            'reason' => 'Koreksi omzet',
        ])->assertRedirect();

        $summary = app(TaxCalculationService::class)->summarize($period->refresh());
        $this->assertSame('114900.00', $summary['omzet_bersih']);
        $this->assertSame('574.50', $summary['estimasi_pph']);

        $manual = TaxPeriodItem::query()->where('document_number', 'CATATAN-1')->firstOrFail();
        $this->actingAs($this->master)
            ->delete(route('backoffice.tax.items.destroy', [$period, $manual]))
            ->assertRedirect();
        $this->assertSoftDeleted('tax_period_items', ['id' => $manual->id]);

        $adjustment = $period->adjustments()->firstOrFail();
        $this->actingAs($this->master)
            ->delete(route('backoffice.tax.adjustments.destroy', [$period, $adjustment]))
            ->assertRedirect();
        $this->assertSoftDeleted('tax_adjustments', ['id' => $adjustment->id]);

        $summary = app(TaxCalculationService::class)->summarize($period->refresh());
        $this->assertSame('99900.00', $summary['omzet_bersih']);
        $this->assertSame('499.50', $summary['estimasi_pph']);
        $this->assertSame($before, $this->liveTables());
    }

    public function test_pos_lines_are_excluded_instead_of_deleted(): void
    {
        $period = $this->openPeriod();
        $item = $this->saleLine($period);

        $this->actingAs($this->master)
            ->delete(route('backoffice.tax.items.destroy', [$period, $item]))
            ->assertSessionHasErrors('item');
        $this->assertDatabaseHas('tax_period_items', ['id' => $item->id, 'deleted_at' => null]);

        $this->actingAs($this->master)->post(route('backoffice.tax.items.inclusion', $period), [
            'item_ids' => [$item->id],
            'action' => 'exclude',
            'reason' => 'Bukan objek pajak',
        ])->assertRedirect();

        $summary = app(TaxCalculationService::class)->summarize($period->refresh());
        $this->assertSame('0.00', $summary['penjualan_tertarik']);
        $this->assertSame('-11100.00', $summary['omzet_bersih']);

        $this->actingAs($this->master)->post(route('backoffice.tax.items.inclusion', $period), [
            'item_ids' => [$item->id],
            'action' => 'include',
        ])->assertRedirect();

        $summary = app(TaxCalculationService::class)->summarize($period->refresh());
        $this->assertSame('99900.00', $summary['omzet_bersih']);
        $this->assertSame('111000.00', (string) $this->sale->refresh()->total_amount);
    }

    public function test_ppn_can_use_stored_cashier_tax_or_a_custom_rate(): void
    {
        $period = $this->openPeriod([
            'scheme' => 'pembukuan',
            'base_mode' => 'dpp',
            'ppn_mode' => 'stored',
            'pph_rate' => '0',
            'ppn_rate' => '11',
        ]);

        $summary = app(TaxCalculationService::class)->summarize($period);
        $this->assertSame('9900.00', $summary['ppn']);
        $this->assertSame('0.00', $summary['estimasi_pph']);

        $this->actingAs($this->master)->put(route('backoffice.tax.settings.update', $period), [
            'legal_name' => 'CV. Maju Bersama',
            'scheme' => 'pembukuan',
            'base_mode' => 'dpp',
            'pph_rate' => '0',
            'ppn_rate' => '10',
            'ppn_mode' => 'recalculated',
        ])->assertRedirect();

        $summary = app(TaxCalculationService::class)->summarize($period->refresh());
        $this->assertSame('9000.00', $summary['ppn']);
        $this->assertSame('90000.00', $summary['dasar']);
    }

    public function test_sync_adds_new_sales_without_overwriting_excluded_lines(): void
    {
        $period = $this->openPeriod();
        $original = $this->saleLine($period);
        $this->actingAs($this->master)->post(route('backoffice.tax.items.inclusion', $period), [
            'item_ids' => [$original->id],
            'action' => 'exclude',
            'reason' => 'Ditahan',
        ]);

        $this->makeSale($this->branch, 'INV-PAJAK-2', '50000.00', '0.00', '0.00', '45045.05', '4954.95');
        $saleTotal = (string) Sale::query()->findOrFail($this->sale->id)->total_amount;

        $this->actingAs($this->master)->post(route('backoffice.tax.sync', $period))->assertRedirect();

        $original->refresh();
        $this->assertSame('excluded', $original->inclusion_status);
        $this->assertNotNull(TaxPeriodItem::query()->where('document_number', 'INV-PAJAK-2')->first());
        $this->assertSame($saleTotal, (string) $this->sale->refresh()->total_amount);
    }

    public function test_sync_does_not_overwrite_a_touched_line_when_the_cashier_amount_changes(): void
    {
        $period = $this->openPeriod();
        $item = $this->saleLine($period);
        $journalDebit = (string) JournalLine::query()->value('debit');

        $this->actingAs($this->master)->put(route('backoffice.tax.items.update', [$period, $item]), [
            'adjusted_gross' => '113000',
            'adjusted_discount' => '2000',
            'adjusted_net' => '50000',
            'adjusted_dpp' => '100000',
            'adjusted_tax' => '11000',
            'adjusted_exempt' => '0',
            'reason' => 'Simulasi lebih rendah',
        ]);

        DB::table('sales')->where('id', $this->sale->id)->update(['total_amount' => '120000.00']);
        $this->actingAs($this->master)->post(route('backoffice.tax.sync', $period))->assertRedirect();

        $item->refresh();
        $this->assertSame('conflict', $item->sync_status);
        $this->assertSame('50000.00', $item->adjusted_net);
        $this->assertSame(0, bccomp(
            '120000.00',
            (string) DB::table('sales')->where('id', $this->sale->id)->value('total_amount'),
            2,
        ));
        $this->assertSame($journalDebit, (string) JournalLine::query()->value('debit'));
    }

    public function test_locked_period_rejects_edits_until_reopened(): void
    {
        $period = $this->openPeriod();
        $item = $this->saleLine($period);

        $this->actingAs($this->admin)->post(route('backoffice.tax.lock', $period))->assertRedirect();
        $this->actingAs($this->admin)->put(route('backoffice.tax.items.update', [$period, $item]), [
            'adjusted_gross' => '1',
            'adjusted_discount' => '0',
            'adjusted_net' => '1',
            'adjusted_dpp' => '1',
            'adjusted_tax' => '0',
            'adjusted_exempt' => '0',
            'reason' => 'Tidak boleh',
        ])->assertSessionHasErrors('period');

        $this->actingAs($this->admin)->post(route('backoffice.tax.reopen', $period))->assertRedirect();
        $this->actingAs($this->admin)->put(route('backoffice.tax.items.update', [$period, $item]), [
            'adjusted_gross' => '113000',
            'adjusted_discount' => '2000',
            'adjusted_net' => '111000',
            'adjusted_dpp' => '100000',
            'adjusted_tax' => '11000',
            'adjusted_exempt' => '0',
            'reason' => 'Setelah dibuka',
        ])->assertRedirect();
        $this->assertSame('111000.00', $item->refresh()->adjusted_net);
    }

    public function test_branch_admin_cannot_read_another_branch_and_cashier_is_forbidden(): void
    {
        $period = $this->openPeriod();
        $otherAdmin = User::factory()->create(['role' => 'admin', 'branch_id' => $this->otherBranch->id]);

        $this->actingAs($otherAdmin)->get(route('backoffice.tax.show', $period))->assertNotFound();
        $this->actingAs($this->cashier)->get(route('backoffice.tax.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('backoffice.tax.index'))->assertRedirect(route('login'));

        $this->actingAs($this->admin)
            ->get(route('backoffice.tax.show', $period))
            ->assertOk()
            ->assertDontSee('name="branch_id"', false);
    }

    public function test_only_master_can_build_a_combined_branch_worksheet(): void
    {
        $this->makeSale($this->otherBranch, 'INV-ABI-1', '20000.00', '0.00', '0.00', '18018.02', '1981.98', '2026-11-11 09:00:00');

        $combined = $this->openPeriod(['branch_id' => null]);
        $this->assertSame('all', $combined->scope_key);
        $this->assertNull($combined->branch_id);
        $numbers = TaxPeriodItem::withoutGlobalScopes()->where('tax_period_id', $combined->id)->pluck('document_number');
        $this->assertTrue($numbers->contains('INV-PAJAK-1'));
        $this->assertTrue($numbers->contains('INV-ABI-1'));

        $this->actingAs($this->otherBranchAdmin())->get(route('backoffice.tax.show', $combined))->assertNotFound();

        $this->actingAs($this->admin)->post(route('backoffice.tax.store'), [
            'period_mode' => 'custom',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'scheme' => 'pph_final_umkm',
        ])->assertRedirect();

        $own = TaxPeriod::query()->where('scope_key', 'branch:'.$this->branch->id)->whereDate('period_start', '2026-11-01')->firstOrFail();
        $ownNumbers = TaxPeriodItem::withoutGlobalScopes()->where('tax_period_id', $own->id)->pluck('document_number');
        $this->assertTrue($ownNumbers->contains('INV-PAJAK-1'));
        $this->assertFalse($ownNumbers->contains('INV-ABI-1'));
    }

    public function test_csv_and_print_identify_cv_maju_bersama_and_the_branch(): void
    {
        $period = $this->openPeriod();

        $csv = $this->actingAs($this->master)->get(route('backoffice.tax.export', $period));
        $csv->assertOk();
        $content = $csv->streamedContent();
        $this->assertStringContainsString('CV. Maju Bersama', $content);
        $this->assertStringContainsString('Toko Maju Bersama Mama', $content);
        $this->assertStringContainsString('INV-PAJAK-1', $content);
        $this->assertStringContainsString('499.50', $content);

        $this->actingAs($this->master)
            ->get(route('backoffice.tax.print', $period))
            ->assertOk()
            ->assertSee('CV. Maju Bersama')
            ->assertSee('Toko Maju Bersama Mama')
            ->assertSee('Rp 499,50');
    }

    private function openPeriod(array $extra = []): TaxPeriod
    {
        $payload = array_merge([
            'branch_id' => $this->branch->id,
            'period_mode' => 'month',
            'month' => 11,
            'year' => 2026,
            'scheme' => 'pph_final_umkm',
            'base_mode' => 'omzet_bersih',
            'ppn_mode' => 'none',
            'pph_rate' => '0.5',
            'ppn_rate' => '0',
        ], $extra);

        if (array_key_exists('branch_id', $extra) && $extra['branch_id'] === null) {
            unset($payload['branch_id']);
        }

        $this->actingAs($this->master)
            ->post(route('backoffice.tax.store'), $payload)
            ->assertRedirect();

        return TaxPeriod::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function saleLine(TaxPeriod $period): TaxPeriodItem
    {
        return TaxPeriodItem::withoutGlobalScopes()
            ->where('tax_period_id', $period->id)
            ->where('source_type', 'sale')
            ->where('source_id', $this->sale->id)
            ->firstOrFail();
    }

    private function makeSale(
        Branch $branch,
        string $receipt,
        string $total,
        string $headerDiscount,
        string $lineDiscount,
        string $dpp,
        string $tax,
        string $createdAt = '2026-11-10 10:00:00',
    ): Sale {
        $sale = Sale::create([
            'branch_id' => $branch->id,
            'receipt_number' => $receipt,
            'total_amount' => $total,
            'discount_amount' => $headerDiscount,
            'subtotal_non_tax' => '0.00',
            'dpp_taxable' => $dpp,
            'tax_total' => $tax,
            'payment_method' => 'cash',
            'status' => 'completed',
            'created_by' => $this->master->id,
        ]);
        $sale->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->save();

        $productId = $branch->is($this->branch)
            ? $this->product->id
            : Product::withoutGlobalScopes()->where('branch_id', $branch->id)->value('id');

        if ($productId === null) {
            $categoryId = Category::query()->where('name', 'Pupuk Pajak')->value('id');
            $productId = Product::create([
                'branch_id' => $branch->id,
                'category_id' => $categoryId,
                'sku' => 'PAJAK-'.$branch->id,
                'name' => 'Pupuk '.$branch->code,
                'unit' => 'sak',
                'purchase_price' => 1000,
                'selling_price' => $total,
                'is_taxable' => true,
            ])->id;
        }

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $productId,
            'quantity' => 1,
            'price' => $total,
            'discount_amount' => $lineDiscount,
            'subtotal' => $total,
            'is_taxable' => true,
            'tax_rate' => '11.00',
            'dpp_amount' => $dpp,
            'tax_amount' => $tax,
        ]);

        return $sale;
    }

    private function makeReturn(Branch $branch, Sale $sale): SalesReturn
    {
        $return = SalesReturn::create([
            'branch_id' => $branch->id,
            'sale_id' => $sale->id,
            'user_id' => $this->master->id,
            'customer_name' => 'Pelanggan Uji',
            'return_date' => '2026-11-12',
            'reference_number' => 'SR-PAJAK-1',
            'refund_method' => 'cash',
            'chart_of_account_id' => $this->account->id,
            'total_amount' => '11100.00',
            'total_cost' => '0.00',
            'status' => 'completed',
            'reason' => 'Barang dikembalikan',
        ]);

        SalesReturnItem::create([
            'sales_return_id' => $return->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => '11100.00',
            'unit_cost' => '0.00',
            'subtotal' => '11100.00',
            'dpp_amount' => '10000.00',
            'tax_amount' => '1100.00',
            'subtotal_cost' => '0.00',
        ]);

        return $return;
    }

    private function otherBranchAdmin(): User
    {
        return User::factory()->create([
            'role' => 'manager',
            'branch_id' => $this->otherBranch->id,
        ]);
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function liveTables(): array
    {
        $tables = [
            'sales',
            'sale_items',
            'sales_returns',
            'sales_return_items',
            'journal_headers',
            'journal_lines',
            'accounting_periods',
        ];

        $snapshot = [];
        foreach ($tables as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }
}
