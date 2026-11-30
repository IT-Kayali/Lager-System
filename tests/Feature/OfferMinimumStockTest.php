<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use App\Models\StockMovement;
use App\Services\OfferFulfillmentService;

function offerStockFixture(float $minimum = 20): array
{
    $manager = User::factory()->create([
        'role' => User::ROLE_MANAGER,
        'is_active' => true,
    ]);

    $group = CustomerGroup::query()->create([
        'name' => 'Mindestbestand Testgruppe',
        'slug' => 'minimum-stock-test',
        'color' => '#D4AD16',
    ]);

    $customer = Customer::query()->create([
        'customer_group_id' => $group->id,
        'company_name' => 'Mindestbestand Testkunde',
    ]);

    $product = Product::query()->create([
        'name' => 'Mindestbestand Testprodukt',
        'unit' => 'gram',
        'minimum_stock' => $minimum,
    ]);

    // Stock tests need a valid price for every tested quantity, including below 50 g.
    // Pricing-specific behavior is covered separately in CategoryPricingModeTest.
    $category = \App\Models\ProductCategory::query()->create([
        'name' => 'Mindestbestand Testkategorie',
        'price_tiers_enabled' => false,
    ]);
    $product->categories()->attach($category->id);
    \App\Models\ManualPriceRule::query()->create([
        'product_id' => $product->id,
        'customer_group_id' => $group->id,
        'min_quantity' => 1,
        'max_quantity' => null,
        'price' => '0.50000',
    ]);

    ProductBatch::query()->create([
        'product_id' => $product->id,
        'quantity' => 100,
        'received_at' => now()->toDateString(),
    ]);

    return [$manager, $customer, $product];
}

function offerStockPayload(
    Customer $customer,
    Product $product,
    array $quantities
): array {
    return [
        'customer_id' => $customer->id,
        'template_type' => 'with_company',
        'shipping_method' => 'Abholung',
        'items' => array_map(
            fn ($quantity) => [
                'product_id' => $product->id,
                'quantity' => $quantity,
            ],
            $quantities
        ),
    ];
}

it('rejects quantities exceeding the minimum stock limit', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [81])
        )
        ->assertSessionHasErrors('items');

    expect((float) $product->fresh()->total_stock)->toBe(100.0)
        ->and((float) $product->fresh()->reserved_stock)->toBe(0.0);
});

it('allows exactly the maximum sellable stock', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [80])
        )
        ->assertSessionHasNoErrors();

    expect((float) $product->fresh()->total_stock)->toBe(100.0)
        ->and((float) $product->fresh()->reserved_stock)->toBe(80.0)
        ->and((float) $product->fresh()->available_stock)->toBe(20.0);
});

it('supports a minimum stock of zero', function () {
    [$manager, $customer, $product] = offerStockFixture(0);

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [100])
        )
        ->assertSessionHasNoErrors();

    expect((float) $product->fresh()->reserved_stock)->toBe(100.0)
        ->and((float) $product->fresh()->available_stock)->toBe(0.0);
});

it('aggregates repeated product positions before validation', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [45, 40])
        )
        ->assertSessionHasErrors('items');

    expect((float) $product->fresh()->reserved_stock)->toBe(0.0);
});

it('includes existing offer reservations in the available quantity', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [30])
        )
        ->assertSessionHasNoErrors();

    $this->post(
        route('offers.store'),
        offerStockPayload($customer, $product, [51])
    )->assertSessionHasErrors('items');

    expect((float) $product->fresh()->reserved_stock)->toBe(30.0);
});

it('excludes the current offer reservation when editing', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [60])
        )
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();

    $this->put(
        route('offers.update', $offer),
        offerStockPayload($customer, $product, [80])
    )->assertSessionHasNoErrors();

    expect((float) $product->fresh()->reserved_stock)->toBe(80.0);

    $this->put(
        route('offers.update', $offer),
        offerStockPayload($customer, $product, [81])
    )->assertSessionHasErrors('items');

    expect((float) $product->fresh()->reserved_stock)->toBe(80.0);
});

it('releases reservations without increasing physical stock when deleted', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [60])
        )
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();

    $this->delete(route('offers.destroy', $offer))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseMissing('offers', [
        'id' => $offer->id,
    ]);

    $this->assertDatabaseMissing('offer_items', [
        'offer_id' => $offer->id,
    ]);

    expect((float) $product->fresh()->total_stock)->toBe(100.0)
        ->and((float) $product->fresh()->reserved_stock)->toBe(0.0)
        ->and((float) $product->fresh()->max_reservable)->toBe(80.0);
});

it('returns reservation-aware stock through the live preview endpoint', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [30])
        )
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();

    $this->getJson(route('offers.stock-preview', [
        'product_ids' => [$product->id],
    ]))
        ->assertOk()
        ->assertJsonPath("stock.{$product->id}.max", 50000);

    $this->getJson(route('offers.stock-preview', [
        'product_ids' => [$product->id],
        'offer_id' => $offer->id,
    ]))
        ->assertOk()
        ->assertJsonPath("stock.{$product->id}.max", 80000);
});

it('deducts completed offers only once and protects their history', function () {
    [$manager, $customer, $product] = offerStockFixture();

    $this->actingAs($manager)
        ->post(
            route('offers.store'),
            offerStockPayload($customer, $product, [80])
        )
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();

    app(OfferFulfillmentService::class)->complete($offer);

    expect((float) $product->fresh()->total_stock)->toBe(20.0)
        ->and((float) $product->fresh()->reserved_stock)->toBe(0.0);

    expect(fn () =>
        app(OfferFulfillmentService::class)->complete($offer->fresh())
    )->toThrow(RuntimeException::class);

    $this->delete(route('offers.destroy', $offer));

    $this->assertDatabaseHas('offers', [
        'id' => $offer->id,
        'status' => Offer::STATUS_COMPLETED,
    ]);

    expect((float) $product->fresh()->total_stock)->toBe(20.0);

    expect(
        StockMovement::query()
            ->where('reference_type', Offer::class)
            ->where('reference_id', $offer->id)
            ->count()
    )->toBe(1);
});
