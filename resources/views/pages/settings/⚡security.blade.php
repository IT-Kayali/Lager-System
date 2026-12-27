<?php

use App\Concerns\PasswordValidationRules;
use App\Services\UserSessionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
/* @chisel-passkeys */
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
/* @end-chisel-passkeys */
/* @chisel-2fa */
use Livewire\Attributes\On;
/* @end-chisel-2fa */

new
#[Layout('components.layouts.premium', [
    'title' => 'Mein Konto & Sicherheit',
    'heading' => 'Mein Konto',
])]
#[Title('Mein Konto & Sicherheit')]
class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /* @chisel-2fa */
    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;
    /* @end-chisel-2fa */

    /* @chisel-passkeys */
    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';
    /* @end-chisel-passkeys */

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        /* @chisel-2fa */
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
        /* @end-chisel-2fa */

        /* @chisel-passkeys */
        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
        /* @end-chisel-passkeys */
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(UserSessionService $userSessions): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        $user = Auth::user();

        $user->update([
            'password' => $validated['password'],
        ]);

        $userSessions->revoke($user);

        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->redirect(route('login'), navigate: true);
    }

    /* @chisel-passkeys */
    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }
    /* @end-chisel-passkeys */

    /* @chisel-2fa */
    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }
    /* @end-chisel-2fa */
}; ?>

<div class="stack one">
    @php($design = auth()->user()->designTheme())
    <x-section title="Darstellung">
        <div class="row wr">
            <span class="g">Design<small>Gilt nur für dein Konto, Standard ist Dunkel</small></span>
            <div class="seg" role="group" aria-label="Design" wire:ignore>
                <button type="button" data-theme-set="dark" aria-pressed="{{ $design === 'dark' ? 'true' : 'false' }}">Dunkel</button>
                <button type="button" data-theme-set="light" aria-pressed="{{ $design === 'light' ? 'true' : 'false' }}">Hell</button>
            </div>
        </div>
    </x-section>

    <x-section title="Passwort ändern" sub="Danach werden alle Sitzungen beendet und du meldest dich neu an.">
        <form wire:submit="updatePassword" class="pad stack">
            @php($passwordRules = \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString())
            <div class="fg">
                <x-field label="Aktuelles Passwort" for="current_password" name="current_password" full required>
                    <input id="current_password" wire:model="current_password" class="in" type="password" autocomplete="current-password" required>
                </x-field>
                <x-field label="Neues Passwort" for="password" name="password" required>
                    <input id="password" wire:model="password" class="in" type="password" autocomplete="new-password" passwordrules="{{ $passwordRules }}" required>
                </x-field>
                <x-field label="Neues Passwort wiederholen" for="password_confirmation" name="password_confirmation" required>
                    <input id="password_confirmation" wire:model="password_confirmation" class="in" type="password" autocomplete="new-password" passwordrules="{{ $passwordRules }}" required>
                </x-field>
            </div>
            <div class="fact">
                <button type="submit" class="btn pri" data-test="update-password-button" wire:loading.attr="disabled" wire:target="updatePassword"><i class="bi bi-check-lg" aria-hidden="true"></i>Passwort ändern</button>
            </div>
        </form>
    </x-section>

    @if (! $canManageTwoFactor || ! $canManagePasskeys)
        <x-section title="Weitere Anmeldearten">
            @foreach (array_filter(['Zwei-Faktor-Anmeldung' => ! $canManageTwoFactor, 'Passkeys' => ! $canManagePasskeys]) as $method => $missing)
                <div class="row"><span class="g">{{ $method }}<small>Noch nicht aktiv, für später vorgesehen</small></span><x-status tone="mute">Später</x-status></div>
            @endforeach
        </x-section>
    @endif

    {{-- @chisel-2fa --}}
    @if ($canManageTwoFactor)
        <x-section title="Zwei-Faktor-Authentifizierung" sub="Verwalte die Zwei-Faktor-Authentifizierung für dein persönliches Konto.">

            @if ($twoFactorEnabled)
                <div class="pad stack">
                    <p>2FA ist für dieses Konto aktiviert.</p>

                    <button type="button" class="btn bad" wire:click="disable">
                        <i class="bi bi-shield-x"></i>
                        2FA deaktivieren
                    </button>

                    <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                </div>
            @else
                <div class="pad stack">
                    <p>
                        Nach der Aktivierung wird beim Login zusätzlich ein zeitbasierter Sicherheitscode
                        aus einer TOTP-kompatiblen App benötigt.
                    </p>

                    <flux:modal.trigger name="two-factor-setup-modal">
                        <button
                            type="button"
                            class="btn pri"
                            wire:click="$dispatch('start-two-factor-setup')"
                        >
                            <i class="bi bi-shield-plus"></i>
                            2FA aktivieren
                        </button>
                    </flux:modal.trigger>

                    <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                </div>
            @endif
        </x-section>
    @endif
    {{-- @end-chisel-2fa --}}

    {{-- @chisel-passkeys --}}
    @if ($canManagePasskeys)
        <x-section title="Passkeys" sub="Verwalte vorhandene Passkeys für dein Konto.">

            <div class="pad stack">
                @forelse ($passkeys as $passkey)
                    <div class="row">
                        <div>
                            <strong>{{ $passkey['name'] }}</strong>
                            <small>
                                Hinzugefügt {{ $passkey['created_at_diff'] }}
                                @if ($passkey['last_used_at_diff'])
                                    · zuletzt verwendet {{ $passkey['last_used_at_diff'] }}
                                @endif
                            </small>
                        </div>

                        <button
                            type="button"
                            class="btn ic plain bad"
                            wire:click="confirmDelete({{ $passkey['id'] }})"
                            aria-label="Passkey entfernen"
                        >
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                @empty
                    <div class="empty">Noch keine Passkeys vorhanden.</div>
                @endforelse

                <x-passkey-registration />
            </div>
        </x-section>

        <flux:modal
            name="delete-passkey-modal"
            class="max-w-md md:min-w-md"
            @close="closeDeleteModal"
            wire:model="showDeleteModal"
        >
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg">Passkey entfernen</flux:heading>
                    <flux:text>
                        Soll der Passkey „{{ $deletingPasskeyName }}“ wirklich entfernt werden?
                    </flux:text>
                </div>

                <div class="flex gap-3 justify-end">
                    <flux:button variant="outline" wire:click="closeDeleteModal">
                        Abbrechen
                    </flux:button>
                    <flux:button variant="danger" wire:click="deletePasskey">
                        Entfernen
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
    {{-- @end-chisel-passkeys --}}
</div>
