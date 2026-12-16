<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerWalletTransaction;
use App\Models\ManualPriceRule;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\OfferRepricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $this->group = CustomerGroup::query()->create(['name' => 'Reprice Gruppe', 'slug' => 'reprice-gruppe', 'color' => '#D4AD16']);
    $this->customer = Customer::query()->create(['customer_group_id' => $this->group->id, 'company_name' => 'Reprice Kunde']);
    $this->category = ProductCategory::query()->create(['name' => 'Reprice Manuell', 'price_tiers_enabled' => false]);
});

function repriceProduct(ProductCategory $category, int $groupId, string $name, ?string $price): Product
{
    $product = Product::query()->create(['name' => $name, 'unit' => 'gram', 'minimum_stock' => 0]);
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

function repriceOffer(Customer $customer, User $user, string $status, array $lines, string $createdAt = '2026-11-20 10:00:00'): Offer
{
    $total = collect($lines)->sum(fn (array $line) => $line[2]);

    $offer = Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'status' => $status,
        'subtotal' => $total,
        'total' => $total,
        'completed_at' => $status === Offer::STATUS_COMPLETED ? $createdAt : null,
    ]);
    $offer->forceFill(['created_at' => Carbon::parse($createdAt), 'updated_at' => Carbon::parse($createdAt)])->saveQuietly();

    foreach ($lines as [$product, $quantity, $lineTotal]) {
        $offer->items()->create([
            'product_id' => $product->id,
            'product_code' => $product->product_code,
            'product_name' => $product->name,
            'quantity' => $quantity,
            'unit' => $product->unit,
            'tier_key' => 'alt',
            'tier_label' => 'Alte Stufe',
            'unit_price' => $lineTotal / $quantity,
            'line_total' => $lineTotal,
        ]);
    }

    return $offer;
}

it('previews without changing any order data', function () {
    $product = repriceProduct($this->category, $this->group->id, 'Vorschau Produkt', '0.50000');
    $offer = repriceOffer($this->customer, $this->user, Offer::STATUS_COMPLETED, [[$product, 100, 1000]]);

    $this->artisan('offers:reprice-current-prices')->assertSuccessful();

    expect((float) $offer->fresh()->total)->toBe(1000.0)
        ->and((float) $offer->items()->first()->line_total)->toBe(1000.0)
        ->and(ActivityLog::query()->where('action', 'offer.repriced_current_prices')->count())->toBe(0);
});

it('applies todays prices to final orders and keeps wallet bookings unchanged', function () {
    $product = repriceProduct($this->category, $this->group->id, 'Umstellung Produkt', '0.50000');
    // Eine bereits bestehende (historische) Guthabenbuchung zur Bestellung
    // darf die Preisumstellung nicht verändern oder verdoppeln. Seit ERP12
    // entstehen keine automatischen Buchungen mehr; die Buchung wird daher
    // ausdrücklich angelegt.
    $offer = repriceOffer($this->customer, $this->user, Offer::STATUS_COMPLETED, [[$product, 100, 1000]]);
    $offer->forceFill(['updated_at' => Carbon::parse('2026-11-21 09:00:00')])->saveQuietly();
    CustomerWalletTransaction::query()->create([
        'customer_id' => $this->customer->id,
        'offer_id' => $offer->id,
        'type' => CustomerWalletTransaction::TYPE_OFFER_DEBIT,
        'amount' => -1000,
        'balance_after' => -1000,
        'note' => 'Historische Belastung',
    ]);

    expect((float) CustomerWalletTransaction::query()->where('offer_id', $offer->id)->sum('amount'))->toBe(-1000.0);

    $this->artisan('offers:reprice-current-prices', ['--apply' => true, '--force' => true])->assertSuccessful();

    $offer->refresh();
    $item = $offer->items()->first();

    expect((float) $offer->total)->toBe(50.0)
        ->and((float) $offer->subtotal)->toBe(50.0)
        ->and($offer->updated_at->format('Y-m-d H:i'))->toBe('2026-11-21 09:00')
        ->and((float) $item->line_total)->toBe(50.0)
        ->and((float) $item->unit_price)->toBe(0.5)
        ->and($item->tier_key)->toStartWith('manual:')
        ->and((float) $item->quantity)->toBe(100.0)
        ->and((float) CustomerWalletTransaction::query()->where('offer_id', $offer->id)->sum('amount'))->toBe(-1000.0);

    $log = ActivityLog::query()->where('action', 'offer.repriced_current_prices')->sole();
    expect((float) $log->properties['old_total'])->toBe(1000.0)
        ->and((float) $log->properties['new_total'])->toBe(50.0)
        ->and($log->properties['changed_items'][0]['old_line_total'])->toEqual(1000.0);
});

