<?php

use App\Models\DocumentTemplate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** PDF-Vorlagen: eine Vorlage je Ansicht; Bilder lassen sich im selben Formular entfernen. */
beforeEach(function () {
    Storage::fake('public');
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $this->template = DocumentTemplate::query()->updateOrCreate(
        ['key' => DocumentTemplate::WITH_COMPANY],
        ['name' => 'Mit Firmendaten', 'company_name' => 'Vorlagentest GmbH'],
    );
});

it('speichert eine Vorlage und öffnet danach wieder dieselbe Vorlage', function () {
    $this->actingAs($this->manager)
        ->put(route('document-templates.update', $this->template), ['name' => 'Mit Firmendaten', 'company_name' => 'Neu GmbH'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('document-templates.index', ['vorlage' => $this->template->id]));

    $this->get(route('document-templates.index', ['vorlage' => $this->template->id]))
        ->assertOk()
        ->assertSee('value="Neu GmbH"', false)
        ->assertSee(route('document-templates.update', $this->template), false);
});

it('entfernt ein hochgeladenes Logo über das Formular der Vorlage', function () {
    $path = UploadedFile::fake()->image('logo.png', 200, 80)->store('document-templates', 'public');
    $this->template->update(['logo_path' => $path]);

    $html = $this->actingAs($this->manager)
        ->get(route('document-templates.index', ['vorlage' => $this->template->id]))
        ->assertOk()->getContent();
    $form = substr($html, strpos($html, route('document-templates.update', $this->template)));
    expect(substr($form, 0, strpos($form, '</form>')))->toContain('name="remove_logo"');

    $this->put(route('document-templates.update', $this->template), ['name' => 'Mit Firmendaten', 'remove_logo' => '1'])
        ->assertSessionHasNoErrors();

    expect($this->template->fresh()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

it('verweigert Verkauf, Lager und CRM die PDF-Vorlagen', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));

    $this->put(route('document-templates.update', $this->template), ['name' => 'Fremd'])->assertForbidden();
    expect($this->template->fresh()->name)->toBe('Mit Firmendaten');
})->with([User::ROLE_SALES, User::ROLE_WAREHOUSE, User::ROLE_CRM]);
