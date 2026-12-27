<?php

namespace App\Http\Controllers;

use App\Models\ApplicationSetting;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\Supplier;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Services\ReservationReleaseService;

class ProductController extends Controller
{
    private const PAGE_SIZE = 15;

    private const STOCK_STATUSES = ['critical', 'low', 'ok'];

    public function index(Request $request): View
    {
        app(\App\Services\ReservationReleaseService::class)->releaseExpired();

        $productListQuery = $this->listContext($request);
        $search = $productListQuery['search'] ?? '';
        $searchField = $productListQuery['search_field'] ?? 'all';
        $exact = ($productListQuery['exact'] ?? 0) === 1;
        $sort = $productListQuery['sort'] ?? '';
        $direction = $productListQuery['direction'] ?? 'asc';

        $products = $this->filteredProducts($productListQuery)
            ->with('categories')
            ->with('supplierRecord')
            ->with(['batches' => fn ($query) => $query->orderBy('received_at')->orderBy('id')])
            ->when(
                $sort === 'name',
                fn ($query) => $query->naturalNameOrder($direction),
                fn ($query) => $query->naturalNameOrder()
            )
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();

        Product::preloadStock($products->getCollection());

        // Zahlen an den Statusknöpfen: gleiche Suche und Filter, nur ohne den Status selbst.
        $statusCounts = array_map('count', $this->productIdsByStatus($this->filteredProducts(['status' => null] + $productListQuery)));
        $status = $productListQuery['status'] ?? '';
        $supplier = $productListQuery['supplier'] ?? '';
        $suppliers = Supplier::query()->orderByRaw('LOWER(company_name) ASC')->orderBy('id')->pluck('company_name', 'id');

        // ERP G: Kategorie-Filter inkl. „Ohne Kategorie“, um nicht kategorisierte Produkte zu finden.
        $category = $productListQuery['category'] ?? '';
        $categories = ProductCategory::query()->orderByRaw('LOWER(name) ASC')->orderBy('id')->get(['id', 'name']);
        $uncategorizedCount = Product::query()->active()->doesntHave('categories')->count();

        return view('pages.products.index', compact('products', 'search', 'searchField', 'exact', 'productListQuery', 'category', 'categories', 'uncategorizedCount', 'status', 'statusCounts', 'supplier', 'suppliers'));
    }

