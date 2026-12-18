<?php

use App\Support\DeliveryNoteLayout;
use App\Support\OfferDocumentLayout;
use App\Support\PdfTextMetrics;

/**
 * Dynamische Seitenaufteilung aller PDFs: Seiten werden anhand gemessener
 * Zeilenhöhen und echter Schriftbreiten gefüllt, Fußzone und Abschlussblöcke
 * (Eigentumsvorbehalt, Summen) bleiben frei.
 */
function paginationOfferItems(int $count, string $name = 'Produkt'): \Illuminate\Support\Collection
{
    return collect(range(1, $count))->map(fn (int $i) => (object) ['product_name' => $name.' '.$i]);
}

it('misst Textbreiten mit den Glyphbreiten der Exo-Schrift', function () {
    expect(PdfTextMetrics::widthMm('', 10))->toBe(0.0)
        ->and(PdfTextMetrics::widthMm('WWWW', 10))->toBeGreaterThan(PdfTextMetrics::widthMm('iiii', 10))
        ->and(PdfTextMetrics::lineCount('Kurz', 50, 9))->toBe(1)
        ->and(PdfTextMetrics::lineCount('Sehr langer Produktname der sicher über zwei Zeilen in der Produktspalte umbrechen wird', 51.2, 9))->toBeGreaterThan(1)
        ->and(PdfTextMetrics::lineCount("Zeile eins\nZeile zwei", 100, 10))->toBe(2);
});

it('füllt Angebotsseiten mit Logo bis zur Welle (15 / 24 Positionen)', function () {
    $chunks = OfferDocumentLayout::chunks(paginationOfferItems(40), true, false, true);

    expect($chunks->map->count()->all())->toBe([15, 24, 1]);
});

it('füllt Angebotsseiten ohne Logo bis zur Seitenzahl (18 / 23 Positionen)', function () {
    $chunks = OfferDocumentLayout::chunks(paginationOfferItems(42), false, false, false);

    expect($chunks->map->count()->all())->toBe([18, 23, 1]);
});

it('füllt Seite 1 immer vollständig und gibt der Summe bei Bedarf eine eigene Seite', function (bool $branded) {
    $firstPageCapacity = $branded ? 15 : 18;

    foreach (range(1, 60) as $count) {
        $chunks = OfferDocumentLayout::chunks(paginationOfferItems($count), $branded, true, true);

        expect($chunks->flatten(1)->count())->toBe($count)
            ->and($chunks->first()->count())->toBe(min($count, $firstPageCapacity));
    }

    // 15 Positionen mit Logo: Seite 1 voll, Summe auf Seite 2.
    expect(OfferDocumentLayout::chunks(paginationOfferItems(15), true, false, true)->map->count()->all())->toBe([15, 0]);
})->with([true, false]);

it('hält bei Angeboten mit Logo bis 10 Positionen mit Versand und Summe auf einer Seite', function () {
    expect(OfferDocumentLayout::chunks(paginationOfferItems(10), true, true, true)->map->count()->all())->toBe([10])
        ->and(OfferDocumentLayout::chunks(paginationOfferItems(11), true, false, true)->map->count()->all())->toBe([11])
        ->and(OfferDocumentLayout::chunks(paginationOfferItems(11), true, true, true)->map->count()->all())->toBe([11, 0]);
});

it('zeigt den Dank kompakt neben der Summe und nur eine Leerzeile vor der Versandzeile', function () {
    $source = file_get_contents(resource_path('views/pdf/offer-document.blade.php'));

    expect($source)->not->toContain('padding-top: 36mm')
        ->toContain('@foreach (range(1, 1) as $emptyRow)');
});

it('berücksichtigt umbrechende Produktnamen bei der Seitenaufteilung', function () {
    $long = 'Sehr langer Produktname der sicher über mehrere Zeilen in der Produktspalte umbrechen wird';
    $short = OfferDocumentLayout::chunks(paginationOfferItems(30), true, false, true);
    $wrapped = OfferDocumentLayout::chunks(paginationOfferItems(30, $long), true, false, true);

    expect($wrapped->first()->count())->toBeLessThan($short->first()->count());
});

it('nutzt auf Lieferscheinen mit Logo den Platz bis zur Fußzeile und hält den Eigentumsvorbehalt frei', function () {
    $items = collect(range(1, 40))->map(fn (int $i) => (object) [
        'position' => $i,
        'product' => 'Produkt '.$i,
        'quantity' => '100',
        'unit' => 'Gramm',
        'batch_number' => '2695481',
    ]);

    $pages = DeliveryNoteLayout::paginate($items, '', false, true);

    // Gemessen: Zeile mit Batch 15,4 mm; Seite 1 ab 132 mm, Folgeseiten ab 27 mm, Fußzeile ab 251 mm.
    expect($pages->first()['items'])->toHaveCount(6)
        ->and($pages->get(1)['items'])->toHaveCount(13)
        ->and($pages->flatMap(fn (array $page) => $page['items'])->pluck('position')->all())->toBe(range(1, 40));

    foreach ($pages as $page) {
        expect($page['used_mm'])->toBeLessThanOrEqual($page['available_mm']);
    }

    // Letzte Seite endet vor dem Eigentumsvorbehalt (228 mm).
    $last = $pages->last();
    expect(($last['first'] ? 132.0 : 27.0) + $last['used_mm'])->toBeLessThanOrEqual(224.0);
});

it('verschiebt einen Hinweis zusammenhängend, wenn er nicht mehr über den Eigentumsvorbehalt passt', function () {
    $items = collect(range(1, 8))->map(fn (int $i) => (object) ['product' => 'Produkt '.$i, 'quantity' => '100', 'unit' => 'Gramm']);

    $pages = DeliveryNoteLayout::paginate($items, "Erste Zeile\nZweite Zeile", false, true);

    expect($pages)->toHaveCount(2)
        ->and($pages->first()['items'])->toHaveCount(8)
        ->and($pages->first()['note_lines'])->toBe([])
        ->and($pages->last()['note_lines'])->toBe(['Erste Zeile', 'Zweite Zeile'])
        ->and($pages->last()['note_continued'])->toBeFalse();
});

it('verwendet die dynamische Planung in beiden Angebotsvorlagen', function (string $view) {
    $source = file_get_contents(resource_path('views/pdf/'.$view.'.blade.php'));

    expect($source)->toContain('OfferDocumentLayout::chunks(')
        ->not->toContain('$firstPageWithSummaryLimit')
        ->not->toContain('$normalPageLimit');
})->with(['offer-document', 'offer-document-ohne']);
