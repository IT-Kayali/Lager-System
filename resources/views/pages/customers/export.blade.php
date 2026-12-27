@php
    use App\Support\CustomerProfileExport;
    use App\Support\Ui;

    $selectedSections = $options['sections'];
    $selectedStatuses = $options['statuses'];
@endphp

<x-layouts.premium title="Kundenauszug exportieren" :subtitle="collect([$customer->company_name, $customer->customer_number])->filter()->implode(', ')" :back="route('customers.show', $customer)" :back-label="$customer->company_name">
    @if ($errors->any())
        <div class="note w" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>@foreach ($errors->all() as $error)<span class="zl">{{ $error }}</span>@endforeach</span></div>
    @endif

    <form method="GET" action="{{ route('customers.export', $customer) }}">
        <input type="hidden" name="submitted" value="1">
        <div class="g2">
            <div class="stack">
                <x-section title="Inhalte">
                    <div class="pad"><div class="ccs">
                        @foreach (CustomerProfileExport::SECTIONS as $key => $label)
                            <label class="cc" for="section_{{ $key }}"><input class="chk" type="checkbox" id="section_{{ $key }}" name="sections[]" value="{{ $key }}" @checked(in_array($key, $selectedSections, true))><span>{{ $label }}</span></label>
                        @endforeach
                    </div></div>
                </x-section>

                <x-section title="Bestellungen eingrenzen">
                    <div class="pad stack">
                        <div role="group" aria-label="Bestellstatus"><span class="lb">Bestellstatus</span>
                            <div class="ccs">
                                @foreach ($statusLabels as $status => $label)
                                    <label class="cc" for="status_{{ $status }}"><input class="chk" type="checkbox" id="status_{{ $status }}" name="statuses[]" value="{{ $status }}" @checked(in_array($status, $selectedStatuses, true))><span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        <div class="fg">
                            <x-field label="Zeitraum von" for="from" name="from"><input id="from" name="from" type="date" class="in" value="{{ $options['from'] }}"></x-field>
                            <x-field label="Zeitraum bis" for="to" name="to"><input id="to" name="to" type="date" class="in" value="{{ $options['to'] }}"></x-field>
                        </div>
                        <p class="hint">Der Zeitraum gilt für Bestellungen (Bestelldatum) und Guthabenbuchungen. Leer bedeutet gesamter Zeitraum.</p>
                        <div class="fact"><button class="btn" type="submit"><i class="bi bi-eye" aria-hidden="true"></i>Vorschau anzeigen</button></div>
                    </div>
                </x-section>
            </div>

            <x-section title="Format">
                <div class="pad"><div class="ccs" role="radiogroup" aria-label="Format">
                    @foreach (CustomerProfileExport::FORMATS as $key => $label)
                        <label class="cc" for="format_{{ $key }}"><input class="chk" type="radio" id="format_{{ $key }}" name="format" value="{{ $key }}" @checked($options['format'] === $key)><span>{{ $label }}</span></label>
                    @endforeach
                </div></div>
            </x-section>
        </div>

        @if ($preview)
            <div class="stack mt" id="vorschau">
                <x-section title="Vorschau" :sub="$preview['sections'] === [] ? 'Es ist kein Inhalt ausgewählt.' : 'Zeitraum: '.app(CustomerProfileExport::class)->rangeLabel($preview).', Inhalte: '.collect($preview['sections'])->map(fn ($key) => CustomerProfileExport::SECTIONS[$key])->implode(', ')">
                    @if (in_array(CustomerProfileExport::SECTION_ORDERS, $preview['sections'], true))
                        @if ($preview['statuses'] === [])
                            <div class="pad"><div class="note w"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>Bitte mindestens einen Bestellstatus auswählen.</span></div></div>
                        @endif
                        <div class="units">
                            @foreach ($statusLabels as $status => $label)
                                @continue(! ($preview['status_counts'][$status] ?? 0))
                                <x-status :tone="in_array($status, $preview['statuses'], true) ? Ui::offerTone($status) : 'mute'">{{ $label }}: {{ $preview['status_counts'][$status] }}{{ in_array($status, $preview['statuses'], true) ? '' : ' (nicht im Export)' }}</x-status>
                            @endforeach
                        </div>
                        @if ($preview['orders']->isNotEmpty())
                            <div class="lgl">
                                <table>
                                    <thead><tr><th>Nummer</th><th>Status</th><th class="right md">Positionen</th><th class="right md">Netto</th><th class="right">Gesamt</th></tr></thead>
                                    <tbody>
                                        @foreach ($preview['orders'] as $order)
                                            <tr>
                                                <td><b class="num">{{ $order['number'] }}</b><small>{{ $order['date'] }}</small></td>
                                                <td><x-status :tone="Ui::offerTone($order['status'])">{{ $order['status_label'] }}</x-status></td>
                                                <td class="right num md">{{ count($order['items']) }}</td>
                                                <td class="right num md">{{ Ui::money($order['net']) }}</td>
                                                <td class="right num"><b>{{ Ui::money($order['total']) }}</b></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="empty">Keine Bestellungen für diese Auswahl.</div>
                        @endif
                        <div class="row"><span class="g v">{{ $preview['orders']->count() }} Bestellungen mit {{ $preview['order_totals']['items'] }} Positionen</span><span class="right num">Netto {{ Ui::money($preview['order_totals']['net']) }}, MwSt. {{ Ui::money($preview['order_totals']['vat']) }}, <b>Gesamt {{ Ui::money($preview['order_totals']['total']) }}</b></span></div>
                    @endif

                    @if ($preview['wallet'] !== null)
                        <div class="row"><span class="g"><b>Kundenguthaben</b><small>{{ $preview['wallet']['transactions']->count() }} Buchungen, Gutschriften {{ Ui::money($preview['wallet']['credits']) }}, Belastungen {{ Ui::money($preview['wallet']['debits']) }}</small></span><span class="right num">Saldo zu Beginn {{ Ui::money($preview['wallet']['opening']) }}<br>Saldo zum Ende {{ Ui::money($preview['wallet']['closing']) }}<br><b>Aktueller Saldo {{ Ui::money($preview['wallet']['current']) }}</b></span></div>
                    @endif
                </x-section>
            </div>
        @endif

        <div class="save"><a class="btn" href="{{ route('customers.show', $customer) }}">Abbrechen</a><button class="btn pri" type="submit" formaction="{{ route('customers.export.download', $customer) }}"><i class="bi bi-download" aria-hidden="true"></i>Export herunterladen</button></div>
    </form>
</x-layouts.premium>
