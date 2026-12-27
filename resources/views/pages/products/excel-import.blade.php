@php
    $showPreview = isset($preview, $previewToken);
    $actions = ['create' => ['Neu', 'ok'], 'update' => ['Aktualisieren', 'info'], 'restore' => ['Wiederherstellen', 'warn']];
@endphp

<x-import-page title="Produkte importieren" :back="route('products.index')" back-label="Produkte" :action="route('products.excel.import')" :preview="$showPreview" :export="route('products.excel.export')" columns="name | manufacturer_designation | serial_number | Verfügbare Menge (nur Anzeige) | unit | minimum_stock | supplier | description">
    <x-slot:fields>
        <x-field label="Importart" for="import_mode" name="import_mode" hint="Aktualisieren lässt Produkte, die in der Datei fehlen, unverändert. Synchronisieren bietet an, sie zu archivieren, und braucht einen vollständigen Export." required>
            <select id="import_mode" name="import_mode" class="in no-tomselect" required>
                <option value="update" @selected(old('import_mode', 'update') === 'update')>Aktualisieren, fehlende Produkte behalten</option>
                <option value="sync" @selected(old('import_mode') === 'sync')>Synchronisieren, entfernte Zeilen archivieren</option>
            </select>
        </x-field>
    </x-slot:fields>
    <x-slot:help>
        <li>Aktuelle Produkte exportieren und das Blatt „Produkte“ in Excel bearbeiten.</li>
        <li>Vorhandene Produkte werden über eine ausgeblendete ID erkannt, ohne ID über den eindeutigen Namen. Umbenennen ist dadurch möglich.</li>
        <li>Erlaubte Werte für unit: gram, liter, piece. Leere Zellen ändern nichts, Mindestbestand 0 wird übernommen.</li>
        <li>Die Spalte „Verfügbare Menge“ dient nur zur Anzeige und wird beim Import ignoriert. Preise und Lagermengen ändert der Import nicht.</li>
        <li>Zuerst kommt immer eine Vorschau, gespeichert wird erst nach dem Übernehmen.</li>
    </x-slot:help>

    @if ($showPreview)
        <form method="POST" action="{{ route('products.excel.import.confirm') }}">
            @csrf
            <input type="hidden" name="preview_token" value="{{ $previewToken }}">
            <div class="stack">
                <div class="note"><i class="bi bi-eye" aria-hidden="true"></i><span>Es wurde noch nichts gespeichert. Nur markierte Zeilen werden übernommen.@if ($preview['ignored_prices']) Das alte Blatt „Preisstaffeln“ wird ignoriert, Preise bleiben unverändert.@endif</span></div>

                <x-section title="Importvorschau" :sub="collect($preview['rows'])->where('action', 'create')->count().' neu, '.collect($preview['rows'])->where('action', 'update')->count().' vorhanden, '.collect($preview['rows'])->where('action', 'restore')->count().' wiederherzustellen'">
                    @if ($preview['rows'] !== [])
                        <table class="imp">
                            <thead><tr><th class="ck"><span class="vh">Übernehmen</span></th><th>Produktname</th><th class="right">Aktion</th></tr></thead>
                            <tbody>
                                @foreach ($preview['rows'] as $row)
                                    <tr>
                                        <td class="ck"><input class="chk" type="checkbox" name="selected_rows[]" value="{{ $row['line'] }}" checked aria-label="{{ $row['name'] }} übernehmen"></td>
                                        <td><b>{{ $row['name'] }}</b><small>Zeile {{ $row['line'] }}</small></td>
                                        <td class="right"><x-status :tone="$actions[$row['action']][1] ?? 'info'">{{ $actions[$row['action']][0] ?? 'Aktualisieren' }}</x-status></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="empty">Keine Produktzeilen ausgewertet.</div>
                    @endif
                </x-section>

                @if ($preview['mode'] === 'sync')
                    <x-section title="In Excel entfernte Produkte" sub="Standen im Export und fehlen jetzt. Später angelegte Produkte bleiben erhalten.">
                        @if ($preview['archives'] !== [])
                            <div class="pad stack">
                                <div class="ccs">
                                    @foreach ($preview['archives'] as $row)
                                        <label class="cc"><input class="chk" type="checkbox" name="archive_ids[]" value="{{ $row['id'] }}" checked><span>{{ $row['name'] }} archivieren</span></label>
                                    @endforeach
                                </div>
                                <x-field label="Zum Archivieren ARCHIVIEREN eingeben" for="archive_confirmation" name="archive_confirmation" class="schmal">
                                    <input class="in" id="archive_confirmation" name="archive_confirmation" autocomplete="off" placeholder="ARCHIVIEREN">
                                </x-field>
                            </div>
                        @else
                            <div class="empty">Keine zu archivierenden Produkte.</div>
                        @endif
                    </x-section>
                @endif
            </div>
            <x-save-bar :cancel="route('products.excel.import.form')" label="Auswahl übernehmen" />
        </form>
    @endif
</x-import-page>
