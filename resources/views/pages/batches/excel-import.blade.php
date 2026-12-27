@php
    use App\Support\GermanNumber;

    $showPreview = isset($preview, $previewToken);
    $rows = collect($preview['rows'] ?? []);
@endphp

<x-import-page title="Chargen importieren" :back="route('batches.index')" back-label="Chargen & FIFO" :action="route('batches.excel.import')" :preview="$showPreview" :export="route('batches.excel.export')" columns="batch_number | product | quantity | expires_at | received_at">
    <x-slot:help>
        <li>Aktuelle Chargen exportieren und im Blatt „Chargen“ Mengen oder Daten ändern.</li>
        <li>Vorhandene Chargen werden über eine ausgeblendete ID erkannt, sonst über die Batchnummer. Neue Chargen brauchen ein vorhandenes, aktives Produkt.</li>
        <li>Mengen als 12,500 oder 12.500 (höchstens drei Nachkommastellen), Datum als TT.MM.JJJJ oder JJJJ-MM-TT.</li>
        <li>Leere Datumsfelder ändern nichts, bei neuen Chargen wird das Ablaufdatum berechnet. Entfernte Zeilen löschen keine Chargen.</li>
        <li>Die Vorschau zeigt alte Menge, neue Menge und Differenz. Mengenänderungen werden als Lagerbewegung gespeichert.</li>
    </x-slot:help>

    @if ($showPreview)
        <form method="POST" action="{{ route('batches.excel.import.confirm') }}">
            @csrf
            <input type="hidden" name="preview_token" value="{{ $previewToken }}">
            <div class="stack">
                <div class="note"><i class="bi bi-eye" aria-hidden="true"></i><span>Es wurde noch nichts gespeichert. Nur markierte Zeilen werden übernommen.</span></div>

                <x-section title="Importvorschau" :sub="$rows->where('action', 'create')->count().' neu, '.$rows->where('action', 'update')->count().' geändert, '.$rows->where('action', 'unchanged')->count().' unverändert'">
                    @if ($rows->isNotEmpty())
                        <table class="imp">
                            <thead><tr><th class="ck"><span class="vh">Übernehmen</span></th><th>Produkt</th><th class="right md">Alte Menge</th><th class="right">Neue Menge</th><th class="right">Differenz</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr @class(['aus' => $row['action'] === 'unchanged'])>
                                        <td class="ck"><input class="chk" type="checkbox" name="selected_rows[]" value="{{ $row['line'] }}" @checked($row['action'] !== 'unchanged') aria-label="Charge {{ $row['batch_number'] }} übernehmen"></td>
                                        <td><b>{{ $row['product_name'] }}</b><small>{{ $row['batch_number'] ?: 'Nummer automatisch' }}, Zeile {{ $row['line'] }}</small></td>
                                        <td class="right num md">{{ GermanNumber::quantity($row['old_quantity']) }}</td>
                                        <td class="right num">{{ GermanNumber::quantity($row['quantity']) }}</td>
                                        <td class="right"><x-status :tone="match (true) { $row['action'] === 'create' => 'ok', (float) $row['quantity_delta'] > 0 => 'ok', (float) $row['quantity_delta'] < 0 => 'bad', $row['action'] === 'update' => 'info', default => 'mute' }">{{ match (true) { $row['action'] === 'create' => 'Neu', $row['action'] === 'unchanged' => 'Unverändert', (float) $row['quantity_delta'] === 0.0 => 'Geändert', default => ((float) $row['quantity_delta'] > 0 ? '+' : '').GermanNumber::quantity($row['quantity_delta']) } }}</x-status></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="empty">Die Datei enthält keine Chargenzeilen.</div>
                    @endif
                </x-section>

                <x-section title="Mengenänderung bestätigen" sub="Nur nötig, wenn markierte Zeilen den Lagerbestand ändern">
                    <div class="pad">
                        <x-field label="Zur Bestätigung BESTAND eingeben" for="stock_confirmation" name="stock_confirmation" class="schmal">
                            <input id="stock_confirmation" name="stock_confirmation" class="in" autocomplete="off" placeholder="BESTAND">
                        </x-field>
                    </div>
                </x-section>
            </div>
            <x-save-bar :cancel="route('batches.excel.import.form')" label="Auswahl übernehmen" />
        </form>
    @endif
</x-import-page>
