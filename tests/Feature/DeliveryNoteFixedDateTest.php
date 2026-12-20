<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ERP C: Übergabedatum an das Lager (`in_progress_at`, deliveryNoteDate()).
 *
 * Seit dem Angebotsverlauf (20.12.2026) drucken alle Angebots-PDFs das
 * Dokumentdatum (letzte inhaltliche Bearbeitung, sonst Erstellungsdatum);
 * Übergaben und Statuswechsel ändern es nicht. Nie das Tagesdatum.
 */
beforeEach(function () {
    $this->sales = User::factory()->create(['role' => User::ROLE_SALES, 'is_active' => true]);
    $this->warehouse = User::factory()->create(['role' => User::ROLE_WAREHOUSE, 'is_active' => true]);

    $group = CustomerGroup::query()->create(['name' => 'Lieferschein Gruppe', 'slug' => 'lieferschein-gruppe', 'color' => '#D4AD16']);
    $this->customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Lieferschein Kunde']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function fixedDateOffer(Customer $customer, User $creator, string $status = Offer::STATUS_OFFER): Offer
{
    return Offer::query()->create([
        'customer_id' => $customer->id, 'user_id' => $creator->id, 'status' => $status,
        'template_type' => 'with_company', 'document_type' => 'offer', 'subtotal' => 0, 'total' => 0,
        'reserved_until' => now()->addHours(72),
    ]);
}

function fixedDateDeliveryNote(Offer $offer, string $view): string
{
    $product = Product::query()->create(['name' => 'Lieferschein Duft', 'unit' => 'gram', 'minimum_stock' => 0]);
    OfferItem::query()->create([
        'offer_id' => $offer->id, 'product_id' => $product->id, 'product_name' => $product->name,
        'product_code' => 'LS-1', 'quantity' => 100, 'unit_price' => 1, 'line_total' => 100,
    ]);

    $template = DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => 'Mit Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => true, 'show_logo' => true]
    );

    return view('pdf.'.$view, [
        'offer' => $offer->fresh()->load(['customer.group', 'items.product.categories']),
        'template' => $template, 'title' => 'Lieferschein', 'logoDataUri' => null, 'backgroundDataUri' => null,
        'documentType' => 'delivery-note', 'batchNumbers' => [], 'batchProvisional' => false,
    ])->render();
}

it('druckt das Datum der letzten Bearbeitung – nicht Übergabe- oder Tagesdatum', function (string $view, string $label) {
    Carbon::setTestNow('2026-01-01 09:00:00');
    $offer = fixedDateOffer($this->customer, $this->sales);

    Carbon::setTestNow('2026-01-03 10:30:00');
    $this->actingAs($this->sales)
        ->put(route('offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])
        ->assertRedirect();

    Carbon::setTestNow('2026-02-15 16:00:00');

    expect(fixedDateDeliveryNote($offer, $view))
        ->toContain('<td>'.$label.':</td><td>01.01.2026</td>')
        ->not->toContain('15.02.2026')
        ->not->toContain('<td>'.$label.':</td><td>03.01.2026</td>');

    DB::table('offers')->where('id', $offer->id)->update(['content_updated_at' => '2026-01-10 12:00:00']);

    expect(fixedDateDeliveryNote($offer, $view))->toContain('<td>'.$label.':</td><td>10.01.2026</td>');
})->with([
    'mit Logo' => ['delivery-note', 'Datum'],
    'ohne Logo' => ['delivery-note-ohne', 'Date'],
]);

it('behält das Lieferscheindatum, wenn das Lager den Status intern zurücksetzt oder abschließt', function () {
    Carbon::setTestNow('2026-03-03 08:00:00');
    $offer = fixedDateOffer($this->customer, $this->sales, Offer::STATUS_IN_PROGRESS);

    Carbon::setTestNow('2026-03-04 12:00:00');
    $this->actingAs($this->warehouse)->put(route('warehouse.offers.status', $offer), ['status' => Offer::STATUS_READY])->assertRedirect();

    Carbon::setTestNow('2026-03-05 12:00:00');
    $this->actingAs($this->warehouse)->put(route('warehouse.offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])->assertRedirect();

    expect($offer->fresh()->in_progress_at->format('d.m.Y H:i'))->toBe('03.03.2026 08:00')
        ->and($offer->fresh()->deliveryNoteDate()->format('d.m.Y'))->toBe('03.03.2026');
});

it('verwendet nach Rückgabe an den Verkauf und erneuter Übergabe das neue Übergabedatum', function () {
    Carbon::setTestNow('2026-02-01 08:00:00');
    $offer = fixedDateOffer($this->customer, $this->sales, Offer::STATUS_IN_PROGRESS);

    Carbon::setTestNow('2026-02-02 08:00:00');
    $this->actingAs($this->warehouse)->put(route('warehouse.offers.status', $offer), ['status' => Offer::STATUS_OFFER])->assertRedirect();

    Carbon::setTestNow('2026-04-01 11:00:00');
    $offer->forceFill(['reserved_until' => now()->addHours(72)])->saveQuietly();
    $this->actingAs($this->sales)->put(route('offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])->assertRedirect();

    expect($offer->fresh()->deliveryNoteDate()->format('d.m.Y'))->toBe('01.04.2026')
        ->and($offer->fresh()->created_at->format('d.m.Y'))->toBe('01.02.2026');
});

it('nutzt ohne Übergabe an das Lager das feste Erstellungsdatum', function () {
    Carbon::setTestNow('2026-05-10 09:00:00');
    $offer = fixedDateOffer($this->customer, $this->sales);

    Carbon::setTestNow('2026-06-20 09:00:00');

    expect(fixedDateDeliveryNote($offer, 'delivery-note'))->toContain('<td>Datum:</td><td>10.05.2026</td>');
});

it('korrigiert das Übergabedatum auf die letzte Übergabe aus dem Verkauf', function () {
    $offer = fixedDateOffer($this->customer, $this->sales, Offer::STATUS_COMPLETED);
    DB::table('offers')->where('id', $offer->id)->update(['in_progress_at' => '2026-11-16 15:48:40']);

    $log = fn (string $old, string $new, string $time) => DB::table('activity_logs')->insert([
        'action' => 'offer.status.updated', 'entity' => 'Offer', 'entity_id' => $offer->id,
        'properties' => json_encode(['old_status' => $old, 'new_status' => $new]),
        'created_at' => $time, 'updated_at' => $time,
    ]);
    $log('offer', 'in_progress', '2026-11-14 13:43:58');
    $log('in_progress', 'ready', '2026-11-15 10:00:00');
    $log('ready', 'in_progress', '2026-11-16 15:48:40');

    (require database_path('migrations/2026_12_16_230000_correct_in_progress_at_to_sales_handoff.php'))->up();

    expect($offer->fresh()->in_progress_at->format('d.m.Y H:i:s'))->toBe('14.11.2026 13:43:58');
});

it('zeigt auf der Rechnung nur das Dokumentdatum, auf dem Angebot zusätzlich „Gültig bis“', function (string $view, string $dateLabel, string $validLabel) {
    Carbon::setTestNow('2026-01-01 09:00:00');
    $offer = fixedDateOffer($this->customer, $this->sales);

    Carbon::setTestNow('2026-01-03 10:30:00');
    $this->actingAs($this->sales)->put(route('offers.status', $offer), ['status' => Offer::STATUS_IN_PROGRESS])->assertRedirect();

    Carbon::setTestNow('2026-02-15 16:00:00');
    $template = DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => 'Mit Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => true, 'show_logo' => true]
    );
    $render = fn (string $type) => preg_replace('/\s+/', ' ', strip_tags(view('pdf.'.$view, [
        'offer' => $offer->fresh()->load(['customer.group', 'items.product.categories']),
        'template' => $template, 'title' => 'Dokument', 'logoDataUri' => null, 'backgroundDataUri' => null, 'documentType' => $type,
    ])->render()));

    expect($render('invoice'))->toContain($dateLabel.' 01.01.2026')
        ->not->toContain($validLabel)
        ->not->toContain('03.01.2026')
        ->not->toContain('15.02.2026');

    expect($render('offer'))->toContain($dateLabel.' 01.01.2026')->toContain($validLabel);
})->with([
    'mit Logo' => ['offer-document', 'Datum:', 'Gültig bis:'],
    'ohne Logo' => ['offer-document-ohne', 'Date:', 'Valid until:'],
]);
