<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerWalletTransaction;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * ERP11: Kundenauszug (Kundendaten, Guthaben, Bestellverlauf) aus dem Kundenprofil.
 */
function erp11User(string $role = User::ROLE_MANAGER): User
{
    return User::factory()->create(['role' => $role, 'is_active' => true]);
}

function erp11Customer(): Customer
{
    $group = CustomerGroup::query()->create(['name' => 'Gold', 'slug' => 'gold', 'color' => '#D4AD16']);

    return Customer::query()->create([
        'customer_group_id' => $group->id,
        'company_name' => 'Auszug GmbH',
        'contact_person' => 'Erika Muster',
        'phone_country_code' => '+49|DE',
        'phone' => '01761234567',
        'billing_street' => 'Hauptstraße',
        'billing_house_number' => '1',
        'billing_postal_code' => '01234',
        'billing_city' => 'Dresden',
        'billing_country' => 'Deutschland',
        'notes' => 'GEHEIME-KUNDENNOTIZ',
    ]);
}

function erp11Offer(Customer $customer, string $number, string $status, string $date, array $items, array $attributes = []): Offer
{
    $total = array_sum(array_column($items, 'line_total'));

    $offer = Offer::withoutEvents(fn () => Offer::query()->forceCreate(array_merge([
        'offer_number' => $number,
        'customer_id' => $customer->id,
        'user_id' => User::query()->value('id') ?? erp11User()->id,
        'status' => $status,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => $total,
        'total' => $total,
        'vat_rate' => 0,
        'shipping_method' => 'Abholung',
        'notes' => 'INTERNE-ANGEBOTSNOTIZ',
        'created_at' => $date.' 10:00:00',
        'updated_at' => $date.' 10:00:00',
    ], $attributes)));

    $product = Product::query()->first() ?? Product::query()->create(['name' => 'Rosenöl', 'unit' => 'gram', 'minimum_stock' => 0]);

    foreach ($items as $item) {
        $offer->items()->create(array_merge([
            'product_id' => $product->id,
            'product_code' => 'PRD-1',
            'unit' => 'gram',
        ], $item));
    }

    return $offer;
}

function erp11Wallet(Customer $customer, float $amount, float $balanceAfter, string $date, string $type = CustomerWalletTransaction::TYPE_MANUAL_CREDIT): void
{
    CustomerWalletTransaction::query()->forceCreate([
        'customer_id' => $customer->id,
        'type' => $type,
        'amount' => $amount,
        'balance_after' => $balanceAfter,
        'note' => 'Buchung '.$date,
        'created_at' => $date.' 12:00:00',
        'updated_at' => $date.' 12:00:00',
    ]);
}

function erp11Download(Tests\TestCase $test, Customer $customer, array $query): Spreadsheet
{
    $response = $test->get(route('customers.export.download', $customer).'?'.http_build_query($query))->assertOk();
    $path = $response->baseResponse->getFile()->getPathname();

    try {
        return IOFactory::load($path);
    } finally {
        @unlink($path);
    }
}

function erp11Seed(): Customer
{
    $customer = erp11Customer();

    erp11Offer($customer, 'A-100', Offer::STATUS_COMPLETED, '2026-03-10', [
        ['product_name' => 'Rosenöl', 'quantity' => 250, 'unit_price' => 0.5, 'line_total' => 125],
        ['product_name' => 'Lavendelöl', 'quantity' => 2.5, 'unit' => 'kg', 'unit_price' => 40, 'line_total' => 100],
    ], ['completed_at' => '2026-03-12 09:00:00', 'vat_rate' => 19]);
    erp11Offer($customer, 'A-101', Offer::STATUS_CANCELLED, '2026-04-02', [
        ['product_name' => 'Zedernöl', 'quantity' => 100, 'unit_price' => 1, 'line_total' => 100],
    ], ['cancelled_at' => '2026-04-03 09:00:00']);
    erp11Offer($customer, 'A-102', Offer::STATUS_RESERVATION_EXPIRED, '2026-06-20', [
        ['product_name' => 'Minzöl', 'quantity' => 50, 'unit_price' => 2, 'line_total' => 100],
    ]);
    erp11Offer($customer, 'A-103', Offer::STATUS_COMPLETED, '2025-12-01', [
        ['product_name' => 'Altes Öl', 'quantity' => 10, 'unit_price' => 1, 'line_total' => 10],
    ]);

    return $customer;
}

