<x-layouts.premium title="Kunden importieren" subtitle="Kunden per Excel neu anlegen oder aktualisieren – erst nach Vorschau und Bestätigung.">
    @if (session('success'))
        <div class="premium-alert">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="premium-alert" data-csp-style="s-0b92fcc8">
            {{ session('error') }}
        </div>
    @endif

    <section class="premium-card">
        <form method="POST" action="{{ route('customers.excel.import') }}" enctype="multipart/form-data">
            @csrf

            <div class="premium-form-grid">
                <div class="premium-form-field full">
                    <label for="excel_file">Excel-Datei (.xlsx)</label>
                    <input id="excel_file" name="excel_file" type="file" class="premium-input" accept=".xlsx" required>
                    @error('excel_file') <div class="premium-error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div data-csp-style="s-0bc4d184">
                <button class="premium-btn gold" type="submit">
                    <i class="bi bi-upload"></i>
                    Importvorschau anzeigen
                </button>

                <a href="{{ route('customers.index') }}" class="premium-btn">
                    <i class="bi bi-arrow-left"></i>
                    Zurück
                </a>

                <a href="{{ route('customers.excel.export') }}" class="premium-btn">
                    <i class="bi bi-download"></i>
                    Aktuelle Kundenliste als Vorlage exportieren
                </a>
            </div>
        </form>
    </section>

    <section class="premium-card" data-csp-style="s-e9f7b175">
        <h2 data-csp-style="s-3ab75854">So funktioniert der Import</h2>

        <p class="premium-muted">
            Am einfachsten zuerst die Kundenliste exportieren, die Datei bearbeiten und wieder hochladen.
            Es wird nur das Tabellenblatt <strong>Kunden</strong> gelesen.
        </p>

        <ul class="premium-muted">
            <li><strong>Kunde aktualisieren:</strong> Kundennummer (z. B. KD-10021) unverändert lassen und Werte ändern.</li>
            <li><strong>Kunde neu anlegen:</strong> neue Zeile mit <strong>leerer Kundennummer</strong>; Firmenname und Kundengruppe sind Pflicht. Die Kundennummer wird automatisch vergeben.</li>
            <li><strong>Leere Zellen</strong> überschreiben vorhandene Werte nicht. Werte lassen sich daher per Excel nicht löschen – dafür „Kunde bearbeiten“ verwenden.</li>
            <li>Ohne Lieferadresse gilt wie im Formular die Rechnungsadresse auch als Lieferadresse.</li>
            <li>Kundengruppe muss exakt einer vorhandenen Gruppe entsprechen. Ländervorwahl z. B. <strong>+49|DE</strong> oder <strong>DE</strong>.</li>
            <li>Kunden werden über den Import <strong>nie gelöscht</strong>. Kunden, die seit dem Export im System geändert wurden, werden zum Schutz nicht überschrieben.</li>
        </ul>

        <h3>Spalten im Blatt Kunden</h3>
        <pre data-csp-style="s-25aefbb2">{{ implode(' | ', array_keys(\App\Support\CustomerExcelImportPlan::COLUMNS)) }}</pre>
    </section>

    @if (isset($preview, $previewToken))
        @php
            $createCount = collect($preview['rows'])->where('action', 'create')->count();
            $updateCount = collect($preview['rows'])->where('action', 'update')->count();
        @endphp

        <section class="premium-card">
            <h2>Importvorschau</h2>
            <p class="premium-muted">
                {{ $createCount }} neu anzulegen, {{ $updateCount }} zu aktualisieren, {{ $preview['unchanged'] }} unverändert.
                Du kannst jede Zeile abwählen. Es wurde noch nichts gespeichert.
            </p>

            @unless ($preview['has_baseline'])
                <div class="premium-alert">Die Datei stammt nicht aus einem Kunden-Export. Änderungen anderer Benutzer seit dem Export können deshalb nicht erkannt werden.</div>
            @endunless

            @if ($preview['rows'] === [])
                <p class="premium-muted">Keine Änderungen gefunden.</p>
                <a href="{{ route('customers.excel.import.form') }}" class="premium-btn">Zurück</a>
            @else
                <form method="POST" action="{{ route('customers.excel.import.confirm') }}">
                    @csrf
                    <input type="hidden" name="preview_token" value="{{ $previewToken }}">

                    <div class="products-table-shell">
                        <table class="products-clean-table">
                            <thead><tr><th>Übernehmen</th><th>Excel-Zeile</th><th>Kundennummer</th><th>Firmenname</th><th>Aktion</th><th>Geänderte Felder</th></tr></thead>
                            <tbody>
                                @foreach ($preview['rows'] as $row)
                                    <tr>
                                        <td><input type="checkbox" name="selected_rows[]" value="{{ $row['line'] }}" checked aria-label="{{ $row['name'] }} übernehmen"></td>
                                        <td>{{ $row['line'] }}</td>
                                        <td>{{ $row['customer_number'] ?? 'wird vergeben' }}</td>
                                        <td>{{ $row['name'] }}</td>
                                        <td>{{ $row['action'] === 'create' ? 'Neu anlegen' : 'Aktualisieren' }}</td>
                                        <td>{{ $row['action'] === 'create' ? '—' : implode(', ', $row['changed_labels']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div data-csp-style="s-0bc4d184">
                        <button class="premium-btn gold" type="submit"><i class="bi bi-check-lg"></i> Auswahl bestätigen und importieren</button>
                        <a href="{{ route('customers.excel.import.form') }}" class="premium-btn">Abbrechen</a>
                    </div>
                </form>
            @endif
        </section>
    @endif
</x-layouts.premium>
