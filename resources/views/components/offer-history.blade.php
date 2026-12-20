@props(['entries' => []])
{{-- Angebotsverlauf: automatische Protokolleinträge, keine Benachrichtigungen. --}}
<section class="premium-card offer-history" id="offer-history">
    <div class="offer-history-head">
        <div class="offer-history-title">
            <span class="offer-history-icon"><i class="bi bi-clock-history"></i></span>
            <div><h3>Verlauf</h3><div class="premium-muted">Automatisch protokolliert · jede Änderung mit Benutzer, Datum und Uhrzeit</div></div>
        </div>
        <span class="premium-badge">{{ count($entries) }}</span>
    </div>

    @if (count($entries) === 0)
        <div class="offer-history-empty">Noch keine Einträge vorhanden.</div>
    @else
        <ol class="offer-history-list">
            @foreach ($entries as $entry)
                <li class="offer-history-item tone-{{ $entry['tone'] }}">
                    <span class="offer-history-dot"><i class="bi {{ $entry['icon'] }}"></i></span>
                    <div class="offer-history-body">
                        <div class="offer-history-line">
                            <strong>{{ $entry['title'] }}</strong>
                            <span class="offer-history-time">{{ $entry['time']?->format('d.m.Y') }} · {{ $entry['time']?->format('H:i') }} Uhr</span>
                        </div>
                        <div class="offer-history-user"><i class="bi bi-person"></i> {{ $entry['user'] }}@if ($entry['role']) <span class="offer-history-role">{{ $entry['role'] }}</span>@endif</div>
                        @if (! empty($entry['details']))
                            <ul class="offer-history-details">
                                @foreach ($entry['details'] as $detail)
                                    <li>{{ $detail }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</section>
