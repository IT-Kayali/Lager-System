<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\CustomerWalletTransaction;
use App\Models\Offer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Kundenauszug aus dem Kundenprofil (ERP-Änderung 11).
 *
 * Liest ausschließlich gespeicherte Werte (vereinbarte Bestellbeträge und
 * Guthabenbuchungen). Interne Notizen, Kundennotizen und Chargennummern
 * werden bewusst nicht exportiert.
 */
final class CustomerProfileExport
{
    public const SECTION_CUSTOMER = 'customer';
    public const SECTION_WALLET = 'wallet';
    public const SECTION_ORDERS = 'orders';

    public const SECTIONS = [
        self::SECTION_CUSTOMER => 'Kundendaten',
        self::SECTION_WALLET => 'Kundenguthaben',
        self::SECTION_ORDERS => 'Bestellverlauf mit Positionen',
    ];

    public const FORMATS = ['pdf' => 'PDF', 'xlsx' => 'Excel'];

    public const WALLET_LABELS = [
        CustomerWalletTransaction::TYPE_OFFER_DEBIT => 'Angebot abgezogen',
        CustomerWalletTransaction::TYPE_OFFER_PAYMENT_CREDIT => 'Zahlung gutgeschrieben',
        CustomerWalletTransaction::TYPE_OFFER_CANCEL_ADJUSTMENT => 'Storno-Korrektur',
        CustomerWalletTransaction::TYPE_MANUAL_CREDIT => 'Manuelle Gutschrift',
        CustomerWalletTransaction::TYPE_MANUAL_DEBIT => 'Manueller Abzug',
    ];

    /**
     * @param  array{sections: list<string>, statuses: list<string>, from: ?string, to: ?string}  $options
     */
    public function build(Customer $customer, array $options): array
    {
        $customer->loadMissing('group');

        $sections = array_values(array_intersect(array_keys(self::SECTIONS), $options['sections']));
        $statuses = array_values(array_intersect(Offer::STATUSES, $options['statuses']));
        $from = $options['from'] ? CarbonImmutable::createFromFormat('!Y-m-d', $options['from'])->startOfDay() : null;
        $to = $options['to'] ? CarbonImmutable::createFromFormat('!Y-m-d', $options['to'])->endOfDay() : null;

        $data = [
            'customer' => $customer,
            'sections' => $sections,
            'statuses' => $statuses,
            'from' => $from,
            'to' => $to,
            'generated_at' => now(),
            'status_counts' => [],
            'orders' => collect(),
            'order_totals' => ['net' => 0.0, 'vat' => 0.0, 'total' => 0.0, 'items' => 0],
            'wallet' => null,
        ];

        if (in_array(self::SECTION_ORDERS, $sections, true)) {
            $rangeQuery = Offer::query()->where('customer_id', $customer->id);
            $this->applyRange($rangeQuery, $from, $to);

            $data['status_counts'] = (clone $rangeQuery)
                ->selectRaw('status, count(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status')
                ->map(fn ($count) => (int) $count)
                ->all();

            $orders = $statuses === []
                ? collect()
                : (clone $rangeQuery)
                    ->whereIn('status', $statuses)
                    ->with(['items' => fn ($query) => $query->orderBy('id')])
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get();

            $data['orders'] = $orders->map(fn (Offer $offer) => $this->orderRow($offer))->values();
            $data['order_totals'] = [
                'net' => $this->sum($data['orders'], 'net'),
                'vat' => $this->sum($data['orders'], 'vat'),
                'total' => $this->sum($data['orders'], 'total'),
                'items' => (int) $data['orders']->sum(fn (array $order) => count($order['items'])),
            ];
        }

        if (in_array(self::SECTION_WALLET, $sections, true)) {
            $data['wallet'] = $this->wallet($customer, $from, $to);
        }

        return $data;
    }

    public function buildSpreadsheet(array $data): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()->setTitle('Kundenauszug '.$data['customer']->customer_number);
        $spreadsheet->removeSheetByIndex(0);

