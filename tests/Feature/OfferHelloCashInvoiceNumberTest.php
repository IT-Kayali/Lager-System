<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\ManualPriceRule;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\User;

/**
 * ERP D (Teil 2): Optionale HelloCash-Rechnungsnummer im Angebotsformular,
 * nur in der Angebotsvorschau sichtbar, nie auf PDF-Dokumenten.
 */
beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);

    $group = CustomerGroup::query()->create(['name' => 'HelloCash Gruppe', 'slug' => 'hellocash-gruppe', 'color' => '#D4AD16']);
    $this->customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'HelloCash Kunde']);

    $this->product = Product::query()->create(['name' => 'HelloCash Duft', 'unit' => 'gram', 'minimum_stock' => 0]);
    $category = ProductCategory::query()->create(['name' => 'HelloCash Kategorie', 'price_tiers_enabled' => false]);
    $this->product->categories()->attach($category->id);

    ManualPriceRule::query()->create([
        'product_id' => $this->product->id, 'customer_group_id' => $group->id,
        'min_quantity' => 1, 'max_quantity' => null, 'price' => '10.00000',
    ]);
    ProductBatch::query()->create(['product_id' => $this->product->id, 'quantity' => 100, 'received_at' => now()->toDateString()]);
});

function helloCashPayload(Customer $customer, Product $product, array $overrides = []): array
{
    return array_merge([
        'customer_id' => $customer->id,
        'template_type' => 'with_company',
        'shipping_method' => 'Abholung',
        'notes' => 'Kundennotiz',
        'items' => [['product_id' => $product->id, 'quantity' => 10]],
    ], $overrides);
}

it('zeigt das optionale Feld mit Hinweis im Angebotsformular', function () {
    $this->actingAs($this->manager)->get(route('offers.create'))
        ->assertOk()
        ->assertSee('name="hellocash_invoice_number"', false)
        ->assertSee('HelloCash-Rechnungsnummer optional')
        ->assertSee('Nur intern – wird nicht auf PDFs angezeigt.')
        ->assertDontSee('name="hellocash_invoice_number" required', false);
});

it('speichert ein Angebot auch ohne HelloCash-Rechnungsnummer', function () {
    $this->actingAs($this->manager)
        ->post(route('offers.store'), helloCashPayload($this->customer, $this->product))
        ->assertSessionHasNoErrors();

    expect(Offer::query()->latest('id')->firstOrFail()->hellocash_invoice_number)->toBeNull();
});

it('speichert, ändert und leert die HelloCash-Rechnungsnummer', function () {
    $this->actingAs($this->manager)
        ->post(route('offers.store'), helloCashPayload($this->customer, $this->product, ['hellocash_invoice_number' => '  HC-2026/0815  ']))
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();
    expect($offer->hellocash_invoice_number)->toBe('HC-2026/0815');

    $this->put(route('offers.update', $offer), helloCashPayload($this->customer, $this->product, ['hellocash_invoice_number' => '1.234']))
        ->assertSessionHasNoErrors();
    expect($offer->fresh()->hellocash_invoice_number)->toBe('1.234');

    $this->put(route('offers.update', $offer), helloCashPayload($this->customer, $this->product, ['hellocash_invoice_number' => '']))
        ->assertSessionHasNoErrors();
    expect($offer->fresh()->hellocash_invoice_number)->toBeNull();
});

it('begrenzt die Länge der HelloCash-Rechnungsnummer', function () {
    $this->actingAs($this->manager)
        ->post(route('offers.store'), helloCashPayload($this->customer, $this->product, ['hellocash_invoice_number' => str_repeat('9', 101)]))
        ->assertSessionHasErrors('hellocash_invoice_number');

    expect(Offer::query()->count())->toBe(0);
});

it('zeigt die Nummer in der Angebotsvorschau, aber auf keinem PDF', function () {
    $this->actingAs($this->manager)
        ->post(route('offers.store'), helloCashPayload($this->customer, $this->product, ['hellocash_invoice_number' => 'HC-777']))
        ->assertSessionHasNoErrors();
    $offer = Offer::query()->latest('id')->firstOrFail();

    $this->get(route('offers.show', $offer))
        ->assertOk()
        ->assertSee('HelloCash-Rechnungsnr.:')
        ->assertSee('HC-777');

    $template = DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => 'Mit Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => true, 'show_logo' => true]
    );
    $offer->load(['customer.group', 'items.product.categories']);

    foreach (['offer-document', 'offer-document-ohne', 'delivery-note', 'delivery-note-ohne'] as $view) {
        foreach (['offer', 'invoice', 'delivery-note'] as $type) {
            $html = view('pdf.'.$view, [
                'offer' => $offer, 'template' => $template, 'title' => 'Dokument', 'logoDataUri' => null, 'backgroundDataUri' => null,
                'documentType' => $type, 'batchNumbers' => [], 'batchProvisional' => false,
            ])->render();

            expect($html)->not->toContain('HC-777')->not->toContain('HelloCash');
        }
    }
});
