<?php

namespace App\Support;

use App\Services\YearlySalesReportService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel-Datei der Jahresübersicht (Design wie Produkt-Export: graue Kopfzeile,
 * Zebrastreifen, fixierte Kopfzeile). Zahlen bleiben echte Zahlen;
 * Jahres- und Summenzeilen sind Excel-Formeln.
 */
final class YearlySalesReportWorkbook
{
    private const MONEY = '#,##0.00 "€"';

    private const QUANTITY = '#,##0.###';

    private const INTEGER = '#,##0';

    public function __construct(private readonly YearlySalesReportService $service)
    {
    }

    public function build(array $report): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()->setTitle('Jahresübersicht '.$report['year']);
        $spreadsheet->removeSheetByIndex(0);

        $this->monthsSheet($spreadsheet, $report);
        $this->categoriesSheet($spreadsheet, $report);
        $this->productsSheet($spreadsheet, $report);
        $this->customersSheet($spreadsheet, $report);
        $this->branchesSheet($spreadsheet, $report);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function monthsSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $units = $this->service->orderedUnits(array_merge(['gram', 'liter', 'piece'], array_keys($report['totals']['units'])));
        $headers = ['Monat', 'Bestellungen', 'Kunden', 'Warenwert netto', 'Versand netto', 'MwSt.', 'Brutto gesamt', 'Ø Bestellwert netto'];
        $formats = [null, self::INTEGER, self::INTEGER, self::MONEY, self::MONEY, self::MONEY, self::MONEY, self::MONEY];
        foreach ($units as $unit) {
            $headers[] = 'Menge ('.$this->service->unitLabel($unit).')';
            $formats[] = self::QUANTITY;
        }

        $rows = [];
        foreach ($report['months'] as $month) {
            $row = [
                $month['label'], $month['orders'], $month['customers'], $month['goods_net'],
                $month['shipping_net'], $month['vat'], $month['gross'], $month['average_net'],
            ];
            foreach ($units as $unit) {
                $row[] = (float) ($month['units'][$unit] ?? 0);
            }
            $rows[] = $row;
        }

        $sheet = $this->table($spreadsheet, 'Monatsübersicht', $headers, $rows, $formats);
        $sumRow = count($rows) + 2;
        $sheet->setCellValue('A'.$sumRow, 'Jahr '.$report['year']);
        foreach (array_keys($headers) as $index) {
            if ($index === 0) {
                continue;
            }
            $column = Coordinate::stringFromColumnIndex($index + 1);
            // Ø Bestellwert: Jahreswert statt Summe; Kunden: eindeutige Kunden je Monat nicht summierbar.
            $value = match ($index) {
                2 => '',
                7 => '=IF(B'.$sumRow.'>0,(D'.$sumRow.'+E'.$sumRow.')/B'.$sumRow.',0)',
                default => '=SUM('.$column.'2:'.$column.($sumRow - 1).')',
            };
            $sheet->setCellValue($column.$sumRow, $value);
            if ($formats[$index]) {
                $sheet->getStyle($column.$sumRow)->getNumberFormat()->setFormatCode($formats[$index]);
            }
        }
        $this->sumStyle($sheet, 'A'.$sumRow.':'.Coordinate::stringFromColumnIndex(count($headers)).$sumRow);

