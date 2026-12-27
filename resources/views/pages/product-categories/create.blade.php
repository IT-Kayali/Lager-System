<x-layouts.premium title="Neue Kategorie" :back="route('product-categories.index')" back-label="Kategorien">
    <form method="POST" action="{{ route('product-categories.store') }}" data-dirty>
        @include('pages.product-categories._form', ['submitLabel' => 'Kategorie anlegen'])
    </form>
</x-layouts.premium>
