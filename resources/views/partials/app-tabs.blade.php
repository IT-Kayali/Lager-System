{{-- Handy und Tablet hoch: Leiste unten und Blatt „Mehr“ mit allen Bereichen. --}}
@php
    $user = auth()->user();
    $navigation = \App\Support\Navigation::for($user);
    $tabItems = \App\Support\Navigation::tabs($user, $navigation);
@endphp
<nav class="tabs" data-theme="dark" aria-label="Schnellnavigation">
    @foreach ($tabItems as $item)
        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif><i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i><span class="trunc">{{ $item['short'] }}</span></a>
    @endforeach
    <button type="button" data-dialog-open="mehr" aria-haspopup="dialog" @if (! $tabItems->contains('active', true)) aria-current="true" @endif><i class="bi bi-list" aria-hidden="true"></i>Mehr</button>
</nav>

<dialog id="mehr" class="sheet" data-theme="dark" aria-label="Alle Bereiche">
    <div class="sh"><x-logo /><button type="button" class="btn ic plain" data-dialog-close="mehr" aria-label="Schließen"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>
    <div class="tiles">
        @foreach ($navigation as $item)
            <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif><span class="ti t-{{ $item['key'] }}"><i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i></span><span>{{ $item['label'] }}</span></a>
        @endforeach
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="btn w1" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Abmelden</button>
    </form>
</dialog>