    /**
     * Only supported list parameters are carried through a delete request.
     * Never redirect to an arbitrary URL supplied by a client.
     */
    private function listContext(Request $request): array
    {
        $query = $request->query();
        $context = [];
        if (isset($query['search']) && is_string($query['search'])) {
            $context['search'] = trim($query['search']);
        }
        if (in_array($query['search_field'] ?? null, ['all', 'name', 'manufacturer', 'code', 'supplier'], true)) {
            $context['search_field'] = $query['search_field'];
        }
        if (isset($query['exact']) && is_scalar($query['exact'])) {
            $context['exact'] = filter_var($query['exact'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if (($query['sort'] ?? null) === 'name') {
            $context['sort'] = 'name';
        }
        if (($query['category'] ?? null) === 'none') {
            $context['category'] = 'none';
        } elseif (isset($query['category']) && is_scalar($query['category'])) {
            $categoryId = filter_var($query['category'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($categoryId !== false) {
                $context['category'] = $categoryId;
            }
        }
        if (in_array($query['status'] ?? null, self::STOCK_STATUSES, true)) {
            $context['status'] = $query['status'];
        }
        $supplierId = is_scalar($query['supplier'] ?? null)
            ? filter_var($query['supplier'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($supplierId !== false) {
            $context['supplier'] = $supplierId;
        }
        if (isset($query['direction']) && is_string($query['direction']) && in_array(strtolower($query['direction']), ['asc', 'desc'], true)) {
            $context['direction'] = strtolower($query['direction']);
        }
        $page = filter_var($query['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page !== false) {
            $context['page'] = $page;
        }

        return $context;
    }

    private function filteredProducts(array $context): Builder
    {
        $search = $context['search'] ?? '';
        $searchField = $context['search_field'] ?? 'all';
        $exact = ($context['exact'] ?? 0) === 1;
        $category = $context['category'] ?? null;
        $supplier = $context['supplier'] ?? null;

        if (isset($context['status'])) {
            $ids = $this->productIdsByStatus($this->filteredProducts(['status' => null] + $context))[$context['status']] ?? [];

            return Product::query()->whereIn('products.id', $ids);
        }

        return Product::query()
            ->active()
            ->when($category === 'none', fn ($query) => $query->doesntHave('categories'))
            ->when(is_int($category), fn ($query) => $query->whereHas('categories', fn ($categoryQuery) => $categoryQuery->where('product_categories.id', $category)))
            ->when(is_int($supplier), fn ($query) => $query->where('products.supplier_id', $supplier))
            ->when($search !== '', function ($query) use ($search, $searchField, $exact) {
                $operator = $exact ? '=' : 'like';
                $value = $exact ? $search : "%{$search}%";

                $query->where(function ($subQuery) use ($searchField, $operator, $value) {
                    switch ($searchField) {
                        case 'name':
                            $subQuery->where('name', $operator, $value);
                            break;

                        case 'manufacturer':
                            $subQuery->where('manufacturer_designation', $operator, $value);
                            break;

                        case 'code':
                            $subQuery
                                ->where('serial_number', $operator, $value)
                                ->orWhere('product_code', $operator, $value);
                            break;

                        case 'supplier':
                            $subQuery
                                ->where('supplier', $operator, $value)
                                ->orWhereHas('supplierRecord', fn ($supplierQuery) => $supplierQuery->where('company_name', $operator, $value));
                            break;

                        default:
                            $subQuery
                                ->where('name', $operator, $value)
                                ->orWhere('manufacturer_designation', $operator, $value)
                                ->orWhere('serial_number', $operator, $value)
                                ->orWhere('product_code', $operator, $value)
                                ->orWhere('supplier', $operator, $value)
                                ->orWhereHas('supplierRecord', fn ($supplierQuery) => $supplierQuery->where('company_name', $operator, $value));
                            break;
                    }
                });
            });
    }

    /**
     * Der Bestandsstatus wird berechnet und steht nicht in der Datenbank; hier mit
     * wenigen gebündelten Abfragen für alle passenden Produkte ermittelt.
     *
     * @return array{critical: list<int>, low: list<int>, ok: list<int>}
     */
    private function productIdsByStatus(Builder $query): array
    {
        $products = $query->reorder()->get(['products.id', 'products.minimum_stock']);
        Product::preloadStock($products);

        $ids = array_fill_keys(self::STOCK_STATUSES, []);
        foreach ($products as $product) {
            $ids[$product->stock_status][] = (int) $product->id;
        }

        return $ids;
    }

    public function show(Product $product): View
    {
        $product->load([
            'supplierRecord',
            'categories' => fn ($query) => $query->orderByRaw('LOWER(name) ASC')->orderBy('id'),
            'batches' => fn ($query) => $query
                ->orderBy('received_at')
                ->orderBy('id'),
        ]);

        $user = auth()->user();

        $isWarehouse = $user?->isWarehouse() ?? false;

        $productItems = fn ($query) => $query
            ->where('product_id', $product->id);

        $orderHistory = Offer::query()
            ->whereHas('items', $productItems)
            ->when($isWarehouse, fn ($query) => $query
                ->whereIn('status', [
                    Offer::STATUS_IN_PROGRESS,
                    Offer::STATUS_READY,
                    Offer::STATUS_COMPLETED,
                ]))
            ->with([
                'customer',
                'items' => $productItems,
            ])
            ->latestStatusChange()
            ->paginate(15, ['*'], 'order_history_page')
            ->withQueryString();

        return view('pages.products.show', [
            'product' => $product,
            'orderHistory' => $orderHistory,
            'orderHistoryRoute' => $isWarehouse
                ? 'warehouse.offers.show'
                : 'offers.show',
        ]);
    }

    public function create(): View
    {
        $product = new Product([
            'unit' => 'gram',
            'minimum_stock' => 0,
        ]);

        $suppliers = Supplier::query()
            ->orderByRaw('LOWER(company_name) ASC')
            ->orderBy('id')
            ->get();

        return view('pages.products.create', compact('product', 'suppliers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $initialBatchData = $this->validatedInitialBatchData($request);

        $categoryIds = $data['category_ids'] ?? [];
        unset($data['category_ids']);

        DB::transaction(function () use ($data, $categoryIds, $initialBatchData): void {
            $product = Product::create($data);
            $product->categories()->sync($categoryIds);

            $initialBatches = collect($initialBatchData['initial_batches'] ?? [])
                ->filter(fn ($row) => (float) ($row['quantity'] ?? 0) > 0)
                ->values();

            foreach ($initialBatches as $row) {
                $receivedAt = Carbon::parse(($row['received_at'] ?? null) ?: now()->toDateString())->startOfDay();
                $expiresAt = ($row['expires_at'] ?? null) ?: $receivedAt
                    ->copy()
                    ->addMonthsNoOverflow(ApplicationSetting::defaultBatchExpiryMonths())
                    ->toDateString();

                $batch = ProductBatch::create([
                    'product_id' => $product->id,
                    'batch_number' => ($row['batch_number'] ?? null) ?: null,
                    'quantity' => (float) ($row['quantity'] ?? 0),
                    'received_at' => $receivedAt->toDateString(),
                    'expires_at' => $expiresAt,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'product_batch_id' => $batch->id,
                    'user_id' => auth()->id(),
                    'type' => 'in',
                    'quantity' => $batch->quantity,
                    'note' => 'Wareneingang / Charge beim Produkt angelegt',
                ]);
            }
        });

        return redirect()
            ->route('products.index')
            ->with('success', 'Produkt wurde erfolgreich angelegt.');
    }

    public function edit(Product $product): View
    {
        $suppliers = Supplier::query()
            ->orderByRaw('LOWER(company_name) ASC')
            ->orderBy('id')
            ->get();

        return view('pages.products.edit', compact('product', 'suppliers'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validatedData($request, $product);

        $categoryIds = $data['category_ids'] ?? [];
        unset($data['category_ids']);

        $product->update($data);
        $product->categories()->sync($categoryIds);

        return redirect()
            ->route('products.index')
            ->with('success', 'Produkt wurde erfolgreich aktualisiert.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        // Product routes also accept numeric legacy IDs. A stale name-based
        // form must not accidentally delete another product with that ID.
        $expectedId = $request->input('expected_product_id');
        if ($request->has('expected_product_id') && (! is_scalar($expectedId) || (string) $expectedId !== (string) $product->id)) {
            return $this->returnToProductList($request)
                ->with('error', 'Produkt hat sich geändert. Bitte aktualisiere die Produktliste.');
        }

        if (! $this->deleteUnusedProduct($product->id)) {
            return $this->returnToProductList($request)
                ->with('error', 'Produkt kann nicht gelöscht werden, da es bereits in Angeboten, Chargen, Lagerbewegungen oder anderen Vorgängen verwendet wurde oder nicht mehr vorhanden ist. Historische Daten bleiben erhalten.');
        }

        return $this->returnToProductList($request)->with('success', 'Produkt wurde gelöscht.');
    }

    public function bulkAction(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['delete'])],
            'product_ids' => ['required', 'array', 'list', 'min:1', 'max:' . self::PAGE_SIZE],
            'product_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $deleted = 0;
        $skipped = 0;
        foreach ($data['product_ids'] as $id) {
            if ($this->deleteUnusedProduct((int) $id)) {
                $deleted++;
            } else {
                $skipped++;
            }
        }

        $response = $this->returnToProductList($request);
        if ($deleted > 0) {
            $response->with('success', $deleted === 1 ? '1 Produkt gelöscht.' : $deleted . ' Produkte gelöscht.');
        }
        if ($skipped > 0) {
            $response->with('error', $skipped . ' Produkte nicht gelöscht: bereits verwendet, archiviert oder nicht mehr vorhanden. Historische Daten bleiben erhalten.');
        }

        return $response;
    }

    private function returnToProductList(Request $request): RedirectResponse
    {
        $context = $this->listContext($request);
        if (($context['page'] ?? 1) > 1) {
            $lastPage = max(1, (int) ceil($this->filteredProducts($context)->count() / self::PAGE_SIZE));
            $context['page'] = min($context['page'], $lastPage);
        }

        return redirect()->route('products.index', $context);
    }

    private function deleteUnusedProduct(int $id): bool
    {
        try {
            return DB::transaction(function () use ($id): bool {
                $product = Product::query()->active()->lockForUpdate()->find($id);
                if ($product === null
                    || $product->offerItems()->exists()
                    || $product->batches()->exists()
                    || $product->stockMovements()->exists()
                    || DB::table('branch_withdrawal_items')->where('product_id', $id)->exists()
                    || DB::table('branch_withdrawals')->where('product_id', $id)->exists()) {
                    return false;
                }

                return (bool) $product->delete();
            });
        } catch (QueryException $exception) {
            if ($this->isForeignKeyConstraintViolation($exception)) {
                return false;
            }

            throw $exception;
        }
    }

    private function isForeignKeyConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23503'
            || ($sqlState === '23000' && in_array($driverCode, [1451, 1452], true))
            || ($sqlState === '23000' && in_array($driverCode, [19, 787], true)
                && str_contains(strtolower($exception->getMessage()), 'foreign key'));
    }

    private function validatedInitialBatchData(Request $request): array
    {
        return $request->validate([
            'initial_batches' => ['nullable', 'array'],
            'initial_batches.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'initial_batches.*.batch_number' => [
                'nullable',
                'string',
                'max:255',
                'distinct',
                Rule::unique('product_batches', 'batch_number'),
            ],
            'initial_batches.*.received_at' => ['nullable', 'date'],
            'initial_batches.*.expires_at' => ['nullable', 'date'],
        ]);
    }

    private function validatedData(Request $request, ?Product $product = null): array
    {
        $uniqueProductName = Rule::unique('products', 'name');

        if ($product) {
            $uniqueProductName->ignore($product->id);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255', $uniqueProductName],
            'manufacturer_designation' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'unit' => ['required', Rule::in(array_keys($this->units()))],
            'supplier' => ['nullable', 'string', 'max:255'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'minimum_stock' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:product_categories,id'],
        ], [
            'name.unique' => 'Ein Produkt mit derselben Produktbezeichnung ist bereits vorhanden.',
        ]);
    }

    private function units(): array
    {
        return [
            'gram' => 'Gramm',
            'liter' => 'Liter',
            'piece' => 'Stück',
        ];
    }
}
