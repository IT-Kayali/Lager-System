<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->manager = User::factory()->create([
        'role' => User::ROLE_MANAGER,
        'is_active' => true,
    ]);

    $group = CustomerGroup::create([
        'name' => 'Bestellverlauf Testgruppe',
        'slug' => 'product-order-history-test',
        'color' => '#D4AD16',
    ]);

    $this->customer = Customer::create([
        'customer_group_id' => $group->id,
        'company_name' => 'Bestellverlauf Testkunde',
    ]);

    $this->product = Product::create([
        'name' => 'Bestellverlauf Produkt A',
        'unit' => 'gram',
        'minimum_stock' => 0,
    ]);

    $this->otherProduct = Product::create([
        'name' => 'Bestellverlauf Produkt B',
        'unit' => 'gram',
        'minimum_stock' => 0,
    ]);
});

function historyTestRows(TestResponse $response): array
{
    $document = new DOMDocument;

    $loaded = $document->loadHTML(
        $response->getContent(),
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );

    if (! $loaded) {
        throw new RuntimeException(
            'Product history HTML could not be parsed.'
        );
    }

    $xpath = new DOMXPath($document);

    $nodes = $xpath->query(
        "//table[contains(concat(' ', normalize-space(@class), ' '), ' offers-modern-table ')]/tbody/tr"
    );

    if ($nodes === false) {
        throw new RuntimeException(
            'Product history table query failed.'
        );
    }

    $rows = [];

    foreach ($nodes as $node) {
        $rows[] = [
            'number' => (string) $xpath->evaluate(
                'normalize-space(td[1]/a/strong)',
                $node
            ),
            'quantity' => (string) $xpath->evaluate(
                'normalize-space(td[3])',
                $node
            ),
        ];
    }

    return $rows;
}

function historyTestNumbers(TestResponse $response): array
{
    return array_column(
        historyTestRows($response),
        'number'
    );
}

function historyTestOffer(
    Customer $customer,
    User $user,
    string $status = Offer::STATUS_OFFER
): Offer {
    return Offer::create([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'status' => $status,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 0,
        'total' => 0,
        'reserved_until' => now()->addDays(30),
    ]);
}

function historyTestItem(
    Offer $offer,
    Product $product,
    float $quantity,
    string $unit = 'gram'
): void {
    $offer->items()->create([
        'product_id' => $product->id,
        'product_code' => $product->product_code,
        'product_name' => $product->name,
        'quantity' => $quantity,
        'unit' => $unit,
        'unit_price' => 0,
        'line_total' => 0,
    ]);
}

it('displays the order history below the batch section', function () {
    $offer = historyTestOffer(
        $this->customer,
        $this->manager
    );

    historyTestItem($offer, $this->product, 250);

    $this->actingAs($this->manager)
        ->get(route('products.show', $this->product))
        ->assertOk()
        ->assertSeeInOrder([
            'Chargen',
            'Bestellverlauf',
            $offer->offer_number,
        ])
        ->assertSee('Bestellverlauf Testkunde')
        ->assertSee(route('offers.show', $offer));
});

it('only includes orders containing the selected product', function () {
    $matching = historyTestOffer(
        $this->customer,
        $this->manager
    );

    $unrelated = historyTestOffer(
        $this->customer,
        $this->manager
    );

    historyTestItem($matching, $this->product, 500);
    historyTestItem($unrelated, $this->otherProduct, 900);

    $response = $this->actingAs($this->manager)
        ->get(route('products.show', $this->product))
        ->assertOk();

    expect(historyTestNumbers($response))
        ->toBe([$matching->offer_number]);

    $response->assertDontSee($unrelated->offer_number);
});

it('combines matching positions without duplicating orders', function () {
    $offer = historyTestOffer(
        $this->customer,
        $this->manager
    );

    historyTestItem($offer, $this->product, 250);
    historyTestItem($offer, $this->product, 125);
    historyTestItem($offer, $this->otherProduct, 900);

    $response = $this->actingAs($this->manager)
        ->get(route('products.show', $this->product))
        ->assertOk();

    expect(historyTestRows($response))->toBe([
        [
            'number' => $offer->offer_number,
            'quantity' => '375,000 Gramm',
        ],
    ]);

    $response->assertSee('375,000');
});

it('displays an empty history for products without orders', function () {
    $this->actingAs($this->manager)
        ->get(route('products.show', $this->product))
        ->assertOk()
        ->assertSee('Noch keine Bestellungen vorhanden.');
});

