@php
    use App\Support\Ui;

    $isSales = (bool) auth()->user()?->isSales();
    $routePrefix = $isSales ? 'sales.' : '';
    $supplierName = $product->supplierRecord?->company_name ?: $product->supplier;
    $stockTone = ['ok' => 'ok', 'low' => 'low', 'critical' => 'critical'][$product->stock_status] ?? 'mute';
@endphp

<x-layouts.premium :title="$product->name" :subtitle="collect([Ui::productCode($product), $product->categories->pluck('name')->implode(', '), $supplierName])->filter()->implode(', ')" :back="route($routePrefix.'products.index')" back-label="Produkte">
    <x-slot:actions>
        @unless ($isSales)
            <a class="btn" href="{{ route('products.edit', $product) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
            <a class="btn" href="{{ route('batches.create', ['produkt' => $product->name]) }}"><i class="bi bi-layers" aria-hidden="true"></i>Bestand buchen</a>
        @endunless
        <a class="btn pri" href="{{ route($routePrefix.'branch-withdrawals.create', ['produkt' => $product->name]) }}"><i class="bi bi-shop" aria-hidden="true"></i>Filialausgang</a>
    </x-slot:actions>

    <x-kpis :items="[
        ['label' => 'Gesamt', 'value' => Ui::quantity($product->total_stock, $product->unit), 'tone' => 'stats', 'icon' => 'layers'],
        ['label' => 'Reserviert', 'value' => Ui::quantity($product->reserved_stock, $product->unit), 'tone' => 'offers', 'icon' => 'receipt'],
        ['label' => 'Verfügbar', 'value' => Ui::quantity($product->available_stock, $product->unit), 'tone' => $stockTone, 'icon' => 'check-lg'],
        ['label' => 'Mindestbestand', 'value' => Ui::quantity($product->minimum_stock, $product->unit), 'tone' => 'mute', 'icon' => 'exclamation-triangle'],
    ]" />

    <div class="g2">
        <x-section title="Chargen, älteste zuerst">
            @if ($product->batches->isNotEmpty())
                <table>
                    <thead><tr><th>Charge</th><th class="md">Eingang</th><th>Ablauf</th><th class="right">Menge</th></tr></thead>
                    <tbody>
                        @foreach ($product->batches as $batch)
                            @php($empty = (float) $batch->quantity <= 0)
                            <tr @class(['aus' => $empty]) @if ($isSales) tabindex="0" data-pv="{{ json_encode(['t' => 'Charge '.$batch->batch_number, 'r' => [['Produkt', $product->name], ['Wareneingang', $batch->received_at?->format('d.m.Y')], ['Ablauf', $batch->expires_at?->format('d.m.Y')], ['Menge', Ui::quantity($batch->quantity, $product->unit)]]], JSON_UNESCAPED_UNICODE) }}" @endif>
                                <td>@if ($isSales)<b class="num">{{ $batch->batch_number }}</b>@else<a class="rl" href="{{ route('batches.show', $batch) }}" data-row-link="Charge {{ $batch->batch_number }} öffnen"><b class="num">{{ $batch->batch_number }}</b></a>@endif @if ($empty)<small>Ausgebucht</small>@endif</td>
                                <td class="md num">{{ $batch->received_at?->format('d.m.Y') ?: '—' }}</td>
                                <td>@if ($batch->expires_at)<x-status :tone="$batch->expiryTone()">{{ $batch->expires_at->format('d.m.Y') }}</x-status>@else—@endif</td>
                                <td class="right num">{{ Ui::quantity($batch->quantity, $product->unit) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty">Für dieses Produkt sind noch keine Chargen vorhanden.</div>
            @endif
        </x-section>

        <x-section title="Bestand">
            <x-slot:actions><x-stock-status :status="$product->stock_status" /></x-slot:actions>
            <div class="pad"><x-stock-bar :product="$product" /></div>
            <x-stock-key />
        </x-section>
    </div>

    <div class="g2">
        @include('pages.products._order-history')

        <x-section title="Produktdaten">
            <x-info label="Fake Name">{{ $product->manufacturer_designation }}</x-info>
            <x-info label="Code-Nummer">{{ Ui::productCode($product) }}</x-info>
            <x-info label="Einheit">{{ $product->unitLabel('de') }}</x-info>
            <div class="row"><span class="g v">Kategorie</span><span class="right"><x-category-dots :categories="$product->categories" /></span></div>
            <x-info label="Lieferant">{{ $supplierName }}</x-info>
            <x-info label="Beschreibung">{{ $product->description }}</x-info>
        </x-section>
    </div>
</x-layouts.premium>
