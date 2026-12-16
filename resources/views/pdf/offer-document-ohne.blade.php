<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 0; size: A4 portrait; }

        @font-face {
            font-family: 'GlacialPDF';
            font-style: normal;
            font-weight: 400;
            src: url("file://{{ public_path('fonts/glacial/GlacialIndifference-Regular.ttf') }}") format("truetype");
        }

        @font-face {
            font-family: 'GlacialPDF';
            font-style: normal;
            font-weight: 700;
            src: url("file://{{ public_path('fonts/glacial/GlacialIndifference-Bold.ttf') }}") format("truetype");
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 0;
            font-family: 'GlacialPDF', DejaVu Sans, sans-serif;
            background: #f4f0ed;
            color: #111;
        }

        .page {
            position: relative;
            width: 210mm;
            height: 297mm;
            background: #f4f0ed;
            page-break-after: always;
            overflow: hidden;
        }

        .page:last-child {
            page-break-after: auto;
        }

        .pdf-background {
            position: absolute;
            inset: 0;
            width: 210mm;
            height: 297mm;
            object-fit: cover;
            z-index: 0;
        }

        .content {
            position: relative;
            z-index: 1;
            padding: 22mm 20mm 18mm;
        }

        .title {
            font-size: 24pt;
            font-weight: 700;
            text-transform: uppercase;
            margin: 0 0 8mm;
        }

        .meta {
            font-size: 10.5pt;
            line-height: 1.4;
            margin-bottom: 8mm;
        }

        .customer {
            font-size: 10.5pt;
            line-height: 1.35;
            margin-bottom: 10mm;
        }

        table.items {
            width: 170mm;
            border-collapse: collapse;
            table-layout: fixed;
        }

        table.items th {
            background: #d2cbc7;
            font-size: 9.4pt;
            font-weight: 700;
            padding: 2.35mm 2mm;
            border-bottom: 1px solid #999;
            text-align: left;
            line-height: 1;
        }

        table.items td {
            font-size: 9.4pt;
            padding: 1.85mm 2mm;
            border-bottom: 1px solid #c8c0bc;
            vertical-align: top;
            line-height: 1.12;
        }

        table.items th:nth-child(1),
        table.items td:nth-child(1) {
            width: 70mm;
        }

        table.items th:nth-child(2),
        table.items td:nth-child(2) {
            width: 30mm;
            text-align: left;
        }

        table.items th:nth-child(3),
        table.items td:nth-child(3) {
            width: 34mm;
            text-align: left;
        }

        table.items th:nth-child(4),
        table.items td:nth-child(4) {
            width: 36mm;
            text-align: left;
        }

        table.items tr.empty-product-row td {
            border-bottom: 0;
        }

        table.items tr.shipping-row td {
            border-top: 1.3px solid #555;
            font-weight: 700;
        }

        .summary {
            position: absolute;
            right: 20mm;
            bottom: 28mm;
            width: 72mm;
            font-size: 11pt;
            background: rgba(244, 240, 237, .94);
            padding-top: 3mm;
        }

        .summary table {
            width: 100%;
            border-collapse: collapse;
        }

        .summary td {
            padding: 2mm 0;
            border-top: 1px solid #999;
        }

        .summary td:last-child {
            text-align: right;
            font-weight: 700;
        }

        .note {
            position: absolute;
            left: 20mm;
            bottom: 28mm;
            width: 82mm;
            font-size: 9.8pt;
            line-height: 1.35;
            background: rgba(244, 240, 237, .94);
            padding-top: 3mm;
        }

        .page-number {
            position: absolute;
            right: 20mm;
            bottom: 11mm;
            font-size: 8pt;
            color: #777;
        }
    </style>
