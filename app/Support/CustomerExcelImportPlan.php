<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Kunden-Excel: Export sowie Import mit Vorschau (ERP10).
 *
 * Die Vorschau schreibt nichts. Erst nach Bestätigung werden die ausgewählten
 * Zeilen in einer Transaktion erneut gegen den aktuellen Datenbankstand geprüft
 * und angelegt bzw. aktualisiert. Kunden werden nie gelöscht.
 */
final class CustomerExcelImportPlan
{
    public const SHEET = 'Kunden';

    private const META_SHEET = '__customer_sync';

    private const META_VERSION = 'lager-customer-export-v1';

    private const MAX_ROWS = 5000;

    /** Excel-Überschrift => Datenbankfeld. Reihenfolge = Spaltenreihenfolge. */
    public const COLUMNS = [
        'Kundennummer' => 'customer_number',
        'Firmenname' => 'company_name',
        'Kundenname' => 'contact_person',
        'Kundengruppe' => 'customer_group',
        'E-Mail' => 'email',
        'Ländervorwahl' => 'phone_country_code',
        'Telefon' => 'phone',
        'USt-Nummer' => 'vat_number',
        'Rechnung Straße' => 'billing_street',
        'Rechnung Hausnummer' => 'billing_house_number',
        'Rechnung Adresszusatz' => 'billing_address_addition',
        'Rechnung PLZ' => 'billing_postal_code',
        'Rechnung Stadt' => 'billing_city',
        'Rechnung Land' => 'billing_country',
        'Lieferung Straße' => 'delivery_street',
        'Lieferung Hausnummer' => 'delivery_house_number',
        'Lieferung Adresszusatz' => 'delivery_address_addition',
        'Lieferung PLZ' => 'delivery_postal_code',
        'Lieferung Stadt' => 'delivery_city',
        'Lieferung Land' => 'delivery_country',
        'Lieferschein-Hinweis' => 'delivery_note_instruction',
        'Notiz' => 'notes',
    ];

    private const ADDRESS_PARTS = ['street', 'house_number', 'address_addition', 'postal_code', 'city', 'country'];

    private const LABELS = [
        'company_name' => 'Firmenname',
        'contact_person' => 'Kundenname',
        'customer_group_id' => 'Kundengruppe',
        'email' => 'E-Mail',
        'phone_country_code' => 'Ländervorwahl',
        'phone' => 'Telefon',
        'vat_number' => 'USt-Nummer',
        'billing_street' => 'Rechnung Straße',
        'billing_house_number' => 'Rechnung Hausnummer',
        'billing_address_addition' => 'Rechnung Adresszusatz',
        'billing_postal_code' => 'Rechnung PLZ',
        'billing_city' => 'Rechnung Stadt',
        'billing_country' => 'Rechnung Land',
        'delivery_street' => 'Lieferung Straße',
        'delivery_house_number' => 'Lieferung Hausnummer',
        'delivery_address_addition' => 'Lieferung Adresszusatz',
        'delivery_postal_code' => 'Lieferung PLZ',
        'delivery_city' => 'Lieferung Stadt',
        'delivery_country' => 'Lieferung Land',
        'delivery_note_instruction' => 'Lieferschein-Hinweis',
        'notes' => 'Notiz',
    ];

    public function buildExport(): Spreadsheet
    {
        $customers = Customer::query()
            ->with('group')
            ->orderByRaw('LOWER(company_name) ASC')
            ->orderBy('id')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET);

        $headers = array_keys(self::COLUMNS);
        foreach ($headers as $index => $header) {
            $sheet->setCellValueExplicit([$index + 1, 1], $header, DataType::TYPE_STRING);
        }

        $row = 2;
        foreach ($customers as $customer) {
            foreach (array_values(self::COLUMNS) as $index => $field) {
                $value = $field === 'customer_group'
                    ? $customer->group?->name
                    : $customer->getAttribute($field);

                // Immer als Text schreiben: führende Nullen (PLZ, Telefon) bleiben
                // erhalten und Zellinhalte werden nie als Formel ausgewertet.
                $sheet->setCellValueExplicit([$index + 1, $row], (string) ($value ?? ''), DataType::TYPE_STRING);
            }
            $row++;
        }

