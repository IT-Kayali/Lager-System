<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Kundenauszug {{ $customer->customer_number }}</title>
    <style>
        @page { margin: 18mm 14mm 20mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #1f2937; }
        h1 { font-size: 16pt; margin: 0 0 2mm 0; }
        h2 { font-size: 11.5pt; margin: 7mm 0 2.5mm 0; padding-bottom: 1mm; border-bottom: 1.2pt solid #1f2937; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { text-align: left; vertical-align: top; padding: 1.3mm 1.6mm; }
        .data th { background: #f3f4f6; border-bottom: 0.8pt solid #9ca3af; font-weight: bold; }
        .data td { border-bottom: 0.4pt solid #e5e7eb; }
        .fields td { padding: 1mm 1.6mm; border-bottom: 0.4pt solid #e5e7eb; }
        .fields td.label { width: 38mm; color: #6b7280; }
        .order { margin-top: 4.5mm; }
        .order-head { background: #e5e7eb; }
        .order-head td { padding: 1.8mm 1.6mm; font-weight: bold; }
        .order-head td span { font-weight: normal; }
        .order-sum td { border-bottom: none; font-weight: bold; }
        .summary td { padding: 1.2mm 1.6mm; border-bottom: 0.4pt solid #e5e7eb; }
        .summary td.label { width: 60mm; }
        .neg { color: #b91c1c; }
        .pos { color: #15803d; }
        .nowrap { white-space: nowrap; }
        .spaced { margin-top: 4mm; }
    </style>
</head>
<body>
@php
    $money = fn ($value) => \App\Support\GermanNumber::format($value).' €';
    $signed = fn ($value) => ((float) $value > 0 ? '+' : '').\App\Support\GermanNumber::format($value).' €';
    $quantity = fn ($value) => \App\Support\CustomerProfileExport::quantity($value);
    $showCustomer = in_array(\App\Support\CustomerProfileExport::SECTION_CUSTOMER, $sections, true);
    $showOrders = in_array(\App\Support\CustomerProfileExport::SECTION_ORDERS, $sections, true);
    $statusLabels = \App\Models\Offer::STATUS_LABELS;
@endphp

<h1>Kundenauszug</h1>
<div class="muted">
    {{ $customer->company_name }} · {{ $customer->customer_number }}<br>
    Zeitraum: {{ $rangeLabel }} · Erstellt am {{ $generated_at->format('d.m.Y H:i') }}
    @if ($showOrders)
        <br>Bestellstatus: {{ collect($statuses)->map(fn ($status) => $statusLabels[$status] ?? $status)->implode(', ') }}
    @endif
</div>

@if ($showCustomer)
    <h2>Kundendaten</h2>
    <table class="fields">
        @foreach ($customerFields as [$label, $value])
            @if ($value !== '')
                <tr><td class="label">{{ $label }}</td><td>{{ $value }}</td></tr>
            @endif
        @endforeach
    </table>
@endif

@if ($showOrders)
    <h2>Bestellverlauf</h2>

    @forelse ($orders as $order)
        <div class="order">
            <table class="data">
                <thead>
                <tr class="order-head">
                    <td colspan="6">
                        {{ $order['number'] }} · {{ $order['date'] }} · {{ $order['status_label'] }}
                        @if ($order['completed_at']) <span>· erledigt am {{ $order['completed_at'] }}</span>@endif
                        @if ($order['cancelled_at']) <span>· storniert am {{ $order['cancelled_at'] }}</span>@endif
                        @if ($order['shipping_method'] !== '') <span>· {{ $order['shipping_method'] }}</span>@endif
                    </td>
                </tr>
                    <tr>
                        <th>Pos.</th>
                        <th>Produkt</th>
                        <th>Menge</th>
                        <th>Einheit</th>
                        <th>Einzelpreis</th>
                        <th>Gesamt</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($order['items'] as $item)
                        <tr>
                            <td>{{ $item['position'] }}</td>
                            <td>{{ $item['name'] }}@if ($item['code'] !== '')<br><span class="muted">{{ $item['code'] }}</span>@endif</td>
                            <td class="nowrap">{{ $quantity($item['quantity']) }}</td>
                            <td>{{ $item['unit'] }}</td>
                            <td class="nowrap">{{ $money($item['unit_price']) }}</td>
                            <td class="nowrap">{{ $money($item['line_total']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">Keine Positionen.</td></tr>
                    @endforelse
                    @if ($order['shipping_gross'] > 0)
                        <tr><td></td><td colspan="4">Versandkosten (brutto)</td><td class="nowrap">{{ $money($order['shipping_gross']) }}</td></tr>
                    @endif
                    <tr class="order-sum">
                        <td></td>
                        <td colspan="5">
                            Netto {{ $money($order['net']) }} · MwSt. ({{ $order['vat_rate'] }} %) {{ $money($order['vat']) }} · Gesamt {{ $money($order['total']) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    @empty
        <p class="muted">Keine Bestellungen für diese Auswahl.</p>
    @endforelse

    <h2>Zusammenfassung Bestellungen</h2>
    <table class="summary">
        <tr><td class="label">Anzahl Bestellungen</td><td>{{ $orders->count() }}</td></tr>
        <tr><td class="label">Anzahl Positionen</td><td>{{ $order_totals['items'] }}</td></tr>
        <tr><td class="label">Summe Netto</td><td>{{ $money($order_totals['net']) }}</td></tr>
        <tr><td class="label">Summe MwSt.</td><td>{{ $money($order_totals['vat']) }}</td></tr>
        <tr><td class="label"><strong>Summe Gesamt</strong></td><td><strong>{{ $money($order_totals['total']) }}</strong></td></tr>
    </table>
@endif

@if ($wallet !== null)
    <h2>Kundenguthaben</h2>
    <table class="summary">
        @if ($from)
            <tr><td class="label">Saldo zu Beginn ({{ $from->format('d.m.Y') }})</td><td>{{ $signed($wallet['opening']) }}</td></tr>
        @endif
        <tr><td class="label">Gutschriften im Zeitraum</td><td>{{ $signed($wallet['credits']) }}</td></tr>
        <tr><td class="label">Belastungen im Zeitraum</td><td>{{ $signed($wallet['debits']) }}</td></tr>
        <tr><td class="label"><strong>Saldo zum Ende des Zeitraums</strong></td><td><strong>{{ $signed($wallet['closing']) }}</strong></td></tr>
        @if ($to)
            <tr><td class="label">Aktueller Saldo</td><td>{{ $signed($wallet['current']) }}</td></tr>
        @endif
    </table>

    <table class="data spaced">
        <thead>
            <tr>
                <th>Datum</th>
                <th>Art</th>
                <th>Bestellung</th>
                <th>Betrag</th>
                <th>Saldo danach</th>
                <th>Notiz</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($wallet['transactions'] as $transaction)
                <tr>
                    <td class="nowrap">{{ $transaction['date'] }}</td>
                    <td>{{ $transaction['type_label'] }}</td>
                    <td>{{ $transaction['offer_number'] ?? '—' }}</td>
                    <td class="nowrap {{ $transaction['amount'] < 0 ? 'neg' : 'pos' }}">{{ $signed($transaction['amount']) }}</td>
                    <td class="nowrap">{{ $signed($transaction['balance_after']) }}</td>
                    <td>{{ $transaction['note'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Keine Guthabenbuchungen im Zeitraum.</td></tr>
            @endforelse
        </tbody>
    </table>
@endif
</body>
</html>
