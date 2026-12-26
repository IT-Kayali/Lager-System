<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Jahresübersicht {{ $year }}</title>
    <style>
        @page { margin: 12mm 12mm 14mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.6pt; color: #1f2937; }
        h1 { font-size: 15pt; margin: 0; }
        h2 { font-size: 10pt; margin: 3.5mm 0 1.5mm 0; padding-bottom: 0.8mm; border-bottom: 1pt solid #1f2937; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; vertical-align: top; padding: 1mm 1.3mm; }
        .data th { background: #eeeae0; border-bottom: 0.8pt solid #9ca3af; font-weight: bold; }
        .data td { border-bottom: 0.4pt solid #e5e7eb; }
        .data tr.sum td { border-top: 0.9pt solid #1f2937; border-bottom: none; font-weight: bold; background: #f6f3ea; }
        .data tr.empty td { color: #9ca3af; }
        .nowrap { white-space: nowrap; }
        .header td { padding: 0; vertical-align: middle; }
        .logo { max-height: 15mm; max-width: 55mm; }
        .kpis { margin-top: 3mm; }
        .kpis td { width: 16.6%; padding: 2mm 2.2mm; border: 0.6pt solid #e5dcc0; background: #fbf9f3; }
        .kpis span { display: block; color: #6b7280; font-size: 6.8pt; }
        .kpis strong { display: block; font-size: 10.5pt; margin-top: 0.6mm; }
        .chart { margin-top: 1mm; table-layout: fixed; }
        .chart td { text-align: center; vertical-align: bottom; padding: 0 1.2mm; width: 8.33%; }
        .chart tr.chart-bars td { height: 24mm; }
        .chart .bar { background: #d4ad16; width: 100%; }
        .chart .value { font-size: 6pt; color: #4b5563; padding-bottom: 0.6mm; }
        .chart tr.chart-labels td { vertical-align: top; font-size: 6.6pt; color: #4b5563; padding-top: 0.8mm; border-top: 0.6pt solid #9ca3af; }
        .months td, .months th { padding: 0.75mm 1.3mm; }
        .compact th, .compact td { padding: 0.8mm 1mm; font-size: 6.8pt; }
        .two-col td.col { width: 50%; padding: 0; vertical-align: top; }
        .two-col td.col-left { padding-right: 3mm; }
        .two-col td.col-right { padding-left: 3mm; }
        .page-break { page-break-before: always; }
        .footnote { margin-top: 3mm; font-size: 6.6pt; color: #6b7280; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        /* Alle verkauften Produkte */
        .unit-banner { margin-top: 1mm; background: #2b2a26; color: #ffffff; }
        .unit-banner td { padding: 2mm 3mm; vertical-align: middle; }
        .unit-banner .unit-name { font-size: 10.5pt; font-weight: bold; }
        .unit-banner .unit-name span { color: #d4ad16; }
        .unit-banner .unit-meta { text-align: right; font-size: 7.4pt; color: #e5e1d3; }
        .unit-banner .unit-meta strong { color: #ffffff; font-size: 8.6pt; }
        .products th { background: #f3efe2; color: #4b4636; font-size: 6.4pt; text-transform: uppercase; letter-spacing: 0.2pt; padding: 1.3mm 1.6mm; border-bottom: 0.8pt solid #d4ad16; }
        .products td { padding: 0.5mm 1.6mm; font-size: 6.9pt; line-height: 1.15; border-bottom: 0.3pt solid #ece8dc; }
        .products tr.alt td { background: #faf8f2; }
        .products td.rank { color: #8a8270; }
        .products .badge { display: inline-block; width: 4.2mm; text-align: center; border-radius: 2mm; background: #d4ad16; color: #ffffff; font-weight: bold; font-size: 6.2pt; }
        .products td.name { font-weight: bold; color: #1f2937; }
        .products td.qty { font-weight: bold; }
        .products td.share { color: #6b7280; }
        .products tr.unit-sum td { border-top: 0.9pt solid #2b2a26; border-bottom: none; font-weight: bold; background: #f3efe2; padding: 1.3mm 1.6mm; }
        .unit-gap { height: 5mm; }
    </style>
</head>
<body>
@php
    $money = fn ($value) => \App\Support\GermanNumber::format($value).' €';
    $quantity = fn ($value) => \App\Support\GermanNumber::quantity($value);
    $units = $service->orderedUnits(array_merge(['gram', 'liter', 'piece'], array_keys($totals['units'])));
    $maxNet = max((float) $totals['max_month_net'], 0.01);
    $shortMonths = [1 => 'Jan', 2 => 'Feb', 3 => 'Mär', 4 => 'Apr', 5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Dez'];
    $unitLine = fn (array $values) => collect($units)->filter(fn ($unit) => ($values[$unit] ?? 0) != 0)->map(fn ($unit) => $quantity($values[$unit]).' '.$service->unitLabel($unit))->implode(' · ') ?: '0';
@endphp

<table class="header">
    <tr>
        <td>
            <h1>Jahresübersicht Verkauf {{ $year }}</h1>
            <div class="muted">{{ $companyName }} · Erstellt am {{ $generated_at->format('d.m.Y H:i') }}</div>
        </td>
        @if ($logoDataUri)
            <td style="text-align: right;"><img class="logo" src="{{ $logoDataUri }}" alt=""></td>
        @endif
    </tr>
</table>

<table class="kpis">
    <tr>
        <td><span>Bestellungen</span><strong>{{ \App\Support\GermanNumber::quantity($totals['orders']) }}</strong></td>
        <td><span>Warenwert netto</span><strong>{{ $money($totals['goods_net']) }}</strong></td>
        <td><span>Versand netto</span><strong>{{ $money($totals['shipping_net']) }}</strong></td>
        <td><span>MwSt.</span><strong>{{ $money($totals['vat']) }}</strong></td>
        <td><span>Brutto gesamt</span><strong>{{ $money($totals['gross']) }}</strong></td>
        <td><span>Menge</span><strong>{{ $unitLine($totals['units']) }}</strong></td>
    </tr>
</table>

<h2>Warenwert netto je Monat</h2>
<table class="chart">
    <tr class="chart-bars">
        @foreach ($months as $month)
            <td>
                @if ($month['goods_net'] > 0)
                    <div class="value">{{ \App\Support\GermanNumber::format($month['goods_net'], 0) }}</div>
                    <div class="bar" style="height: {{ max(0.6, round(20 * $month['goods_net'] / $maxNet, 2)) }}mm;"></div>
                @endif
            </td>
        @endforeach
    </tr>
    <tr class="chart-labels">
        @foreach ($months as $month)
            <td>{{ $shortMonths[$month['month']] }}</td>
        @endforeach
    </tr>
</table>

<h2>Monatsübersicht</h2>
<table class="data months">
    <thead>
        <tr>
            <th>Monat</th>
            <th>Bestellungen</th>
            <th>Kunden</th>
            <th>Warenwert netto</th>
            <th>Versand netto</th>
            <th>MwSt.</th>
            <th>Brutto gesamt</th>
            <th>Ø Bestellwert netto</th>
            @foreach ($units as $unit)
                <th>Menge {{ $service->unitLabel($unit) }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($months as $month)
            <tr class="{{ $month['orders'] === 0 ? 'empty' : '' }}">
                <td>{{ $month['label'] }}</td>
                <td>{{ $month['orders'] }}</td>
                <td>{{ $month['customers'] }}</td>
                <td class="nowrap">{{ $money($month['goods_net']) }}</td>
                <td class="nowrap">{{ $money($month['shipping_net']) }}</td>
                <td class="nowrap">{{ $money($month['vat']) }}</td>
                <td class="nowrap">{{ $money($month['gross']) }}</td>
                <td class="nowrap">{{ $money($month['average_net']) }}</td>
                @foreach ($units as $unit)
                    <td class="nowrap">{{ $quantity($month['units'][$unit] ?? 0) }}</td>
                @endforeach
            </tr>
        @endforeach
        <tr class="sum">
            <td>Jahr {{ $year }}</td>
            <td>{{ $totals['orders'] }}</td>
            <td></td>
            <td class="nowrap">{{ $money($totals['goods_net']) }}</td>
            <td class="nowrap">{{ $money($totals['shipping_net']) }}</td>
            <td class="nowrap">{{ $money($totals['vat']) }}</td>
            <td class="nowrap">{{ $money($totals['gross']) }}</td>
            <td class="nowrap">{{ $money($totals['average_net']) }}</td>
            @foreach ($units as $unit)
                <td class="nowrap">{{ $quantity($totals['units'][$unit] ?? 0) }}</td>
            @endforeach
        </tr>
    </tbody>
</table>
<div class="footnote">
    Grundlage: erledigte Bestellungen mit vereinbarten Preisen; Monat nach Dokumentdatum (letzte Bearbeitung, sonst Erstellung).
    Versand nur bei Lieferung, MwSt. nur bei Bestellungen mit MwSt. Mengen: Gramm in kg umgerechnet. Kunden = verschiedene Kunden im Monat.
</div>

<div class="page-break"></div>

<h2>Warenwert netto je Kategorie</h2>
<table class="data compact">
    <thead>
        <tr>
            <th>Kategorie</th>
            @foreach ($shortMonths as $short)
                <th>{{ $short }}</th>
            @endforeach
            <th>Jahr</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($categories['revenue'] as $row)
            <tr>
                <td>{{ $row['category'] }}</td>
                @foreach ($row['months'] as $value)
                    <td class="nowrap">{{ $value != 0 ? \App\Support\GermanNumber::format($value, 0) : '–' }}</td>
                @endforeach
                <td class="nowrap"><strong>{{ \App\Support\GermanNumber::format($row['total'], 0) }}</strong></td>
            </tr>
        @empty
            <tr class="empty"><td colspan="14">Keine Verkäufe im Jahr {{ $year }}.</td></tr>
        @endforelse
    </tbody>
</table>
<div class="footnote">Beträge in Euro, gerundet auf ganze Euro; genaue Werte in der Excel-Datei.</div>

<table class="two-col">
    <tr>
        <td class="col col-left">
            <h2>Top 10 Produkte</h2>
            <table class="data compact">
                <thead><tr><th>#</th><th>Produkt</th><th>Menge</th><th>Warenwert netto</th><th>Best.</th></tr></thead>
                <tbody>
                    @forelse (array_slice($top_products, 0, 10) as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row['product_name'] }}</td>
                            <td class="nowrap">{{ $quantity($row['quantity']) }} {{ $row['unit_label'] }}</td>
                            <td class="nowrap">{{ $money($row['revenue']) }}</td>
                            <td>{{ $row['orders'] }}</td>
                        </tr>
                    @empty
                        <tr class="empty"><td colspan="5">Keine Verkäufe.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td>
        <td class="col col-right">
            <h2>Top 10 Kunden</h2>
            <table class="data compact">
                <thead><tr><th>#</th><th>Kunde</th><th>Best.</th><th>Warenwert netto</th><th>Brutto</th></tr></thead>
                <tbody>
                    @forelse (array_slice($top_customers, 0, 10) as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $row['company_name'] }}</td>
                            <td>{{ $row['orders'] }}</td>
                            <td class="nowrap">{{ $money($row['goods_net']) }}</td>
                            <td class="nowrap">{{ $money($row['gross']) }}</td>
                        </tr>
                    @empty
                        <tr class="empty"><td colspan="5">Keine Verkäufe.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td>
    </tr>
</table>

<h2>Filialausgänge je Monat (ausgegeben)</h2>
<table class="data compact">
    <thead>
        <tr>
            <th>Filiale</th>
            <th>Einheit</th>
            @foreach ($shortMonths as $short)
                <th>{{ $short }}</th>
            @endforeach
            <th>Jahr</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($branches['counts'] as $count)
            <tr>
                <td>{{ $count['branch'] }}</td>
                <td class="muted">Ausgänge</td>
                @foreach ($count['months'] as $value)
                    <td>{{ $value ?: '–' }}</td>
                @endforeach
                <td><strong>{{ $count['total'] }}</strong></td>
            </tr>
            @foreach (collect($branches['quantity'])->where('branch', $count['branch']) as $row)
                <tr>
                    <td></td>
                    <td>{{ $row['unit_label'] }}</td>
                    @foreach ($row['months'] as $value)
                        <td class="nowrap">{{ $value != 0 ? $quantity($value) : '–' }}</td>
                    @endforeach
                    <td class="nowrap"><strong>{{ $quantity($row['total']) }}</strong></td>
                </tr>
            @endforeach
        @endforeach
    </tbody>
</table>
<div class="footnote">Monat nach Ausgabedatum. Filialausgänge sind interne Warenbewegungen und nicht im Verkaufsumsatz enthalten.</div>

{{-- Alle verkauften Produkte: je Einheit (kg, L, Stück), nach verkaufter Menge absteigend. --}}
<div class="page-break"></div>
<h2>Alle verkauften Produkte {{ $year }}</h2>
<div class="footnote" style="margin: 0 0 2mm 0;">
    Verkaufte Mengen und Warenwert netto (vereinbarte Preise) aus erledigten Bestellungen, je Einheit nach Menge sortiert – von der größten zur kleinsten.
</div>
@forelse ($products as $group)
    @php
        $groupRevenue = (float) $group['revenue'];
    @endphp
    <table class="unit-banner">
        <tr>
            <td class="unit-name">Einheit <span>{{ $group['unit_label'] }}</span></td>
            <td class="unit-meta">
                {{ count($group['rows']) }} {{ count($group['rows']) === 1 ? 'Produkt' : 'Produkte' }}
                · Menge <strong>{{ $quantity($group['quantity']) }} {{ $group['unit_label'] }}</strong>
                · Warenwert netto <strong>{{ $money($group['revenue']) }}</strong>
            </td>
        </tr>
    </table>
    <table class="data products">
        <thead>
            <tr>
                <th style="width: 7%;">Platz</th>
                <th style="width: 39%;">Produkt</th>
                <th style="width: 15%;">Menge</th>
                <th style="width: 15%;">Warenwert netto</th>
                <th style="width: 12%;">Umsatzanteil</th>
                <th style="width: 12%;">Bestellungen</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($group['rows'] as $index => $row)
                <tr class="{{ $index % 2 === 1 ? 'alt' : '' }}">
                    <td class="rank">
                        @if ($index < 3)
                            <span class="badge">{{ $index + 1 }}</span>
                        @else
                            {{ $index + 1 }}
                        @endif
                    </td>
                    <td class="name">{{ $row['product_name'] }}</td>
                    <td class="qty nowrap">{{ $quantity($row['quantity']) }} {{ $row['unit_label'] }}</td>
                    <td class="nowrap">{{ $money($row['revenue']) }}</td>
                    @php($share = $groupRevenue > 0 ? 100 * $row['revenue'] / $groupRevenue : null)
                    <td class="share nowrap">{{ $share === null ? '–' : ($share > 0 && $share < 0.05 ? '< 0,1 %' : \App\Support\GermanNumber::format($share, 1).' %') }}</td>
                    <td>{{ $row['orders'] }}</td>
                </tr>
            @endforeach
            <tr class="unit-sum">
                <td></td>
                <td>Summe {{ $group['unit_label'] }}</td>
                <td class="nowrap">{{ $quantity($group['quantity']) }} {{ $group['unit_label'] }}</td>
                <td class="nowrap">{{ $money($group['revenue']) }}</td>
                <td class="nowrap">100 %</td>
                <td></td>
            </tr>
        </tbody>
    </table>
    <div class="unit-gap"></div>
@empty
    <div class="muted">Keine Verkäufe im Jahr {{ $year }}.</div>
@endforelse
</body>
</html>
