<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;

/**
 * ERP13: Im Dashboard unter „Letzte Aktivitäten“ darf kein Programmiercode
 * (interne Aktionsschlüssel, Klassennamen, Datensatz-IDs) erscheinen.
 */
function erp13Log(string $action, ?string $entity = null, ?int $entityId = null, array $properties = [], ?User $user = null, string $at = '2026-12-16 10:00:00'): void
{
    ActivityLog::query()->forceCreate([
        'user_id' => $user?->id,
        'action' => $action,
        'entity' => $entity,
        'entity_id' => $entityId,
        'properties' => $properties,
        'created_at' => $at,
        'updated_at' => $at,
    ]);
}

it('zeigt die letzten Aktivitäten verständlich auf Deutsch ohne Programmiercode', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true, 'name' => 'Anna Admin']);
    $group = CustomerGroup::query()->create(['name' => 'Gold', 'slug' => 'gold', 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Duftwerk GmbH']);

    erp13Log('offer.pdf.generated', 'Offer', 4711, ['offer_number' => 'AL00239', 'template' => 'Mit Firmendaten & Logo'], $admin, '2026-12-16 10:05:00');
    erp13Log('offer.status.updated', 'Offer', 4712, ['offer_number' => 'AL00240', 'old_status' => 'offer', 'new_status' => 'in_progress'], $admin, '2026-12-16 10:04:00');
    erp13Log('customers.profile_export', 'Customer', $customer->id, ['format' => 'pdf'], $admin, '2026-12-16 10:03:00');
    erp13Log('system.backup_created', null, null, ['type' => 'automatic', 'filename' => 'lager-automatic.sql.gz'], null, '2026-12-16 10:02:00');
    erp13Log('price.excel_updated', 'ProductPriceTier', 99, ['product_name' => 'Rosenöl', 'customer_group' => 'Gold'], $admin, '2026-12-16 10:01:00');
    erp13Log('unbekannt.neue_aktion', 'SomeModel', 5, [], $admin, '2026-12-16 10:00:00');

    $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)
        ->toContain('Angebots-PDF erstellt')
        ->toContain('Angebot AL00239')
        ->toContain('Status geändert: Angebot → In Bearbeitung')
        ->toContain('Kundenauszug exportiert')
        ->toContain('Kunde '.$customer->customer_number.' · Duftwerk GmbH')
        ->toContain('Automatische Datensicherung erstellt')
        ->toContain('Preis per Excel geändert')
        ->toContain('Produkt Rosenöl · Gold')
        ->toContain('Systemaktion')
        ->toContain('Anna Admin')
        ->not->toContain('offer.pdf.generated')
        ->not->toContain('offer.status.updated')
        ->not->toContain('customers.profile_export')
        ->not->toContain('system.backup_created')
        ->not->toContain('price.excel_updated')
        ->not->toContain('unbekannt.neue_aktion')
        ->not->toContain('ProductPriceTier')
        ->not->toContain('SomeModel')
        ->not->toContain('#4711');
});

it('hat für jede im Code protokollierte Aktion eine deutsche Bezeichnung', function () {
    $actions = collect(\Illuminate\Support\Facades\File::allFiles(app_path()))
        ->filter(fn ($file) => $file->getExtension() === 'php')
        ->flatMap(function ($file) {
            preg_match_all("/ActivityLog::record\\(\\s*'([a-z0-9_.]+)'/", $file->getContents(), $matches);

            return $matches[1];
        })
        ->unique()
        ->values();

    expect($actions)->not->toBeEmpty();

    foreach ($actions as $action) {
        expect(\App\Support\ActivityLogPresenter::LABELS)->toHaveKey($action);
    }
});
