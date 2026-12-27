<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ERP A: „Bearbeitet“ (letzte Änderung) in den Angebotslisten sowie das
 * gespeicherte Übergabedatum an das Lager (`in_progress_at`).
 */
beforeEach(function () {
    $this->sales = User::factory()->create(['role' => User::ROLE_SALES, 'is_active' => true]);
    $this->warehouse = User::factory()->create(['role' => User::ROLE_WAREHOUSE, 'is_active' => true]);

    $group = CustomerGroup::query()->create(['name' => 'Bearbeitung Gruppe', 'slug' => 'bearbeitung-gruppe', 'color' => '#D4AD16']);
    $this->customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Bearbeitung Kunde']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function inProgressOffer(Customer $customer, User $creator, string $status = Offer::STATUS_OFFER): Offer
{
    return Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $creator->id,
        'status' => $status,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 0,
        'total' => 0,
        'reserved_until' => now()->addHours(72),
    ]);
}

it('setzt das Bearbeitungsdatum bei der Übergabe an das Lager und behält es danach', function () {
    Carbon::setTestNow('2026-11-30 14:41:00');
    $offer = inProgressOffer($this->customer, $this->sales);
    expect($offer->in_progress_at)->toBeNull();

    Carbon::setTestNow('2026-12-02 09:15:00');
    $this->actingAs($this->sales)
        ->put(route('offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])
        ->assertRedirect(route('offers.show', $offer));

    expect($offer->fresh()->in_progress_at->format('d.m.Y H:i'))->toBe('02.12.2026 09:15')
        ->and($offer->fresh()->created_at->format('d.m.Y H:i'))->toBe('30.11.2026 14:41');

    Carbon::setTestNow('2026-12-03 10:00:00');
    $this->actingAs($this->warehouse)
        ->put(route('warehouse.offers.status', $offer), ['status' => Offer::STATUS_READY])
        ->assertRedirect();

    expect($offer->fresh()->status)->toBe(Offer::STATUS_READY)
        ->and($offer->fresh()->in_progress_at->format('d.m.Y H:i'))->toBe('02.12.2026 09:15');
});

it('leert das Datum bei Rückgabe an den Verkauf und setzt es bei erneuter Übergabe neu', function () {
    Carbon::setTestNow('2026-12-02 09:15:00');
    $offer = inProgressOffer($this->customer, $this->sales, Offer::STATUS_IN_PROGRESS);
    expect($offer->in_progress_at->format('d.m.Y'))->toBe('02.12.2026');

    Carbon::setTestNow('2026-12-04 08:00:00');
    $this->actingAs($this->warehouse)
        ->put(route('warehouse.offers.status', $offer), ['status' => Offer::STATUS_OFFER])
        ->assertRedirect();
    expect($offer->fresh()->in_progress_at)->toBeNull();

    Carbon::setTestNow('2026-12-05 11:30:00');
    $this->actingAs($this->sales)
        ->put(route('offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])
        ->assertRedirect();
    expect($offer->fresh()->in_progress_at->format('d.m.Y H:i'))->toBe('05.12.2026 11:30');
});

it('zeigt in den Listen nur das Erstelldatum; Änderungen stehen im Angebotsverlauf', function () {
    Carbon::setTestNow('2026-11-30 14:41:00');
    $changed = inProgressOffer($this->customer, $this->sales);
    $untouched = inProgressOffer($this->customer, $this->sales);

    Carbon::setTestNow('2026-12-02 17:24:00');
    $changed->update(['status' => Offer::STATUS_IN_PROGRESS]);

    $html = $this->actingAs($this->sales)->get(route('offers.index'))->assertOk()->getContent();

    expect($html)->toMatch('/'.$changed->offer_number.', [^<]*<\\/small>\\s*<\\/td>\\s*<td class="md num" title="30\\.11\\.2026 14:41">30\\.11\\.2026<\\/td>/')
        ->and($html)->toMatch('/'.$untouched->offer_number.', [^<]*<\\/small>\\s*<\\/td>\\s*<td class="md num" title="30\\.11\\.2026 14:41">30\\.11\\.2026<\\/td>/')
        ->and($html)->not->toContain('Bearbeitet:')
        ->and($html)->not->toContain('in Bearbeitung seit');

    $this->actingAs($this->warehouse)->get(route('warehouse.offers.index'))
        ->assertOk()
        ->assertDontSee('Bearbeitet:');
});

it('aktualisiert „Bearbeitet“ auch, wenn beim Bearbeiten nur Positionen geändert werden', function () {
    $controller = file_get_contents(app_path('Http/Controllers/OfferController.php'));

    expect($controller)->toMatch('/\\$this->syncOfferItems\\(\\$offer, \\$prepared\\);\\s*\\/\\/[^\\n]*\\n\\s*\\$offer->touch\\(\\);/');
});

it('übernimmt das Datum für bestehende Angebote aus der letzten Übergabe im Aktivitätsprotokoll', function () {
    $offer = inProgressOffer($this->customer, $this->sales, Offer::STATUS_COMPLETED);
    $open = inProgressOffer($this->customer, $this->sales, Offer::STATUS_OFFER);
    DB::table('offers')->update(['in_progress_at' => null]);

    $log = fn (int $offerId, string $newStatus, string $time) => DB::table('activity_logs')->insert([
        'action' => 'offer.status.updated', 'entity' => 'Offer', 'entity_id' => $offerId,
        'properties' => json_encode(['old_status' => 'offer', 'new_status' => $newStatus]),
        'created_at' => $time, 'updated_at' => $time,
    ]);
    $log($offer->id, 'in_progress', '2026-11-01 10:00:00');
    $log($offer->id, 'in_progress', '2026-11-03 12:30:00');
    $log($offer->id, 'ready', '2026-11-04 09:00:00');
    $log($open->id, 'in_progress', '2026-11-02 08:00:00');

    (require database_path('migrations/2026_12_16_220000_add_in_progress_at_to_offers_table.php'))->up();

    expect($offer->fresh()->in_progress_at->format('d.m.Y H:i'))->toBe('03.11.2026 12:30')
        ->and($open->fresh()->in_progress_at)->toBeNull();
});
