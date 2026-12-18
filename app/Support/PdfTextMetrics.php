<?php

namespace App\Support;

use FontLib\Font;

/**
 * Misst Textbreiten mit den echten Glyphbreiten der PDF-Schrift (Exo), damit
 * die Seitenplanung genauso umbricht wie Dompdf: Umbruch an Leerzeichen,
 * überlange Wörter werden wie bei word-wrap:break-word zeichenweise geteilt.
 */
final class PdfTextMetrics
{
    public const REGULAR = 'Exo-Regular';
    public const BOLD = 'Exo-Bold';

    /** @var array<string, array{upm: int, widths: array<int, int>, fallback: int}> */
    private static array $fonts = [];

    public static function widthMm(string $text, float $fontPt, string $font = self::REGULAR): float
    {
        $metrics = self::font($font);
        $units = 0;

        foreach (mb_str_split($text, 1, 'UTF-8') as $char) {
            $units += $metrics['widths'][mb_ord($char, 'UTF-8')] ?? $metrics['fallback'];
        }

        return $units / $metrics['upm'] * $fontPt * 25.4 / 72;
    }

    /** Anzahl der Zeilen, die Dompdf für den Text in einer Spalte der Breite $widthMm benötigt. */
    public static function lineCount(?string $text, float $widthMm, float $fontPt, string $font = self::REGULAR): int
    {
        $text = (string) $text;
        $lines = 0;

        foreach (preg_split('/\R/u', $text) ?: [''] as $paragraph) {
            $lines += self::paragraphLines($paragraph, $widthMm, $fontPt, $font);
        }

        return max(1, $lines);
    }

    private static function paragraphLines(string $paragraph, float $widthMm, float $fontPt, string $font): int
    {
        $words = preg_split('/[ \t]+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return 1;
        }

        $space = self::widthMm(' ', $fontPt, $font);
        $lines = 1;
        $current = 0.0;

        foreach ($words as $word) {
            $wordWidth = self::widthMm($word, $fontPt, $font);

            if ($current > 0.0 && $current + $space + $wordWidth <= $widthMm) {
                $current += $space + $wordWidth;
                continue;
            }

            if ($current > 0.0) {
                $lines++;
            }

            // Überlanges Wort (z. B. Batchnummer ohne Leerzeichen) zeichenweise umbrechen.
            while ($wordWidth > $widthMm) {
                $lines++;
                $wordWidth -= $widthMm;
            }
            $current = $wordWidth;
        }

        return $lines;
    }

    /** @return array{upm: int, widths: array<int, int>, fallback: int} */
    private static function font(string $name): array
    {
        if (isset(self::$fonts[$name])) {
            return self::$fonts[$name];
        }

        $font = Font::load(public_path('fonts/exo/'.$name.'.ttf'));
        $font->parse();
        $upm = (int) ($font->getData('head', 'unitsPerEm') ?: 1000);
        $hmtx = $font->getData('hmtx');
        $widths = [];

        foreach ($font->getUnicodeCharMap() as $codepoint => $glyph) {
            $metric = $hmtx[$glyph] ?? null;
            $widths[(int) $codepoint] = (int) (is_array($metric) ? $metric[0] : $metric);
        }
        $font->close();

        // Unbekannte Zeichen (z. B. Arabisch über Ersatzschrift) konservativ wie "M" behandeln.
        $fallback = $widths[ord('M')] ?? (int) round($upm * 0.85);

        return self::$fonts[$name] = ['upm' => $upm, 'widths' => $widths, 'fallback' => $fallback];
    }
}