</head>
<body>
@php
    $documentTitle = ($documentType ?? null) === 'invoice' ? 'INVOICE' : 'PRICE OFFER';
    $numberLabel = ($documentType ?? null) === 'invoice' ? 'INVOICE NR.:' : 'OFFER NR.:';

    $customerAddressLines = [];
    if ($offer->customer) {
        $customerAddressLines[] = $offer->customer->company_name ?? null;
        $customerAddressLines[] = $offer->customer->contact_person ?? null;

        $streetLine = trim((string) (($offer->customer->billing_street ?? '') . ' ' . ($offer->customer->billing_house_number ?? '')));
        $cityLine = trim((string) (($offer->customer->billing_postal_code ?? '') . ' ' . ($offer->customer->billing_city ?? '')));

        $additionLine = trim((string) ($offer->customer->billing_address_addition ?? ''));

        if ($streetLine !== '') $customerAddressLines[] = $streetLine;
        if ($cityLine !== '') $customerAddressLines[] = $cityLine;
        if (! empty($offer->customer->billing_country)) $customerAddressLines[] = $offer->customer->billing_country;

        if (count(array_filter($customerAddressLines)) <= 1 && ! empty($offer->customer->billing_address)) {
            $customerAddressLines = preg_split('/\R/u', trim((string) $offer->customer->billing_address));
            if ($additionLine !== '') array_unshift($customerAddressLines, $additionLine);
        } elseif ($additionLine !== '') {
            // ERP17: Adresszusatz nach Firmen-/Kundenname, vor der Straße.
            array_splice($customerAddressLines, 2, 0, [$additionLine]);
        }
    }

    $customerAddressLines = array_values(array_filter($customerAddressLines));

    $shippingGross = (($offer->shipping_method ?? null) === 'Lieferung')
        ? (float) ($offer->shipping_price_gross ?? 0)
        : 0.0;

    $items = $offer->items->values()->map(function ($item) {
        return (object) [
            'description' => $item->product_name ?? $item->description ?? ($item->product?->name ?? ''),
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'line_total' => (float) $item->line_total,
        ];
    });

    $explicitVat = $offer->vat_rate !== null;
    $documentAmounts = $explicitVat ? $offer->documentAmounts() : null;
    $taxRate = $explicitVat ? (int) $offer->vat_rate : 0;

    $shippingNet = $explicitVat
        ? $documentAmounts['shipping_net']
        : $shippingGross;

    // ERP E: Versandkosten als eigene fette Zeile mit Linie nach den Produkten.
    $hasShipping = $shippingGross > 0;
    $shippingAmount = round((float) $shippingNet, 2);
    $itemsTotal = round((float) $items->sum('line_total') + ($hasShipping ? $shippingAmount : 0.0), 2);

    $subtotal = $explicitVat
        ? $documentAmounts['net']
        : $itemsTotal;

    $taxAmount = $explicitVat
        ? $documentAmounts['vat']
        : 0.0;

    $grandTotal = $explicitVat
        ? $documentAmounts['total']
        : $itemsTotal;

    // Platz für zwei Leerzeilen + Versandzeile auf der letzten Seite reservieren.
    $pageItemsSource = $items;
    $items = $items->concat(collect($hasShipping ? array_fill(0, 3, (object) ['layout_reserve' => true]) : []))->values();

    $firstPageLimit = 12;
    $normalPageLimit = 17;
    $lastPageLimit = 12;

    $chunks = collect();
    $remaining = $items->values();

    $chunks->push($remaining->take($firstPageLimit)->values());
    $remaining = $remaining->slice($firstPageLimit)->values();

    while ($remaining->count() > $lastPageLimit) {
        $chunks->push($remaining->take($normalPageLimit)->values());
        $remaining = $remaining->slice($normalPageLimit)->values();
    }

    if ($remaining->count() > 0) {
        $chunks->push($remaining->values());
    }

    $chunks = $chunks->map(fn ($chunk) => $chunk->reject(fn ($item) => isset($item->layout_reserve))->values());
    $items = $pageItemsSource;

    // Zusätzlichen Platz für Netto- und MwSt.-Zeilen vorsehen.
    if ($explicitVat && $taxRate > 0 && $chunks->last()->count() + ($hasShipping ? 3 : 0) > 10) {
        $chunks->push(collect());
    }

    $pageCount = $chunks->count();
@endphp

@foreach ($chunks as $pageIndex => $pageItems)
    <div class="page">
        @if (! empty($backgroundDataUri))
            <img class="pdf-background" src="{{ $backgroundDataUri }}" alt="">
        @endif

        <div class="content">
            @if ($pageIndex === 0)
                <div class="title">{{ $documentTitle }}</div>

                <div class="meta">
                    <strong>{{ $numberLabel }}</strong> {{ $offer->offer_number }}<br>
                    @if (($documentType ?? null) === 'invoice')
                        {{-- ERP C: Rechnung nur mit festem Datum (wie Lieferschein) --}}
                        <strong>Date:</strong> {{ $offer->deliveryNoteDate()->format('d.m.Y') }}
                    @else
                        <strong>Valid until:</strong> {{ optional($offer->reserved_until)->format('d /m /Y - H:i') }}
                    @endif
                </div>

                <div class="customer">
                    @foreach ($customerAddressLines as $line)
                        {{ $line }}<br>
                    @endforeach
                </div>
            @else
                <div class="title">{{ $documentTitle }}</div>
                <div class="meta">
                    <strong>{{ $numberLabel }}</strong> {{ $offer->offer_number }}
                </div>
            @endif

            <table class="items">
                <thead>
                    <tr>
                        <th>PRODUCT</th>
                        <th>QUANTITY</th>
                        <th>PRICE</th>
                        <th>SUM</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pageItems as $item)
                        <tr>
                            <td>{{ $item->description }}</td>
                            <td>{{ \App\Support\GermanNumber::quantity($item->quantity) }}</td>
                            <td>{{ number_format((float) $item->unit_price, 2, ',', '.') }}€</td>
                            <td>{{ number_format((float) $item->line_total, 2, ',', '.') }}€</td>
                        </tr>
                    @endforeach

                    @if ($loop->last && $hasShipping)
                        @foreach (range(1, 2) as $emptyRow)
                            <tr class="empty-product-row"><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
                        @endforeach
                        <tr class="shipping-row">
                            <td class="shipping-label" colspan="3">Shipping costs</td>
                            <td class="shipping-amount">{{ number_format($shippingAmount, 2, ',', '.') }}€</td>
                        </tr>
                    @endif
                </tbody>
            </table>

            @if ($loop->last)
                <div class="note">
                    Please pay the full amount before<br>
                    the offer expires.
                </div>

                <div class="summary">
                    <table>
                        @if ($explicitVat && $taxRate > 0)
                            <tr>
                                <td>NET:</td>
                                <td>{{ number_format($subtotal, 2, ',', '.') }}€</td>
                            </tr>
                            <tr>
                                <td>VAT (19 %):</td>
                                <td>{{ number_format($taxAmount, 2, ',', '.') }}€</td>
                            </tr>
                        @endif
                        <tr>
                            <td>TOTAL:</td>
                            <td>{{ number_format($grandTotal, 2, ',', '.') }}€</td>
                        </tr>
                    </table>
                </div>
            @endif

            <div class="page-number">
                Seite {{ $pageIndex + 1 }} / {{ $pageCount }}
            </div>
        </div>
    </div>
@endforeach
</body>
</html>
