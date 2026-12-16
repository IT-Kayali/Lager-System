<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\User;
use App\Support\CustomerProfileExport;

/**
 * ERP17: Adresszusatz (c/o, Apartment …) für Rechnungs- und Lieferadresse
 * in Kundenanlage, Kundenprofil, PDF-Adressblöcken und Exporten.
 */
function addressAdditionManager(): User
{
    return User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
}

function addressAdditionGroup(): CustomerGroup
{
    return CustomerGroup::query()->create(['name' => 'Zusatz Gruppe', 'slug' => 'zusatz-gruppe', 'color' => '#D4AD16']);
}

function addressAdditionCustomer(array $attributes = []): Customer
{
    return Customer::query()->create(array_merge([
        'customer_group_id' => addressAdditionGroup()->id,
        'company_name' => 'Zusatz Firma GmbH',
        'contact_person' => 'Erika Muster',
        'phone_country_code' => '+49',
        'billing_street' => 'Hauptstraße',
        'billing_house_number' => '5',
        'billing_address_addition' => 'c/o Rechnungsabteilung',
        'billing_postal_code' => '10115',
        'billing_city' => 'Berlin',
        'billing_country' => 'Deutschland',
        'delivery_street' => 'Lagerweg',
        'delivery_house_number' => '9',
        'delivery_address_addition' => 'Apartment 12',
        'delivery_postal_code' => '20095',
        'delivery_city' => 'Hamburg',
        'delivery_country' => 'Deutschland',
    ], $attributes));
}

function addressAdditionDocument(Customer $customer, string $view): string
{
    $product = Product::query()->create(['name' => 'Zusatz Produkt', 'unit' => 'gram', 'minimum_stock' => 0]);
    $offer = Offer::query()->create([
        'customer_id' => $customer->id, 'status' => Offer::STATUS_COMPLETED, 'template_type' => 'with_company',
        'document_type' => 'offer', 'shipping_method' => 'Lieferung', 'subtotal' => 100, 'total' => 100,
    ]);
    OfferItem::query()->create([
        'offer_id' => $offer->id, 'product_id' => $product->id, 'product_name' => $product->name,
        'product_code' => 'ZUS-1', 'quantity' => 10, 'unit_price' => 10, 'line_total' => 100,
    ]);
    $template = DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => 'Mit Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => true, 'show_logo' => true]
    );

    return view('pdf.'.$view, [
        'offer' => $offer->fresh()->load(['customer.group', 'items.product.categories']),
        'template' => $template,
        'title' => 'Dokument',
        'logoDataUri' => null,
        'backgroundDataUri' => null,
        'documentType' => str_starts_with($view, 'delivery-note') ? 'delivery-note' : 'offer',
        'batchNumbers' => [],
        'batchProvisional' => false,
    ])->render();
}

it('speichert den Adresszusatz beim Anlegen und übernimmt ihn ohne abweichende Lieferadresse', function () {
    $group = addressAdditionGroup();

    $this->actingAs(addressAdditionManager())
        ->post(route('customers.store'), [
            'company_name' => 'Neukunde Zusatz',
            'customer_group_id' => $group->id,
            'phone_country_code' => '+49',
            'billing_street' => 'Ringstraße',
            'billing_house_number' => '3',
            'billing_address_addition' => 'c/o Hausverwaltung',
        ])
        ->assertRedirect(route('customers.index'));

    $this->assertDatabaseHas('customers', [
        'company_name' => 'Neukunde Zusatz',
        'billing_address_addition' => 'c/o Hausverwaltung',
        'delivery_address_addition' => 'c/o Hausverwaltung',
    ]);
});

it('speichert einen eigenen Zusatz für die abweichende Lieferadresse und lässt ihn sich leeren', function () {
    $customer = addressAdditionCustomer();
    $manager = addressAdditionManager();

    $payload = [
        'company_name' => 'Zusatz Firma GmbH',
        'customer_group_id' => $customer->customer_group_id,
        'phone_country_code' => '+49',
        'billing_street' => 'Hauptstraße',
        'billing_address_addition' => 'c/o Buchhaltung',
        'delivery_address_different' => '1',
        'delivery_street' => 'Lagerweg',
        'delivery_address_addition' => 'Hinterhaus, 2. OG',
    ];

    $this->actingAs($manager)->put(route('customers.update', $customer), $payload)->assertRedirect();
    expect($customer->fresh()->billing_address_addition)->toBe('c/o Buchhaltung')
        ->and($customer->fresh()->delivery_address_addition)->toBe('Hinterhaus, 2. OG');

    $this->actingAs($manager)->put(route('customers.update', $customer), array_merge($payload, ['billing_address_addition' => '']))->assertRedirect();
    expect($customer->fresh()->billing_address_addition)->toBeNull();
});