it('zeigt im Kundenprofil den Export-Button und öffnet die Exportseite ohne Vorschau', function () {
    $customer = erp11Customer();
    $this->actingAs(erp11User());

    $this->get(route('customers.show', $customer))
        ->assertOk()
        ->assertSee(route('customers.export', $customer), false);

    $this->get(route('customers.export', $customer))
        ->assertOk()
        ->assertSee('Kundenauszug exportieren')
        ->assertSee('Reservierung abgelaufen')
        ->assertDontSee('Vorschau</h2>', false);
});

it('filtert die Vorschau nach mehreren Status und Zeitraum', function () {
    $customer = erp11Seed();
    $this->actingAs(erp11User());

    $response = $this->get(route('customers.export', $customer).'?'.http_build_query([
        'submitted' => 1,
        'sections' => ['orders'],
        'statuses' => [Offer::STATUS_COMPLETED, Offer::STATUS_CANCELLED],
        'from' => '2026-01-01',
        'to' => '2026-05-31',
        'format' => 'pdf',
    ]))->assertOk();

    $response->assertSee('A-100')->assertSee('A-101')
        ->assertDontSee('A-102')->assertDontSee('A-103')
        ->assertSee('2 Bestellungen mit 3 Positionen');
});

it('exportiert Bestellungen und Positionen als Excel mit gespeicherten Beträgen ohne interne Notizen', function () {
    $customer = erp11Seed();
    $this->actingAs(erp11User());

    $spreadsheet = erp11Download($this, $customer, [
        'sections' => ['customer', 'orders'],
        'statuses' => [Offer::STATUS_COMPLETED],
        'from' => '2026-01-01',
        'format' => 'xlsx',
    ]);

    expect($spreadsheet->getSheetNames())->toBe(['Kundendaten', 'Bestellungen', 'Positionen']);

    $customerSheet = $spreadsheet->getSheetByName('Kundendaten')->toArray();
    $values = array_column($customerSheet, 1);
    expect($values)->toContain('Auszug GmbH', 'Erika Muster', 'Gold', '+49 01761234567')
        ->and(json_encode($spreadsheet->getSheetByName('Kundendaten')->toArray()))->not->toContain('GEHEIME-KUNDENNOTIZ');

    $orders = $spreadsheet->getSheetByName('Bestellungen');
    expect($orders->getHighestRow())->toBe(2)
        ->and($orders->getCell('A2')->getValue())->toBe('A-100')
        ->and($orders->getCell('C2')->getValue())->toBe('12.03.2026')
        ->and($orders->getCell('E2')->getValue())->toBe('Erledigt')
        ->and((float) $orders->getCell('H2')->getValue())->toBe(225.0)
        ->and((float) $orders->getCell('J2')->getValue())->toBe(42.75)
        ->and((float) $orders->getCell('K2')->getValue())->toBe(267.75);

    $items = $spreadsheet->getSheetByName('Positionen');
    expect($items->getHighestRow())->toBe(3)
        ->and($items->getCell('F3')->getValue())->toBe('Lavendelöl')
        ->and((float) $items->getCell('G3')->getValue())->toBe(2.5)
        ->and($items->getCell('H3')->getValue())->toBe('kg')
        ->and((float) $items->getCell('J3')->getValue())->toBe(100.0);

    foreach ($spreadsheet->getAllSheets() as $sheet) {
        expect(json_encode($sheet->toArray()))->not->toContain('INTERNE-ANGEBOTSNOTIZ');
    }

    $log = ActivityLog::query()->where('action', 'customers.profile_export')->latest('id')->first();
    expect($log)->not->toBeNull();
});

