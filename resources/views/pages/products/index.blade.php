@php
    $isSales = auth()->user()?->isSales();
    $productIndexRoute = $isSales ? 'sales.products.index' : 'products.index';
    $productListQuery = $productListQuery ?? [];
    $productShowRoute = $isSales ? 'sales.products.show' : 'products.show';
    $branchCreateRoute = $isSales ? 'sales.branch-withdrawals.create' : 'branch-withdrawals.create';
    $filterActive = ($search ?? '') !== '' || ($searchField ?? 'all') !== 'all' || ($exact ?? false) || ($category ?? '') !== '' || ($supplier ?? '') !== '' || ($status ?? '') !== '';
    $categoryOptions = collect($categories ?? [])->pluck('name', 'id')->prepend('Ohne Kategorie ('.($uncategorizedCount ?? 0).')', 'none');
@endphp

<x-layouts.premium title="Produkte">
    <x-slot:actions>
        @unless ($isSales)
            <x-menu label="Weitere Aktionen" :plain="false">
                <a href="{{ route('products.excel.export') }}"><i class="bi bi-download" aria-hidden="true"></i>Excel exportieren</a>
                <a href="{{ route('products.excel.import.form') }}"><i class="bi bi-upload" aria-hidden="true"></i>Excel importieren</a>
            </x-menu>
            <a class="btn pri" href="{{ route('products.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Produkt</a>
        @endunless
    </x-slot:actions>

    <x-list-tools
        :action="route($productIndexRoute)"
        placeholder="Name, Fake Name, Code, Lieferant"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'name' => 'Produktbezeichnung', 'manufacturer' => 'Fake Name', 'code' => 'Code-Nummer', 'supplier' => 'Lieferant']"
        :field="$searchField"
        :exact="$exact"
        :segment="$status"
        :segments="[
            ['value' => '', 'label' => 'Alle', 'count' => array_sum($statusCounts)],
            ['value' => 'critical', 'label' => 'Kritisch', 'count' => $statusCounts['critical'], 'tone' => 'bad'],
            ['value' => 'low', 'label' => 'Niedrig', 'count' => $statusCounts['low'], 'tone' => 'warn'],
            ['value' => 'ok', 'label' => 'OK', 'count' => $statusCounts['ok'], 'tone' => 'ok'],
        ]"
        :active="$filterActive"
    >
        <x-filter-select name="category" all="Alle Kategorien" :options="$categoryOptions" :value="$category" />
        <x-filter-select name="supplier" all="Alle Lieferanten" :options="$suppliers" :value="$supplier" />
    </x-list-tools>

    <div class="panel" data-live>
        @unless ($isSales)
            <form id="products-bulk-form" method="POST" action="{{ route('products.bulk-action', $productListQuery) }}" class="bulk" data-product-bulk-runtime data-confirm="Ausgewählte Produkte wirklich löschen?|Produkte mit Lagerbewegungen bleiben geschützt.|Löschen" hidden>
                @csrf
                <input type="hidden" name="bulk_action" value="delete">
                <b data-product-bulk-count aria-live="polite">0 Produkte ausgewählt</b>
                <button type="submit" class="btn bad" data-product-bulk-submit disabled><i class="bi bi-trash" aria-hidden="true"></i>Auswahl löschen</button>
                <button type="button" class="btn plain" data-product-bulk-clear>Aufheben</button>
            </form>
        @endunless

        @if ($products->isNotEmpty())
            <table class="list">
                <thead>
                    <tr>
                        @unless ($isSales)
                            <th class="sel"><input class="chk" type="checkbox" data-product-bulk-all aria-label="Alle Produkte dieser Seite auswählen"></th>
                        @endunless
                        <th>Produkt</th>
                        <th class="lg">Code</th>
                        <th class="md">Kategorie</th>
                        <th class="lg">Lieferant</th>
                        <th>Bestand</th>
                        <th>Status</th>
                        <th><span class="vh">Aktionen</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        @php($showUrl = route($productShowRoute, $product))
                        <tr>
                            @unless ($isSales)
                                <td class="sel"><input class="chk" type="checkbox" name="product_ids[]" value="{{ $product->id }}" form="products-bulk-form" data-product-bulk-item aria-label="Produkt {{ $product->name }} auswählen"></td>
                            @endunless
                            <td class="m"><a class="rl" href="{{ $showUrl }}" data-row-link="{{ $product->name }} öffnen"><b>{{ $product->name }}</b></a>@if ($product->manufacturer_designation)<small>{{ $product->manufacturer_designation }}</small>@endif</td>
                            <td class="lg num">{{ \App\Support\Ui::productCode($product) ?: '—' }}</td>
                            <td class="md"><x-category-dots :categories="$product->categories" /></td>
                            <td class="lg">{{ $product->supplierRecord?->company_name ?: $product->supplier ?: '—' }}</td>
                            <td><x-stock-bar :product="$product" /></td>
                            <td><x-stock-status :status="$product->stock_status" /></td>
                            <td class="act">
                                <x-menu label="Aktionen für {{ $product->name }}">
                                    <a href="{{ $showUrl }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    <a href="{{ route($branchCreateRoute, ['produkt' => $product->name]) }}"><i class="bi bi-shop" aria-hidden="true"></i>Filialausgang erstellen</a>
                                    @unless ($isSales)
                                        <a href="{{ route('batches.create', ['produkt' => $product->name]) }}"><i class="bi bi-layers" aria-hidden="true"></i>Bestand buchen</a>
                                        <a href="{{ route('products.edit', $product) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                        <hr>
                                        <form method="POST" action="{{ route('products.destroy', ['product' => $product] + $productListQuery) }}" data-confirm="Produkt „{{ $product->name }}“ löschen?|Das lässt sich nicht rückgängig machen. Produkte mit Lagerbewegungen bleiben geschützt.">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="expected_product_id" value="{{ $product->id }}">
                                            <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                                        </form>
                                    @endunless
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-stock-key />
        @else
            <x-no-results :active="$filterActive" :action="route($productIndexRoute)" title="Noch keine Produkte vorhanden." />
        @endif
        {{ $products->links() }}
    </div>

    @unless ($isSales)
        <script src="{{ \App\Support\AssetVersion::url(asset('js/products-bulk-actions.js')) }}" defer></script>
    @endunless
</x-layouts.premium>
