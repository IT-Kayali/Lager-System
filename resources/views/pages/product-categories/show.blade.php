@php
    $unitText = fn (string $key) => $stockUnits ? collect($stockUnits)->map(fn ($unit) => \App\Support\GermanNumber::quantity($unit[$key]).' '.$unit['label'])->implode(' · ') : '0';
@endphp

<x-layouts.premium :title="$category->name" :back="route('product-categories.index')" back-label="Kategorien">
    <x-slot:actions>
        <x-menu label="Weitere Aktionen" :plain="false">
            <form method="POST" action="{{ route('product-categories.destroy', $category) }}" data-confirm="Kategorie „{{ $category->name }}“ wirklich löschen?|Das lässt sich nicht rückgängig machen.">
                @csrf
                @method('DELETE')
                <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
            </form>
        </x-menu>
        <a class="btn" href="{{ route('product-categories.edit', $category) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
        <a class="btn pri" href="{{ route('products.create', ['category_id' => $category->id]) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i>Produkt hinzufügen</a>
    </x-slot:actions>

    <x-kpis :items="[
        ['label' => 'Produkte', 'value' => $category->products->count(), 'tone' => 'products', 'icon' => 'box-seam'],
        ['label' => 'Gesamtbestand', 'value' => $unitText('total'), 'tone' => 'stats', 'icon' => 'layers'],
        ['label' => 'Reserviert', 'value' => $unitText('reserved'), 'tone' => 'offers', 'icon' => 'receipt'],
        ['label' => 'Verfügbar', 'value' => $unitText('available'), 'tone' => 'ok', 'icon' => 'check-lg'],
    ]" />

    <div class="g2">
        <x-product-rows title="Enthaltene Produkte" :products="$category->products" empty="Diese Kategorie enthält noch keine Produkte." />

        <x-section title="Stammdaten">
            <x-info label="Status"><x-status :tone="$category->is_active ? 'ok' : 'mute'">{{ $category->is_active ? 'Aktiv' : 'Inaktiv' }}</x-status></x-info>
            <x-info label="Priorität">{{ $category->priority }}</x-info>
            <x-info label="Preisstaffeln">{{ $category->price_tiers_enabled ? 'Ja' : 'Nein' }}</x-info>
            <x-info label="Farbe"><span class="dot kat-{{ $category->id }}"></span>{{ $category->color ?: '#d4af37' }}</x-info>
            <x-info label="Beschreibung">{{ $category->description }}</x-info>
            <x-info label="Erstellt">{{ $category->created_at?->format('d.m.Y') }}</x-info>
            <x-info label="Zuletzt geändert">{{ $category->updated_at?->format('d.m.Y') }}</x-info>
        </x-section>
    </div>
</x-layouts.premium>
