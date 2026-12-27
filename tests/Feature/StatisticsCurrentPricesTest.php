<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\ManualPriceRule;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPriceTier;
use App\Models\User;
use App\Services\CurrentPriceValuationService;
use App\Services\StatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->manager = User::factory()->create([
        'role' => User::ROLE_MANAGER,
        'is_active' => true,
    ]);

    $this->group = CustomerGroup::query()->create([
        'name' => 'ERP07 Gruppe',
        'slug' => 'erp07-gruppe',
        'color' => '#D4AD16',
    ]);

    $this->customer = Customer::query()->create([
        'customer_group_id' => $this->group->id,
        'company_name' => 'ERP07 Testkunde',
    ]);

    $this->manualCategory = ProductCategory::query()->create([
        'name' => 'ERP07 Manuelle Preise',
        'price_tiers_enabled' => false,
    ]);
});

function erp07ManualProduct(ProductCategory $category, string $name, ?string $price, int $groupId): Product
{
    $product = Product::query()->create([
        'name' => $name,
        'unit' => 'gram',
        'minimum_stock' => 0,
    ]);
    $product->categories()->attach($category->id);

    if ($price !== null) {
        ManualPriceRule::query()->create([
            'product_id' => $product->id,
            'customer_group_id' => $groupId,
            'min_quantity' => 1,
            'max_quantity' => null,
            'price' => $price,
        ]);
    }

    return $product;
}

function erp07CompletedOffer(Customer $customer, User $user, array $lines): Offer
{
    $total = collect($lines)->sum(fn (array $line) => $line[2]);

    $offer = Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'status' => Offer::STATUS_COMPLETED,
        'subtotal' => $total,
        'total' => $total,
        'completed_at' => now(),
    ]);

    foreach ($lines as [$product, $quantity, $lineTotal]) {
        $offer->items()->create([
            'product_id' => $product->id,
            'product_code' => $product->product_code,
            'product_name' => $product->name,
            'quantity' => $quantity,
            'unit' => $product->unit,
            'unit_price' => $lineTotal / $quantity,
            'line_total' => $lineTotal,
        ]);
    }

    return $offer;
}

function erp07Statistics(array $query): array
{
    $service = app()->make(StatisticsService::class);

    return $service->build($service->filters(Request::create('/statistics', 'GET', $query + ['period' => 'all'])));
}

it('defaults the statistics price basis to agreed offer prices and rejects unknown values', function () {
    $service = app(StatisticsService::class);

    expect($service->filters(Request::create('/statistics', 'GET'))['price_basis'])->toBe('agreed')
        ->and($service->filters(Request::create('/statistics', 'GET', ['price_basis' => 'current']))['price_basis'])->toBe('current')
        ->and($service->filters(Request::create('/statistics', 'GET', ['price_basis' => 'manipuliert']))['price_basis'])->toBe('agreed');
});

it('values completed sales with todays prices without changing stored offer amounts', function () {
    $product = erp07ManualProduct($this->manualCategory, 'ERP07 Duftöl', '0.50000', $this->group->id);

    // Historisch gespeicherter (fehlerhafter) Betrag: 100 g zu 1.000 €.
    $offer = erp07CompletedOffer($this->customer, $this->manager, [[$product, 100, 1000]]);

    $current = erp07Statistics(['price_basis' => 'current']);
    $agreed = erp07Statistics(['price_basis' => 'agreed']);

    expect((float) $current['summary']['completed_revenue'])->toBe(50.0)
        ->and((float) $current['summary']['offers_value'])->toBe(50.0)
        ->and((float) $current['products']['top'][0]->revenue)->toBe(50.0)
        ->and((float) $current['customers']['top'][0]['revenue'])->toBe(50.0)
        ->and((float) $current['operations']['employee_rows'][0]['revenue'])->toBe(50.0)
        ->and(array_sum($current['charts']['salesTrend']['data']))->toEqual(50.0)
        ->and($current['sales']['recent_values'][$offer->id])->toEqual(50.0)
        ->and($current['summary']['price_basis']['missing_items'])->toBe(0);

    expect((float) $agreed['summary']['completed_revenue'])->toBe(1000.0)
        ->and((float) $agreed['products']['top'][0]->revenue)->toBe(1000.0)
        ->and((float) $agreed['customers']['top'][0]['revenue'])->toBe(1000.0)
        ->and($agreed['sales']['recent_values'])->toBeNull();

    $offer->refresh()->load('items');

    expect((float) $offer->total)->toBe(1000.0)
        ->and((float) $offer->subtotal)->toBe(1000.0)
        ->and((float) $offer->items->first()->line_total)->toBe(1000.0);
});

