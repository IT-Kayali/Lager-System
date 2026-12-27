<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * ERP D: Kundenlieferschein = Lagerlieferschein ohne interne Angaben
 * (Anzahl Kartons, Lieferhinweis des Kunden, Bestellnotiz); sonst identisch.
 */
beforeEach(function () {
    $this->sales = User::factory()->create(['role' => User::ROLE_SALES, 'is_active' => true]);
    $this->warehouse = User::factory()->create(['role' => User::ROLE_WAREHOUSE, 'is_active' => true]);

    $group = CustomerGroup::query()->create(['name' => 'Kundenlieferschein Gruppe', 'slug' => 'kundenlieferschein-gruppe', 'color' => '#D4AD16']);
    $customer = Customer::query()->create([
        'customer_group_id' => $group->id,
        'company_name' => 'Kundenlieferschein GmbH',
        'delivery_note_instruction' => 'Dauerhinweis INTERN',
    ]);

    $this->offer = Offer::query()->create([
        'customer_id' => $customer->id, 'user_id' => $this->sales->id, 'status' => Offer::STATUS_IN_PROGRESS,
        'template_type' => 'with_company', 'document_type' => 'offer', 'subtotal' => 0, 'total' => 0,
        'shipping_method' => 'Lieferung', 'carton_count' => 4, 'notes' => 'Bestellnotiz INTERN',
        'reserved_until' => now()->addHours(72),
    ]);

    $product = Product::query()->create(['name' => 'Kundenlieferschein Duft', 'unit' => 'gram', 'minimum_stock' => 0]);
    OfferItem::query()->create([
        'offer_id' => $this->offer->id, 'product_id' => $product->id, 'product_name' => $product->name,
        'product_code' => 'KL-1', 'quantity' => 100, 'unit_price' => 1, 'line_total' => 100,
    ]);
});

/**
 * Ruft eine PDF-Route auf und liefert das an DomPDF übergebene HTML.
 *
 * @return array{0: \Illuminate\Testing\TestResponse, 1: string}
 */
function captureDeliveryNoteHtml(User $user, string $url, bool $withLogo): array
{
    DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => $withLogo ? 'Mit Firmendaten & Logo' : 'Ohne Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => $withLogo, 'show_logo' => $withLogo]
    );

    $captured = '';
    $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
    $pdf->shouldReceive('setPaper')->andReturnSelf();
    $pdf->shouldReceive('stream')->andReturnUsing(
        fn (string $filename) => response('PDF', 200, ['Content-Disposition' => 'inline; filename="'.$filename.'"'])
    );
    Pdf::shouldReceive('loadHTML')->andReturnUsing(function (string $html) use (&$captured, $pdf) {
        $captured = $html;

        return $pdf;
    });

    $response = test()->actingAs($user)->get($url);

    return [$response, preg_replace('/\s+/', ' ', strip_tags($captured))];
}

it('blendet Kartons, Kundenhinweis und Bestellnotiz im Kundenlieferschein aus', function (bool $withLogo, array $internal, array $kept) {
    [$response, $text] = captureDeliveryNoteHtml($this->sales, route('offers.pdf', [$this->offer, 'customer-delivery-note']), $withLogo);

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('kundenlieferschein-'.$this->offer->offer_number.'.pdf');

    foreach ($internal as $hidden) {
        expect($text)->not->toContain($hidden);
    }
    foreach ($kept as $visible) {
        expect($text)->toContain($visible);
    }
})->with([
    'mit Logo' => [true, ['Anzahl Kartons', 'Hinweis', 'Dauerhinweis INTERN', 'Bestellnotiz INTERN'], ['Lieferschein', 'Versandart:', 'Lieferung', 'Kundenlieferschein Duft', 'Eigentum']],
    'ohne Logo' => [false, ['Number of Cartons', 'Note', 'Dauerhinweis INTERN', 'Bestellnotiz INTERN'], ['Delivery Notice', 'Shipping Method:', 'Lieferung', 'Kundenlieferschein Duft']],
]);

it('lässt den Lagerlieferschein mit allen internen Angaben unverändert', function (bool $withLogo, array $internal) {
    [$response, $text] = captureDeliveryNoteHtml($this->sales, route('offers.pdf', [$this->offer, 'delivery-note']), $withLogo);

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('lieferschein-'.$this->offer->offer_number.'.pdf')
        ->not->toContain('kundenlieferschein');

    foreach ($internal as $visible) {
        expect($text)->toContain($visible);
    }
})->with([
    'mit Logo' => [true, ['Anzahl Kartons', 'Dauerhinweis INTERN', 'Bestellnotiz INTERN']],
    'ohne Logo' => [false, ['Number of Cartons', 'Dauerhinweis INTERN', 'Bestellnotiz INTERN']],
]);

it('stellt den Kundenlieferschein dem Lager über die Lagerroute bereit und protokolliert ihn', function () {
    [$response, $text] = captureDeliveryNoteHtml($this->warehouse, route('warehouse.offers.customer-delivery-note', $this->offer), true);

    $response->assertOk();
    expect($text)->not->toContain('Bestellnotiz INTERN')->not->toContain('Anzahl Kartons');
    expect(ActivityLog::query()->where('action', 'customer_delivery_note.pdf.generated')->where('entity_id', $this->offer->id)->exists())->toBeTrue();
});

it('schützt den Kundenlieferschein serverseitig nach Rolle und Lagerfreigabe', function () {
    $this->actingAs($this->warehouse)->get(route('offers.pdf', [$this->offer, 'customer-delivery-note']))->assertForbidden();
    $this->actingAs($this->sales)->get(route('warehouse.offers.customer-delivery-note', $this->offer))->assertForbidden();

    $this->offer->forceFill(['status' => Offer::STATUS_OFFER])->saveQuietly();
    $this->actingAs($this->warehouse)->get(route('warehouse.offers.customer-delivery-note', $this->offer))->assertForbidden();
});

it('zeigt die Kundenlieferschein-Buttons in Angebots- und Lageransicht', function () {
    $offerUrl = route('offers.pdf', [$this->offer, 'customer-delivery-note']);
    $warehouseUrl = route('warehouse.offers.customer-delivery-note', $this->offer);

    foreach ([route('offers.index'), route('offers.show', $this->offer)] as $page) {
        $this->actingAs($this->sales)->get($page)->assertOk()
            ->assertSee('Kundenlieferschein PDF')
            ->assertSee($offerUrl, false)
            ->assertDontSee($warehouseUrl, false);
    }

    foreach ([route('warehouse.offers.index'), route('warehouse.offers.show', $this->offer)] as $page) {
        $this->actingAs($this->warehouse)->get($page)->assertOk()
            ->assertSee('Kundenlieferschein PDF')
            ->assertSee($warehouseUrl, false)
            ->assertDontSee($offerUrl, false);
    }
});
