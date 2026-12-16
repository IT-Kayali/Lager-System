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

/**
 * Prüft anhand der ausgegebenen Liste, welche Testprodukte angezeigt werden.
 * (Die Antwort wird von der CSP-Middleware umgewandelt; View-Daten stehen
 * im Test daher nicht zur Verfügung.)
 */
function assertProductsShown(\Illuminate\Testing\TestResponse $response, array $shown, array $hidden): void
{
    foreach ($shown as $name) {
        $response->assertSee($name);
    }
    foreach ($hidden as $name) {
        $response->assertDontSee($name);
    }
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

    assertProductsShown($response, ['Filterprodukt Ohne'], ['Filterprodukt Öl', 'Filterprodukt Flakon']);
    $response->assertSee('products-reset-btn', false);
});

it('filtert nach einer bestimmten Kategorie und kombiniert mit der Suche', function () {
    $response = $this->actingAs($this->manager)->get(route('products.index', ['category' => $this->oil->id]))->assertOk();
    assertProductsShown($response, ['Filterprodukt Öl'], ['Filterprodukt Ohne', 'Filterprodukt Flakon']);

    $response = $this->get(route('products.index', ['category' => 'none', 'search' => 'Flakon']))->assertOk();
    assertProductsShown($response, [], ['Filterprodukt Öl', 'Filterprodukt Ohne', 'Filterprodukt Flakon']);
});

it('ignoriert ungültige Kategoriewerte', function () {
    $response = $this->actingAs($this->manager)->get(route('products.index', ['category' => 'abc']))->assertOk();

    assertProductsShown($response, ['Filterprodukt Flakon', 'Filterprodukt Ohne', 'Filterprodukt Öl'], []);
    $response->assertDontSee('products-reset-btn', false);
});

it('bietet den Filter auch in der Produktübersicht des Verkaufs an', function () {
    $response = $this->actingAs($this->sales)->get(route('sales.products.index', ['category' => 'none']))
        ->assertOk()
        ->assertSee('Ohne Kategorie (1)');

    assertProductsShown($response, ['Filterprodukt Ohne'], ['Filterprodukt Öl', 'Filterprodukt Flakon']);
});

it('behält den Kategoriefilter beim Blättern', function () {
    foreach (range(1, 16) as $number) {
        Product::query()->create(['name' => 'Seite Ohne '.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'unit' => 'piece', 'minimum_stock' => 0]);
    }

    $this->actingAs($this->manager)->get(route('products.index', ['category' => 'none']))
        ->assertOk()
        ->assertSee('Ohne Kategorie (17)')
        ->assertSee('category=none&amp;page=2', false);

    $this->get(route('products.index', ['category' => 'none', 'page' => 2]))
        ->assertOk()
        ->assertDontSee('Filterprodukt Öl')
        ->assertDontSee('Filterprodukt Flakon');
});
