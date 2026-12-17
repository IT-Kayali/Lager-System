<?php

namespace App\Support;

use ArPHP\I18N\Arabic;

/**
 * Dompdf verbindet arabische Buchstaben nicht selbst und kennt keine
 * Rechts-nach-links-Darstellung. Arabische Zeilen werden deshalb vorab in
 * verbundene Glyphen in visueller Reihenfolge umgewandelt (wie bereits im
 * Filialausgang-PDF). Nicht-arabische Zeilen bleiben unverändert.
 */
final class PdfArabicText
{
    /** Rechtsbündig in einer Schrift mit arabischen Glyphen (DejaVu Sans). */
    public const LINE_STYLE = "text-align:right;font-family:'DejaVu Sans',sans-serif;";

    private static ?Arabic $formatter = null;

    public static function contains(?string $text): bool
    {
        return $text !== null && $text !== '' && preg_match('/\p{Arabic}/u', $text) === 1;
    }

    public static function shape(string $line): string
    {
        if (! self::contains($line)) {
            return $line;
        }

        self::$formatter ??= new Arabic();

        return self::$formatter->utf8Glyphs($line, 5000, false, true);
    }
}
