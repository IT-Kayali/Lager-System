<?php

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use Illuminate\Support\Carbon;

// ERP 03: Automatische Chargennummer mit maximal 10 Zeichen und Präfix "OW".

afterEach(function () {
    Carbon::setTestNow();
});

function batchNumberProduct(): Product
{
    return Product::create([
        'name' => 'ERP03 Testprodukt',
        'unit' => 'gram',
        'minimum_stock' => 0,
    ]);
}

it('generates OW batch numbers with at most ten characters', function () {
    Carbon::setTestNow('2026-12-15 10:00:00');
    $product = batchNumberProduct();

    $first = ProductBatch::create(['product_id' => $product->id, 'quantity' => 10, 'received_at' => now()]);
    $second = ProductBatch::create(['product_id' => $product->id, 'quantity' => 5, 'received_at' => now()]);

    expect($first->batch_number)->toBe('OW26121501')
        ->and($second->batch_number)->toBe('OW26121502')
        ->and(strlen($first->batch_number))->toBeLessThanOrEqual(10)
        ->and($first->batch_number)->toStartWith('OW');
});

it('restarts the daily sequence on the next day', function () {
    $product = batchNumberProduct();

    Carbon::setTestNow('2026-12-15 23:59:00');
    ProductBatch::create(['product_id' => $product->id, 'quantity' => 1, 'received_at' => now()]);

    Carbon::setTestNow('2026-12-16 00:01:00');
    $next = ProductBatch::create(['product_id' => $product->id, 'quantity' => 1, 'received_at' => now()]);

    expect($next->batch_number)->toBe('OW26121601');
});

it('keeps manually entered and existing batch numbers unchanged', function () {
    Carbon::setTestNow('2026-12-15 10:00:00');
    $product = batchNumberProduct();

    $legacy = ProductBatch::create(['product_id' => $product->id, 'batch_number' => 'BATCH-20261210-182426-790', 'quantity' => 1, 'received_at' => now()]);
    $manual = ProductBatch::create(['product_id' => $product->id, 'batch_number' => '2603094', 'quantity' => 1, 'received_at' => now()]);

    expect($legacy->fresh()->batch_number)->toBe('BATCH-20261210-182426-790')
        ->and($manual->fresh()->batch_number)->toBe('2603094');
});

it('skips numbers that were already taken manually', function () {
    Carbon::setTestNow('2026-12-15 10:00:00');
    $product = batchNumberProduct();

    ProductBatch::create(['product_id' => $product->id, 'batch_number' => 'OW26121501', 'quantity' => 1, 'received_at' => now()]);
    ProductBatch::create(['product_id' => $product->id, 'batch_number' => 'OW26121503', 'quantity' => 1, 'received_at' => now()]);
    // Abweichendes Format mit gleichem Präfix darf die Zählung nicht stören.
    ProductBatch::create(['product_id' => $product->id, 'batch_number' => 'OW261215XX', 'quantity' => 1, 'received_at' => now()]);

    $auto = ProductBatch::create(['product_id' => $product->id, 'quantity' => 1, 'received_at' => now()]);

    expect($auto->batch_number)->toBe('OW26121504');
});

it('falls back to unique ten character OW numbers after 99 batches a day', function () {
    Carbon::setTestNow('2026-12-15 10:00:00');
    $product = batchNumberProduct();

    ProductBatch::create(['product_id' => $product->id, 'batch_number' => 'OW26121599', 'quantity' => 1, 'received_at' => now()]);

    $auto = ProductBatch::create(['product_id' => $product->id, 'quantity' => 1, 'received_at' => now()]);

    expect($auto->batch_number)->toMatch('/^OW\d{8}$/')
        ->and($auto->batch_number)->not->toBe('OW26121599');
});

it('creates an OW batch number when the batch form leaves the number empty', function () {
    Carbon::setTestNow('2026-12-15 10:00:00');
    $product = batchNumberProduct();
    $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

    $this->actingAs($user)
        ->post(route('batches.store'), [
            'product_id' => $product->id,
            'batch_number' => '',
            'quantity' => '10',
            'received_at' => '2026-12-15',
        ])
        ->assertRedirect();

    expect(ProductBatch::query()->where('product_id', $product->id)->value('batch_number'))->toBe('OW26121501');
});
