<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductExcelController extends Controller
{
    /**
     * ERP H: Verfügbare Lagermenge im Export – nur zur Anzeige. Der Import liest
     * diese Spalte nicht; Bestände ändern sich ausschließlich über Lagerbewegungen.
     */
    public const AVAILABLE_STOCK_HEADER = 'Verfügbare Menge (nur Anzeige)';

    public function export(): BinaryFileResponse
    {
        $products = Product::query()
            ->active()
            ->with('supplierRecord')
            ->orderBy('name')
            ->get();

        // Bestände mit wenigen gruppierten Abfragen laden (gleiche Berechnung wie Produktliste).
        Product::preloadStock($products);

        $spreadsheet = new Spreadsheet();

        $productsSheet = $spreadsheet->getActiveSheet();
        $productsSheet->setTitle('Produkte');
        // ERP H: Spaltenreihenfolge – Menge direkt vor der Einheit. Der Import
        // liest die Spalten anhand der Überschrift, die Reihenfolge ist frei.
        $columns = [
            'name' => fn (Product $product) => $product->name,
            'manufacturer_designation' => fn (Product $product) => $product->manufacturer_designation,
            'serial_number' => fn (Product $product) => $product->serial_number,
            self::AVAILABLE_STOCK_HEADER => fn (Product $product) => (float) $product->available_stock,
            'unit' => fn (Product $product) => $product->unit,
            'minimum_stock' => fn (Product $product) => (float) $product->minimum_stock,
            'supplier' => fn (Product $product) => $product->supplierRecord?->company_name ?: $product->supplier,
            'description' => fn (Product $product) => $product->description,
            '_internal_id' => fn (Product $product) => $product->id,
        ];
        $letters = [];
        foreach (array_keys($columns) as $index => $header) {
            $letters[$header] = Coordinate::stringFromColumnIndex($index + 1);
        }

        $productsSheet->fromArray([array_keys($columns)]);

        $row = 2;

        foreach ($products as $product) {
            foreach ($columns as $header => $value) {
                $cellValue = $value($product);
                $cell = $letters[$header] . $row;

                // Texte immer als Text speichern (z. B. Namen „1“ oder Seriennummern
                // mit führenden Nullen) – einheitlich linksbündig, nichts geht verloren.
                if (is_string($cellValue)) {
                    $productsSheet->setCellValueExplicit($cell, $cellValue, DataType::TYPE_STRING);
                } else {
                    $productsSheet->setCellValue($cell, $cellValue);
                }
            }

            $row++;
        }

        $stockColumn = $letters[self::AVAILABLE_STOCK_HEADER];

        if ($row > 2) {
            foreach ([$letters['minimum_stock'], $stockColumn] as $column) {
                $productsSheet
                    ->getStyle($column . '2:' . $column . ($row - 1))
                    ->getNumberFormat()
                    ->setFormatCode('#,##0.00');
            }
        }

        // ERP H: einheitliches Spaltendesign – gleiche Breite, linksbündig,
        // fette Kopfzeile, fixierte Überschrift und Filter.
        $lastRow = max(1, $row - 1);
        $lastColumn = $letters['description'];
        $usedRange = 'A1:' . $lastColumn . $lastRow;

        $productsSheet->getStyle($usedRange)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $header = $productsSheet->getStyle('A1:' . $lastColumn . '1');
        $header->getFont()->setBold(true);
        $header->getAlignment()->setWrapText(true);
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
        $header->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);

        if ($lastRow > 1) {
            $productsSheet->getStyle($stockColumn . '2:' . $stockColumn . $lastRow)
                ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');
        }
        $productsSheet->getComment($stockColumn . '1')->getText()->createText('Nur Anzeige: Lagerbestand abzüglich reservierter Mengen (wie in der Produktliste). Änderungen werden beim Import ignoriert; Bestände ändern sich nur über Lagerbewegungen.');

        $productsSheet->getRowDimension(1)->setRowHeight(32);
        $productsSheet->freezePane('A2');
        // Filter/Sortierung schließt die ausgeblendete interne ID ein, damit sie
        // beim Sortieren in Excel immer mit ihrer Zeile mitwandert.
        $productsSheet->setAutoFilter('A1:' . $letters['_internal_id'] . $lastRow);

        foreach ($letters as $header => $column) {
            if ($header === '_internal_id') {
                $productsSheet->getColumnDimension($column)->setVisible(false);
            } else {
                $productsSheet->getColumnDimension($column)->setWidth(24);
            }
        }

        // Der ausgeblendete Metadatenbereich enthält die ursprüngliche vollständige
        // Exportmenge. Nur so lassen sich bewusst entfernte Zeilen archivieren,
        // ohne später erstellte Produkte versehentlich zu erfassen.
        $metadata = $spreadsheet->createSheet();
        $metadata->setTitle('__product_sync');
        $metadata->fromArray([['lager-product-export-v1'], ['product_id', 'updated_at']]);
        foreach ($products as $position => $product) {
            $metadata->fromArray([
                [$product->id, $product->updated_at?->toIso8601String()],
            ], null, 'A' . ($position + 3));
        }
        $metadata->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);

        $spreadsheet->setActiveSheetIndex(0);

        $path = storage_path('app/produkte-' . Str::uuid() . '.xlsx');

        (new Xlsx($spreadsheet))->save($path);

        return response()
            ->download($path, 'produkte.xlsx')
            ->deleteFileAfterSend(true);
    }

    public function importForm(): View
    {
        return view('pages.products.excel-import');
    }

    public function import(Request $request, \App\Support\ProductExcelImportPlan $service): View|RedirectResponse
    {
        $data = $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
            'import_mode' => ['required', 'in:update,sync'],
        ]);

        try {
            $spreadsheet = IOFactory::load($data['excel_file']->getRealPath());
            try {
                $plan = $service->prepare($spreadsheet, $data['import_mode']);
            } finally {
                $spreadsheet->disconnectWorksheets();
            }
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Die Excel-Datei konnte nicht gelesen werden. Bitte eine gültige Excel-Datei hochladen.');
        }

        $token = Str::random(48);
        Cache::put($this->previewKey($token), $plan, now()->addMinutes(30));

        return view('pages.products.excel-import', [
            'preview' => $plan,
            'previewToken' => $token,
        ]);
    }

    public function confirm(Request $request, \App\Support\ProductExcelImportPlan $service): RedirectResponse
    {
        $data = $request->validate([
            'preview_token' => ['required', 'string', 'size:48'],
            'selected_rows' => ['nullable', 'array'],
            'selected_rows.*' => ['integer', 'min:2'],
            'archive_ids' => ['nullable', 'array'],
            'archive_ids.*' => ['integer', 'min:1'],
            'archive_confirmation' => ['nullable', 'string'],
        ]);

        $key = $this->previewKey($data['preview_token']);
        $plan = Cache::get($key);

        if (! is_array($plan)) {
            return redirect()->route('products.excel.import.form')
                ->with('error', 'Die Importvorschau ist abgelaufen. Bitte die Datei erneut hochladen.');
        }

        $lines = array_values(array_unique(array_map('intval', $data['selected_rows'] ?? [])));
        $archiveIds = array_values(array_unique(array_map('intval', $data['archive_ids'] ?? [])));

        $allowedLines = array_column($plan['rows'], 'line');
        $allowedArchives = array_column($plan['archives'], 'id');

        if (array_diff($lines, $allowedLines) !== [] || array_diff($archiveIds, $allowedArchives) !== []) {
            return redirect()->route('products.excel.import.form')
                ->with('error', 'Die Auswahl der Importzeilen ist ungültig. Bitte die Vorschau erneut erstellen.');
        }

        if ($archiveIds !== [] && ($data['archive_confirmation'] ?? '') !== 'ARCHIVIEREN') {
            return redirect()->route('products.excel.import.form')
                ->with('error', 'Zur Archivierung bitte das Bestätigungswort ARCHIVIEREN eintragen.');
        }

        try {
            $result = $service->apply($plan, $lines, $archiveIds);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return redirect()->route('products.excel.import.form')
                ->with('error', $exception->validator->errors()->first('excel_file'));
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('products.excel.import.form')
                ->with('error', 'Import wurde ohne Änderungen abgebrochen. Bitte Protokoll prüfen und neu versuchen.');
        }

        Cache::forget($key);

        return redirect()->route('products.index')->with(
            'success',
            "Excel-Abgleich abgeschlossen: {$result['created']} neu, {$result['updated']} aktualisiert, {$result['restored']} reaktiviert, {$result['archived']} archiviert."
        );
    }

    private function previewKey(string $token): string
    {
        return 'product-excel-import:' . auth()->id() . ':' . $token;
    }
}
