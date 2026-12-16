<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\CustomerExcelImportPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerExcelController extends Controller
{
    public function export(CustomerExcelImportPlan $service): BinaryFileResponse
    {
        $spreadsheet = $service->buildExport();
        $path = storage_path('app/kunden-' . Str::uuid() . '.xlsx');

        try {
            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        ActivityLog::record('customers.excel_export');

        return response()
            ->download($path, 'kunden-' . now()->format('Y-m-d') . '.xlsx')
            ->deleteFileAfterSend(true);
    }

    public function importForm(): View
    {
        return view('pages.customers.excel-import');
    }

    public function import(Request $request, CustomerExcelImportPlan $service): View|RedirectResponse
    {
        $data = $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ]);

        try {
            $spreadsheet = IOFactory::load($data['excel_file']->getRealPath());
            try {
                $plan = $service->prepare($spreadsheet);
            } finally {
                $spreadsheet->disconnectWorksheets();
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Die Excel-Datei konnte nicht gelesen werden. Bitte eine gültige .xlsx-Datei hochladen.');
        }

        $token = Str::random(48);
        Cache::put($this->previewKey($token), $plan, now()->addMinutes(30));

        return view('pages.customers.excel-import', [
            'preview' => $plan,
            'previewToken' => $token,
        ]);
    }

    public function confirm(Request $request, CustomerExcelImportPlan $service): RedirectResponse
    {
        $data = $request->validate([
            'preview_token' => ['required', 'string', 'size:48'],
            'selected_rows' => ['nullable', 'array'],
            'selected_rows.*' => ['integer', 'min:2'],
        ]);

        $key = $this->previewKey($data['preview_token']);
        $plan = Cache::get($key);

        if (! is_array($plan)) {
            return redirect()->route('customers.excel.import.form')
                ->with('error', 'Die Importvorschau ist abgelaufen. Bitte die Datei erneut hochladen.');
        }

        $lines = array_values(array_unique(array_map('intval', $data['selected_rows'] ?? [])));

        if ($lines === []) {
            return redirect()->route('customers.excel.import.form')
                ->with('error', 'Es wurde keine Zeile zum Import ausgewählt.');
        }

        if (array_diff($lines, array_column($plan['rows'], 'line')) !== []) {
            return redirect()->route('customers.excel.import.form')
                ->with('error', 'Die Auswahl der Importzeilen ist ungültig. Bitte die Vorschau erneut erstellen.');
        }

        try {
            $result = $service->apply($plan, $lines);
        } catch (ValidationException $exception) {
            return redirect()->route('customers.excel.import.form')
                ->with('error', $exception->validator->errors()->first('excel_file'));
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('customers.excel.import.form')
                ->with('error', 'Der Import wurde ohne Änderungen abgebrochen. Bitte erneut versuchen.');
        }

        Cache::forget($key);

        return redirect()->route('customers.index')->with(
            'success',
            "Kunden-Import abgeschlossen: {$result['created']} neu angelegt, {$result['updated']} aktualisiert."
        );
    }

    private function previewKey(string $token): string
    {
        return 'customer-excel-import:' . auth()->id() . ':' . $token;
    }
}