        $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $sheet->getStyle('A1:' . $lastColumn . max(1, $row - 1))->getNumberFormat()->setFormatCode('@');
        $sheet->freezePane('A2');
        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
        }

        // Ausgeblendeter Exportstand: erkennt Kunden, die nach dem Export im
        // System geändert wurden, damit der Import sie nicht überschreibt.
        $meta = $spreadsheet->createSheet();
        $meta->setTitle(self::META_SHEET);
        $meta->fromArray([[self::META_VERSION], ['customer_id', 'updated_at']]);
        foreach ($customers->values() as $position => $customer) {
            $meta->fromArray([[$customer->id, $this->timestamp($customer)]], null, 'A' . ($position + 3));
        }
        $meta->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function prepare(Spreadsheet $spreadsheet): array
    {
        $sheet = $spreadsheet->getSheetByName(self::SHEET);
        if ($sheet === null) {
            $this->fail('Das Tabellenblatt „Kunden“ fehlt. Bitte die Datei aus dem Kunden-Export verwenden.');
        }

        $inputRows = $this->readRows($sheet);
        if (count($inputRows) > self::MAX_ROWS) {
            $this->fail('Maximal 5.000 Kundenzeilen pro Import sind zulässig.');
        }

        $baseline = $this->readBaseline($spreadsheet);
        $customers = Customer::query()->get();
        $byNumber = $customers->keyBy(fn (Customer $customer) => mb_strtolower((string) $customer->customer_number));
        $slugs = $customers->mapWithKeys(fn (Customer $customer) => [$customer->id => Str::slug((string) $customer->company_name)]);
        $groups = CustomerGroup::query()->get(['id', 'name', 'slug']);

        $rows = [];
        $errors = [];
        $unchanged = 0;
        $seenNumbers = [];
        $seenSlugs = [];

        foreach ($inputRows as $entry) {
            $line = $entry['line'];
            $source = $entry['data'];

            try {
                $number = $this->text($source['customer_number'] ?? null);
                $customer = null;

                if ($number !== '') {
                    $customer = $byNumber->get(mb_strtolower($number));
                    if ($customer === null) {
                        throw new \DomainException("Kundennummer {$number} ist unbekannt. Für neue Kunden die Kundennummer leer lassen.");
                    }
                    if (isset($seenNumbers[$customer->id])) {
                        throw new \DomainException("Kundennummer {$number} steht mehrfach in der Datei.");
                    }
                    $seenNumbers[$customer->id] = true;

                    if (isset($baseline[$customer->id]) && $baseline[$customer->id] !== $this->timestamp($customer)) {
                        throw new \DomainException("Kunde {$number} wurde nach dem Excel-Export im System geändert. Bitte neu exportieren.");
                    }
                }

                $data = $this->rowData($source, $customer, $groups);

                $name = $data['company_name'] ?? $customer?->company_name;
                $slug = Str::slug((string) $name);
                if ($slug === '' || $slug === 'create') {
                    throw new \DomainException('Der Firmenname kann nicht als eindeutiger Link verwendet werden.');
                }
                if ($slugs->contains(fn ($existing, $id) => $existing === $slug && $id !== $customer?->id)) {
                    throw new \DomainException("Der Firmenname „{$name}“ erzeugt denselben Link wie ein vorhandener Kunde.");
                }
                if (isset($seenSlugs[$slug])) {
                    throw new \DomainException("Der Firmenname „{$name}“ steht mehrfach in der Datei.");
                }
                $seenSlugs[$slug] = true;

                $changes = $customer === null ? $data : $this->diff($customer, $data);
                if ($customer !== null && $changes === []) {
                    $unchanged++;
                    continue;
                }

                $rows[] = [
                    'line' => $line,
                    'id' => $customer?->id,
                    'customer_number' => $customer?->customer_number,
                    'name' => $name,
                    'action' => $customer === null ? 'create' : 'update',
                    'data' => $changes,
                    'changed_labels' => array_values(array_map(
                        fn (string $field) => self::LABELS[$field] ?? $field,
                        array_keys($changes)
                    )),
                    'updated_at' => $customer === null ? null : $this->timestamp($customer),
                ];
            } catch (\DomainException $exception) {
                $errors[] = "Zeile {$line}: " . $exception->getMessage();
            }
        }

        if ($errors !== []) {
            $suffix = count($errors) > 15 ? ' (und ' . (count($errors) - 15) . ' weitere Fehler)' : '';
            $this->fail(implode(' ', array_slice($errors, 0, 15)) . $suffix);
        }

        return [
            'rows' => $rows,
            'unchanged' => $unchanged,
            'has_baseline' => $baseline !== null,
        ];
    }

    public function apply(array $plan, array $selectedLines): array
    {
        $selected = array_values(array_filter(
            $plan['rows'],
            fn (array $row) => in_array($row['line'], $selectedLines, true)
        ));

        $result = DB::transaction(function () use ($selected): array {
            $ids = array_values(array_filter(array_column($selected, 'id')));
            $existing = Customer::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            foreach ($selected as $row) {
                if ($row['id'] === null) {
                    continue;
                }
                $customer = $existing->get($row['id']);
                if ($customer === null || $this->timestamp($customer) !== $row['updated_at']) {
                    $this->fail('Ein Kunde wurde nach der Vorschau geändert. Bitte die Datei erneut hochladen.');
                }
            }

            $created = 0;
            $updated = 0;

            foreach ($selected as $row) {
                $name = $row['data']['company_name'] ?? null;
                if ($name !== null) {
                    $slug = Str::slug($name);
                    $collision = Customer::query()
                        ->when($row['id'] !== null, fn ($query) => $query->where('id', '!=', $row['id']))
                        ->pluck('company_name')
                        ->contains(fn ($existingName) => Str::slug((string) $existingName) === $slug);

                    if ($collision) {
                        $this->fail("Der Firmenname „{$name}“ ist inzwischen vergeben. Bitte die Vorschau neu erzeugen.");
                    }
                }

                if ($row['id'] === null) {
                    Customer::query()->create($row['data']);
                    $created++;
                    continue;
                }

                $existing->get($row['id'])->update($row['data']);
                $updated++;
            }

            return ['created' => $created, 'updated' => $updated];
        });

        ActivityLog::record('customers.excel_import', null, $result);

        return $result;
    }

    /**
     * Setzt eine Excel-Zeile in Datenbankwerte um. Leere Zellen überschreiben
     * bei vorhandenen Kunden keine gespeicherten Werte.
     */
    private function rowData(array $source, ?Customer $customer, Collection $groups): array
    {
        $isNew = $customer === null;
        $data = [];

        $name = $this->text($source['company_name'] ?? null);
        if ($name !== '') {
            $data['company_name'] = $name;
        } elseif ($isNew) {
            throw new \DomainException('Firmenname ist für neue Kunden erforderlich.');
        }

        $groupName = $this->text($source['customer_group'] ?? null);
        if ($groupName !== '') {
            $group = $groups->first(fn (CustomerGroup $group) => mb_strtolower($group->name) === mb_strtolower($groupName)
                || mb_strtolower((string) $group->slug) === mb_strtolower($groupName));
            if ($group === null) {
                throw new \DomainException("Kundengruppe „{$groupName}“ existiert nicht.");
            }
            $data['customer_group_id'] = $group->id;
        } elseif ($isNew) {
            throw new \DomainException('Kundengruppe ist für neue Kunden erforderlich.');
        }

        $dial = $this->text($source['phone_country_code'] ?? null);
        if ($dial !== '') {
            $data['phone_country_code'] = $this->countryCode($dial);
        } elseif ($isNew) {
            $data['phone_country_code'] = '+49|DE';
        }

        foreach (['contact_person', 'email', 'phone', 'vat_number', 'delivery_note_instruction', 'notes'] as $field) {
            $value = $this->text($source[$field] ?? null);
            if ($value !== '') {
                $data[$field] = $value;
            }
        }

        $billing = [];
        $delivery = [];
        foreach (self::ADDRESS_PARTS as $part) {
            $billingValue = $this->text($source['billing_' . $part] ?? null);
            $deliveryValue = $this->text($source['delivery_' . $part] ?? null);
            if ($billingValue !== '') {
                $billing['billing_' . $part] = $billingValue;
            }
            if ($deliveryValue !== '') {
                $delivery['delivery_' . $part] = $deliveryValue;
            }
        }
        $data += $billing + $delivery;

        // Wie im Kundenformular: ohne abweichende Lieferadresse gilt die
        // Rechnungsadresse auch als Lieferadresse. Bei vorhandenen Kunden mit
        // gleicher Adresse folgt die Lieferadresse, solange die Lieferspalten
        // in der Datei nicht bewusst verändert wurden.
        $deliveryFollowsBilling = $isNew
            ? $delivery === []
            : $this->hasSameAddresses($customer) && $this->deliveryUntouched($customer, $delivery);

        if ($deliveryFollowsBilling) {
            foreach (self::ADDRESS_PARTS as $part) {
                $data['delivery_' . $part] = $billing['billing_' . $part]
                    ?? ($isNew ? null : $customer->getAttribute('billing_' . $part));
            }
        }

        $validator = Validator::make($data, [
            'company_name' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:255'],
            'billing_street' => ['nullable', 'string', 'max:255'],
            'billing_house_number' => ['nullable', 'string', 'max:50'],
            'billing_address_addition' => ['nullable', 'string', 'max:255'],
            'billing_postal_code' => ['nullable', 'string', 'max:50'],
            'billing_city' => ['nullable', 'string', 'max:255'],
            'billing_country' => ['nullable', 'string', 'max:255'],
            'delivery_street' => ['nullable', 'string', 'max:255'],
            'delivery_house_number' => ['nullable', 'string', 'max:50'],
            'delivery_address_addition' => ['nullable', 'string', 'max:255'],
            'delivery_postal_code' => ['nullable', 'string', 'max:50'],
            'delivery_city' => ['nullable', 'string', 'max:255'],
            'delivery_country' => ['nullable', 'string', 'max:255'],
            'delivery_note_instruction' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'email' => ':attribute ist keine gültige E-Mail-Adresse.',
            'max' => ':attribute darf höchstens :max Zeichen lang sein.',
            'string' => ':attribute muss ein Text sein.',
        ], self::LABELS);

        if ($validator->fails()) {
            throw new \DomainException($validator->errors()->first());
        }

        return $data;
    }

    private function diff(Customer $customer, array $data): array
    {
        return array_filter(
            $data,
            fn ($value, string $field) => (string) ($customer->getAttribute($field) ?? '') !== (string) ($value ?? ''),
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function deliveryUntouched(Customer $customer, array $delivery): bool
    {
        foreach ($delivery as $field => $value) {
            if ((string) $customer->getAttribute($field) !== $value) {
                return false;
            }
        }

        return true;
    }

    private function hasSameAddresses(Customer $customer): bool
    {
        foreach (self::ADDRESS_PARTS as $part) {
            if ((string) $customer->getAttribute('billing_' . $part) !== (string) $customer->getAttribute('delivery_' . $part)) {
                return false;
            }
        }

        return true;
    }

    private function countryCode(string $input): string
    {
        $countries = collect(PhoneCountries::all());
        $normalized = strtoupper(str_replace(' ', '', $input));

        $match = $countries->first(fn (array $country) => strtoupper($country['value']) === $normalized)
            ?? $countries->first(fn (array $country) => $country['iso'] === $normalized);

        if ($match === null) {
            $dial = str_starts_with($normalized, '+') ? $normalized : (str_starts_with($normalized, '00') ? '+' . substr($normalized, 2) : '+' . $normalized);
            $candidates = $countries->where('dial', $dial);
            $match = $dial === '+49' ? $candidates->firstWhere('iso', 'DE') : ($candidates->count() === 1 ? $candidates->first() : null);
        }

        if ($match === null) {
            throw new \DomainException("Ländervorwahl „{$input}“ ist unbekannt oder nicht eindeutig. Beispiel: +49|DE oder DE.");
        }

        return $match['value'];
    }

    private function readRows(Worksheet $sheet): array
    {
        $contents = $sheet->toArray(null, true, false, true);
        $first = array_shift($contents) ?? [];

        $known = collect(self::COLUMNS)->mapWithKeys(fn ($field, $label) => [mb_strtolower($label) => $field]);
        $headers = [];
        foreach ($first as $column => $label) {
            $normalized = mb_strtolower(trim((string) $label));
            if ($normalized === '') {
                continue;
            }
            $field = $known->get($normalized);
            if ($field === null) {
                continue; // Zusätzliche Spalten werden ignoriert.
            }
            if (in_array($field, $headers, true)) {
                $this->fail('Doppelte Spaltenüberschrift: ' . trim((string) $label));
            }
            $headers[$column] = $field;
        }

        if (! in_array('company_name', $headers, true)) {
            $this->fail('Im Blatt „Kunden“ fehlt die Spalte „Firmenname“.');
        }

        $rows = [];
        $line = 1;
        foreach ($contents as $values) {
            $line++;
            $mapped = [];
            foreach ($headers as $column => $field) {
                $mapped[$field] = $values[$column] ?? null;
            }

            if (collect($mapped)->contains(fn ($value) => $this->text($value) !== '')) {
                $rows[] = ['line' => $line, 'data' => $mapped];
            }
        }

        return $rows;
    }

    private function readBaseline(Spreadsheet $spreadsheet): ?array
    {
        $sheet = $spreadsheet->getSheetByName(self::META_SHEET);
        if ($sheet === null || $sheet->getCell('A1')->getValue() !== self::META_VERSION) {
            return null;
        }

        $baseline = [];
        for ($line = 3; $line <= $sheet->getHighestDataRow(); $line++) {
            $id = trim((string) $sheet->getCell('A' . $line)->getValue());
            $stamp = trim((string) $sheet->getCell('B' . $line)->getValue());
            if ($id === '' && $stamp === '') {
                continue;
            }
            if (! ctype_digit($id) || (int) $id < 1 || isset($baseline[(int) $id])) {
                $this->fail('Die Export-Metadaten sind beschädigt. Bitte neu exportieren.');
            }
            $baseline[(int) $id] = $stamp;
        }

        return $baseline;
    }

    private function text(mixed $value): string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            // Als Zahl eingegebene Telefonnummern/PLZ ohne Exponentialschreibweise.
            $value = number_format($value, 0, '', '');
        }

        return trim(str_replace(["\r\n", "\r"], "\n", (string) ($value ?? '')));
    }

    private function timestamp(Customer $customer): string
    {
        return (string) $customer->updated_at?->toIso8601String();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['excel_file' => $message]);
    }
}
