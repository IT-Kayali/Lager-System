<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\StatisticsService;
use Illuminate\Http\Request;

/**
 * ERP15: Bestand nach Einheiten (Gramm → kg, Liter und Stück separat) statt
 * einer gemischten Gesamtsumme – in der Statistik-Lagerübersicht sowie je
 * Kategorie in der Kategorieliste und der Kategorievorschau.
 */
beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);

    $this->oil = $oil = ProductCategory::query()->create(['name' => 'Öl']);
    $alcohol = ProductCategory::query()->create(['name' => 'Alkohol']);
    $bottles = ProductCategory::query()->create(['name' => 'Flaschen']);

    $make = function (string $name, string $unit, float $quantity, ?ProductCategory $category) {
        $product = Product::query()->create(['name' => $name, 'unit' => $unit, 'minimum_stock' => 0]);
        if ($category) {
            $product->categories()->attach($category->id);
        }
        ProductBatch::query()->create(['product_id' => $product->id, 'quantity' => $quantity, 'received_at' => now()->toDateString()]);

        return $product;
    };

    $this->oilA = $make('Duftöl A', 'gram', 1500000, $oil);
    $make('Duftöl B', 'gram', 250500, $oil);
    $make('Ethanol', 'liter', 500, $alcohol);
    $make('Flasche 100 ml', 'piece', 200, $bottles);
    $make('Ohne Zuordnung', 'piece', 7, null);

    $group = CustomerGroup::query()->create(['name' => 'Statistik Gruppe', 'slug' => 'statistik-gruppe', 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Statistik Kunde']);
    $offer = Offer::query()->create([
        'customer_id' => $customer->id, 'user_id' => $this->manager->id, 'status' => Offer::STATUS_OFFER,
        'template_type' => 'with_company', 'document_type' => 'offer', 'subtotal' => 0, 'total' => 0,
        'reserved_until' => now()->addHours(72),
    ]);
    $offer->items()->create([
        'product_id' => $this->oilA->id, 'product_name' => 'Duftöl A', 'product_code' => 'A',
        'quantity' => 2500, 'unit_price' => 0, 'line_total' => 0,
    ]);
});

function stockStatistics(): array
{
    $service = app(StatisticsService::class);

    return $service->build($service->filters(Request::create('/statistics', 'GET')))['stock'];
}

it('summiert den Bestand je Einheit und rechnet Gramm in Kilogramm um', function () {
    $units = collect(stockStatistics()['unit_totals'])->keyBy('label');

    expect($units->keys()->all())->toBe(['kg', 'L', 'Stück'])
        ->and($units['kg']['total'])->toBe(1750.5)
        ->and($units['kg']['reserved'])->toBe(2.5)
        ->and($units['kg']['available'])->toBe(1748.0)
        ->and($units['L']['total'])->toBe(500.0)
        ->and($units['Stück']['total'])->toBe(207.0)
        ->and($units['Stück']['products'])->toBe(2);
});

it('zeigt die Lagerübersicht mit Einheiten statt einer Mischsumme', function () {
    $this->actingAs($this->manager)->get(route('statistics.index'))
        ->assertOk()
        ->assertSeeText('Lagerübersicht')
        ->assertSeeText('1.750,5 kg')
        ->assertSeeText('500 L')
        ->assertSeeText('207 Stück')
        ->assertSeeText('1.748 kg')
        ->assertDontSeeText('Bestand nach Kategorien')
        ->assertDontSeeText('1.751.207,00');
});

it('zeigt den Bestand je Einheit in der Kategorieliste', function () {
    $html = $this->actingAs($this->manager)->get(route('product-categories.index'))->assertOk()->getContent();
    $text = preg_replace('/\s+/', ' ', strip_tags($html));

    expect($text)->toContain('Gesamtbestand')
        ->toContain('Öl #d4af37') // Zeile der Kategorie Öl
        ->toMatch('/Öl .*? 2 1\.750,5 kg 2,5 kg 1\.748 kg/u')
        ->toMatch('/Alkohol .*? 1 500 L 0 L 500 L/u')
        ->toMatch('/Flaschen .*? 1 200 Stück 0 Stück 200 Stück/u');
});

it('zeigt den Bestand je Einheit in der Kategorievorschau', function () {
    $text = preg_replace('/\s+/', ' ', strip_tags(
        $this->actingAs($this->manager)->get(route('product-categories.show', $this->oil))->assertOk()->getContent()
    ));

    expect($text)->toContain('Gesamtbestand 1.750,5 kg')
        ->toContain('Reserviert 2,5 kg')
        ->toContain('Verfügbar 1.748 kg');
});

it('verändert keine gespeicherten Bestände', function () {
    stockStatistics();

    expect((float) ProductBatch::query()->where('product_id', $this->oilA->id)->value('quantity'))->toBe(1500000.0);
});
