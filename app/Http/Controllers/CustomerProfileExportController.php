<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Offer;
use App\Support\CustomerProfileExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

class CustomerProfileExportController extends Controller
{
    public function show(Request $request, Customer $customer, CustomerProfileExport $export): View
    {
        $submitted = $request->boolean('submitted');
        $options = $submitted
            ? $this->options($request, false)
            : [
                'sections' => array_keys(CustomerProfileExport::SECTIONS),
                'statuses' => Offer::STATUSES,
                'from' => null,
                'to' => null,
                'format' => 'pdf',
            ];

        return view('pages.customers.export', [
            'customer' => $customer,
            'options' => $options,
            'preview' => $submitted ? $export->build($customer, $options) : null,
            'statusLabels' => Offer::STATUS_LABELS,
        ]);
    }

    public function download(Request $request, Customer $customer, CustomerProfileExport $export): Response
    {
        $options = $this->options($request, true);
        $data = $export->build($customer, $options);
        $filename = 'kundenauszug-'.Str::slug((string) ($customer->customer_number ?: $customer->id)).'-'.now()->format('Y-m-d');

        ActivityLog::record('customers.profile_export', $customer, [
            'format' => $options['format'],
            'sections' => $data['sections'],
            'statuses' => $data['statuses'],
            'from' => $options['from'],
            'to' => $options['to'],
            'orders' => $data['orders']->count(),
        ]);

        if ($options['format'] === 'xlsx') {
            $spreadsheet = $export->buildSpreadsheet($data);
            $path = storage_path('app/kundenauszug-'.Str::uuid().'.xlsx');

            try {
                (new Xlsx($spreadsheet))->save($path);
            } finally {
                $spreadsheet->disconnectWorksheets();
            }

            return response()->download($path, $filename.'.xlsx')->deleteFileAfterSend(true);
        }

        $pdf = Pdf::loadView('pdf.customer-export', $data + [
            'sectionLabels' => CustomerProfileExport::SECTIONS,
            'customerFields' => $export->customerFields($customer),
            'rangeLabel' => $export->rangeLabel($data),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $dompdf->getCanvas()->page_text(500, 815, 'Seite {PAGE_NUM} von {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
        ]);
    }

    /**
     * @return array{sections: list<string>, statuses: list<string>, from: ?string, to: ?string, format: string}
     */
    private function options(Request $request, bool $requireContent): array
    {
        $validated = $request->validate([
            'sections' => [$requireContent ? 'required' : 'nullable', 'array'],
            'sections.*' => ['string', Rule::in(array_keys(CustomerProfileExport::SECTIONS))],
            'statuses' => ['nullable', 'array'],
            'statuses.*' => ['string', Rule::in(Offer::STATUSES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['required', Rule::in(array_keys(CustomerProfileExport::FORMATS))],
        ], [
            'sections.required' => 'Bitte mindestens einen Inhalt für den Export auswählen.',
            'sections.*.in' => 'Ungültiger Exportinhalt.',
            'statuses.*.in' => 'Ungültiger Bestellstatus.',
            'from.date_format' => 'Das Datum „von“ ist ungültig.',
            'to.date_format' => 'Das Datum „bis“ ist ungültig.',
            'to.after_or_equal' => 'Das Datum „bis“ darf nicht vor dem Datum „von“ liegen.',
            'format.required' => 'Bitte ein Format auswählen.',
            'format.in' => 'Ungültiges Format.',
        ]);

        $sections = array_values(array_unique($validated['sections'] ?? []));
        $statuses = array_values(array_unique($validated['statuses'] ?? []));

        if ($requireContent && in_array(CustomerProfileExport::SECTION_ORDERS, $sections, true) && $statuses === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'statuses' => 'Bitte mindestens einen Bestellstatus auswählen.',
            ]);
        }

        return [
            'sections' => $sections,
            'statuses' => $statuses,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'format' => $validated['format'],
        ];
    }
}
