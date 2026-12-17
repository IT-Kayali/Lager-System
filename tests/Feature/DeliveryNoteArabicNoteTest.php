<?php

use App\Support\PdfArabicText;

/**
 * Arabische Hinweise im Lager- und Kundenlieferschein: Dompdf verbindet
 * arabische Buchstaben nicht selbst, deshalb werden sie vorab aufbereitet.
 */
it('verbindet arabische Buchstaben für Dompdf und lässt lateinischen Text unverändert', function () {
    $arabic = "\u{064A}\u{0631}\u{062C}\u{0649} \u{0627}\u{0644}\u{062A}\u{0633}\u{0644}\u{064A}\u{0645}";
    $shaped = PdfArabicText::shape($arabic);

    expect(PdfArabicText::contains($arabic))->toBeTrue()
        ->and($shaped)->not->toBe($arabic)
        // Arabische Präsentationsformen (verbundene Glyphen)
        ->and(preg_match('/[\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $shaped))->toBe(1)
        ->and(PdfArabicText::contains('Bitte vor 10 Uhr liefern.'))->toBeFalse()
        ->and(PdfArabicText::shape('Bitte vor 10 Uhr liefern.'))->toBe('Bitte vor 10 Uhr liefern.')
        ->and(PdfArabicText::contains(''))->toBeFalse();
});

it('bereitet Hinweiszeilen in beiden Lieferschein-Vorlagen arabisch auf', function (string $view) {
    $source = file_get_contents(resource_path('views/pdf/'.$view.'.blade.php'));

    expect($source)->toContain('PdfArabicText::shape($line)')
        ->toContain('PdfArabicText::LINE_STYLE');
})->with(['delivery-note', 'delivery-note-ohne']);
