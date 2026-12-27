@php
    use App\Models\Offer;
    use App\Support\Ui;

    $isManager = (bool) auth()->user()?->isManager();
    $isSales = (bool) auth()->user()?->isSales();
    $canEditOffer = $offer->isEditableBy(auth()->user());
    $handedOver = $isSales && in_array($offer->status, [Offer::STATUS_IN_PROGRESS, Offer::STATUS_READY], true);

    $nextStep = [
        Offer::STATUS_OFFER => [Offer::STATUS_IN_PROGRESS, 'An Lager übergeben'],
        Offer::STATUS_IN_PROGRESS => [Offer::STATUS_READY, 'Als abholbereit melden'],
        Offer::STATUS_READY => [Offer::STATUS_COMPLETED, 'Bestellung abschließen'],
    ][$offer->status] ?? null;
    if ($isSales && $offer->status !== Offer::STATUS_OFFER) {
        $nextStep = null;
    }
    $previousStep = $isManager ? ([
        Offer::STATUS_IN_PROGRESS => [Offer::STATUS_OFFER, 'Zurück an Verkauf'],
        Offer::STATUS_READY => [Offer::STATUS_IN_PROGRESS, 'Zurück in Bearbeitung'],
    ][$offer->status] ?? null) : null;

    $amounts = $offer->documentAmounts();
@endphp

