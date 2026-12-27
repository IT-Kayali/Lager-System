@php
    use App\Support\Ui;

    $product = $batch->product;
    $empty = (float) $batch->quantity <= 0;
    [$stateLabel, $stateTone] = match (true) {
        $empty => ['Ausgebucht', 'mute'],
        $batch->expiryState() === 'expired' => ['Abgelaufen', 'critical'],
        $batch->expiryState() === 'soon' => ['Läuft bald ab', 'low'],
        default => ['In Ordnung', 'ok'],
    };
@endphp

<x-layouts.premium :title="$batch->batch_number" :subtitle="$product?->name" :back="route('batches.index')" back-label="Chargen & FIFO">
    <x-slot:actions>
        <x-menu label="Weitere Aktionen" :plain="false">
            <form method="POST" action="{{ route('batches.destroy', $batch) }}" data-confirm="Charge {{ $batch->batch_number }} wirklich löschen?|Das lässt sich nicht rückgängig machen.">
                @csrf
                @method('DELETE')
                <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
            </form>
        </x-menu>
        <a class="btn pri" href="{{ route('batches.edit', $batch) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
    </x-slot:actions>

    <x-kpis :items="[
        ['label' => 'Menge', 'value' => Ui::quantity($batch->quantity, $product?->unit), 'tone' => 'batches', 'icon' => 'layers'],
        ['label' => 'Wareneingang', 'value' => $batch->received_at?->format('d.m.Y') ?: '—', 'tone' => 'offers', 'icon' => 'box-arrow-in-down'],
        ['label' => 'Ablauf', 'value' => $batch->expires_at?->format('d.m.Y') ?: '—', 'tone' => ['expired' => 'critical', 'soon' => 'low', 'regular' => 'ok'][$batch->expiryState()] ?? 'mute', 'icon' => 'calendar-event'],
        ['label' => 'Status', 'value' => $stateLabel, 'tone' => $stateTone, 'icon' => 'check-lg'],
    ]" />

    <div class="g2">
        <x-section title="Chargen dieses Produkts" sub="Älteste zuerst, so wird auch ausgebucht (FIFO)">
            <table>
                <thead><tr><th>Charge</th><th class="md">Eingang</th><th>Ablauf</th><th class="right">Menge</th></tr></thead>
                <tbody>
                    @foreach ($productBatches as $item)
                        <tr @class(['aus' => (float) $item->quantity <= 0]) @if ($item->is($batch)) aria-current="true" @endif>
                            <td>@if ($item->is($batch))<b class="num">{{ $item->batch_number }}</b>@else<a class="rl" href="{{ route('batches.show', $item) }}" data-row-link="Charge {{ $item->batch_number }} öffnen"><b class="num">{{ $item->batch_number }}</b></a>@endif</td>
                            <td class="md num">{{ $item->received_at?->format('d.m.Y') ?: '—' }}</td>
                            <td>@if ($item->expires_at)<x-status :tone="$item->expiryTone()">{{ $item->expires_at->format('d.m.Y') }}</x-status>@else—@endif</td>
                            <td class="right num">{{ Ui::quantity($item->quantity, $product?->unit) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-section>

        @if ($product)
            <x-section title="Produkt">
                <a class="row" href="{{ route('products.show', $product) }}"><span class="g"><b>{{ $product->name }}</b><small>{{ Ui::productCode($product) }}</small></span><x-stock-status :status="$product->stock_status" /><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                <div class="row"><span class="g v">Kategorie</span><span class="right"><x-category-dots :categories="$product->categories" /></span></div>
                <x-info label="Lieferant">{{ $product->supplierRecord?->company_name ?: $product->supplier }}</x-info>
            </x-section>
        @endif
    </div>
</x-layouts.premium>
