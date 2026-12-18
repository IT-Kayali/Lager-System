<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Dynamische Seitenaufteilung für Angebote und Rechnungen.
 *
 * Maße wurden mit Dompdf an den Vorlagen gemessen (mm). Produktseiten werden
 * immer bis vor die Fußzone (Welle bzw. Seitenzahl) gefüllt, damit Seite 1
 * stets dieselbe Anzahl Positionen enthält. Passen Positionen und Abschluss
 * (Versandzeile, Summen, Dank/Hinweis) gemeinsam auf eine Seite, steht alles
 * zusammen; sonst erhält der Abschluss die nächste Seite.
 */
final class OfferDocumentLayout
{
    /** Vorlage mit Logo: Wellen-Hintergrund ab ca. 268 mm. */
    private const BRANDED = [
        'first_top' => 112.0,
        'next_top' => 36.0,
        'bottom' => 262.0,
        'table_header' => 11.8,
        'note_start' => 0.0,
        'closing_on_own_page' => true,
        'row' => 8.9,
        'row_extra_line' => 5.8,
        'product_width' => 51.2,
        'product_pt' => 9.0,
        // Unterkante von Summe bzw. Dank/Firmenname – mit Abstand zur Welle.
        'closing_bottom' => 268.0,
        // Leerzeile + Abstand + Summenblock (Dank daneben) unter der letzten Position.
        'closing_height' => 43.5,
        // Versandzeile.
        'shipping_height' => 9.5,
        'vat_rows_height' => 0.0,
    ];

    /** Vorlage ohne Logo: Seitenzahl ab 281,5 mm, Hinweis/Summe unten fixiert. */
    private const PLAIN = [
        'first_top' => 101.5,
        'next_top' => 58.3,
        'bottom' => 276.0,
        'table_header' => 9.2,
        'note_start' => 0.0,
        'closing_on_own_page' => true,
        'row' => 8.9,
        'row_extra_line' => 4.9,
        'product_width' => 50.4,
        'product_pt' => 9.4,
        // Oberkante von Zahlungshinweis (253,7 mm) bzw. Summe – mit Abstand.
        'closing_bottom' => 250.5,
        'closing_height' => 0.0,
        // Zwei Leerzeilen + Versandzeile.
        'shipping_height' => 26.4,
        // Netto- und MwSt.-Zeile heben die Summe auf 234,8 mm an.
        'vat_rows_height' => 18.9,
    ];

    /**
     * @return Collection<int, Collection> Positionen je Seite
     */
    public static function chunks(Collection $items, bool $branded, bool $hasShipping, bool $hasVatRows): Collection
    {
        $profile = $branded ? self::BRANDED : self::PLAIN;
        $profile['last_bottom'] = $profile['closing_bottom']
            - $profile['closing_height']
            - ($hasShipping ? $profile['shipping_height'] : 0.0)
            - ($hasVatRows ? $profile['vat_rows_height'] : 0.0);

        $blocks = $items->values()->map(fn ($item) => [
            'kind' => 'item',
            'value' => $item,
            'height' => $profile['row'] + (PdfTextMetrics::lineCount(
                (string) ($item->product_name ?? $item->description ?? ''),
                $profile['product_width'],
                $profile['product_pt'],
            ) - 1) * $profile['row_extra_line'],
        ])->all();

        return PdfPagePlanner::plan($blocks, $profile, 'Produktposition ist für eine einzelne Dokumentseite zu lang.')
            ->map(fn (array $page) => $page['items']->values())
            ->values();
    }
}