it('does not touch open orders, positions without current price or orders after the cut-off date', function () {
    $priced = repriceProduct($this->category, $this->group->id, 'Mit Preis', '1.00000');
    $unpriced = repriceProduct($this->category, $this->group->id, 'Ohne Preis', null);

    $open = repriceOffer($this->customer, $this->user, Offer::STATUS_IN_PROGRESS, [[$priced, 10, 500]]);
    $mixed = repriceOffer($this->customer, $this->user, Offer::STATUS_CANCELLED, [[$priced, 10, 500], [$unpriced, 5, 77]]);
    $later = repriceOffer($this->customer, $this->user, Offer::STATUS_COMPLETED, [[$priced, 10, 7.65]], '2026-12-07 14:00:00');

    $this->artisan('offers:reprice-current-prices', ['--apply' => true, '--force' => true, '--until' => '2026-11-30'])->assertSuccessful();

    expect((float) $open->fresh()->total)->toBe(500.0)
        ->and((float) $later->fresh()->total)->toBe(7.65)
        ->and((float) $mixed->fresh()->total)->toBe(87.0)
        ->and((float) $mixed->items()->where('product_id', $unpriced->id)->value('line_total'))->toBe(77.0)
        ->and((float) $mixed->items()->where('product_id', $priced->id)->value('line_total'))->toBe(10.0);
});

it('does not create automatic wallet bookings when a zero amount order receives a price', function () {
    $product = repriceProduct($this->category, $this->group->id, 'Null Euro Produkt', '1.50000');
    $offer = repriceOffer($this->customer, $this->user, Offer::STATUS_COMPLETED, [[$product, 10, 0]]);

    expect(CustomerWalletTransaction::query()->count())->toBe(0);

    $this->artisan('offers:reprice-current-prices', ['--apply' => true, '--force' => true])->assertSuccessful();

    expect((float) $offer->fresh()->total)->toBe(15.0)
        ->and(CustomerWalletTransaction::query()->count())->toBe(0)
        ->and($this->customer->fresh()->wallet_balance)->toBe(0.0);
});

it('is idempotent when applied twice', function () {
    $product = repriceProduct($this->category, $this->group->id, 'Zweimal', '2.00000');
    repriceOffer($this->customer, $this->user, Offer::STATUS_RESERVATION_EXPIRED, [[$product, 3, 99]]);

    $service = app(OfferRepricingService::class);
    $this->artisan('offers:reprice-current-prices', ['--apply' => true, '--force' => true])->assertSuccessful();

    expect($service->plan()->where('changed_items', '>', 0))->toHaveCount(0)
        ->and(ActivityLog::query()->where('action', 'offer.repriced_current_prices')->count())->toBe(1);

    $this->artisan('offers:reprice-current-prices', ['--apply' => true, '--force' => true])->assertSuccessful();

    expect(ActivityLog::query()->where('action', 'offer.repriced_current_prices')->count())->toBe(1);
});

it('rejects an invalid cut-off date', function () {
    $this->artisan('offers:reprice-current-prices', ['--until' => '30.11.2026'])->assertExitCode(2);
});
