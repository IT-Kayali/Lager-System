<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;

/**
 * ERP14: Anzahl der meist- und wenigstverkauften Artikel im Dashboard frei wählbar.
 */
beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $group = CustomerGroup::query()->create(['name' => 'Gold', 'slug' => 'gold', 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Ranking Kunde']);

    $offer = Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $this->manager->id,
        'status' => Offer::STATUS_COMPLETED,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 0,
        'total' => 0,
    ]);

    // 15 Produkte: "Ranking 01" am meisten verkauft (15), "Ranking 15" am wenigsten (1).
    foreach (range(1, 15) as $number) {
        $product = Product::query()->create([
            'name' => sprintf('Ranking %02d', $number),
            'unit' => 'piece',
            'minimum_stock' => 0,
        ]);

        $offer->items()->create([
            'product_id' => $product->id,
            'product_code' => $product->product_code,
            'product_name' => $product->name,
            'quantity' => 16 - $number,
            'unit' => 'piece',
            'unit_price' => 0,
            'line_total' => 0,
        ]);
    }
});

function erp14Rows(string $html): int
{
    return substr_count($html, 'class="dashboard-ranking-row"');
}

it('zeigt standardmäßig 10 Artikel je Liste', function () {
    $html = $this->actingAs($this->manager)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toContain('Top 10 meistverkauft')
        ->toContain('Top 10 am wenigsten verkauft')
        ->toContain('10 von 15 Artikeln')
        ->toContain('<strong>15</strong>')
        ->not->toContain('<strong>15,00</strong>')
        ->and(erp14Rows($html))->toBe(20);
});

it('zeigt eine frei gewählte Anzahl in der richtigen Reihenfolge', function () {
    $html = $this->actingAs($this->manager)->get(route('dashboard', ['anzahl' => 3]))->assertOk()->getContent();

    expect($html)->toContain('Top 3 meistverkauft')
        ->toContain('3 von 15 Artikeln')
        ->and(erp14Rows($html))->toBe(6);

    $top = substr($html, strpos($html, 'Top 3 meistverkauft'), strpos($html, 'Top 3 am wenigsten verkauft') - strpos($html, 'Top 3 meistverkauft'));
    $least = substr($html, strpos($html, 'Top 3 am wenigsten verkauft'));

    expect(strpos($top, 'Ranking 01'))->toBeLessThan(strpos($top, 'Ranking 02'))
        ->and(strpos($top, 'Ranking 02'))->toBeLessThan(strpos($top, 'Ranking 03'))
        ->and($top)->not->toContain('Ranking 04')
        ->and(strpos($least, 'Ranking 15'))->toBeLessThan(strpos($least, 'Ranking 14'))
        ->and($least)->not->toContain('Ranking 12');
});

it('zeigt mit „Alle“ sämtliche Artikel und merkt sich die Auswahl', function () {
    $this->actingAs($this->manager);

    $html = $this->get(route('dashboard', ['anzahl' => 'alle']))->assertOk()->getContent();
    expect($html)->toContain('Alle Artikel – meistverkauft')
        ->toContain('15 von 15 Artikeln')
        ->and(erp14Rows($html))->toBe(30);

    $this->get(route('dashboard', ['anzahl' => 12]))->assertOk();
    $html = $this->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toContain('Top 12 meistverkauft')
        ->and(erp14Rows($html))->toBe(24);
});

it('ignoriert ungültige Anzahlen', function (string $value) {
    $html = $this->actingAs($this->manager)->get(route('dashboard', ['anzahl' => $value]))->assertOk()->getContent();

    expect($html)->toContain('Top 10 meistverkauft')
        ->and(erp14Rows($html))->toBe(20);
})->with(['0', '-5', 'abc', '1001', '2.5']);
