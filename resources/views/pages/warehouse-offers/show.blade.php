@php
    use App\Models\Offer;
    use App\Support\Ui;

    $customer = $offer->customer;
    // Lieferadresse, sonst Rechnungsadresse.
    $address = $customer ? (Ui::address($customer, filled($customer->delivery_street) || filled($customer->delivery_city) ? 'delivery_' : 'billing_') ?: (string) $customer->city) : '';
    $forward = [Offer::STATUS_IN_PROGRESS => [Offer::STATUS_READY, 'Als abholbereit melden'], Offer::STATUS_READY => [Offer::STATUS_COMPLETED, 'Bestellung abschließen']][$offer->status] ?? null;
    $backward = [Offer::STATUS_IN_PROGRESS => [Offer::STATUS_OFFER, 'Zurück an Verkauf'], Offer::STATUS_READY => [Offer::STATUS_IN_PROGRESS, 'Zurück in Bearbeitung']][$offer->status] ?? null;
@endphp

<x-layouts.premium :title="$offer->offer_number" :subtitle="collect([$customer?->company_name, $offer->created_at?->format('d.m.Y')])->filter()->implode(', ')" :back="route('warehouse.offers.index')" back-label="Angebote & Rechnungen">
    <x-slot:actions>
        @if ($backward && isset($nextStatuses[$backward[0]]))
            <form method="POST" action="{{ route('warehouse.offers.status', $offer) }}" data-confirm="{{ $backward[1] }}?|Der Status wird auf „{{ Ui::offerLabel($backward[0]) }}“ gesetzt.|{{ $backward[1] }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="status" value="{{ $backward[0] }}">
                <button class="btn" type="submit"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>{{ $backward[1] }}</button>
            </form>
        @endif
        @if ($forward && isset($nextStatuses[$forward[0]]))
            <form method="POST" action="{{ route('warehouse.offers.status', $offer) }}" @if ($forward[0] === Offer::STATUS_COMPLETED) data-confirm="Bestellung {{ $offer->offer_number }} abschließen?|Die Ware wird jetzt nach FIFO ausgebucht. Das lässt sich nicht rückgängig machen.|Abschließen" @endif>
                @csrf
                @method('PUT')
                <input type="hidden" name="status" value="{{ $forward[0] }}">
                <button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>{{ $forward[1] }}</button>
            </form>
        @endif
    </x-slot:actions>

    @if (! $nextStatuses)
        <div class="note"><i class="bi bi-check-lg" aria-hidden="true"></i><span>Diese Bestellung ist erledigt. Der Lagerbestand wurde bereits per FIFO gebucht.</span></div>
    @endif

    <div class="g2">
        <div class="stack">
            <x-offer-steps :offer="$offer" />

            <x-section title="Positionen">
                <table>
                    <thead><tr><th>Produkt</th><th class="right">Menge</th></tr></thead>
                    <tbody>
                        @foreach ($offer->items as $item)
                            <tr>
                                <td>@if ($item->product)<a class="rl" href="{{ Ui::productUrl($item->product) }}" data-row-link="{{ $item->product_name }} öffnen"><b>{{ $item->product_name }}</b></a>@else<b>{{ $item->product_name }}</b>@endif<small>{{ $item->product_code }}</small></td>
                                <td class="right num"><b>{{ Ui::quantity($item->quantity, $item->unit ?: $item->product?->unit) }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-section>

            @if (filled($offer->notes))
                <x-section title="Hinweis"><div class="row"><span class="g pw">{{ $offer->notes }}</span></div></x-section>
            @endif
        </div>

        <div class="stack">
            <x-offer-documents :offer="$offer" />

            <x-section title="Empfänger">
                <div class="row"><span class="g"><b>{{ $customer?->company_name ?: '—' }}</b><small>{{ $customer?->customer_number }}</small>@if ($address !== '')<small class="pw">{{ $address }}</small>@endif</span></div>
                <x-info label="Versandart">{{ $offer->shipping_method }}</x-info>
                @if ($offer->shipping_method === 'Lieferung')
                    <x-info label="Anzahl Kartons">{{ $offer->carton_count }}</x-info>
                @endif
            </x-section>

            <x-offer-history :entries="$history" />
            <x-offer-notes :offer="$offer" />
        </div>
    </div>
</x-layouts.premium>
