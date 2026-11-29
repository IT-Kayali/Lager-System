<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('users can authenticate with their username without an email address', function () {
    $user = User::factory()->create([
        'username' => 'lager',
        'email' => null,
        'email_verified_at' => null,
    ]);

    $this->post(route('login.store'), [
        'email' => 'lager',
        'password' => 'password',
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('username login is case insensitive', function () {
    $user = User::factory()->create([
        'username' => 'verkauf',
    ]);

    $this->post(route('login.store'), [
        'email' => 'VERKAUF',
        'password' => 'password',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

test('existing email authentication remains available', function () {
    $user = User::factory()->create([
        'username' => 'manager',
        'email' => 'manager@example.com',
    ]);

    $this->post(route('login.store'), [
        'email' => 'manager@example.com',
        'password' => 'password',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

test('username authentication rejects incorrect passwords', function () {
    User::factory()->create([
        'username' => 'lager',
    ]);

    $this->post(route('login.store'), [
        'email' => 'lager',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('username authentication requires a password', function () {
    User::factory()->create([
        'username' => 'lager',
    ]);

    $this->post(route('login.store'), [
        'email' => 'lager',
    ])->assertSessionHasErrors('password');

    $this->assertGuest();
});

test('inactive accounts cannot authenticate with usernames', function () {
    User::factory()->create([
        'username' => 'lager',
        'is_active' => false,
    ]);

    $this->post(route('login.store'), [
        'email' => 'lager',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('remember me is disabled even for manipulated login requests', function () {
    $user = User::factory()->create([
        'username' => 'lager',
        'remember_token' => 'old-token',
    ]);

    $recaller = Auth::guard('web')->getRecallerName();

    $this->post(route('login.store'), [
        'email' => 'lager',
        'password' => 'password',
        'remember' => true,
    ])->assertSessionHasNoErrors()
        ->assertCookieMissing($recaller);

    $this->assertAuthenticatedAs($user);

    expect($user->fresh()->getRememberToken())->toBeNull();
});

test('username and email share the same login attempt limit', function () {
    User::factory()->create([
        'username' => 'lager',
        'email' => 'lager@example.com',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login.store'), [
            'email' => 'lager',
            'password' => 'incorrect',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), [
        'email' => 'lager@example.com',
        'password' => 'password',
    ])->assertStatus(429);

    $this->assertGuest();
});

test('administrators can create accounts without email addresses', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin)
        ->post(route('security.users.store'), [
            'name' => 'Lager Mitarbeiter',
            'username' => 'lager',
            'email' => null,
            'role' => User::ROLE_WAREHOUSE,
            'is_active' => true,
            'password' => 'Secure-Test!2026-Password',
            'password_confirmation' => 'Secure-Test!2026-Password',
        ])->assertSessionHasNoErrors()
        ->assertRedirect(route('security.index'));

    $user = User::where('username', 'lager')->firstOrFail();

    expect($user->email)->toBeNull()
        ->and($user->role)->toBe(User::ROLE_WAREHOUSE)
        ->and(Hash::check('Secure-Test!2026-Password', $user->password))->toBeTrue();
});

test('duplicate usernames are rejected regardless of case', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    User::factory()->create([
        'username' => 'lager',
    ]);

    $this->actingAs($admin)
        ->post(route('security.users.store'), [
            'name' => 'Another User',
            'username' => 'LAGER',
            'email' => null,
            'role' => User::ROLE_WAREHOUSE,
            'is_active' => true,
            'password' => 'Secure-Test!2026-Password',
            'password_confirmation' => 'Secure-Test!2026-Password',
        ])->assertSessionHasErrors('username');

    expect(User::where('username', 'lager')->count())->toBe(1);
});

test('administrators can change usernames without changing passwords', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $user = User::factory()->create([
        'username' => 'lager-alt',
    ]);

    $password = $user->password;

    $this->actingAs($admin)
        ->put(route('security.users.update', $user), [
            'name' => $user->name,
            'username' => 'lager-neu',
            'email' => null,
            'role' => $user->role,
            'is_active' => true,
        ])->assertSessionHasNoErrors()
        ->assertRedirect(route('security.index'));

    $user->refresh();

    expect($user->username)->toBe('lager-neu')
        ->and($user->email)->toBeNull()
        ->and($user->password)->toBe($password);
});

test('users without email addresses can access and update their profiles', function () {
    $user = User::factory()->create([
        'username' => 'lager',
        'email' => null,
        'email_verified_at' => null,
    ]);

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk();

    Livewire::test('pages::settings.profile')
        ->set('name', 'Updated User')
        ->set('email', null)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->fresh()->email)->toBeNull()
        ->and($user->fresh()->username)->toBe('lager')
        ->and($user->fresh()->name)->toBe('Updated User');
});

test('login screen supports both identifiers without remember me', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Benutzername oder E-Mail-Adresse')
        ->assertSee('autocomplete="username"', false)
        ->assertDontSee('name="remember"', false)
        ->assertDontSee('Angemeldet bleiben');
});
