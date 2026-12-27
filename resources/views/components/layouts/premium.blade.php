@props(['title' => null, 'subtitle' => null, 'back' => null, 'backLabel' => null, 'heading' => null, 'bare' => false])
@php
    $layoutUser = auth()->user();
    $layoutTheme = $layoutUser?->designTheme() ?? 'dark';
    $layoutArea = \App\Support\Navigation::current($layoutUser);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $layoutTheme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $layoutTheme === 'light' ? '#232326' : '#1a1a1c' }}">
    <title>{{ $title ?? 'Lagerverwaltung' }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url(asset('css/csp/dynamic-attributes.css')) }}">
    <link rel="stylesheet" href="{{ \App\Support\AssetVersion::url(asset('css/erp.css')) }}">
    <link rel="stylesheet" href="{{ route('application.theme.css') }}">
    <link rel="stylesheet" href="{{ route('erp.colors.css') }}">

    {{ $head ?? '' }}
</head>
<body>
    <div class="app">
        @include('partials.app-sidebar')

        <main class="main">
            <div class="mtop" data-theme="dark">
                <a href="{{ route('dashboard') }}" aria-label="Zur Startseite"><x-logo /></a>
                <span class="mr"><span data-bell-slot="top"></span><x-theme-button /></span>
            </div>

            @if ($back)
                <a class="back" href="{{ $back }}"><i class="bi bi-arrow-left" aria-hidden="true"></i>{{ $backLabel ?? 'Zurück' }}</a>
            @endif

            <div class="head">
                @if ($layoutArea)
                    <span class="ti t-{{ $layoutArea['key'] }}"><i class="bi bi-{{ $layoutArea['icon'] }}" aria-hidden="true"></i></span>
                @endif
                <div class="ht"><h1>{{ $heading ?? $title ?? 'Dashboard' }}</h1>@if (filled($subtitle))<small>{{ $subtitle }}</small>@endif</div>
                {{ $actions ?? '' }}
            </div>

            {{ $slot }}
        </main>
    </div>

    @include('partials.app-tabs')

    @livewireScripts

@php
    $premiumToastMessages = [];

    if (session('success')) {
        $premiumToastMessages[] = [
            'type' => 'success',
            'title' => 'Erfolgreich',
            'message' => session('success'),
        ];
    }

    if (session('status')) {
        $premiumToastMessages[] = [
            'type' => 'success',
            'title' => 'Hinweis',
            'message' => session('status'),
        ];
    }

    if (session('error')) {
        $premiumToastMessages[] = [
            'type' => 'error',
            'title' => 'Fehler',
            'message' => session('error'),
        ];
    }

    if (isset($errors) && $errors->any()) {
        foreach ($errors->all() as $error) {
            $premiumToastMessages[] = [
                'type' => 'error',
                'title' => 'Bitte prüfen',
                'message' => $error,
            ];
        }
    }
@endphp

    <div id="premium-toast-stack" class="premium-toast-stack" aria-live="polite" aria-atomic="false"></div>
    <div id="premium-layout-runtime-config" hidden data-server-toasts="{{ json_encode($premiumToastMessages ?? []) }}"></div>

    <script src="{{ \App\Support\AssetVersion::url(asset('js/erp.js')) }}" defer></script>
    <script src="{{ \App\Support\AssetVersion::url(asset('js/premium-layout-runtime.js')) }}" defer></script>
</body>
</html>
