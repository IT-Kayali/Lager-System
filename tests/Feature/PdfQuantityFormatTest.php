<?php

use App\Support\GermanNumber;

/**
 * ERP E (Mengenformat): Mengen in PDFs ohne überflüssige Nachkommastellen,
 * Tausenderpunkt bleibt („1.000“ statt „1.000,00“), echte Dezimalstellen bleiben.
 */
it('formatiert Mengen mit Tausenderpunkt und ohne überflüssige Nachkommastellen', function () {
    expect(GermanNumber::quantity(1000))->toBe('1.000')
        ->and(GermanNumber::quantity('2000.000'))->toBe('2.000')
        ->and(GermanNumber::quantity(11450))->toBe('11.450')
        ->and(GermanNumber::quantity(2.5))->toBe('2,5')
        ->and(GermanNumber::quantity(0.125))->toBe('0,125')
        ->and(GermanNumber::quantity(1000.5))->toBe('1.000,5');
});

it('verwendet das Mengenformat in allen PDF-Vorlagen mit Mengen', function (string $view) {
    $source = file_get_contents(resource_path('views/pdf/'.$view.'.blade.php'));

    expect($source)->toContain('GermanNumber::quantity(')
        ->not->toContain("number_format((float) \$item->quantity, 2, ',', '.')");
})->with(['offer-document', 'offer-document-ohne', 'delivery-note', 'delivery-note-ohne', 'branch-withdrawal-delivery-note']);
