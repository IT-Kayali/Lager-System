@props(['heading' => 'Anmeldung', 'hideHeading' => false])
{{-- Anmeldung, Passwort vergessen, neues Passwort: immer dunkel, nur Logo und Formular, kein Hinweis auf das System. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1a1a1c">
    <title>{{ $heading }}</title>
    @if ($faviconPath = \App\Models\ApplicationSetting::siteFaviconPath())
        <link rel="icon" href="{{ route('site.favicon', [], false) }}?v={{ md5($faviconPath) }}" sizes="any">
    @else
        <link rel="icon" href="/favicon.ico" sizes="any">
    @endif

    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url(asset('css/erp.css')) }}">
</head>
<body class="zu">
    <main class="login" data-theme="dark">
        <div class="lbox">
            <x-logo size="big" />
            <h1 @class(['vh' => $hideHeading])>{{ $heading }}</h1>
            @if (session('status'))
                <p class="note" role="status">{{ session('status') }}</p>
            @endif
            {{ $slot }}
        </div>
    </main>
</body>
</html>
