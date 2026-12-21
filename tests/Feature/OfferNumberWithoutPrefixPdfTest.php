<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;

/**
 * Vorlage ohne Logo: Angebotsnummer ohne Präfix (AL00111 → 00111).
 * Gespeicherte Nummer, Rechnung und Vorlage mit Logo bleiben unverändert.
 */
function offerNumberPdfHtml(string $view, string $documentType = 'offer', string $number = 'AL00111'): array
{
    $suffix = substr(md5($number), 0, 8);
    $group = CustomerGroup::query()->create(['name' => 'Nr Gruppe '.$suffix, 'slug' => 'nr-gruppe-'.$suffix, 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Nr Kunde '.$suffix]);
    $product = Product::query()->create(['name' => 'Nr Duft '.$suffix, 'unit' => 'gram', 'minimum_stock' => 0]);

    $offer = Offer::query()->create([
        'offer_number' => $number, 'customer_id' => $customer->id, 'status' => Offer::STATUS_COMPLETED,
        'template_type' => $view === 'offer-document-ohne' ? 'without_company' : 'with_company',
        'document_type' => $documentType, 'subtotal' => 10, 'total' => 10,
    ]);
    OfferItem::query()->create([
        'offer_id' => $offer->id, 'product_id' => $product->id, 'product_name' => $product->name,
        'product_code' => 'NR-1', 'quantity' => 100, 'unit_price' => 0.1, 'line_total' => 10,
    ]);

    $template = DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => 'Mit Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => true, 'show_logo' => true]
    );
    $offer = $offer->fresh()->load(['customer.group', 'items.product.categories']);

    $html = view('pdf.'.$view, [
        'offer' => $offer, 'template' => $template, 'title' => 'Angebot',
        'logoDataUri' => null, 'backgroundDataUri' => null, 'documentType' => $documentType,
    ])->render();

    return [html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $offer];
}

it('liefert die Angebotsnummer ohne Buchstaben-Präfix', function () {
    expect((new Offer(['offer_number' => 'AL00111']))->offerNumberWithoutPrefix())->toBe('00111')
        ->and((new Offer(['offer_number' => 'al029920']))->offerNumberWithoutPrefix())->toBe('029920')
        ->and((new Offer(['offer_number' => '12345']))->offerNumberWithoutPrefix())->toBe('12345')
        ->and((new Offer(['offer_number' => 'ABC']))->offerNumberWithoutPrefix())->toBe('ABC');
});

it('zeigt im Angebot ohne Logo nur die Nummer ohne Präfix', function () {
    [$text, $offer] = offerNumberPdfHtml('offer-document-ohne');

    expect($text)->toMatch('/OFFER NR\.:\s*00111/')
        ->and($text)->not->toContain('AL00111')
        ->and($offer->fresh()->offer_number)->toBe('AL00111');
});

it('lässt Rechnung ohne Logo und Angebot mit Logo unverändert', function () {
    [$invoiceText] = offerNumberPdfHtml('offer-document-ohne', 'invoice');
    expect($invoiceText)->toMatch('/INVOICE NR\.:\s*AL00111/');

    [$logoText] = offerNumberPdfHtml('offer-document', 'offer', 'AL00112');
    expect($logoText)->toContain('AL00112');
});
