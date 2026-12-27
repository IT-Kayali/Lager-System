{{-- Interne Notizen: nur für Mitarbeiter, nie auf PDFs. --}}
@props(['offer'])
<x-section id="interne-notizen" title="Interne Notizen" sub="Nur intern, erscheint nicht auf PDFs">
    @forelse ($offer->internalNotes as $note)
        <div class="row nt"><span class="av" aria-hidden="true">{{ mb_strtoupper(mb_substr($note->user?->name ?? '?', 0, 1)) }}</span><span class="g pw">{{ $note->note }}<small>{{ $note->user?->name ?? 'Gelöschter Benutzer' }}, {{ $note->created_at->format('d.m.Y, H:i') }} Uhr</small></span></div>
    @empty
        <div class="row"><span class="g v">Noch keine internen Notizen.</span></div>
    @endforelse
    <form class="pad" method="POST" action="{{ route('offer-notes.store', $offer) }}" data-dirty>
        @csrf
        <textarea id="internal-note" class="in" name="note" rows="3" maxlength="5000" required aria-label="Neue interne Notiz" placeholder="Notiz schreiben">{{ old('note') }}</textarea>
        @error('note')<p class="er" role="alert">{{ $message }}</p>@enderror
        <div class="fact"><button class="btn" type="submit">Notiz speichern</button></div>
    </form>
</x-section>
