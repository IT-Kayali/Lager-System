<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * ERP10: Kunden-Excel-Export und -Import (Anlegen/Aktualisieren).
 */
function erp10User(string $role = User::ROLE_MANAGER): User
{
    return User::factory()->create(['role' => $role, 'is_active' => true]);
}

function erp10Group(string $name = 'Gold'): CustomerGroup
{
    return CustomerGroup::query()->create([
        'name' => $name,
        'slug' => \Illuminate\Support\Str::slug($name),
        'color' => '#D4AD16',
    ]);
}

function erp10Customer(CustomerGroup $group, array $attributes = []): Customer
{
    return Customer::query()->create(array_merge([
        'customer_group_id' => $group->id,
        'company_name' => 'Excel Bestandskunde',
        'phone_country_code' => '+49|DE',
        'phone' => '01761234567',
        'billing_street' => 'Hauptstraße',
        'billing_house_number' => '1',
        'billing_postal_code' => '01234',
        'billing_city' => 'Dresden',
        'billing_country' => 'Deutschland',
        'delivery_street' => 'Hauptstraße',
        'delivery_house_number' => '1',
        'delivery_postal_code' => '01234',
        'delivery_city' => 'Dresden',
        'delivery_country' => 'Deutschland',
        'notes' => "Zeile eins\nZeile zwei",
    ], $attributes));
}

function erp10Export(Tests\TestCase $test): Spreadsheet
{
    $response = $test->get(route('customers.excel.export'))->assertOk();
    $path = $response->baseResponse->getFile()->getPathname();

    try {
        return IOFactory::load($path);
    } finally {
        @unlink($path);
    }
}

function erp10Upload(Spreadsheet $spreadsheet): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'erp10-');
    (new Xlsx($spreadsheet))->save($path);
    $spreadsheet->disconnectWorksheets();

    return new UploadedFile($path, 'kunden.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

function erp10Column(string $label): string
{
    $index = array_search($label, array_keys(\App\Support\CustomerExcelImportPlan::COLUMNS), true) + 1;

    return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index);
}

it('exportiert alle Kunden mit ihren Daten und erhält führende Nullen als Text', function () {
    $group = erp10Group();
    erp10Customer($group, ['contact_person' => 'Max Muster', 'email' => 'max@example.com', 'vat_number' => 'DE123']);

    $sheet = erp10Export($this->actingAs(erp10User()))->getSheetByName('Kunden');
    $rows = $sheet->toArray(null, true, false, true);

    expect($rows[1][erp10Column('Firmenname')])->toBe('Firmenname')
        ->and($rows[2][erp10Column('Kundennummer')])->toStartWith('KD-')
        ->and($rows[2][erp10Column('Kundenname')])->toBe('Max Muster')
        ->and($rows[2][erp10Column('Kundengruppe')])->toBe('Gold')
        ->and($rows[2][erp10Column('Telefon')])->toBe('01761234567')
        ->and($rows[2][erp10Column('Rechnung PLZ')])->toBe('01234')
        ->and($rows[2][erp10Column('Notiz')])->toBe("Zeile eins\nZeile zwei");
});

it('erkennt einen unveränderten Re-Import als ohne Änderungen', function () {
    erp10Customer(erp10Group());
    $this->actingAs(erp10User());
    $upload = erp10Upload(erp10Export($this));

    try {
        $response = $this->post(route('customers.excel.import'), ['excel_file' => $upload])->assertOk();
        expect($response->viewData('preview')['rows'])->toBe([])
            ->and($response->viewData('preview')['unchanged'])->toBe(1);
    } finally {
        @unlink($upload->getRealPath());
    }
});

