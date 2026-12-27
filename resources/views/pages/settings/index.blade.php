<x-layouts.premium title="Einstellungen">
    <div class="stack ueb" id="uebersicht">
        <x-section title="Lager und Reservierung">
            <x-setting-row :action="route('settings.reservation.update')" name="reservation_hours" label="Reservierungsdauer" hint="So lange bleibt Ware nach einem neuen Angebot reserviert, danach wird sie automatisch freigegeben." unit="Stunden">
                <input id="reservation_hours" name="reservation_hours" type="number" min="1" max="720" step="1" class="in num right" value="{{ old('reservation_hours', $reservationHours) }}" required>
            </x-setting-row>
            <x-setting-row id="low-stock-warning" :action="route('settings.low-stock-warning.update')" name="low_stock_warning_percentage" label="Warnschwelle für niedrigen Bestand" hint="Zuschlag auf den Mindestbestand. Beispiel: Mindestbestand 500 und 100 % warnt bis 1.000, ab 500 ist der Bestand kritisch." unit="Prozent">
                <input id="low_stock_warning_percentage" name="low_stock_warning_percentage" type="number" min="0" max="1000" step="0.1" class="in num right" value="{{ old('low_stock_warning_percentage', $lowStockWarningPercentage) }}" required>
            </x-setting-row>
        </x-section>

        <x-section title="Kunden und Preise">
            <a class="row" href="#customer-groups"><span class="g">Kundengruppen<small>Namen und Farben, {{ $customerGroups->count() }} {{ $customerGroups->count() === 1 ? 'Gruppe' : 'Gruppen' }}</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            <a class="row" href="#price-tiers"><span class="g">Preisstaffeln<small>Mengenbereiche für Preise, Angebote und Rechnungen</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        </x-section>

        @include('pages.settings._batch-expiry')

        <x-section title="Darstellung und Dokumente">
            <a class="row" href="#login-appearance"><span class="g">Erscheinungsbild<small>Logo, Name im Browser und Knopffarben</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            <a class="row" href="{{ route('document-templates.index') }}"><span class="g">PDF-Vorlagen<small>Angebot, Rechnung und Lieferschein</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        </x-section>

        <x-section title="Daten">
            <a class="row" href="#system-backups"><span class="g">Datensicherung<small>Sichern, herunterladen, wiederherstellen</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            <a class="row" href="#system-data-reset"><span class="g">Systemdaten zurücksetzen<small>Löscht alle Geschäftsdaten</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        </x-section>
    </div>

    @include('pages.settings._customer-groups')
    @include('pages.settings._price-tiers')
    @include('pages.settings._login-appearance')
    @include('pages.settings._system-backups')
    @include('pages.settings._system-data-reset')
</x-layouts.premium>
