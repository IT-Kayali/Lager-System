<x-layouts.premium title="Produkt bearbeiten" :subtitle="collect([$product->name, \App\Support\Ui::productCode($product)])->filter()->implode(', ')" :back="route('products.show', $product)" :back-label="$product->name">
    <form method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data" data-dirty data-product-editor-runtime>
        @method('PUT')
        @include('pages.products._form')
    </form>
</x-layouts.premium>
