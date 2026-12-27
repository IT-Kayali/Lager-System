<x-layouts.premium title="Neues Angebot" :back="route('offers.index')" back-label="Angebote & Rechnungen">
    <form method="POST" action="{{ route('offers.store') }}" id="offer-main-form" data-dirty novalidate>
        @include('pages.offers._form', ['submitLabel' => 'Angebot erstellen & reservieren', 'shortLabel' => 'Erstellen & reservieren'])
    </form>

    @php
        $offerCategories = \App\Models\ProductCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $productCategoryMap = $products->mapWithKeys(fn ($product) => [
            (string) $product->id => $product->categories->pluck('id')->map(fn ($id) => (string) $id)->values(),
        ]);
    @endphp

    <div
        id="offer-editor-runtime-config"
        hidden
        data-price-preview-url="{{ route('offers.price-preview') }}"
        data-offer-categories="{{ json_encode($offerCategories->map(fn ($category) => ['id' => (string) $category->id, 'name' => $category->name])->values()) }}"
        data-product-category-map="{{ json_encode($productCategoryMap) }}"
        data-required-validation="1"
    ></div>

    <script src="{{ \App\Support\AssetVersion::url(asset('js/offers-editor-runtime.js')) }}" defer></script>
    <script src="{{ \App\Support\AssetVersion::url(asset('js/offer-stock-validation.js')) }}" defer></script>
</x-layouts.premium>
