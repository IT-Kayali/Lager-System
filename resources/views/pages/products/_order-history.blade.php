<x-section title="Bestellverlauf" sub="Angebote und Bestellungen mit diesem Produkt">
    @if ($orderHistory->isNotEmpty())
        <table class="order-history">
            <thead><tr><th>Bestellung</th><th class="right">Menge</th><th>Status</th><th class="md">Letzte Statusänderung</th></tr></thead>
            <tbody>
                @foreach ($orderHistory as $order)
                    <tr>
                        <td><a class="rl" href="{{ route($orderHistoryRoute, $order) }}" data-row-link="Bestellung {{ $order->offer_number }} öffnen"><b class="num">{{ $order->offer_number }}</b></a><small>{{ $order->customer?->company_name ?: '—' }}</small></td>
                        <td class="right num">@foreach ($order->items->groupBy('unit') as $unit => $items)<span class="kt1">{{ \App\Support\Ui::quantity($items->sum('quantity'), $unit) }}</span>@endforeach</td>
                        <td><x-offer-status :status="$order->status" /></td>
                        <td class="md num">{{ $order->status_changed_at?->format('d.m.Y, H:i') ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($orderHistory->hasPages())
            {{ $orderHistory->links() }}
        @endif
    @else
        <div class="empty">Noch keine Bestellungen vorhanden.</div>
    @endif
</x-section>
