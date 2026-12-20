<?php

use App\Http\Controllers\OfferPdfController;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Support\DeliveryNoteLayout;
use App\Support\OfferDocumentLayout;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Wächter für die dynamische Seitenaufteilung: Die Profilwerte in
 * OfferDocumentLayout und DeliveryNoteLayout sind an den Vorlagen gemessen.
 * Dieser Test rendert die PDFs wirklich mit Dompdf und misst die Lage jeder
 * Positionszeile. Schlägt er nach einer Designänderung (Kopf, Fuß, Abschluss)
 * fehl, müssen die Werte im jeweiligen Layout neu gemessen werden.
 */
function geometryOffer(int $count, array $attributes = []): Offer
{
    $group = CustomerGroup::query()->create(['name' => 'Geometrie', 'slug' => 'geometrie-'.uniqid(), 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Geometrie Kunde']);
    $product = Product::query()->create(['name' => 'Messprodukt', 'unit' => 'gram', 'minimum_stock' => 0]);

    $offer = Offer::query()->create(array_merge([
        'customer_id' => $customer->id, 'status' => Offer::STATUS_COMPLETED, 'template_type' => 'with_company',
        'document_type' => 'offer', 'subtotal' => 10 * $count, 'total' => 10 * $count,
    ], $attributes));

    foreach (range(1, $count) as $i) {
        OfferItem::query()->create([
            'offer_id' => $offer->id, 'product_id' => $product->id, 'product_name' => sprintf('Messprodukt %02d', $i),
            'product_code' => 'GEO-'.$i, 'quantity' => 100, 'unit_price' => 0.1, 'line_total' => 10,
        ]);
    }

    DocumentTemplate::query()->updateOrCreate(
        ['key' => 'with_company'],
        ['name' => 'Mit Firmendaten & Logo', 'company_name' => 'Alowidat Test', 'show_company_details' => true, 'show_logo' => true]
    );

    return $offer->fresh()->load(['customer.group', 'items.product.categories']);
}

/**
 * Rendert die Vorlage wie OfferPdfController und liefert die gemessenen
 * Unterkanten (mm) der Positionszeilen und des Dankesblocks je Seite.
 *
 * @return array{pages:int, rows:array<int,float>, closing:array<int,float>}
 */
function geometryMeasure(string $view, Offer $offer, array $data = []): array
{
    $template = DocumentTemplate::byKey($offer->template_type);
    $html = view('pdf.'.$view, array_merge([
        'offer' => $offer, 'template' => $template, 'title' => 'Geometrie',
        'logoDataUri' => null, 'backgroundDataUri' => null,
        'documentType' => str_starts_with($view, 'delivery-note') ? 'delivery-note' : 'offer',
    ], $data))->render();

    $controller = new OfferPdfController;
    $methods = str_starts_with($view, 'offer-document')
        ? ['injectProductUnitColumnIntoOfferDocument']
        : ['injectCartonCountIntoDeliveryNote', 'injectCustomerDeliveryInstructionIntoDeliveryNote'];
    foreach ($methods as $name) {
        $html = (new ReflectionMethod($controller, $name))->invoke($controller, $html, $offer, str_ends_with($view, '-ohne'));
    }

    $result = ['pages' => 0, 'rows' => [], 'closing' => []];
    $mm = fn (float $pt) => $pt * 25.4 / 72;

    $pdf = Pdf::loadHTML($html)->setPaper('a4');
    $dompdf = $pdf->getDomPDF();
    $dompdf->setCallbacks([[
        'event' => 'end_frame',
        'f' => function ($frame, $canvas) use (&$result, $mm) {
            $node = $frame->get_node();
            if (! $node instanceof DOMElement || $node->nodeName !== 'tr') {
                return;
            }

            [, $y, , $h] = $frame->get_border_box();
            $page = $canvas->get_page_number();
            $text = $node->textContent;
            $key = str_contains($text, 'Messprodukt') ? 'rows' : (str_contains($text, 'Vielen Dank') ? 'closing' : null);

            if ($key !== null) {
                $result[$key][$page] = max($result[$key][$page] ?? 0.0, $mm($y + $h));
            }
        },
    ]]);
    $dompdf->render();
    $result['pages'] = $dompdf->getCanvas()->get_page_count();

    return $result;
}

it('hält Positionen und Abschluss im Angebot mit Logo über der Welle', function (int $count, bool $shipping) {
    $offer = geometryOffer($count, $shipping ? ['shipping_method' => 'Lieferung', 'shipping_price_gross' => 9.99] : []);
    $measure = geometryMeasure('offer-document', $offer);
    $planned = OfferDocumentLayout::chunks($offer->items, true, $shipping, false)->count();

    expect($measure['pages'])->toBe($planned, 'Dompdf hat zusätzliche Seiten erzeugt – Profil BRANDED in OfferDocumentLayout neu messen.');

    foreach ($measure['rows'] as $page => $bottom) {
        expect($bottom)->toBeLessThanOrEqual(263.0, "Positionszeile auf Seite {$page} reicht in die Welle.");
    }
    foreach ($measure['closing'] as $page => $bottom) {
        expect($bottom)->toBeLessThanOrEqual(269.0, "Dank/Summe auf Seite {$page} reicht in die Welle.");
    }
})->with([
    'eine Seite mit Versand' => [10, true],
    'eine Seite ohne Versand' => [11, false],
    'Summe auf eigener Seite' => [15, true],
    'mehrseitig' => [40, true],
]);

it('hält Positionen im Angebot ohne Logo über der Seitenzahl', function (int $count) {
    $offer = geometryOffer($count, ['template_type' => 'without_company', 'shipping_method' => 'Lieferung', 'shipping_price_gross' => 9.99]);
    DocumentTemplate::query()->updateOrCreate(
        ['key' => 'without_company'],
        ['name' => 'Ohne Firmendaten & Logo', 'company_name' => null, 'show_company_details' => false, 'show_logo' => false]
    );
    $measure = geometryMeasure('offer-document-ohne', $offer);
    $planned = OfferDocumentLayout::chunks($offer->items, false, true, false)->count();

    expect($measure['pages'])->toBe($planned, 'Dompdf hat zusätzliche Seiten erzeugt – Profil PLAIN in OfferDocumentLayout neu messen.');

    foreach ($measure['rows'] as $page => $bottom) {
        expect($bottom)->toBeLessThanOrEqual(278.0, "Positionszeile auf Seite {$page} reicht in die Seitenzahl.");
    }
})->with([15, 18, 42]);

it('hält Positionen im Lieferschein über Fußzeile und Eigentumsvorbehalt', function (string $view, int $count) {
    $offer = geometryOffer($count);
    $batchNumbers = $offer->items->mapWithKeys(fn ($item) => [$item->id => '2695481'])->all();
    $measure = geometryMeasure($view, $offer, ['batchNumbers' => $batchNumbers, 'batchProvisional' => false]);

    $branded = $view === 'delivery-note';
    $items = $offer->items->values()->map(fn ($item, $index) => (object) [
        'position' => $index + 1, 'batch_number' => '2695481', 'batch_label' => 'Batch: ',
        'product' => $item->product_name, 'unit' => 'Gramm', 'quantity' => '100',
    ]);
    $planned = DeliveryNoteLayout::paginate($items, '', false, $branded)->count();

    expect($measure['pages'])->toBe($planned, 'Dompdf hat zusätzliche Seiten erzeugt – Profil in DeliveryNoteLayout neu messen.');

    $lastRowPage = max(array_keys($measure['rows']));
    foreach ($measure['rows'] as $page => $bottom) {
        $limit = $branded ? ($page === $measure['pages'] ? 226.0 : 249.0) : 281.0;
        expect($bottom)->toBeLessThanOrEqual($limit, "Positionszeile auf Seite {$page} reicht in Fußzeile/Eigentumsvorbehalt.");
    }
    expect($lastRowPage)->toBeLessThanOrEqual($measure['pages']);
})->with([
    'mit Logo, eine Seite' => ['delivery-note', 6],
    'mit Logo, mehrseitig' => ['delivery-note', 40],
    'ohne Logo, mehrseitig' => ['delivery-note-ohne', 40],
]);
