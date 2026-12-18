<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Plant Lager- und Kundenlieferscheine (mit und ohne Logo) dynamisch.
 *
 * Alle Maße sind mit Dompdf an den echten Vorlagen gemessen (mm). Seiten werden
 * bis kurz vor die Fußzeile gefüllt; der Eigentumsvorbehalt (nur Vorlage mit
 * Logo, nur letzte Seite) bleibt frei. Produktnamen werden mit den echten
 * Glyphbreiten der Schrift umbrochen.
 */
final class DeliveryNoteLayout
{
    /** Vorlage mit Logo: Fußzeile ab 251 mm, Eigentumsvorbehalt ab 228 mm. */
    private const BRANDED = [
        'first_top' => 132.0,
        'first_top_instruction' => 137.0,
        'next_top' => 27.0,
        'bottom' => 247.0,
        'last_bottom' => 224.0,
        'table_header' => 11.0,
        'row' => 10.7,
        'row_extra_line' => 6.5,
        'batch_line' => 4.7,
        'product_width' => 90.5,
        'product_pt' => 10.0,
        'quantity_width' => 36.0,
        'note_start' => 11.6,
        'note_line' => 6.6,
        'note_width' => 182.0,
        'note_pt' => 9.5,
    ];

    /** Vorlage ohne Logo: keine Fußzeile, Seitenzahl ab ca. 283 mm. */
    private const PLAIN = [
        'first_top' => 132.0,
        'first_top_instruction' => 132.0,
        'next_top' => 30.0,
        'bottom' => 276.0,
        'last_bottom' => 276.0,
        'table_header' => 10.9,
        'row' => 10.4,
        'row_extra_line' => 6.2,
        'batch_line' => 4.3,
        'product_width' => 81.3,
        'product_pt' => 10.6,
        'quantity_width' => 28.0,
        'note_start' => 11.3,
        'note_line' => 6.3,
        'note_width' => 164.0,
        'note_pt' => 10.0,
    ];

    public static function paginate(Collection $items, string $note, bool $hasCustomerInstruction, bool $branded): Collection
    {
        $profile = $branded ? self::BRANDED : self::PLAIN;
        if ($hasCustomerInstruction) {
            $profile['first_top'] = $profile['first_top_instruction'];
        }

        $blocks = [];
        foreach ($items as $item) {
            $blocks[] = ['kind' => 'item', 'value' => $item, 'height' => self::rowHeight($item, $profile)];
        }
        foreach (self::wrapNote(trim($note), $profile) as $line) {
            $blocks[] = ['kind' => 'note', 'value' => $line, 'height' => $profile['note_line']];
        }

        return PdfPagePlanner::plan($blocks, $profile, 'Produktposition ist für eine einzelne Lieferscheinseite zu lang.');
    }

    private static function rowHeight(object $item, array $profile): float
    {
        $productLines = PdfTextMetrics::lineCount((string) ($item->product ?? ''), $profile['product_width'], $profile['product_pt']);
        $quantityLines = PdfTextMetrics::lineCount((string) ($item->quantity ?? ''), $profile['quantity_width'], $profile['product_pt']);
        $unitLines = PdfTextMetrics::lineCount((string) ($item->unit ?? ''), $profile['quantity_width'], $profile['product_pt']);
        $lines = max($productLines, $quantityLines, $unitLines);

        $batchHeight = 0.0;
        $batch = trim((string) ($item->batch_number ?? ''));
        if ($batch !== '') {
            $batchText = (string) ($item->batch_label ?? 'Batch: ').$batch;
            $batchHeight = PdfTextMetrics::lineCount($batchText, $profile['product_width'], 7.0) * $profile['batch_line'];
        }

        return $profile['row'] + ($lines - 1) * $profile['row_extra_line'] + $batchHeight;
    }

    /** @return list<string> */
    private static function wrapNote(string $note, array $profile): array
    {
        if ($note === '') {
            return [];
        }

        $width = $profile['note_width'];
        $pt = $profile['note_pt'];
        $fits = fn (string $text): bool => PdfTextMetrics::widthMm($text, $pt) <= $width;
        $result = [];

        foreach (preg_split('/\R/u', $note) ?: [$note] as $paragraph) {
            if (trim($paragraph) === '') {
                $result[] = '';
                continue;
            }

            $line = '';
            foreach (preg_split('/[ \t]+/u', trim($paragraph)) ?: [] as $word) {
                // Überlange Wörter in passende Stücke teilen.
                while (! $fits($word)) {
                    if ($line !== '') {
                        $result[] = $line;
                        $line = '';
                    }
                    $chunk = '';
                    foreach (mb_str_split($word, 1, 'UTF-8') as $char) {
                        if (! $fits($chunk.$char) && $chunk !== '') {
                            break;
                        }
                        $chunk .= $char;
                    }
                    $result[] = $chunk;
                    $word = mb_substr($word, mb_strlen($chunk, 'UTF-8'), null, 'UTF-8');
                }
                if ($word === '') {
                    continue;
                }
                if ($line === '') {
                    $line = $word;
                } elseif ($fits($line.' '.$word)) {
                    $line .= ' '.$word;
                } else {
                    $result[] = $line;
                    $line = $word;
                }
            }
            if ($line !== '') {
                $result[] = $line;
            }
        }

        return $result;
    }
}
