<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\ManualPriceRule;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\User;

function offerVatFixture(): array
{
    $manager = User::factory()->create([
        'role' => User::ROLE_MANAGER,
        'is_active' => true,
    ]);

    $existing = Product::query()->where('name', 'MwSt Testprodukt')->first();

    if ($existing) {
        return [$manager, Customer::query()->where('company_name', 'MwSt Testkunde')->firstOrFail(), $existing];
    }

    $group = CustomerGroup::query()->create([
        'name' => 'MwSt Testgruppe',
        'slug' => 'vat-test',
        'color' => '#D4AD16',
    ]);

    $customer = Customer::query()->create([
        'customer_group_id' => $group->id,
        'company_name' => 'MwSt Testkunde',
    ]);

    $product = Product::query()->create([
        'name' => 'MwSt Testprodukt',
        'unit' => 'gram',
        'minimum_stock' => 0,
    ]);

    $category = ProductCategory::query()->create([
        'name' => 'MwSt Testkategorie',
        'price_tiers_enabled' => false,
    ]);
    $product->categories()->attach($category->id);

    ManualPriceRule::query()->create([
        'product_id' => $product->id,
        'customer_group_id' => $group->id,
        'min_quantity' => 1,
        'max_quantity' => null,
        'price' => '10.00000',
    ]);

    ProductBatch::query()->create([
        'product_id' => $product->id,
        'quantity' => 100,
        'received_at' => now()->toDateString(),
    ]);

    return [$manager, $customer, $product];
}

function offerVatPayload(Customer $customer, Product $product, array $overrides = []): array
{
    return array_merge([
        'customer_id' => $customer->id,
        'template_type' => 'with_company',
        'shipping_method' => 'Abholung',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 10],
        ],
    ], $overrides);
}

function offerVatDocumentTemplate(string $key, bool $withLogo): DocumentTemplate
{
    return DocumentTemplate::query()->updateOrCreate(
        ['key' => $key],
        [
            'name' => $withLogo ? 'Mit Firmendaten & Logo' : 'Ohne Firmendaten & Logo',
            'company_name' => 'Alowidat Test',
            'show_company_details' => $withLogo,
            'show_logo' => $withLogo,
            'tax_rate' => 19,
        ]
    );
}

function offerVatDocumentOffer(array $attributes): Offer
{
    [, $customer, $product] = offerVatFixture();

    $offer = Offer::query()->create(array_merge([
        'customer_id' => $customer->id,
        'status' => Offer::STATUS_COMPLETED,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 100,
        'total' => 100,
    ], $attributes));

    OfferItem::query()->create([
        'offer_id' => $offer->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_code' => 'MWST-1',
        'quantity' => 10,
        'unit_price' => 10,
        'line_total' => 100,
    ]);

    return $offer->fresh()->load(['customer.group', 'items.product.categories']);
}

function offerVatRenderDocument(Offer $offer, bool $withLogo, string $documentType = 'offer'): string
{
    $template = offerVatDocumentTemplate($offer->template_type, $withLogo);

    return view($withLogo ? 'pdf.offer-document' : 'pdf.offer-document-ohne', [
        'offer' => $offer,
        'template' => $template,
        'title' => $documentType === 'invoice' ? 'Rechnung' : 'Angebot',
        'logoDataUri' => null,
        'backgroundDataUri' => null,
        'documentType' => $documentType,
    ])->render();
}

it('calculates document amounts in cents without vat', function () {
    $amounts = (new Offer([
        'vat_rate' => 0,
        'total' => '100.00',
        'shipping_method' => 'Lieferung',
        'shipping_price_gross' => '11.90',
    ]))->documentAmounts();

    expect($amounts)->toMatchArray([
        'rate' => 0,
        'goods_net' => 100.0,
        'goods_vat' => 0.0,
        'shipping_gross' => 11.9,
        'shipping_net' => 11.9,
        'vat' => 0.0,
        'net' => 111.9,
        'total' => 111.9,
    ]);
});

it('adds 19 percent vat to goods and extracts vat from gross shipping only once', function () {
    $amounts = (new Offer([
        'vat_rate' => 19,
        'total' => '100.00',
        'shipping_method' => 'Lieferung',
        'shipping_price_gross' => '11.90',
    ]))->documentAmounts();

    expect($amounts)->toMatchArray([
        'rate' => 19,
        'goods_net' => 100.0,
        'goods_vat' => 19.0,
        'shipping_gross' => 11.9,
        'shipping_net' => 10.0,
        'shipping_vat' => 1.9,
        'net' => 110.0,
        'vat' => 20.9,
        'total' => 130.9,
    ]);
});

it('ignores stored shipping prices for pickup offers', function () {
    $amounts = (new Offer([
        'vat_rate' => 19,
        'total' => '100.00',
        'shipping_method' => 'Abholung',
        'shipping_price_gross' => '15.00',
    ]))->documentAmounts();

    expect($amounts['shipping_gross'])->toEqual(0)
        ->and($amounts['net'])->toEqual(100)
        ->and($amounts['vat'])->toEqual(19)
        ->and($amounts['total'])->toEqual(119);
});