        if (in_array(self::SECTION_CUSTOMER, $data['sections'], true)) {
            $rows = array_map(fn (array $pair) => [$pair[0], $pair[1]], $this->customerFields($data['customer']));
            $rows[] = ['Exportiert am', $data['generated_at']->format('d.m.Y H:i')];
            $rows[] = ['Zeitraum', $this->rangeLabel($data)];
            $this->sheet($spreadsheet, 'Kundendaten', ['Feld', 'Wert'], $rows, []);
        }

        if (in_array(self::SECTION_ORDERS, $data['sections'], true)) {
            $orderRows = [];
            $itemRows = [];

            foreach ($data['orders'] as $order) {
                $orderRows[] = [
                    $order['number'], $order['date'], $order['completed_at'] ?? '', $order['cancelled_at'] ?? '',
                    $order['status_label'], count($order['items']), $order['shipping_method'],
                    $order['net'], $order['vat_rate'].' %', $order['vat'], $order['total'],
                ];

                foreach ($order['items'] as $item) {
                    $itemRows[] = [
                        $order['number'], $order['date'], $order['status_label'], $item['position'],
                        $item['code'], $item['name'], $item['quantity'], $item['unit'], $item['unit_price'], $item['line_total'],
                    ];
                }
            }

            $this->sheet($spreadsheet, 'Bestellungen', [
                'Bestellnummer', 'Datum', 'Erledigt am', 'Storniert am', 'Status', 'Positionen', 'Lieferart',
                'Netto (€)', 'MwSt.-Satz', 'MwSt. (€)', 'Gesamt (€)',
            ], $orderRows, ['H' => true, 'J' => true, 'K' => true, 'F' => false]);

            $this->sheet($spreadsheet, 'Positionen', [
                'Bestellnummer', 'Datum', 'Status', 'Pos.', 'Artikelnummer', 'Produkt', 'Menge', 'Einheit',
                'Einzelpreis (€)', 'Gesamt (€)',
            ], $itemRows, ['D' => false, 'G' => null, 'I' => true, 'J' => true]);
        }

        if ($data['wallet'] !== null) {
            $walletRows = $data['wallet']['transactions']->map(fn (array $row) => [
                $row['date'], $row['type_label'], $row['offer_number'] ?? '', $row['amount'], $row['balance_after'], $row['note'],
            ])->all();

            $this->sheet($spreadsheet, 'Guthaben', [
                'Datum', 'Art', 'Bestellung', 'Betrag (€)', 'Saldo danach (€)', 'Notiz',
            ], $walletRows, ['D' => true, 'E' => true]);
        }

