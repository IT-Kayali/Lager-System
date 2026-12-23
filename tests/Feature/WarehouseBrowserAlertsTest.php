<?php

use App\Models\User;

/**
 * Lager-Glocke: Browser-Hinweise mit Ton (nur bei geöffneter Seite).
 * Nur Lager-Benutzer erhalten Schalter und Service Worker; der Ton wird per Web Audio erzeugt.
 */
it('zeigt Lager-Benutzern den Ton-Schalter mit Service Worker', function () {
    $warehouse = User::factory()->create(['role' => User::ROLE_WAREHOUSE, 'is_active' => true]);

    $html = $this->actingAs($warehouse)->get(route('warehouse.offers.index'))->assertOk()->getContent();

    expect($html)->toContain('id="warehouse-alert-toggle"')
        ->toContain('data-service-worker="'.asset('sw.js').'"')
        ->toContain(asset('js/warehouse-alerts.js'))
        ->toContain(asset('js/warehouse-notifications-runtime.js'));
});

it('zeigt anderen Rollen keinen Ton-Schalter', function () {
    $manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);

    $html = $this->actingAs($manager)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('warehouse-alert-toggle')
        ->not->toContain('warehouse-alerts.js');
});

it('liefert Service Worker und Hilfsskript als statische Dateien', function () {
    expect((string) file_get_contents(public_path('sw.js')))->toContain("addEventListener('notificationclick'")
        ->not->toContain("addEventListener('fetch'")
        ->and(file_exists(public_path('js/warehouse-alerts.js')))->toBeTrue();
});
