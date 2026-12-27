@php
    use App\Support\GermanNumber;

    $showPreview = isset($preview);
    $rows = $preview['rows'] ?? [];
    $price = fn (mixed $value): string => $value === null ? 'Nicht verkaufbar' : GermanNumber::format($value, 5).' €';
@endphp

<x-import-page title="Preise importieren" :back="route('prices.index')" back-label="Preise" :action="route('prices.excel.import')" :preview="$showPreview">
    <x-slot:fields>
        <x-field label="Kundengruppe" for="price-import-group" name="customer_group_id" required>
            <select name="customer_group_id" id="price-import-group" class="in no-tomselect" required>
                <option value="all" @selected(old('customer_group_id', 'all') === 'all')>Alle Kundengruppen</option>
                @foreach ($groups as $group)
                    <option value="{{ $group->id }}" @selected((string) old('customer_group_id') === (string) $group->id)>{{ $group->name }}</option>
                @endforeach
            </select>
        </x-field>
    </x-slot:fields>
    <x-slot:help>
        <li>Auf der Seite <a class="ul" href="{{ route('prices.index') }}">Preise</a> eine aktuelle Vorlage für eine oder alle Kundengruppen herunterladen.</li>
        <li>Im Standardformat nur die Spalte price bearbeiten, im Kompaktformat nur die hellen Preisfelder. Beide Formate werden automatisch erkannt.</li>
        <li>Preise müssen größer als 0 sein. Nur im aktuellen Kompaktexport schaltet ein geleertes Preisfeld den bisherigen Preis nach Bestätigung ab, sonst werden leere Zellen ignoriert.</li>
        <li>Mengenregeln und nicht enthaltene Produkte bleiben erhalten.</li>
        <li>Die Vorschau gilt 30 Minuten, danach die Datei neu hochladen.</li>
    </x-slot:help>

    @if ($showPreview)
        <div class="stack">
            <div class="note"><i class="bi bi-eye" aria-hidden="true"></i><span>Es wurde noch nichts gespeichert. Nur markierte Zeilen werden übernommen. Die Vorschau gilt 30 Minuten.</span></div>
            @if ($rows === [])
                <x-section title="Importvorschau"><div class="empty">Keine Änderungen gefunden. Bitte die Preisfelder ausfüllen und erneut hochladen.</div></x-section>
                <div class="save"><a class="btn" href="{{ route('prices.excel.import.form') }}">Andere Datei</a></div>
            @else
                <form method="POST" id="erp-price-import-confirm" action="{{ route('prices.excel.import.confirm') }}" data-begin-url="{{ route('prices.excel.import.begin') }}" data-batch-url="{{ route('prices.excel.import.batch') }}" data-success-url="{{ route('prices.index') }}">
                    @csrf
                    <input type="hidden" name="preview_token" value="{{ $previewToken }}">
                    <x-section title="Importvorschau" :sub="count($rows).(count($rows) === 1 ? ' geänderter Preis' : ' geänderte Preise')">
                        <table class="imp">
                            <thead><tr><th class="ck"><span class="vh">Übernehmen</span></th><th>Produkt</th><th class="md">Kundengruppe</th><th class="md">Preisbereich</th><th class="right">Vorher</th><th class="right">Neu</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr>
                                        <td class="ck"><input type="checkbox" class="chk erp-price-import-row" value="{{ $row['line'] }}" checked aria-label="{{ $row['product'] }}, {{ $row['label'] }} übernehmen"></td>
                                        <td><b>{{ $row['product'] }}</b><small>Zeile {{ $row['source_cell'] ?? $row['line'] }}</small><small class="sm">{{ $row['group'] }}, {{ $row['label'] }}</small></td>
                                        <td class="md">{{ $row['group'] }}</td>
                                        <td class="md num">{{ $row['label'] }} ({{ $row['mode'] }})</td>
                                        <td class="right num">{{ $price($row['old_price']) }}</td>
                                        <td class="right num"><b>{{ $price($row['new_price']) }}</b></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </x-section>
                    <p class="hint" id="erp-price-import-progress" role="status" aria-live="polite">Große Importe werden in Paketen zu 100 Preisen gespeichert. Bei einem Fehler kann der Vorgang hier fortgesetzt werden, gespeicherte Pakete bleiben erhalten.</p>
                    <div class="save"><a class="btn" href="{{ route('prices.excel.import.form') }}">Abbrechen</a><button type="submit" id="erp-price-import-submit" class="btn pri" disabled><i class="bi bi-check-lg" aria-hidden="true"></i>Auswahl übernehmen</button></div>
                    <noscript><p class="note w">Bitte JavaScript aktivieren, um die Preisänderungen sicher in Paketen zu übernehmen.</p></noscript>
                </form>
                <script src="{{ \App\Support\AssetVersion::url(asset('js/price-excel-import.js')) }}" defer></script>
            @endif
        </div>
    @endif
</x-import-page>