it('exportiert das Kundenguthaben im Zeitraum mit Anfangs- und Endsaldo', function () {
    $customer = erp11Customer();
    erp11Wallet($customer, 100, 100, '2026-01-05');
    erp11Wallet($customer, -30, 70, '2026-02-10', CustomerWalletTransaction::TYPE_MANUAL_DEBIT);
    erp11Wallet($customer, 50, 120, '2026-03-15');
    $this->actingAs(erp11User());

    $this->get(route('customers.export', $customer).'?'.http_build_query([
        'submitted' => 1, 'sections' => ['wallet'], 'from' => '2026-02-01', 'to' => '2026-02-28', 'format' => 'pdf',
    ]))->assertOk()
        ->assertSee('1 Buchungen')
        ->assertSee('Saldo zu Beginn 100,00 €')
        ->assertSee('Saldo zum Ende 70,00 €')
        ->assertSee('Aktueller Saldo 120,00 €');

    $wallet = erp11Download($this, $customer, [
        'sections' => ['wallet'], 'from' => '2026-02-01', 'to' => '2026-02-28', 'format' => 'xlsx',
    ])->getSheetByName('Guthaben');

    expect($wallet->getHighestRow())->toBe(2)
        ->and($wallet->getCell('B2')->getValue())->toBe('Manueller Abzug')
        ->and((float) $wallet->getCell('D2')->getValue())->toBe(-30.0)
        ->and((float) $wallet->getCell('E2')->getValue())->toBe(70.0);
});

it('liefert den Kundenauszug als PDF-Download', function () {
    $customer = erp11Seed();
    erp11Wallet($customer, 25, 25, '2026-03-11');
    $this->actingAs(erp11User());

    $response = $this->get(route('customers.export.download', $customer).'?'.http_build_query([
        'sections' => ['customer', 'wallet', 'orders'],
        'statuses' => Offer::STATUSES,
        'format' => 'pdf',
    ]))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('kundenauszug-')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('lehnt ungültige Exportanfragen ab', function (array $query, string $field) {
    $customer = erp11Customer();
    $this->actingAs(erp11User());

    $this->get(route('customers.export.download', $customer).'?'.http_build_query($query))
        ->assertSessionHasErrors($field);

    expect(ActivityLog::query()->where('action', 'customers.profile_export')->count())->toBe(0);
})->with([
    'kein Inhalt' => [['format' => 'pdf'], 'sections'],
    'Bestellungen ohne Status' => [['sections' => ['orders'], 'format' => 'pdf'], 'statuses'],
    'bis vor von' => [['sections' => ['customer'], 'from' => '2026-05-01', 'to' => '2026-04-01', 'format' => 'pdf'], 'to'],
    'unbekannter Status' => [['sections' => ['orders'], 'statuses' => ['geloescht'], 'format' => 'pdf'], 'statuses.0'],
    'unbekanntes Format' => [['sections' => ['customer'], 'format' => 'csv'], 'format'],
]);

it('erlaubt den Export nur Admin, Manager und Verkauf', function () {
    $customer = erp11Customer();
    $query = '?'.http_build_query(['sections' => ['customer'], 'format' => 'xlsx']);

    $this->get(route('customers.export', $customer))->assertRedirect(route('login'));

    foreach ([User::ROLE_CRM, User::ROLE_WAREHOUSE] as $role) {
        $this->actingAs(erp11User($role));
        $this->get(route('customers.export', $customer))->assertForbidden();
        $this->get(route('customers.export.download', $customer).$query)->assertForbidden();
    }

    $this->actingAs(erp11User(User::ROLE_SALES));
    $this->get(route('customers.export', $customer))->assertOk();
    $response = $this->get(route('customers.export.download', $customer).$query)->assertOk();
    @unlink($response->baseResponse->getFile()->getPathname());
});