it('aktualisiert und legt Kunden erst nach Bestätigung an', function () {
    $group = erp10Group();
    $customer = erp10Customer($group);
    $this->actingAs(erp10User());

    $spreadsheet = erp10Export($this);
    $sheet = $spreadsheet->getSheetByName('Kunden');
    $sheet->setCellValue(erp10Column('Kundenname') . '2', 'Neue Ansprechperson');
    $sheet->setCellValue(erp10Column('Rechnung Stadt') . '2', 'Leipzig');
    $sheet->setCellValue(erp10Column('Firmenname') . '3', 'Excel Neukunde GmbH');
    $sheet->setCellValue(erp10Column('Kundengruppe') . '3', 'gold');
    $sheet->setCellValue(erp10Column('Ländervorwahl') . '3', 'AT');
    $sheet->setCellValue(erp10Column('Rechnung Stadt') . '3', 'Wien');
    $upload = erp10Upload($spreadsheet);

    try {
        $preview = $this->post(route('customers.excel.import'), ['excel_file' => $upload])->assertOk();

        expect(Customer::query()->count())->toBe(1)
            ->and($customer->fresh()->contact_person)->toBeNull();

        $this->post(route('customers.excel.import.confirm'), [
            'preview_token' => $preview->viewData('previewToken'),
            'selected_rows' => [2, 3],
        ])->assertRedirect(route('customers.index'));
    } finally {
        @unlink($upload->getRealPath());
    }

    $customer->refresh();
    expect($customer->contact_person)->toBe('Neue Ansprechperson')
        ->and($customer->billing_city)->toBe('Leipzig')
        ->and($customer->delivery_city)->toBe('Leipzig')
        ->and($customer->notes)->toBe("Zeile eins\nZeile zwei")
        ->and($customer->phone)->toBe('01761234567');

    $new = Customer::query()->where('company_name', 'Excel Neukunde GmbH')->firstOrFail();
    expect($new->customer_number)->toStartWith('KD-')
        ->and($new->customer_group_id)->toBe($group->id)
        ->and($new->phone_country_code)->toBe('+43|AT')
        ->and($new->delivery_city)->toBe('Wien');

    $this->assertDatabaseHas('activity_logs', ['action' => 'customers.excel_import']);
});

it('übernimmt nur ausgewählte Zeilen', function () {
    $customer = erp10Customer(erp10Group());
    $this->actingAs(erp10User());

    $spreadsheet = erp10Export($this);
    $spreadsheet->getSheetByName('Kunden')->setCellValue(erp10Column('E-Mail') . '2', 'neu@example.com');
    $upload = erp10Upload($spreadsheet);

    try {
        $preview = $this->post(route('customers.excel.import'), ['excel_file' => $upload])->assertOk();
        $this->post(route('customers.excel.import.confirm'), [
            'preview_token' => $preview->viewData('previewToken'),
            'selected_rows' => [],
        ])->assertRedirect(route('customers.excel.import.form'));
    } finally {
        @unlink($upload->getRealPath());
    }

    expect($customer->fresh()->email)->toBeNull();
});

it('lehnt fehlerhafte Zeilen ohne Datenänderung ab', function (string $label, string $value, string $message) {
    $customer = erp10Customer(erp10Group());
    $this->actingAs(erp10User());

    $spreadsheet = erp10Export($this);
    $spreadsheet->getSheetByName('Kunden')->setCellValue(erp10Column($label) . '2', $value);
    $upload = erp10Upload($spreadsheet);

    try {
        $this->from(route('customers.excel.import.form'))
            ->post(route('customers.excel.import'), ['excel_file' => $upload])
            ->assertSessionHasErrors(['excel_file' => $message]);
    } finally {
        @unlink($upload->getRealPath());
    }

    expect($customer->fresh()->updated_at->toIso8601String())->toBe($customer->updated_at->toIso8601String());
})->with([
    'unbekannte Kundennummer' => ['Kundennummer', 'KD-99999', 'Zeile 2: Kundennummer KD-99999 ist unbekannt. Für neue Kunden die Kundennummer leer lassen.'],
    'unbekannte Gruppe' => ['Kundengruppe', 'Platin', 'Zeile 2: Kundengruppe „Platin“ existiert nicht.'],
    'ungültige E-Mail' => ['E-Mail', 'keine-mail', 'Zeile 2: E-Mail ist keine gültige E-Mail-Adresse.'],
    'unbekannte Ländervorwahl' => ['Ländervorwahl', 'XX', 'Zeile 2: Ländervorwahl „XX“ ist unbekannt oder nicht eindeutig. Beispiel: +49|DE oder DE.'],
]);