<x-layouts.premium :title="$offer->offer_number" :subtitle="collect([$offer->customer?->company_name, $offer->created_at?->format('d.m.Y')])->filter()->implode(', ')" :back="route('offers.index')" back-label="Angebote & Rechnungen">
    <x-slot:actions>
        @if ($isManager || $canEditOffer)
            <x-menu label="Weitere Aktionen" :plain="false">
                @if ($isManager && ! $offer->isFinal())
                    <button type="button" data-dialog-open="offer-status"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Status ändern</button>
                @endif
                @if ($canEditOffer)
                    <form method="POST" action="{{ route('offers.cancel', $offer) }}" data-confirm="Angebot {{ $offer->offer_number }} stornieren?|Die Reservierung wird freigegeben.">
                        @csrf
                        <button class="bad" type="submit"><i class="bi bi-x-lg" aria-hidden="true"></i>Stornieren</button>
                    </form>
                @endif
                @if ($isManager)
                    <form method="POST" action="{{ route('offers.destroy', $offer) }}" data-confirm="Angebot {{ $offer->offer_number }} wirklich löschen?|Offene Reservierungen werden dadurch freigegeben. Erledigte Angebote mit FIFO-Abbuchung bleiben geschützt.">
                        @csrf
                        @method('DELETE')
                        <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
                    </form>
                @endif
            </x-menu>
        @endif
        @if ($previousStep)
            <form method="POST" action="{{ route('offers.status', $offer) }}" data-confirm="{{ $previousStep[1] }}?|Der Status wird auf „{{ Ui::offerLabel($previousStep[0]) }}“ gesetzt.|{{ $previousStep[1] }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="status" value="{{ $previousStep[0] }}">
                <button class="btn" type="submit"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>{{ $previousStep[1] }}</button>
            </form>
        @endif
        @if ($canEditOffer)
            <a class="btn" href="{{ route('offers.edit', $offer) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
        @endif
        @if ($nextStep)
            <form method="POST" action="{{ route('offers.status', $offer) }}" @if ($nextStep[0] === Offer::STATUS_COMPLETED) data-confirm="Bestellung {{ $offer->offer_number }} abschließen?|Die Ware wird jetzt nach FIFO ausgebucht. Das lässt sich nicht rückgängig machen.|Abschließen" @endif>
                @csrf
                @method('PUT')
                <input type="hidden" name="status" value="{{ $nextStep[0] }}">
                <button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>{{ $nextStep[1] }}</button>
            </form>
        @endif
    </x-slot:actions>

    @if ($handedOver)
        <div class="note"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>An das Lager übergeben, vom Verkauf nicht mehr bearbeitbar.</span></div>
    @endif

    <div class="g2">
        <div class="stack">
            <x-offer-steps :offer="$offer" />

            <x-section title="Positionen">
                <table>
                    <thead><tr><th>Produkt</th><th class="right">Menge</th><th class="md">Preisstufe</th><th class="right md">Einzelpreis</th><th class="right">Summe</th></tr></thead>
                    <tbody>
                        @foreach ($offer->items as $item)
                            <tr>
                                <td>@if ($item->product)<a class="rl" href="{{ Ui::productUrl($item->product) }}" data-row-link="{{ $item->product_name }} öffnen"><b>{{ $item->product_name }}</b></a>@else<b>{{ $item->product_name }}</b>@endif<small>{{ $item->product_code }}</small></td>
                                <td class="right num">{{ Ui::quantity($item->quantity, $item->unit ?: $item->product?->unit) }}</td>
                                <td class="md">{{ $item->tier_label ?: '—' }}</td>
                                <td class="right num md">{{ Ui::money($item->unit_price) }}</td>
                                <td class="right num">@if ((float) $item->line_total > 0){{ Ui::money($item->line_total) }}@else<x-status tone="bad">0,00 €</x-status>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="pad summe">
                    @if ($offer->vat_rate !== null)
                        <div class="sum offer-price-summary"><span>Warensumme</span><span class="num">{{ Ui::money($amounts['goods_net']) }}</span></div>
                        @if ($offer->vat_rate > 0)
                            <div class="sum offer-price-summary"><span>19 % MwSt. auf Waren</span><span class="num">{{ Ui::money($amounts['goods_vat']) }}</span></div>
                        @endif
                        @if ($amounts['shipping_gross'] > 0)
                            <div class="sum offer-price-summary"><span>Versand (brutto)</span><span class="num">{{ Ui::money($amounts['shipping_gross']) }}</span></div>
                        @endif
                        <div class="sum tot offer-price-summary"><span>Gesamtbetrag</span><span class="num">{{ Ui::money($amounts['total']) }}</span></div>
                    @else
                        <div class="sum tot"><span>Gesamt</span><span class="num">{{ Ui::money($offer->total) }}</span></div>
                    @endif
                </div>
            </x-section>

            @if (filled($offer->notes))
                <x-section title="Notiz auf dem Dokument"><div class="row"><span class="g pw">{{ $offer->notes }}</span></div></x-section>
            @endif
        </div>

        <div class="stack">
            <x-offer-documents :offer="$offer" />

            <x-section title="Kunde">
                @if ($offer->customer)
                    <a class="row" href="{{ route('customers.show', $offer->customer) }}"><span class="g"><b>{{ $offer->customer->company_name }}</b><small>{{ collect([$offer->customer->customer_number, $offer->customer->billing_city ?: $offer->customer->city])->filter()->implode(', ') }}</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                @endif
                <div class="row"><span class="g v">Kundengruppe</span><x-customer-group-badge :group="$offer->customer?->group" /></div>
                @if ($offer->isReservationActive())
                    <x-info :label="$offer->status === Offer::STATUS_OFFER ? 'Reserviert bis' : 'Reserviert'">{{ $offer->status === Offer::STATUS_OFFER && $offer->reserved_until ? $offer->reserved_until->format('d.m.Y, H:i') : 'ohne Ablauf' }}</x-info>
                @endif
                <x-info label="Versandart">{{ $offer->shipping_method }}</x-info>
                @if ($offer->shipping_method === 'Lieferung')
                    <x-info label="Anzahl Kartons">{{ $offer->carton_count }}</x-info>
                @endif
                <x-info label="PDF-Vorlage">{{ $offer->templateLabel() }}</x-info>
                <x-info label="HelloCash-Rechnungsnr." title="Nur intern, erscheint nicht auf PDFs">{{ $offer->hellocash_invoice_number }}</x-info>
            </x-section>

            <x-offer-history :entries="$history" />
            <x-offer-notes :offer="$offer" />
        </div>
    </div>

    @if ($isManager && ! $offer->isFinal())
        <dialog id="offer-status">
            <h2>Status ändern</h2>
            <form method="POST" action="{{ route('offers.status', $offer) }}">
                @csrf
                @method('PUT')
                <div class="f">
                    <label for="offer-status-field">Neuer Status</label>
                    <select id="offer-status-field" class="in no-tomselect" name="status">
                        @foreach (Offer::STATUSES as $statusKey)
                            <option value="{{ $statusKey }}" @selected($offer->status === $statusKey)>{{ Offer::STATUS_LABELS[$statusKey] }}</option>
                        @endforeach
                    </select>
                    <p class="hint">„Erledigt“ bucht die Ware nach FIFO aus. „Storniert“ und „Reservierung abgelaufen“ geben sie wieder frei.</p>
                </div>
                <div class="a"><button type="button" class="btn" data-dialog-close="offer-status">Abbrechen</button><button type="submit" class="btn pri">Status speichern</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.premium>