it('lehnt einen zu langen Adresszusatz ab', function () {
    $group = addressAdditionGroup();

    $this->actingAs(addressAdditionManager())
        ->post(route('customers.store'), [
            'company_name' => 'Zu lang',
            'customer_group_id' => $group->id,
            'phone_country_code' => '+49',
            'billing_address_addition' => str_repeat('x', 256),
        ])
        ->assertSessionHasErrors('billing_address_addition');

    expect(Customer::query()->where('company_name', 'Zu lang')->exists())->toBeFalse();
});

it('zeigt das Feld in der Kundenanlage und den Zusatz im Kundenprofil', function () {
    $manager = addressAdditionManager();
    addressAdditionGroup();

    $this->actingAs($manager)->get(route('customers.create'))
        ->assertOk()
        ->assertSee('name="billing_address_addition"', false)
        ->assertSee('name="delivery_address_addition"', false)
        ->assertSeeText('Adresszusatz');

    $customer = Customer::query()->create([
        'customer_group_id' => CustomerGroup::query()->value('id'),
        'company_name' => 'Profil Zusatz',
        'billing_street' => 'Hauptstraße',
        'billing_house_number' => '5',
        'billing_address_addition' => 'c/o Profilabteilung',
        'delivery_street' => 'Lagerweg',
        'delivery_address_addition' => 'Apartment 77',
    ]);

    $this->actingAs($manager)->get(route('customers.show', $customer))
        ->assertOk()
        ->assertSeeTextInOrder(['c/o Profilabteilung', 'Hauptstraße 5'])
        ->assertSeeText('Apartment 77');
});

it('druckt den Adresszusatz im Adressblock vor der Straße', function (string $view, string $addition, string $street, string $otherAddition) {
    $html = addressAdditionDocument(addressAdditionCustomer(), $view);

    $namePos = strpos($html, 'Erika Muster');
    $additionPos = strpos($html, $addition);
    $streetPos = strpos($html, $street);

    expect($namePos)->not->toBeFalse()
        ->and($additionPos)->not->toBeFalse()
        ->and($streetPos)->not->toBeFalse()
        ->and($namePos)->toBeLessThan($additionPos)
        ->and($additionPos)->toBeLessThan($streetPos)
        ->and($html)->not->toContain($otherAddition);
})->with([
    'Angebot mit Logo' => ['offer-document', 'c/o Rechnungsabteilung', 'Hauptstraße 5', 'Apartment 12'],
    'Angebot ohne Logo' => ['offer-document-ohne', 'c/o Rechnungsabteilung', 'Hauptstraße 5', 'Apartment 12'],
    'Lieferschein mit Logo' => ['delivery-note', 'Apartment 12', 'Lagerweg 9', 'c/o Rechnungsabteilung'],
    'Lieferschein ohne Logo' => ['delivery-note-ohne', 'Apartment 12', 'Lagerweg 9', 'c/o Rechnungsabteilung'],
]);

it('erzeugt ohne Adresszusatz keine zusätzliche Zeile im Adressblock', function (string $view) {
    $customer = addressAdditionCustomer(['billing_address_addition' => null, 'delivery_address_addition' => null]);
    $html = addressAdditionDocument($customer, $view);

    expect($html)->toContain('Erika Muster')
        ->and($html)->not->toContain('c/o Rechnungsabteilung')
        ->and($html)->not->toContain('Apartment 12');
})->with(['offer-document', 'offer-document-ohne', 'delivery-note', 'delivery-note-ohne']);

it('nimmt den Adresszusatz in Kundenauszug und Excel-Export auf', function () {
    $customer = addressAdditionCustomer();
    $fields = collect(app(CustomerProfileExport::class)->customerFields($customer))->pluck(1, 0);

    expect($fields['Rechnungsadresse'])->toBe('c/o Rechnungsabteilung, Hauptstraße 5, 10115 Berlin, Deutschland')
        ->and($fields['Lieferadresse'])->toBe('Apartment 12, Lagerweg 9, 20095 Hamburg, Deutschland')
        ->and(\App\Support\CustomerExcelImportPlan::COLUMNS)->toHaveKeys(['Rechnung Adresszusatz', 'Lieferung Adresszusatz']);
});
