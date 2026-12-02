<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\PriceLevel;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_price_levels_are_seeded_with_expected_defaults(): void
    {
        $this->assertDatabaseCount('price_levels', 3);

        $eceran = PriceLevel::where('name', 'Harga Eceran')->first();
        $this->assertNotNull($eceran);
        $this->assertTrue($eceran->is_default);
        $this->assertTrue($eceran->is_active);

        $grosir = PriceLevel::where('name', 'Harga Grosir')->first();
        $this->assertNotNull($grosir);
        $this->assertFalse($grosir->is_default);
        $this->assertTrue($grosir->is_active);

        $member = PriceLevel::where('name', 'Harga Member')->first();
        $this->assertNotNull($member);
        $this->assertFalse($member->is_default);
        $this->assertTrue($member->is_active);
    }

    public function test_product_prices_relation_and_get_price_fallback(): void
    {
        $branch = Branch::create(['name' => 'Branch Test', 'code' => 'BT1']);
        $category = Category::create(['name' => 'General']);

        $product = Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => 'TEST-001',
            'name' => 'Item Testing',
            'purchase_price' => 10000,
            'selling_price' => 15000,
            'stock' => 10,
        ]);

        $grosirLevel = PriceLevel::where('name', 'Harga Grosir')->first();
        $memberLevel = PriceLevel::where('name', 'Harga Member')->first();

        // Initially no tiered prices entered
        $this->assertEquals('15000.00', $product->getPrice());
        $this->assertEquals('15000.00', $product->getPrice(null));
        $this->assertEquals('15000.00', $product->getPrice($grosirLevel->id)); // falls back to selling_price

        // Add a price for Grosir
        ProductPrice::create([
            'product_id' => $product->id,
            'price_level_id' => $grosirLevel->id,
            'price' => 13500,
        ]);

        // Fresh instance without eager loading
        $freshProduct = Product::withoutGlobalScopes()->find($product->id);
        $this->assertEquals('13500.00', $freshProduct->getPrice($grosirLevel->id));
        $this->assertEquals('15000.00', $freshProduct->getPrice($memberLevel->id)); // still falls back

        // Instance with eager loaded productPrices
        $loadedProduct = Product::withoutGlobalScopes()->with('productPrices')->find($product->id);
        $this->assertTrue($loadedProduct->relationLoaded('productPrices'));
        $this->assertEquals('13500.00', $loadedProduct->getPrice($grosirLevel->id));
        $this->assertEquals('15000.00', $loadedProduct->getPrice($memberLevel->id));
    }

    public function test_product_price_unique_constraint(): void
    {
        $branch = Branch::create(['name' => 'Branch Test', 'code' => 'BT2']);
        $category = Category::create(['name' => 'General']);

        $product = Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => 'TEST-002',
            'name' => 'Item Unique',
            'purchase_price' => 10000,
            'selling_price' => 20000,
            'stock' => 5,
        ]);

        $level = PriceLevel::first();

        ProductPrice::create([
            'product_id' => $product->id,
            'price_level_id' => $level->id,
            'price' => 20000,
        ]);

        $this->expectException(QueryException::class);

        ProductPrice::create([
            'product_id' => $product->id,
            'price_level_id' => $level->id,
            'price' => 19000,
        ]);
    }

    public function test_cascade_delete_on_product(): void
    {
        $branch = Branch::create(['name' => 'Branch Test', 'code' => 'BT3']);
        $category = Category::create(['name' => 'General']);

        $product = Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => 'TEST-003',
            'name' => 'Item Delete Cascade',
            'purchase_price' => 10000,
            'selling_price' => 20000,
            'stock' => 5,
        ]);

        $level = PriceLevel::first();

        ProductPrice::create([
            'product_id' => $product->id,
            'price_level_id' => $level->id,
            'price' => 20000,
        ]);

        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'price_level_id' => $level->id,
        ]);

        $product->delete();

        $this->assertDatabaseMissing('product_prices', [
            'product_id' => $product->id,
        ]);
    }

    public function test_product_create_and_edit_page_renders_price_levels(): void
    {
        $branch = Branch::create(['name' => 'Branch Test', 'code' => 'BT4']);
        $category = Category::create(['name' => 'General']);
        $admin = User::factory()->create([
            'branch_id' => $branch->id,
            'role' => 'master',
        ]);

        $createResponse = $this->actingAs($admin)->get(route('backoffice.products.create'));
        $createResponse->assertStatus(200);
        $createResponse->assertSee('Penetapan Tingkat Harga');
        $createResponse->assertSee('Harga Eceran');
        $createResponse->assertSee('Harga Grosir');
        $createResponse->assertSee('Harga Member');

        $product = Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => 'TEST-EDIT-01',
            'name' => 'Item To Edit',
            'purchase_price' => 10000,
            'selling_price' => 25000,
            'stock' => 10,
        ]);

        $editResponse = $this->actingAs($admin)->get(route('backoffice.products.edit', $product->id));
        $editResponse->assertStatus(200);
        $editResponse->assertSee('Penetapan Tingkat Harga');
        $editResponse->assertSee('Harga Eceran');
        $editResponse->assertSee('25000');
    }

    public function test_product_store_with_tiered_prices_syncs_product_prices_and_selling_price(): void
    {
        $branch = Branch::create(['name' => 'Branch Test', 'code' => 'BT5']);
        $category = Category::create(['name' => 'General']);
        $admin = User::factory()->create([
            'branch_id' => $branch->id,
            'role' => 'master',
        ]);

        $eceran = PriceLevel::where('name', 'Harga Eceran')->first();
        $grosir = PriceLevel::where('name', 'Harga Grosir')->first();
        $member = PriceLevel::where('name', 'Harga Member')->first();

        $response = $this->actingAs($admin)->post(route('backoffice.products.store'), [
            'name' => 'Produk Multi Tier',
            'sku' => 'SKU-TIER-01',
            'category_id' => $category->id,
            'purchase_price' => 20000,
            'prices' => [
                $eceran->id => 30000,
                $grosir->id => 27000,
                $member->id => 28500,
            ],
            'stock' => 15,
        ]);

        $response->assertRedirect(route('backoffice.products.index'));

        $product = Product::withoutGlobalScopes()->where('sku', 'SKU-TIER-01')->first();
        $this->assertNotNull($product);
        // selling_price fallback populated with Harga Eceran
        $this->assertEquals('30000.00', $product->selling_price);

        // Product prices synced
        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'price_level_id' => $eceran->id,
            'price' => 30000,
        ]);
        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'price_level_id' => $grosir->id,
            'price' => 27000,
        ]);
        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'price_level_id' => $member->id,
            'price' => 28500,
        ]);

        // getPrice() helper
        $this->assertEquals('30000.00', $product->getPrice());
        $this->assertEquals('27000.00', $product->getPrice($grosir->id));
        $this->assertEquals('28500.00', $product->getPrice($member->id));
    }

    public function test_product_update_with_tiered_prices_updates_and_deletes_cleared_tiers(): void
    {
        $branch = Branch::create(['name' => 'Branch Test', 'code' => 'BT6']);
        $category = Category::create(['name' => 'General']);
        $admin = User::factory()->create([
            'branch_id' => $branch->id,
            'role' => 'master',
        ]);

        $eceran = PriceLevel::where('name', 'Harga Eceran')->first();
        $grosir = PriceLevel::where('name', 'Harga Grosir')->first();

        $product = Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => 'SKU-UPDATE-01',
            'name' => 'Produk Awal',
            'purchase_price' => 10000,
            'selling_price' => 15000,
            'stock' => 10,
        ]);

        ProductPrice::create(['product_id' => $product->id, 'price_level_id' => $eceran->id, 'price' => 15000]);
        ProductPrice::create(['product_id' => $product->id, 'price_level_id' => $grosir->id, 'price' => 13000]);

        // Update: increase Eceran to 16000, clear Grosir (empty string)
        $response = $this->actingAs($admin)->put(route('backoffice.products.update', $product->id), [
            'name' => 'Produk Terupdate',
            'sku' => 'SKU-UPDATE-01',
            'category_id' => $category->id,
            'purchase_price' => 11000,
            'prices' => [
                $eceran->id => 16000,
                $grosir->id => '',
            ],
        ]);

        $response->assertRedirect(route('backoffice.products.index'));

        $freshProduct = Product::withoutGlobalScopes()->find($product->id);
        $this->assertEquals('16000.00', $freshProduct->selling_price);

        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'price_level_id' => $eceran->id,
            'price' => 16000,
        ]);

        // Cleared tier deleted
        $this->assertDatabaseMissing('product_prices', [
            'product_id' => $product->id,
            'price_level_id' => $grosir->id,
        ]);
    }

    public function test_product_index_displays_each_selling_price(): void
    {
        $branch = Branch::create(['name' => 'Branch Test', 'code' => 'BT7']);
        $category = Category::create(['name' => 'General']);
        $admin = User::factory()->create([
            'branch_id' => $branch->id,
            'role' => 'admin',
        ]);

        $eceran = PriceLevel::where('name', 'Harga Eceran')->first();
        $grosir = PriceLevel::where('name', 'Harga Grosir')->first();
        $umum = CustomerGroup::create(['name' => 'Umum/Retail']);
        $petani = CustomerGroup::create(['name' => 'Petani']);
        CustomerGroup::create(['name' => 'Grosir']);

        $product = Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => 'MULTI-01',
            'name' => 'Produk Multi Price Tiered',
            'purchase_price' => 10000,
            'selling_price' => 20000,
            'stock' => 10,
        ]);
        ProductPrice::create(['product_id' => $product->id, 'price_level_id' => $eceran->id, 'price' => 40000]);
        ProductPrice::create(['product_id' => $product->id, 'price_level_id' => $grosir->id, 'price' => 32000]);
        ProductPrice::create(['product_id' => $product->id, 'customer_group_id' => $umum->id, 'price' => 38000]);
        ProductPrice::create(['product_id' => $product->id, 'customer_group_id' => $petani->id, 'price' => 35000]);

        $response = $this->actingAs($admin)->get(route('backoffice.products.index'));
        $response->assertOk();
        $response->assertSee('Produk Multi Price Tiered');
        $response->assertSee('Grosir');
        $response->assertSee('Umum');
        $response->assertSee('Ecer');
        $response->assertSee('Petani');
        $response->assertSee('Rp 32.000');
        $response->assertSee('Rp 38.000');
        $response->assertSee('Rp 40.000');
        $response->assertSee('Rp 35.000');
        $response->assertSee('Cetak Katalog');
        $response->assertDontSee('(+ Multi Harga)');
    }

    public function test_catalog_print_includes_only_the_chosen_prices(): void
    {
        [$admin, $product] = $this->pricedCatalogProduct();

        $grosirOnly = $this->actingAs($admin)->get(route('backoffice.products.print', [
            'prices' => ['grosir'],
        ]));
        $grosirOnly->assertOk();
        $grosirOnly->assertSee('Produk Multi Price Tiered');
        $grosirOnly->assertSee('Harga Grosir');
        $grosirOnly->assertSee('Rp 32.000');
        $grosirOnly->assertDontSee('Harga Umum');
        $grosirOnly->assertDontSee('Harga Ecer');
        $grosirOnly->assertDontSee('Harga Petani');
        $grosirOnly->assertDontSee('Rp 40.000');
        $grosirOnly->assertDontSee('Rp 38.000');
        $grosirOnly->assertDontSee('Rp 35.000');
        $grosirOnly->assertDontSee('Harga Beli');

        $ecerOnly = $this->actingAs($admin)->get(route('backoffice.products.print', [
            'prices' => ['ecer'],
        ]));
        $ecerOnly->assertOk();
        $ecerOnly->assertSee('Harga Ecer');
        $ecerOnly->assertSee('Rp 40.000');
        $ecerOnly->assertDontSee('Harga Grosir');
        $ecerOnly->assertDontSee('Rp 32.000');

        $combined = $this->actingAs($admin)->get(route('backoffice.products.print', [
            'prices' => ['ecer', 'grosir'],
        ]));
        $combined->assertOk();
        $combined->assertSee('Harga Grosir');
        $combined->assertSee('Harga Ecer');
        $combined->assertSee('Rp 32.000');
        $combined->assertSee('Rp 40.000');
        $combined->assertDontSee('Harga Petani');
        $combined->assertDontSee('Rp 35.000');
        $combined->assertDontSee((string) $product->purchase_price);
    }

    public function test_catalog_print_keeps_the_catalog_filters_and_branch_scope(): void
    {
        [$admin, $branch, $category] = $this->catalogStaff();
        $otherBranch = Branch::create(['name' => 'Cabang Lain', 'code' => 'CL1']);
        $this->pricedCatalogProduct($admin, $branch, $category, 'Pupuk Terpilih', 'PILIH-1');
        Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => 'LAIN-1',
            'name' => 'Produk Tidak Ikut Cetak',
            'purchase_price' => 1000,
            'selling_price' => 2000,
            'stock' => 1,
        ]);
        Product::withoutGlobalScopes()->create([
            'branch_id' => $otherBranch->id,
            'category_id' => $category->id,
            'sku' => 'CABANG-LAIN',
            'name' => 'Produk Cabang Lain',
            'purchase_price' => 1000,
            'selling_price' => 9000,
            'stock' => 1,
        ]);

        $this->actingAs($admin)->get(route('backoffice.products.print', [
            'prices' => ['ecer'],
            'search' => 'Terpilih',
        ]))
            ->assertOk()
            ->assertSee('Pupuk Terpilih')
            ->assertDontSee('Produk Tidak Ikut Cetak')
            ->assertDontSee('Produk Cabang Lain');
    }

    public function test_catalog_print_rejects_an_empty_price_selection(): void
    {
        [$admin] = $this->catalogStaff();

        $this->actingAs($admin)->get(route('backoffice.products.print', [
            'prices' => ['bukan-harga'],
        ]))
            ->assertRedirect(route('backoffice.products.index'))
            ->assertSessionHas('error');
    }

    /**
     * @return array{0: User, 1: Product}
     */
    private function pricedCatalogProduct(?User $admin = null, ?Branch $branch = null, ?Category $category = null, string $name = 'Produk Multi Price Tiered', string $sku = 'MULTI-01'): array
    {
        [$admin, $branch, $category] = $admin === null
            ? $this->catalogStaff()
            : [$admin, $branch, $category];

        $eceran = PriceLevel::where('name', 'Harga Eceran')->first();
        $grosirLevel = PriceLevel::where('name', 'Harga Grosir')->first();
        $umum = CustomerGroup::firstOrCreate(['name' => 'Umum/Retail']);
        $petani = CustomerGroup::firstOrCreate(['name' => 'Petani']);
        CustomerGroup::firstOrCreate(['name' => 'Grosir']);

        $product = Product::withoutGlobalScopes()->create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'sku' => $sku,
            'name' => $name,
            'unit' => 'PCS',
            'purchase_price' => 21000,
            'selling_price' => 20000,
            'stock' => 10,
        ]);
        ProductPrice::create(['product_id' => $product->id, 'price_level_id' => $eceran->id, 'price' => 40000]);
        ProductPrice::create(['product_id' => $product->id, 'price_level_id' => $grosirLevel->id, 'price' => 32000]);
        ProductPrice::create(['product_id' => $product->id, 'customer_group_id' => $umum->id, 'price' => 38000]);
        ProductPrice::create(['product_id' => $product->id, 'customer_group_id' => $petani->id, 'price' => 35000]);

        return [$admin, $product];
    }

    /**
     * @return array{0: User, 1: Branch, 2: Category}
     */
    private function catalogStaff(): array
    {
        $branch = Branch::create(['name' => 'Branch Cetak', 'code' => 'BC1']);
        $category = Category::create(['name' => 'Pestisida']);
        $admin = User::factory()->create([
            'branch_id' => $branch->id,
            'role' => 'admin',
        ]);

        return [$admin, $branch, $category];
    }
}
