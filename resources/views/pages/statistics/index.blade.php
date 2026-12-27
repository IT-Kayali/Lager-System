@php
    use App\Support\GermanNumber;
    use App\Support\Ui;

    $summary = $dashboard['summary'];
    $sales = $dashboard['sales'];
    $productStats = $dashboard['products'];
    $customerStats = $dashboard['customers'];
    $stock = $dashboard['stock'];
    $charts = $dashboard['charts'];
    $context = $dashboard['context'];
    $branchStats = $dashboard['branches'] ?? null;

    $coverage = $summary['revenue_coverage'] ?? [
        'orders_total' => (int) ($summary['completed_orders'] ?? 0),
        'orders_with_amount' => 0,
        'orders_without_amount' => 0,
        'has_missing_amounts' => false,
        'all_amounts_missing' => false,
        'is_complete' => true,
    ];

    $hasMissingAmounts = (bool) $coverage['has_missing_amounts'];
    $allAmountsMissing = (bool) $coverage['all_amounts_missing'];

    $recentSales = $sales['recent'] ?? collect();
    $recentValues = $sales['recent_values'] ?? null;

    $advancedKeys = ['customer_group_id', 'category_id', 'supplier_id', 'user_id', 'shipping_method', 'branch', 'branch_status', 'movement_type'];
    $advancedFilterActive = collect($advancedKeys)->contains(fn ($key) => filled($filters[$key] ?? null));
    $chips = collect($context['chips'] ?? [])->reject(fn ($chip) => ($chip['key'] ?? '') === 'period');

    $whole = fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
    $revenue = fn (mixed $value): string => $hasMissingAmounts && (float) $value <= 0 ? '—' : Ui::money($value);
    $statusTotal = max(1, (int) collect($summary['status_counts'])->sum());
    $stockUnitTotals = $stock['unit_totals'] ?? [];
    $trend = $charts['salesTrend'];
    $trendMode = $hasMissingAmounts ? 'orders' : 'revenue';

    $simple = fn (iterable $options): array => collect($options)->all();
    $mainSelects = [
        ['customer_id', 'Kunde', 'Alle Kunden', $customers->mapWithKeys(fn ($row) => [$row->id => $row->customer_number.', '.$row->company_name])->all(), true],
        ['product_id', 'Produkt', 'Alle Produkte', $products->pluck('name', 'id')->all(), true],
        ['status', 'Angebotsstatus', 'Alle Status', $simple($statusLabels), false],
    ];
    $advancedSelects = [
        ['customer_group_id', 'Kundengruppe', 'Alle Kundengruppen', $customerGroups->pluck('name', 'id')->all(), false],
        ['category_id', 'Kategorie', 'Alle Kategorien', $categories->pluck('name', 'id')->all(), false],
        ['supplier_id', 'Lieferant', 'Alle Lieferanten', $suppliers->pluck('company_name', 'id')->all(), true],
        ['user_id', 'Mitarbeiter', 'Alle Mitarbeiter', $users->pluck('name', 'id')->all(), false],
        ['shipping_method', 'Versandart', 'Alle Versandarten', $simple($shippingMethods), false],
        ['branch', 'Filiale', 'Alle Filialen', $simple($branches), false],
        ['branch_status', 'Filialstatus', 'Alle Filialstatus', $simple($branchStatusLabels), false],
        ['movement_type', 'Lagerbewegung', 'Alle Bewegungen', $simple($movementTypes), false],
    ];
@endphp

