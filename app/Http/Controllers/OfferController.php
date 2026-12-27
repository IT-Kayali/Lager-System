<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ApplicationSetting;
use App\Models\Customer;
use App\Models\ManualPriceRule;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\StockMovement;
use App\Services\InventoryAvailability;
use App\Services\OfferFulfillmentService;
use App\Services\ReservationReleaseService;
use App\Support\ListFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OfferController extends Controller
{
    /** Sammelfilter der Liste: Angebot, In Bearbeitung und Abholbereit. */
    public const FILTER_RESERVED = 'reserved';

    public function index(Request $request): View
    {
        app(\App\Services\ReservationReleaseService::class)->releaseExpired();

        $search = trim((string) $request->query('search'));
        $status = trim((string) $request->query('status'));
        $searchField = (string) $request->query('search_field', 'all');
        $exact = $request->boolean('exact');
        $period = ListFilters::periodKey($request->query('period'));
        $shipping = in_array($request->query('shipping'), ['Abholung', 'Lieferung'], true) ? $request->query('shipping') : '';

        if ($status !== self::FILTER_RESERVED && ! array_key_exists($status, Offer::STATUS_LABELS)) {
            $status = '';
        }

        $allowedSearchFields = ['all', 'number', 'customer', 'customer_number', 'product'];
        if (! in_array($searchField, $allowedSearchFields, true)) {
            $searchField = 'all';
        }

        $matching = Offer::query()
            ->when($search !== '', function ($query) use ($search, $searchField, $exact) {
                $operator = $exact ? '=' : 'like';
                $value = $exact ? $search : "%{$search}%";

                $query->where(function ($subQuery) use ($searchField, $operator, $value) {
                    switch ($searchField) {
                        case 'number':
                            $subQuery->where('offer_number', $operator, $value);
                            break;

                        case 'customer':
                            $subQuery->whereHas('customer', fn ($customerQuery) => $customerQuery->where('company_name', $operator, $value));
                            break;

                        case 'customer_number':
                            $subQuery->whereHas('customer', fn ($customerQuery) => $customerQuery->where('customer_number', $operator, $value));
                            break;

                        case 'product':
                            $subQuery->whereHas('items', fn ($itemQuery) => $itemQuery->where('product_name', $operator, $value));
                            break;

                        default:
                            $subQuery
                                ->where('offer_number', $operator, $value)
                                ->orWhereHas('customer', function ($customerQuery) use ($operator, $value) {
                                    $customerQuery
                                        ->where('customer_number', $operator, $value)
                                        ->orWhere('company_name', $operator, $value);
                                })
                                ->orWhereHas('items', fn ($itemQuery) => $itemQuery->where('product_name', $operator, $value));
                            break;
                    }
                });
            })
            ->when($shipping !== '', fn ($query) => $query->where('shipping_method', $shipping))
            ->when($period !== '', fn ($query) => ListFilters::period($query, $period));

        $statusCounts = ListFilters::counts($matching);

        $offers = (clone $matching)
            ->with(['customer.group'])
            // „Reserviert“ fasst alle Angebote zusammen, deren Ware noch reserviert ist.
            ->when($status === self::FILTER_RESERVED, fn ($query) => $query->whereIn('status', Offer::RESERVING_STATUSES))
            ->when($status !== '' && $status !== self::FILTER_RESERVED, fn ($query) => $query->where('status', $status))
            ->latestStatusChange()
            ->paginate(15)
            ->withQueryString();

        return view('pages.offers.index', [
            'offers' => $offers,
            'search' => $search,
            'searchField' => $searchField,
            'exact' => $exact,
            'selectedStatus' => $status,
            'statuses' => $this->statuses(),
            'statusCounts' => $statusCounts,
            'period' => $period,
            'shipping' => $shipping,
        ]);
    }

    public function show(Offer $offer): View { $offer->load(['customer.group', 'items.product', 'internalNotes.user']); return view('pages.offers.show', ['offer' => $offer, 'history' => \App\Support\OfferHistory::for($offer, withPrices: true)]); }
    public function create(): View { app(ReservationReleaseService::class)->releaseExpired(); return view('pages.offers.create', ['offer' => new Offer(), 'customers' => $this->customers(), 'products' => $this->products(), 'templates' => $this->templates(), 'formItems' => collect([['product_id' => '', 'quantity' => '', 'line_total' => '']])]); }

    public function pricePreview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3'],
        ]);

        $customer = Customer::with('group')->findOrFail($data['customer_id']);
        $product = Product::query()->with(['categories', 'priceTiers', 'manualPriceRules'])->findOrFail($data['product_id']);
        $quantity = (float) $data['quantity'];
        $pricing = $this->resolvePrice($product, $customer, $quantity);
        $lineTotal = round($quantity * (float) $pricing['price'], 2);

        return response()->json([
            'unit_price' => round((float) $pricing['price'], 2),
            'line_total' => $lineTotal,
            'tier_label' => $pricing['label'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        app(ReservationReleaseService::class)->releaseExpired();
        $data = $this->normalizeShippingData($this->validatedData($request));
        $customer = Customer::with('group')->findOrFail($data['customer_id']);
        $cleanItems = $this->cleanItems($data['items']);
        if ($cleanItems->isEmpty()) {
            return back()->withInput()->with('error', 'Bitte mindestens eine Produktposition mit einer Menge größer als 0 hinzufügen.');
        }

        $offer = DB::transaction(function () use ($customer, $data, $cleanItems) {
            $inventory = app(InventoryAvailability::class);
            $products = $inventory->lockProducts($cleanItems->pluck('product_id'));
            $inventory->assertOffer($cleanItems, $products);
            $products->load(['categories', 'priceTiers', 'manualPriceRules']);
            $prepared = $this->prepareItems($customer, $cleanItems, $products);
            $total = collect($prepared)->sum('line_total');
            $offer = Offer::create(['customer_id' => $customer->id, 'user_id' => auth()->id(), 'status' => Offer::STATUS_OFFER, 'vat_rate' => ! empty($data['vat_enabled']) ? 19 : 0, 'template_type' => $data['template_type'], 'shipping_method' => $data['shipping_method'] ?? null, 'shipping_price_gross' => $data['shipping_price_gross'] ?? null, 'carton_count' => $data['carton_count'] ?? null, 'document_type' => 'offer', 'subtotal' => $total, 'total' => $total, 'reserved_until' => now()->addHours(ApplicationSetting::reservationHours()), 'notes' => $data['notes'] ?? null, 'hellocash_invoice_number' => $data['hellocash_invoice_number'] ?? null]);
            $this->syncOfferItems($offer, $prepared);
            ActivityLog::record('offer.created', $offer, ['offer_number' => $offer->offer_number, 'customer' => $customer->company_name, 'total' => $total]);

            return $offer;
        }, 5);

        return redirect()->route('offers.show', $offer)->with('success', 'Angebot ' . $offer->offer_number . ' wurde erstellt und Ware wurde reserviert.');
    }

    public function edit(Offer $offer): View|RedirectResponse
    {
        app(ReservationReleaseService::class)->releaseExpired();
        $offer->refresh();
        if (! $this->canEdit($offer)) {
            return redirect()
                ->route('offers.show', $offer)
                ->with(
                    'error',
                    auth()->user()?->isSales() && $offer->status !== Offer::STATUS_OFFER
                        ? 'Das Angebot wurde bereits an das Lager übergeben und kann vom Verkauf nicht mehr bearbeitet werden.'
                        : 'Erledigte, stornierte oder abgelaufene Angebote können nicht bearbeitet werden.'
                );
        }

        $offer->load('items');

        return view('pages.offers.edit', [
            'offer' => $offer,
            'customers' => $this->customers(),
            'products' => $this->products($offer),
            'templates' => $this->templates(),
            'formItems' => $offer->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'line_total' => $item->line_total,
            ])->values(),
        ]);
    }

    public function update(Request $request, Offer $offer): RedirectResponse
    {
        app(ReservationReleaseService::class)->releaseExpired();
        $offer->refresh();
        if (! $this->canEdit($offer)) {
            return redirect()
                ->route('offers.show', $offer)
                ->with(
                    'error',
                    auth()->user()?->isSales() && $offer->status !== Offer::STATUS_OFFER
                        ? 'Das Angebot wurde bereits an das Lager übergeben und kann vom Verkauf nicht mehr bearbeitet werden.'
                        : 'Dieses Angebot kann nicht mehr bearbeitet werden.'
                );
        }
        $data = $this->normalizeShippingData($this->validatedData($request));
        $customer = Customer::with('group')->findOrFail($data['customer_id']);
        $cleanItems = $this->cleanItems($data['items']);
        if ($cleanItems->isEmpty()) {
            return back()->withInput()->with('error', 'Bitte mindestens eine Produktposition mit einer Menge größer als 0 hinzufügen.');
        }

        DB::transaction(function () use ($offer, $customer, $data, $cleanItems): void {
            $offer = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            if (! $this->canEdit($offer)) {
                throw ValidationException::withMessages(['items' => 'Dieses Angebot kann nicht mehr bearbeitet werden.']);
            }

            $before = $this->editSnapshot($offer);
            $inventory = app(InventoryAvailability::class);
            $oldIds = $offer->items()->pluck('product_id');
            $products = $inventory->lockProducts($oldIds->merge($cleanItems->pluck('product_id')));
            $inventory->assertOffer($cleanItems, $products, $offer->id);
            $products->load(['categories', 'priceTiers', 'manualPriceRules']);
            $prepared = $this->prepareItems($customer, $cleanItems, $products);
            $total = collect($prepared)->sum('line_total');
            $offer->update(['vat_rate' => array_key_exists('vat_enabled', $data) ? (! empty($data['vat_enabled']) ? 19 : 0) : $offer->vat_rate, 'customer_id' => $customer->id, 'template_type' => $data['template_type'], 'shipping_method' => $data['shipping_method'] ?? null, 'shipping_price_gross' => $data['shipping_price_gross'] ?? null, 'carton_count' => $data['carton_count'] ?? null, 'subtotal' => $total, 'total' => $total, 'notes' => $data['notes'] ?? null, 'hellocash_invoice_number' => $data['hellocash_invoice_number'] ?? null, 'content_updated_at' => now()]);
            $offer->items()->delete();
            $this->syncOfferItems($offer, $prepared);
            // ERP A: „Bearbeitet“-Zeitpunkt auch bei reinen Positionsänderungen aktualisieren.
            $offer->touch();
            // Angebotsverlauf: geänderte Felder und Positionen nachvollziehbar protokollieren.
            ActivityLog::record('offer.updated', $offer, ['offer_number' => $offer->offer_number, 'old_total' => $before['total'], 'total' => $total] + $this->editChanges($before, $this->editSnapshot($offer->fresh())));
        }, 5);

        return redirect()->route('offers.show', $offer)->with('success', 'Angebot wurde aktualisiert.');
    }

    public function cancel(Offer $offer): RedirectResponse
    {
        app(ReservationReleaseService::class)->releaseExpired();
        $cancelled = DB::transaction(function () use ($offer): bool {
            $offer = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            if ((auth()->user()?->isSales() && $offer->status !== Offer::STATUS_OFFER)
                || ! $offer->isReservationActive()) {
                return false;
            }

            app(OfferFulfillmentService::class)->cancel($offer);

            return true;
        }, 5);

        if (! $cancelled) {
            return redirect()->route('offers.index')->with('error', 'Dieses Angebot kann nicht storniert werden.');
        }

        app(\App\Services\WarehouseNotificationService::class)->dismissOffer($offer);

        return redirect()->route('offers.index')->with('success', 'Angebot wurde storniert. Die Reservierung wurde freigegeben.');
    }

    public function destroy(Offer $offer): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($offer): bool {
            $offer = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            if ($offer->isCompleted() || $offer->completed_at !== null
                || StockMovement::query()->where('reference_type', Offer::class)
                    ->where('reference_id', $offer->id)->where('type', 'out')->exists()) {
                return false;
            }

            // Reservierungen bestehen aus aktiven Angebotspositionen, nicht aus
            // physischen Abbuchungen. Atomisches Löschen gibt sie genau einmal frei.
            app(InventoryAvailability::class)->lockProducts($offer->items()->pluck('product_id'));
            $number = $offer->offer_number;
            $offer->items()->delete();
            $offer->delete();
            ActivityLog::record('offer.deleted', null, ['offer_number' => $number]);

            return true;
        }, 5);

        return $deleted
            ? redirect()->route('offers.index')->with('success', 'Angebot wurde gelöscht. Die Reservierung wurde freigegeben.')
            : redirect()->route('offers.index')->with('error', 'Erledigte Angebote oder Angebote mit Lagerabbuchung können nicht gelöscht werden. Bitte als Nachweis behalten.');
    }

    private function validatedData(Request $request): array
    {
        return $request->validate(['customer_id' => ['required', 'exists:customers,id'], 'template_type' => ['required', 'in:with_company,without_company'], 'vat_enabled' => ['sometimes', 'required', 'boolean'], 'shipping_method' => ['nullable', 'string', 'max:255'], 'shipping_price_gross' => ['nullable', 'numeric', 'min:0'], 'carton_count' => ['nullable', 'required_if:shipping_method,Lieferung', 'integer', 'min:1', 'max:9999'], 'notes' => ['nullable', 'string'], 'hellocash_invoice_number' => ['nullable', 'string', 'max:100'], 'items' => ['required', 'array'], 'items.*.product_id' => ['nullable', 'exists:products,id'], 'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999.999', 'decimal:0,3'], 'items.*.line_total' => ['nullable', 'numeric', 'min:0', 'max:999999999.99']]);
    }

    private function cleanItems(array $items): Collection { return collect($items)->filter(fn ($item) => ! empty($item['product_id']) && (float) ($item['quantity'] ?? 0) > 0)->values(); }

    private function prepareItems(Customer $customer, Collection $items, Collection $products): array
    {
        $prepared = [];
        foreach ($items as $item) {
            $product = $products->get((int) $item['product_id']); $quantity = (float) $item['quantity']; if (! $product) continue;
            $pricing = $this->resolvePrice($product, $customer, $quantity);
            $automaticTotal = round($quantity * (float) $pricing['price'], 2);
            $hasManualTotal = array_key_exists('line_total', $item) && $item['line_total'] !== null && $item['line_total'] !== '';
            $lineTotal = $hasManualTotal ? round((float) $item['line_total'], 2) : $automaticTotal;
            $effectiveUnitPrice = $quantity > 0 ? round($lineTotal / $quantity, 4) : (float) $pricing['price'];
            $prepared[] = ['product_id' => $product->id, 'product_name' => $product->name, 'product_code' => $product->product_code, 'quantity' => $quantity, 'unit' => $product->unit, 'tier_key' => $pricing['key'], 'tier_label' => $pricing['label'], 'unit_price' => $effectiveUnitPrice, 'line_total' => $lineTotal];
        } return $prepared;
    }

    private function resolvePrice(Product $product, Customer $customer, float $quantity): array
    {
        $groupId = $customer->customer_group_id;
        $pricing = null;

        if ($groupId && ! $product->usesPriceTiers()) {
            $rule = ManualPriceRule::query()
                ->where('product_id', $product->id)
                ->where('customer_group_id', $groupId)
                ->where('min_quantity', '<=', $quantity)
                ->where(fn ($q) => $q->whereNull('max_quantity')->orWhere('max_quantity', '>=', $quantity))
                ->orderByDesc('min_quantity')
                ->first();

            if ($rule && $rule->price !== null && (float) $rule->price > 0) {
                $pricing = ['key' => 'manual:' . $rule->id, 'label' => $rule->rangeLabel($product->unitLabel('de')), 'price' => (float) $rule->price];
            }
        } elseif ($groupId) {
            $tier = ProductPriceTier::query()
                ->where('product_id', $product->id)
                ->where('customer_group_id', $groupId)
                ->where('min_grams', '<=', $quantity)
                ->where(fn ($q) => $q->whereNull('max_grams')->orWhere('max_grams', '>=', $quantity))
                ->orderByDesc('min_grams')
                ->first();

            if ($tier && $tier->price !== null && (float) $tier->price > 0) {
                $pricing = ['key' => $tier->tier_key, 'label' => $tier->tier_label, 'price' => (float) $tier->price];
            }
        }

        if ($pricing === null) {
            throw ValidationException::withMessages([
                'items' => 'Für „' . $product->name . '“ ist in dieser Kundengruppe und Menge kein gültiger Verkaufspreis hinterlegt. Bitte zuerst die Preisregel pflegen.',
            ]);
        }

        return $pricing;
    }

    /** Vergleichbarer Stand eines Angebots für den Angebotsverlauf. */
    private function editSnapshot(Offer $offer): array
    {
        $offer->loadMissing('customer');
        $items = $offer->items()->orderBy('id')->get(['product_id', 'product_name', 'quantity']);

        return [
            'customer' => $offer->customer?->company_name,
            'vat_rate' => (int) ($offer->vat_rate ?? 0),
            'template_type' => $offer->template_type,
            'shipping_method' => $offer->shipping_method,
            'shipping_price_gross' => $offer->shipping_price_gross === null ? null : round((float) $offer->shipping_price_gross, 2),
            'carton_count' => $offer->carton_count === null ? null : (int) $offer->carton_count,
            'notes' => $offer->notes,
            'hellocash_invoice_number' => $offer->hellocash_invoice_number,
            'total' => round((float) $offer->total, 2),
            'items' => $items->groupBy('product_id')->map(fn ($rows) => [
                'product' => (string) $rows->first()->product_name,
                'quantity' => round((float) $rows->sum('quantity'), 3),
            ])->all(),
        ];
    }

    /** Unterschiede zweier Stände; nur tatsächlich geänderte Werte. */
    private function editChanges(array $before, array $after): array
    {
        $fields = [];
        foreach (['customer', 'vat_rate', 'template_type', 'shipping_method', 'shipping_price_gross', 'carton_count', 'hellocash_invoice_number'] as $field) {
            if ($before[$field] !== $after[$field]) {
                $fields[$field] = ['old' => $before[$field], 'new' => $after[$field]];
            }
        }
        if ((string) $before['notes'] !== (string) $after['notes']) {
            $fields['notes'] = ['old' => null, 'new' => null];
        }

        $items = ['added' => [], 'removed' => [], 'changed' => []];
        foreach ($after['items'] as $productId => $item) {
            $old = $before['items'][$productId] ?? null;
            if ($old === null) {
                $items['added'][] = $item;
            } elseif (abs($old['quantity'] - $item['quantity']) > 0.0005) {
                $items['changed'][] = ['product' => $item['product'], 'old' => $old['quantity'], 'new' => $item['quantity']];
            }
        }
        foreach ($before['items'] as $productId => $item) {
            if (! isset($after['items'][$productId])) {
                $items['removed'][] = $item;
            }
        }

        return ['changes' => $fields, 'items' => array_filter($items)];
    }

    private function syncOfferItems(Offer $offer, array $prepared): void { foreach ($prepared as $item) $offer->items()->create($item); }
    private function canEdit(Offer $offer): bool
    {
        if ($offer->isFinal() || $offer->completed_at !== null
            || ($offer->status === Offer::STATUS_OFFER && $offer->reserved_until?->isPast())) {
            return false;
        }

        if (auth()->user()?->isSales()) {
            return $offer->status === Offer::STATUS_OFFER;
        }

        return auth()->user()?->isManager() ?? false;
    }
    private function customers(): Collection { return Customer::query()->with('group')->orderByRaw('LOWER(company_name) ASC')->get(); }
    /** Bulk stock metadata; never query inventory once per option or row. */
    private function products(?Offer $editingOffer = null): Collection
    {
        $products = Product::query()->active()->with(['categories', 'priceTiers', 'manualPriceRules'])->naturalNameOrder()->get();
        $stock = app(InventoryAvailability::class)->snapshot($products, excludeOffer: $editingOffer?->id);
        foreach ($products as $product) {
            $product->setAttribute('offer_editor_stock', $stock[$product->id]);
            $product->setAttribute('offer_editor_available_stock', $stock[$product->id]['max'] / 1000);
        }

        return $products;
    }

    public function stockPreview(Request $request): JsonResponse
    {
        app(ReservationReleaseService::class)->releaseExpired();
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:200'],
            'product_ids.*' => ['required', 'integer', 'distinct'],
            'offer_id' => ['nullable', 'integer', 'exists:offers,id'],
        ]);
        $offer = isset($data['offer_id']) ? Offer::query()->findOrFail($data['offer_id']) : null;
        if ($offer !== null) {
            abort_unless($this->canEdit($offer), 403);
        }
        $products = Product::query()->active()->whereIn('id', $data['product_ids'])->get();

        return response()->json(['stock' => app(InventoryAvailability::class)->snapshot($products, excludeOffer: $offer?->id)])
            ->header('Cache-Control', 'no-store');
    }

    private function templates(): array { return ['with_company' => 'Mit Firmendaten & Logo', 'without_company' => 'Ohne Firmendaten & Logo']; }
    private function statuses(): array { return Offer::STATUS_LABELS; }
    private function normalizeShippingData(array $data): array
    {
        $data['shipping_price_gross'] = isset($data['shipping_price_gross']) && $data['shipping_price_gross'] !== ''
            ? round((float) $data['shipping_price_gross'], 2)
            : null;

        if (($data['shipping_method'] ?? null) !== 'Lieferung') {
            $data['carton_count'] = null;
        } elseif (isset($data['carton_count'])) {
            $data['carton_count'] = (int) $data['carton_count'];
        }

        return $data;
    }
}
