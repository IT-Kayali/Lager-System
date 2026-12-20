<?php

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\ActivityLogPresenter;

/**
 * Jede Löschung einer Charge wird im Aktivitätsprotokoll festgehalten
 * (Benutzer, Zeitpunkt, Batchnummer, Produkt) und lesbar angezeigt.
 */
function batchLogSetup(float $quantity): array
{
    $manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $product = Product::query()->create(['name' => 'Protokoll Duft', 'unit' => 'gram', 'minimum_stock' => 0]);
    $batch = ProductBatch::query()->create([
        'product_id' => $product->id, 'batch_number' => 'LOG-4711', 'quantity' => $quantity,
        'received_at' => '2026-10-22', 'expires_at' => '2028-10-22',
    ]);

    return [$manager, $product, $batch];
}

it('protokolliert das Löschen einer leeren Charge mit Benutzer und Chargendaten', function () {
    [$manager, $product, $batch] = batchLogSetup(0);
    StockMovement::query()->create([
        'product_id' => $product->id, 'product_batch_id' => $batch->id, 'user_id' => $manager->id,
        'type' => 'in', 'quantity' => 100, 'note' => 'Wareneingang',
    ]);

    $this->actingAs($manager)->delete(route('batches.destroy', $batch))->assertRedirect(route('batches.index'));

    expect(ProductBatch::query()->whereKey($batch->id)->exists())->toBeFalse();

    $log = ActivityLog::query()->where('action', 'batch.deleted')->sole();
    expect($log->user_id)->toBe($manager->id)
        ->and($log->properties)->toMatchArray([
            'batch_id' => $batch->id,
            'batch_number' => 'LOG-4711',
            'product_id' => $product->id,
            'product_name' => 'Protokoll Duft',
            'received_at' => '2026-10-22',
            'expires_at' => '2028-10-22',
            'stock_movements' => 1,
        ]);

    $presenter = new ActivityLogPresenter;
    expect($presenter->action($log))->toBe('Charge gelöscht')
        ->and($presenter->subject($log, collect()))->toBe('Charge LOG-4711 · Produkt Protokoll Duft');
});

it('löscht und protokolliert keine Charge mit Bestand', function () {
    [$manager, , $batch] = batchLogSetup(250);

    $this->actingAs($manager)->delete(route('batches.destroy', $batch))
        ->assertRedirect(route('batches.index'))
        ->assertSessionHas('error');

    expect(ProductBatch::query()->whereKey($batch->id)->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'batch.deleted')->exists())->toBeFalse();
});
