<section class="premium-card">
    <div class="section-head">
        <div>
            <h2 class="preview-title">Bestellverlauf</h2>

            <p class="premium-muted">
                Angebote und Bestellungen, in denen dieses Produkt enthalten ist.
            </p>
        </div>

        <span class="premium-code">
            {{ $orderHistory->total() }}
            {{ $orderHistory->total() === 1 ? 'Eintrag' : 'Einträge' }}
        </span>
    </div>

    @if ($orderHistory->isNotEmpty())
        <div class="premium-table-wrap erp-list-table-shell">
            <table class="premium-table offers-modern-table">
                <thead>
                    <tr>
                        <th>Bestellung</th>
                        <th>Kunde</th>
                        <th>Menge</th>
                        <th>Status</th>
                        <th>Letzte Statusänderung</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($orderHistory as $order)
                        @php
                            $quantities = $order->items
                                ->groupBy('unit')
                                ->map(fn ($items) => $items->sum('quantity'));

                            $historyUnitLabels = [
                                'gram' => 'Gramm',
                                'liter' => 'Liter',
                                'piece' => 'Stück',
                            ];

                            $historyStatusClass = match ($order->status) {
                                \App\Models\Offer::STATUS_OFFER => 'status-unified-offer',
                                \App\Models\Offer::STATUS_IN_PROGRESS => 'status-unified-progress',
                                \App\Models\Offer::STATUS_READY => 'status-unified-ready',
                                \App\Models\Offer::STATUS_COMPLETED => 'status-unified-completed',
                                \App\Models\Offer::STATUS_CANCELLED => 'status-unified-cancelled',
                                \App\Models\Offer::STATUS_RESERVATION_EXPIRED => 'status-unified-expired',
                                default => '',
                            };
                        @endphp

                        <tr>
                            <td>
                                <a href="{{ route($orderHistoryRoute, $order) }}">
                                    <strong>{{ $order->offer_number }}</strong>
                                </a>

                                <div class="premium-muted">
                                    {{ $order->created_at?->format('d.m.Y H:i') ?? '—' }}
                                </div>
                            </td>

                            <td>
                                <strong>
                                    {{ $order->customer?->company_name ?: '—' }}
                                </strong>

                                @if ($order->customer?->customer_number)
                                    <div class="premium-muted">
                                        {{ $order->customer->customer_number }}
                                    </div>
                                @endif
                            </td>

                            <td>
                                @foreach ($quantities as $unit => $quantity)
                                    <div>
                                        <strong>
                                            {{ \App\Support\GermanNumber::format($quantity, 3) }}
                                            {{ $historyUnitLabels[$unit] ?? $unit }}
                                        </strong>
                                    </div>
                                @endforeach
                            </td>

                            <td>
                                <span class="offer-status-pill {{ $historyStatusClass }}">
                                    {{ $order->statusLabel() }}
                                </span>
                            </td>

                            <td>
                                {{ $order->status_changed_at?->format('d.m.Y H:i') ?? '—' }}
                            </td>

                            <td>
                                <a
                                    class="premium-icon-btn"
                                    href="{{ route($orderHistoryRoute, $order) }}"
                                    title="Bestellung ansehen"
                                    aria-label="Bestellung ansehen"
                                >
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($orderHistory->hasPages())
            <div class="erp-list-pagination">
                {{ $orderHistory->links() }}
            </div>
        @endif
    @else
        <div class="product-empty">
            <i class="bi bi-receipt" aria-hidden="true"></i>

            <strong>Noch keine Bestellungen vorhanden.</strong>

            <span>
                Für dieses Produkt sind keine Bestellungen in deinem Zugriffsbereich vorhanden.
            </span>
        </div>
    @endif
</section>
