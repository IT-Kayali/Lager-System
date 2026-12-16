<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;

/**
 * ERP09: Firmenname und Kundenname trennen.
 */
function contactPersonManager(): User
{
    return User::factory()->create([
        'role' => User::ROLE_MANAGER,
        'is_active' => true,
    ]);
}

function contactPersonGroup(): CustomerGroup
{
    return CustomerGroup::query()->create([
        'name' => 'Kundenname Testgruppe',
        'slug' => 'kundenname-test',
        'color' => '#D4AD16',
    ]);
}

it('speichert Firmenname und Kundenname als getrennte Felder beim Anlegen', function () {
    $group = contactPersonGroup();

    $this->actingAs(contactPersonManager())
        ->post(route('customers.store'), [
            'company_name' => 'Alowidat Parfümerie',
            'contact_person' => 'Amjad Aloweidat',
            'customer_group_id' => $group->id,
            'phone_country_code' => '+49',
        ])
        ->assertRedirect(route('customers.index'));

    $this->assertDatabaseHas('customers', [
        'company_name' => 'Alowidat Parfümerie',
        'contact_person' => 'Amjad Aloweidat',
    ]);
});

it('erlaubt das Anlegen eines Kunden ohne Kundennamen', function () {
    $group = contactPersonGroup();

    $this->actingAs(contactPersonManager())
        ->post(route('customers.store'), [
            'company_name' => 'Einzelkunde Ohne Firma',
            'customer_group_id' => $group->id,
            'phone_country_code' => '+49',
        ])
        ->assertRedirect(route('customers.index'));

    $this->assertDatabaseHas('customers', [
        'company_name' => 'Einzelkunde Ohne Firma',
        'contact_person' => null,
    ]);
});

it('aktualisiert den Kundennamen getrennt vom Firmennamen und lässt ihn sich wieder leeren', function () {
    $group = contactPersonGroup();
    $manager = contactPersonManager();

    $customer = Customer::query()->create([
        'company_name' => 'Bestandskunde GmbH',
        'contact_person' => 'Alte Ansprechperson',
        'customer_group_id' => $group->id,
        'phone_country_code' => '+49',
    ]);

    $this->actingAs($manager)
        ->put(route('customers.update', $customer), [
            'company_name' => 'Bestandskunde GmbH',
            'contact_person' => 'Neue Ansprechperson',
            'customer_group_id' => $group->id,
            'phone_country_code' => '+49',
        ])
        ->assertRedirect(route('customers.index'));

    expect($customer->fresh()->contact_person)->toBe('Neue Ansprechperson');

    $this->actingAs($manager)
        ->put(route('customers.update', $customer->fresh()), [
            'company_name' => 'Bestandskunde GmbH',
            'contact_person' => '',
            'customer_group_id' => $group->id,
            'phone_country_code' => '+49',
        ])
        ->assertRedirect(route('customers.index'));

    expect($customer->fresh()->contact_person)->toBeNull();
});

it('zeigt Firmenname, Kundenname und Adresse in dieser Reihenfolge im Angebots-PDF mit Firmendaten', function () {
    $group = contactPersonGroup();

    $customer = Customer::query()->create([
        'company_name' => 'Alowidat Parfümerie',
        'contact_person' => 'Amjad Aloweidat',
        'customer_group_id' => $group->id,
        'billing_street' => 'Hauptstraße',
        'billing_house_number' => '1',
        'billing_postal_code' => '12345',
        'billing_city' => 'Berlin',
    ]);

    $product = Product::query()->create([
        'name' => 'Kundenname Testprodukt',
        'unit' => 'gram',
        'minimum_stock' => 0,
    ]);
    $category = ProductCategory::query()->create([
        'name' => 'Kundenname Testkategorie',
        'price_tiers_enabled' => false,
    ]);
    $product->categories()->attach($category->id);

    $offer = Offer::query()->create([
        'customer_id' => $customer->id,
        'status' => Offer::STATUS_COMPLETED,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 100,
        'total' => 100,
    ]);

    OfferItem::query()->create([
        'offer_id' => $offer->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_code' => 'KDN-1',
        'quantity' => 10,
        'unit_price' => 10,
        'line_total' => 100,
    ]);

    $template = DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        [
            'name' => 'Mit Firmendaten & Logo',
            'company_name' => 'Alowidat Test',
            'show_company_details' => true,
            'show_logo' => true,
        ]
    );

    $html = view('pdf.offer-document', [
        'offer' => $offer->fresh()->load(['customer.group', 'items.product.categories']),
        'template' => $template,
        'title' => 'Angebot',
        'logoDataUri' => null,
        'backgroundDataUri' => null,
        'documentType' => 'offer',
    ])->render();

    $companyPos = strpos($html, 'Alowidat Parfümerie');
    $contactPos = strpos($html, 'Amjad Aloweidat');
    $addressPos = strpos($html, 'Hauptstraße 1');

    expect($companyPos)->not->toBeFalse()
        ->and($contactPos)->not->toBeFalse()
        ->and($addressPos)->not->toBeFalse()
        ->and($companyPos)->toBeLessThan($contactPos)
        ->and($contactPos)->toBeLessThan($addressPos);
});

it('findet Kunden in der Kundensuche über den Kundennamen', function (string $searchField) {
    $group = contactPersonGroup();

    Customer::query()->create([
        'company_name' => 'Suchtest Parfümerie',
        'contact_person' => 'Zacharias Kundenname',
        'customer_group_id' => $group->id,
    ]);
    Customer::query()->create([
        'company_name' => 'Andere Firma',
        'customer_group_id' => $group->id,
    ]);

    $this->actingAs(contactPersonManager())
        ->get(route('customers.index', ['search' => 'Zacharias', 'search_field' => $searchField]))
        ->assertOk()
        ->assertSeeText('Suchtest Parfümerie')
        ->assertDontSeeText('Andere Firma');
})->with(['all', 'name']);

it('zeigt kein Feld Stadt allgemein mehr und lässt einen vorhandenen Wert beim Speichern unverändert', function () {
    $group = contactPersonGroup();
    $manager = contactPersonManager();

    $customer = Customer::query()->create([
        'company_name' => 'Stadtfeld Kunde',
        'customer_group_id' => $group->id,
        'city' => 'Kassel',
    ]);

    $this->actingAs($manager)
        ->get(route('customers.edit', $customer))
        ->assertOk()
        ->assertDontSeeText('Stadt allgemein / Suche')
        ->assertDontSee('name="city"', false);

    $this->actingAs($manager)
        ->put(route('customers.update', $customer), [
            'company_name' => 'Stadtfeld Kunde',
            'customer_group_id' => $group->id,
            'phone_country_code' => '+49',
            'city' => 'Manipuliert',
        ])
        ->assertRedirect(route('customers.index'));

    expect($customer->fresh()->city)->toBe('Kassel');

    $this->actingAs($manager)
        ->get(route('customers.index', ['search' => 'Kassel', 'search_field' => 'city']))
        ->assertOk()
        ->assertSeeText('Stadtfeld Kunde');
});
