<?php

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;

/**
 * Vollständig ausgebuchte Chargen bleiben sichtbar und werden als
 * „Ausgebucht“ gekennzeichnet; Chargen mit Bestand bleiben unverändert.
 */
function depletedLabelSetup(): array
{
    $manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $product = Product::query()->create(['name' => 'Ausbuchung Test', 'unit' => 'gram', 'minimum_stock' => 0]);
    $base = ['product_id' => $product->id, 'received_at' => '2026-01-05', 'expires_at' => '2028-01-05'];
    ProductBatch::query()->create($base + ['batch_number' => 'LEER-0001', 'quantity' => 0]);
    ProductBatch::query()->create($base + ['batch_number' => 'VOLL-0002', 'quantity' => 250]);

    return [$manager, $product];
}

it('kennzeichnet leere Chargen in der Chargenliste als ausgebucht', function () {
    [$manager] = depletedLabelSetup();

    $html = $this->actingAs($manager)->get(route('batches.index'))->assertOk()->getContent();

    expect(substr_count($html, 'batch-row-depleted'))->toBe(1)
        ->and(substr_count($html, 'Ausgebucht</span>'))->toBe(1)
        ->and($html)->toContain('LEER-0001')
        ->toContain('VOLL-0002')
        ->toContain('Ältere zuerst');
});

it('zeigt leere Chargen im Produktdetail weiter an und kennzeichnet sie', function () {
    [$manager, $product] = depletedLabelSetup();

    $html = $this->actingAs($manager)->get(route('products.show', $product))->assertOk()->getContent();

    expect($html)->toContain('LEER-0001')
        ->toContain('VOLL-0002')
        ->and(substr_count($html, 'batch-preview-card depleted'))->toBe(1)
        ->and(substr_count($html, 'batch-depleted-badge'))->toBe(1);
});

it('lässt das Löschen leerer Chargen weiterhin zu', function () {
    [$manager, $product] = depletedLabelSetup();
    $empty = ProductBatch::query()->where('batch_number', 'LEER-0001')->firstOrFail();

    $this->actingAs($manager)->delete(route('batches.destroy', $empty))->assertRedirect(route('batches.index'));

    expect(ProductBatch::query()->whereKey($empty->id)->exists())->toBeFalse()
        ->and($product->batches()->count())->toBe(1);
});
