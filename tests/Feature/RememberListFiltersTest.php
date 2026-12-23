<?php

use App\Http\Middleware\RememberListFilters;
use App\Models\User;

/**
 * Listenfilter bleiben erhalten, solange der Benutzer im selben Bereich
 * bleibt (Liste → Angebot → zurück). Ein Wechsel in einen anderen Bereich,
 * „Zurücksetzen“ oder eine neue Browsersitzung verwerfen den Filter.
 */
beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
});

/** Filter setzen und das Sitzungs-Cookie für die folgenden Aufrufe übernehmen. */
function applyOfferFilter(object $test, array $filter = ['status' => 'in_progress']): void
{
    $response = $test->actingAs($test->manager)->get(route('offers.index', $filter))->assertOk();
    $context = $response->getCookie(RememberListFilters::COOKIE);

    expect($context)->not->toBeNull()
        ->and($context->getExpiresTime())->toBe(0);

    $test->withCookie(RememberListFilters::COOKIE, $context->getValue());
}

it('stellt den Filter beim Zurückkehren zur Liste wieder her', function () {
    applyOfferFilter($this);

    $this->get(route('offers.create'));

    $this->get(route('offers.index'))
        ->assertRedirect(route('offers.index', ['status' => 'in_progress']));
});

it('behält Suche, Seite und Status gemeinsam', function () {
    $filter = ['search' => 'AL001', 'status' => 'offer', 'page' => '2'];
    applyOfferFilter($this, $filter);

    $this->get(route('offers.index'))->assertRedirect(route('offers.index', $filter));
});

it('verwirft den Filter beim Wechsel in einen anderen Bereich', function () {
    applyOfferFilter($this);

    $this->get(route('customers.index'))->assertOk();

    $this->get(route('offers.index'))->assertOk();
});

it('verwirft den Filter mit Zurücksetzen', function () {
    applyOfferFilter($this);

    $this->get(route('offers.index', ['reset' => 1]))->assertRedirect(route('offers.index'));
    $this->get(route('offers.index'))->assertOk();
});

it('verwirft den Filter in einer neuen Browsersitzung ohne Sitzungs-Cookie', function () {
    applyOfferFilter($this);

    $this->withCookie(RememberListFilters::COOKIE, 'neue-browsersitzung');

    $this->get(route('offers.index'))->assertOk();
});

it('ignoriert AJAX-Anfragen innerhalb und außerhalb des Bereichs', function () {
    applyOfferFilter($this);

    $this->getJson(route('dashboard'));

    $this->get(route('offers.index'))
        ->assertRedirect(route('offers.index', ['status' => 'in_progress']));
});

it('erhält Meldungen über die Weiterleitung', function () {
    applyOfferFilter($this);

    // Meldung wie nach einem Speichern: im vorherigen Request geflasht.
    $this->withSession(['success' => 'Angebot gespeichert.', '_flash' => ['old' => ['success'], 'new' => []]])
        ->get(route('offers.index'))
        ->assertRedirect(route('offers.index', ['status' => 'in_progress']));

    expect(session('success'))->toBe('Angebot gespeichert.')
        // nach dem Altern beim Speichern: für den nächsten Aufruf vorgemerkt
        ->and(session('_flash.old'))->toContain('success');
});

it('zeigt den Zurücksetzen-Button mit reset-Parameter', function () {
    $this->actingAs($this->manager)->get(route('offers.index', ['status' => 'in_progress']))
        ->assertOk()
        ->assertSee(route('offers.index', ['reset' => 1]), false);
});

it('verwirft den Filter auch beim direkten Wechsel in eine andere Liste', function () {
    applyOfferFilter($this);

    $this->get(route('customers.index', ['search' => 'x']))->assertOk();
    $this->get(route('customers.index'))->assertRedirect(route('customers.index', ['search' => 'x']));

    $this->get(route('offers.index'))->assertOk();
});

it('merkt sich leere Filter nicht und leitet nicht auf sich selbst weiter', function () {
    applyOfferFilter($this);

    $this->get(route('offers.index', ['search' => '', 'status' => '']))->assertOk();

    $this->get(route('offers.index'))->assertOk();
});

it('verwirft den Filter nach 30 Minuten ohne Seitenaufruf', function () {
    applyOfferFilter($this);

    $this->travel(RememberListFilters::IDLE_MINUTES - 1)->minutes();
    $this->get(route('offers.index'))
        ->assertRedirect(route('offers.index', ['status' => 'in_progress']));

    $this->travel(RememberListFilters::IDLE_MINUTES + 1)->minutes();
    $this->get(route('offers.index'))->assertOk();
});