<x-layouts.premium title="Statistik">
    <div data-statistics-runtime>
        <section class="panel flt">
            <form method="GET" action="{{ route('statistics.index') }}">
                <div class="fgrid">
                    <div class="f">
                        <label for="statistics-period">Zeitraum</label>
                        <select id="statistics-period" name="period" class="in no-tomselect" data-statistics-period>
                            @foreach ($periods as $value => $label)
                                <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @include('pages.statistics.partials.filter-selects', ['selects' => $mainSelects])
                </div>

                <div class="fgrid mt" data-custom-dates @if ($filters['period'] !== 'custom') hidden @endif>
                    <div class="f"><label for="statistics-date-from">Von</label><input id="statistics-date-from" class="in" type="date" name="date_from" value="{{ $filters['date_from'] }}"></div>
                    <div class="f"><label for="statistics-date-to">Bis</label><input id="statistics-date-to" class="in" type="date" name="date_to" value="{{ $filters['date_to'] }}"></div>
                </div>

                <details class="mehrf" @if ($advancedFilterActive) open @endif>
                    <summary>Weitere Filter</summary>
                    <div class="fgrid">@include('pages.statistics.partials.filter-selects', ['selects' => $advancedSelects])</div>
                </details>

                <div class="fact">
                    <button type="submit" class="btn pri"><i class="bi bi-check-lg" aria-hidden="true"></i>Anwenden</button>
                    <a href="{{ route('statistics.index') }}" class="btn"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Zurücksetzen</a>
                    @foreach ($chips as $chip)
                        <x-status tone="info">{{ $chip['label'] }}</x-status>
                    @endforeach
                </div>
            </form>
        </section>

        <x-kpis :items="[
            ['label' => $hasMissingAmounts ? 'Erfasster Umsatz' : 'Umsatz aus Verkäufen', 'value' => $allAmountsMissing ? 'Nicht erfasst' : Ui::money($summary['completed_revenue']), 'tone' => 'stats', 'icon' => 'bar-chart', 'note' => $hasMissingAmounts ? $coverage['orders_with_amount'].' mit Betrag, '.$coverage['orders_without_amount'].' ohne Betrag' : 'Nach Angebotspreisen'],
            ['label' => 'Abgeschlossene Verkäufe', 'value' => $whole($summary['completed_orders']), 'tone' => 'prices', 'icon' => 'check-lg', 'note' => 'Tatsächlich erledigte Angebote'],
            ['label' => $hasMissingAmounts ? 'Ø erfasster Auftragswert' : 'Ø Auftragswert', 'value' => $summary['average_order_value'] === null ? '—' : Ui::money($summary['average_order_value']), 'tone' => 'customers', 'icon' => 'currency-euro', 'note' => 'Nur abgeschlossene Verkäufe'],
            ['label' => 'Angebote gesamt', 'value' => $whole($summary['offers_count']), 'tone' => 'offers', 'icon' => 'receipt', 'note' => 'Im gewählten Zeitraum'],
        ]" />

        <div class="g2">
            <x-section :title="$hasMissingAmounts ? 'Verkaufsentwicklung' : 'Umsatzentwicklung'" :sub="$hasMissingAmounts ? 'Anzahl abgeschlossener Verkäufe' : 'Abgeschlossene Verkäufe zu den Angebotspreisen'">
                <x-slot:actions><x-status tone="info">{{ $context['period_label'] }}</x-status></x-slot:actions>
                <div class="chart"><div class="flaeche"><canvas role="img" aria-label="{{ $hasMissingAmounts ? 'Verkäufe' : 'Umsatz' }} im Zeitverlauf, Werte in der Tabelle darunter" data-sales-trend-chart data-chart-mode="{{ $trendMode }}" data-sales-trend="{{ json_encode($trend, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}"></canvas></div></div>
                <details class="pad">
                    <summary>Werte als Tabelle</summary>
                    <div class="lgl"><table>
                        <thead><tr><th>Zeitraum</th><th class="right">Verkäufe</th>@unless ($hasMissingAmounts)<th class="right">Umsatz</th>@endunless</tr></thead>
                        <tbody>
                            @foreach ($trend['labels'] ?? [] as $index => $label)
                                <tr><td>{{ $label }}</td><td class="right num">{{ $whole($trend['orders'][$index] ?? 0) }}</td>@unless ($hasMissingAmounts)<td class="right num">{{ Ui::money($trend['data'][$index] ?? 0) }}</td>@endunless</tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </details>
            </x-section>

            <x-section title="Angebotsstatus" sub="Verteilung im aktuellen Filter">
                @foreach ($summary['status_counts'] as $status => $count)
                    <div class="dist d-{{ Ui::offerTone($status) }}"><span>{{ $statusLabels[$status] ?? $status }}</span><b class="num">{{ $whole($count) }}</b><svg aria-hidden="true"><rect class="bg" width="100%" height="6" rx="3"/>@if ($count > 0)<rect class="fr" width="{{ max(1, round($count / $statusTotal * 100, 2)) }}%" height="6" rx="3"/>@endif</svg></div>
                @endforeach
            </x-section>
        </div>

        <div class="eq">
            <x-section title="Top 10 Produkte" sub="Nach Verkauf, Menge und Umsatz">
                @if (count($productStats['top'] ?? []))
                    <div class="tw"><table>
                        <thead><tr><th>Produkt</th><th class="right">Menge</th><th class="right md">Verkäufe</th><th class="right">Umsatz</th></tr></thead>
                        <tbody>
                            @foreach ($productStats['top'] as $row)
                                <tr>
                                    <td>@if ($row->product_id)<a class="ul" data-row-link href="{{ route('products.show', $row->product_id) }}">{{ $row->product_name }}</a>@else{{ $row->product_name }}@endif</td>
                                    <td class="right num nowrap">{{ Ui::quantity($row->sold_quantity, $row->unit) }}</td>
                                    <td class="right num md">{{ $whole($row->orders_count) }}</td>
                                    <td class="right num nowrap">{{ $revenue($row->revenue) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @else
                    <div class="empty">Keine abgeschlossenen Verkäufe im gewählten Zeitraum.</div>
                @endif
            </x-section>

            <x-section title="Top 10 Kunden" sub="Nach abgeschlossenen Verkäufen und Umsatz">
                @if (count($customerStats['top'] ?? []))
                    <div class="tw"><table>
                        <thead><tr><th>Kunde</th><th class="right">Verkäufe</th><th class="right">Umsatz</th></tr></thead>
                        <tbody>
                            @foreach ($customerStats['top'] as $row)
                                <tr>
                                    <td>{{ $row['company_name'] ?? 'Unbekannt' }}</td>
                                    <td class="right num">{{ $whole($row['orders_count'] ?? 0) }}</td>
                                    <td class="right num nowrap">{{ $revenue($row['revenue'] ?? 0) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @else
                    <div class="empty">Keine Kundendaten im gewählten Zeitraum.</div>
                @endif
            </x-section>

            {{-- Meistgefragte Produkte je Filiale, nur ausgegebene Ausgänge im Zeitraum. --}}
            @foreach ($branchStats['rankings'] ?? [] as $ranking)
                <x-section :title="'Filialausgänge – '.$ranking['branch']" :sub="'Meistgefragte Produkte, '.$ranking['withdrawals'].' '.($ranking['withdrawals'] === 1 ? 'Ausgang' : 'Ausgänge').', '.$ranking['products_count'].' '.($ranking['products_count'] === 1 ? 'Produkt' : 'Produkte')">
                    @if ($ranking['top']->isEmpty())
                        <div class="empty">Keine ausgegebenen Filialausgänge im gewählten Zeitraum.</div>
                    @else
                        <div class="units">
                            @foreach ($ranking['unit_totals'] as $unitTotal)
                                <x-status tone="info">{{ GermanNumber::quantity($unitTotal['total']) }} {{ $unitTotal['label'] }}</x-status>
                            @endforeach
                        </div>
                        <table>
                            <thead><tr><th>Produkt</th><th class="right">Menge</th><th class="right">Ausgänge</th></tr></thead>
                            <tbody>
                                @foreach ($ranking['top'] as $index => $row)
                                    @include('pages.statistics.partials.branch-ranking-row', ['row' => $row, 'rank' => $index + 1])
                                @endforeach
                            </tbody>
                        </table>
                        @if ($ranking['more']->isNotEmpty())
                            <details class="more">
                                <summary><span class="zu">Mehr anzeigen ({{ $ranking['more']->count() }} weitere)</span><span class="auf">Weniger anzeigen</span></summary>
                                <table>
                                    <tbody>
                                        @foreach ($ranking['more'] as $index => $row)
                                            @include('pages.statistics.partials.branch-ranking-row', ['row' => $row, 'rank' => $index + 1 + $ranking['top']->count()])
                                        @endforeach
                                    </tbody>
                                </table>
                                @if ($ranking['products_count'] > \App\Services\StatisticsService::BRANCH_RANKING_MAX)
                                    <p class="hint pad">Angezeigt werden die ersten {{ \App\Services\StatisticsService::BRANCH_RANKING_MAX }} Produkte.</p>
                                @endif
                            </details>
                        @endif
                    @endif
                </x-section>
            @endforeach
        </div>

        <div class="g2 mt">
            <x-section title="Letzte abgeschlossene Verkäufe" sub="Innerhalb des aktuellen Filters">
                @if (count($recentSales))
                    <div class="tw"><table>
                        <thead><tr><th>Angebot</th><th>Kunde</th><th class="md">Mitarbeiter</th><th class="right">Betrag</th></tr></thead>
                        <tbody>
                            @foreach ($recentSales as $offer)
                                @php($recentValue = $recentValues !== null ? (float) ($recentValues[$offer->id] ?? 0) : (float) $offer->total)
                                <tr>
                                    <td><a class="num" data-row-link href="{{ route('offers.show', $offer) }}"><b>{{ $offer->offer_number }}</b></a><small class="num">{{ ($offer->completed_at ?? $offer->created_at)?->format('d.m.Y H:i') }}</small></td>
                                    <td>{{ $offer->customer?->company_name ?? '—' }}</td>
                                    <td class="md">{{ $offer->user?->name ?? '—' }}</td>
                                    <td class="right num nowrap"><b>{{ $recentValue <= 0 ? 'Nicht erfasst' : Ui::money($recentValue) }}</b></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @else
                    <div class="empty">Keine abgeschlossenen Verkäufe im gewählten Zeitraum.</div>
                @endif
            </x-section>

            <div class="stack">
                {{-- ERP15: Bestand je Einheit (Gramm in kg) statt einer Mischsumme. --}}
                <x-section title="Lagerübersicht" sub="Aktueller Bestandsstatus">
                    <div class="sg">
                        @foreach (['total' => 'Gesamtbestand', 'reserved' => 'Reserviert', 'available' => 'Verfügbar'] as $stockKey => $stockLabel)
                            <div>
                                <span>{{ $stockLabel }}</span>
                                @forelse ($stockUnitTotals as $unitTotal)
                                    <b class="num">{{ GermanNumber::quantity($unitTotal[$stockKey]) }} {{ $unitTotal['label'] }}</b>
                                @empty
                                    <b class="num">0</b>
                                @endforelse
                            </div>
                        @endforeach
                        <div><span>Niedrig / kritisch</span><b class="num">{{ (int) ($stock['low_count'] ?? 0) + (int) ($stock['critical_count'] ?? 0) }} Produkte</b></div>
                    </div>
                </x-section>

                <x-section title="Jahresübersicht" sub="Verkäufe je Monat mit Netto, MwSt. und Brutto, Kategorien, Top-Produkten, Top-Kunden und Filialausgängen">
                    <form class="pad jahr" method="GET" action="{{ route('statistics.yearly.excel') }}">
                        <select id="statistics-yearly-year" name="year" class="in no-tomselect" aria-label="Jahr">
                            @foreach ($reportYears as $reportYear)
                                <option value="{{ $reportYear }}">{{ $reportYear }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i>Excel</button>
                        <button type="submit" class="btn" formaction="{{ route('statistics.yearly.pdf') }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>PDF</button>
                    </form>
                </x-section>

                <x-section title="Produkte ohne Verkauf" sub="Im aktuellen Filter">
                    @if (count($productStats['products_without_sales'] ?? []))
                        <div class="lgl"><table>
                            <thead><tr><th>Produkt</th><th class="right">Code</th></tr></thead>
                            <tbody>
                                @foreach ($productStats['products_without_sales'] as $row)
                                    <tr><td><a class="ul" data-row-link href="{{ route('products.show', $row->id) }}">{{ $row->name }}</a></td><td class="right num">{{ $row->product_code }}</td></tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @else
                        <div class="empty">Keine Produkte ohne Verkauf.</div>
                    @endif
                </x-section>
            </div>
        </div>
    </div>

    <script src="{{ \App\Support\AssetVersion::url(asset('js/statistics-runtime.js')) }}" defer></script>
</x-layouts.premium>
