<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\PriceLevel;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\MasterCatalogService;
use App\Services\OpeningBalanceService;
use App\Services\ProductService;
use App\Services\StockAdjustmentService;
use App\Support\CatalogSellingPrices;
use App\Support\DecimalQuantity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProductController extends Controller
{
    public function __construct(
        protected ProductService $productService,
        protected MasterCatalogService $masterCatalog,
        protected StockAdjustmentService $stockAdjustmentService,
    ) {}

    /**
     * Display a listing of products.
     */
    public function index(Request $request): View
    {
        $listing = $this->catalogListing($request);

        $products = $listing['query']
            ->withExists(Product::TRANSACTION_RELATIONS)
            ->paginate(15)
            ->withQueryString();

        return view('backoffice.products.index', [
            ...$listing['filters'],
            'products' => $products,
            'catalogPrices' => CatalogSellingPrices::columns(),
        ]);
    }

    /**
     * Lembar cetak katalog. Harga yang ikut dicetak dipilih lewat query prices[].
     */
    public function printCatalog(Request $request): View|RedirectResponse
    {
        $requested = $request->exists('prices')
            ? array_values((array) $request->input('prices', []))
            : null;
        $columns = CatalogSellingPrices::selected($requested);

        if ($requested !== null && $columns === []) {
            return redirect()
                ->route('backoffice.products.index', array_filter(
                    $request->only(['search', 'category_id', 'branch_id', 'tax_status']),
                    fn (mixed $value): bool => $value !== null && $value !== '',
                ))
                ->with('error', 'Pilih minimal satu jenis harga jual untuk dicetak.');
        }

        $listing = $this->catalogListing($request);
        $filters = $listing['filters'];
        $categoryName = $filters['selectedCategoryId']
            ? $filters['categories']->first(
                fn ($category): bool => (string) $category->id === (string) $filters['selectedCategoryId']
            )?->name
            : null;
        $branchName = $filters['selectedBranchId']
            ? $filters['branches']->first(
                fn ($branch): bool => (string) $branch->id === (string) $filters['selectedBranchId']
            )?->name
            : null;

        return view('backoffice.products.print', [
            ...$filters,
            'products' => $listing['query']->get(),
            'catalogPrices' => $columns,
            'printedAt' => now(),
            'printCategoryName' => $categoryName ?? ($filters['selectedCategoryId'] ? 'Kategori terpilih' : 'Semua Kategori'),
            'printBranchName' => $branchName ?? ($filters['isMaster'] ? 'Seluruh Cabang' : ($filters['currentUser']->branch?->name ?? 'Cabang aktif')),
            'showPrintBranchColumn' => $filters['isMaster'] && ! $filters['selectedBranchId'],
        ]);
    }

    /**
     * Query katalog yang sama untuk layar daftar dan lembar cetak.
     *
     * @return array{query: \Illuminate\Database\Eloquent\Builder<Product>, filters: array<string, mixed>}
     */
    private function catalogListing(Request $request): array
    {
        $user = $request->user()->load('branch');
        $isMaster = $user->isMaster();

        $branchId = $isMaster ? $request->input('branch_id') : $user->branch_id;
        $categoryId = $request->input('category_id');
        $search = $request->input('search');
        $canManageCatalog = $user->can('manage-catalog');
        $taxBranch = $branchId ? Branch::query()->find($branchId) : null;
        $showTaxFilter = $canManageCatalog && (bool) ($taxBranch?->tax_enabled);
        $taxStatus = $showTaxFilter && in_array($request->input('tax_status'), ['taxable', 'exempt'], true)
            ? (string) $request->input('tax_status')
            : 'all';

        $query = Product::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->with(['category', 'branch', 'productPrices'])
            ->when(! $isMaster, fn ($q) => $q->where('branch_id', $user->branch_id))
            ->when($isMaster && $branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->when($taxStatus === 'taxable', fn ($q) => $q->where('is_taxable', true))
            ->when($taxStatus === 'exempt', fn ($q) => $q->where('is_taxable', false))
            ->orderBy('name');

        $branches = $isMaster ? Branch::orderBy('name')->get() : collect([$user->branch]);
        $categories = $this->categoriesFor($isMaster ? $this->branchFromId($branchId) : $user->branch, ! $isMaster || (bool) $branchId);

        return [
            'query' => $query,
            'filters' => [
                'currentUser' => $user,
                'isMaster' => $isMaster,
                'branches' => $branches,
                'categories' => $categories,
                'selectedBranchId' => $branchId,
                'selectedCategoryId' => $categoryId,
                'search' => $search,
                'showTaxFilter' => $showTaxFilter,
                'taxStatus' => $taxStatus,
                'canManageCatalog' => $canManageCatalog,
                'canManageMasterCatalog' => $user->can('manage-master-catalog'),
                'followerBranchIds' => $this->masterCatalog->followerBranchIds(),
            ],
        ];
    }

    /**
     * Show the form for creating a new product.
     */
    public function create(Request $request): View
    {
        $user = $request->user()->load('branch');
        $isMaster = $user->isMaster();

        $branches = $isMaster
            ? Branch::orderBy('name')->get()->reject(fn (Branch $branch) => $this->masterCatalog->followsSource((int) $branch->id))->values()
            : collect([$user->branch]);
        $categories = $this->categoriesFor($isMaster ? null : $user->branch, ! $isMaster);
        $customerGroups = CustomerGroup::orderBy('id')->get();
        $priceLevels = PriceLevel::where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        return view('backoffice.products.create', [
            'currentUser' => $user,
            'isMaster' => $isMaster,
            'branches' => $branches,
            'categories' => $categories,
            'customerGroups' => $customerGroups,
            'priceLevels' => $priceLevels,
            'showTaxField' => true,
        ]);
    }

    /**
     * Store a newly created product and register it in every branch of the same group.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $isMaster = $user->isMaster();

        $defaultPriceLevel = PriceLevel::where('is_default', true)->first();

        // If form submitted 'prices' array, populate 'selling_price' from default level
        if ($defaultPriceLevel && $request->filled("prices.{$defaultPriceLevel->id}")) {
            $request->merge(['selling_price' => $request->input("prices.{$defaultPriceLevel->id}")]);
        } elseif ($request->filled('selling_price') && $defaultPriceLevel) {
            $prices = $request->input('prices', []);
            if (! isset($prices[$defaultPriceLevel->id])) {
                $prices[$defaultPriceLevel->id] = $request->input('selling_price');
                $request->merge(['prices' => $prices]);
            }
        }

        // If customer_group_prices provided and selling_price not yet set
        if (! $request->filled('selling_price')) {
            $cgp = $request->input('customer_group_prices', $request->input('group_prices', []));
            if (! empty($cgp)) {
                $firstVal = collect($cgp)->filter(fn ($v) => $v !== null && $v !== '')->first();
                if ($firstVal) {
                    $request->merge(['selling_price' => $firstVal]);
                }
            }
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:50'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'unit' => ['nullable', 'string', 'max:50'],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'stock' => DecimalQuantity::rules(required: false, allowZero: true),
            'prices' => ['nullable', 'array'],
            'prices.*' => ['nullable', 'numeric', 'min:0'],
            'customer_group_prices' => ['nullable', 'array'],
            'customer_group_prices.*' => ['nullable', 'numeric', 'min:0'],
            'group_prices' => ['nullable', 'array'],
            'group_prices.*' => ['nullable', 'numeric', 'min:0'],
        ];

        if ($isMaster) {
            $rules['branch_id'] = ['nullable', 'integer', 'exists:branches,id'];
        }

        $validated = $request->validate($rules);

        // Enforce branch tenancy
        $targetBranchId = $isMaster && ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : (int) ($user->branch_id ?: Branch::whereNull('parent_id')->value('id') ?: Branch::value('id'));

        $validated = $this->applyTaxFlag($request, $validated);

        $this->ensureCanManageMasterFieldsIn($user, $targetBranchId);
        $this->ensureCategoryMatchesBranch((int) $validated['category_id'], $targetBranchId);

        $product = DB::transaction(function () use ($request, $validated, $targetBranchId): Product {
            $product = $this->productService->createProduct($validated, $targetBranchId);

            // Sync tiered product prices (PriceLevel compatibility)
            $this->syncProductPrices($product, $request->input('prices', []));

            // Sync CustomerGroup tiered prices
            $this->syncCustomerGroupPrices($product, $request->input('customer_group_prices', $request->input('group_prices', [])));

            $this->masterCatalog->syncToGroup($product, restoreArchived: true);

            return $product;
        });

        return redirect()
            ->route('backoffice.products.index')
            ->with('success', "Produk '{$product->name}' (SKU: {$product->sku}) berhasil ditambahkan ke semua cabang dalam grupnya!");
    }

    /**
     * Show the form for editing the specified product.
     */
    public function edit(Request $request, int $id): View
    {
        $user = $request->user()->load('branch');
        $isMaster = $user->isMaster();

        $product = Product::withoutGlobalScopes()->with(['category', 'branch', 'productPrices'])->findOrFail($id);

        // Security: Non-master cannot edit products belonging to other branches
        if (! $isMaster && (int) $product->branch_id !== (int) $user->branch_id) {
            abort(403, 'Anda tidak memiliki otorisasi untuk mengubah produk cabang lain.');
        }

        $branches = $isMaster ? Branch::orderBy('name')->get() : collect([$product->branch]);
        $categories = $this->categoriesFor($product->branch, true);
        if ($product->category && ! $categories->contains('id', $product->category_id)) {
            $categories->prepend($product->category);
        }
        $customerGroups = CustomerGroup::orderBy('id')->get();
        $priceLevels = PriceLevel::where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
        $sourceProduct = $this->masterCatalog->sourceProductFor($product);
        $masterFieldsTarget = $this->masterFieldsTarget($user, $product);

        return view('backoffice.products.edit', [
            'currentUser' => $user,
            'isMaster' => $isMaster,
            'product' => $product,
            'branches' => $branches,
            'categories' => $categories,
            'customerGroups' => $customerGroups,
            'priceLevels' => $priceLevels,
            'showTaxField' => true,
            'canEditMasterFields' => $masterFieldsTarget !== null,
            'editsSourceFromBranch' => $masterFieldsTarget !== null && $masterFieldsTarget->isNot($product),
            'canCorrectStock' => $isMaster,
            'currentStock' => $product->availableQuantity(),
            'sourceBranch' => $this->masterCatalog->followsSource((int) $product->branch_id)
                ? $this->masterCatalog->sourceBranch((int) $product->branch_id)
                : null,
            'canEditSourceProduct' => $sourceProduct !== null
                && $this->masterCatalog->canManageMasterFieldsIn($user, (int) $sourceProduct->branch_id),
            'sourceProduct' => $sourceProduct,
        ]);
    }

    /**
     * Update the specified product.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $isMaster = $user->isMaster();

        $product = Product::withoutGlobalScopes()->findOrFail($id);

        // Security: Non-master cannot edit products belonging to other branches
        if (! $isMaster && (int) $product->branch_id !== (int) $user->branch_id) {
            abort(403, 'Anda tidak memiliki otorisasi untuk mengubah produk cabang lain.');
        }

        $target = $this->masterFieldsTarget($user, $product);
        if ($target === null) {
            return $this->updateBranchFields($request, $product);
        }

        $defaultPriceLevel = PriceLevel::where('is_default', true)->first();

        // If form submitted 'prices' array, populate 'selling_price' from default level
        if ($defaultPriceLevel && $request->filled("prices.{$defaultPriceLevel->id}")) {
            $request->merge(['selling_price' => $request->input("prices.{$defaultPriceLevel->id}")]);
        } elseif ($request->filled('selling_price') && $defaultPriceLevel) {
            $prices = $request->input('prices', []);
            if (! isset($prices[$defaultPriceLevel->id])) {
                $prices[$defaultPriceLevel->id] = $request->input('selling_price');
                $request->merge(['prices' => $prices]);
            }
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:50'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'unit' => ['nullable', 'string', 'max:50'],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'prices' => ['nullable', 'array'],
            'prices.*' => ['nullable', 'numeric', 'min:0'],
            'customer_group_prices' => ['nullable', 'array'],
            'customer_group_prices.*' => ['nullable', 'numeric', 'min:0'],
            'group_prices' => ['nullable', 'array'],
            'group_prices.*' => ['nullable', 'numeric', 'min:0'],
            ...$this->stockCorrectionRules($user),
        ];

        $validated = $request->validate($rules);
        $validated = $this->applyTaxFlag($request, $validated);

        [$synced, $adjustment] = DB::transaction(function () use ($request, $product, $target, $validated, $user): array {
            $previousSku = (string) $target->sku;
            $this->masterCatalog->assertSkuAvailable($target, (string) $validated['sku']);

            $this->productService->updateProduct(
                $target,
                $target->is($product) ? $validated : Arr::only($validated, MasterCatalogService::MASTER_FIELDS),
            );

            // Sync tiered product prices (PriceLevel compatibility)
            $this->syncProductPrices($target, $request->input('prices', []));

            // Sync CustomerGroup tiered prices
            $this->syncCustomerGroupPrices($target, $request->input('customer_group_prices', $request->input('group_prices', [])));

            $synced = $this->masterCatalog->syncToGroup($target->fresh(), $previousSku);

            if ($target->isNot($product)) {
                $this->productService->updateProduct($product->fresh(), Arr::only($validated, ['category_id', 'unit', 'is_taxable']));
            }

            return [$synced, $this->correctStock($product->fresh(), $validated, $user)];
        });

        $branchCount = $synced['created'] + $synced['updated'];

        return redirect()
            ->route('backoffice.products.index')
            ->with('success', "Data produk '{$product->name}' berhasil diperbarui dan disamakan ke {$branchCount} cabang lain dalam grupnya!".$this->stockCorrectionMessage($adjustment));
    }

    /**
     * The row whose master fields $user changes when editing $product: the row itself, or for
     * the owner editing a branch that follows a source branch, the matching source row.
     */
    private function masterFieldsTarget(User $user, Product $product): ?Product
    {
        if ($this->masterCatalog->canManageMasterFieldsIn($user, (int) $product->branch_id)) {
            return $product;
        }

        return $user->isMaster() ? $this->masterCatalog->sourceProductFor($product) : null;
    }

    /**
     * @return array<string, list<string>>
     */
    private function stockCorrectionRules(User $user): array
    {
        if (! $user->isMaster()) {
            return [];
        }

        return [
            'stock_actual' => DecimalQuantity::rules(required: false, allowZero: true),
            'stock_reason' => ['nullable', 'in:correction,opening'],
            'stock_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Owner-only quick fix: sets the branch stock to the counted quantity through a stock
     * adjustment document, so the stock card and journal follow automatically.
     *
     * @param  array<string, mixed>  $validated
     */
    private function correctStock(Product $product, array $validated, User $user): ?StockAdjustment
    {
        if (! $user->isMaster() || ! isset($validated['stock_actual'])) {
            return null;
        }

        $actualQuantity = DecimalQuantity::normalize($validated['stock_actual']);
        if (DecimalQuantity::compare($actualQuantity, $product->availableQuantity()) === 0) {
            return null;
        }

        $isOpeningStock = ($validated['stock_reason'] ?? 'correction') === 'opening';
        $notes = trim(($isOpeningStock ? StockAdjustmentService::OPENING_STOCK_NOTE : 'Koreksi stok oleh owner').' '.($validated['stock_note'] ?? ''));

        return $this->stockAdjustmentService->processAdjustment([
            'branch_id' => $product->branch_id,
            'date' => now()->toDateString(),
            'notes' => $notes,
            'is_opening_stock' => $isOpeningStock,
            'record_journal' => ! $isOpeningStock || ! OpeningBalanceService::hasInventoryInOpeningBalance((int) $product->branch_id),
        ], [['product_id' => $product->id, 'actual_qty' => $actualQuantity, 'reason' => $notes]], $user);
    }

    private function stockCorrectionMessage(?StockAdjustment $adjustment): string
    {
        if ($adjustment === null) {
            return '';
        }

        $line = $adjustment->lines->first();

        return " Stok dikoreksi {$line?->system_qty} → {$line?->actual_qty} (dokumen #{$adjustment->reference_number}"
            .($adjustment->journal_header_id ? ', jurnal otomatis dibuat' : '').').';
    }

    /**
     * Admin cabang hanya mengatur kategori, satuan, dan status pajak di cabangnya sendiri.
     */
    protected function updateBranchFields(Request $request, Product $product): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'unit' => ['nullable', 'string', 'max:50'],
            ...$this->stockCorrectionRules($user),
        ]);
        $validated = $this->applyTaxFlag($request, $validated);

        $this->ensureCategoryMatchesBranch((int) $validated['category_id'], (int) $product->branch_id);

        $adjustment = DB::transaction(function () use ($product, $validated, $user): ?StockAdjustment {
            $this->productService->updateProduct($product, Arr::only($validated, ['category_id', 'unit', 'is_taxable']));

            return $this->correctStock($product->fresh(), $validated, $user);
        });

        return redirect()
            ->route('backoffice.products.index')
            ->with('success', "Data produk '{$product->name}' berhasil diperbarui!".$this->stockCorrectionMessage($adjustment));
    }

    /**
     * Harga katalog sudah termasuk PPN. Centang non-pajak mematikan pemecahan DPP.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function applyTaxFlag(Request $request, array $validated): array
    {
        $validated['is_taxable'] = ! $request->boolean('is_tax_exempt');

        return $validated;
    }

    /**
     * Synchronize price tiers for customer groups.
     */
    protected function syncCustomerGroupPrices(Product $product, array $prices): void
    {
        foreach ($prices as $groupId => $price) {
            $customerGroupId = (int) $groupId;
            if ($price !== null && $price !== '') {
                ProductPrice::updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'customer_group_id' => $customerGroupId,
                    ],
                    [
                        'price' => $price,
                    ]
                );
            } else {
                ProductPrice::where('product_id', $product->id)
                    ->where('customer_group_id', $customerGroupId)
                    ->delete();
            }
        }
    }

    /**
     * Synchronize price tiers for a product.
     */
    protected function syncProductPrices(Product $product, array $prices): void
    {
        $defaultLevel = PriceLevel::where('is_default', true)->first();

        // Always ensure default level has a price from selling_price fallback
        if ($defaultLevel && (! isset($prices[$defaultLevel->id]) || $prices[$defaultLevel->id] === '' || $prices[$defaultLevel->id] === null)) {
            if ($product->selling_price !== null) {
                $prices[$defaultLevel->id] = $product->selling_price;
            }
        }

        foreach ($prices as $levelId => $price) {
            $priceLevelId = (int) $levelId;
            if ($price !== null && $price !== '') {
                ProductPrice::updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'price_level_id' => $priceLevelId,
                    ],
                    [
                        'price' => $price,
                    ]
                );
            } else {
                // Do not delete default level price
                if ($defaultLevel && $priceLevelId === (int) $defaultLevel->id) {
                    continue;
                }

                ProductPrice::where('product_id', $product->id)
                    ->where('price_level_id', $priceLevelId)
                    ->delete();
            }
        }
    }

    /**
     * Remove the specified product.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $isMaster = $user->isMaster();

        try {
            $product = Product::withoutGlobalScopes()->findOrFail($id);

            if (! $isMaster && (int) $product->branch_id !== (int) $user->branch_id) {
                abort(403, 'Anda tidak memiliki otorisasi untuk menghapus produk cabang lain.');
            }

            if ($this->masterCatalog->followsSource((int) $product->branch_id)) {
                return redirect()
                    ->route('backoffice.products.index')
                    ->with('error', $this->sourceOnlyMessage((int) $product->branch_id, 'dihapus'));
            }

            $canArchiveWithHistory = $this->masterCatalog->canManageMasterFieldsIn($user, (int) $product->branch_id);
            if (! $canArchiveWithHistory && $product->hasTransactionHistory()) {
                return redirect()
                    ->route('backoffice.products.index')
                    ->with('error', Product::HISTORY_DELETE_MESSAGE);
            }

            $name = $product->name;
            $hidden = DB::transaction(function () use ($product, $canArchiveWithHistory): int {
                $this->productService->deleteProduct($product, $canArchiveWithHistory);

                return $this->masterCatalog->isSourceBranch((int) $product->branch_id)
                    ? $this->masterCatalog->hideInGroup($product)
                    : 0;
            });

            return redirect()
                ->route('backoffice.products.index')
                ->with('success', $hidden > 0
                    ? "Produk '{$name}' berhasil dihapus dan disembunyikan di {$hidden} cabang lain dalam grupnya!"
                    : "Produk '{$name}' berhasil dihapus!");
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return redirect()
                ->route('backoffice.products.index')
                ->with('error', 'Terjadi kesalahan saat menghapus produk: '.$e->getMessage());
        }
    }

    /**
     * Endpoint API untuk pengecekan cepat duplikasi nama / SKU produk saat input.
     */
    public function checkDuplicate(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('name', $request->input('query', '')));

        if (mb_strlen($query) < 2) {
            return response()->json(['matches' => []]);
        }

        $matches = Product::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->with('branch:id,name,code')
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('sku', 'like', "%{$query}%");
            })
            ->limit(8)
            ->get(['id', 'branch_id', 'sku', 'name', 'unit', 'purchase_price', 'selling_price'])
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'unit' => $p->unit ?? 'PCS',
                    'branch_name' => $p->branch?->name ?? 'Pusat',
                    'purchase_price' => (float) $p->purchase_price,
                    'selling_price' => (float) $p->selling_price,
                    'edit_url' => route('backoffice.products.edit', $p->id),
                ];
            });

        return response()->json(['matches' => $matches]);
    }

    private function branchFromId(mixed $branchId): ?Branch
    {
        return $branchId ? Branch::query()->find($branchId) : null;
    }

    private function categoriesFor(?Branch $branch, bool $restrict): Collection
    {
        $query = Category::query()->orderBy('name');

        if ($restrict && $branch) {
            $query->forCatalog($branch->productCatalog());
        }

        return $query->get();
    }

    private function ensureCanManageMasterFieldsIn(User $user, int $branchId): void
    {
        if ($this->masterCatalog->canManageMasterFieldsIn($user, $branchId)) {
            return;
        }

        throw ValidationException::withMessages([
            'branch_id' => $this->masterCatalog->followsSource($branchId)
                ? $this->sourceOnlyMessage($branchId, 'ditambahkan')
                : 'Anda tidak dapat menambahkan produk di cabang ini.',
        ]);
    }

    private function sourceOnlyMessage(int $branchId, string $action): string
    {
        $source = $this->masterCatalog->sourceBranch($branchId);

        return "Produk di grup cabang ini hanya bisa {$action} dari cabang acuan {$source?->name} ({$source?->code}).";
    }

    private function ensureCategoryMatchesBranch(int $categoryId, int $branchId): void
    {
        $category = Category::query()->find($categoryId);
        $branch = Branch::query()->find($branchId);

        if (! $category || ! $branch) {
            return;
        }

        $categoryCatalog = $category->catalog ?: Category::CATALOG_PUPUK;

        if ($categoryCatalog !== $branch->productCatalog()) {
            throw ValidationException::withMessages([
                'category_id' => 'Kategori ini tidak tersedia untuk cabang tersebut.',
            ]);
        }
    }
}
