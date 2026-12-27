@props(['product'])
@php($bar = \App\Support\Ui::stockBar($product))
<div class="stock" title="Verfügbar {{ \App\Support\Ui::quantity($product->available_stock) }}, reserviert {{ \App\Support\Ui::quantity($product->reserved_stock) }}, Mindestbestand {{ \App\Support\Ui::quantity($product->minimum_stock, $product->unit) }}">
    <div class="t num"><b>{{ \App\Support\Ui::quantity($product->available_stock, $product->unit) }}</b><span>min. {{ \App\Support\Ui::quantity($product->minimum_stock) }}</span></div>
    <svg class="bar b-{{ $product->stock_status }}" aria-hidden="true"><rect class="bg" y="3" width="100%" height="6" rx="3"/>@if ($bar['available'] > 0)<rect class="fr" y="3" width="{{ $bar['available'] }}%" height="6" rx="3"/>@endif @if ($bar['reserved'] > 0)<rect class="rs" x="{{ $bar['available'] }}%" y="3" width="{{ $bar['reserved'] }}%" height="6" rx="3"/>@endif @if ($bar['minimum'] > 0)<rect class="mi" x="{{ min(99, $bar['minimum']) }}%" width="2" height="12" rx="1"/>@endif</svg>
</div>
