<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Plant the product rows and the optional warehouse note before DomPDF renders
 * the branch delivery note. Both stay above the ownership statement/footer.
 */
final class BranchWithdrawalDeliveryNoteLayout
{
    /**
     * Mit Dompdf an der Vorlage gemessene Maße (mm): Fußzeile ab 251 mm,
     * Eigentumsvorbehalt (nur letzte Seite) ab 228 mm.
     */
    private const PROFILE = [
        'first_top' => 132.0,
        'next_top' => 27.0,
        'bottom' => 247.0,
        'last_bottom' => 224.0,
        'table_header' => 11.0,
        'note_start' => 13.4,
    ];
    private const ROW_BASE_MM = 10.7;
    private const ROW_EXTRA_LINE_MM = 6.5;
    private const BATCH_LINE_MM = 4.7;
    private const NOTE_LINE_MM = 8.0;
    private const DESCRIPTION_WIDTH_MM = 118.0;
    private const QUANTITY_WIDTH_MM = 41.0;
    // Konservatives Zeichenbudget: bei Exo 10 pt bleibt auch eine Zeile
    // aus breiten Zeichen (z. B. W) innerhalb der 184-mm-Notizspalte.
    private const NOTE_WRAP_WIDTH = 40;

    public static function paginate(Collection $items, string $note): Collection
    {
        $blocks = [];

        foreach ($items as $item) {
            $blocks[] = ['kind' => 'item', 'value' => $item, 'height' => self::rowHeight($item)];
        }

        $note = trim($note);
        if ($note !== '') {
            foreach (self::wrapNote($note) as $line) {
                $blocks[] = ['kind' => 'note', 'value' => $line, 'height' => self::NOTE_LINE_MM];
            }
        }

        return PdfPagePlanner::plan($blocks, self::PROFILE, 'Produktposition passt nicht auf eine Filial-Lieferscheinseite.');
    }

    private static function rowHeight(object $item): float
    {
        $lines = max(
            PdfTextMetrics::lineCount((string) ($item->description ?? ''), self::DESCRIPTION_WIDTH_MM, 10.0),
            PdfTextMetrics::lineCount((string) ($item->quantity ?? ''), self::QUANTITY_WIDTH_MM, 10.0),
        );

        $batch = trim((string) ($item->batch_number ?? ''));
        $batchHeight = $batch === ''
            ? 0.0
            : PdfTextMetrics::lineCount('Batch: '.$batch, self::DESCRIPTION_WIDTH_MM, 7.0) * self::BATCH_LINE_MM;

        return self::ROW_BASE_MM + ($lines - 1) * self::ROW_EXTRA_LINE_MM + $batchHeight;
    }

    private static function wrapNote(string $note): array
    {
        $lines = [];

        foreach (preg_split('/\R/u', $note) ?: [$note] as $paragraph) {
            if (trim($paragraph) === '') {
                $lines[] = '';
                continue;
            }

            $current = '';
            foreach (preg_split('/[ \t]+/u', trim($paragraph)) ?: [] as $word) {
                while (mb_strwidth($word, 'UTF-8') > self::NOTE_WRAP_WIDTH) {
                    if ($current !== '') {
                        $lines[] = $current;
                        $current = '';
                    }

                    $chunk = mb_strimwidth($word, 0, self::NOTE_WRAP_WIDTH, '', 'UTF-8');
                    if ($chunk === '') {
                        break;
                    }

                    $lines[] = $chunk;
                    $word = mb_substr($word, mb_strlen($chunk, 'UTF-8'), null, 'UTF-8');
                }

                if ($word === '') {
                    continue;
                }

                if ($current === '') {
                    $current = $word;
                } elseif (mb_strwidth($current . ' ' . $word, 'UTF-8') <= self::NOTE_WRAP_WIDTH) {
                    $current .= ' ' . $word;
                } else {
                    $lines[] = $current;
                    $current = $word;
                }
            }

            if ($current !== '') {
                $lines[] = $current;
            }
        }

        return $lines;
    }
}
