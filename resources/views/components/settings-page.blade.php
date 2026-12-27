{{-- Unterseite der Einstellungen; sichtbar, sobald die Adresse auf #id zeigt (ohne JavaScript). --}}
@props(['id', 'title', 'sub' => null, 'actions' => null])
<section class="unter" id="{{ $id }}" aria-labelledby="{{ $id }}-titel">
    <a class="back" href="#uebersicht"><i class="bi bi-arrow-left" aria-hidden="true"></i>Einstellungen</a>
    <div class="head">
        <span class="ti t-settings"><i class="bi bi-gear" aria-hidden="true"></i></span>
        <div class="ht"><h1 id="{{ $id }}-titel">{{ $title }}</h1>@if ($sub)<small>{{ $sub }}</small>@endif</div>
        {{ $actions }}
    </div>
    {{ $slot }}
</section>
