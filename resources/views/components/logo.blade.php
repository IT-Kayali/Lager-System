{{-- Ohne hochgeladenes Logo zeigt die Anmeldung (size="big") nur ein neutrales Zeichen, nicht den Systemnamen. --}}
@props(['size' => ''])
@php($logoPath = \App\Models\ApplicationSetting::loginLogoPath())
@if ($logoPath)
    <img {{ $attributes->class(['logo', $size]) }} src="{{ route('login.logo', [], false) }}?v={{ substr(md5($logoPath), 0, 8) }}" alt="Logo">
@else
    <span {{ $attributes->class(['logo-t', $size]) }}><i class="bi bi-box-seam" aria-hidden="true"></i>@if ($size !== 'big'){{ \App\Models\ApplicationSetting::siteName() }}@endif</span>
@endif
