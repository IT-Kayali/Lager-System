@php
    $offerUrl = route('offers.show', $offer);
    $amounts = $offer->documentAmounts();
    // Alte Angebote ohne Dokumentberechnung zeigen wie bisher nur die Warensumme.
    $offerTotal = $offer->vat_rate !== null ? $amounts['total'] : (float) $offer->total;
    $reservedUntil = match (true) {
        $offer->status === \App\Models\Offer::STATUS_OFFER && $offer->reserved_until !== null => $offer->reserved_until->format('d.m.Y, H:i'),
        $offer->isReservationActive() => 'ohne Ablauf',
        default => '—',
    };
@endphp
<tr>
    <td class="m"><a class="rl" href="{{ $offerUrl }}" data-row-link="Angebot {{ $offer->offer_number }} öffnen"><b>{{ $offer->customer?->company_name ?: '—' }}</b></a><small class="num">{{ $offer->offer_number }}@if ($offer->customer?->customer_number), {{ $offer->customer->customer_number }}@endif</small></td>
    <td class="md num" title="{{ $offer->created_at?->format('d.m.Y H:i') }}">{{ $offer->created_at?->format('d.m.Y') }}</td>
    <td><x-offer-status :status="$offer->status" /></td>
    <td class="lg">{{ $offer->shipping_method ?: '—' }}</td>
    <td class="xl num">{{ $reservedUntil }}</td>
    <td class="right num"><b>{{ \App\Support\Ui::money($offerTotal) }}</b>@if (abs($offerTotal - (float) $offer->total) >= 0.005)<small class="lg">Waren {{ \App\Support\Ui::money($offer->total) }}</small>@endif</td>
    <td class="dc"><span>@foreach (\App\Support\OfferDocuments::for($offer) as $document)<a class="btn ic plain" href="{{ $document['url'] }}" target="_blank" rel="noopener" title="{{ $document['label'] }} PDF" aria-label="{{ $document['label'] }} PDF zu {{ $offer->offer_number }}"><i class="bi bi-{{ $document['icon'] }}" aria-hidden="true"></i></a>@endforeach</span></td>
    <td class="act">@include('pages.offers._menu', ['offer' => $offer])</td>
</tr>
