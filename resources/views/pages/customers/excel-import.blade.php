@php($showPreview = isset($preview, $previewToken))

<x-import-page title="Kunden importieren" :back="route('customers.index')" back-label="Kunden" :action="route('customers.excel.import')" :preview="$showPreview" :export="route('customers.excel.export')" accept=".xlsx" :columns="implode(' | ', array_keys(\App\Support\CustomerExcelImportPlan::COLUMNS))">
    <x-slot:help>
        <li>Kunden exportieren, das Blatt „Kunden“ in Excel bearbeiten und wieder hochladen.</li>
        <li>Kunde ändern: Kundennummer unverändert lassen. Neuer Kunde: Zeile mit leerer Kundennummer, Firmenname und Kundengruppe sind Pflicht.</li>
        <li>Leere Zellen ändern nichts. Zum Löschen eines Werts den Kunden im System bearbeiten.</li>
        <li>Ohne Lieferadresse gilt die Rechnungsadresse. Die Kundengruppe muss genau so heißen wie im System, Ländervorwahl z. B. +49|DE oder DE.</li>
        <li>Kunden werden nie gelöscht. Seit dem Export geänderte Kunden werden nicht überschrieben, Guthaben und Bestellungen ändert der Import nicht.</li>
    </x-slot:help>

    @if ($showPreview)
        @php($rows = collect($preview['rows']))
        <form method="POST" action="{{ route('customers.excel.import.confirm') }}">
            @csrf
            <input type="hidden" name="preview_token" value="{{ $previewToken }}">
            <div class="stack">
                <div class="note"><i class="bi bi-eye" aria-hidden="true"></i><span>Es wurde noch nichts gespeichert. Nur markierte Zeilen werden übernommen.</span></div>
                @unless ($preview['has_baseline'])
                    <div class="note w"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>Die Datei stammt nicht aus einem Kunden-Export. Änderungen anderer Benutzer seit dem Export können deshalb nicht erkannt werden.</span></div>
                @endunless

                <x-section title="Importvorschau" :sub="$rows->where('action', 'create')->count().' neu, '.$rows->where('action', 'update')->count().' geändert, '.$preview['unchanged'].' unverändert'">
                    @if ($rows->isNotEmpty())
                        <table class="imp">
                            <thead><tr><th class="ck"><span class="vh">Übernehmen</span></th><th>Firma</th><th class="md">Geänderte Felder</th><th class="right">Aktion</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    @php($changed = $row['action'] === 'create' ? 'alle' : implode(', ', $row['changed_labels']))
                                    <tr>
                                        <td class="ck"><input class="chk" type="checkbox" name="selected_rows[]" value="{{ $row['line'] }}" checked aria-label="{{ $row['name'] }} übernehmen"></td>
                                        <td><b>{{ $row['name'] }}</b><small>{{ $row['customer_number'] ?? 'Nummer wird vergeben' }}, Zeile {{ $row['line'] }}</small><small class="sm">Felder: {{ $changed }}</small></td>
                                        <td class="md">{{ $changed }}</td>
                                        <td class="right"><x-status :tone="$row['action'] === 'create' ? 'ok' : 'info'">{{ $row['action'] === 'create' ? 'Neu' : 'Geändert' }}</x-status></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="empty">Keine Änderungen gefunden.</div>
                    @endif
                </x-section>
            </div>
            @if ($rows->isNotEmpty())
                <x-save-bar :cancel="route('customers.excel.import.form')" label="Auswahl übernehmen" />
            @else
                <div class="save"><a class="btn" href="{{ route('customers.excel.import.form') }}">Andere Datei</a></div>
            @endif
        </form>
    @endif
</x-import-page>
