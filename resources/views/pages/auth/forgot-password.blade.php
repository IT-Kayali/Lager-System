<x-layouts.login heading="Passwort vergessen">
    <p>Wir senden dir einen Link zum Zurücksetzen. Konten ohne E-Mail-Adresse setzt ein Administrator zurück.</p>
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <input class="in" id="email" name="email" type="email" value="{{ old('email') }}" placeholder="E-Mail" aria-label="E-Mail" autocomplete="email" required autofocus @error('email') aria-invalid="true" aria-describedby="email-er" @enderror>
        @error('email')
            <p class="er" id="email-er" role="alert">{{ $message }}</p>
        @enderror
        <button type="submit" class="btn pri" data-test="email-password-reset-link-button">Link senden</button>
        <a class="btn plain" href="{{ route('login') }}">Zurück zur Anmeldung</a>
    </form>
</x-layouts.login>
