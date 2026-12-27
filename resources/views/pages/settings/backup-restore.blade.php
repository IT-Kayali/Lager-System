@php($created = \Carbon\Carbon::parse($backup['created_at'])->format('d.m.Y, H:i'))

<x-layouts.premium title="Backup wiederherstellen" :back="route('settings.index').'#system-backups'" back-label="Datensicherung">
    <form class="frm" method="POST" action="{{ route('settings.backups.restore', ['filename' => $backup['filename']]) }}" data-confirm="Diesen Datenbankstand wirklich wiederherstellen?|Letzte Warnung: Aktuelle Daten werden durch den Stand vom {{ $created }} ersetzt.|Wiederherstellen">
        @csrf
        <div class="one stack">
            <div class="note w"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>Alle Daten werden auf den Stand vom <b>{{ $created }}</b> zurückgesetzt. Spätere Änderungen gehen verloren. Hochgeladene Dateien wie Logos sind nicht enthalten.</span></div>
            <div class="note"><i class="bi bi-info-circle" aria-hidden="true"></i><span>Direkt davor legt das System automatisch eine Sicherheitskopie an. Schlägt die Wiederherstellung fehl, wird diese Kopie automatisch zurückgespielt.</span></div>
            <x-section title="Backup">
                <x-info label="Erstellt">{{ $created }}</x-info>
                <x-info label="Art">{{ ['automatic' => 'Automatisch', 'pre_restore' => 'Sicherheitskopie vor Wiederherstellung'][$backup['type']] ?? 'Manuell' }}</x-info>
                <x-info label="Größe">{{ $backup['size_formatted'] }}</x-info>
                <x-info label="Datei"><span class="umbruch">{{ $backup['filename'] }}</span></x-info>
                <x-info label="Prüfsumme (SHA-256)"><span class="umbruch">{{ $backup['sha256'] }}</span></x-info>
            </x-section>
            @include('pages.settings._danger-confirm', ['prefix' => 'backup_restore', 'phrase' => 'BACKUP WIEDERHERSTELLEN', 'understood' => 'Ich habe verstanden, dass aktuelle Daten ersetzt werden.'])
        </div>
        <x-save-bar :cancel="route('settings.index').'#system-backups'" label="Wiederherstellen" icon="arrow-counterclockwise" danger />
    </form>
</x-layouts.premium>
