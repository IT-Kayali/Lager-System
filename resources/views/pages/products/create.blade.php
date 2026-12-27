<x-layouts.premium title="Neues Produkt" :back="route('products.index')" back-label="Produkte">
    <form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data" data-dirty data-product-editor-runtime data-product-create-runtime>
        @include('pages.products._form')
    </form>
</x-layouts.premium>
