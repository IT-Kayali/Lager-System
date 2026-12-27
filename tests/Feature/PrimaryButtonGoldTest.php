<?php

use App\Models\ApplicationSetting;
use App\Models\User;

function primaryButtonGoldMigration(): object
{
    return require database_path('migrations/2026_12_27_200000_set_primary_buttons_to_logo_gold.php');
}

it('uses the logo gold for primary buttons by default', function () {
    expect(ApplicationSetting::buttonThemeDefaults())
        ->toMatchArray(['primary_button_background' => '#D4B65C', 'primary_button_text' => '#1F1804']);
});

it('switches the previous yellow to the logo gold and can restore it', function () {
    ApplicationSetting::putValue('primary_button_background', '#F1E0A7', 'color');
    ApplicationSetting::putValue('primary_button_text', '#171716', 'color');
    ApplicationSetting::putValue('secondary_button_background', '#111111', 'color');

    primaryButtonGoldMigration()->up();

    expect(ApplicationSetting::buttonTheme())->toMatchArray([
        'primary_button_background' => '#D4B65C',
        'primary_button_text' => '#1F1804',
        'secondary_button_background' => '#111111',
    ]);

    $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]))
        ->get(route('application.theme.css'))
        ->assertOk()
        ->assertSee('--premium-primary-button-bg:#D4B65C', false);

    primaryButtonGoldMigration()->down();

    expect(ApplicationSetting::buttonTheme())->toMatchArray([
        'primary_button_background' => '#F1E0A7',
        'primary_button_text' => '#171716',
    ]);
});

it('keeps a color the admin has chosen', function () {
    ApplicationSetting::putValue('primary_button_background', '#123456', 'color');
    ApplicationSetting::putValue('primary_button_text', '#FEDCBA', 'color');

    primaryButtonGoldMigration()->up();
    primaryButtonGoldMigration()->down();

    expect(ApplicationSetting::buttonTheme())->toMatchArray([
        'primary_button_background' => '#123456',
        'primary_button_text' => '#FEDCBA',
    ]);
});
