<?php

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;

/**
 * ERP G: Produktübersicht nach Kategorie filtern, inkl. „Ohne Kategorie“,
 * damit nicht kategorisierte Produkte schnell gefunden werden.
 */
beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $this->sales = User::factory()->create(['role' => User::ROLE_SALES, 'is_active' => true]);

    $this->oil = ProductCategory::query()->create(['name' => 'Filter Öl', 'price_tiers_enabled' => false]);
    $this->bottle = ProductCategory::query()->create(['name' => 'Filter Flakon', 'price_tiers_enabled' => false]);

    $this->oilProduct = Product::query()->create(['name' => 'Filterprodukt Öl', 'unit' => 'gram', 'minimum_stock' => 0]);
    $this->oilProduct->categories()->attach($this->oil->id);

    $this->bottleProduct = Product::query()->create(['name' => 'Filterprodukt Flakon', 'unit' => 'piece', 'minimum_stock' => 0]);
    $this->bottleProduct->categories()->attach($this->bottle->id);

    $this->uncategorized = Product::query()->create(['name' => 'Filterprodukt Ohne', 'unit' => 'piece', 'minimum_stock' => 0]);
});

function productNamesOnPage(\Illuminate\Testing\TestResponse $response): array
{
    return $response->viewData('products')->getCollection()->pluck('name')->sort()->values()->all();
}

it('zeigt die Kategorieauswahl mit „Ohne Kategorie“ und Anzahl', function () {
    $this->actingAs($this->manager)->get(route('products.index'))
        ->assertOk()
        ->assertSee('name="category"', false)
        ->assertSee('Alle Kategorien')
        ->assertSee('Ohne Kategorie (1)')
        ->assertSee('Filter Öl')
        ->assertSee('Filter Flakon');
});

it('findet nur Produkte ohne Kategorie', function () {
    $response = $this->actingAs($this->manager)->get(route('products.index', ['category' => 'none']))->assertOk();

    expect(productNamesOnPage($response))->toBe(['Filterprodukt Ohne']);
    $response->assertSee('products-reset-btn', false);
});

it('filtert nach einer bestimmten Kategorie und kombiniert mit der Suche', function () {
    $response = $this->actingAs($this->manager)->get(route('products.index', ['category' => $this->oil->id]))->assertOk();
    expect(productNamesOnPage($response))->toBe(['Filterprodukt Öl']);

    $response = $this->get(route('products.index', ['category' => 'none', 'search' => 'Öl']))->assertOk();
    expect(productNamesOnPage($response))->toBe([]);
});

it('ignoriert ungültige Kategoriewerte', function () {
    $response = $this->actingAs($this->manager)->get(route('products.index', ['category' => 'abc']))->assertOk();

    expect(productNamesOnPage($response))->toBe(['Filterprodukt Flakon', 'Filterprodukt Ohne', 'Filterprodukt Öl']);
});

it('bietet den Filter auch in der Produktübersicht des Verkaufs an', function () {
    $response = $this->actingAs($this->sales)->get(route('sales.products.index', ['category' => 'none']))
        ->assertOk()
        ->assertSee('Ohne Kategorie (1)');

    expect(productNamesOnPage($response))->toBe(['Filterprodukt Ohne']);
});

it('behält den Kategoriefilter beim Blättern', function () {
    foreach (range(1, 16) as $number) {
        Product::query()->create(['name' => 'Ohne Kategorie '.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'unit' => 'piece', 'minimum_stock' => 0]);
    }

    $response = $this->actingAs($this->manager)->get(route('products.index', ['category' => 'none']))->assertOk();

    expect($response->viewData('products')->total())->toBe(17)
        ->and($response->viewData('products')->nextPageUrl())->toContain('category=none');
});
