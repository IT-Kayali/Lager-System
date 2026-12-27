<?php

use App\Models\User;

/** Alle Rollen sehen dieselbe Gestaltung; das Menü richtet sich nach den Rechten. */
it('zeigt jeder Rolle dieselbe Gestaltung', function (string $role, string $route) {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);

    $this->actingAs($user)->get(route($route))
        ->assertOk()
        ->assertSee('css/erp.css', false)
        ->assertSee('js/erp.js', false)
        ->assertSee('data-theme="dark"', false)
        ->assertDontSee('css/csp/premium-layout.css', false);
})->with([
    'Administrator' => [User::ROLE_ADMIN, 'dashboard'],
    'Manager' => [User::ROLE_MANAGER, 'dashboard'],
    'Verkauf' => [User::ROLE_SALES, 'offers.index'],
    'Lager' => [User::ROLE_WAREHOUSE, 'warehouse.offers.index'],
    'CRM' => [User::ROLE_CRM, 'customers.index'],
]);

it('zeigt CRM im Menü nur Kunden und das eigene Konto', function () {
    $crm = User::factory()->create(['role' => User::ROLE_CRM, 'is_active' => true]);

    $this->actingAs($crm)->get(route('customers.index'))
        ->assertOk()
        ->assertSee(route('customers.index'), false)
        ->assertDontSee(route('offers.index'), false)
        ->assertDontSee(route('statistics.index'), false)
        ->assertDontSee('href="'.route('settings.index').'"', false);
});

it('ordnet die Einstellungen in Unterseiten mit festen Sprungzielen', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $response = $this->actingAs($admin)->get(route('settings.index'))->assertOk();

    foreach (['customer-groups', 'price-tiers', 'login-appearance', 'button-appearance', 'system-backups', 'system-data-reset'] as $id) {
        $response->assertSee('id="'.$id.'"', false);
    }
});

it('zeigt auf der Anmeldung keine Hinweise auf das System', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<title>Anmeldung</title>', false)
        ->assertSee('data-theme="dark"', false)
        ->assertDontSee(App\Models\ApplicationSetting::siteName())
        ->assertDontSee('Lager')
        ->assertDontSee('ERP');
});
