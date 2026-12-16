<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\DocumentTemplate;
use App\Models\Offer;
use App\Services\DocumentItemSorter;
use App\Support\DeliveryNoteBatchNumber;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use InvalidArgumentException;

class OfferPdfController extends Controller
{
    /**
     * Spalten der Positionstabelle: Pos., Produkt, Menge, Einheit, Preis, Summe.
     * ERP19: Zahlen (Menge, Einzelpreis, Summe) linksbündig.
     * ERP E: einheitliche Abstände – alle Spalten linksbündig, Menge/Einheit/
     * Preis/Summe gleich breit.
     */
    private const UNIT_TABLE_WIDTHS = [8, 32, 15, 15, 15, 15];

    private const UNIT_TABLE_ALIGNMENTS = ['left', 'left', 'left', 'left', 'left', 'left'];

    public function stream(Offer $offer, string $type): Response
    {
        $documentLabels = ['offer' => 'Angebot', 'invoice' => 'Rechnung', 'delivery-note' => 'Lieferschein', 'customer-delivery-note' => 'Kundenlieferschein'];
        if (! array_key_exists($type, $documentLabels)) throw new InvalidArgumentException('Ungültiger Dokumenttyp.');

        // ERP D: Kundenlieferschein = Lagerlieferschein ohne interne Angaben
        // (Anzahl Kartons, Lieferhinweis des Kunden, Bestellnotiz).
        $customerCopy = $type === 'customer-delivery-note';
        if ($customerCopy) $type = 'delivery-note';

        $offer->load(['customer.group', 'items.product.categories']);
        $offer->setRelation('items', app(DocumentItemSorter::class)->sort($offer->items, $type === 'delivery-note'));

        $template = DocumentTemplate::byKey($offer->template_type); $title = $documentLabels[$type];
        $templateName = strtolower((string) ($template->name ?? '')); $isNoLogoPdfTemplate = str_contains($templateName, 'ohne') || ! (bool) ($template->show_logo ?? false);
        if ($type === 'delivery-note') {
            $pdfView = $isNoLogoPdfTemplate ? 'pdf.delivery-note-ohne' : 'pdf.delivery-note';
            $logoDataUri = $isNoLogoPdfTemplate ? null : $this->publicStorageDataUri($template->delivery_logo_path);
            $backgroundDataUri = $this->publicStorageDataUri($template->delivery_background_image_path);
        } else {
            $pdfView = $isNoLogoPdfTemplate ? 'pdf.offer-document-ohne' : 'pdf.offer-document';
            $logoDataUri = $this->publicStorageDataUri($template->logo_path); $backgroundDataUri = $this->publicStorageDataUri($template->background_image_path);
        }
        $activityEvents = ['offer' => 'offer.pdf.generated', 'invoice' => 'invoice.pdf.generated', 'delivery-note' => 'delivery_note.pdf.generated'];
        ActivityLog::record($customerCopy ? 'customer_delivery_note.pdf.generated' : $activityEvents[$type], $offer, ['offer_number' => $offer->offer_number, 'template' => $template->name]);
        $title = $customerCopy ? $documentLabels['customer-delivery-note'] : $title;
        $viewData = compact('offer', 'template', 'title', 'logoDataUri', 'backgroundDataUri', 'customerCopy') + ['documentType' => $type];
        if ($type === 'delivery-note') {
            $batchData = DeliveryNoteBatchNumber::forDocument($offer);
            $viewData['batchNumbers'] = $batchData['numbers'];
            $viewData['batchProvisional'] = $batchData['provisional'];
            $html = view($pdfView, $viewData)->render();
            if (! $customerCopy) {
                $html = $this->injectCartonCountIntoDeliveryNote($html, $offer, $isNoLogoPdfTemplate);
                $html = $this->injectCustomerDeliveryInstructionIntoDeliveryNote($html, $offer, $isNoLogoPdfTemplate);
            }
            $pdf = Pdf::loadHTML($html)->setPaper('a4');
        } else {
            $html = view($pdfView, $viewData)->render(); $html = $this->injectProductUnitColumnIntoOfferDocument($html, $offer, $isNoLogoPdfTemplate); $pdf = Pdf::loadHTML($html)->setPaper('a4');
        }
        $filenamePrefixes = ['offer' => 'angebot-', 'invoice' => 'rechnung-', 'delivery-note' => 'lieferschein-'];
        return $pdf->stream(($customerCopy ? 'kundenlieferschein-' : $filenamePrefixes[$type]) . $offer->offer_number . '.pdf');
    }

