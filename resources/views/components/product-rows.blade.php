{{-- Produktliste mit eigener Suche in Kategorie und Lieferant. --}}
@props(['title', 'products', 'empty'])
<x-section :title="$title" :sub="$products->count().' '.($products->count() === 1 ? 'Produkt' : 'Produkte')">
    @if ($products->isNotEmpty())
        <div class="fbox"><label class="srch"><i class="bi bi-search" aria-hidden="true"></i><input class="in" type="search" data-row-filter placeholder="Produkt suchen" aria-label="Produkt suchen" autocomplete="off"></label></div>
        @foreach ($products as $product)
            <a class="row" href="{{ route('products.show', $product) }}" data-filter-row><span class="g"><b>{{ $product->name }}</b><small>{{ collect([\App\Support\Ui::productCode($product), $product->manufacturer_designation])->filter()->implode(', ') }}</small></span><b class="num nowrap">{{ \App\Support\Ui::quantity($product->available_stock, $product->unit) }}</b><x-stock-status :status="$product->stock_status" /></a>
        @endforeach
        <div class="empty" data-filter-empty hidden>Kein Produkt gefunden.</div>
    @else
        <div class="empty">{{ $empty }}</div>
    @endif
</x-section>
