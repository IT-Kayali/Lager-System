@csrf
@php
    $isSelf = $user->exists && $user->id === auth()->id();
    $activeValue = (string) old('is_active', ($user->is_active ?? true) ? '1' : '0');
@endphp

<div class="one stack">
    <x-section title="Benutzerdaten">
        <div class="pad fg">
            <x-field label="Name" for="name" name="name" required>
                <input id="name" name="name" class="in" value="{{ old('name', $user->name) }}" autocomplete="name" required>
            </x-field>
            <x-field label="Benutzername" for="username" name="username" hint="Buchstaben, Zahlen, Punkt, Bindestrich und Unterstrich." required>
                <input id="username" name="username" class="in" value="{{ old('username', $user->username) }}" placeholder="z. B. lager" minlength="2" maxlength="40" autocomplete="off" autocapitalize="none" spellcheck="false" required>
            </x-field>
            <x-field label="E-Mail (optional)" for="email" name="email" hint="Ohne E-Mail setzt ein Administrator das Passwort zurück." full>
                <input id="email" name="email" type="email" class="in" value="{{ old('email', $user->email) }}" autocomplete="email">
            </x-field>
        </div>
    </x-section>

    <x-section title="Rolle und Zugang">
        <div class="pad fg">
            <x-field label="Rolle" for="role" name="role" required>
                <select id="role" name="role" class="in no-tomselect" required>
                    @foreach ($roles as $value => $label)
                        <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Kontostatus" for="is_active" name="is_active" :hint="$isSelf ? 'Der eigene Benutzer kann nicht deaktiviert werden.' : 'Deaktivierte Benutzer können sich nicht anmelden.'" required>
                @if ($isSelf)
                    <input type="hidden" name="is_active" value="1">
                    <select id="is_active" class="in no-tomselect" disabled><option value="1" selected>Aktiv</option></select>
                @else
                    <select id="is_active" name="is_active" class="in no-tomselect" required>
                        <option value="1" @selected($activeValue === '1')>Aktiv</option>
                        <option value="0" @selected($activeValue === '0')>Deaktiviert</option>
                    </select>
                @endif
            </x-field>
        </div>
    </x-section>

    <x-section :title="$user->exists ? 'Passwort zurücksetzen' : 'Passwort festlegen'" :sub="$user->exists ? 'Nur ausfüllen, wenn das Passwort geändert werden soll.' : null">
        <div class="pad fg">
            <x-field :label="$user->exists ? 'Neues Passwort' : 'Passwort'" for="password" name="password" :required="! $user->exists">
                <input id="password" name="password" type="password" class="in" autocomplete="new-password" @required(! $user->exists)>
            </x-field>
            <x-field label="Passwort wiederholen" for="password_confirmation" name="password_confirmation" :required="! $user->exists">
                <input id="password_confirmation" name="password_confirmation" type="password" class="in" autocomplete="new-password" @required(! $user->exists)>
            </x-field>
        </div>
    </x-section>

    @if ($user->exists)
        <div class="note"><i class="bi bi-shield-check" aria-hidden="true"></i><span>Werden Benutzername, E-Mail, Status, Rolle oder Passwort geändert, muss sich dieser Benutzer neu anmelden.</span></div>
    @endif
</div>
<x-save-bar :cancel="$user->exists ? route('security.users.show', $user) : route('security.index')" :label="$user->exists ? 'Änderungen speichern' : 'Benutzer erstellen'" />
