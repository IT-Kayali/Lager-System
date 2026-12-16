<x-layouts.premium title="Kundenauszug exportieren" subtitle="Kundendaten, Kundenguthaben und Bestellverlauf als PDF oder Excel exportieren.">
    @php
        $money = fn ($value) => \App\Support\GermanNumber::format($value).' €';
        $selectedSections = $options['sections'];
        $selectedStatuses = $options['statuses'];
    @endphp

    @if ($errors->any())
        <div class="premium-alert" data-csp-style="s-0b92fcc8">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div data-csp-style="s-d93a4dfe">
        <a href="{{ route('customers.show', $customer) }}" class="premium-btn">
            <i class="bi bi-arrow-left"></i>
            Zurück zum Kundenprofil
        </a>
    </div>

    <section class="premium-card">
        <h2 data-csp-style="s-3ab75854">{{ $customer->company_name }}</h2>
        <p class="premium-muted">
            {{ $customer->customer_number }}@if ($customer->contact_person) · {{ $customer->contact_person }}@endif
        </p>

        <form method="GET" action="{{ route('customers.export', $customer) }}">
            <input type="hidden" name="submitted" value="1">

            <div class="premium-form-grid">
                <div class="premium-form-field full">
                    <label>Inhalte</label>
                    <div data-csp-style="s-0bc4d184">
                        @foreach (\App\Support\CustomerProfileExport::SECTIONS as $key => $label)
                            <label for="section_{{ $key }}">
                                <input type="checkbox" id="section_{{ $key }}" name="sections[]" value="{{ $key }}" @checked(in_array($key, $selectedSections, true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="premium-form-field full">
                    <label>Bestellstatus (Mehrfachauswahl)</label>
                    <div data-csp-style="s-0bc4d184">
                        @foreach ($statusLabels as $status => $label)
                            <label for="status_{{ $status }}">
                                <input type="checkbox" id="status_{{ $status }}" name="statuses[]" value="{{ $status }}" @checked(in_array($status, $selectedStatuses, true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <div class="premium-muted">Gilt nur für den Bestellverlauf.</div>
                </div>

                <div class="premium-form-field">
                    <label for="from">Zeitraum von</label>
                    <input id="from" name="from" type="date" class="premium-input" value="{{ $options['from'] }}">
                </div>

                <div class="premium-form-field">
                    <label for="to">Zeitraum bis</label>
                    <input id="to" name="to" type="date" class="premium-input" value="{{ $options['to'] }}">
                </div>

                <div class="premium-form-field full">
                    <label>Format</label>
                    <div data-csp-style="s-0bc4d184">
                        @foreach (\App\Support\CustomerProfileExport::FORMATS as $key => $label)
                            <label for="format_{{ $key }}">
                                <input type="radio" id="format_{{ $key }}" name="format" value="{{ $key }}" @checked($options['format'] === $key)>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <div class="premium-muted">Der Zeitraum gilt für Bestellungen (Bestelldatum) und Guthabenbuchungen. Leer = gesamter Zeitraum.</div>
                </div>
            </div>

            <div data-csp-style="s-0bc4d184">
                <button class="premium-btn" type="submit">
                    <i class="bi bi-eye"></i>
                    Vorschau aktualisieren
                </button>

                <button class="premium-btn gold" type="submit" formaction="{{ route('customers.export.download', $customer) }}">
                    <i class="bi bi-download"></i>
                    Exportieren
                </button>
            </div>
        </form>
    </section>

    @if ($preview)
        <section class="premium-card" data-csp-style="s-e9f7b175">
            <h2 data-csp-style="s-bf72d880">Vorschau</h2>

            @if ($preview['sections'] === [])
                <p class="premium-muted">Es ist kein Inhalt ausgewählt.</p>
            @else
                <p class="premium-muted">
                    Zeitraum: {{ app(\App\Support\CustomerProfileExport::class)->rangeLabel($preview) }} ·
                    Inhalte: {{ collect($preview['sections'])->map(fn ($key) => \App\Support\CustomerProfileExport::SECTIONS[$key])->implode(', ') }}
                </p>
            @endif

            @if (in_array(\App\Support\CustomerProfileExport::SECTION_ORDERS, $preview['sections'], true))
                <h3>Bestellverlauf</h3>

                @if ($preview['statuses'] === [])
                    <div class="premium-alert" data-csp-style="s-0b92fcc8">Bitte mindestens einen Bestellstatus auswählen.</div>
                @endif

                <div class="premium-table-wrap">
                    <table class="premium-table">
                        <thead><tr><th>Status</th><th>Bestellungen im Zeitraum</th><th>Im Export</th></tr></thead>
                        <tbody>
                            @foreach ($statusLabels as $status => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>{{ $preview['status_counts'][$status] ?? 0 }}</td>
                                    <td>{{ in_array($status, $preview['statuses'], true) ? 'Ja' : 'Nein' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="premium-muted" data-csp-style="s-e9f7b175">
                    {{ $preview['orders']->count() }} Bestellungen mit {{ $preview['order_totals']['items'] }} Positionen ·
                    Netto {{ $money($preview['order_totals']['net']) }} ·
                    MwSt. {{ $money($preview['order_totals']['vat']) }} ·
                    Gesamt {{ $money($preview['order_totals']['total']) }}
                </p>

                <div class="premium-table-wrap">
                    <table class="premium-table premium-wide-table">
                        <thead><tr><th>Nummer</th><th>Datum</th><th>Status</th><th>Positionen</th><th>Netto</th><th>Gesamt</th></tr></thead>
                        <tbody>
                            @forelse ($preview['orders'] as $order)
                                <tr>
                                    <td><span class="premium-code">{{ $order['number'] }}</span></td>
                                    <td>{{ $order['date'] }}</td>
                                    <td><span class="premium-badge {{ $order['status'] }}">{{ $order['status_label'] }}</span></td>
                                    <td>{{ count($order['items']) }}</td>
                                    <td>{{ $money($order['net']) }}</td>
                                    <td>{{ $money($order['total']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6"><div class="premium-muted">Keine Bestellungen für diese Auswahl.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($preview['wallet'] !== null)
                <h3 data-csp-style="s-e9f7b175">Kundenguthaben</h3>
                <p class="premium-muted">
                    {{ $preview['wallet']['transactions']->count() }} Buchungen ·
                    Saldo zu Beginn {{ $money($preview['wallet']['opening']) }} ·
                    Gutschriften {{ $money($preview['wallet']['credits']) }} ·
                    Belastungen {{ $money($preview['wallet']['debits']) }} ·
                    Saldo zum Ende {{ $money($preview['wallet']['closing']) }} ·
                    Aktueller Saldo {{ $money($preview['wallet']['current']) }}
                </p>
            @endif
        </section>
    @endif
</x-layouts.premium>
