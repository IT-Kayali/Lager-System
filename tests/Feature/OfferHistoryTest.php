<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\ManualPriceRule;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\WarehouseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Angebotsverlauf: Jede Änderung eines Angebots (Bearbeitung, Statuswechsel,
 * Übergabe Verkauf ↔ Lager) erscheint mit Benutzer, Datum und Uhrzeit in der
 * Angebots- und Lageransicht – ohne Benachrichtigungen. Das Dokumentdatum der
 * PDFs ist die letzte inhaltliche Bearbeitung (content_updated_at).
 */
beforeEach(function () {
    $this->sales = User::factory()->create(['name' => 'Vera Verkauf', 'role' => User::ROLE_SALES, 'is_active' => true]);
    $this->warehouse = User::factory()->create(['name' => 'Lars Lager', 'role' => User::ROLE_WAREHOUSE, 'is_active' => true]);

    $group = CustomerGroup::query()->create(['name' => 'Verlauf Gruppe', 'slug' => 'verlauf-gruppe', 'color' => '#D4AD16']);
    $this->customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Verlauf Kunde']);
    $category = ProductCategory::query()->create(['name' => 'Verlauf Kategorie', 'price_tiers_enabled' => false]);

    $this->products = collect(['Verlauf Duft A', 'Verlauf Duft B'])->map(function (string $name) use ($group, $category) {
        $product = Product::query()->create(['name' => $name, 'unit' => 'gram', 'minimum_stock' => 0]);
        $product->categories()->attach($category->id);
        ManualPriceRule::query()->create([
            'product_id' => $product->id, 'customer_group_id' => $group->id,
            'min_quantity' => 1, 'max_quantity' => null, 'price' => '10.00000',
        ]);
        ProductBatch::query()->create(['product_id' => $product->id, 'quantity' => 1000, 'received_at' => now()->toDateString()]);

        return $product;
    });
});

afterEach(function () {
    Carbon::setTestNow();
});

function historyPayload(Customer $customer, array $items, array $overrides = []): array
{
    return array_merge([
        'customer_id' => $customer->id,
        'template_type' => 'with_company',
        'shipping_method' => 'Abholung',
        'items' => $items,
    ], $overrides);
}

function historyOffer($test): Offer
{
    $test->actingAs($test->sales)
        ->post(route('offers.store'), historyPayload($test->customer, [['product_id' => $test->products[0]->id, 'quantity' => 10]]))
        ->assertSessionHasNoErrors();

    return Offer::query()->latest('id')->firstOrFail();
}

it('protokolliert beim Bearbeiten geänderte Felder und Positionen und setzt das Dokumentdatum', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $offer = historyOffer($this);
    expect($offer->content_updated_at)->toBeNull()
        ->and($offer->documentDate()->format('d.m.Y'))->toBe('01.12.2026');

    Carbon::setTestNow('2026-12-03 14:25:00');
    $this->actingAs($this->sales)->put(route('offers.update', $offer), historyPayload($this->customer, [
        ['product_id' => $this->products[0]->id, 'quantity' => 25],
        ['product_id' => $this->products[1]->id, 'quantity' => 5],
    ], ['vat_enabled' => 1]))->assertSessionHasNoErrors();

    $offer->refresh();
    expect($offer->content_updated_at->format('d.m.Y H:i'))->toBe('03.12.2026 14:25')
        ->and($offer->documentDate()->format('d.m.Y'))->toBe('03.12.2026');

    $log = ActivityLog::query()->where('action', 'offer.updated')->where('entity_id', $offer->id)->firstOrFail();
    expect($log->properties['changes']['vat_rate'])->toBe(['old' => 0, 'new' => 19])
        ->and($log->properties['items']['changed'][0])->toMatchArray(['product' => 'Verlauf Duft A', 'old' => 10, 'new' => 25])
        ->and($log->properties['items']['added'][0])->toMatchArray(['product' => 'Verlauf Duft B', 'quantity' => 5])
        ->and((float) $log->properties['old_total'])->toBe(100.0)
        ->and((float) $log->properties['total'])->toBe(300.0);

    $this->actingAs($this->sales)->get(route('offers.show', $offer))
        ->assertOk()
        ->assertSee('Verlauf')
        ->assertSee('Angebot bearbeitet')
        ->assertSee('03.12.2026 · 14:25 Uhr')
        ->assertSee('Vera Verkauf')
        ->assertSee('MwSt.: ohne → 19 %')
        ->assertSee('Menge Verlauf Duft A: 10 → 25')
        ->assertSee('Position hinzugefügt: Verlauf Duft B (5)')
        ->assertSee('Warensumme: 100,00 € → 300,00 €')
        ->assertSee('Angebot erstellt');
});

