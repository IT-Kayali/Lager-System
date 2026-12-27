@props(['entries' => []])
{{-- Angebotsverlauf: automatische Protokolleinträge, keine Benachrichtigungen. --}}
@php
    $historyTones = ['success' => 'ok', 'danger' => 'bad', 'warehouse' => 'info', 'sales' => 'warn', 'neutral' => 'mute'];
@endphp
<x-section id="offer-history" title="Verlauf" class="offer-history">
    @if (count($entries) === 0)
        <div class="empty">Noch keine Einträge vorhanden.</div>
    @else
        <ol class="vl">
            @foreach ($entries as $entry)
                <li class="t-{{ $historyTones[$entry['tone']] ?? 'mute' }}">
                    <b>{{ $entry['title'] }}</b>
                    <small>{{ $entry['user'] }}@if ($entry['role']) ({{ $entry['role'] }})@endif, {{ $entry['time']?->format('d.m.Y, H:i') }} Uhr</small>
                    @if (! empty($entry['details']))
                        <ul>
                            @foreach ($entry['details'] as $detail)
                                <li>{{ $detail }}</li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</x-section>
