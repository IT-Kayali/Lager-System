<x-section id="customer-revenue" title="Umsatz und gekaufte Produkte" sub="Nur erledigte Verkäufe">
    <x-slot:actions>
        <form method="GET" action="{{ route('customers.show', $customer) }}">
            <select id="revenue_year" name="revenue_year" class="in no-tomselect" data-search="false" data-auto-submit aria-label="Zeitraum">
                <option value="all" @selected($selectedRevenueYear === 'all')>Gesamter Zeitraum</option>
                @foreach ($revenueYears as $year)
                    <option value="{{ $year }}" @selected($selectedRevenueYear === $year)>{{ $year }}</option>
                @endforeach
            </select>
        </form>
    </x-slot:actions>

    @if ($revenueProductSales->isNotEmpty())
        <div class="units">
            <x-status tone="mute">{{ $completedSalesCount }} {{ $completedSalesCount === 1 ? 'Kauf' : 'Käufe' }}</x-status>
            <x-status tone="mute">{{ $revenueProductCount }} {{ $revenueProductCount === 1 ? 'Produkt' : 'Produkte' }}</x-status>
            @foreach ($revenueQuantitySummary as $quantityGroup)
                <x-status tone="info">{{ \App\Support\Ui::quantity($quantityGroup['quantity'], $quantityGroup['unit']) }}</x-status>
            @endforeach
        </div>
        <table>
            <thead><tr><th>Produkt</th><th class="right">Menge</th><th class="right md">Käufe</th><th class="right">Warenwert</th></tr></thead>
            <tbody>
                @foreach ($revenueProductSales as $productSale)
                    @php($soldProduct = $revenueProducts[$productSale['product_id']] ?? null)
                    <tr>
                        <td>@if ($soldProduct)<a class="rl" href="{{ \App\Support\Ui::productUrl($soldProduct) }}" data-row-link="{{ $productSale['product_name'] }} öffnen"><b>{{ $productSale['product_name'] }}</b></a>@else<b>{{ $productSale['product_name'] }}</b>@endif<small>{{ $productSale['product_code'] }}</small></td>
                        <td class="right num">{{ \App\Support\Ui::quantity($productSale['quantity'], $productSale['unit']) }}</td>
                        <td class="right num md">{{ $productSale['sales_count'] }}</td>
                        <td class="right num"><b>{{ \App\Support\Ui::money($productSale['revenue']) }}</b></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="pad"><div class="sum tot"><span>Gesamter Warenwert</span><span class="num">{{ \App\Support\Ui::money($customerRevenue) }}</span></div></div>
    @else
        <div class="empty">Keine erledigten Käufe in diesem Zeitraum.</div>
    @endif
</x-section>