it('sorts the product history by the latest status change', function () {
    $older = historyTestOffer(
        $this->customer,
        $this->manager
    );

    historyTestItem($older, $this->product, 100);

    $this->travel(5)->minutes();

    $newer = historyTestOffer(
        $this->customer,
        $this->manager
    );

    historyTestItem($newer, $this->product, 200);

    $this->travel(5)->minutes();

    $older->update([
        'status' => Offer::STATUS_IN_PROGRESS,
    ]);

    $response = $this->actingAs($this->manager)
        ->get(route('products.show', $this->product))
        ->assertOk();

    expect(historyTestNumbers($response))->toBe([
        $older->offer_number,
        $newer->offer_number,
    ]);

    $response->assertSeeInOrder([
        $older->offer_number,
        $newer->offer_number,
    ]);
});

it('restricts warehouse history to authorized order statuses', function () {
    $warehouse = User::factory()->create([
        'role' => User::ROLE_WAREHOUSE,
        'is_active' => true,
    ]);

    $visible = [];

    foreach ([
        Offer::STATUS_IN_PROGRESS,
        Offer::STATUS_READY,
        Offer::STATUS_COMPLETED,
    ] as $status) {
        $offer = historyTestOffer(
            $this->customer,
            $this->manager,
            $status
        );

        historyTestItem($offer, $this->product, 100);

        $visible[] = $offer;
    }

    $hidden = [];

    foreach ([
        Offer::STATUS_OFFER,
        Offer::STATUS_CANCELLED,
        Offer::STATUS_RESERVATION_EXPIRED,
    ] as $status) {
        $offer = historyTestOffer(
            $this->customer,
            $this->manager,
            $status
        );

        historyTestItem($offer, $this->product, 200);

        $hidden[] = $offer;
    }

    $response = $this->actingAs($warehouse)
        ->get(route('products.show', $this->product))
        ->assertOk();

    expect(historyTestNumbers($response))
        ->toHaveCount(3);

    foreach ($visible as $offer) {
        $response->assertSee($offer->offer_number)
            ->assertSee(route('warehouse.offers.show', $offer));
    }

    foreach ($hidden as $offer) {
        $response->assertDontSee($offer->offer_number);
    }

    $this->get(route('warehouse.offers.show', $hidden[0]))
        ->assertForbidden();
});

it('allows sales to view the history through the sales product route', function () {
    $sales = User::factory()->create([
        'role' => User::ROLE_SALES,
        'is_active' => true,
    ]);

    $offer = historyTestOffer(
        $this->customer,
        $this->manager
    );

    historyTestItem($offer, $this->product, 500);

    $this->actingAs($sales)
        ->get(route('sales.products.show', $this->product))
        ->assertOk()
        ->assertSee($offer->offer_number)
        ->assertSee(route('offers.show', $offer));
});

it('allows administrators to view the product history', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    $offer = historyTestOffer(
        $this->customer,
        $this->manager,
        Offer::STATUS_COMPLETED
    );

    historyTestItem($offer, $this->product, 500);

    $this->actingAs($admin)
        ->get(route('products.show', $this->product))
        ->assertOk()
        ->assertSee($offer->offer_number);
});

it('does not grant crm access to product order history', function () {
    $crm = User::factory()->create([
        'role' => User::ROLE_CRM,
        'is_active' => true,
    ]);

    $this->actingAs($crm)
        ->get(route('products.show', $this->product))
        ->assertForbidden();

    $this->get(route('sales.products.show', $this->product))
        ->assertForbidden();
});

it('paginates the history with fifteen orders per page', function () {
    $numbers = [];

    for ($i = 0; $i < 16; $i++) {
        $offer = historyTestOffer(
            $this->customer,
            $this->manager
        );

        historyTestItem($offer, $this->product, 100);

        $numbers[] = $offer->offer_number;
    }

    $numbers = array_reverse($numbers);

    $response = $this->actingAs($this->manager)
        ->get(route('products.show', $this->product))
        ->assertOk();

    expect(historyTestNumbers($response))
        ->toBe(array_slice($numbers, 0, 15));

    $response->assertSee('order_history_page=2');

    $response = $this->get(route('products.show', [
        'product' => $this->product,
        'order_history_page' => 2,
    ]))->assertOk();

    expect(historyTestNumbers($response))
        ->toBe(array_slice($numbers, 15));
});
