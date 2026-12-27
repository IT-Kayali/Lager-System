@php($passwordRules = \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString())
<x-layouts.login heading="Neues Passwort">
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ request()->route('token') }}">
        <input class="in" name="email" type="email" value="{{ old('email', request('email')) }}" placeholder="E-Mail" aria-label="E-Mail" autocomplete="email" required>
        @error('email')
            <p class="er" role="alert">{{ $message }}</p>
        @enderror
        <input class="in" name="password" type="password" placeholder="Neues Passwort" aria-label="Neues Passwort" autocomplete="new-password" passwordrules="{{ $passwordRules }}" required autofocus>
        @error('password')
            <p class="er" role="alert">{{ $message }}</p>
        @enderror
        <input class="in" name="password_confirmation" type="password" placeholder="Passwort wiederholen" aria-label="Passwort wiederholen" autocomplete="new-password" passwordrules="{{ $passwordRules }}" required>
        <button type="submit" class="btn pri" data-test="reset-password-button">Passwort speichern</button>
    </form>
</x-layouts.login>
