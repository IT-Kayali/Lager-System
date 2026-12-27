@props(['active' => false, 'action' => null, 'title' => 'Noch keine Einträge'])
<div class="empty">
    @if ($active)
        <b>Keine Treffer</b><br>Suche oder Filter anpassen.
        @if ($action)<br><a class="btn mt" href="{{ $action }}?reset=1" data-live-link data-live-reset>Suche und Filter zurücksetzen</a>@endif
    @else
        <b>{{ $title }}</b>{{ $slot }}
    @endif
</div>
