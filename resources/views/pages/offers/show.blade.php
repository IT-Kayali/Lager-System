<x-layouts.premium title="Angebotsvorschau" subtitle="Angebot anzeigen, Status ändern und PDFs öffnen.">
    @if (session('success')) <div class="premium-alert">{{ session('success') }}</div> @endif
    @if (session('error')) <div class="premium-alert" data-csp-style="s-b2a82328">{{ session('error') }}</div> @endif

    <div class="offer-preview-layout">
        <section class="premium-card offer-preview-main">
            <div class="premium-toolbar">
                <div><h2 data-csp-style="s-90f6599a">{{ $offer->offer_number }}</h2><div class="premium-muted" data-csp-style="s-c38d12ec"><span>{{ $offer->customer?->company_name }}</span><span>·</span><x-customer-group-badge :group="$offer->customer?->group" /><span>·</span><span>{{ $offer->templateLabel() }}</span>@if (filled($offer->hellocash_invoice_number))<span>·</span><span title="Nur intern – wird nicht auf PDFs angezeigt">HelloCash-Rechnungsnr.: <strong>{{ $offer->hellocash_invoice_number }}</strong></span>@endif</div></div>
                <div data-csp-style="s-09adedd2">
                    <a href="{{ route('offers.pdf', [$offer, 'offer']) }}" target="_blank" class="premium-btn gold"><i class="bi bi-file-earmark-pdf"></i> Angebot PDF</a>
                    <a href="{{ route('offers.pdf', [$offer, 'invoice']) }}" target="_blank" class="premium-btn"><i class="bi bi-receipt"></i> Rechnung PDF</a>
                    <a href="{{ route('offers.pdf', [$offer, 'delivery-note']) }}" target="_blank" class="premium-btn"><i class="bi bi-truck"></i> Lieferschein PDF</a>
                    <a href="{{ route('offers.pdf', [$offer, 'customer-delivery-note']) }}" target="_blank" class="premium-btn" title="Ohne interne Angaben"><i class="bi bi-file-earmark-person"></i> Kundenlieferschein PDF</a>
                    @php
                        $canEditOffer = ! $offer->isFinal()
                            && (auth()->user()?->isManager() || (auth()->user()?->isSales() && $offer->status === \App\Models\Offer::STATUS_OFFER));
                    @endphp
                    @if ($canEditOffer) <a href="{{ route('offers.edit', $offer) }}" class="premium-btn"><i class="bi bi-pencil"></i> Bearbeiten</a> @endif
                    @if (auth()->user()?->isManager()) <form method="POST" action="{{ route('offers.destroy', $offer) }}" data-confirm="Angebot wirklich löschen?">@csrf @method('DELETE')<button class="premium-btn" type="submit" data-csp-style="s-3ef31e4d"><i class="bi bi-trash"></i> Löschen</button></form> @endif
                </div>
            </div>

            @if (auth()->user()?->isManager() && ! $offer->isFinal())
                <form method="POST" action="{{ route('offers.status', $offer) }}" data-csp-style="s-d9fcbe51">@csrf @method('PUT')<div class="premium-form-grid"><div class="premium-form-field"><label>Status ändern</label><select name="status" class="premium-select">@foreach (['offer'=>'Angebot','in_progress'=>'In Bearbeitung','ready'=>'Abholbereit','completed'=>'Erledigt','cancelled'=>'Storniert','reservation_expired'=>'Reservierung abgelaufen'] as $value=>$label)<option value="{{ $value }}" @selected($offer->status === $value)>{{ $label }}</option>@endforeach</select></div><div class="premium-form-field" data-csp-style="s-1e496597"><button class="premium-btn gold" type="submit"><i class="bi bi-arrow-repeat"></i> Status speichern</button></div></div></form>
            @elseif (auth()->user()?->isSales() && $offer->status === \App\Models\Offer::STATUS_OFFER)
                <form method="POST" action="{{ route('offers.status', $offer) }}" data-csp-style="s-d9fcbe51">@csrf @method('PUT')
                    <input type="hidden" name="status" value="{{ \App\Models\Offer::STATUS_IN_PROGRESS }}">
                    <button class="premium-btn gold" type="submit"><i class="bi bi-box-arrow-right"></i> An Lager übergeben</button>
                </form>
            @else
                <div data-csp-style="s-d9fcbe51"><span class="premium-badge ok">Status: {{ $offer->statusLabel() }}</span>@if(auth()->user()?->isSales() && $offer->status !== \App\Models\Offer::STATUS_OFFER)<span class="premium-muted" data-csp-style="s-69c60917">An Lager übergeben · nicht mehr bearbeitbar</span>@endif</div>
            @endif

            <div class="premium-table-wrap"><table class="premium-table"><thead><tr><th>Produkt</th><th>Menge</th><th>Preisstufe</th><th>Einzelpreis</th><th>Summe</th></tr></thead><tbody>@foreach ($offer->items as $item)<tr><td><strong>{{ $item->product_name }}</strong><div class="premium-muted">{{ $item->product_code }}</div></td><td>{{ \App\Support\GermanNumber::format($item->quantity) }} {{ $item->product?->unitLabel('de') ?? '—' }}</td><td><span class="premium-badge ok">{{ $item->tier_label }}</span></td><td>{{ \App\Support\GermanNumber::format($item->unit_price) }} €</td><td>{{ \App\Support\GermanNumber::format($item->line_total) }} €</td></tr>@endforeach</tbody></table></div>
            @if ($offer->vat_rate !== null)
                @php
                    $amounts = $offer->documentAmounts();
                @endphp

                <div class="offer-price-summary">
                    <span class="premium-muted">Warensumme</span>
                    <strong>{{ \App\Support\GermanNumber::format($amounts['goods_net']) }} €</strong>
                </div>

                @if ($offer->vat_rate > 0)
                    <div class="offer-price-summary">
                        <span class="premium-muted">19 % MwSt. auf Waren</span>
                        <strong>{{ \App\Support\GermanNumber::format($amounts['goods_vat']) }} €</strong>
                    </div>
                @endif

                @if ($amounts['shipping_gross'] > 0)
                    <div class="offer-price-summary">
                        <span class="premium-muted">Versand (brutto)</span>
                        <strong>{{ \App\Support\GermanNumber::format($amounts['shipping_gross']) }} €</strong>
                    </div>
                @endif

                <div class="offer-price-summary">
                    <span>Gesamtbetrag</span>
                    <strong>{{ \App\Support\GermanNumber::format($amounts['total']) }} €</strong>
                </div>
            @else
                <div data-csp-style="s-761d63a5">Gesamt: {{ \App\Support\GermanNumber::format($offer->total) }} €</div>
            @endif
        </section>

        <aside class="premium-card offer-notes-sidebar">
            <div class="offer-notes-header">
                <div class="offer-notes-title-row">
                    <span class="offer-notes-icon"><i class="bi bi-chat-left-text"></i></span>
                    <div><h3>Interne Notizen</h3><div class="premium-muted">Nur intern · nicht auf PDFs</div></div>
                </div>
                <span class="premium-badge">{{ $offer->internalNotes->count() }}</span>
            </div>

            <form method="POST" action="{{ route('offer-notes.store', $offer) }}" class="offer-note-form">@csrf
                <label for="internal-note">Notiz hinzufügen</label>
                <textarea id="internal-note" name="note" rows="5" maxlength="5000" required placeholder="Interne Information eingeben …">{{ old('note') }}</textarea>
                @error('note') <div data-csp-style="s-a9fa6bb5">{{ $message }}</div> @enderror
                <div class="offer-note-author"><i class="bi bi-person"></i> <strong>{{ auth()->user()?->name }}</strong> · Datum & Uhrzeit automatisch</div>
                <button class="premium-btn gold offer-note-submit" type="submit"><i class="bi bi-plus-lg"></i> Notiz hinzufügen</button>
            </form>

            <div class="offer-notes-feed">
                @forelse ($offer->internalNotes as $note)
                    <article class="offer-note-item"><div class="offer-note-avatar">{{ mb_strtoupper(mb_substr($note->user?->name ?? '?', 0, 1)) }}</div><div class="offer-note-content"><strong>{{ $note->user?->name ?? 'Gelöschter Benutzer' }}</strong><div class="offer-note-time"><i class="bi bi-clock"></i> {{ $note->created_at->format('d.m.Y') }} · {{ $note->created_at->format('H:i') }} Uhr</div><div class="offer-note-text">{{ $note->note }}</div></div></article>
                @empty
                    <div class="offer-notes-empty"><i class="bi bi-chat-square-text"></i><span>Noch keine internen Notizen.</span></div>
                @endforelse
            </div>
        </aside>
    </div>

    <x-offer-history :entries="$history" />

</x-layouts.premium>