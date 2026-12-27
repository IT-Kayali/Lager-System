@php
    [$safetyBackups, $regularBackups] = collect($systemBackups)->partition(fn (array $backup): bool => $backup['type'] === 'pre_restore');
    $intervals = ['6_hours' => 'Alle 6 Stunden', '12_hours' => 'Alle 12 Stunden', 'daily' => 'Täglich', 'weekly' => 'Wöchentlich'];
@endphp

<x-settings-page id="system-backups" title="Datensicherung" sub="Datenbank-Backups, privat auf dem Server gespeichert">
    <x-slot:actions>
        <form method="POST" action="{{ route('settings.backups.store') }}" data-confirm="Jetzt ein vollständiges Datenbank-Backup erstellen?|Manuelle Backups werden nicht automatisch gelöscht.|Erstellen">
            @csrf
            <button type="submit" class="btn pri"><i class="bi bi-plus-lg" aria-hidden="true"></i>Backup jetzt erstellen</button>
        </form>
    </x-slot:actions>

    @if (! empty($backupStorageError))
        <div class="note w" role="alert" data-speicherfehler><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span><b>Backup-Speicher nicht verfügbar</b><span class="zl">Die Backupliste konnte nicht geladen werden. Die übrigen Einstellungen können weiterhin verwendet werden. Bitte Serverprotokoll und Speicherberechtigungen prüfen.</span></span></div>
    @endif

    <div class="g2">
        <div class="stack">
            <x-section title="Reguläre Backups" sub="Enthält die Datenbank. Hochgeladene Dateien wie Logos sind nicht dabei.">
                @forelse ($regularBackups as $backup)
                    @include('pages.settings._backup-row', ['type' => $backup['type'] === 'automatic' ? 'Automatisch' : 'Manuell', 'safety' => false])
                @empty
                    <div class="empty">Noch keine Backups vorhanden.</div>
                @endforelse
            </x-section>

            <x-section title="Sicherheitskopien vor Wiederherstellung" sub="Entstehen von selbst, bevor ein Backup eingespielt wird">
                @forelse ($safetyBackups as $backup)
                    @include('pages.settings._backup-row', ['type' => 'Automatisch angelegt', 'safety' => true])
                @empty
                    <div class="empty">Noch keine Sicherheitskopien vorhanden.</div>
                @endforelse
            </x-section>
        </div>

        <x-section title="Automatisch sichern">
            <form method="POST" action="{{ route('settings.backups.settings') }}">
                @csrf
                @method('PUT')
                <label class="row tg"><span class="g">Automatische Backups</span><input type="hidden" name="backup_automatic_enabled" value="0"><input type="checkbox" class="sw" name="backup_automatic_enabled" value="1" @checked(old('backup_automatic_enabled', $backupAutomaticEnabled))></label>
                <div class="pad stack">
                    <x-field label="Intervall" for="backup_automatic_interval" name="backup_automatic_interval" required>
                        <select id="backup_automatic_interval" name="backup_automatic_interval" class="in no-tomselect" required>
                            @foreach ($intervals as $value => $label)
                                <option value="{{ $value }}" @selected(old('backup_automatic_interval', $backupAutomaticInterval) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Anzahl behalten" for="backup_automatic_retention" name="backup_automatic_retention" hint="1 bis 90. Ältere automatische Backups werden gelöscht, manuelle und Sicherheitskopien nicht." required>
                        <input id="backup_automatic_retention" name="backup_automatic_retention" type="number" min="1" max="90" step="1" class="in num" value="{{ old('backup_automatic_retention', $backupAutomaticRetention) }}" required>
                    </x-field>
                    <button type="submit" class="btn pri"><i class="bi bi-check-lg" aria-hidden="true"></i>Speichern</button>
                </div>
            </form>
        </x-section>
    </div>
</x-settings-page>