        if ($spreadsheet->getSheetCount() === 0) {
            $this->sheet($spreadsheet, 'Kundenauszug', ['Hinweis'], [['Keine Daten ausgewählt.']], []);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function customerFields(Customer $customer): array
    {
        $phone = trim((string) $customer->phone);
        $dial = explode('|', (string) $customer->phone_country_code)[0] ?? '';

        return [
            ['Kundennummer', (string) $customer->customer_number],
            ['Firmenname', (string) $customer->company_name],
            ['Kundenname', (string) $customer->contact_person],
            ['Kundengruppe', (string) ($customer->group?->name ?? '')],
            ['E-Mail', (string) $customer->email],
            ['Telefon', $phone === '' ? '' : trim($dial.' '.$phone)],
            ['USt-Nummer', (string) $customer->vat_number],
            ['Rechnungsadresse', $this->address($customer, 'billing')],
            ['Lieferadresse', $this->address($customer, 'delivery')],
            ['Kunde seit', (string) ($customer->created_at?->format('d.m.Y') ?? '')],
        ];
    }

    public function rangeLabel(array $data): string
    {
        if (! $data['from'] && ! $data['to']) {
            return 'Gesamter Zeitraum';
        }

        return ($data['from'] ? 'ab '.$data['from']->format('d.m.Y') : 'bis')
            .($data['from'] && $data['to'] ? ' bis ' : ' ')
            .($data['to'] ? $data['to']->format('d.m.Y') : 'heute');
    }

    public static function quantity(int|float|string|null $value): string
    {
        $formatted = rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');

        return $formatted === '-0' ? '0' : $formatted;
    }

    private function orderRow(Offer $offer): array
    {
        $amounts = $offer->documentAmounts();

        return [
            'number' => (string) $offer->offer_number,
            'date' => (string) $offer->created_at?->format('d.m.Y'),
            'completed_at' => $offer->completed_at?->format('d.m.Y'),
            'cancelled_at' => $offer->cancelled_at?->format('d.m.Y'),
            'status' => (string) $offer->status,
            'status_label' => $offer->statusLabel(),
            'shipping_method' => (string) ($offer->shipping_method ?: ''),
            'vat_rate' => (int) $amounts['rate'],
            'goods_net' => (float) $amounts['goods_net'],
            'shipping_gross' => (float) $amounts['shipping_gross'],
            'net' => (float) $amounts['net'],
            'vat' => (float) $amounts['vat'],
            'total' => (float) $amounts['total'],
            'items' => $offer->items->values()->map(fn ($item, int $index) => [
                'position' => $index + 1,
                'code' => (string) $item->product_code,
                'name' => (string) $item->product_name,
                'quantity' => (float) $item->quantity,
                'unit' => (string) $item->unit,
                'unit_price' => (float) $item->unit_price,
                'line_total' => (float) $item->line_total,
            ])->all(),
        ];
    }

    private function wallet(Customer $customer, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $query = $customer->walletTransactions()->with('offer:id,offer_number');
        $this->applyRange($query, $from, $to);

        $transactions = $query->orderBy('created_at')->orderBy('id')->get();

        $opening = $from
            ? round((float) $customer->walletTransactions()->where('created_at', '<', $from)->sum('amount'), 2)
            : 0.0;

        $rows = $transactions->map(fn (CustomerWalletTransaction $transaction) => [
            'date' => (string) $transaction->created_at?->format('d.m.Y H:i'),
            'type_label' => self::WALLET_LABELS[$transaction->type] ?? (string) $transaction->type,
            'offer_number' => $transaction->offer?->offer_number,
            'amount' => (float) $transaction->amount,
            'balance_after' => (float) $transaction->balance_after,
            'note' => (string) ($transaction->note ?? ''),
        ])->values();

        $movement = round((float) $transactions->sum(fn ($transaction) => (float) $transaction->amount), 2);

        return [
            'transactions' => $rows,
            'opening' => $opening,
            'credits' => round((float) $rows->where('amount', '>', 0)->sum('amount'), 2),
            'debits' => round((float) $rows->where('amount', '<', 0)->sum('amount'), 2),
            'closing' => round($opening + $movement, 2),
            'current' => round((float) $customer->wallet_balance, 2),
        ];
    }

    private function applyRange($query, ?CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        if ($from) {
            $query->where('created_at', '>=', $from);
        }

        if ($to) {
            $query->where('created_at', '<=', $to);
        }
    }

    private function sum(Collection $rows, string $key): float
    {
        return round((float) $rows->sum($key), 2);
    }

    private function address(Customer $customer, string $prefix): string
    {
        return collect([
            trim((string) $customer->{$prefix.'_address_addition'}),
            trim($customer->{$prefix.'_street'}.' '.$customer->{$prefix.'_house_number'}),
            trim($customer->{$prefix.'_postal_code'}.' '.$customer->{$prefix.'_city'}),
            trim((string) $customer->{$prefix.'_country'}),
        ])->filter()->implode(', ');
    }

    /**
     * @param  array<string, bool|null>  $numberColumns  true = Geldformat, false = Ganzzahl, null = Menge
     */
    private function sheet(Spreadsheet $spreadsheet, string $title, array $headers, array $rows, array $numberColumns): Worksheet
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($title);

        foreach (array_merge([$headers], $rows) as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
                $cell = $column.($rowIndex + 1);

                if ($rowIndex > 0 && array_key_exists($column, $numberColumns) && is_numeric($value)) {
                    $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(match ($numberColumns[$column]) {
                        true => '#,##0.00',
                        false => '0',
                        null => 'General',
                    });

                    continue;
                }

                $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
            }
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        for ($index = 1; $index <= count($headers); $index++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }

        return $sheet;
    }
}