    private function injectCartonCountIntoDeliveryNote(string $html, Offer $offer, bool $isNoLogoPdfTemplate): string
    {
        if ($offer->shipping_method !== 'Lieferung' || ! $offer->carton_count || $offer->carton_count < 1) return $html;
        $shippingLabel = $isNoLogoPdfTemplate ? 'Shipping Method:' : 'Versandart:'; $cartonLabel = $isNoLogoPdfTemplate ? 'Number of Cartons:' : 'Anzahl Kartons:';
        $pattern = '/(<tr>\s*<td>' . preg_quote($shippingLabel, '/') . '<\/td>\s*<td>.*?<\/td>\s*<\/tr>)/s';
        $cartonRow = "\n                    <tr>\n                        <td>{$cartonLabel}</td>\n                        <td>{$offer->carton_count}</td>\n                    </tr>";
        $rendered = preg_replace($pattern, '$1' . $cartonRow, $html, 1); return is_string($rendered) ? $rendered : $html;
    }

    private function injectCustomerDeliveryInstructionIntoDeliveryNote(string $html, Offer $offer, bool $isNoLogoPdfTemplate): string
    {
        $instruction = trim((string) ($offer->customer?->delivery_note_instruction ?? ''));

        if ($instruction === '') {
            return $html;
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previousLibxmlState = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlState);

        if (! $loaded) {
            return $html;
        }

        $xpath = new \DOMXPath($dom);
        $metaRows = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " meta ")]//table//tr');

        if ($metaRows === false || $metaRows->length === 0) {
            return $html;
        }

        $shippingLabel = $isNoLogoPdfTemplate ? 'Shipping Method:' : 'Versandart:';
        $cartonLabel = $isNoLogoPdfTemplate ? 'Number of Cartons:' : 'Anzahl Kartons:';
        $noteLabel = $isNoLogoPdfTemplate ? 'Note:' : 'Hinweis:';
        $targetRow = null;

        foreach ($metaRows as $row) {
            if (! $row instanceof \DOMElement) {
                continue;
            }

            $cells = $xpath->query('./td', $row);

            if ($cells === false || $cells->length < 1) {
                continue;
            }

            $label = trim((string) $cells->item(0)?->textContent);

            if ($label === $shippingLabel) {
                $targetRow = $row;
                continue;
            }

            if ($targetRow !== null && $label === $cartonLabel) {
                $targetRow = $row;
                break;
            }
        }

        if (! $targetRow instanceof \DOMElement || ! $targetRow->parentNode) {
            return $html;
        }

        $noteRow = $dom->createElement('tr');
        $noteRow->setAttribute('class', 'customer-delivery-instruction');

        $labelCell = $dom->createElement('td');
        $labelCell->setAttribute(
            'style',
            $isNoLogoPdfTemplate
                ? 'padding-top:1.5mm;padding-right:2mm;font-weight:700;color:#111111;vertical-align:top;'
                : 'padding-top:1.1mm;padding-right:2mm;font-weight:700;color:#111111;vertical-align:top;position:relative;top:-0.7mm;'
        );
        $labelCell->appendChild($dom->createTextNode($noteLabel));

        $textCell = $dom->createElement('td');
        $textCell->setAttribute(
            'style',
            'padding-top:1.5mm;font-weight:700;color:#111111;line-height:1.3;white-space:normal;overflow-wrap:break-word;word-wrap:break-word;vertical-align:top;'
        );
        $textCell->appendChild($dom->createTextNode($instruction));

        $noteRow->appendChild($labelCell);
        $noteRow->appendChild($textCell);

        if ($targetRow->nextSibling) {
            $targetRow->parentNode->insertBefore($noteRow, $targetRow->nextSibling);
        } else {
            $targetRow->parentNode->appendChild($noteRow);
        }

        if ($isNoLogoPdfTemplate) {
            $recipient = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " recipient ")]')->item(0);

            if ($recipient instanceof \DOMElement) {
                $recipient->setAttribute('style', trim($recipient->getAttribute('style') . ';top:72mm;'));
            }
        } else {
            $title = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " title ")]')->item(0);
            $intro = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " intro ")]')->item(0);
            $firstItemsWrap = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " items-wrap ") and not(contains(concat(" ", normalize-space(@class), " "), " continuation "))]')->item(0);

            if ($title instanceof \DOMElement) {
                $title->setAttribute('style', trim($title->getAttribute('style') . ';top:96mm;'));
            }

            if ($intro instanceof \DOMElement) {
                $intro->setAttribute('style', trim($intro->getAttribute('style') . ';top:113mm;'));
            }

            if ($firstItemsWrap instanceof \DOMElement) {
                $firstItemsWrap->setAttribute('style', trim($firstItemsWrap->getAttribute('style') . ';top:137mm;'));
            }
        }

        $rendered = $dom->saveHTML();

        if (! is_string($rendered)) {
            return $html;
        }

        return (string) preg_replace('/^<\?xml encoding="UTF-8"\?>\s*/i', '', $rendered);
    }

    private function injectProductUnitColumnIntoOfferDocument(string $html, Offer $offer, bool $isNoLogoPdfTemplate): string
    {
        $unitLocale = $isNoLogoPdfTemplate ? 'en' : 'de';
        $units = $offer->items->values()->map(fn ($item): string => $item->product?->unitLabel($unitLocale) ?? '—')->all();

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previousLibxmlState = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlState);
        if (! $loaded) {
            return $html;
        }

        $xpath = new \DOMXPath($dom);
        $tables = $xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " items-table ") or contains(concat(" ", normalize-space(@class), " "), " items ")]');
        if ($tables === false || $tables->length === 0) {
            return $html;
        }

        $productLabel = $isNoLogoPdfTemplate ? 'PRODUCT' : 'Produkt';
        $quantityLabel = $isNoLogoPdfTemplate ? 'QUANTITY' : 'Menge';
        $unitLabel = $isNoLogoPdfTemplate ? 'UNIT' : 'Einheit';
        $priceLabel = $isNoLogoPdfTemplate ? 'PRICE' : 'Preis';
        $totalLabel = $isNoLogoPdfTemplate ? 'TOTAL' : 'Summe';
        $unitIndex = 0;
        $productRowCount = $offer->items->count();

        foreach ($tables as $table) {
            if (! $table instanceof \DOMElement) {
                continue;
            }

            $headers = $xpath->query('./thead/tr[1]/th', $table);
            if ($headers === false || $headers->length !== 4) {
                continue;
            }

            $table->setAttribute('class', trim($table->getAttribute('class') . ' document-unit-table'));
            $headerNodes = iterator_to_array($headers);
            foreach ([$productLabel, $quantityLabel, $priceLabel, $totalLabel] as $index => $label) {
                $headerNodes[$index]->textContent = $label;
            }
            $positionHeader = $dom->createElement('th');
            $positionHeader->appendChild($dom->createTextNode('Pos.'));
            $headerNodes[0]->parentNode?->insertBefore($positionHeader, $headerNodes[0]);

            $unitHeader = $dom->createElement('th');
            $unitHeader->appendChild($dom->createTextNode($unitLabel));
            $headerNodes[2]->parentNode?->insertBefore($unitHeader, $headerNodes[2]);

            // DomPDF's fixed-layout table uses the first row's widths.
            // Explicit header widths avoid reliance on positional selectors.
            $widths = self::UNIT_TABLE_WIDTHS;
            $alignments = self::UNIT_TABLE_ALIGNMENTS;
            $columns = [$positionHeader, $headerNodes[0], $headerNodes[1], $unitHeader, $headerNodes[2], $headerNodes[3]];
            foreach ($columns as $index => $column) {
                $column->setAttribute('style', 'width: '.$widths[$index].'%; text-align: '.$alignments[$index].';');
            }

            $rows = $xpath->query('./tbody/tr', $table);
            if ($rows === false) {
                continue;
            }

            foreach ($rows as $row) {
                $rowClasses = ' ' . preg_replace('/\s+/', ' ', trim($row->getAttribute('class'))) . ' ';

                // ERP E: Versandzeile (Bezeichnung über Pos. bis Preis, Betrag in Summe).
                if (str_contains($rowClasses, ' shipping-row ')) {
                    $labelCell = $xpath->query('./td[1]', $row)?->item(0);
                    if ($labelCell instanceof \DOMElement) {
                        $labelCell->setAttribute('colspan', '5');
                    }
                    continue;
                }

                $cells = $xpath->query('./td', $row);
                if ($cells === false || $cells->length !== 4) {
                    continue;
                }
                $cells = iterator_to_array($cells);

                $isEmptyRow = str_contains($rowClasses, ' empty-product-row ');
                $unit = $isEmptyRow ? "\u{00A0}" : ($units[$unitIndex] ?? '—');
                $position = ! $isEmptyRow && $unitIndex < $productRowCount ? (string) ($unitIndex + 1) : "\u{00A0}";

                if (! $isEmptyRow) {
                    $unitIndex++;
                }

                $positionCell = $dom->createElement('td');
                $positionCell->appendChild($dom->createTextNode($position));
                $row->insertBefore($positionCell, $cells[0]);

                $unitCell = $dom->createElement('td');
                $unitCell->appendChild($dom->createTextNode($unit));
                $row->insertBefore($unitCell, $cells[2]);
            }
        }

        $head = $dom->getElementsByTagName('head')->item(0);
        if ($head instanceof \DOMElement) {
            $style = $dom->createElement('style');
            $style->setAttribute('id', 'document-unit-column-styles');
            $style->appendChild($dom->createTextNode($this->documentPositionColumnCss($isNoLogoPdfTemplate)));
            $head->appendChild($style);
        }

        $rendered = $dom->saveHTML();
        if (! is_string($rendered)) {
            return $html;
        }

        return (string) preg_replace('/^<\?xml encoding="UTF-8"\?>\s*/i', '', $rendered);
    }

    private function documentPositionColumnCss(bool $withoutLogo): string
    {
        $table = $withoutLogo ? 'table.items.document-unit-table' : '.items-table.document-unit-table';
        $widths = self::UNIT_TABLE_WIDTHS;
        $alignments = self::UNIT_TABLE_ALIGNMENTS;
        $css = $table . ' th, ' . $table . ' td { overflow-wrap: break-word; word-wrap: break-word; padding-right: 2mm; }' . "\n";

        foreach ($widths as $index => $width) {
            $column = $index + 1;
            $alignment = $alignments[$index];
            $css .= "{$table} th:nth-child({$column}), {$table} td:nth-child({$column}) { width: {$width}% !important; text-align: {$alignment} !important; }\n";
        }

        $css .= "{$table} tr.shipping-row td.shipping-label { width: auto !important; }\n";

        return $css;
    }

    private function publicStorageDataUri(?string $relativePath): ?string
    {
        if (! $relativePath) return null;
        $paths = [storage_path('app/public/' . $relativePath), public_path('storage/' . $relativePath)];
        foreach ($paths as $path) {
            if (! is_file($path)) continue; $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = match ($extension) { 'jpg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', default => mime_content_type($path) ?: 'image/jpeg' };
            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
        }
        return null;
    }
}
