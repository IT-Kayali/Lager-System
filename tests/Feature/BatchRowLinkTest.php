<?php

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;

/**
 * Chargenliste: Die ganze Zeile öffnet die Charge (wie die Produktliste).
 * Ziel ist die Chargenansicht, markiert mit data-row-link; Bearbeiten steht im Menü der Zeile.
 */
it('markiert die Chargenansicht jeder Charge als Ziel der Zeile', function () {
    $manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $product = Product::query()->create(['name' => 'Zeilenklick Test', 'unit' => 'gram', 'minimum_stock' => 0]);
    $first = ProductBatch::query()->create(['product_id' => $product->id, 'batch_number' => 'ZEILE-0001', 'quantity' => 100, 'received_at' => '2026-01-05']);
    $second = ProductBatch::query()->create(['product_id' => $product->id, 'batch_number' => 'ZEILE-0002', 'quantity' => 0, 'received_at' => '2026-01-06']);

    $html = $this->actingAs($manager)->get(route('batches.index'))->assertOk()->getContent();

    expect(substr_count($html, 'data-row-link="Charge '))->toBe(2);

    foreach ([$first, $second] as $batch) {
        expect($html)->toMatch('/href="'.preg_quote(route('batches.show', $batch), '/').'"[^>]*data-row-link="Charge '.$batch->batch_number.' öffnen"/');
    }
});
