<x-layouts.premium title="Angebot bearbeiten" :subtitle="collect([$offer->offer_number, $offer->customer?->company_name])->filter()->implode(', ')" :back="route('offers.show', $offer)" :back-label="'Angebot '.$offer->offer_number">
    <form method="POST" action="{{ route('offers.update', $offer) }}" id="offer-main-form" data-dirty>
        @method('PUT')
        @include('pages.offers._form', ['submitLabel' => 'Änderungen speichern'])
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
        data-required-validation="0"
    ></div>

    <script src="{{ \App\Support\AssetVersion::url(asset('js/offers-editor-runtime.js')) }}" defer></script>
    <script src="{{ \App\Support\AssetVersion::url(asset('js/offer-stock-validation.js')) }}" defer></script>
</x-layouts.premium>