it('keeps net plus vat equal to the total for odd amounts', function () {
    $amounts = (new Offer([
        'vat_rate' => 19,
        'total' => '1234.57',
        'shipping_method' => 'Lieferung',
        'shipping_price_gross' => '9.99',
    ]))->documentAmounts();

    expect(round($amounts['net'] + $amounts['vat'], 2))->toEqual($amounts['total'])
        ->and($amounts['goods_vat'])->toEqual(234.57)
        ->and($amounts['total'])->toEqual(1479.13);
});

it('stores new offers without vat when the checkbox is not sent', function () {
    [$manager, $customer, $product] = offerVatFixture();

    $this->actingAs($manager)
        ->post(route('offers.store'), offerVatPayload($customer, $product))
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();

    expect($offer->vat_rate)->toBe(0)
        ->and((float) $offer->total)->toBe(100.0);
});

it('stores 19 percent vat per offer without changing the goods total', function () {
    [$manager, $customer, $product] = offerVatFixture();

    $this->actingAs($manager)
        ->post(route('offers.store'), offerVatPayload($customer, $product, [
            'vat_enabled' => '1',
            'template_type' => 'without_company',
        ]))
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();

    expect($offer->vat_rate)->toBe(19)
        ->and($offer->template_type)->toBe('without_company')
        ->and((float) $offer->subtotal)->toBe(100.0)
        ->and((float) $offer->total)->toBe(100.0)
        ->and($offer->documentAmounts()['total'])->toEqual(119);
});

it('rejects invalid vat checkbox values', function () {
    [$manager, $customer, $product] = offerVatFixture();

    $this->actingAs($manager)
        ->post(route('offers.store'), offerVatPayload($customer, $product, [
            'vat_enabled' => 'ja-bitte',
        ]))
        ->assertSessionHasErrors('vat_enabled');

    expect(Offer::query()->count())->toBe(0);
});

it('keeps or changes the saved vat choice when an offer is updated', function () {
    [$manager, $customer, $product] = offerVatFixture();

    $this->actingAs($manager)
        ->post(route('offers.store'), offerVatPayload($customer, $product, ['vat_enabled' => '1']))
        ->assertSessionHasNoErrors();

    $offer = Offer::query()->latest('id')->firstOrFail();

    $this->actingAs($manager)
        ->put(route('offers.update', $offer), offerVatPayload($customer, $product))
        ->assertSessionHasNoErrors();

    expect($offer->fresh()->vat_rate)->toBe(19);

    $this->actingAs($manager)
        ->put(route('offers.update', $offer), offerVatPayload($customer, $product, ['vat_enabled' => '0']))
        ->assertSessionHasNoErrors();

    expect($offer->fresh()->vat_rate)->toBe(0);
});

it('shows the vat checkbox unchecked for new offers', function () {
    [$manager] = offerVatFixture();

    $html = $this->actingAs($manager)
        ->get(route('offers.create'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('id="vat_enabled"')
        ->toContain('name="vat_enabled" value="0"')
        ->not->toMatch('/id="vat_enabled"[^>]*checked/');
});

it('renders the logo template with net, vat and gross shipping without double vat', function () {
    $offer = offerVatDocumentOffer([
        'vat_rate' => 19,
        'shipping_method' => 'Lieferung',
        'shipping_price_gross' => 11.90,
    ]);

    foreach (['offer', 'invoice'] as $documentType) {
        $html = offerVatRenderDocument($offer, true, $documentType);

        expect($html)
            ->toContain('110,00€')
            ->toContain('20,90€')
            ->toContain('130,90€')
            ->not->toContain('132,17€');
    }
});

it('omits the vat row on the logo template when vat is disabled', function () {
    $offer = offerVatDocumentOffer(['vat_rate' => 0]);

    $html = offerVatRenderDocument($offer, true);

    expect($html)
        ->not->toContain('class="tax-row"')
        ->not->toContain('119,00€')
        ->toContain('100,00€');
});

it('renders net and vat rows on the template without company data', function () {
    $offer = offerVatDocumentOffer([
        'vat_rate' => 19,
        'template_type' => 'without_company',
    ]);

    $html = offerVatRenderDocument($offer, false);

    expect($html)
        ->toContain('VAT (19 %):')
        ->toContain('19,00€')
        ->toContain('119,00€');
});

it('keeps historical offers without stored vat rate unchanged', function () {
    $legacyLogo = offerVatDocumentOffer(['vat_rate' => null]);

    expect(offerVatRenderDocument($legacyLogo, true))
        ->toContain('class="tax-row"')
        ->toContain('119,00€');

    $legacyWithout = offerVatDocumentOffer([
        'vat_rate' => null,
        'template_type' => 'without_company',
    ]);

    expect(offerVatRenderDocument($legacyWithout, false))
        ->not->toContain('VAT (19 %):')
        ->toContain('100,00€');
});

it('streams offer and invoice pdfs for vat offers', function () {
    [$manager] = offerVatFixture();
    offerVatDocumentTemplate('with_company', true);

    $offer = Offer::query()->create([
        'customer_id' => Customer::query()->firstOrFail()->id,
        'status' => Offer::STATUS_COMPLETED,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'vat_rate' => 19,
        'subtotal' => 0,
        'total' => 0,
    ]);

    foreach (['offer', 'invoice'] as $type) {
        $this->actingAs($manager)
            ->get(route('offers.pdf', [$offer, $type]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
});
