<x-layouts.premium title="Kategorie bearbeiten" :subtitle="$category->name" :back="route('product-categories.show', $category)" :back-label="$category->name">
    <form method="POST" action="{{ route('product-categories.update', $category) }}" data-dirty>
        @method('PUT')
        @include('pages.product-categories._form', ['submitLabel' => 'Änderungen speichern'])
    </form>
</x-layouts.premium>
