<?php

use App\Models\BranchWithdrawal;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// ERP 06: 504 beim Filialausgang mit vielen Positionen. Die Produktauswahl hat den
// verfügbaren Bestand pro Produkt und Positionszeile einzeln abgefragt.

function largeBranchWithdrawal(int $products = 40, int $items = 30): array
{
    $created = collect(range(1, $products))->map(function (int $index) {
        $product = Product::query()->create([
            'name' => sprintf('ERP06 Produkt %03d', $index),
            'unit' => 'gram',
            'minimum_stock' => 0,
        ]);

        ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => sprintf('ERP06-%03d', $index),
            'quantity' => 1000,
            'received_at' => now()->toDateString(),
        ]);

        return $product;
    });

    $owner = User::factory()->create(['role' => User::ROLE_SALES, 'is_active' => true]);

    $withdrawal = BranchWithdrawal::query()->create([
        'product_id' => $created->first()->id,
        'user_id' => $owner->id,
        'withdrawal_number' => 'FIL-ERP06-TEST',
        'branch_name' => BranchWithdrawal::BRANCH_DEZ,
        'status' => BranchWithdrawal::STATUS_OPEN,
        'quantity' => 0,
        'stock_before' => 0,
        'stock_after' => 0,
        'batch_allocations' => [],
        'note' => '',
    ]);

    foreach ($created->take($items) as $product) {
        $withdrawal->items()->create([
            'product_id' => $product->id,
            'quantity' => 100,
            'stock_before' => 0,
            'stock_after' => 0,
            'batch_allocations' => [],
        ]);
    }

    return [$withdrawal, $created, $owner];
}

function countQueries(callable $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('renders the sales edit form of a large branch withdrawal with a constant number of queries', function () {
    [$withdrawal, , $sales] = largeBranchWithdrawal();

    $queries = countQueries(function () use ($sales, $withdrawal) {
        $this->actingAs($sales)
            ->get(route('sales.branch-withdrawals.edit', $withdrawal))
            ->assertOk()
            ->assertSee('ERP06 Produkt 030');
    });

    // Vorher: mehrere Abfragen je Produkt und Positionszeile (30 x 40 x 7).
    expect($queries)->toBeLessThan(40);
});

it('renders the manager edit form and the create forms with a constant number of queries', function () {
    [$withdrawal] = largeBranchWithdrawal();
    $manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $warehouse = User::factory()->create(['role' => User::ROLE_WAREHOUSE, 'is_active' => true]);
    $sales = User::factory()->create(['role' => User::ROLE_SALES, 'is_active' => true]);

    expect(countQueries(fn () => $this->actingAs($manager)->get(route('branch-withdrawals.edit', $withdrawal))->assertOk()))->toBeLessThan(40)
        ->and(countQueries(fn () => $this->actingAs($warehouse)->get(route('branch-withdrawals.create'))->assertOk()))->toBeLessThan(40)
        ->and(countQueries(fn () => $this->actingAs($sales)->get(route('sales.branch-withdrawals.create'))->assertOk()))->toBeLessThan(40);
});

it('shows the same available stock as before including offer and branch reservations', function () {
    [$withdrawal, $products, $sales] = largeBranchWithdrawal(3, 1);
    $reservedProduct = $products[1];

    $group = CustomerGroup::query()->create(['name' => 'ERP06 Gruppe', 'slug' => 'erp06-gruppe', 'color' => '#475569']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'ERP06 Kunde']);
    $offer = Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $sales->id,
        'offer_number' => 'ERP06-ANG',
        'status' => Offer::STATUS_IN_PROGRESS,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 0,
        'total' => 0,
    ]);
    $offer->items()->create([
        'product_id' => $reservedProduct->id,
        'product_name' => $reservedProduct->name,
        'product_code' => 'ERP06',
        'quantity' => 250,
        'unit' => 'gram',
        'unit_price' => 0,
        'line_total' => 0,
    ]);

    foreach ($products as $product) {
        expect((float) $product->fresh()->available_stock)->toBeGreaterThanOrEqual(0);
    }

    $response = $this->actingAs($sales)
        ->get(route('sales.branch-withdrawals.edit', $withdrawal))
        ->assertOk();

    // Produkt 1: 1000 - 100 (dieser offene Filialausgang) = 900.
    // Produkt 2: 1000 - 250 (reservierendes Angebot) = 750. Produkt 3: 1000.
    foreach ($products as $product) {
        $expected = number_format((float) $product->fresh()->available_stock, 2, ',', '.');
        $response->assertSee($expected.' g verfügbar', false);
    }

    $response->assertSee('900,00 g verfügbar', false)
        ->assertSee('750,00 g verfügbar', false)
        ->assertSee('1.000,00 g verfügbar', false);
});

it('keeps the edit permissions for warehouse and sales unchanged', function () {
    [$withdrawal, , $sales] = largeBranchWithdrawal(2, 1);
    $warehouse = User::factory()->create(['role' => User::ROLE_WAREHOUSE, 'is_active' => true]);

    $this->actingAs($warehouse)->get(route('branch-withdrawals.edit', $withdrawal))->assertForbidden();

    $withdrawal->update(['status' => BranchWithdrawal::STATUS_ISSUED]);

    $this->actingAs($sales)->get(route('sales.branch-withdrawals.edit', $withdrawal))->assertForbidden();
});
