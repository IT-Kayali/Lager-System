<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerWalletTransaction;
use App\Models\Offer;
use App\Models\User;

/**
 * ERP12: Kundenguthaben entstehen nur noch manuell. Automatische Buchungen
 * (Belastung, Zahlung, Storno) werden nicht mehr erzeugt; vorhandene
 * automatische Buchungen lassen sich per Befehl entfernen, manuelle bleiben.
 */
function erp12Customer(string $name = 'Guthaben Kunde'): Customer
{
    $group = CustomerGroup::query()->firstOrCreate(['slug' => 'gold'], ['name' => 'Gold', 'color' => '#D4AD16']);

    return Customer::query()->create([
        'customer_group_id' => $group->id,
        'company_name' => $name,
        'phone_country_code' => '+49|DE',
    ]);
}

function erp12Booking(Customer $customer, string $type, float $amount, float $balanceAfter, string $date, ?Offer $offer = null): CustomerWalletTransaction
{
    return CustomerWalletTransaction::query()->forceCreate([
        'customer_id' => $customer->id,
        'offer_id' => $offer?->id,
        'type' => $type,
        'amount' => $amount,
        'balance_after' => $balanceAfter,
        'note' => $type.' '.$date,
        'created_at' => $date,
        'updated_at' => $date,
    ]);
}

it('erzeugt bei Anlage, Bearbeitung, Zahlung und Storno eines Angebots keine automatischen Guthabenbuchungen', function () {
    $user = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $customer = erp12Customer();

    // Beispiel aus der Anforderung: Angebot zu 10 €, später Preis 15 €, dann Storno.
    $offer = Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'status' => Offer::STATUS_OFFER,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 10,
        'total' => 10,
    ]);

    $offer->update(['status' => Offer::STATUS_IN_PROGRESS]);
    $offer->update(['subtotal' => 15, 'total' => 15]);
    $offer->update(['status' => Offer::STATUS_CANCELLED, 'cancelled_at' => now()]);

    $expired = Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'status' => Offer::STATUS_OFFER,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 500,
        'total' => 500,
    ]);
    $expired->update(['status' => Offer::STATUS_RESERVATION_EXPIRED]);

    expect(CustomerWalletTransaction::query()->count())->toBe(0)
        ->and($customer->fresh()->wallet_balance)->toBe(0.0);
});

it('bucht manuelle Gutschriften und Abzüge weiterhin über das Kundenprofil', function () {
    $user = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $customer = erp12Customer();

    $this->actingAs($user)
        ->post(route('customers.wallet-transactions.store', $customer), ['direction' => 'credit', 'amount' => '50', 'note' => 'Kulanz'])
        ->assertRedirect(route('customers.show', $customer));
    $this->post(route('customers.wallet-transactions.store', $customer), ['direction' => 'debit', 'amount' => '20', 'note' => 'Verrechnung']);

    $rows = CustomerWalletTransaction::query()->orderBy('id')->get();

    expect($rows->pluck('type')->all())->toBe([CustomerWalletTransaction::TYPE_MANUAL_CREDIT, CustomerWalletTransaction::TYPE_MANUAL_DEBIT])
        ->and((float) $rows[1]->balance_after)->toBe(30.0)
        ->and($rows->pluck('user_id')->unique()->all())->toBe([$user->id])
        ->and($customer->fresh()->wallet_balance)->toBe(30.0);
});

it('zeigt im Vorschaumodus die automatischen Buchungen ohne Datenänderung', function () {
    $customer = erp12Customer('Ahmad Alissa');
    erp12Booking($customer, CustomerWalletTransaction::TYPE_OFFER_DEBIT, -6400, -6400, '2026-11-30 15:40:14');
    erp12Booking($customer, CustomerWalletTransaction::TYPE_OFFER_PAYMENT_CREDIT, 30031.35, 23631.35, '2026-12-02 12:11:01');

    $this->artisan('customers:wallet-remove-automatic')
        ->expectsOutputToContain('Automatische Buchungen: 2 (Summe 23.631,35 €) bei 1 Kunden')
        ->expectsOutputToContain('Vorschau ohne Datenänderung')
        ->assertSuccessful();

    expect(CustomerWalletTransaction::query()->count())->toBe(2)
        ->and(ActivityLog::query()->where('action', 'customers.wallet_automatic_removed')->count())->toBe(0);
});

it('löscht nur automatische Buchungen, behält manuelle und berechnet deren Saldo neu', function () {
    $alissa = erp12Customer('Ahmad Alissa');
    $mixed = erp12Customer('Gemischter Kunde');
    $manualOnly = erp12Customer('Nur manuell');

    erp12Booking($alissa, CustomerWalletTransaction::TYPE_OFFER_DEBIT, -6400, -6400, '2026-11-30 15:40:14');
    erp12Booking($alissa, CustomerWalletTransaction::TYPE_OFFER_PAYMENT_CREDIT, 30031.35, 23631.35, '2026-12-02 12:11:01');

    erp12Booking($mixed, CustomerWalletTransaction::TYPE_OFFER_DEBIT, -324, -324, '2026-12-01 10:00:00');
    $manualCredit = erp12Booking($mixed, CustomerWalletTransaction::TYPE_MANUAL_CREDIT, 100, -224, '2026-12-01 11:00:00');
    erp12Booking($mixed, CustomerWalletTransaction::TYPE_OFFER_CANCEL_ADJUSTMENT, 354.86, 130.86, '2026-12-01 12:00:00');
    $manualDebit = erp12Booking($mixed, CustomerWalletTransaction::TYPE_MANUAL_DEBIT, -40, 90.86, '2026-12-02 09:00:00');

    $untouched = erp12Booking($manualOnly, CustomerWalletTransaction::TYPE_MANUAL_CREDIT, 75, 75, '2026-12-03 09:00:00');

    $csv = tempnam(sys_get_temp_dir(), 'erp12-');

    $this->artisan('customers:wallet-remove-automatic', ['--apply' => true, '--force' => true, '--csv' => $csv])
        ->expectsOutputToContain('Gelöscht: 4 automatische Buchungen')
        ->assertSuccessful();

    expect(CustomerWalletTransaction::query()->whereIn('type', [
        CustomerWalletTransaction::TYPE_OFFER_DEBIT,
        CustomerWalletTransaction::TYPE_OFFER_PAYMENT_CREDIT,
        CustomerWalletTransaction::TYPE_OFFER_CANCEL_ADJUSTMENT,
    ])->count())->toBe(0)
        ->and($alissa->fresh()->wallet_balance)->toBe(0.0)
        ->and($mixed->fresh()->wallet_balance)->toBe(60.0)
        ->and((float) $manualCredit->fresh()->balance_after)->toBe(100.0)
        ->and((float) $manualDebit->fresh()->balance_after)->toBe(60.0)
        ->and((float) $untouched->fresh()->balance_after)->toBe(75.0)
        ->and($manualOnly->fresh()->wallet_balance)->toBe(75.0);

    $log = ActivityLog::query()->where('action', 'customers.wallet_automatic_removed')->sole();
    expect($log->properties['deleted'])->toBe(4)
        ->and($log->properties['deleted_transactions'])->toHaveCount(4)
        ->and(file_get_contents($csv))->toContain('Ahmad Alissa')->toContain('30031,35');
    @unlink($csv);

    $this->artisan('customers:wallet-remove-automatic', ['--apply' => true, '--force' => true])
        ->expectsOutputToContain('Keine automatischen Buchungen vorhanden.')
        ->assertSuccessful();

    expect(CustomerWalletTransaction::query()->count())->toBe(3);
});
