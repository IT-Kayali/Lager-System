@props(['offer'])
<x-section title="Dokumente">
    @foreach (\App\Support\OfferDocuments::for($offer) as $document)
        <a class="row" href="{{ $document['url'] }}" target="_blank" rel="noopener"><i class="bi bi-{{ $document['icon'] }}" aria-hidden="true"></i><span class="g">{{ $document['label'] }}</span><span class="v">PDF</span></a>
    @endforeach
</x-section>
