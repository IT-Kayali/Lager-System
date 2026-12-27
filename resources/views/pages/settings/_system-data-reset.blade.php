<x-settings-page id="system-data-reset" title="Systemdaten zurücksetzen">
    <form class="frm" method="POST" action="{{ route('settings.system-data-reset') }}" data-confirm="Alle Geschäftsdaten wirklich dauerhaft löschen?|Letzte Warnung: Das lässt sich nicht rückgängig machen.|Endgültig löschen">
        @csrf
        <div class="one stack">
            <div class="note w"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>Dieser Schritt löscht alle Geschäfts- und Testdaten und lässt sich hier nicht rückgängig machen.</span></div>
            <div class="two">
                @foreach ([['Wird gelöscht', 'x-lg', 'bad', ['Angebote, Positionen und interne Notizen', 'Kunden und Guthabenbuchungen', 'Produkte und Kategorien', 'Chargen und Lagerbewegungen', 'Produktpreise und Preisregeln', 'Lieferanten', 'Filialausgänge und deren Positionen', 'Lager-Benachrichtigungen', 'Bisherige Aktivitätslogs']], ['Bleibt erhalten', 'check-lg', 'ok', ['Benutzer und Admin-Konten', 'Passwörter und Zwei-Faktor-Anmeldung', 'Systemeinstellungen', 'Kundengruppen', 'Preisstaffeln', 'PDF-Vorlagen', 'Logo und Knopffarben']]] as [$heading, $icon, $tone, $entries])
                    <x-section :title="$heading">
                        @foreach ($entries as $entry)
                            <div class="row"><i class="bi bi-{{ $icon }} z-{{ $tone }}" aria-hidden="true"></i><span class="g">{{ $entry }}</span></div>
                        @endforeach
                    </x-section>
                @endforeach
            </div>
            @include('pages.settings._danger-confirm', ['prefix' => 'system_reset', 'phrase' => 'SYSTEM RESETTEN', 'understood' => 'Ich habe verstanden, dass die Geschäfts- und Testdaten dauerhaft gelöscht werden.'])
        </div>
        <div class="save"><a class="btn" href="#uebersicht">Abbrechen</a><button type="submit" class="btn del"><i class="bi bi-trash" aria-hidden="true"></i>Endgültig löschen</button></div>
    </form>
</x-settings-page>
