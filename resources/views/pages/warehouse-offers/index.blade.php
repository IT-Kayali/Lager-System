@php
    use App\Support\Ui;

    $filterActive = $search !== '' || $selectedStatus !== '' || $searchField !== 'all' || $exact || $period !== '' || $shipping !== '';
    $segments = [['value' => '', 'label' => 'Alle', 'count' => $statusCounts->sum()]];
    foreach (array_keys($statuses) as $statusKey) {
        $segments[] = ['value' => $statusKey, 'label' => Ui::offerLabel($statusKey), 'count' => $statusCounts[$statusKey] ?? 0, 'tone' => Ui::offerTone($statusKey)];
    }
@endphp

<x-layouts.premium title="Angebote & Rechnungen">
    <x-list-tools
        :action="route('warehouse.offers.index')"
        placeholder="Nummer, Kunde oder Produkt"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'number' => 'Angebotsnummer', 'customer' => 'Kunde', 'customer_number' => 'Kundennummer', 'product' => 'Produkt']"
        :field="$searchField"
        :exact="$exact"
        :segment="$selectedStatus"
        :segments="$segments"
        :active="$filterActive"
    >
        <x-filter-select name="period" all="Alle Zeiten" :options="\App\Support\ListFilters::PERIODS" :value="$period" />
        <x-filter-select name="shipping" all="Alle Versandarten" :options="['Abholung' => 'Abholung', 'Lieferung' => 'Lieferung']" :value="$shipping" />
    </x-list-tools>

    <div class="panel" data-live>
        @if ($offers->isNotEmpty())
            <table class="list">
                <thead><tr><th>Angebot</th><th class="md">Datum</th><th>Status</th><th class="lg">Versand</th><th class="dc">Dokumente</th><th><span class="vh">Aktionen</span></th></tr></thead>
                <tbody>
                    @foreach ($offers as $offer)
                        @php($showUrl = route('warehouse.offers.show', $offer))
                        <tr>
                            <td class="m"><a class="rl" href="{{ $showUrl }}" data-row-link="Bestellung {{ $offer->offer_number }} öffnen"><b>{{ $offer->customer?->company_name ?: '—' }}</b></a><small class="num">{{ $offer->offer_number }}@if ($offer->customer?->customer_number), {{ $offer->customer->customer_number }}@endif</small></td>
                            <td class="md num" title="{{ $offer->created_at?->format('d.m.Y H:i') }}">{{ $offer->created_at?->format('d.m.Y') }}</td>
                            <td><x-offer-status :status="$offer->status" /></td>
                            <td class="lg">{{ $offer->shipping_method ?: '—' }}@if ($offer->shipping_method === 'Lieferung' && $offer->carton_count)<small>{{ $offer->carton_count }} {{ $offer->carton_count === 1 ? 'Karton' : 'Kartons' }}</small>@endif</td>
                            <td class="dc"><span>@foreach (\App\Support\OfferDocuments::for($offer) as $document)<a class="btn ic plain" href="{{ $document['url'] }}" target="_blank" rel="noopener" title="{{ $document['label'] }} PDF" aria-label="{{ $document['label'] }} PDF zu {{ $offer->offer_number }}"><i class="bi bi-{{ $document['icon'] }}" aria-hidden="true"></i></a>@endforeach</span></td>
                            <td class="act">
                                <x-menu label="Aktionen für {{ $offer->offer_number }}">
                                    <a href="{{ $showUrl }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    @foreach (\App\Support\OfferDocuments::for($offer) as $document)
                                        <a class="nurh" href="{{ $document['url'] }}" target="_blank" rel="noopener"><i class="bi bi-{{ $document['icon'] }}" aria-hidden="true"></i>{{ $document['label'] }} PDF</a>
                                    @endforeach
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <x-no-results :active="$filterActive" :action="route('warehouse.offers.index')" title="Noch keine Bestellungen für das Lager."><br>Sie erscheinen hier, sobald der Verkauf sie übergibt.</x-no-results>
        @endif
        {{ $offers->links() }}
    </div>
</x-layouts.premium>