it('verlangt Firmenname und Kundengruppe für neue Kunden und verhindert doppelte Namen', function () {
    $group = erp10Group();
    erp10Customer($group);
    $this->actingAs(erp10User());

    $spreadsheet = erp10Export($this);
    $sheet = $spreadsheet->getSheetByName('Kunden');
    $sheet->setCellValue(erp10Column('Firmenname') . '3', 'Excel Bestandskunde');
    $sheet->setCellValue(erp10Column('Kundengruppe') . '3', 'Gold');
    $upload = erp10Upload($spreadsheet);

    try {
        $this->from(route('customers.excel.import.form'))
            ->post(route('customers.excel.import'), ['excel_file' => $upload])
            ->assertSessionHasErrors('excel_file');
    } finally {
        @unlink($upload->getRealPath());
    }

    $spreadsheet = erp10Export($this);
    $spreadsheet->getSheetByName('Kunden')->setCellValue(erp10Column('Firmenname') . '3', 'Ohne Gruppe GmbH');
    $upload = erp10Upload($spreadsheet);

    try {
        $this->from(route('customers.excel.import.form'))
            ->post(route('customers.excel.import'), ['excel_file' => $upload])
            ->assertSessionHasErrors(['excel_file' => 'Zeile 3: Kundengruppe ist für neue Kunden erforderlich.']);
    } finally {
        @unlink($upload->getRealPath());
    }

    expect(Customer::query()->count())->toBe(1);
});

it('schützt Kunden, die nach dem Export im System geändert wurden', function () {
    $customer = erp10Customer(erp10Group());
    $this->actingAs(erp10User());
    $spreadsheet = erp10Export($this);
    $spreadsheet->getSheetByName('Kunden')->setCellValue(erp10Column('E-Mail') . '2', 'excel@example.com');

    $this->travel(2)->minutes();
    $customer->update(['email' => 'formular@example.com']);

    $upload = erp10Upload($spreadsheet);

    try {
        $this->from(route('customers.excel.import.form'))
            ->post(route('customers.excel.import'), ['excel_file' => $upload])
            ->assertSessionHasErrors('excel_file');
    } finally {
        @unlink($upload->getRealPath());
    }

    expect($customer->fresh()->email)->toBe('formular@example.com');
});

it('bricht die Bestätigung ab, wenn der Kunde nach der Vorschau geändert wurde', function () {
    $customer = erp10Customer(erp10Group());
    $this->actingAs(erp10User());
    $spreadsheet = erp10Export($this);
    $spreadsheet->getSheetByName('Kunden')->setCellValue(erp10Column('E-Mail') . '2', 'excel@example.com');
    $upload = erp10Upload($spreadsheet);

    try {
        $preview = $this->post(route('customers.excel.import'), ['excel_file' => $upload])->assertOk();
    } finally {
        @unlink($upload->getRealPath());
    }

    $this->travel(2)->minutes();
    $customer->update(['email' => 'formular@example.com']);

    $this->post(route('customers.excel.import.confirm'), [
        'preview_token' => $preview->viewData('previewToken'),
        'selected_rows' => [2],
    ])->assertRedirect(route('customers.excel.import.form'))
        ->assertSessionHas('error');

    expect($customer->fresh()->email)->toBe('formular@example.com');
});

it('beschränkt Export und Import auf Manager und Verkauf', function () {
    erp10Group();

    $this->actingAs(erp10User(User::ROLE_SALES))
        ->get(route('customers.excel.export'))
        ->assertOk();

    foreach ([User::ROLE_CRM, User::ROLE_WAREHOUSE] as $role) {
        $user = erp10User($role);
        $this->actingAs($user)->get(route('customers.excel.export'))->assertForbidden();
        $this->actingAs($user)->get(route('customers.excel.import.form'))->assertForbidden();
        $this->actingAs($user)->post(route('customers.excel.import'), [])->assertForbidden();
        $this->actingAs($user)->post(route('customers.excel.import.confirm'), [])->assertForbidden();
    }
});