it('excludes positions without a valid current price and lists the affected sale', function () {
    $priced = erp07ManualProduct($this->manualCategory, 'ERP07 Mit Preis', '2.00000', $this->group->id);
    $unpriced = erp07ManualProduct($this->manualCategory, 'ERP07 Ohne Preis', null, $this->group->id);

    $offer = erp07CompletedOffer($this->customer, $this->manager, [
        [$priced, 10, 15],
        [$unpriced, 5, 99],
    ]);

    $current = erp07Statistics(['price_basis' => 'current']);

    expect((float) $current['summary']['completed_revenue'])->toBe(20.0)
        ->and($current['summary']['price_basis']['missing_items'])->toBe(1)
        ->and($current['summary']['price_basis']['missing_offers_count'])->toBe(1)
        ->and($current['summary']['price_basis']['missing_offers'])->toBe([$offer->offer_number]);
});

it('applies product filters to the current price valuation', function () {
    $first = erp07ManualProduct($this->manualCategory, 'ERP07 Erstes', '1.00000', $this->group->id);
    $second = erp07ManualProduct($this->manualCategory, 'ERP07 Zweites', '3.00000', $this->group->id);

    erp07CompletedOffer($this->customer, $this->manager, [
        [$first, 10, 500],
        [$second, 10, 500],
    ]);

    $filtered = erp07Statistics(['product_id' => $second->id, 'price_basis' => 'current']);

    expect((float) $filtered['summary']['completed_revenue'])->toBe(30.0)
        ->and($filtered['products']['top'])->toHaveCount(1)
        ->and((float) $filtered['products']['top'][0]->revenue)->toBe(30.0);
});

it('uses the same manual and tier prices as the offer price preview', function () {
    $manual = Product::query()->create(['name' => 'ERP07 Manuell Staffel', 'unit' => 'gram', 'minimum_stock' => 0]);
    $manual->categories()->attach($this->manualCategory->id);
    ManualPriceRule::query()->create(['product_id' => $manual->id, 'customer_group_id' => $this->group->id, 'min_quantity' => 1, 'max_quantity' => 99.999, 'price' => '0.40000']);
    ManualPriceRule::query()->create(['product_id' => $manual->id, 'customer_group_id' => $this->group->id, 'min_quantity' => 100, 'max_quantity' => null, 'price' => '0.30000']);

    $tierCategory = ProductCategory::query()->create(['name' => 'ERP07 Staffelpreise', 'price_tiers_enabled' => true]);
    $tiered = Product::query()->create(['name' => 'ERP07 Staffelprodukt', 'unit' => 'gram', 'minimum_stock' => 0]);
    $tiered->categories()->attach($tierCategory->id);
    ProductPriceTier::query()->where('product_id', $tiered->id)->delete();
    ProductPriceTier::query()->create(['product_id' => $tiered->id, 'customer_group_id' => $this->group->id, 'tier_key' => 'erp07-small', 'tier_label' => '1–499 g', 'min_grams' => 1, 'max_grams' => 499, 'price' => '0.25000']);
    ProductPriceTier::query()->create(['product_id' => $tiered->id, 'customer_group_id' => $this->group->id, 'tier_key' => 'erp07-large', 'tier_label' => 'ab 500 g', 'min_grams' => 500, 'max_grams' => null, 'price' => '0.12345']);

    $valuation = app(CurrentPriceValuationService::class);

    foreach ([[$manual, 50], [$manual, 100], [$manual, 250], [$tiered, 250], [$tiered, 499], [$tiered, 500], [$tiered, 1000]] as [$product, $quantity]) {
        $preview = $this->actingAs($this->manager)
            ->getJson(route('offers.price-preview', [
                'customer_id' => $this->customer->id,
                'product_id' => $product->id,
                'quantity' => $quantity,
            ]))
            ->assertOk()
            ->json();

        expect($valuation->lineTotal($product->id, $this->group->id, (float) $quantity))
            ->toEqual((float) $preview['line_total']);
    }

    expect($valuation->lineTotal($tiered->id, null, 100.0))->toBeNull()
        ->and($valuation->lineTotal($tiered->id, $this->group->id, 0.0))->toBeNull();
});

it('uses agreed offer prices on the statistics page without a price basis field', function () {
    $this->actingAs($this->manager)
        ->get(route('statistics.index'))
        ->assertOk()
        ->assertDontSee('name="price_basis"', false)
        ->assertDontSeeText('Heutige Preise');

    $this->actingAs($this->manager)
        ->get(route('statistics.index', ['price_basis' => 'current']))
        ->assertOk()
        ->assertSeeText('Preisbasis: Heutige Preise');
});

it('keeps the statistics page restricted to managers', function () {
    $sales = User::factory()->create([
        'role' => User::ROLE_SALES,
        'is_active' => true,
    ]);

    $this->actingAs($sales)
        ->get(route('statistics.index', ['price_basis' => 'current']))
        ->assertForbidden();
});
