@php
    $canEditOffer = $offer->isEditableBy(auth()->user());
@endphp
<x-menu label="Aktionen für Angebot {{ $offer->offer_number }}">
    <a href="{{ route('offers.show', $offer) }}"><i class="bi bi-eye" aria-hidden="true"></i>Ansehen</a>
    @foreach (\App\Support\OfferDocuments::for($offer) as $document)
        <a class="nurh" href="{{ $document['url'] }}" target="_blank" rel="noopener"><i class="bi bi-{{ $document['icon'] }}" aria-hidden="true"></i>{{ $document['label'] }} PDF</a>
    @endforeach
    @if ($canEditOffer)
        <a href="{{ route('offers.edit', $offer) }}"><i class="bi bi-pencil" aria-hidden="true"></i>Bearbeiten</a>
        <hr>
        <form method="POST" action="{{ route('offers.cancel', $offer) }}" data-confirm="Angebot {{ $offer->offer_number }} stornieren?|Die Reservierung wird freigegeben.">
            @csrf
            <button class="bad" type="submit"><i class="bi bi-x-lg" aria-hidden="true"></i>Stornieren</button>
        </form>
    @endif
    @if (auth()->user()?->isManager())
        <form method="POST" action="{{ route('offers.destroy', $offer) }}" data-confirm="Angebot {{ $offer->offer_number }} wirklich löschen?|Offene Reservierungen werden dadurch freigegeben. Erledigte Angebote mit FIFO-Abbuchung bleiben geschützt.">
            @csrf
            @method('DELETE')
            <button class="bad" type="submit"><i class="bi bi-trash" aria-hidden="true"></i>Löschen</button>
        </form>
    @endif
</x-menu>
