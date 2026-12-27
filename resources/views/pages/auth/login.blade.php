<x-layouts.login heading="Anmeldung" :hideHeading="true">
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <input class="in" id="email" name="email" type="text" value="{{ old('email') }}" placeholder="Benutzername" aria-label="Benutzername oder E-Mail-Adresse" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus @error('email') aria-invalid="true" aria-describedby="email-er" @enderror>
        @error('email')
            <p class="er" id="email-er" role="alert">{{ $message }}</p>
        @enderror
        <input class="in" id="password" name="password" type="password" placeholder="Passwort" aria-label="Passwort" autocomplete="current-password" required @error('password') aria-invalid="true" aria-describedby="password-er" @enderror>
        @error('password')
            <p class="er" id="password-er" role="alert">{{ $message }}</p>
        @enderror
        <button type="submit" class="btn pri">Anmelden</button>
    </form>
</x-layouts.login>
