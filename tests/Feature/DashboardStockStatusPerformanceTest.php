<?php

use App\Models\ApplicationSetting;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard-Lagerstatus: Bestände gebündelt laden (statt Abfragen je Produkt)
 * bei unverändertem Ergebnis von available_stock und stock_status.
 */
function stockPerfProduct(string $name, float $minimum, array $batches): Product
{
    $product = Product::query()->create(['name' => $name, 'unit' => 'gram', 'minimum_stock' => $minimum]);

    foreach ($batches as $index => $quantity) {
        $product->batches()->create([
            'batch_number' => sprintf('T-%s-%d', $product->id, $index),
            'quantity' => $quantity,
            'received_at' => now()->subDays(10),
        ]);
    }

    return $product;
}

beforeEach(function () {
    ApplicationSetting::putValue('low_stock_warning_percentage', 20, 'integer');

    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $group = CustomerGroup::query()->create(['name' => 'Gold', 'slug' => 'gold', 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Status Kunde']);

    $this->ok = stockPerfProduct('Status OK', 100, [500]);
    $this->critical = stockPerfProduct('Status Kritisch', 100, [150]);
    $this->low = stockPerfProduct('Status Niedrig', 100, [60, 50]);
    $this->noMinimum = stockPerfProduct('Ohne Mindestbestand', 0, []);
    $this->criticalWithoutBatches = stockPerfProduct('Ohne Charge', 10, []);

    $reserving = Offer::query()->create([
        'customer_id' => $customer->id, 'user_id' => $this->manager->id, 'status' => Offer::STATUS_OFFER,
        'template_type' => 'with_company', 'document_type' => 'offer', 'subtotal' => 0, 'total' => 0,
    ]);
    $reserving->items()->create([
        'product_id' => $this->critical->id, 'product_code' => $this->critical->product_code,
        'product_name' => $this->critical->name, 'quantity' => 60, 'unit' => 'gram', 'unit_price' => 0, 'line_total' => 0,
    ]);

    $completed = Offer::query()->create([
        'customer_id' => $customer->id, 'user_id' => $this->manager->id, 'status' => Offer::STATUS_COMPLETED,
        'template_type' => 'with_company', 'document_type' => 'offer', 'subtotal' => 0, 'total' => 0,
    ]);
    $completed->items()->create([
        'product_id' => $this->ok->id, 'product_code' => $this->ok->product_code,
        'product_name' => $this->ok->name, 'quantity' => 300, 'unit' => 'gram', 'unit_price' => 0, 'line_total' => 0,
    ]);
});

it('liefert mit gebündeltem Laden exakt dieselben Bestände und Status wie die Einzelberechnung', function () {
    $single = Product::query()->orderBy('id')->get()->mapWithKeys(fn (Product $product) => [
        $product->id => [$product->stock_status, $product->total_stock, $product->reserved_stock, $product->available_stock],
    ]);

    $preloaded = Product::query()->orderBy('id')->get();
    Product::preloadStock($preloaded);

    DB::enableQueryLog();
    $bulk = $preloaded->mapWithKeys(fn (Product $product) => [
        $product->id => [$product->stock_status, $product->total_stock, $product->reserved_stock, $product->available_stock],
    ]);
    $queriesAfterPreload = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($bulk->all())->toEqual($single->all())
        ->and($queriesAfterPreload)->toBe(0)
        ->and($bulk[$this->ok->id][0])->toBe('ok')
        ->and($bulk[$this->critical->id])->toEqual(['critical', 150.0, 60.0, 90.0])
        ->and($bulk[$this->low->id])->toEqual(['low', 110.0, 0.0, 110.0])
        ->and($bulk[$this->noMinimum->id][0])->toBe('ok')
        ->and($bulk[$this->criticalWithoutBatches->id])->toEqual(['critical', 0.0, 0.0, 0.0]);
});

it('zeigt im Dashboard die korrekten Lagerstatus-Zahlen mit wenigen Abfragen', function () {
    foreach (range(1, 30) as $number) {
        stockPerfProduct('Weiteres Produkt '.$number, 5, [100]);
    }

    DB::enableQueryLog();
    $html = $this->actingAs($this->manager)->get(route('dashboard'))->assertOk()->getContent();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($html)->toMatch('/Kritisch<\/span>\s*<\/span>\s*<b class="num">2<\/b>/')
        ->toMatch('/Niedrig<\/span>\s*<\/span>\s*<b class="num">1<\/b>/')
        ->and($queries)->toBeLessThan(60);
});
