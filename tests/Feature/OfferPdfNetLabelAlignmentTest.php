<?php

use App\Http\Controllers\OfferPdfController;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;

/**
 * ERP18: „Zwischensumme“ heißt im Angebots-/Rechnungs-PDF „Netto“.
 * ERP19: Zahlen (Menge, Einzelpreis, Summe) in den PDF-Tabellen linksbündig.
 * ERP E: einheitliche Spaltenabstände; Versandkosten als eigene Zeile mit Linie.
 */
function erp1819Html(string $view, array $offerAttributes = []): string
{
    $group = CustomerGroup::query()->create(['name' => 'PDF Gruppe', 'slug' => 'pdf-gruppe', 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'PDF Kunde']);
    $product = Product::query()->create(['name' => 'PDF Duft', 'unit' => 'gram', 'minimum_stock' => 0]);

    $offer = Offer::query()->create(array_merge([
        'customer_id' => $customer->id, 'status' => Offer::STATUS_COMPLETED, 'template_type' => 'with_company',
        'document_type' => 'offer', 'subtotal' => 105, 'total' => 105,
    ], $offerAttributes));
    OfferItem::query()->create([
        'offer_id' => $offer->id, 'product_id' => $product->id, 'product_name' => $product->name,
        'product_code' => 'PDF-1', 'quantity' => 1000, 'unit_price' => 0.105, 'line_total' => 105,
    ]);

    $template = DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => 'Mit Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => true, 'show_logo' => true]
    );
    $offer = $offer->fresh()->load(['customer.group', 'items.product.categories']);

    $html = view('pdf.'.$view, [
        'offer' => $offer, 'template' => $template, 'title' => 'Angebot',
        'logoDataUri' => null, 'backgroundDataUri' => null, 'documentType' => 'offer',
    ])->render();

    $controller = new OfferPdfController;
    $method = new ReflectionMethod($controller, 'injectProductUnitColumnIntoOfferDocument');

    return html_entity_decode($method->invoke($controller, $html, $offer, $view === 'offer-document-ohne'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

it('beschriftet die Nettosumme im Angebots-PDF mit „Netto“ statt „Zwischensumme“', function () {
    $html = erp1819Html('offer-document');

    expect($html)->not->toContain('Zwischensumme')
        ->and($html)->toMatch('/<td>Netto<\/td>\s*<td>[\d.,]+€<\/td>/');
});

it('richtet alle Spalten linksbündig mit gleich breiten Zahlenspalten aus', function (string $view) {
    $html = erp1819Html($view);

    foreach ([1 => 8, 2 => 32, 3 => 15, 4 => 15, 5 => 15, 6 => 15] as $column => $width) {
        expect($html)->toMatch('/td:nth-child\('.$column.'\) \{ width: '.$width.'% !important; text-align: left !important; \}/');
    }

    expect($html)->not->toContain('text-align: center !important')
        ->and($html)->toMatch('/text-align: left;">(Menge|QUANTITY)<\/th>/')
        ->and($html)->toMatch('/text-align: left;">(Preis|PRICE)<\/th>/')
        ->and($html)->toMatch('/text-align: left;">(Summe|TOTAL)<\/th>/')
        ->and($html)->not->toContain('text-align: right !important');
})->with(['offer-document', 'offer-document-ohne']);

it('richtet die Menge auf beiden Lieferscheinvorlagen linksbündig aus', function (string $file) {
    $template = file_get_contents(resource_path('views/pdf/'.$file.'.blade.php'));

    expect($template)->toMatch('/td:nth-child\(3\)\{width:\d+mm;text-align:left\}/')
        ->and($template)->toMatch('/<th style="width:20%;text-align:left">(Menge|Quantity)<\/th>/')
        ->and($template)->toMatch('/<th style="width:20%;text-align:left">(Einheit|Unit)<\/th>/')
        ->and($template)->toContain('<th style="width:8%;text-align:left">Pos.</th>')
        ->and($template)->toMatch('/\.items td:nth-child\(1\)\{width:14mm;text-align:left\}/')
        ->and($template)->toMatch('/td:nth-child\(4\)\{width:\d+mm;text-align:left\}/');
})->with(['delivery-note', 'delivery-note-ohne']);

it('richtet Pos. und Menge im Filialausgangs-Lieferschein linksbündig aus', function () {
    $template = file_get_contents(resource_path('views/pdf/branch-withdrawal-delivery-note.blade.php'));

    expect($template)->toContain('<th style="width:8%;text-align:left">Pos.</th>')
        ->and($template)->toContain('<th style="width:25%;text-align:left">Menge</th>');
});

it('zeigt Versandkosten als eigene fette Zeile mit Linie nach den Leerzeilen', function (string $view, string $label, array $tail) {
    $html = erp1819Html($view, ['shipping_method' => 'Lieferung', 'shipping_price_gross' => 6.99]);

    expect($html)->not->toMatch('/<td>Versand<\/td>/')
        ->and($html)->toMatch('/<tr class="shipping-row">\s*<td class="shipping-label" colspan="5">'.$label.'<\/td>\s*<td class="shipping-amount">[\d.,]+€<\/td>/')
        ->and($html)->toMatch('/tr\.shipping-row td \{\s*border-top: 1\.3px solid #555(555)?;\s*font-weight: 700;/');

    preg_match('/<tbody>(.*?)<\/tbody>/s', $html, $body);
    $rows = preg_split('/<tr/', $body[1] ?? '');
    $classes = array_values(array_filter(array_map(fn ($row) => preg_match('/^\s*class="([^"]+)"/', $row, $m) ? $m[1] : (trim($row) === '' ? null : 'product'), $rows)));

    expect(array_slice($classes, -count($tail)))->toBe($tail)
        ->and($classes[count($classes) - count($tail) - 1])->toBe('product')
        ->and($classes[0])->toBe('product');
})->with([
    // Mit Logo kompakter Abschluss (eine Leerzeile, freigegeben am 18.12.2026), ohne Logo unverändert zwei.
    'mit Logo' => ['offer-document', 'Versandkosten', ['empty-product-row', 'shipping-row']],
    'ohne Logo' => ['offer-document-ohne', 'Shipping costs', ['empty-product-row', 'empty-product-row', 'shipping-row']],
]);

it('lässt die Beträge unverändert, wenn Versandkosten getrennt ausgewiesen werden', function () {
    $html = erp1819Html('offer-document', ['shipping_method' => 'Lieferung', 'shipping_price_gross' => 6.99, 'vat_rate' => 19]);

    expect($html)->toMatch('/<td>Netto<\/td>\s*<td>110,87€<\/td>/')
        ->and($html)->toContain('class="shipping-amount">5,87€</td>');
});
