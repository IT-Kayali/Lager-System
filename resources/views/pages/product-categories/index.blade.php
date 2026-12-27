@php
    $filterActive = $search !== '' || $searchField !== 'all' || $exact || $selectedStatus !== '';
@endphp

<x-layouts.premium title="Kategorien">
    <x-slot:actions>
        <a class="btn pri" href="{{ route('product-categories.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Kategorie</a>
    </x-slot:actions>

    <x-list-tools
        :action="route('product-categories.index')"
        placeholder="Kategorie oder Beschreibung"
        :search="$search"
        :fields="['all' => 'Alle Felder', 'name' => 'Kategorie', 'description' => 'Beschreibung']"
        :field="$searchField"
        :exact="$exact"
        :segment="$selectedStatus"
        :segments="[
            ['value' => '', 'label' => 'Alle', 'count' => array_sum($statusCounts)],
            ['value' => 'active', 'label' => 'Aktiv', 'count' => $statusCounts['active'], 'tone' => 'ok'],
            ['value' => 'inactive', 'label' => 'Inaktiv', 'count' => $statusCounts['inactive'], 'tone' => 'mute'],
        ]"
        :active="$filterActive"
    />

    <div class="panel" data-live>
        @if ($categories->isNotEmpty())
            <table class="list">
                <thead>
                    <tr>
                        <th>Kategorie</th>
                        <th class="md">Priorität</th>
                        <th class="xl">Beschreibung</th>
                        <th class="md">Produkte</th>
                        <th class="right lg">Gesamt</th>
                        <th class="right lg">Reserviert</th>
                        <th class="right">Verfügbar</th>
                        <th><span class="vh">Aktionen</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr @class(['aus' => ! $category->is_active])>
                            <td class="m"><a class="rl" href="{{ route('product-categories.show', $category) }}" data-row-link="{{ $category->name }} öffnen"><b><span class="dot kat-{{ $category->id }}"></span>{{ $category->name }}</b></a>@unless ($category->is_active)<small>Inaktiv</small>@endunless</td>
                            <td class="md num" title="Reihenfolge auf Dokumenten">{{ $category->priority ?? '—' }}</td>
                            <td class="xl">{{ $category->description ?: '—' }}</td>
                            <td class="md num">{{ $category->products_count }} {{ $category->products_count === 1 ? 'Produkt' : 'Produkte' }}</td>
                            @foreach (['total', 'reserved', 'available'] as $stockKey)
                                <td @class(['right num', 'lg' => $stockKey !== 'available'])>
                                    @forelse ($stockByCategory[$category->id] ?? [] as $unitTotal)
                                        @if ($stockKey === 'available')<b class="kt1">{{ \App\Support\GermanNumber::quantity($unitTotal[$stockKey]) }} {{ $unitTotal['label'] }}</b>@else<span class="kt1">{{ \App\Support\GermanNumber::quantity($unitTotal[$stockKey]) }} {{ $unitTotal['label'] }}</span>@endif
                                    @empty
                                        —
                                    @endforelse
                                </td>
                            @endforeach
                            <td class="act">
                                <x-menu label="Aktionen für {{ $category->name }}">
                                    <a href="{{ route('product-categories.show', $category) }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
                                    <a href="{{ route('product-categories.edit', $category) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
                                    <hr>
                                    <form method="POST" action="{{ route('product-categories.destroy', $category) }}" data-confirm="Kategorie „{{ $category->name }}“ wirklich löschen?|Das lässt sich nicht rückgängig machen.">
                                        @csrf
                                        @method('DELETE')
                                        <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                                    </form>
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <x-no-results :active="$filterActive" :action="route('product-categories.index')" title="Noch keine Kategorien vorhanden." />
        @endif
        {{ $categories->links() }}
    </div>
</x-layouts.premium>
