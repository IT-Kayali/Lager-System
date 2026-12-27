@php
    $filterActive = $search !== '' || $searchField !== 'all' || $exact || $filter !== 'warning' || $category || $supplier;
    $exportQuery = array_filter(['filter' => $filter, 'search' => $search, 'search_field' => $searchField === 'all' ? null : $searchField, 'exact' => $exact ? 1 : null, 'category' => $category, 'supplier' => $supplier], fn ($value) => $value !== null && $value !== '');
@endphp

<x-layouts.premium title="Warnungen">
    <x-slot:actions>
        <div class="lv" data-live><a class="btn" href="{{ route('warnings.export', $exportQuery) }}"><i class="bi bi-download" aria-hidden="true"></i>Excel exportieren</a></div>
    </x-slot:actions>

    <x-list-tools
        :action="route('warnings.index')"
        placeholder="Produkt, Code oder Lieferant"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'name' => 'Produkt', 'manufacturer' => 'Fake Name', 'code' => 'Code-Nummer', 'supplier' => 'Lieferant']"
        :field="$searchField"
        :exact="$exact"
        segment-name="filter"
        :segment="$filter"
        :segments="[
            ['value' => 'warning', 'label' => 'Alle Warnungen', 'count' => $filterCounts['warning']],
            ['value' => 'critical', 'label' => 'Kritisch', 'count' => $filterCounts['critical'], 'tone' => 'bad'],
            ['value' => 'low', 'label' => 'Niedrig', 'count' => $filterCounts['low'], 'tone' => 'warn'],
            ['value' => 'all', 'label' => 'Alle Produkte', 'count' => $filterCounts['all']],
        ]"
        :active="$filterActive"
    >
        <x-filter-select name="category" all="Alle Kategorien" :options="$categories" :value="$category" />
        <x-filter-select name="supplier" all="Alle Lieferanten" :options="$suppliers" :value="$supplier" />
    </x-list-tools>

    <div class="panel" data-live>
        @if ($products->isNotEmpty())
            <table class="list">
                <thead><tr><th>Produkt</th><th class="md">Lieferant</th><th class="right lg">Gesamt</th><th class="right lg">Reserviert</th><th class="right lg">Warnschwelle</th><th>Bestand</th><th>Status</th><th><span class="vh">Aktionen</span></th></tr></thead>
                <tbody>
                    @foreach ($products as $row)
                        @php($product = $row['product'])
                        <tr>
                            <td class="m"><a class="rl" href="{{ route('products.show', $product) }}" data-row-link="{{ $product->name }} öffnen"><b>{{ $product->name ?: '—' }}</b></a><small>{{ collect([\App\Support\Ui::productCode($product), $product->manufacturer_designation])->filter()->implode(', ') }}</small></td>
                            <td class="md">{{ $product->supplierRecord?->company_name ?: ($product->supplier ?: '—') }}</td>
                            <td class="right lg num">{{ \App\Support\Ui::quantity($row['total_stock'], $product->unit) }}</td>
                            <td class="right lg num">{{ \App\Support\Ui::quantity($row['reserved_stock'], $product->unit) }}</td>
                            <td class="right lg num">{{ \App\Support\Ui::quantity($row['warning_threshold'], $product->unit) }}</td>
                            <td><x-stock-bar :product="$product" /></td>
                            <td><x-stock-status :status="$row['status']" /></td>
                            <td class="act">
                                <x-menu label="Aktionen für {{ $product->name }}">
                                    <a href="{{ route('products.show', $product) }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    <a href="{{ route('batches.create', ['produkt' => $product->name]) }}"><i class="bi bi-layers" aria-hidden="true"></i>Bestand buchen</a>
                                    <a href="{{ route('branch-withdrawals.create', ['produkt' => $product->name]) }}"><i class="bi bi-shop" aria-hidden="true"></i>Filialausgang erstellen</a>
                                    <a href="{{ route('products.edit', $product) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-stock-key />
            <div class="pg"><span class="num">{{ $products->count() }} {{ $products->count() === 1 ? 'Produkt' : 'Produkte' }}</span></div>
        @else
            <x-no-results :active="$filterActive" :action="route('warnings.index')" title="Keine Bestandswarnungen."><br>Alle Produkte liegen über der Warnschwelle.</x-no-results>
        @endif
    </div>
</x-layouts.premium>