        $note = $sumRow + 2;
        $sheet->setCellValue('A'.$note, 'Grundlage: erledigte Bestellungen, vereinbarte Preise, Monat nach Dokumentdatum (letzte Bearbeitung, sonst Erstellung). Versand nur bei Lieferung, MwSt. nur bei Bestellungen mit MwSt. Gramm in kg umgerechnet.');
        $sheet->setCellValue('A'.($note + 1), 'Erstellt am '.$report['generated_at']->format('d.m.Y H:i'));
        $sheet->getStyle('A'.$note.':A'.($note + 1))->getFont()->setItalic(true)->getColor()->setRGB('666666');
    }

    private function categoriesSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $monthHeaders = array_values(YearlySalesReportService::MONTHS);
        $headers = array_merge(['Kategorie'], $monthHeaders, ['Jahr']);
        $rows = array_map(fn (array $row) => array_merge([$row['category']], array_values($row['months']), [null]), $report['categories']['revenue']);
        $sheet = $this->table($spreadsheet, 'Kategorien', $headers, $rows ?: [['Keine Verkäufe']], array_merge([null], array_fill(0, 13, self::MONEY)));
        $sheet->insertNewRowBefore(1, 1);
        $sheet->setCellValue('A1', 'Warenwert netto je Kategorie und Monat');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $this->rowTotals($sheet, $rows, 3, 'N', self::MONEY);
        $sheet->freezePane('B3');

        $start = count($rows) + 5;
        $sheet->setCellValue('A'.$start, 'Menge je Kategorie, Einheit und Monat');
        $sheet->getStyle('A'.$start)->getFont()->setBold(true)->setSize(12);
        $quantityHeaders = array_merge(['Kategorie', 'Einheit'], $monthHeaders, ['Jahr']);
        $quantityRows = array_map(fn (array $row) => array_merge([$row['category'], $row['unit_label']], array_values($row['months']), [null]), $report['categories']['quantity']);
        $this->writeRows($sheet, $start + 1, $quantityHeaders, $quantityRows, array_merge([null, null], array_fill(0, 13, self::QUANTITY)));
        $this->rowTotals($sheet, $quantityRows, $start + 2, 'O', self::QUANTITY, 'C', 'N');
        $this->autoSize($sheet, count($quantityHeaders));
    }

    /** Alle verkauften Produkte, je Einheit (kg, L, Stück) nach Menge absteigend, mit Summe je Einheit. */
    private function productsSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $headers = ['Platz', 'Produkt', 'Artikelnummer', 'Menge', 'Einheit', 'Warenwert netto', 'Bestellungen'];
        $formats = [self::INTEGER, null, null, self::QUANTITY, null, self::MONEY, self::INTEGER];
        $sheet = $this->table($spreadsheet, 'Produkte', $headers, [], $formats);
        $line = 2;

        if ($report['products'] === []) {
            $sheet->setCellValue('B2', 'Keine Verkäufe');

            return;
        }

        foreach ($report['products'] as $group) {
            $rows = [];
            foreach ($group['rows'] as $index => $row) {
                $rows[] = [$index + 1, $row['product_name'], $row['product_code'], $row['quantity'], $row['unit_label'], $row['revenue'], $row['orders']];
            }
            $this->writeBody($sheet, $line, $rows, $formats, count($headers));
            $first = $line;
            $line += count($rows);

            $sheet->setCellValue('B'.$line, 'Summe '.$group['unit_label']);
            $sheet->setCellValue('D'.$line, '=SUM(D'.$first.':D'.($line - 1).')');
            $sheet->setCellValue('E'.$line, $group['unit_label']);
            $sheet->setCellValue('F'.$line, '=SUM(F'.$first.':F'.($line - 1).')');
            $sheet->getStyle('D'.$line)->getNumberFormat()->setFormatCode(self::QUANTITY);
            $sheet->getStyle('F'.$line)->getNumberFormat()->setFormatCode(self::MONEY);
            $this->sumStyle($sheet, 'A'.$line.':G'.$line);
            $line += 2;
        }
    }

    private function customersSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $rows = [];
        foreach ($report['top_customers'] as $index => $row) {
            $rows[] = [$index + 1, $row['customer_number'], $row['company_name'], $row['orders'], $row['goods_net'], $row['gross']];
        }
        $this->table($spreadsheet, 'Top-Kunden', ['Platz', 'Kundennummer', 'Kunde', 'Bestellungen', 'Warenwert netto', 'Brutto gesamt'],
            $rows ?: [['', '', 'Keine Verkäufe']], [self::INTEGER, null, null, self::INTEGER, self::MONEY, self::MONEY]);
    }

    private function branchesSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $monthHeaders = array_values(YearlySalesReportService::MONTHS);
        $headers = array_merge(['Filiale', 'Einheit'], $monthHeaders, ['Jahr']);
        $rows = array_map(fn (array $row) => array_merge([$row['branch'], $row['unit_label']], array_values($row['months']), [null]), $report['branches']['quantity']);
        $sheet = $this->table($spreadsheet, 'Filialausgänge', $headers, $rows ?: [['Keine Filialausgänge']], array_merge([null, null], array_fill(0, 13, self::QUANTITY)));
        $sheet->insertNewRowBefore(1, 1);
        $sheet->setCellValue('A1', 'Ausgegebene Filialausgänge – Menge je Filiale, Einheit und Monat (Monat nach Ausgabedatum)');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $this->rowTotals($sheet, $rows, 3, 'O', self::QUANTITY, 'C', 'N');
        $sheet->freezePane('C3');

        $start = count($rows) + 5;
        $sheet->setCellValue('A'.$start, 'Anzahl Filialausgänge je Monat');
        $sheet->getStyle('A'.$start)->getFont()->setBold(true)->setSize(12);
        $countRows = array_map(fn (array $row) => array_merge([$row['branch']], array_values($row['months']), [null]), $report['branches']['counts']);
        $this->writeRows($sheet, $start + 1, array_merge(['Filiale'], $monthHeaders, ['Jahr']), $countRows, array_merge([null], array_fill(0, 13, self::INTEGER)));
        $this->rowTotals($sheet, $countRows, $start + 2, 'N', self::INTEGER);
        $this->autoSize($sheet, count($headers));
    }

    /** Neues Blatt mit Kopfzeile ab Zeile 1. */
    private function table(Spreadsheet $spreadsheet, string $title, array $headers, array $rows, array $formats): Worksheet
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($title);
        $this->writeRows($sheet, 1, $headers, $rows, $formats);
        $sheet->freezePane('A2');
        $this->autoSize($sheet, count($headers));

        return $sheet;
    }

    private function writeRows(Worksheet $sheet, int $startRow, array $headers, array $rows, array $formats): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));

        foreach ($headers as $index => $header) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($index + 1).$startRow, (string) $header, DataType::TYPE_STRING);
        }
        $header = $sheet->getStyle('A'.$startRow.':'.$lastColumn.$startRow);
        $header->getFont()->setBold(true);
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
        $header->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);

        $this->writeBody($sheet, $startRow + 1, $rows, $formats, count($headers));
    }

    private function writeBody(Worksheet $sheet, int $firstRow, array $rows, array $formats, int $columns): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex($columns);

        foreach ($rows as $rowIndex => $row) {
            $line = $firstRow + $rowIndex;
            foreach (array_values($row) as $index => $value) {
                $cell = Coordinate::stringFromColumnIndex($index + 1).$line;
                if ($value === null) {
                    continue;
                }
                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);
                    if ($formats[$index] ?? null) {
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($formats[$index]);
                    }
                } else {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                }
            }
            if ($rowIndex % 2 === 1) {
                $sheet->getStyle('A'.$line.':'.$lastColumn.$line)
                    ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');
            }
        }
    }

    /** Jahres-Spalte als Formel =SUMME(Jan:Dez) je Zeile. */
    private function rowTotals(Worksheet $sheet, array $rows, int $firstRow, string $totalColumn, string $format, string $from = 'B', string $to = 'M'): void
    {
        foreach (array_keys($rows) as $offset) {
            $line = $firstRow + $offset;
            $sheet->setCellValue($totalColumn.$line, '=SUM('.$from.$line.':'.$to.$line.')');
            $sheet->getStyle($totalColumn.$line)->getNumberFormat()->setFormatCode($format);
            $sheet->getStyle($totalColumn.$line)->getFont()->setBold(true);
        }
    }

    private function sumStyle(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8E2C8');
        $style->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
    }

    private function autoSize(Worksheet $sheet, int $columns): void
    {
        for ($index = 1; $index <= $columns; $index++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }
    }
}
