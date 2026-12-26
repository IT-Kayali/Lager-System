<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\DocumentTemplate;
use App\Services\YearlySalesReportService;
use App\Support\YearlySalesReportWorkbook;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jahresübersicht der Verkäufe je Monat als Excel oder PDF (nur Manager/Administrator,
 * Rollenprüfung über die Route wie bei der Statistik).
 */
class StatisticsYearlyReportController extends Controller
{
    public function excel(Request $request, YearlySalesReportService $service, YearlySalesReportWorkbook $workbook): Response
    {
        $year = $this->year($request, $service);
        $report = $service->build($year);
        $this->log($year, 'xlsx');

        $spreadsheet = $workbook->build($report);
        $path = storage_path('app/jahresuebersicht-'.Str::uuid().'.xlsx');

        try {
            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return response()->download($path, 'jahresuebersicht-'.$year.'.xlsx')->deleteFileAfterSend(true);
    }

    public function pdf(Request $request, YearlySalesReportService $service): Response
    {
        $year = $this->year($request, $service);
        $report = $service->build($year, 10);
        $this->log($year, 'pdf');

        $template = DocumentTemplate::query()->where('key', 'with_company')->first();

        $pdf = Pdf::loadView('pdf.yearly-sales-report', $report + [
            'service' => $service,
            'companyName' => (string) ($template?->company_name ?: config('app.name')),
            'logoDataUri' => $this->logoDataUri($template?->logo_path),
        ])->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $dompdf->getCanvas()->page_text(745, 570, 'Seite {PAGE_NUM} von {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="jahresuebersicht-'.$year.'.pdf"',
        ]);
    }

    private function year(Request $request, YearlySalesReportService $service): int
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', Rule::in($service->years())],
        ], [
            'year.required' => 'Bitte ein Jahr auswählen.',
            'year.integer' => 'Ungültiges Jahr.',
            'year.in' => 'Für dieses Jahr ist keine Übersicht verfügbar.',
        ]);

        return (int) $validated['year'];
    }

    private function log(int $year, string $format): void
    {
        ActivityLog::record('statistics.yearly_report', null, ['year' => $year, 'format' => $format]);
    }

    private function logoDataUri(?string $relativePath): ?string
    {
        if (! $relativePath || str_contains($relativePath, '..')) {
            return null;
        }

        foreach ([storage_path('app/public/'.$relativePath), public_path('storage/'.$relativePath)] as $path) {
            if (! is_file($path)) {
                continue;
            }
            $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => null,
            };

            return $mime ? 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path)) : null;
        }

        return null;
    }
}
