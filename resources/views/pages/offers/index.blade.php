@php
    use App\Http\Controllers\OfferController;
    use App\Models\Offer;
    use App\Support\Ui;

    $filterActive = $search !== '' || $selectedStatus !== '' || $searchField !== 'all' || $exact || $period !== '' || $shipping !== '';
    $segments = [
        ['value' => '', 'label' => 'Alle', 'count' => $statusCounts->sum()],
        ['value' => OfferController::FILTER_RESERVED, 'label' => 'Reserviert', 'count' => $statusCounts->only(Offer::RESERVING_STATUSES)->sum(), 'tone' => 'tl'],
    ];
    foreach (Offer::STATUSES as $statusKey) {
        $segments[] = ['value' => $statusKey, 'label' => Ui::offerLabel($statusKey), 'count' => $statusCounts[$statusKey] ?? 0, 'tone' => Ui::offerTone($statusKey)];
    }
@endphp

<x-layouts.premium title="Angebote & Rechnungen">
    <x-slot:actions>
        <a class="btn pri" href="{{ route('offers.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Neues Angebot</a>
    </x-slot:actions>

    <x-list-tools
        :action="route('offers.index')"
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
                <thead>
                    <tr>
                        <th>Angebot</th>
                        <th class="md">Datum</th>
                        <th>Status</th>
                        <th class="lg">Versand</th>
                        <th class="xl">Reserviert bis</th>
                        <th class="right">Gesamt</th>
                        <th class="dc">Dokumente</th>
                        <th><span class="vh">Aktionen</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($offers as $offer)
                        @include('pages.offers._row', ['offer' => $offer])
                    @endforeach
                </tbody>
            </table>
        @else
            <x-no-results :active="$filterActive" :action="route('offers.index')" title="Noch keine Angebote vorhanden."><br>Erstelle dein erstes Angebot und reserviere Ware automatisch.</x-no-results>
        @endif
        {{ $offers->links() }}
    </div>
</x-layouts.premium>
