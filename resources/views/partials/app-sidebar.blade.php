@include('partials.browser-branding-runtime')

@php
    $user = auth()->user();
    $navigation = \App\Support\Navigation::for($user);
    $mainItems = $navigation->where('group', '!=', 'footer');
    $footerItems = $navigation->where('group', 'footer');
    $warningCount = $navigation->contains('key', 'warnings') ? \App\Support\Navigation::warningCount() : 0;
    $navGroup = '';
@endphp

<aside class="side" data-theme="dark" aria-label="Hauptnavigation">
    <div class="bh">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="Zur Startseite"><x-logo /></a>
        <x-theme-button />
    </div>

    <nav class="nav" aria-label="Menü">
        @foreach ($mainItems as $item)
            @if ($item['group'] !== $navGroup)
                <h3>{{ $navGroup = $item['group'] }}</h3>
            @endif
            <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif><span class="ti t-{{ $item['key'] }}"><i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i></span><span>{{ $item['label'] }}</span>@if ($item['key'] === 'warnings' && $warningCount > 0)<em>{{ $warningCount }}</em>@endif</a>
        @endforeach
    </nav>

    <div class="foot">
        @foreach ($footerItems as $item)
            <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif><span class="ti t-{{ $item['key'] }}"><i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i></span><span>{{ $item['label'] }}</span></a>
        @endforeach
        <div class="me">
            <span class="av" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <div class="trunc" title="{{ $user->name }}">{{ $user->name }}<small>{{ $user->roleLabel() }}</small></div>
            @if ($user->isWarehouse())
                <span data-bell-slot="side">@include('partials.warehouse-bell')</span>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn ic plain" type="submit" aria-label="Abmelden" title="Abmelden"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></button>
            </form>
        </div>
    </div>
</aside>

@if ($user->isWarehouse())
    <script src="{{ \App\Support\AssetVersion::url(asset('js/warehouse-alerts.js')) }}" defer></script>
    <script src="{{ \App\Support\AssetVersion::url(asset('js/warehouse-notifications-runtime.js')) }}" defer></script>
@endif