it('zeigt Übergabe an das Lager und Rückgabe an den Verkauf mit Benutzer und Rolle', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $offer = historyOffer($this);

    Carbon::setTestNow('2026-12-02 10:15:00');
    $this->actingAs($this->sales)->put(route('offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])->assertRedirect();

    Carbon::setTestNow('2026-12-02 16:40:00');
    $this->actingAs($this->warehouse)->put(route('warehouse.offers.status', $offer), ['status' => Offer::STATUS_OFFER])->assertRedirect();

    $html = $this->actingAs($this->sales)->get(route('offers.show', $offer))->assertOk()->getContent();
    expect($html)
        ->toContain('Vom Verkauf an das Lager übergeben')
        ->toContain('02.12.2026 · 10:15 Uhr')
        ->toContain('Vom Lager an den Verkauf zurückgegeben')
        ->toContain('02.12.2026 · 16:40 Uhr')
        ->toContain('Status: In Bearbeitung → Angebot')
        ->toContain('Lars Lager')
        ->toContain('<span class="offer-history-role">Lager</span>');

    // Neueste Einträge zuerst.
    expect(strpos($html, 'Vom Lager an den Verkauf zurückgegeben'))->toBeLessThan(strpos($html, 'Vom Verkauf an das Lager übergeben'));

    // Statuswechsel und Übergaben ändern das Dokumentdatum nicht.
    expect($offer->fresh()->content_updated_at)->toBeNull()
        ->and($offer->fresh()->documentDate()->format('d.m.Y'))->toBe('01.12.2026');
});

it('zeigt den Verlauf in der Lageransicht ohne Beträge', function () {
    $offer = historyOffer($this);
    $this->actingAs($this->sales)->put(route('offers.update', $offer), historyPayload($this->customer, [
        ['product_id' => $this->products[0]->id, 'quantity' => 12],
    ], ['shipping_method' => 'Lieferung', 'shipping_price_gross' => '9.90', 'carton_count' => 2]))->assertSessionHasNoErrors();
    $this->actingAs($this->sales)->put(route('offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])->assertRedirect();

    $this->actingAs($this->warehouse)->get(route('warehouse.offers.show', $offer))
        ->assertOk()
        ->assertSee('Verlauf')
        ->assertSee('Vom Verkauf an das Lager übergeben')
        ->assertSee('Angebot bearbeitet')
        ->assertSee('Menge Verlauf Duft A: 10 → 12')
        ->assertSee('Versandkosten geändert')
        ->assertDontSee('Warensumme')
        ->assertDontSee('9,90 €');
});

it('erzeugt für Verlaufseinträge keine Benachrichtigungen', function () {
    $offer = historyOffer($this);
    $before = WarehouseNotification::query()->count();

    $this->actingAs($this->sales)->put(route('offers.update', $offer), historyPayload($this->customer, [
        ['product_id' => $this->products[0]->id, 'quantity' => 30],
    ]))->assertSessionHasNoErrors();
    $this->actingAs($this->sales)->get(route('offers.show', $offer))->assertOk();

    expect(WarehouseNotification::query()->count())->toBe($before)
        ->and(ActivityLog::query()->where('action', 'offer.updated')->count())->toBe(1);
});

it('zeigt automatische Einträge ohne Benutzer als System', function () {
    $offer = historyOffer($this);
    ActivityLog::query()->create([
        'user_id' => null, 'action' => 'offer.reservation_expired', 'entity' => 'Offer', 'entity_id' => $offer->id,
        'properties' => ['offer_number' => $offer->offer_number],
    ]);

    $this->actingAs($this->sales)->get(route('offers.show', $offer))
        ->assertOk()
        ->assertSee('Reservierung abgelaufen')
        ->assertSee('System (automatisch)');
});

it('übernimmt für bestehende Angebote die letzte Bearbeitung aus dem Aktivitätsprotokoll', function () {
    $edited = historyOffer($this);
    $untouched = historyOffer($this);
    DB::table('offers')->update(['content_updated_at' => null]);
    DB::table('activity_logs')->where('action', 'offer.updated')->delete();

    $log = fn (int $offerId, string $action, string $time) => DB::table('activity_logs')->insert([
        'action' => $action, 'entity' => 'Offer', 'entity_id' => $offerId,
        'properties' => json_encode([]), 'created_at' => $time, 'updated_at' => $time,
    ]);
    $log($edited->id, 'offer.updated', '2026-11-05 10:00:00');
    $log($edited->id, 'offer.updated', '2026-11-07 15:30:00');
    $log($edited->id, 'offer.status.updated', '2026-11-09 08:00:00');
    $log($untouched->id, 'offer.status.updated', '2026-11-08 08:00:00');

    (require database_path('migrations/2026_12_20_220000_add_content_updated_at_to_offers_table.php'))->up();

    expect($edited->fresh()->content_updated_at->format('d.m.Y H:i'))->toBe('07.11.2026 15:30')
        ->and($untouched->fresh()->content_updated_at)->toBeNull();
});

it('entfernt die Zeile „Bearbeitet“ aus den Angebotslisten', function () {
    $offer = historyOffer($this);
    $this->actingAs($this->sales)->put(route('offers.update', $offer), historyPayload($this->customer, [
        ['product_id' => $this->products[0]->id, 'quantity' => 11],
    ]))->assertSessionHasNoErrors();

    $this->actingAs($this->sales)->get(route('offers.index'))->assertOk()->assertDontSee('Bearbeitet:');
});
