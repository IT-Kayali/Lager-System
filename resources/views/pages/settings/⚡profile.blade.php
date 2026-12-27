<?php

use App\Concerns\ProfileValidationRules;
/* @chisel-email-verification */
use Illuminate\Contracts\Auth\MustVerifyEmail;
/* @end-chisel-email-verification */
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.premium', ['title' => 'Mein Profil'])]
#[Title('Mein Profil')]
class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public ?string $email = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $this->email = filled($this->email)
            ? trim($this->email)
            : null;

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('erp-toast', type: 'success', title: 'Gespeichert', text: 'Dein Profil wurde gespeichert.');
    }

    /* @chisel-email-verification */
    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    /* @end-chisel-email-verification */
}; ?>

<div class="stack one">
    <x-section title="Name und E-Mail">
        <form wire:submit="updateProfileInformation" class="pad stack">
            <div class="fg">
                <x-field label="Name" for="name" name="name" required>
                    <input id="name" wire:model="name" class="in" type="text" autocomplete="name" required>
                </x-field>
                <x-field label="Benutzername" for="username" hint="Kann nur ein Administrator ändern.">
                    <input id="username" class="in" value="{{ auth()->user()->username }}" readonly>
                </x-field>
                <x-field label="E-Mail (optional)" for="email" name="email" full>
                    <input id="email" wire:model="email" class="in" type="email" autocomplete="email">
                </x-field>
            </div>

            {{-- @chisel-email-verification --}}
            @if ($this->hasUnverifiedEmail)
                <div class="note w"><i class="bi bi-envelope" aria-hidden="true"></i><span>
                    @if (session('status') === 'verification-link-sent')
                        Ein neuer Bestätigungslink wurde gesendet.
                    @else
                        Deine E-Mail-Adresse ist noch nicht bestätigt.
                        <button type="button" class="btn plain" wire:click.prevent="resendVerificationNotification">Bestätigung erneut senden</button>
                    @endif
                </span></div>
            @endif
            {{-- @end-chisel-email-verification --}}

            <div class="fact"><button type="submit" class="btn pri" data-test="update-profile-button"><i class="bi bi-check-lg" aria-hidden="true"></i>Speichern</button></div>
        </form>
    </x-section>
</div>
