<x-layouts.premium title="Angebote & Rechnungen" subtitle="Lageransicht für Bestellungen ab dem Status In Bearbeitung.">
    @if (session('success'))
        <div class="premium-alert">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="premium-alert" data-csp-style="s-0b92fcc8">
            {{ session('error') }}
        </div>
    @endif

    <div class="premium-alert" data-csp-style="s-d9fcbe51">
        <strong>Lager-Arbeitsansicht:</strong>
        Hier werden nur Bestellungen ab „In Bearbeitung“ angezeigt. Du kannst die Bestellung ansehen, den Status im Lagerprozess weiterführen und den Lieferschein öffnen.
    </div>

    @php
        $hasWarehouseOfferFilters = ! empty($search)
            || ($searchField ?? 'all') !== 'all'
            || ($exact ?? false)
            || ! empty($selectedStatus);
    @endphp

    <section class="erp-list-toolbar">
        <div class="erp-list-filter-card">
            <form method="GET" action="{{ route('warehouse.offers.index') }}" class="erp-list-filter-form">
                <div class="erp-list-search">
                    <i class="bi bi-search"></i>
                    <input name="search" value="{{ $search ?? '' }}" class="premium-input" placeholder="Angebot, Kunde oder Produkt suchen...">
                </div>

                <select name="search_field" class="premium-select erp-list-select" aria-label="Suchfeld auswählen">
                    <option value="all" @selected(($searchField ?? 'all') === 'all')>Alle</option>
                    <option value="number" @selected(($searchField ?? 'all') === 'number')>Angebotsnummer</option>
                    <option value="customer" @selected(($searchField ?? 'all') === 'customer')>Kunde</option>
                    <option value="customer_number" @selected(($searchField ?? 'all') === 'customer_number')>Kundennummer</option>
                    <option value="product" @selected(($searchField ?? 'all') === 'product')>Produkt</option>
                </select>

                <select name="status" class="premium-select erp-list-select" aria-label="Lagerstatus filtern">
                    <option value="">Alle Lagerstatus</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($selectedStatus ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <label class="erp-list-exact">
                    <input type="checkbox" name="exact" value="1" @checked($exact ?? false)>
                    <span>Exakter Wert</span>
                </label>

                <button class="premium-btn" type="submit"><i class="bi bi-search"></i> Suchen</button>

                @if ($hasWarehouseOfferFilters)
                    <a href="{{ route('warehouse.offers.index') }}" class="premium-btn"><i class="bi bi-x-lg"></i> Zurücksetzen</a>
                @endif
            </form>
        </div>
    </section>

    <section class="erp-list-card">
        <div class="premium-table-wrap erp-list-table-shell">
            <table class="premium-table warehouse-offers-table">
                <thead>
                    <tr>
                        <th>Angebot</th>
                        <th>Kunde</th>
                        <th>Status</th>
                        <th>Positionen</th>
                        <th>Versandart</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($offers as $offer)
                        @php
                            $statusClass = match ($offer->status) {
                                \App\Models\Offer::STATUS_IN_PROGRESS => 'progress',
                                \App\Models\Offer::STATUS_READY => 'ready',
                                \App\Models\Offer::STATUS_COMPLETED => 'completed',
                                default => 'neutral',
                            };

                            $unifiedStatusClass = match ($offer->status) {
                                \App\Models\Offer::STATUS_IN_PROGRESS => 'status-unified-progress',
                                \App\Models\Offer::STATUS_READY => 'status-unified-ready',
                                \App\Models\Offer::STATUS_COMPLETED => 'status-unified-completed',
                                default => '',
                            };
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('warehouse.offers.show', $offer) }}" class="warehouse-offer-link">
                                    <i class="bi bi-receipt-cutoff"></i>
                                    {{ $offer->offer_number }}
                                </a>
                                <div class="premium-muted">{{ $offer->created_at?->format('d.m.Y H:i') }}</div>
                                @if ($offer->updated_at && $offer->created_at && $offer->updated_at->format('YmdHi') > $offer->created_at->format('YmdHi'))
                                    <div class="premium-muted">Bearbeitet: {{ $offer->updated_at->format('d.m.Y H:i') }}</div>
                                @endif
                            </td>

                            <td>
                                <strong>{{ $offer->customer?->company_name ?: '—' }}</strong>
                                <div class="premium-muted">
                                    {{ $offer->customer?->customer_number ?: '—' }}
                                    @if ($offer->customer?->delivery_city || $offer->customer?->billing_city)
                                        · {{ $offer->customer?->delivery_city ?: $offer->customer?->billing_city }}
                                    @endif
                                </div>
                            </td>

                            <td><span class="warehouse-status-badge {{ $statusClass }} {{ $unifiedStatusClass }}">{{ $offer->statusLabel() }}</span></td>
                            <td><span class="premium-code">{{ $offer->items->count() }}</span></td>
                            <td>
                                <strong>{{ $offer->shipping_method ?: '—' }}</strong>
                                @if ($offer->shipping_method === 'Lieferung' && $offer->carton_count)
                                    <div class="premium-muted">{{ $offer->carton_count }} Kartons</div>
                                @endif
                            </td>
                            <td>
                                <div class="premium-actions">
                                    <a class="premium-icon-btn" href="{{ route('warehouse.offers.show', $offer) }}" title="Bestellung ansehen"><i class="bi bi-eye"></i></a>
                                    <a class="premium-icon-btn" href="{{ route('warehouse.offers.delivery-note', $offer) }}" target="_blank" title="Lieferschein öffnen"><i class="bi bi-truck"></i></a>
                                    <a class="premium-icon-btn" href="{{ route('warehouse.offers.customer-delivery-note', $offer) }}" target="_blank" title="Kundenlieferschein öffnen (ohne interne Angaben)"><i class="bi bi-file-earmark-person"></i></a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="erp-list-empty">
                                    <i class="bi bi-box-seam"></i>
                                    <strong>Keine Lagerangebote gefunden.</strong>
                                    <span>Passe die Filter an oder warte auf eine Übergabe aus dem Verkauf.</span>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="erp-list-pagination">{{ $offers->links() }}</div>
    </section>


</x-layouts.premium>