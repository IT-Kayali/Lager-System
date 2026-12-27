# Lagerverwaltungssystem

Internes Lagerverwaltungs-, Vertriebs- und Dokumentensystem auf Basis von Laravel.

Das System verbindet Produkt- und Chargenverwaltung, FIFO-Lagerlogik, Kunden und Lieferanten, Filialausgänge, Angebote/Rechnungen, PDF-Dokumente, Preislogik, Reservierungen, Warnungen, Statistik sowie rollenbasierte Arbeitsabläufe.

> **Verbindlicher Dokumentationshinweis:** Nach jeder erfolgreich getesteten und übernommenen Änderung muss diese `README.md` im selben Arbeitsablauf geprüft und – sobald der dokumentierte Funktions-, Security-, Betriebs- oder Produktionsstand betroffen ist – aktualisiert werden. Ein Arbeitspaket gilt erst als abgeschlossen, wenn Implementierung/Produktion und README auf demselben Stand sind.

**Repository:** `IT-Kayali/Lager-System`

## Versionen und Wiederherstellung

| Version | Inhalt | Stand |
| --- | --- | --- |
| `v1.2.0` | Produktivstand vor dem neuen Design (`main` nach PR #202, Commit `ed3043c`) | Sicherungspunkt vom 27.12.2026 |
| `v2.0.0` | Neues einheitliches Design für alle Rollen | Installiert und vom Betreiber bestätigt am 27.12.2026 (PR #203); Migrationen `2026_12_27_200000_set_primary_buttons_to_logo_gold` und `2026_12_27_210000_add_theme_to_users_table` |

**Was die Versionen sichern:** nur den Programmcode. Datenbank, `.env` und hochgeladene Dateien liegen nicht auf GitHub. Vor der Installation von `v2.0.0` wurde deshalb zusätzlich ein geprüftes Backup auf dem Server erstellt; es wird ab dem 10.01.2027 automatisch gelöscht, sofern kein Fehler gemeldet wird.

**Zurück von `v2.0.0` auf `v1.2.0`** (Wartungsmodus, sauberer Git-Stand):

```bash
cd /var/www/lager-system
php artisan down
git switch --detach v1.2.0
npm run build
php artisan route:cache
php artisan view:clear
php artisan view:cache
php artisan up
```

Die beiden Migrationen bleiben bestehen: Laravel sperrt `migrate:rollback` in Produktion (`DB::prohibitDestructiveCommands`), und `v1.2.0` läuft mit der zusätzlichen Spalte `users.theme`. Nur die Knopffarbe bleibt Gold und lässt sich in den Einstellungen zurückstellen. Ein Zurückspielen der Datenbank ist für diesen Weg nicht nötig und würde neue produktive Daten überschreiben. Anschließend PHP-FPM neu laden und den Server wieder mit `main` abgleichen, sobald die Ursache behoben ist.

### Neues Design (`v2.0.0`)

- Eine gemeinsame Gestaltung für alle Seiten und Rollen: `public/css/erp.css`, `public/js/erp.js` und Blade-Bausteine unter `resources/views/components`. Die bisherigen einzelnen Seiten-Stylesheets entfallen.
- Dunkles Design ist Standard; jeder Benutzer kann unter „Mein Konto“ auf hell umstellen (`users.theme`). Menü und Anmeldung bleiben immer dunkel.
- Eigene Darstellung für Handy und Tablet mit unterer Menüleiste und fester Speicherleiste.
- Die ganze Zeile öffnet in allen Listen die Vorschau; neue Vorschauseiten für Chargen und Benutzer.
- Die Anmeldeseite zeigt nur Logo und Formular.
- Die Statistik rechnet standardmäßig mit den vereinbarten Angebotspreisen. Die Auswertung mit heutigen Preisen ist über `price_basis=current` weiterhin möglich.
- PDF-Vorlagen: „Logo entfernen“ wirkt jetzt, zuvor lag das Feld außerhalb des Formulars.
- Eigene CSS- und JavaScript-Dateien tragen den Dateistand in der Adresse (`App\Support\AssetVersion`), damit Browser nach Updates keine alte Ansicht zeigen.
- Rechte, Feldnamen, FIFO, Reservierungen und Preisberechnung bleiben unverändert. Keine neuen Pakete.
- Bekannte Einschränkung (unverändert): „2.000“ ohne Komma wird in Mengen- und Mindestbestandsfeldern als 2 gelesen.

## Aktueller Projekt- und Produktionsstand – 27.12.2026

**Letzter produktiv bestätigter Funktionsstand:** `main` nach PR #203 (Neues Design `v2.0.0`, 27.12.2026). Alle unten aufgeführten Pull Requests sind gemergt und auf dem Produktivserver installiert.

| Arbeitspaket | GitHub / Funktionscommit | Produktivstatus |
| --- | --- | --- |
| ERP11.2: Kompaktformat V2, leere Preise als Nicht verkaufbar | [#161](https://github.com/IT-Kayali/Lager-System/pull/161) · `385e471` | Migration und Preisimport am 30.11.2026 bestätigt; separate Prüfung der Altangebote bleibt offen |
| Excel-Reihenfolge der Kundengruppen und Mengenstaffeln | [#162](https://github.com/IT-Kayali/Lager-System/pull/162) · `1ca0961` | Installiert am 03.12.2026; Dateiberechtigungen nach HTTP 500 gezielt korrigiert |
| Dynamische Ausblendung vollständig leerer Preisspalten | [#163](https://github.com/IT-Kayali/Lager-System/pull/163) · `1585f8b` | Installiert; Kompaktexport und vollständige Importvorlage praktisch bestätigt |
| Eigene Passwortänderung unter strenger CSP | [#164](https://github.com/IT-Kayali/Lager-System/pull/164) · `d4d6ef1` | Installiert; erfolgreiche Passwortänderung vom Betreiber bestätigt |
| Preisimport trotz leerer Excel-Randformatierungen | [#165](https://github.com/IT-Kayali/Lager-System/pull/165) · `95caf32` | Installiert; Einlesen der zuvor abgelehnten Datei vom Betreiber bestätigt |
| ERP01: Optionale 19 % Mehrwertsteuer bei Angeboten | [#166](https://github.com/IT-Kayali/Lager-System/pull/166) · gemergt | Installiert am 14.12.2026 |
| ERP02: Eine Preisstufe für alle Kundengruppen | [#167](https://github.com/IT-Kayali/Lager-System/pull/167) · gemergt | Installiert am 15.12.2026 |
| ERP03: Automatische Batchnummer max. 10 Stellen mit Präfix OW | [#168](https://github.com/IT-Kayali/Lager-System/pull/168) · gemergt | Installiert am 15.12.2026 |
| ERP06: Filialausgang ohne 504 bei vielen Positionen (Verkauf und Lager) | [#169](https://github.com/IT-Kayali/Lager-System/pull/169) · gemergt | Installiert am 15.12.2026 |
| ERP07: Heutige Preise rückwirkend bei Statistik und Bestellungen | [#170](https://github.com/IT-Kayali/Lager-System/pull/170) · gemergt | Installiert am 15.12.2026; einmalige Preiskorrektur produktiv ausgeführt, fehlerhafte automatische Guthabenbuchungen bereinigt |
| ERP09: Firmenname und Kundenname trennen | [#171](https://github.com/IT-Kayali/Lager-System/pull/171), [#172](https://github.com/IT-Kayali/Lager-System/pull/172) · gemergt | Installiert am 15./16.12.2026; Kundensuche über Kundenname, Feld „Stadt allgemein“ entfernt |
| ERP10: Kunden-Excel-Export und -Import | [#173](https://github.com/IT-Kayali/Lager-System/pull/173) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP11: Kundenauszug aus dem Kundenprofil (PDF/Excel) | [#174](https://github.com/IT-Kayali/Lager-System/pull/174) · gemergt | Installiert am 16.12.2026; keine Migration; Lieferscheine folgen mit Kundenlieferschein (Punkt D) |
| ERP12: Rückerstattungen nach Preisänderungen, Guthaben nur noch manuell | [#175](https://github.com/IT-Kayali/Lager-System/pull/175) · gemergt | Installiert am 16.12.2026; 124 automatische Buchungen nach Freigabe gelöscht; keine Migration |
| ERP13: Lesbare „Letzte Aktivitäten“ im Dashboard | [#176](https://github.com/IT-Kayali/Lager-System/pull/176) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP14: Anzahl meist-/wenigstverkaufter Artikel frei wählbar | [#177](https://github.com/IT-Kayali/Lager-System/pull/177) · gemergt | Installiert am 16.12.2026; keine Migration |
| Dashboard-Ladezeit: Lagerstatus gebündelt berechnen (Nebenbefund ERP14) | [#178](https://github.com/IT-Kayali/Lager-System/pull/178) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP17: Adresszusatz im Kundenprofil, bei der Kundenanlage und in PDFs | [#179](https://github.com/IT-Kayali/Lager-System/pull/179) · gemergt | Installiert am 16.12.2026; Migration `2026_12_16_210000_add_address_addition_to_customers_table` |
| ERP18/19 + E (Teil): „Netto“, Zahlen linksbündig, einheitliche Spaltenabstände, Versandkosten-Zeile in PDFs | [#180](https://github.com/IT-Kayali/Lager-System/pull/180) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP A: „Bearbeitet“ (letzte Änderung) in den Angebotslisten | [#181](https://github.com/IT-Kayali/Lager-System/pull/181) · gemergt | Installiert am 16.12.2026; Migration `2026_12_16_220000_add_in_progress_at_to_offers_table` |
| ERP C: festes Lieferschein- und Rechnungsdatum (Übergabe an das Lager) | [#182](https://github.com/IT-Kayali/Lager-System/pull/182) · gemergt | Installiert am 16.12.2026; Datenkorrektur-Migration `2026_12_16_230000_correct_in_progress_at_to_sales_handoff` |
| ERP D (Teil 1): Kundenlieferschein ohne interne Angaben | [#183](https://github.com/IT-Kayali/Lager-System/pull/183) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP D (Teil 2): HelloCash-Rechnungsnummer im Angebotsformular (nur intern) | [#184](https://github.com/IT-Kayali/Lager-System/pull/184) · gemergt | Installiert am 16.12.2026; Migration `2026_12_16_240000_add_hellocash_invoice_number_to_offers_table` |
| ERP G: Produktübersicht nach Kategorie filtern inkl. „Ohne Kategorie“ | [#185](https://github.com/IT-Kayali/Lager-System/pull/185) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP H: Verfügbare Lagermenge im Excel-Produktexport (nur Anzeige), neue Spaltenreihenfolge und einheitliches Design | [#186](https://github.com/IT-Kayali/Lager-System/pull/186) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP I: Mengen in den Angebotspositionen ohne Nachkommastellen | [#187](https://github.com/IT-Kayali/Lager-System/pull/187) · gemergt | Installiert am 16.12.2026; keine Migration |
| ERP E (Teil): Mengen in allen PDFs ohne Nachkommastellen („1.000“) | [#188](https://github.com/IT-Kayali/Lager-System/pull/188) · gemergt | Installiert am 16.12.2026; keine Migration |
| Fix: Arabische Hinweise im Lager-/Kundenlieferschein verbunden und rechtsbündig | [#189](https://github.com/IT-Kayali/Lager-System/pull/189) · gemergt | Installiert am 17.12.2026; keine Migration |
| Fix: Dynamische Seitenaufteilung aller PDFs (Angebot, Rechnung, Lieferscheine, Filialausgang) | [#190](https://github.com/IT-Kayali/Lager-System/pull/190), [#191](https://github.com/IT-Kayali/Lager-System/pull/191) · gemergt | Installiert am 18./20.12.2026; keine Migration |
| Leere Chargen als „Ausgebucht“ gekennzeichnet (Chargenliste, Produktdetail) | [#192](https://github.com/IT-Kayali/Lager-System/pull/192) · gemergt | Installiert am 20.12.2026; keine Migration |
| Chargenlöschung im Aktivitätsprotokoll („Charge gelöscht“) | [#193](https://github.com/IT-Kayali/Lager-System/pull/193) · gemergt | Installiert am 20.12.2026; keine Migration |
| Angebotsverlauf (jede Änderung, Übergaben Verkauf ↔ Lager) und PDF-Datum = letzte Bearbeitung | [#194](https://github.com/IT-Kayali/Lager-System/pull/194) · gemergt | Installiert am 20.12.2026; Migration `2026_12_20_220000_add_content_updated_at_to_offers_table` |
| ERP15: Lagerbestand nach Einheiten (kg, L, Stück) in der Statistik und je Kategorie in Kategorieliste und -vorschau | [#195](https://github.com/IT-Kayali/Lager-System/pull/195) · gemergt | Installiert am 20.12.2026; keine Migration |
| Angebots-PDF ohne Logo: Angebotsnummer ohne Präfix (AL00261 → 00261) | [#196](https://github.com/IT-Kayali/Lager-System/pull/196) · gemergt | Installiert am 21.12.2026; keine Migration |
| Listenfilter bleiben beim Wechsel Liste ↔ Detail erhalten, werden beim Bereichswechsel und Browser-Schließen verworfen | [#197](https://github.com/IT-Kayali/Lager-System/pull/197) · gemergt | Installiert am 23.12.2026; keine Migration |
| Listenfilter verfallen zusätzlich nach 30 Minuten ohne Seitenaufruf | [#198](https://github.com/IT-Kayali/Lager-System/pull/198) · gemergt | Installiert am 23.12.2026; keine Migration |
| Chargenliste: ganze Zeile öffnet die Charge (wie Produktliste) | [#199](https://github.com/IT-Kayali/Lager-System/pull/199) · gemergt | Installiert am 23.12.2026; keine Migration; Vite-Build |
| Lager-Glocke: Browser-Hinweise mit Klingelton bei geöffneter Seite | [#200](https://github.com/IT-Kayali/Lager-System/pull/200) · gemergt | Installiert am 23.12.2026; keine Migration, kein neues Paket |
| Statistik: meistgefragte Produkte je Filiale aus Filialausgängen (kg/L/Stück, „Mehr anzeigen“) | [#201](https://github.com/IT-Kayali/Lager-System/pull/201) · gemergt | Installiert am 23.12.2026; keine Migration |
| Statistik: Jahresübersicht Verkauf je Monat als Excel und PDF (Netto/MwSt./Brutto, Mengen, Kategorien, alle verkauften Produkte, Top-Kunden, Filialausgänge) | [#202](https://github.com/IT-Kayali/Lager-System/pull/202) · gemergt | Installiert am 26.12.2026; keine Migration, kein neues Paket |
| Neues einheitliches Design für alle Rollen (`v2.0.0`) | [#203](https://github.com/IT-Kayali/Lager-System/pull/203) · gemergt | Installiert am 27.12.2026; zwei Migrationen nur für die Darstellung |

Für PR #162–#165 sind die GitHub-Actions-Testläufe unter PHP 8.4 und 8.5 sowie der Linter erfolgreich abgeschlossen (Runs #540, #542, #544 und #546). Für diese vier Updates sind keine Datenbankmigrationen, zusätzlichen Abhängigkeiten oder Vite-Builds erforderlich. Die Änderungen an Export und Import verändern bei der Installation keine gespeicherten Preise, Bestände oder Angebote. Eine Preisübernahme erfolgt weiterhin erst nach bestätigter Importvorschau.

### Stand der ERP-Änderungsliste (23.12.2026)

Grundlage: Git-Historie und diese README. Vom Betreiber selbst bearbeitete Punkte sind als solche gekennzeichnet, bis ihr Code in `origin/main` liegt.

| Punkt | Inhalt | Status |
| --- | --- | --- |
| 01 | Optionale 19 % MwSt. | Abgeschlossen (#166) |
| 02 | Eine Preisstufe für alle Kundengruppen | Abgeschlossen (#167) |
| 03 | Batchnummer max. 10 Stellen, Präfix OW | Abgeschlossen (#168) |
| 04 | Produktpreis für alle Kategorien gleichzeitig | Laut Betreiber am 23.12.2026 bearbeitet; Code noch nicht in `origin/main` |
| 05 | Nachkommastellen bei Mengen und Excel-Dateien | Angebotsformular (ERP I, #187) und PDFs (ERP E, #188); Excel-Dateien laut Betreiber am 23.12.2026 bearbeitet, Code noch nicht in `origin/main` |
| 06 | 504 beim Filialausgang | Abgeschlossen (#169) |
| 07 | Heutige Preise rückwirkend in Statistik und Bestellungen | Abgeschlossen (#170) |
| 08 | Präfix der Angebots-/Bestellnummern entfernen | Angebots-PDF der Vorlage ohne Logo (#196); übrige Teile laut Betreiber am 23.12.2026 bearbeitet, Code noch nicht in `origin/main` |
| 09 | Firmenname und Kundenname trennen | Abgeschlossen (#171, #172) |
| 10 | Kundenexport als Excel | Abgeschlossen (#173) |
| 11 | Export aus dem Kundenprofil | Abgeschlossen (#174); Lieferscheine über Kundenlieferschein (D) |
| 12 | Rückerstattungen nach Preisänderungen, automatische Guthaben | Abgeschlossen (#175) |
| 13 | Programmcode unter „Letzte Aktivitäten“ | Abgeschlossen (#176) |
| 14 | Anzahl meist-/wenigstverkaufter Artikel | Abgeschlossen (#177, #178) |
| 15 | Lagerübersicht nach Einheiten und Kategorien | Abgeschlossen (#195) |
| 16 | USt-ID-Prüfung über API | Zukünftige Planung |
| 17 | Adresszusatz | Abgeschlossen (#179) |
| 18 | „Zwischensumme“ → „Netto“ | Abgeschlossen (#180) |
| 19 | Zahlen in PDFs linksbündig | Abgeschlossen (#180) |
| A | Bearbeitungsdatum zusätzlich anzeigen | Umgesetzt (#181); seit #194 durch den Angebotsverlauf ersetzt |
| B | Angebotsdatum bei Rückgabe Lager → Verkauf | Per Entscheidung vom 20.12.2026 ersetzt (#194): Rückgabe wird im Verlauf protokolliert, Dokumentdatum = letzte inhaltliche Bearbeitung |
| C | Festes Lieferscheindatum | Umgesetzt (#182); seit #194 Dokumentdatum = letzte inhaltliche Bearbeitung |
| D | Kundenlieferschein, HelloCash-Nummer | Abgeschlossen (#183, #184) |
| E | Angebots-PDF überarbeiten | Teilweise: Positionsspalte, Spalten, Versandkosten, Mengenformat (#154, #180, #188, #190); Kilogrammpreise für Duftöle laut Betreiber am 23.12.2026 bearbeitet, Code noch nicht in `origin/main` |
| F | Gesamtmengen je Kategorie und Einheit | Abgeschlossen (#195, zusammen mit 15) |
| G | Produkte ohne Kategorie filtern | Abgeschlossen (#185) |
| H | Verfügbare Menge im Excel-Produktexport | Abgeschlossen (#186) |
| I | Mengen ohne Nachkommastellen bei der Angebotserstellung | Abgeschlossen (#187) |

Weitere Änderungen außerhalb der Liste: PDF-Seitenaufteilung (#189–#191), ausgebuchte Chargen (#192), Chargenlöschung im Protokoll (#193), Angebotsverlauf (#194), Listenfilter merken (#197, #198), Zeilenklick in der Chargenliste (#199), Browser-Hinweise mit Ton für das Lager (#200), Filialausgänge in der Statistik (#201), Jahresübersicht Verkauf als Excel/PDF (#202).

**Offene Punkte:** Die Bestätigung der finalen Preisübernahme aus der zuletzt bearbeiteten Geschäftsdatei und ein anschließender vollständiger Datenabgleich sind nicht dokumentiert. Die fachliche Prüfung der Altangebote, der gesonderte Angebotspreis-Browsertest nach ERP11.2, der Produktarchiv-Bereich und die verbleibenden Security-Hardening-Aufgaben bleiben separat offen. Historische Mengen-, Preis- und Benutzerzahlen in dieser README sind datierte Momentaufnahmen und keine laufenden Live-Zähler.

## Aktueller Funktionsumfang

### Produkte

- Produktverwaltung mit Produktbezeichnung, Code-Nummer, Fake Name, Einheit und Lieferant
- Kategorien mit Prioritäten
- Produktübersicht mit eigener Kategorie-Spalte: alle zugeordneten Kategorien pro Produkt; bei fehlender Zuordnung `Ohne Kategorie`
- Kategorien können Preisstaffeln aktivieren/deaktivieren
- Mindestbestand und Warnschwellen
- Verfügbarer Bestand unter Berücksichtigung aktiver Reservierungen
- Sichere Produktlöschung: verwendete Produkte werden nicht aus historischen Vorgängen entfernt
- Produkt-Excel-Export mit ausschließlich einem sichtbaren Blatt `Produkte` (ohne Produktcode und Preisstaffeln). Lieferanten werden aus dem verknüpften Stammdatensatz mit Text-Fallback exportiert. Eine ausgeblendete interne Produkt-ID erlaubt die zuverlässige Umbenennung.
- Produkt-Excel-Import mit Vorschau, Einzelzeilenauswahl und den Modi **Aktualisieren** (keine Archivierung) und **Synchronisieren** (bewusst entfernte Exportzeilen nach ausdrücklicher Bestätigung archivieren).
- Für das Synchronisieren ist ein vollständiger neuer Systemexport mit unveränderten ausgeblendeten Exportmetadaten nötig. Produkte, die erst nach dem Export hinzugefügt wurden, werden nicht archiviert. Bei inzwischen geänderten Produkten wird der Import abgelehnt; eine Vorschau allein führt keine Datenbankänderung aus.
- Ohne interne ID wird der eindeutige Produktname verwendet; ältere Importdateien mit `product_code` bleiben im Aktualisierungsmodus unterstützt. Leere Excel-Felder lassen bestehende Werte bestehen; der Mindestbestand `0` wird übernommen. Alte Blätter `Preisstaffeln` werden ignoriert; der Import verändert keine bestehenden Preise oder Lagerbewegungen.
- Erweiterte Suche mit auswählbarem Suchfeld und „Exakter Wert“
- Sortierung unter anderem nach Produktbezeichnung, Fake Name, Code und Lieferant
- Natürliche Produktsortierung für numerische Namen, z. B. `2, 3, 10`

### Vorgemerkt: eigener Produktarchiv-Bereich

- **Offene Folgeaufgabe:** Einen eigenen Archivbereich für archivierte Produkte mit Suche, Anzeige des Archivierungsgrundes und Möglichkeit zur Wiederherstellung ergänzen. Diese Oberfläche gehört **nicht** zum aktuellen Excel-Arbeitspaket und darf bei späteren Änderungen nicht vergessen werden.
- Für den geplanten Produkt-Excel-Abgleich gilt: Entfernte Zeilen werden ausschließlich in einem ausdrücklich bestätigten Synchronisierungsmodus archiviert, niemals endgültig gelöscht. Historische Belege und Lagerbewegungen bleiben erhalten.
- Der Produktimport/-export und der bereits produktive Preisstaffelimport/-export auf der Seite **Preise** sind eigenständige Arbeitsabläufe. Der Produktimport darf Preise nicht überschreiben.
- Archivierte Produkte bleiben als Datenbankdatensätze für historische Belege und Lagerbewegungen erhalten. Im normalen Produkt- und Preisbereich sowie in neuen Auswahllisten werden aktive Produkte angezeigt. Ein separates Archiv-Menü mit Such- und Wiederherstellungsfunktion muss noch entwickelt werden.

### Preise – Excel nach Kundengruppen (Änderung 11)

- Im Preisbereich stehen **Importvorlage**, **Preise exportieren** und **Preise importieren** zur Verfügung; jeweils für **eine ausgewählte Kundengruppe** oder **alle Kundengruppen**.
- Die Kundengruppen und die vorhandenen Mengenstaffeln werden bei jedem Download dynamisch aus der Datenbank geladen. Neue Kundengruppen oder Staffeldefinitionen benötigen keine feste Excel-Spalte und keinen Programmumbau.
- Die Excel-Tabelle **Preise** im Standardformat enthält Produktname, Kundengruppe, Preisart (`staffel` oder `manuell`), Preisstufe, Von-/Bis-Menge, Einheit, Preis und Beschreibung. Ausgeblendete IDs schützen die Zuordnung zu einer vorhandenen Preisregel. Ein zweites Blatt **Anleitung** erklärt die Bedienung.
- **Vorlage:** Spalte `price` ist leer; **Export:** aktuelle Preise sind eingetragen. Ausschließlich `price` bearbeiten und anschließend die Datei zur Vorschau hochladen. Deutsche Dezimalzahlen (z. B. `12,50`) werden angenommen. Leere Zellen im Standardformat und in einer Importvorlage werden ignoriert. Verkaufspreise müssen positiv sein; ausdrücklich eingetragene `0` wird abgewiesen. Zum Deaktivieren einer bestehenden Preisregel den aktuellen signierten Kompaktexport verwenden.
- Die Vorschau prüft alle gefüllten Preiszeilen und zeigt die Differenz zwischen Alt und Neu. Nach Auswahl und Bestätigung werden die Preise in Paketen zu jeweils 100 Zeilen aktualisiert und im Aktivitätsprotokoll dokumentiert. Jedes Paket ist für sich transaktional; bei einem Fehler bleiben **bereits abgeschlossene Pakete** gespeichert, und der Import lässt sich im offenen Browser fortsetzen. Parallel geänderte Preise oder Mengenregeln werden zurückgewiesen.
- Bestehende Preisstaffeln **und vorhandene manuelle Mengenregeln** können aktualisiert werden. Fehlt für ein manuell bepreistes Produkt (z. B. eine **Stück**-Kategorie ohne Preisstaffel) die Preisregel, erscheint eine leere Standardzeile **ab 1 Einheit** mit interner Preis-ID `0`. Erst wenn `price` in dieser Zeile ausgefüllt und in der Vorschau bestätigt wurde, entsteht eine einzelne offene manuelle Regel; vorhandene manuelle Mengenregeln werden niemals überschrieben oder gelöscht. Für zusätzliche bzw. komplexe Mengenbereiche weiterhin die Preisverwaltung verwenden. Excel entfernt oder archiviert keine Produkte, Gruppen oder Preisregeln.
- Die Datei enthält höchstens 50.000 Importzeilen (10 MB Upload), Formeln und doppelte Preiszuordnungen werden abgewiesen. Bei der Bestätigung überträgt der Browser nur abgewählte Zeilennummern in einem kompakten Feld, damit das PHP-POST-Limit `max_input_vars` große Importe nicht still abschneidet. Die Verarbeitung zeigt einen Fortschrittszähler und läuft über separat bestätigte 100er-Pakete; JavaScript und eine gültige Sitzung werden benötigt. Während des Imports die Seite geöffnet lassen; nach einem Fehler mit „Import fortsetzen“ weiterarbeiten. Nur Manager, Administratoren und Verkauf haben gemäß bestehenden Preisbereichs-Rollen Zugriff.
- Der **Produkt-Excel-Import** bleibt davon unabhängig; er überschreibt weiterhin keine Preise.
- **Korrektur für große Exporte:** Der XLSX-Export schreibt die Tabellen zeilenweise in temporäre XML-Dateien und verarbeitet Produkte in kleinen Datenbankpaketen. Dadurch werden nicht mehr sämtliche Excel-Zellen im PHP-Arbeitsspeicher aufgebaut. Importiert wird weiterhin über PhpSpreadsheet.
- **Korrektur für umfangreiche Preisimporte:** Beim Hochladen wird im Standardformat nur das Tabellenblatt `Preise`, im Kompaktformat werden die Einheitentabellen ohne Formatierungsobjekte eingelesen; das Anleitungsblatt wird beim Import übersprungen. Die bestehenden Staffel- und Mengenpreisregeln werden in Paketen zu jeweils 250 Excel-Zeilen vorab geladen statt pro ausgefüllter Preiszeile einzeln aus MySQL abgefragt. Die Prüfung sämtlicher Zuordnungen, die Vorschau und die ausdrückliche Bestätigung bleiben erhalten. Die Einlesung der XLSX-Datei selbst erfolgt weiterhin über PhpSpreadsheet; große Dateien benötigen deshalb ausreichend PHP-FPM-Arbeitsspeicher.
- **Fünf Nachkommastellen:** Produkt-Preisstaffeln und manuelle Mengenpreise speichern `DECIMAL(15,5)`. Export und Vorlagen zeigen Preise mit fünf Dezimalstellen; der Import akzeptiert maximal fünf. Im Preisformular werden fünf Nachkommastellen jetzt **sichtbar und unverändert als deutsche Kommazahl** dargestellt (z. B. `12,34567`), unabhängig von der Darstellung nativer Zahlenfelder im Browser. Der Server normalisiert Komma- und Punktzahlen und validiert maximal fünf Stellen. Die zentrale JavaScript-Zahlenformatierung bewahrt die fünf Nachkommastellen auch nach dem Laden, bei Livewire-Navigation und nach Verlassen der Preisfelder; Mengen und andere Geldbeträge behalten ihre bisherige Genauigkeit. Rechnungssummen in Euro bleiben auf zwei Cent-Stellen gerundet.
- **Deployment:** Die Fünf-Dezimalstellen-Migration stammt aus einer früheren ERP11-Korrektur und muss bereits angewendet sein. Die aktuelle JavaScript-Korrektur benötigt **keine neue Migration**, aber einen Vite-Asset-Build (`npm ci` bei fehlenden Abhängigkeiten, danach `npm run build`), damit die neue `resources/js/german-numbers.js` über `public/build/` ausgeliefert wird. Vor einem Produktiv-Update eine Datenbanksicherung erstellen und vorhandene lokale Änderungen auf Dateikonflikte prüfen. **Wichtig:** SSH-Deployments mit `umask 027` ausführen (nicht mit `umask 077`); die umask allein garantiert keine passende Gruppenzugehörigkeit. Generierte `bootstrap/cache`- und `storage/framework/views`-Dateien sowie durch Git aktualisierte PHP-/Blade-Dateien müssen für PHP-FPM lesbar sein. Nach dem Update Eigentümer/Gruppe und effektiven Lesezugriff gezielt prüfen, danach bei Bedarf Laravel-Caches neu erstellen. Falsche Berechtigungen führten am 19.11., 29.11. und 03.12.2026 zu HTTP 500; die Korrektur beim Export wurde für `PriceExcelController.php` und `PriceExcelCompactWorkbook.php` mit `lager:www-data`, Modus `640`, erfolgreich geprüft. Neue Composer-Pakete sind nicht nötig.

### Preise – kompaktes Format und Verkaufssperre (ERP11.2 seit 30.11.2026, erweitert am 03.12.2026)

- Zusätzlich zum Standardformat steht ein kompaktes Excel-Format für Export und Importvorlage zur Verfügung. Beide Formate verwenden seit PR #162 dieselbe Kundengruppen-Reihenfolge und absteigende Mengenstaffeln.
- Für jede verwendete Produkteinheit mit exportierbaren Preisregeln entsteht ein eigenes Blatt; Produkte werden natürlich sortiert, Kundengruppen in der Excel-Reihenfolge Diamond → Gold → Silber (Silver) → Bronze → Spezieller Kunde (Kh / special cases), weitere Gruppen danach in ihrer bisherigen Namenssortierung und Mengenbereiche innerhalb jeder Kundengruppe numerisch absteigend (größte Menge zuerst). Im kompakten Export werden je Einheit und Kundengruppe nur Mengenstaffeln mit mindestens einem positiven Preis ausgegeben; vollständig leere Spalten entfallen, einzelne leere Preisfelder bleiben leer. Wird später ein Preis gesetzt, erscheint die entsprechende Spalte wieder automatisch. Einheiten ohne positive Preise behalten ihr Produktblatt ohne Preisspalten. Die vollständige kompakte Importvorlage und der Standardexport enthalten weiterhin alle Preisstaffeln. Die Zuordnungen im signierten V2-Format bleiben geschützt; neue Exporte mit null Preisspalten benötigen die aktualisierte Importlogik. Individuelle Preisregeln und die leere Standardregel ab 1 Einheit werden berücksichtigt.
- Kompakte, an Farahs Vorlage angelehnte gelbe Gruppenüberschriften, hellblaue Mengenüberschriften, schmale Spalten, fixierte Kopfzeilen, fünf Nachkommastellen; graue Preisfelder ohne passende Regel dürfen nicht ausgefüllt werden. Kompakt ist im Preisbereich die vorausgewählte Excel-Ansicht. Verborgene, per Anwendungsschlüssel signierte Zuordnungen schützen die Zuordnung; Produktnamen, Einheit und Spaltenüberschriften müssen unverändert bleiben.
- Der Import erkennt Standardformat sowie Kompaktformat V1/V2 automatisch und nutzt dieselbe Validierung, Vorschau und 100er-Paketverarbeitung. Rein formatierte, leere Zellen außerhalb der kompakten Matrix werden bei der Strukturprüfung ignoriert. Zusätzliche tatsächliche Inhalte (auch Nullwerte und Formeln) außerhalb des erlaubten Preisbereichs werden weiterhin mit genauer Zelladresse zurückgewiesen. Dateigrößen- und Matrixlimits sowie die signierten Preiszuordnungen bleiben unverändert. Die Vorschau nennt bei kompakten Dateien die Excel-Zelle. V2 speichert den ursprünglichen Preis und Export-/Vorlagenmodus in den signierten Metadaten; das Leeren eines zuvor befüllten Preisfeldes im aktuellen Export wird als `Nicht verkaufbar` vorgeschlagen. Nur nach Auswahl und Bestätigung wird der Preis auf `NULL` gesetzt. Leere V1-Dateien, Standarddateien und Importvorlagen deaktivieren nichts. Ein zwischenzeitlich geänderter ursprünglicher Preis wird zurückgewiesen (ein bereits identisches Ergebnis ist idempotent).
- Kompaktformat: maximal 50.000 Preisfelder einschließlich Lücken und 500 Preisspalten pro Blatt. Bei sehr vielen individuellen Mengenbereichen oder doppelt vorhandenen gleichartigen Regeln bitte Standardformat oder eine einzelne Kundengruppe verwenden. Der Standardexport bleibt speicherschonend; das Kompaktformat verwendet PhpSpreadsheet. Der isolierte Lasttest mit künstlichen Daten (599 Produkte, 17.622 Preiszuordnungen) war erfolgreich: Export 2,22 s, Vorschau 3,73 s, Import 21,18 s, RAM-Spitze 113 MB.

- **Verkaufssicherheit:** Neue und bearbeitete Angebote sowie Preisvorschauen verlangen für Kundengruppe und Menge eine passende positive Preisregel. Fehlende, leere oder alte Nullpreise sperren die Position serverseitig, auch bei manuell eingetragenem Positionsgesamtpreis. Eine unbegrenzte obere Staffel bleibt unterstützt. Die direkte Preisverwaltung zeigt fehlende Preise leer an und akzeptiert bewusst leere Felder. Bereits gespeicherte Angebots- und Rechnungspositionen werden durch die Preisänderung nicht automatisch umgerechnet; offene Altangebote mit Nullpreis vor Übergabe kontrollieren.
- **Migration/Deployment:** `2026_11_30_230000_make_missing_sale_prices_nullable.php` erlaubt `NULL` in beiden Preistabellen und wandelt vorhandene numerische Nullpreise in `NULL` um. Neue Staffelregeln starten leer. Die produktive MySQL-Migration wurde am 30.11.2026 erfolgreich auf Commit `385e471a7b4aa458b1f883b156b7b72dd0c1b289` (PR #161) ausgeführt, nach erfolgreicher CI unter PHP 8.4/8.5 (392 bestandene Tests, 1 übersprungen, 1 risky) und verifiziertem Wartungsbackup `lager-manual-20261130-232633-86ca7a39.sql.gz`. Die 450 früheren Nullpreise wurden auf `NULL` gesetzt (30 verkaufsrelevant, 420 ungenutzte Staffelregeln für manuell bepreiste Produkte). Alle 17.520 positiven Staffelpreise, 16 positiven manuellen Preise und bestehenden Angebotspositionen blieben laut Vorher-/Nachher-Prüfsummen unverändert. PHP-FPM und Nginx waren nach dem Deployment aktiv; die Anwendung wurde wieder freigegeben. PHP-FPM: 512M RAM-Limit, 120 s Zeitlimit, 12M Upload, 16M POST; Nginx: 20M Request-Limit. Vier offene Altangebote enthalten insgesamt elf vorab festgestellte problematische Positionen; diese separat fachlich kontrollieren. Der produktive Excel-Import und der anschließende erneute Export wurden am 30.11.2026 erfolgreich durchgeführt. Der Vergleich der sichtbaren Preisfelder des erneuten Exports mit der freigegebenen Importdatei ergab keine Abweichungen. Ein Rollback der Migration setzt `NULL` wieder auf `0`; eine Rückkehr zum alten Verkaufscode ist deshalb ohne kontrollierte Rücksicherung nicht sicher.
- **Abschluss Preisimport (30.11.2026):** 17.538 Gramm-Preisänderungen (9.770 positive Zielpreise, davon 18 zuvor leer; 7.768 bisher positive Preise deaktiviert). Nach dem Import: 9.770 positive und 7.780 leere Gramm-Preisfelder bei 585 Gramm-Produkten; 16 positive manuelle Preise für Stück/Liter unverändert. Farahs `Kh (special cases)` entspricht Spezieller Kunde. Fehlende Preisstaffeln und nicht eindeutig zuordenbare Gramm-Produkte bleiben gesperrt. Offene fachliche Nachpflege: 42 Gramm-Produkte ohne eindeutige Zuordnung, 21 nicht zugeordnete Farah-Zeilen, Diamond-Sonderfälle der Produkte 1 und 2, doppelte Nr. 157 (auch 157 T prüfen), Produkt 226 sowie manuelle Preise für Stück/Liter. Die elf problematischen Positionen in vier Altangeboten wurden nicht automatisch umgerechnet; vor Weiterbearbeitung/Auslieferung prüfen. Der abschließende manuelle Browser-Test der Angebotspreisberechnung wurde noch nicht bestätigt; nicht als bestanden dokumentieren. Die genannten Zahlen und Zuordnungsfälle beschreiben ausdrücklich den Stand vom 30.11.2026, nicht den aktuellen Dezember-Preisbestand. Neue Preise über einen aktuellen signierten Kompaktexport oder die vollständige Importvorlage pflegen. Die Geschäfts-Excel-Dateien werden nicht in GitHub eingecheckt.
- **Abschluss Kompaktexport (03.12.2026, PR #162/#163):** Die Sortierung Diamond → Gold → Silber → Bronze → Spezieller Kunde sowie absteigende Mengenbereiche gelten in Standard- und Kompaktformat. Neue Gruppen werden nach den bekannten Gruppen ergänzt. Im Kompaktexport entfallen nur Spalten ohne positiven Preis über alle Produkte der jeweiligen Einheit und Kundengruppe; einzelne Leerfelder und Produkte ohne Preise bleiben erhalten. Die vollständige Vorlage enthält auch derzeit nicht bepreiste Staffeln. Export und Vorlage wurden nach Installation geprüft. Eine zusätzliche bepreiste Staffel bleibt bewusst sichtbar, selbst wenn sie in einer externen Vergleichsliste nicht existiert. Keine Änderung von Preisen, Gruppennamen oder Angebotsberechnungen durch die Exportanpassung.
- **Abschluss formatierungstoleranter Preisimport (03.12.2026, PR #165):** Ursache der Meldung `Ungültiger Aufbau des kompakten Preisblatts` war die durch leere, formatierte Randzellen erweiterte Excel-Tabellenbreite. `PriceExcelCompactWorkbook::lastContentRow()` ermittelt die Grenzen anhand tatsächlicher Zellinhalte statt gemeldeter Tabellenabmessungen. Formatierte leere Randzellen werden ignoriert. Nicht leere Inhalte einschließlich Nullwerten und Formeln außerhalb der zulässigen Matrix werden mit Zelladresse abgelehnt. Die unveränderten Größenlimits, V1/V2-Zuordnungen, Signaturprüfung und Preisvalidierung bleiben bestehen. Der Regressionstest umfasst Vorschau, Bestätigung und gespeicherten Zielpreis; der Betreiber hat nach Installation die Funktion mit der ursprünglich abgelehnten Datei bestätigt. Die Bestätigung der endgültigen Übernahme sämtlicher Geschäfts-Preisänderungen ist davon zu unterscheiden.

### Chargen & FIFO

- Wareneingänge und Chargenverwaltung
- Chargenliste als Excel-Datei (`chargen.xlsx`) exportieren und importieren; im Chargenbereich stehen beide Aktionen direkt zur Verfügung.
- Chargen-Excel-Import mit Vorschau und Einzelzeilenauswahl: neue Chargen anlegen, bestehende per interner ID (alternativ eindeutiger Batchnummer) aktualisieren und Chargennummern bei unveränderter Zuordnung umbenennen.
- Importierte Mengenänderungen erzeugen protokollierte Lagerbewegungen (`in`/`adjustment`); für die Übernahme von Bestandsänderungen ist das Bestätigungswort `BESTAND` erforderlich. Die Datenbank wird erst bei Bestätigung geändert.
- Bestandsreduzierungen unter den bereits für Angebote oder Filialausgänge reservierten Gesamtbestand werden verhindert.
- Aus dem Export entfernte Zeilen werden **nicht** gelöscht oder archiviert. Stale Exportdaten und Änderungen seit der Vorschau werden zurückgewiesen; bestehende Reservierungen, Preise und historische Vorgänge werden nicht importiert.
- Excel-Spalten: `batch_number`, `product`, `quantity`, `expires_at`, `received_at`. Verborgene IDs und Exportmetadaten dienen der sicheren Zuordnung. Neue Chargen setzen ein vorhandenes aktives Produkt voraus, leeres Ablaufdatum wird für neue Chargen aus der Standardfrist ermittelt.
- Automatische Batchnummern (ERP-Änderung 03): Bleibt die Chargennummer leer, wird eine Nummer mit maximal 10 Zeichen im Format `OW` + `JJMMTT` + laufende Tagesnummer erzeugt (z. B. `OW26121501`). Vergebene Nummern werden übersprungen; ab der 100. automatischen Charge eines Tages wird `OW` + 8 zufällige, eindeutige Ziffern verwendet. Bestehende Chargennummern (auch das frühere Format `BATCH-JJJJMMTT-HHMMSS-NNN`) und manuell eingegebene Nummern bleiben unverändert. Keine Migration; Tests: `tests/Feature/BatchNumberFormatTest.php`. Browser-Abnahme am 15.12.2026 bestätigt.
- Konfigurierbares Standard-Ablaufdatum für neue Chargen
- FIFO-Warenausgang nach ältester Charge
- Mengenanpassungen mit Bestandsbewegungen
- Ablaufdatum und FIFO-Status
- Erweiterte Suche nach:
  - Batchnummer
  - Produkt
  - Code-Nummer
  - Fake Name
- Suche mit „Exakter Wert“
- Sortierung nach Batchnummer, Produkt, Menge, Ablaufdatum und Wareneingang

### Lagerbestand & Reservierungen

- Bestandsführung über Chargen
- Reservierungen durch aktive Angebote
- Reservierungen durch aktive Filialausgänge
- Mindestbestand-Schutz
- Warnungen für niedrigen und kritischen Bestand
- Konfigurierbarer prozentualer Vorwarnbereich
- Warnungsübersicht mit Excel-Export

### Filialausgänge

- Der Filial-Lieferschein zeigt die vorhandene interne Lagernotiz unter den Produktpositionen an. Leere Notizen werden ausgelassen; längere Texte mit Zeilenumbrüchen werden über weitere PDF-Seiten verteilt, ohne die Fußzeile zu überlagern. Zugriffsrechte für die PDF bleiben Manager und Lager vorbehalten.
- Arabische Lagernotizen werden beim PDF-Export zeilenweise für Dompdf aufbereitet (verbundene Zeichen, rechtsbündige Darstellung, lateinische Zeilen bleiben unverändert). Die Datenbanknotiz bleibt im Original erhalten. Dafür wird `khaled.alshamaa/ar-php` v7 via Composer benötigt; beim Serverupdate vor der Freigabe `composer install --no-dev --prefer-dist --optimize-autoloader` ausführen.
- Mehrere Produkte pro Filialausgang
- Filialauswahl
- Statusbasierter Workflow
- Bestandsreservierung bereits während des offenen Vorgangs
- Bearbeiten und Löschen mit automatischer Bestands-/Reservierungsanpassung
- Eigener Lieferschein
- Erweiterte Suche nach Filialausgang, Produkt, Mitarbeiter und Notiz
- Filter nach Filiale und Status
- Suche mit „Exakter Wert“
- **Filialausgang-Historie:** Übergebene, ausgegebene und stornierte Filialausgänge bleiben für berechtigte Rollen in der Liste auffindbar und über eine schreibgeschützte Detailansicht mit Status, Mitarbeiter, Positionen und Notiz einsehbar. Verkauf kann auch nach Übergabe/Abschluss lesen, aber weiterhin nicht bearbeiten; Manager/Admin behalten ihre bisherigen Rechte. Im Lager bleiben noch nicht übergebene offene Verkaufsentwürfe unsichtbar, und stornierte Vorgänge sind ausschließlich lesbar.
- Rollenbasierte Übergabe zwischen Verkauf und Lager:
  - Verkauf erstellt und bearbeitet den Vorgang im Status **Offen**
  - Verkauf übergibt mit **In Bearbeitung** an das Lager
  - danach ist der Vorgang für Verkauf nicht mehr bearbeitbar
  - Lager sieht Vorgänge erst ab **In Bearbeitung**
  - Lager kann Status vorwärts und rückwärts ändern
  - Rückgabe auf **Offen** gibt den Vorgang wieder an Verkauf zurück
- **Korrektur 504 bei vielen Positionen (ERP-Änderung 06, 15.12.2026):** Die Produktauswahl im Formular „Filialausgang erstellen/bearbeiten“ berechnete den verfügbaren Bestand jedes Produkts in jeder Positionszeile einzeln (bei 28 Positionen ca. 127.000 Datenbankabfragen, ca. 62 s → Nginx-Timeout 504). Der verfügbare Bestand wird jetzt einmal pro Seitenaufruf mit drei gruppierten Abfragen berechnet (gleiche Formel wie `Product::available_stock`: Chargenbestand minus reservierende Angebote und Filialausgänge). Messung am größten Produktiv-Filialausgang: 0,23 s und 12 Abfragen. Bestandsprüfung beim Speichern, FIFO-Abbuchung, Sperren, Transaktionen und Rollenrechte sind unverändert. Keine Migration. Tests: `tests/Feature/BranchWithdrawalFormPerformanceTest.php`. Browser-Abnahme am 15.12.2026 bestätigt.

### Angebote & Rechnungen

- Angebotsverwaltung mit mehreren Produktpositionen
- Der Angebotseditor berechnet verfügbare Mengen per Sammelabfragen für Chargen, Angebots- und Filialreservierungen; archivierte Produkte werden in der Neuauswahl ausgeblendet.
- Automatische Lagerreservierung
- Kundenauswahl mit Kundengruppe
- Suchbare Dropdowns mit echten Platzhaltern
- Erweiterte Suche nach:
  - Angebotsnummer
  - Kunde
  - Kundennummer
  - Produkt
- Suche mit „Exakter Wert“
- Statusfilter
- Konfigurierbare alphanumerische Angebotsnummern, z. B.:
  - `00111`
  - `AL00001`
  - `ANG-00050`
- Preisvorschau je Produkt und Menge
- Automatische Preisberechnung aus Preisregeln
- Manuell überschreibbarer Gesamtpreis je Angebotsposition
- Manuelle Überschreibung verändert die zentrale Preisregel nicht
- Versandart und Versandpreis
- Versandpreis wird im Formular netto erfasst und intern als Brutto-Wert weitergeführt
- Kartonanzahl bei Lieferung
- Pflichtfeld-Markierungen direkt im Formular
- Technische 422-Seiten bei ungültigen Mengen werden vermieden; Validierungsfehler erscheinen im Formular
- Interne Angebotsnotizen für ERP-Benutzer
- Optionale 19 % Mehrwertsteuer je Angebot (ERP-Änderung 01), siehe Abschnitt „Angebote – optionale 19 % Mehrwertsteuer“

### Angebote – optionale 19 % Mehrwertsteuer (ERP-Änderung 01)

**Funktion**

- Checkbox „19 % Mehrwertsteuer hinzufügen“ im Angebotsformular, unabhängig von der gewählten PDF-Vorlage.
- Bei neuen Angeboten standardmäßig deaktiviert; die Auswahl wird pro Angebot in `offers.vat_rate` gespeichert (`19` oder `0`) und beim Bearbeiten übernommen.
- Live-Berechnung im Formular: Warensumme, „19 % MwSt. auf Waren“, Versand (brutto) und Gesamtbetrag.
- Detailansicht, Angebotsliste („Dokumentbetrag“), Angebots- und Rechnungs-PDF beider Vorlagen verwenden dieselbe Berechnung `Offer::documentAmounts()`.
- Eine deaktivierte Checkbox bedeutet lediglich „keine MwSt. auf dem Dokument“ und wird nicht als gesetzliche Steuerbefreiung ausgewiesen.

**Berechnung** (centgenau, `Offer::documentAmounts()`)

- MwSt. auf Waren = Warensumme netto × 19 %.
- Versandkosten werden brutto gespeichert. Bei aktivierter MwSt. wird der enthaltene Steueranteil herausgerechnet (keine doppelte Besteuerung); bei deaktivierter MwSt. zählt der Versandpreis unverändert.
- Bei Abholung wird kein Versand berechnet, auch wenn ein Versandpreis gespeichert ist.
- Gesamt = Warensumme + MwSt. auf Waren + Versand brutto; Netto + MwSt. = Gesamt.

**Historische Angebote**

- Angebote vor Einführung haben `vat_rate = NULL` und werden unverändert dargestellt (Vorlage „Mit Firmendaten“ weiterhin mit MwSt. aus der Vorlage, Vorlage „Ohne Firmendaten“ ohne MwSt.).
- Beim Bearbeiten eines Altangebots mit Vorlage „Mit Firmendaten“ ist die Checkbox vorausgewählt, damit die bisherige Darstellung erhalten bleibt.

**Datenbank**

- Migration `2026_12_07_211300_add_vat_rate_to_offers_table` (nullable `unsignedTinyInteger vat_rate`), produktiv am 07.12.2026 ausgeführt; Backup unmittelbar davor: `lager-manual-20261207-211249-61f5b12a.sql.gz`.

**Bekannte Einschränkung / offene fachliche Entscheidung**

- `offers.total`, Statistiken und automatische Kundenkonto-Buchungen basieren wie bisher auf der **Warensumme netto** (ohne MwSt. und Versand). Ob Kundenkonto-Buchungen künftig den Dokumentbetrag verwenden sollen, ist eine separate fachliche Entscheidung.

**Prüfstatus**

- Regressionstests: `tests/Feature/OfferVatTest.php` (Berechnung, Speichern/Bearbeiten, Validierung, Standardzustand, beide PDF-Vorlagen, Altangebote, PDF-Ausgabe).
- Echte PDF-Beispiele beider Vorlagen (Angebot/Rechnung) geprüft; Browser-Abnahme durch den Betreiber am 14.12.2026 bestätigt.

### Übergabe Verkauf → Lager bei Angeboten

- Verkauf kann ein Angebot im Status **Angebot** bearbeiten
- Verkauf übergibt es mit **In Bearbeitung** an das Lager
- ab diesem Zeitpunkt kann Verkauf den Vorgang nicht mehr bearbeiten oder stornieren
- Lager sieht nur übergebene Angebote
- Lager kann zwischen zulässigen Lagerstatus vor- und zurückgehen
- Rückgabe von **In Bearbeitung** auf **Angebot** übergibt den Vorgang wieder an Verkauf
- **Erledigt** bleibt final, da die FIFO-Buchung bereits erfolgt ist

### Lager-Benachrichtigungen

Für die Rolle **Lager** gibt es persistente Benachrichtigungen für neu übergebene Aufträge:

- neue Benachrichtigung bei **Angebot → In Bearbeitung**
- neue Benachrichtigung bei **Filialausgang → In Bearbeitung**
- **Neue interne Bestellnotizen:** Wird in einer bereits für das Lager sichtbaren Bestellung (In Bearbeitung, Abholbereit oder Erledigt) eine neue interne Notiz geschrieben, erhalten alle anderen aktiven Lager-Mitarbeiter je eine eigene ungelesene Benachrichtigung. Verkäufer- und Manager-Notizen werden an alle aktiven Lager-Mitarbeiter gemeldet, Lagermitarbeiter erhalten keine Eigenbenachrichtigung.
- Die Meldung nennt die Bestellung, den Verfasser und einen kurzen Notiz-Auszug. Ein Klick führt direkt zur internen Notizsektion der Lager-Bestellung. Jede Notiz hat einen unabhängigen Gelesen-Status pro Empfänger.
- Vor der Übergabe angelegte Notizen werden aus Rollen- und Datenschutzgründen nicht direkt ans Lager gemeldet; sie sind nach der Übergabe im Auftrag lesbar. Bei Rückgabe oder Stornierung werden nicht mehr gültige Lager- und Notizmeldungen ausgeblendet.
- Glocke mit rotem Ungelesen-Zähler für Aufträge und Notizen im Lager-Benutzerbereich der Sidebar
- Benachrichtigungen bleiben nach Neuladen, Abmelden und erneutem Anmelden erhalten
- Öffnen der Benachrichtigungsliste markiert nichts als gelesen
- erst der Klick auf eine konkrete Benachrichtigung markiert genau diese Meldung als gelesen
- Angebotsmeldungen öffnen direkt den Lagerauftrag
- Filialausgangsmeldungen öffnen die gefilterte Filialausgangsansicht
- automatische Aktualisierung des Zählers im Browser (alle 20 Sekunden sowie beim Öffnen der Glocke und nach erneutem Aktivieren des Tabs)
- eigener Gelesen/Ungelesen-Stand pro Lager-Mitarbeiter
- Rückgabe eines Auftrags an Verkauf entfernt nicht mehr gültige Lagerbenachrichtigungen
- Benachrichtigungsrouten sind serverseitig ausschließlich für die Rolle **Lager** zugelassen

### Preislogik

Das System unterstützt zwei Preisarten je Produkt/Kategorie:

1. **Preisstaffeln**
   - Preis nach Kundengruppe und Mengen-/Gewichtsstufe

2. **Manuelle Preisregeln**
   - mehrere Mengenbereiche pro Produkt und Kundengruppe
   - optional offene Obergrenze
   - wird verwendet, wenn die Produktkategorie keine Preisstaffeln nutzt

Zusätzlich kann der Gesamtpreis einer einzelnen Angebotsposition manuell angepasst werden.

#### Preise für alle Kundengruppen (ERP-Änderung 02)

- Auf der Seite **Preise** enthält das Kundengruppen-Dropdown die Option **„Alle Kundengruppen“** (z. B. für Parfümflaschen mit einheitlichem Preis).
- Bei dieser Auswahl werden die eingetragenen Staffelpreise bzw. manuellen Mengenregeln des Produkts beim Speichern für **jede** Kundengruppe übernommen. Die bisherigen Preise aller Gruppen für dieses Produkt werden ersetzt; andere Produkte bleiben unverändert. Leere Staffelfelder bedeuten auch hier „nicht verkaufbar“.
- Als Startwerte werden die Preise der ersten Gruppe (Reihenfolge Gold, Silber, Diamond, …) angezeigt. Unterscheiden sich die Gruppen aktuell, weist ein Hinweis darauf hin. Vor dem Speichern erscheint eine Sicherheitsabfrage (CSP-konform über `public/js/price-apply-all-runtime.js`).
- Speichern erfolgt in einer Transaktion für alle Gruppen; bei Validierungsfehlern (z. B. überlappende Mengenbereiche) wird keine Gruppe verändert. Pro Gruppe entsteht ein Eintrag im Aktivitätsprotokoll mit `copied_from_group`.
- Berechtigung unverändert: Admin, Manager und Verkauf (serverseitig über die Route geprüft). Die Einzelgruppen-Bearbeitung funktioniert wie bisher.
- Keine Migration. Bereits gespeicherte Angebots- und Rechnungspositionen werden nicht umgerechnet.
- Tests: `tests/Feature/PriceApplyAllGroupsTest.php` (11 Tests). Browser-Abnahme am 15.12.2026 bestätigt.

### Kunden

- Kundennummer
- Firmenname und optionaler **Kundenname** (Ansprechpartner) als getrennte Felder (ERP09)
- Kundengruppen
- E-Mail
- Telefon / WhatsApp mit Ländervorwahl
- USt-Nummer
- Rechnungsadresse
- optionale abweichende Lieferadresse
- interne Kundennotiz
- Kunden-Wallet / Buchungen
- Umsatz- und Produktübersicht abgeschlossener Vorgänge
- dauerhafter **Lieferschein-Hinweis** je Kunde
- Erweiterte Suche nach Kundennummer, Kunde (Firmenname und Kundenname), E-Mail, Telefon, Stadt (Rechnungs-/Lieferstadt) und USt-Nummer
- Kundengruppenfilter und „Exakter Wert“

Beispiel für einen dauerhaften Lieferschein-Hinweis:

```text
Kunde braucht Karton ohne Logo
```

Dieser Hinweis wird automatisch auf Lieferscheinen des ausgewählten Kunden angezeigt, aber nicht auf Angebot oder Rechnung.

### Statistik – Jahresübersicht Verkauf als Excel und PDF (26.12.2026)

- Neuer Block „Jahresübersicht“ oben auf der Statistikseite: Jahr wählen, „Excel“ oder „PDF“ herunterladen. Nur Manager und Administrator (Route mit `role:manager`, wie die Statistik); jeder Export wird als „Jahresübersicht exportiert“ protokolliert. Wählbar sind die Jahre vom ersten erledigten Angebot bis zum laufenden Jahr.
- Grundlage: nur erledigte Bestellungen mit **vereinbarten Preisen**; der Monat richtet sich nach dem **Dokumentdatum** (letzte inhaltliche Bearbeitung, sonst Erstellung – wie auf Angebot und Rechnung). Die Zahlen können daher von den Statistik-Kacheln abweichen, die nach Erledigungsdatum zählen.
- Beträge wie auf der Rechnung (`Offer::documentAmounts()`, Cent-Rechnung): Warenwert netto, Versand netto (nur bei Lieferung), MwSt. (nur bei Bestellungen mit MwSt.), Brutto. Mengen: Gramm → kg, Liter und Stück getrennt.
- Excel (`App\Support\YearlySalesReportWorkbook`): Blätter Monatsübersicht (mit Jahreszeile als Formeln), Kategorien (Warenwert und Menge je Monat), Produkte (alle verkauften Produkte je Einheit nach Menge, mit Summen), Top-Kunden (50) und Filialausgänge (ausgegebene, je Filiale/Einheit/Monat nach Ausgabedatum). Zahlen bleiben echte Zahlen.
- PDF (`pdf.yearly-sales-report`, A4 quer): Seite 1 Kennzahlen, Monatsdiagramm und Monatstabelle; Seite 2 Kategorien, Top 10 Produkte und Kunden, Filialausgänge; danach „Alle verkauften Produkte“ je Einheit (kg, L, Stück) nach verkaufter Menge absteigend mit Warenwert netto, Umsatzanteil, Bestellungen und Summen.
- Gemeinsame Auswertung in `App\Services\YearlySalesReportService`, Controller `StatisticsYearlyReportController`. Nur lesend, keine Migration, kein neues Paket. Positionen mit 0 € (z. B. Proben) werden mit ihrer Menge und 0 € angezeigt.
- Tests: `tests/Feature/YearlySalesReportTest.php`.

### Statistik – Filialausgänge je Filiale (23.12.2026)

- Neuer Bereich mit je einer Karte pro Filiale (Hauptfiliale, DEZ Filiale): Anzahl der Ausgänge und Produkte, Gesamtmenge je Einheit sowie Rangliste der meistgefragten Produkte mit Menge und Anzahl der Ausgänge (`StatisticsService::branchRankings`, Ansicht `pages/statistics/partials/branch-ranking-row`).
- Grundlage: nur ausgegebene Filialausgänge (`issued`) im gewählten Zeitraum (Ausgabedatum, sonst Erstellungsdatum); die Statistikfilter Filiale, Produkt, Kategorie, Lieferant und Mitarbeiter wirken mit.
- Mengen wie in der Lagerübersicht: Gramm → kg, Liter und Stück separat. Sortierung: kg (Düfte) vor L vor Stück, innerhalb der Einheit nach Menge, dann nach Anzahl der Ausgänge.
- Plätze 1–10 direkt sichtbar, weitere bis Platz 100 hinter „Mehr anzeigen“ (natives `<details>`, kein JavaScript). Nur Anzeige, keine Migration.
- Tests: `tests/Feature/StatisticsBranchRankingTest.php`.

### Lager-Glocke – Browser-Hinweise mit Ton (23.12.2026)

- In der Lager-Glocke schaltet „Hinweise mit Ton aktivieren“ pro Gerät/Browser Klingelton und Browser-Benachrichtigung ein (Einstellung im `localStorage`, Berechtigung über die Notification-API). Ausschalten über denselben Button.
- Auslöser: neue ungelesene Lager-Benachrichtigungen (Lagerauftrag, Filialausgang, interne Notiz) aus dem bestehenden Glocken-Endpunkt; Abfrage beim Seitenaufruf, beim Zurückwechseln in den Tab und alle 20 Sekunden. Bereits gemeldete IDs werden gemerkt (max. 200), vorhandene Einträge klingeln beim ersten Aufruf nicht; mehrere Tabs melden einen Eintrag nur einmal. Klick auf den Hinweis öffnet den Eintrag.
- Ton per Web Audio im Browser erzeugt (keine Audiodatei); Hinweise über den Service Worker `public/sw.js` (nur `notificationclick`, kein Caching, kein `fetch`-Handler), Rückfall auf `new Notification`. Logik: `public/js/warehouse-alerts.js` (reine Funktionen) und `public/js/warehouse-notifications-runtime.js`; CSS in `public/css/csp/app-sidebar.css`. CSP unverändert.
- Einschränkungen: Nur bei geöffneter Seite; bei gesperrtem Handy oder minimiertem Browser kommt meist nichts. Der Ton ist erst nach der ersten Bedienung einer Seite erlaubt (Autoplay-Regeln). iPhone/Safari zeigt Hinweise nur für zum Home-Bildschirm hinzugefügte Seiten. Echte Push-Benachrichtigungen (Web Push) wären eine eigene Erweiterung mit Paket und Migration.
- Keine Migration. Tests: `tests/Feature/WarehouseBrowserAlertsTest.php`, `tests/JavaScript/warehouse-alerts.test.mjs`.

### Chargenliste – ganze Zeile klickbar (23.12.2026)

- Ein Klick auf eine Zeile der Chargenliste öffnet die Charge (Bearbeiten-Seite, wie der Stift); Tastatur: Tab + Enter. Buttons und Formulare in der Zeile (z. B. Löschen) lösen keine Navigation aus.
- Umsetzung über die bestehende Zeilenlogik `initClickablePreviewRows` in `resources/js/app.js`: Ziel ist der „Vorschau“-Button oder, falls keiner vorhanden, ein mit `data-row-link` markierter Link. Andere Listen bleiben unverändert. Nach Änderungen `npm run build`.
- Keine Migration. Tests: `tests/Feature/BatchRowLinkTest.php`, `tests/JavaScript/clickable-rows.test.mjs`.

### Listenfilter merken (23.12.2026)

- Middleware `App\Http\Middleware\RememberListFilters` (Web-Gruppe): Filter, Suche und Seite einer Liste werden in der Sitzung gemerkt. Wird die Liste ohne Parameter aufgerufen (Menü, „Zurück“-Button, Browser-Zurück), leitet sie auf die gemerkte Ansicht weiter, solange der Benutzer im Bereich der Liste geblieben ist (z. B. Angebotsliste → Angebot → Bearbeiten/PDF → Liste).
- Verworfen wird der Filter beim Aufruf einer Seite außerhalb des Bereichs (auch einer anderen Liste), mit „Zurücksetzen“ (`?reset=1`) und in einer neuen Browsersitzung: Die Zuordnung hängt an dem Sitzungs-Cookie `erp_list_context` ohne Ablaufdatum (HttpOnly, Secure). Die Login-Sitzung bleibt unverändert. Browser mit „Sitzung wiederherstellen“ können Sitzungs-Cookies behalten; deshalb verfallen gemerkte Filter zusätzlich nach 30 Minuten ohne Seitenaufruf (`RememberListFilters::IDLE_MINUTES`).
- Listen und Bereiche: `RememberListFilters::LISTS` (Angebote, Lager-Angebote, Kunden, Produkte inkl. Verkauf, Chargen, Filialausgänge Lager/Verkauf, Kategorien, Lieferanten, Warnungen, Sicherheit). Nur echte Seitenaufrufe (GET, keine AJAX-/JSON-Anfragen) zählen; leere Felder werden nicht gemerkt; Meldungen bleiben über die Weiterleitung erhalten. Die Controller validieren die Parameter unverändert.
- Keine Migration. Tests: `tests/Feature/RememberListFiltersTest.php`.

### Angebotsnummer ohne Präfix in der Vorlage ohne Logo (21.12.2026)

- Das Angebots-PDF der Vorlage „ohne Firmendaten & Logo“ zeigt bei „OFFER NR.:“ nur den Ziffernteil der Nummer (`Offer::offerNumberWithoutPrefix()`, z. B. „AL00261“ → „00261“, führende Nullen bleiben), auf der ersten und allen Folgeseiten.
- Unverändert: gespeicherte Angebotsnummer und Nummernvergabe, Listen, Suche, Protokolle, Rechnung ohne Logo („INVOICE NR.: AL…“), Vorlage mit Logo und Lieferscheine. Nur Anzeige, keine Migration.
- Tests: `tests/Feature/OfferNumberWithoutPrefixPdfTest.php`.

### Lagerbestand nach Einheiten und Kategorien (ERP15, 20.12.2026)

- Statistik → Lagerübersicht: Gesamtbestand, Reserviert und Verfügbar je Einheit statt einer Mischsumme. Gramm wird in kg umgerechnet, Liter und Stück separat (`App\Support\StockUnitTotals`, Reihenfolge kg, L, Stück).
- Kategorien: Die Kategorieliste zeigt je Kategorie die Spalten Gesamtbestand, Reserviert und Verfügbar je Einheit; die Kategorievorschau zeigt dieselben Werte unter „Eigenschaften“. Enthält eine Kategorie Produkte mit verschiedenen Einheiten, steht jede Einheit in einer eigenen Zeile. Grundlage sind die aktiven Produkte der Kategorie mit `Product::preloadStock` (gleiche Werte wie „Verfügbare Menge“, inkl. Filialausgangs-Reservierungen); die Produkttabelle der Vorschau lädt Bestände jetzt gebündelt.
- Nur Anzeige: gespeicherte Bestände werden nicht gerundet oder verändert; keine Migration.
- Tests: `tests/Feature/StatisticsStockUnitsTest.php`.

### Angebotsverlauf und Dokumentdatum der PDFs (20.12.2026)

- Angebots- und Lageransicht zeigen unten den Bereich „Verlauf“ (`App\Support\OfferHistory`, Komponente `x-offer-history`, CSS `public/css/csp/offer-history.css`). Grundlage ist das Aktivitätsprotokoll des Angebots: erstellt, bearbeitet, Preise auf heutige Preise umgestellt, Statuswechsel, Übergabe „Vom Verkauf an das Lager“, Rückgabe „Vom Lager an den Verkauf“, erledigt, storniert, Reservierung abgelaufen – jeweils mit Benutzer, Rolle, Datum und Uhrzeit, neueste zuerst. Einträge ohne Benutzer erscheinen als „System (automatisch)“. PDF-Erzeugungen und interne Notizen erscheinen nicht im Verlauf.
- Verlaufseinträge sind reine Anzeige und erzeugen keine Benachrichtigungen oder Nachrichten. Die Lageransicht zeigt keine Beträge.
- `offer.updated` speichert seit 20.12.2026 die geänderten Felder (Kunde, MwSt., Vorlage, Versandart, Versandkosten, Kartons, HelloCash-Nummer, Hinweis) sowie hinzugefügte, entfernte und in der Menge geänderte Positionen und alte/neue Warensumme. Ältere Bearbeitungen zeigen nur die Warensumme.
- Die Zeile „Bearbeitet“ in den Angebotslisten (ERP A) wurde entfernt.
- Dokumentdatum aller Angebots-PDFs (Angebot, Rechnung, Lager- und Kundenlieferschein, mit und ohne Logo): `Offer::documentDate()` = letzte inhaltliche Bearbeitung (`offers.content_updated_at`), sonst Erstellungsdatum. Statuswechsel, Übergaben und die Preisumstellung auf heutige Preise ändern es nicht. Ersetzt das feste Übergabedatum aus ERP C auf den PDFs (`in_progress_at`/`deliveryNoteDate()` bleiben erhalten). Angebote zeigen zusätzlich „Gültig bis“; die Seitenaufteilung bleibt unverändert.
- Migration `2026_12_20_220000_add_content_updated_at_to_offers_table`: neue Spalte, für bestehende Angebote aus der letzten `offer.updated`-Protokollzeile befüllt (86 von 147); andere Werte unverändert.
- Einschränkung: Das Filialausgangs-PDF zeigt weiterhin das Tagesdatum.
- Tests: `tests/Feature/OfferHistoryTest.php`; angepasst `DeliveryNoteFixedDateTest`, `OfferInProgressDateTest`.

### Ausgebuchte Chargen (20.12.2026)

- Chargen mit Menge 0 bleiben als Nachweis erhalten und werden nicht ausgeblendet. In der Chargenliste ist die Zeile grau und der FIFO-Status zeigt „Ausgebucht“; im Produktdetail ist die Karte grau mit Kennzeichen „Ausgebucht“.
- Das Löschen leerer Chargen über die Chargenliste bleibt für Manager und Lager unverändert möglich.
- Seit 20.12.2026 wird jede Chargenlöschung als `batch.deleted` im Aktivitätsprotokoll erfasst (Benutzer, Zeitpunkt, IP, Batchnummer, Produkt, Wareneingang, Ablaufdatum, Anzahl verknüpfter Lagerbewegungen) und im Dashboard als „Charge gelöscht – Charge … · Produkt …“ angezeigt. Prüfung, Löschung und Protokoll laufen in einer Transaktion mit Zeilensperre. Frühere Löschungen sind nicht rekonstruierbar.
- Tests: `tests/Feature/BatchDepletedLabelTest.php`, `tests/Feature/BatchDeletionActivityLogTest.php`.

### Dynamische Seitenaufteilung der PDFs (18.12.2026)

- Seiten werden nicht mehr nach festen Positionsgrenzen, sondern anhand gemessener Zeilenhöhen und echter Textbreiten (Glyphbreiten der Exo-Schrift, `App\Support\PdfTextMetrics`) gefüllt. Gemeinsame Planung in `App\Support\PdfPagePlanner`; Vorlagenmaße in `DeliveryNoteLayout`, `BranchWithdrawalDeliveryNoteLayout` und `OfferDocumentLayout` (mit Dompdf gemessen, mm).
- Produktseiten reichen bis vor Fußzeile, Welle bzw. Seitenzahl; umbrechende Produktnamen und Batchzeilen werden berücksichtigt.
- Angebote/Rechnungen: Seite 1 enthält immer die volle Anzahl (mit Logo 15, ohne Logo 18; Folgeseiten 24 bzw. 23 einzeilige Positionen). Passen Positionen und Abschluss nicht gemeinsam auf die Seite, erhält der Abschluss (Versand, Netto/MwSt./Total, Dank) die nächste Seite.
- Angebot/Rechnung mit Logo: kompakter Abschluss – „Vielen Dank …“ links neben der Summe, eine Leerzeile vor den Versandkosten. Bis 10 Positionen mit bzw. 11 ohne Versand passen samt Summe auf eine Seite; die Summe ragt nicht mehr in die Welle.
- Lieferscheine: Eigentumsvorbehalt bleibt auf der letzten Seite frei, kurze Hinweise werden nicht zerteilt; Filialausgang ragt nicht mehr in die Fußzeile.
- Tests: `tests/Feature/PdfDynamicPaginationTest.php` (Planung) und `tests/Feature/PdfLayoutGeometryTest.php` (rendert Angebot mit/ohne Logo und Lieferschein mit/ohne Logo echt mit Dompdf und misst jede Positionszeile).
- Wartung: Die Profilwerte in `OfferDocumentLayout` und `DeliveryNoteLayout` sind an den aktuellen Vorlagen gemessen. Wird Kopf, Fuß oder Abschlussblock verändert, schlägt `PdfLayoutGeometryTest` fehl, sobald Zeilen in Fußzeile/Welle ragen oder Dompdf zusätzliche Seiten erzeugt; dann die Werte neu messen.

### Arabische Hinweise im Lieferschein (17.12.2026)

- Dompdf verbindet arabische Buchstaben nicht selbst. `App\Support\PdfArabicText` bereitet arabische Zeilen mit `ar-php` (`utf8Glyphs`) zu verbundenen Glyphen in visueller Reihenfolge auf – wie bereits im Filialausgang-PDF.
- Verwendet für die Hinweiszeilen in `pdf/delivery-note` und `pdf/delivery-note-ohne`: arabische Zeilen rechtsbündig in DejaVu Sans, lateinische Zeilen unverändert, gemischte Hinweise zeilenweise.
- Einschränkung: Kundennamen, Adressen und Produktnamen werden nicht arabisch aufbereitet.
- Tests: `tests/Feature/DeliveryNoteArabicNoteTest.php`. Keine Migration.

### Mengen in PDFs ohne Nachkommastellen (ERP E, Mengenformat, 16.12.2026)

- Angebot/Rechnung (mit/ohne Logo), Lager- und Kundenlieferschein (mit/ohne Logo) und Filialausgang-Lieferschein zeigen Mengen über `GermanNumber::quantity()`: Tausenderpunkt bleibt, keine überflüssigen Nachkommastellen („1.000“ statt „1.000,00“, „2,5“ bleibt „2,5“). Keine Rundung, Daten unverändert.
- Tests: `tests/Feature/PdfQuantityFormatTest.php`. Keine Migration.

### Mengen bei der Angebotserstellung ohne Nachkommastellen (ERP I, 16.12.2026)

- `resources/js/german-numbers.js`: Mengenfelder in den Angebotspositionen (`#offer-items`, Erstellen und Bearbeiten) werden ohne erzwungene Nachkommastellen und **ohne Tausenderpunkt** angezeigt („1000“ statt „1.000,00“; „12,5“ bleibt „12,5“). Bis zu 3 echte Nachkommastellen bleiben erhalten – keine Rundung, gespeicherte Mengen und Lagerbestände unverändert.
- Ohne Tausenderpunkt, weil „1.000“ ohne Komma im Browser und im Server-Parser (`GermanNumber::parse`) als 1 interpretiert würde.
- Andere Mengenfelder (Filialausgang, Wareneingang, Mindestbestand) und Preise unverändert.
- Tests: `tests/JavaScript/german-numbers.test.mjs` (`npm run test:js`). Deployment: `npm run build`.

### Excel-Produktexport mit verfügbarer Menge (ERP H, 16.12.2026)

- Neue Spalte **„Verfügbare Menge (nur Anzeige)“** = Lagerbestand abzüglich Reservierungen (Angebote, Filialausgänge), identisch zur Produktliste (`Product::preloadStock`, gruppierte Abfragen). Fachentscheidung: kein Gesamtbestand im Export.
- Nur Anzeige: Der Import liest die Spalte nicht – Lagermengen lassen sich über Excel weder erhöhen noch verringern (Hinweis auf der Import-Seite und als Zellkommentar).
- Spaltenreihenfolge: name | manufacturer_designation | serial_number | Verfügbare Menge | unit | minimum_stock | supplier | description | _internal_id (ausgeblendet). Der Import arbeitet mit Spaltenüberschriften; ältere Exportdateien bleiben importierbar.
- Einheitliches Design: gleiche Spaltenbreite, alles linksbündig, Texte als Text gespeichert (z. B. Namen „1“, führende Nullen), fette graue Kopfzeile, fixierte Kopfzeile, Filter inkl. ausgeblendeter ID (sortieren in Excel hält die Zuordnung).
- Tests: `tests/Feature/ProductExcelStockColumnsTest.php`; angepasst: `ProductExcelSupplierExportTest`, `ProductExcelSynchronizationTest` (neue Spaltenpositionen). Keine Migration.

### Produkte ohne Kategorie finden (ERP G, 16.12.2026)

- Produktübersicht (Manager/Lager `products.index`, Verkauf `sales.products.index`): neue Auswahl „Alle Kategorien“ / „Ohne Kategorie (Anzahl)“ / alle Kategorien alphabetisch; kombinierbar mit Suche, Suchfeld und „Exakter Wert“; bleibt beim Blättern, Löschen und „Zurücksetzen“ konsistent (`category=none` bzw. Kategorie-ID; ungültige Werte werden ignoriert).
- Statt einer Sortierung nach Kategorie, da der Filter nicht kategorisierte Produkte direkt liefert. Stand 16.12.2026: alle 626 aktiven Produkte sind kategorisiert.
- Tests: `tests/Feature/ProductCategoryFilterTest.php`. Keine Migration.

### HelloCash-Rechnungsnummer im Angebot (ERP D, Teil 2, 16.12.2026)

- Angebotsformular (Erstellen und Bearbeiten): optionales Feld „HelloCash-Rechnungsnummer optional“ über „Notizen optional“ mit Hinweis „Nur intern – wird nicht auf PDFs angezeigt.“ Kein Pflichtfeld; Text bis 100 Zeichen (keine Zahlen-Normalisierung), leere Eingabe speichert `NULL`.
- Anzeige nur in der Angebotsvorschau (Kopfzeile „HelloCash-Rechnungsnr.: …“), nicht auf Angebot, Rechnung, Lager- oder Kundenlieferschein.
- Migration `2026_12_16_240000_add_hellocash_invoice_number_to_offers_table`: neue NULL-Spalte `offers.hellocash_invoice_number`; bestehende Daten unverändert. Backup vorher `lager-manual-20261216-215635-0b1f1192.sql.gz`.
- Tests: `tests/Feature/OfferHelloCashInvoiceNumberTest.php`.

### Kundenlieferschein ohne interne Angaben (ERP D, Teil 1, 16.12.2026)

- Zusätzliches PDF „Kundenlieferschein“ (Dateiname `kundenlieferschein-<Nr>.pdf`), identisch zum Lagerlieferschein (Vorlage mit/ohne Logo automatisch, festes Datum, Adresse, Positionen, Chargen, Fußzeile), aber **ohne** „Anzahl Kartons“/„Number of Cartons“, ohne Lieferhinweis des Kunden („Hinweis“/„Note“ im Kopf) und ohne Bestellnotiz („Hinweis“/„Note“ unter den Positionen).
- Umsetzung: Dokumenttyp `customer-delivery-note` in `OfferPdfController::stream` (gleiche Views mit `customerCopy`, keine Karton-/Hinweis-Injektion); Lagerroute `warehouse.offers.customer-delivery-note` (`/lager/angebote/{offer}/kundenlieferschein`, gleiche Freigabeprüfung wie der Lagerlieferschein).
- Buttons: Angebotsliste und -detail (Manager, Verkauf), Lagerliste und -detail (Lager). Aktivitätsprotokoll „Kundenlieferschein-PDF erstellt“ (`customer_delivery_note.pdf.generated`).
- Tests: `tests/Feature/CustomerDeliveryNoteTest.php`. Keine Migration.

### Lagerlieferschein und Rechnung – festes Datum (ERP C, 16.12.2026)

- **Fehler:** Lieferscheine (mit/ohne Logo) druckten `now()` – jeder Abruf, auch für alte erledigte Bestellungen, erhielt das Tagesdatum.
- **Korrektur:** `Offer::deliveryNoteDate()` = Übergabe an das Lager (`in_progress_at`), ohne Übergabe das Erstellungsdatum. Verwendet im Lieferschein („Datum“/„Date“) und auf der **Rechnung** (mit Logo „Datum: TT.MM.JJJJ“, ohne Logo „Date: TT.MM.JJJJ“) statt „Gültig bis … Uhr“. Angebote zeigen weiterhin „Gültig bis“. Fachentscheidung: Rechnungsdatum = Lieferscheindatum.
- `in_progress_at` wird nur bei der Übergabe aus dem Verkauf gesetzt (wenn leer); lagerinterne Rückschritte (Abholbereit → In Bearbeitung) ändern es nicht; Rückgabe an den Verkauf leert es, eine erneute Übergabe setzt das neue Datum. Das Erstellungsdatum wird nie verändert.
- Datenkorrektur (Migration `2026_12_16_230000_correct_in_progress_at_to_sales_handoff`): `in_progress_at` = letzte Übergabe „Angebot → In Bearbeitung“ laut Aktivitätsprotokoll; 5 von 104 Werten korrigiert (AL00126, AL00127, AL00158, AL00160, AL00184). Backup vorher `lager-manual-20261216-213117-8db18746.sql.gz`, Ursprungswerte zusätzlich in `/home/lager/lager-backups/erpC-20261216/in_progress_at-vorher.json`.
- Tests: `tests/Feature/DeliveryNoteFixedDateTest.php`.

### Angebote – „Bearbeitet“ und Übergabedatum an das Lager (ERP A, 16.12.2026)

- Angebotsliste („Angebote & Rechnungen“) und Lagerliste zeigen unter dem Erstelldatum **„Bearbeitet: TT.MM.JJJJ HH:MM“** – Zeitpunkt der letzten Änderung am Angebot (`updated_at`: Bearbeiten, Statuswechsel durch Verkauf/Manager/Lager). Nur sichtbar, wenn das Angebot nach dem Erstellen geändert wurde. Interne Notizen zählen nicht als Änderung. Fachentscheidung: statt „in Bearbeitung seit“ das Datum der letzten Änderung.
- `OfferController@update` ruft nach dem Neuaufbau der Positionen `touch()` auf, damit auch reine Positionsänderungen (gleiche Summe) den Zeitpunkt aktualisieren.
- Neue Spalte `offers.in_progress_at` (Migration `2026_12_16_220000_add_in_progress_at_to_offers_table`): wird bei jeder Übergabe an das Lager (Status „In Bearbeitung“) gesetzt und bei Rückgabe an den Verkauf geleert (`Offer::saving`). Bestehende Angebote im Lagerablauf (104) wurden aus dem Aktivitätsprotokoll (letzte Übergabe) befüllt. Grundlage für ERP C (festes Lieferschein- und Rechnungsdatum).
- Backup vor der Migration: `lager-manual-20261216-211905-d8b8fea1.sql.gz`. Tests: `tests/Feature/OfferInProgressDateTest.php`.

### PDF – „Netto“, linksbündige Zahlen, Spaltenabstände, Versandkosten (ERP18, ERP19, ERP E teilweise, 16.12.2026)

- **ERP18:** Angebots-/Rechnungs-PDF mit Logo: Summenzeile „Netto“ statt „Zwischensumme“ (Vorlage ohne Logo zeigt bereits „NET:“). Berechnung unverändert.
- **ERP19 / Spaltenabstände:** Positionstabellen aller PDFs (Angebot/Rechnung mit und ohne Logo, Lieferschein mit und ohne Logo, Filialausgang) einheitlich linksbündig. Angebot/Rechnung: Spaltenbreiten Pos. 8 %, Produkt 32 %, Menge/Einheit/Preis/Summe je 15 % (`OfferPdfController::UNIT_TABLE_WIDTHS`/`UNIT_TABLE_ALIGNMENTS`), 2 mm Abstand rechts je Zelle. Lieferscheine: Menge und Einheit gleich breit. Summenblock (Netto/MwSt./Total) bleibt rechtsbündig.
- **Versandkosten (ERP E, Teil):** nicht mehr als Positionszeile „Versand“, sondern nach den Produkten: zwei Leerzeilen, Linie, fette Zeile „Versandkosten“ („Shipping costs“ ohne Logo) mit dem bisherigen Nettobetrag. Netto, MwSt. und Total unverändert (Vergleich alt/neu: 160 Dokumente, 0 Abweichungen). Die Seitenaufteilung reserviert den Platz wie bisher (kein Seitenüberlauf, 1–38 Positionen geprüft).
- Bewusst nicht umgesetzt (Fachentscheidung): Trennlinie an der Pos.-Spalte und zentrierte Produktspalte.
- Geändert: `OfferPdfController`, `pdf/offer-document`, `pdf/offer-document-ohne`, `pdf/delivery-note`, `pdf/delivery-note-ohne`, `pdf/branch-withdrawal-delivery-note`. Tests: `tests/Feature/OfferPdfNetLabelAlignmentTest.php`; angepasst: `DeliveryNoteProductUnitQuantityTest`, `InvoiceProductUnitColumnTest`, `DeliveryNoteBatchNumberTest`, `BranchWithdrawalDeliveryNoteNotesTest` (linksbündige Pos.-Überschrift). Keine Migration.

### Kunden – Adresszusatz (ERP17, 16.12.2026)

- Neue optionale Felder `billing_address_addition` und `delivery_address_addition` (max. 255 Zeichen) für c/o-Angaben, Apartmentnummern o. Ä. – Migration `2026_12_16_210000_add_address_addition_to_customers_table` (nur neue NULL-Spalten, Bestandsdaten unverändert).
- Kundenanlage/-bearbeitung: Feld „Adresszusatz“ in Rechnungs- und abweichender Lieferadresse; ohne abweichende Lieferadresse wird der Rechnungszusatz wie die übrigen Adressfelder auch als Lieferzusatz gespeichert.
- Kundenprofil und Lageransicht („Empfänger“) zeigen den Zusatz über der Straße.
- PDF-Adressblock (DIN 5008): Firmenname, Kundenname, **Adresszusatz**, Straße, PLZ/Ort, Land. Angebot/Rechnung (mit und ohne Logo) nutzen den Rechnungszusatz, Lieferscheine (mit und ohne Logo) den Lieferzusatz (bei fehlender Lieferstraße den Rechnungszusatz). Ohne Zusatz keine zusätzliche Zeile.
- Kundenauszug (ERP11) und Kunden-Excel-Export/-Import (ERP10) enthalten die Spalten „Rechnung Adresszusatz“ und „Lieferung Adresszusatz“; ältere Excel-Dateien ohne diese Spalten bleiben importierbar.
- Einschränkung: PDFs lesen die Adresse wie bisher live aus dem Kundenprofil – ein neu eingetragener Zusatz erscheint auch beim erneuten Druck älterer Dokumente.
- Backup vor der Migration: `lager-manual-20261216-204334-62d090cb.sql.gz`. Tests: `tests/Feature/CustomerAddressAdditionTest.php`.

### Dashboard – Ladezeit des Lagerstatus (Nebenbefund zu ERP14, 16.12.2026)

- **Ursache:** Die Kacheln „Kritisch“/„Niedrig“ berechneten `Product::stock_status` je Produkt einzeln (Chargensumme, Angebots- und Filialreservierungen, Tabellenprüfungen, Warnschwelle) und für jede Kachel erneut – bei 626 Produkten ca. 5.000 Abfragen und rund 5 s Ladezeit.
- **Korrektur:** Neue Methode `Product::preloadStock($products)` lädt Chargenbestand, reservierende Angebote, reservierende Filialausgänge und die Warnschwelle mit wenigen gruppierten Abfragen; `total_stock`, `reserved_stock`, `available_stock`, `low_stock_warning_threshold` und `stock_status` verwenden diese Werte, die Berechnungsformel ist unverändert. Das Dashboard berechnet den Status je Produkt nur noch einmal.
- **Messung Produktion:** Lagerstatus 9 statt ca. 5.000 Abfragen (0,03 s statt 2,5 s), Dashboard gesamt ca. 0,08 s und 27 Abfragen; Vergleich aller 626 Produkte vor/nach der Änderung: 0 Abweichungen (ok 514, niedrig 97, kritisch 15).
- Die vorgeladenen Werte gelten nur für die jeweilige Anfrage und werden nie gespeichert. Andere Seiten nutzen weiterhin die bisherige Einzelberechnung.
- Geändert: `app/Models/Product.php`, `app/Http/Controllers/DashboardController.php`. Keine Migration. Tests: `tests/Feature/DashboardStockStatusPerformanceTest.php`.

### Dashboard – Anzahl meist- und wenigstverkaufter Artikel wählbar (ERP14)

- Im Dashboard-Bereich **Verkaufsstatistik** lässt sich die Anzahl der Artikel in den Listen „meistverkauft“ und „am wenigsten verkauft“ über eine Leiste frei festlegen: Schnellauswahl **10 / 25 / 50 / 100 / Alle** oder **Eigene Anzahl** (1–1000, „Übernehmen“); URL-Parameter `?anzahl=25` bzw. `?anzahl=alle`.
- Verkaufte Mengen werden ohne überflüssige Nachkommastellen angezeigt (`GermanNumber::quantity()`, z. B. „11.450“ statt „11.450,00“, „2,5“ bleibt „2,5“).
- `dashboard.css` wird mit Versionsparameter (Änderungszeit der Datei) eingebunden, damit Browser nach Änderungen nicht die alte Datei aus dem Cache verwenden.
- Standard bleibt 10. Die Auswahl wird in der Sitzung gespeichert und bleibt beim nächsten Öffnen des Dashboards erhalten; ungültige Werte werden ignoriert.
- Überschriften passen sich an („Top 25 meistverkauft“, „Alle Artikel – am wenigsten verkauft“); unter der Überschrift steht „x von y Artikeln je Liste“. Lange Listen sind innerhalb des Blocks scrollbar.
- Berechnung unverändert (verkaufte Menge erledigter Bestellungen). Geändert: `DashboardController`, `resources/views/dashboard.blade.php`, `public/css/dashboard.css`, `app/Support/GermanNumber.php`. Keine Migration. Tests: `tests/Feature/DashboardSalesRankingLimitTest.php`.

### Dashboard – lesbare „Letzte Aktivitäten“ (ERP13)

**Fehler:** Das Dashboard zeigte unter „Letzte Aktivitäten“ die internen Aktionsschlüssel (z. B. `offer.pdf.generated`) sowie Klassennamen mit Datensatz-ID (z. B. `Offer #123`).

- Neuer Dienst `App\Support\ActivityLogPresenter` übersetzt jede protokollierte Aktion in einen deutschen Text (z. B. „Angebots-PDF erstellt“, „Status geändert: Angebot → In Bearbeitung“, „Automatische Datensicherung erstellt“) und zeigt den betroffenen Datensatz verständlich an (z. B. „Angebot AL00239 · Kunde“, „Kunde KD-10024 · Firmenname“, „Produkt … · Kundengruppe“).
- Unbekannte, künftig neue Aktionen erscheinen als „Systemaktion“ – nie als Programmiercode. Ein Test stellt sicher, dass jede im Code protokollierte Aktion eine deutsche Bezeichnung hat.
- Kundendaten für die Anzeige werden gebündelt mit einer Abfrage geladen (kein N+1). Das Aktivitätsprotokoll selbst bleibt unverändert.
- Geändert: `app/Http/Controllers/DashboardController.php`, `resources/views/dashboard.blade.php`. Keine Migration. Tests: `tests/Feature/DashboardActivityLabelsTest.php`.

### Kundenguthaben – nur noch manuelle Buchungen (ERP12)

**Fehler:** `CustomerWalletService::syncOffer()` (über den `OfferWalletObserver` bei jedem Speichern eines Angebots) buchte beim Anlegen eine Belastung und bei „In Bearbeitung“ bzw. „Storniert“ eine Gutschrift – die Gutschriften aber mit dem **aktuellen** statt dem ursprünglich belasteten Angebotsbetrag. Nach Preis- oder Mengenänderungen entstand dadurch falsches Guthaben (z. B. KD-10049 Ahmad Alissa, AL00200: −6.400 € belastet, +30.031,35 € gutgeschrieben → +23.631,35 €; AL00201: −324 € belastet, +354,86 € Storno). Zusätzlich wurden Belastungen abgelaufener Reservierungen nie zurückgebucht (5 Bestellungen, −71.880,26 €).

**Fachliche Entscheidung (16.12.2026):** Kundenguthaben entstehen künftig **nur noch manuell** („Guthaben manuell buchen“ im Kundenprofil). Alle automatisch erzeugten Buchungen werden gelöscht, manuelle bleiben erhalten.

- `OfferWalletObserver` entfernt, `CustomerWalletService::syncOffer()` und die automatischen Buchungsmethoden entfernt. Anlegen, Bearbeiten, Statuswechsel, Storno und Reservierungsablauf erzeugen keine Guthabenbuchungen mehr. Manuelle Gutschrift/Abzug (`recordManualCredit/Debit`) unverändert.
- Die Buchungstypen `offer_debit`, `offer_payment_credit`, `offer_cancel_adjustment` bleiben als Konstanten/Labels für historische Anzeigen bestehen.
- Neuer Befehl `php artisan customers:wallet-remove-automatic` (Standard: Vorschau je Kunde; `--csv=` Export außerhalb des Repositorys; `--apply` löscht in einer Transaktion mit Sperren und Abgleich gegen die Vorschau, berechnet „Saldo danach“ verbleibender manueller Buchungen neu und protokolliert alle gelöschten Buchungen vollständig als `customers.wallet_automatic_removed`). Wiederholbar ohne Wirkung.
- **Produktiv ausgeführt am 16.12.2026 nach Freigabe:** 124 automatische Buchungen (Summe −99.796,61 €) bei 37 Kunden gelöscht; es gab 0 manuelle Buchungen; alle Kundensalden danach 0,00 €. Vorher geprüftes Backup `lager-manual-20261216-193201-de19d70c.sql.gz`; gelöschte Buchungen zusätzlich als CSV unter `/home/lager/lager-backups/erp12-20261216/` (nicht im Repository).
- **Hinweis:** Waren frühere negative Salden echte offene Forderungen, müssen sie manuell neu gebucht werden.
- Keine Migration. Tests: `tests/Feature/CustomerWalletManualOnlyTest.php`; `tests/Feature/OfferRepricingCurrentPricesTest.php` angepasst (historische Buchung wird ausdrücklich angelegt statt vom Observer).

### Kunden – Kundenauszug aus dem Kundenprofil (ERP11)

Im Kundenprofil öffnet **„Exportieren“** die Seite *Kundenauszug exportieren* (`/customers/{kunde}/export`).

- **Inhalte (Mehrfachauswahl):** Kundendaten, Kundenguthaben (Saldo und Buchungen), Bestellverlauf mit Positionen.
- **Bestellstatus (Mehrfachauswahl):** Angebot, In Bearbeitung, Abholbereit, Erledigt, Storniert, Reservierung abgelaufen.
- **Zeitraum von/bis (optional):** gilt für Bestellungen (Bestelldatum) und Guthabenbuchungen; leer = gesamter Zeitraum.
- **Vorschau** vor dem Download: Anzahl je Status im Zeitraum, ausgewählte Bestellungen, Summen Netto/MwSt./Gesamt, Guthaben (Saldo zu Beginn, Gutschriften, Belastungen, Saldo zum Ende, aktueller Saldo).
- **PDF:** ein A4-Dokument „Kundenauszug“ – jede Bestellung als getrennter Block (Nummer, Datum, Status, Erledigt-/Storniert-Datum, Lieferart) mit Positionstabelle (Pos., Produkt, Menge, Einheit, Einzelpreis, Gesamt), Versandkosten, Netto/MwSt./Gesamt; danach Zusammenfassung und Guthaben-Historie. Tabellenköpfe wiederholen sich bei Seitenumbrüchen, Seitenzahlen im Fuß.
- **Excel:** Blätter *Kundendaten*, *Bestellungen*, *Positionen*, *Guthaben* (nur gewählte Inhalte); Beträge als Zahlen, Texte als Text.
- **Beträge:** ausschließlich gespeicherte Werte (`Offer::documentAmounts()`, `offer_items.line_total`, gespeicherte Guthabenbuchungen) – keine Neuberechnung mit aktuellen Preisen. Seit ERP12 gibt es nur noch manuelle Guthabenbuchungen.
- **Nicht exportiert:** Kundennotiz, interne Angebotsnotizen, Angebotsbemerkungen, Chargennummern, Mitarbeiternamen.
- **Lieferscheine** sind bewusst noch nicht enthalten; sie folgen zusammen mit dem Kundenlieferschein ohne interne Informationen (Änderung D).
- **Rechte:** Admin, Manager, Verkauf (`role:manager,sales`), serverseitig geprüft; CRM und Lager erhalten 403. Jeder Download wird als `customers.profile_export` protokolliert.
- **Technik:** `App\Support\CustomerProfileExport`, `CustomerProfileExportController`, Views `pages/customers/export.blade.php` und `pdf/customer-export.blade.php`. Keine Migration. Nach dem Deployment `php artisan route:cache` ausführen.
- **Tests:** `tests/Feature/CustomerProfileExportTest.php`.

### Kunden – Excel-Export und -Import (ERP10)

- Kundenliste → **Excel exportieren**: alle Kunden mit Stammdaten im Blatt `Kunden` (Kundennummer, Firmenname, Kundenname, Kundengruppe, E-Mail, Ländervorwahl, Telefon, USt-Nummer, Rechnungs- und Lieferadresse, Lieferschein-Hinweis, Notiz). Alle Zellen werden als Text geschrieben; führende Nullen bei PLZ/Telefon bleiben erhalten und Zellinhalte werden nicht als Formeln ausgewertet. Guthaben, Umsätze und Bestellungen sind nicht enthalten.
- Kundenliste → **Excel importieren**: Vorschau ohne Speichern mit Aktion und geänderten Feldern pro Zeile; erst nach Bestätigung werden die ausgewählten Zeilen in einer Transaktion übernommen.
  - Zeile **mit Kundennummer** → vorhandenen Kunden aktualisieren; unbekannte Kundennummern werden abgelehnt.
  - Zeile **ohne Kundennummer** → neuen Kunden anlegen (Firmenname und Kundengruppe Pflicht, Kundennummer wird automatisch vergeben, Ländervorwahl Standard `+49|DE`).
  - Leere Zellen überschreiben keine vorhandenen Werte; Werte löschen nur über „Kunde bearbeiten“.
  - Lieferadresse wie im Formular: ohne abweichende Lieferadresse folgt sie der Rechnungsadresse.
  - Kundengruppe per Name (Groß-/Kleinschreibung egal); Ländervorwahl als `+49|DE`, `DE` oder eindeutige Vorwahl.
  - Firmennamen müssen weiterhin einen eindeutigen Link ergeben (auch innerhalb der Datei).
  - Schutz vor Überschreiben: Ein ausgeblendetes Metadatenblatt speichert den Exportstand. Kunden, die seit dem Export geändert wurden, werden abgelehnt; vor dem Speichern wird zusätzlich gegen Änderungen seit der Vorschau geprüft.
  - Kunden werden nie gelöscht.
- Berechtigung: Manager/Admin und Verkauf (serverseitig über Routen-Middleware). CRM und Lager haben keinen Zugriff.
- Export und Import werden im Aktivitätsprotokoll erfasst (`customers.excel_export`, `customers.excel_import`).
- Komponenten: `app/Support/CustomerExcelImportPlan.php`, `app/Http/Controllers/CustomerExcelController.php`, `resources/views/pages/customers/excel-import.blade.php`. Tests: `tests/Feature/CustomerExcelImportExportTest.php`.

### Kundenname getrennt vom Firmennamen (ERP09)

- Das bisherige gemeinsame Feld „Firmenname / Kundenname" wurde in zwei Felder aufgeteilt: **Firmenname** (Pflichtfeld, `company_name`) und **Kundenname** (optional, `contact_person`, z. B. Ansprechpartner oder Inhaber).
- Migration `2026_12_15_220000_add_contact_person_to_customers_table` ergänzt die neue, nullable Spalte. **Bestehende Kundendatensätze bleiben unverändert** – historisch kombinierte Namen (z. B. „Alowidat Parfümerie / Amjad Aloweidat") werden nicht automatisch aufgeteilt, da das Format uneinheitlich ist (von 55 Kunden enthalten 21 ein „/", 34 nicht). Eine Aufteilung erfolgt bei Bedarf manuell über „Kunde bearbeiten".
- Der Kundenname wird, sofern gepflegt, in der Kundenliste, auf der Kundendetailseite sowie auf allen vier kundenbezogenen PDF-Dokumenten angezeigt: Angebot/Rechnung (mit und ohne Firmendaten) sowie Lieferschein (mit und ohne Firmendaten), jeweils in der Reihenfolge Firmenname → Kundenname → Adresse.
- In drei der vier PDF-Vorlagen existierte der Anzeigecode (`contact_person`) bereits vorbereitet, lief aber mangels Datenbankspalte ins Leere; die vierte Vorlage (Angebot mit Firmendaten) wurde dafür ergänzt.
- Die Kundensuche („Alle“ und „Kunde“) findet Kunden auch über den Kundennamen.
- Das frühere Formularfeld „Stadt allgemein / Suche“ (`city`) wurde entfernt. Die Datenbankspalte bleibt erhalten; vorhandene Werte werden beim Speichern nicht überschrieben und dienen in Kundenliste und Stadtsuche weiterhin als Rückfallwert, wenn keine Rechnungs- oder Lieferstadt gepflegt ist.
- Automatisierte Tests: `tests/Feature/CustomerContactPersonTest.php` (Anlegen, Bearbeiten/Leeren, PDF-Reihenfolge, Suche über Kundenname, entferntes Stadtfeld).

### Lieferanten

- Lieferantenverwaltung
- Kontaktdaten
- Verknüpfung mit Produkten
- WhatsApp-/Telefon-Unterstützung
- Erweiterte Suche nach Lieferantennummer, Lieferant, Ansprechpartner, E-Mail und Stadt
- Suche mit „Exakter Wert“
- Zugriff für **Manager** und **Lager**
- kein Lieferantenzugriff für **Verkauf**

### PDF-Dokumente

Unterstützte Dokumente:

- Angebot
- Rechnung
- Lieferschein
- Filialausgang-Lieferschein

Es gibt unterschiedliche Dokumentvorlagen, unter anderem mit und ohne Firmenlogo/Firmendaten.

Weitere PDF-Funktionen:

- hochladbare Logos und Hintergründe
- konfigurierbare Dokumenttexte
- sortierte Produktpositionen
- Einheitsspalte
- Kartonanzahl auf Lieferschein bei Versandart Lieferung
- dauerhafter Kundenhinweis im Kopfbereich des Lieferscheins
- Die obere Kundennotiz (dauerhafter Lieferschein-Hinweis) wird in beiden Lieferschein-Vorlagen vollständig **fett** dargestellt. Die untere, bestellbezogene Notiz und die bestehende Seitenaufteilung werden dadurch nicht verändert.
- Angebotsfeld **Notizen optional** wird bei Bedarf zusätzlich am Ende des Lieferscheins ausgegeben
- Hinweisbeschriftung passend zur Vorlage:
  - `Hinweis:`
  - `Note:`

Die bestehende Dokumentstruktur wird möglichst unverändert gelassen; zusätzliche Lieferschein-Informationen werden gezielt in das gerenderte Dokument eingefügt.

### Dashboard, Statistik & Warnungen

- Dashboard mit Lager- und Geschäftskennzahlen
- Statistikbereich für Manager
- Diagramme mit Chart.js aus dem lokalen Vite-Bundle (kein externer Chart.js-CDN-Aufruf)
- Bestandswarnungen
- Warnungssuche nach Produkt, Fake Name, Code-Nummer und Lieferant
- Filter nach Warnstatus und „Exakter Wert“
- Excel-Export der aktuell gefilterten Warnungen
- Statusanzeigen für Lagerbestand

### Statistik & Bestellungen – Heutige Preise rückwirkend (ERP07)

**Anforderung:** Die heutigen Preise sollen rückwirkend auf Bestellungen und Statistiken angewendet werden, ohne vereinbarte Preise, Rechnungen oder Kundenguthaben unbemerkt zu verfälschen (Konflikt mit ERP12 beachtet).

**Statistik (Standardverhalten, jederzeit umschaltbar):**

- Neues Filterfeld **Preisbasis** auf der Statistikseite: „Heutige Preise“ (Standard) oder „Vereinbarte Preise“. Ab `v2.0.0` entfällt das Feld, Standard sind die vereinbarten Preise; heutige Preise über `price_basis=current`.
- Mit „Heutige Preise“ werden Umsatz, Ø Auftragswert, Angebots-/Reservierungswert, Umsatzentwicklung, Top-Produkte, Top-Kunden, Mitarbeiterumsatz und die letzten Verkäufe mit den aktuell gültigen Preisregeln (Kundengruppe des Kunden, Preisstaffel bzw. manueller Mengenpreis) neu bewertet. Die Bewertungslogik entspricht exakt `OfferController::resolvePrice()` (neuer Dienst `App\Services\CurrentPriceValuationService`, keine Dopplung der Preisregeln).
- Positionen ohne heute gültigen Preis werden **nicht** mit 0 € in den Umsatz gerechnet; ein Hinweis nennt Anzahl und betroffene Angebotsnummern.
- Der Kundenguthaben-Bereich der Statistik zeigt weiterhin die tatsächlichen Buchungen und ist von der Preisbasis nicht betroffen.
- Keine Migration, keine Datenänderung durch die Statistikansicht selbst.

**Einmalige Bestellkorrektur (produktiv ausgeführt am 15.12.2026):**

- Neuer Befehl `php artisan offers:reprice-current-prices` (Standard: nur Vorschau, `--apply` für die Übernahme, `--until=YYYY-MM-DD` und `--offer=` zur Eingrenzung, `--csv=` für eine Vorschaudatei außerhalb des Repositorys).
- Überträgt die heutigen Preise auf **finale** Bestellungen (erledigt, storniert, Reservierung abgelaufen). Offene Bestellungen bleiben unverändert, damit automatische Guthabenbuchungen nicht mit geänderten Beträgen entstehen.
- Je Position werden Einzelpreis, Preisstufe und Positionsbetrag neu berechnet (gleiche Rundung wie bei der Angebotserstellung); der Bestellbetrag ergibt sich aus der Summe der Positionen. Positionen ohne heute gültigen Preis bleiben unverändert. Mengen, Produktnamen, Chargen und Lagerbewegungen werden nicht angefasst.
- Nach Freigabe wurden **84 finale Bestellungen** umgestellt: Warensumme gesamt 3.724.743,53 € → 70.945,41 €. Vorab wurde ein geprüftes Datenbank-Backup erstellt (`lager-manual-20261215-213811-03364718.sql.gz`), zusätzlich außerhalb des Repositorys gesichert.
- Jede Änderung ist je Bestellung im Aktivitätsprotokoll (`offer.repriced_current_prices`) mit altem und neuem Wert nachvollziehbar dokumentiert. Der Befehl ist wiederholbar ohne Doppelbuchung (ein zweiter Lauf findet keine Änderungen mehr).
- **Kundenguthaben-Korrektur:** Beim ersten Lauf hat der bestehende `OfferWalletObserver` bei 54 zuvor auf 0 € stehenden Bestellungen automatische Guthabenbelastungen über −41.207,92 € erzeugt, weil das Speichern der Bestellung Model-Events auslöst. **Ursache behoben:** Der Dienst speichert Bestellung und Positionen jetzt über `saveQuietly()` ohne Model-Events. Die 54 fehlerhaften Buchungen wurden nach Freigabe entfernt; alle Kundensalden stimmen nachweislich wieder mit dem Stand vor der Umstellung überein (Abgleich gegen das Backup: 0 Kunden mit Abweichung).
- Die **bestehenden automatischen Guthabenbuchungen zu den umgestellten Bestellungen** (Belastung/Gutschrift/Storno) zeigen weiterhin die ursprünglichen, teils stark überhöhten Beträge (z. B. −1.293.300 € zu AL00176). Deren Korrektur ist ausdrücklich Teil von ERP12 und nicht Bestandteil dieser Änderung. **Nachtrag 16.12.2026:** Mit ERP12 wurden alle automatischen Guthabenbuchungen entfernt (siehe Abschnitt ERP12).

**Technische Umsetzung:**

- Neu: `app/Services/CurrentPriceValuationService.php` (gemeinsame Preisermittlung), `app/Services/OfferRepricingService.php` (Planung/Anwendung je Bestellung), `app/Console/Commands/RepriceOffersWithCurrentPrices.php`.
- Geändert: `app/Services/StatisticsService.php`, `app/Http/Controllers/StatisticsController.php`, `resources/views/pages/statistics/index.blade.php`, `public/css/statistics-dashboard.css`.
- Keine Datenbankmigration erforderlich.
- Tests: `tests/Feature/StatisticsCurrentPricesTest.php`, `tests/Feature/OfferRepricingCurrentPricesTest.php` (Preisbasis-Filter, Gleichheit mit der Angebotspreislogik, Vorschau ohne Datenänderung, finale vs. offene Bestellungen, Ausschluss von Positionen ohne gültigen Preis, Schutz der Kundenguthaben-Buchungen inkl. des 0-€-Falls, Wiederholbarkeit, Zugriffsschutz).

**Prüfstatus:** Technisch getestet (Syntax, Diff, Routen, Logs, lesende Serverprüfungen, Prüfsummenvergleich vor/nach der Korrektur) und am 15.12.2026 vom Betreiber im Browser bestätigt. Automatisierte Pest-Tests laufen erst nach dem Merge in GitHub Actions. PR und Merge stehen noch aus; das Produktivdeployment (Branch main) folgt nach erfolgreicher GitHub-Prüfung.

### Einstellungen

Administrativ konfigurierbar sind unter anderem:

- Reservierungsdauer
- Angebotsnummern-Schema
- Kundengruppen
- Preisstaffel-Definitionen
- Warnschwelle für niedrigen Bestand
- Standard-Ablaufdatum neuer Chargen
- Login-Darstellung
- Button-/UI-Darstellung
- Dokumentvorlagen
- Datenbank-Backup-Konfiguration für automatische Intervalle und Aufbewahrung

### Datenbank-Backups & Wiederherstellung

Seit **04.10.2026** ist die Admin-Backupverwaltung aus Pull Request **#133** produktiv. Der Funktions-Deploy wurde über Merge-Commit `bcb9f1642768012ea598415135a0ce446aa01a50` ausgerollt und anschließend auf Produktion geprüft.

Umgesetzt:

- ausschließlich **Admins** dürfen Backup- und Restore-Aktionen ausführen
- manuelle vollständige MySQL-Datenbank-Backups über die Einstellungen
- automatische Backups über den Laravel-Scheduler
- unterstützte Intervalle:
  - alle **6 Stunden**
  - alle **12 Stunden**
  - **täglich**
  - **wöchentlich**
- konfigurierbare Aufbewahrung automatischer Backups von **1 bis 90**
- manuelle Backups und Vor-Restore-Sicherheitskopien werden von der automatischen Retention nicht entfernt
- private Ablage unter `storage/app/private/system-backups/`
- vorhandene Backups können im Admin-Bereich aufgelistet, heruntergeladen und gelöscht werden
- Backup-Löschen und Retention sind mit Backup-/Restore-Operationen serialisiert
- Wiederherstellung im Browser nur nach:
  - aktuellem Admin-Passwort
  - exakter Bestätigungsphrase
  - ausdrücklicher Sicherheitsbestätigung
- vor jedem Restore wird automatisch ein **Pre-Restore-Sicherheitsbackup** des aktuellen Datenbankzustands erzeugt
- Restore läuft im Wartungsmodus; ein bereits vorher aktiver Wartungsmodus wird erhalten und nicht versehentlich beendet
- bei Restore-Fehlern wird automatisch versucht, das unmittelbar zuvor erzeugte Sicherheitsbackup zurückzuspielen
- bei fehlgeschlagenem Restore **und** fehlgeschlagenem Rollback bleibt das System aus Sicherheitsgründen im Wartungsmodus
- Backup-Dateien werden vor Veröffentlichung bzw. Restore auf Integrität geprüft:
  - vollständige gzip-Schreibvorgänge
  - erfolgreicher gzip-Abschluss
  - gzip-Integrität
  - Dump-Endemarkierung
  - SHA256
  - vollständiges Manifest
- jedes neue Backup enthält einen Fingerprint des Laravel-Migrationsstands
- Backups ohne passenden Schema-Fingerprint werden vor Wartungsmodus und Datenbankänderung abgelehnt
- schemaändernde Artisan-Kommandos wie `migrate`, `migrate:rollback`, `migrate:reset`, `migrate:refresh`, `migrate:fresh`, `migrate:install` und `db:wipe` verwenden denselben Operations-Lock wie Backup/Restore
- HTTP-Requests und Scheduler-Schreibvorgänge werden über einen Shared/Exclusive-System-Write-Lock koordiniert
- Restore-Requests bleiben außerhalb des exklusiven Restore-Fensters durch den Shared-Lock geschützt
- MySQL-Client-Konfiguration berücksichtigt die effektive Laravel-Verbindung einschließlich `DB_URL`
- konfigurierte MySQL-SSL-CA wird an `mysqldump` und `mysql` weitergegeben
- Dumps werden mit `--set-gtid-purged=OFF` erzeugt
- Datenbank-Sessions werden nach erfolgreichem Restore verworfen; der ausführende Admin wird ausgeloggt
- Audit-Fehler können einen bereits erfolgreich erstellten Backup-, Restore- oder Löschvorgang nicht nachträglich als fehlgeschlagen darstellen
- der Scheduler enthält produktiv:
  - `*/5 * * * * php artisan reservations:release-expired`
  - `* * * * * php artisan system:backup --automatic`

Produktiv bestätigt am **04.10.2026**:

- Pre-Deployment-Datenbanksicherung erfolgreich erstellt und per gzip-Endetest geprüft
- Deployment auf PR #133 erfolgreich
- `php artisan migrate --force`: **Nothing to migrate**
- Route-, Config- und Blade-Cache erfolgreich aufgebaut
- erstes verwaltetes Produktionsbackup erfolgreich erstellt und verifiziert:
  - `lager-manual-20261004-155731-7ce5fe76.sql.gz`
  - Größe: **30,3 KB**
  - SHA256: `aa6b5a2b5da8f9994d40173159f896e97aabf391fac5ccea8372d6f0cca2ffb8`
- Anwendung nach Deployment wieder live
- HTTP antwortet erwartungsgemäß mit **308** auf HTTPS
- Login-Seite ist nach Redirect mit **HTTP 200** erreichbar
- finaler Produktionscheck: **PR #133 PRODUKTIV UND FUNKTIONSFÄHIG**

## Rollen & Rechte

Das System verwendet aktuell fünf Rollen.

### Admin

Superuser. Hat Zugriff auf alle Bereiche und zusätzlich auf administrative Systemeinstellungen sowie Benutzer-/Sicherheitsverwaltung.

### Manager

Operativer Vollzugriff auf die Geschäfts- und Lagerfunktionen, unter anderem Produkte, Chargen, Kunden, Lieferanten, Preise, Angebote, Dokumente und Statistik.

### Lager

Schwerpunkt Lager und Fulfillment:

- Produkte
- Kategorien
- Chargen & FIFO
- Bestand
- Warnungen
- Lieferanten
- übergebene Angebote
- übergebene Filialausgänge
- Statusbearbeitung im Lagerworkflow

### Verkauf

Schwerpunkt Vertrieb:

- Produktvorschau
- Kunden
- Preise
- Angebote und Rechnungen
- Filialausgänge
- Übergabe von Vorgängen an Lager

Nach der Übergabe eines Angebots oder Filialausgangs auf **In Bearbeitung** ist der Vorgang für Verkauf nicht mehr bearbeitbar, bis Lager ihn gegebenenfalls zurückgibt.

### CRM / Kundenpflege

Schwerpunkt Kundenstammdaten. Die Rolle kann Kunden anlegen und bearbeiten, ohne Zugriff auf sensible Lager- oder Administrationsbereiche. Kunden-Detailansicht und Löschen bleiben für CRM gesperrt.

## Suche, Filter & einheitliche Listenansichten

Die Hauptbereiche verwenden ein gemeinsames Bedien- und Darstellungsprinzip:

- einheitliche Such- und Filterleiste
- Suchfeld, Suchbereich, Status-/Gruppen-/Filialfilter und Aktionen auf Desktop in einer Zeile
- responsive Umstellung auf kleinere Displays
- gleiche Feldhöhen, Abstände, Buttons und Tabellenrahmen
- serverseitige Suche
- auswählbare Suchfelder
- „Exakter Wert“
- auf-/absteigende Sortierung über Tabellenüberschriften
- Erhalt der Filterparameter bei Pagination
- bereichsspezifische Filterinhalte bei gleichem Layout

Der gemeinsame Standard gilt unter anderem für Produkte, Kategorien, Chargen & FIFO, Angebote, Lager-Angebote, Kunden, Lieferanten, Filialausgänge, Warnungen und die Preisauswahl.

Die Produkt- und Chargensortierung unterstützt auch numerisch benannte Produkte zuverlässig.

## Aktivitätsprotokoll & Sicherheit

- rollenbasierte Middleware
- Rechte werden nicht nur über ausgeblendete Menüeinträge/Buttons umgesetzt
- nicht erlaubte direkte URLs und Aktionen werden serverseitig mit 403 gesperrt
- Create-, Edit-, Delete-, Status-, PDF-/Export- und Zusatzrouten werden je nach Rolle geschützt
- Lager kann keinen neuen Filialausgang über die direkte Create-Route anlegen
- interne Angebotsnotizen sind auf Manager, Verkauf und Lager beschränkt
- Topbar-Schnellaktionen und Produktaktionen berücksichtigen die Rolle
- direkte Rollen-Regressionstests für kritische Zugriffswege
- aktive/deaktivierte Benutzer
- Benutzerverwaltung
- Sicherheitsbereich
- Aktivitätsprotokoll für wichtige Vorgänge
- Passwörter werden über Laravel gehasht
- sensible Umgebungsdaten liegen außerhalb des Repositories
- zentrale Passwortregeln in Produktion für neue Benutzer, administrative Passwortänderung, eigene Passwortänderung und Passwort-Wiederherstellung: mindestens zwölf Zeichen, Groß- und Kleinbuchstaben, Zahlen und Sonderzeichen, Prüfung auf bekannte kompromittierte Passwörter sowie übereinstimmende Passwortbestätigung
- deaktivierte Benutzer können sich nicht anmelden
- bestehende Sitzungen werden bei Deaktivierung, Rollenwechsel und Passwortänderung widerrufen
- Remember-Tokens werden bei sicherheitsrelevanten Benutzeränderungen ungültig gemacht
- eigene Passwortänderung beendet die aktuelle Sitzung und führt zurück zum Login
- eigener Benutzer kann nicht über die Benutzerverwaltung deaktiviert oder gelöscht werden
- HTTPS ist für die Produktions-IP aktiv
- normale HTTP-Anfragen werden dauerhaft auf HTTPS umgeleitet
- Session-Cookies werden in Produktion mit dem Secure-Flag ausgeliefert
- automatische Zertifikatserneuerung ist eingerichtet und getestet; im Normalbetrieb ist keine manuelle Erneuerung notwendig
- Nginx-Produktversionsnummer wird im HTTP-Header nicht mehr offengelegt
- `X-Content-Type-Options: nosniff` ist aktiv
- `Referrer-Policy: strict-origin-when-cross-origin` ist aktiv
- `X-Frame-Options: SAMEORIGIN` ist aktiv
- konservative `Permissions-Policy` für Kamera, Mikrofon, Geolocation, Payment und USB ist aktiv
- CSP erzwingt für JavaScript bereits `script-src 'self'`; `unsafe-inline` ist für Scripts nicht mehr erforderlich
- Livewire 4.3.0 verwendet den offiziellen CSP-kompatiblen Modus (`config/livewire.php`, `csp_safe = true`), damit die persönliche Passwortänderung ohne `unsafe-eval` funktioniert. Die Passwortprüfung, Rollen und Sitzungswiderrufe bleiben unverändert. PR #164 ist produktiv installiert; die Passwortänderung im Browser wurde am 03.12.2026 vom Betreiber erfolgreich bestätigt. Eine vollständige manuelle Prüfung aller weiteren Livewire-Komponenten ist nicht dokumentiert.
- Style-CSP befindet sich noch in Phase 4G; `style-src 'self' 'unsafe-inline'` bleibt derzeit nur im Report-Only-Header aktiv
- persönliche Seite **Mein Konto & Sicherheit** nutzt das Premium-Layout
- Benutzer-Bearbeitung nutzt das Premium-Layout mit deutlich sichtbarem Aktiv/Deaktiviert-Status

## Security-Hardening-Status

Stand: **03.12.2026** (frühere Unterphasen dokumentieren ihren damaligen Stand)

Die Security-Arbeiten werden bewusst in getrennten Phasen mit Sicherungen, isolierten Tests und Rückfallpunkten durchgeführt. Ziel ist, Sicherheitsverbesserungen ohne unnötige Unterbrechung des Produktionssystems einzuführen.


### Aktueller Produktions- und CSP-Stand

Maßgeblich ist der produktiv bestätigte Stand vom **03.12.2026** im Repository **`IT-Kayali/Lager-System`** (Funktionscommit `95caf32`). Die vollständige Admin-Backupverwaltung aus Pull Request **#133** bleibt produktiv. Die aktiven CSP-Header wurden am 03.12.2026 erneut geprüft. PR #164 behebt die auf `/settings/security` protokollierte Livewire-`eval`-Inkompatibilität ohne Änderung des Enforcement- oder Report-Only-Headers. Die weiter unten aufgeführten Unterphasen dokumentieren teilweise bewusst den jeweiligen historischen Zwischenstand zum damaligen Datum.

Aktuell produktiv bestätigt:

- HTTPS ist aktiv; HTTP wird mit **308** auf HTTPS umgeleitet
- Session-Cookies werden in Produktion mit dem Secure-Flag ausgeliefert
- Nginx, PHP-FPM, TLS und automatische Zertifikatserneuerung sind funktionsfähig
- die risikoarmen Security-Header sind aktiv
- CSP-Reporting an `/api/csp-report` ist aktiv
- JavaScript-CSP ist vollständig verschärft: `script-src 'self'` wird im echten Enforcement erzwungen
- Livewire CSP-safe-Modus ist aktiviert; die persönliche Passwortänderung funktioniert wieder, ohne `unsafe-eval` oder `unsafe-inline` für Skripte freizugeben
- in den getrackten produktiven Browser-Views wurden echte Inline-Scripts, Inline-Event-Handler und `javascript:`-URLs auf **0** reduziert
- Style-CSP ist noch in Arbeit; `style-src` wird noch **nicht** scharf erzwungen
- Admin-Backupverwaltung mit manuellen und automatischen MySQL-Backups ist produktiv
- Browser-Restore mit Pre-Restore-Sicherheitsbackup, Integritätsprüfung, Schema-Fingerprint, Locking und automatischem Rollback ist produktiv
- Scheduler für automatische Backups ist produktiv aktiv
- echter Produktions-Backup-/Restore-E2E wurde vor Merge erfolgreich geprüft; nach Deployment wurde zusätzlich ein echtes Produktionsbackup erstellt und verifiziert

Aktueller Enforcement-Header:

```text
base-uri 'self';
object-src 'none';
frame-ancestors 'self';
form-action 'self';
script-src 'self';
connect-src 'self';
frame-src 'self';
img-src 'self' data:;
font-src 'self' data:;
media-src 'self';
worker-src 'self' blob:;
manifest-src 'self';
```

Der parallele Report-Only-Header bleibt für Styles bewusst toleranter:

```text
default-src 'self';
base-uri 'self';
object-src 'none';
frame-ancestors 'self';
form-action 'self';
img-src 'self' data:;
font-src 'self' data:;
style-src 'self' 'unsafe-inline';
script-src 'self';
connect-src 'self';
frame-src 'self';
media-src 'self';
worker-src 'self' blob:;
manifest-src 'self';
report-uri /api/csp-report;
report-to csp-endpoint;
```

`style-src 'self' 'unsafe-inline'` bleibt ausschließlich so lange bestehen, bis Phase 4G die noch vorhandenen Inline-Styles und dynamischen Style-Mutationen kontrolliert bereinigt und im Browser validiert hat.

### Phase 1 – Security Baseline ✅ abgeschlossen

Umgesetzt und über Pull Request **#86** ausgerollt:

- starke Passwortanforderungen für administrativ vergebene Passwörter in Produktion
- Selbstlöschung des aktuell angemeldeten Benutzers aus UI und Backend entfernt
- technische Exception-Details in ausgewählten Benutzerpfaden durch generische Fehlermeldungen ersetzt
- tatsächliche Exceptions werden weiterhin intern gemeldet
- zusätzliche Tests für die geänderten Sicherheitsregeln
- Linter und Test-Suite erfolgreich

### Phase 2 – Session- und Benutzer-Härtung ✅ abgeschlossen

Umgesetzt und über Pull Request **#87** ausgerollt:

- deaktivierte Benutzer werden bereits beim Login abgewiesen
- bereits angemeldete, später deaktivierte Benutzer verlieren ihre Sitzung
- Rollenänderung widerruft bestehende Sitzungen des betroffenen Benutzers
- Passwortänderung durch Admin widerruft bestehende Sitzungen
- Deaktivierung widerruft bestehende Sitzungen
- Benutzerlöschung widerruft Sitzungen vor der Löschung
- Remember-Token wird bei Session-Widerruf invalidiert
- eigene Passwortänderung meldet den Benutzer anschließend ab
- Benutzerformular zeigt einen eindeutigen Status **Aktiv / Deaktiviert**
- eigener Benutzer kann nicht deaktiviert werden
- Tests für Login-Sperre, Session-Widerruf und Security-UI ergänzt
- Linter und Test-Suite erfolgreich

### Phase 3 – HTTPS / TLS ✅ abgeschlossen

Die HTTPS-Umstellung wurde absichtlich mehrstufig durchgeführt, damit HTTP während der Vorbereitung weiter funktionierte und jederzeit ein Rückfall möglich blieb.

Umgesetzter Produktionsstand:

- vollständige Nginx- und Laravel-Sicherungen vor den einzelnen Umschaltpunkten
- Let’s-Encrypt-Zertifikat direkt für die öffentliche IP **217.154.248.134**
- Certbot **5.8.0**
- ACME-Verfahren über **webroot**
- zuerst erfolgreicher Let’s-Encrypt-Staging-Test
- danach echtes öffentlich vertrauenswürdiges Zertifikat
- HTTPS zunächst parallel zu HTTP auf Port 443 aktiviert und separat getestet
- Laravel anschließend auf `APP_URL=https://217.154.248.134` umgestellt
- `SESSION_SECURE_COOKIE=true`
- HTTP wird dauerhaft mit **308** auf HTTPS umgeleitet
- ACME-Challenges unter `/.well-known/acme-challenge/` bleiben direkt über HTTP erreichbar
- TLS-Zertifikatsprüfung erfolgreich (`ssl_verify_result = 0`)
- Certbot-Snap-Renewal-Timer ist aktiviert
- Deploy-Hook prüft vor dem Reload zuerst `nginx -t` und lädt Nginx anschließend graceful neu
- `certbot renew --dry-run --run-deploy-hooks` erfolgreich getestet
- Nginx und PHP-FPM blieben während der Umstellung aktiv

Wichtig: Das eingesetzte IP-Zertifikat verwendet das Let’s-Encrypt-Profil **shortlived**. Die automatische Erneuerung ist deshalb Bestandteil des Betriebs und darf nicht entfernt werden.

### Phase 4 – Security Header / CSP 🔄 in Arbeit

> Hinweis: Die Unterphasen 4A bis 4E beschreiben den jeweiligen damaligen Zwischenstand. Der aktuelle maßgebliche CSP-Stand steht im Abschnitt **Aktueller Produktions- und CSP-Stand**.

Bestandsaufnahme am 07.09.2026:

- HTTPS funktioniert
- Session-Cookies besitzen das Secure-Flag
- zu Beginn wurden noch keine zusätzlichen Security-Header wie HSTS, CSP, X-Content-Type-Options, X-Frame-Options, Referrer-Policy oder Permissions-Policy ausgeliefert
- Nginx gab zu Beginn seine konkrete Server-Version über den `Server`-Header preis
- Statistik lädt Chart.js aktuell über `https://cdn.jsdelivr.net/npm/chart.js`
- im Projekt existieren Inline-/Data-SVG-Ressourcen
- deshalb darf eine Content-Security-Policy nicht blind scharf aktiviert werden

#### Phase 4A – risikoarme Basis-Header ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und manuell geprüft:

- vor der Änderung vollständige Nginx-/Laravel-Sicherung als Rückfallpunkt erstellt
- `server_tokens off` aktiviert
- der `Server`-Header enthält keine konkrete Nginx-Version mehr
- `X-Content-Type-Options: nosniff` aktiviert
- `Referrer-Policy: strict-origin-when-cross-origin` aktiviert
- HTTPS, TLS, HTTP→HTTPS-Redirect und ACME-Challenge nach der Änderung technisch geprüft
- Nginx-Konfiguration vor Reload mit `nginx -t` validiert
- nur graceful Nginx-Reload, kein unnötiger Dienst- oder Serverneustart
- Login, Dashboard, Statistik, Angebote, Filialausgänge, Benutzerverwaltung und PDF-Funktionen manuell geprüft

#### Phase 4B – Frame-Schutz & Permissions-Policy ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und manuell geprüft:

- `X-Frame-Options: SAMEORIGIN` aktiviert
- konservative `Permissions-Policy` aktiviert:
  - `camera=()`
  - `microphone=()`
  - `geolocation=()`
  - `payment=()`
  - `usb=()`
- Clipboard wurde bewusst nicht gesperrt
- HTTPS, TLS, HTTP→HTTPS-Redirect und ACME-Challenge nach der Änderung technisch geprüft
- Nginx-Konfiguration vor Reload mit `nginx -t` validiert
- nur graceful Nginx-Reload, kein unnötiger Dienst- oder Serverneustart
- Browser-Funktionstest erfolgreich

Zusätzlich wurde die Sicherheitsoberfläche konsolidiert:

- persönliche Seite **Mein Konto & Sicherheit** in das Alowidat-Premium-Layout integriert
- alte Laravel-Starter-Kit-Navigation auf der Sicherheitsseite entfernt
- direkter Sidebar-Link **Mein Konto** ergänzt
- Benutzer-Bearbeitung komplett in das helle Premium-Layout überführt
- Aktiv/Deaktiviert-Status bleibt ausdrücklich sichtbar und bearbeitbar
- optionaler Passwortwechsel bleibt erhalten
- bestehender Session-Widerruf bei Status-, Rollen- und Passwortänderungen bleibt unverändert
- globales Login-CSS wurde auf die echte Login-Seite begrenzt, damit Sicherheitsformulare nicht mehr fälschlich im dunklen Login-Stil dargestellt werden
- Linter und Test-Suite erfolgreich
- Live-Funktionstest erfolgreich

#### Phase 4C – CSP Report-Only & Browser-Reporting ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und technisch sowie im Browser geprüft:

- `Content-Security-Policy-Report-Only` aktiviert; die Policy blockiert noch keine Anwendungsausführung
- Reporting-Ziel über `Reporting-Endpoints` eingerichtet
- zusätzlich `report-uri /api/csp-report` und `report-to csp-endpoint` für Browser-Kompatibilität gesetzt
- eigener stateless Laravel-Endpunkt `POST /api/csp-report`
- Endpoint ist rate-limitiert und akzeptiert nur begrenzte Report-Größen
- CSP-Reports werden in einer eigenen Logdatei mit kurzer Aufbewahrung gespeichert
- Querystrings und URL-Fragmente werden vor dem Logging entfernt
- Legacy-`report-uri`-Payloads und moderne Reporting-API-Payloads werden unterstützt
- echter Firefox-Report erfolgreich getestet
- bei normaler Nutzung von Dashboard, Produkten, Chargen, Filialausgängen, Angeboten, Kunden, Lieferanten sowie Sicherheitsseiten wurden keine echten CSP-Verstöße der Anwendung beobachtet
- HTTPS, TLS, HTTP→HTTPS, ACME, Nginx und PHP-FPM blieben funktionsfähig
- CSP bleibt bewusst **Report-Only**; noch keine scharfe Enforcement-Policy

HSTS wird vorerst zurückgestellt, solange die Anwendung ausschließlich über die IP-Adresse betrieben wird. Eine spätere Domain-Einführung ist der passende Zeitpunkt für eine erneute HSTS-Bewertung.

#### Phase 4D – externe Frontend-Abhängigkeiten reduzieren ✅ abgeschlossen

Am 08.09.2026 produktiv umgesetzt und geprüft:

- Chart.js wird ausschließlich aus dem lokalen Vite-Bundle geladen
- der zusätzliche externe Aufruf über `https://cdn.jsdelivr.net/npm/chart.js` wurde entfernt
- Statistik und Diagramm **Umsatzentwicklung** funktionieren weiterhin
- Browser-Netzwerkanalyse mit Filter `jsdelivr` blieb leer
- die externe Freigabe `https://cdn.jsdelivr.net` wurde anschließend aus `script-src` der CSP-Report-Only-Policy entfernt
- die CSP bleibt weiterhin **Report-Only** und blockiert noch keine Ressourcen
- CSP-Reporting blieb funktionsfähig
- nach der Änderung wurden keine neuen echten Anwendungs-Verstöße gemeldet
- der einzige neue Eintrag war der absichtlich erzeugte Test-Report `https://blocked.invalid/phase4d1.js`
- Nginx-Konfiguration wurde vor Aktivierung mit `nginx -t` geprüft
- nur graceful Nginx-Reload, kein unnötiger Neustart
- Preview-Worktree und temporärer Read-only-Datenbankbenutzer wurden nach erfolgreicher Live-Prüfung vollständig entfernt
- `unsafe-inline` bleibt vorerst erhalten, weil im Projekt noch zahlreiche Inline-Scripts und Inline-Styles existieren

Noch **nicht vollständig** aktiviert:

- HSTS
- vollständige scharfe CSP für Script-, Style-, Bild-, Font-, Connect- und weitere Ressourcen-Direktiven

#### Phase 4E.1 – konservativer CSP-Enforcement-Pilot ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und anschließend manuell bestätigt:

- zusätzlich zur bestehenden vollständigen `Content-Security-Policy-Report-Only` wird erstmals eine echte `Content-Security-Policy` ausgeliefert
- scharf erzwungen werden ausschließlich die risikoarmen Direktiven:
  - `base-uri 'self'`
  - `object-src 'none'`
  - `frame-ancestors 'self'`
  - `form-action 'self'`
- Script-, Style-, Bild-, Font-, Connect-, Frame-, Media-, Worker- und Manifest-Regeln bleiben weiterhin vollständig im Report-Only-Modus
- `unsafe-inline` wird deshalb weiterhin nicht scharf erzwungen bzw. entfernt
- vor der Aktivierung wurde der Rollback-Punkt `/var/backups/lager-phase4-M-20260908-203006` erstellt
- Nginx-Konfiguration wurde vor und nach der Änderung erfolgreich mit `nginx -t` geprüft
- Aktivierung erfolgte nur per graceful Nginx-Reload
- HTTPS blieb mit gültiger TLS-Verifizierung erreichbar
- HTTP-zu-HTTPS-Weiterleitung blieb bei `308`
- ACME-Challenge und automatischer Zertifikatsbetrieb blieben funktionsfähig
- CSP-Report-Endpunkt blieb mit HTTP `204` funktionsfähig
- nach dem Pilot wurden keine echten neuen CSP-Verstöße der Anwendung protokolliert; der neue `blocked.invalid/phase4e.js`-Eintrag war ein absichtlicher Test
- Login, Formulare und die zentralen Lager-Funktionen wurden anschließend manuell produktiv geprüft und als funktionierend bestätigt

#### Phase 4E.2 – `connect-src 'self'` im Enforcement ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und manuell bestätigt:

- die bestehende scharfe CSP wurde um `connect-src 'self'` erweitert
- damit dürfen Browser-Verbindungen wie `fetch`, Livewire-/AJAX-Aufrufe und vergleichbare Verbindungen nur noch zum eigenen Origin aufgebaut werden
- die vollständige Ressourcen-Policy bleibt parallel weiterhin als `Content-Security-Policy-Report-Only` aktiv
- Script-, Style-, Bild-, Font-, Frame-, Media-, Worker- und Manifest-Regeln bleiben weiterhin Report-Only
- vor der Aktivierung wurde erneut ein eigener Rollback-Punkt der Phase 4 angelegt
- Nginx wurde ausschließlich per graceful Reload neu geladen
- HTTPS/TLS, HTTP-zu-HTTPS-Weiterleitung, ACME und CSP-Report-Endpunkt blieben funktionsfähig
- nach dem manuellen Live-Test wurde kein echter neuer `connect-src`-Verstoß der Anwendung protokolliert
- der Eintrag `https://blocked.invalid/phase4e2-connect` war ein absichtlicher Test des Report-Endpunkts
- zentrale JavaScript-/AJAX-Funktionen und die Lageroberfläche wurden anschließend produktiv als funktionierend bestätigt

#### Phase 4E.3 – `frame-src 'self'` im Enforcement ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und manuell bestätigt:

- die bestehende scharfe CSP wurde um `frame-src 'self'` erweitert
- eingebettete Frames dürfen damit nur noch vom eigenen Origin geladen werden
- im aktuellen Projekt wurden vor der Aktivierung keine eingebetteten `iframe`-Abhängigkeiten gefunden
- die vollständige Ressourcen-Policy bleibt parallel weiterhin als `Content-Security-Policy-Report-Only` aktiv
- Script-, Style-, Bild-, Font-, Media-, Worker- und Manifest-Regeln bleiben weiterhin Report-Only
- vor der Aktivierung wurde erneut ein eigener Rollback-Punkt der Phase 4 angelegt
- Nginx wurde ausschließlich per graceful Reload neu geladen
- HTTPS/TLS, HTTP-zu-HTTPS-Weiterleitung, ACME und CSP-Report-Endpunkt blieben funktionsfähig
- nach dem manuellen Live-Test wurde kein echter neuer `frame-src`-Verstoß der Anwendung protokolliert
- der Eintrag `https://blocked.invalid/phase4e3-frame` war ein absichtlicher Test des Report-Endpunkts
- Dashboard, Angebote, Filialausgang, Einstellungen, Rechte & Sicherheit, Statistik sowie PDF-/Lieferschein-Funktionen wurden anschließend produktiv als funktionierend bestätigt

#### Phase 4E.4 – `img-src 'self' data:` im Enforcement ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und manuell bestätigt:

- die bestehende scharfe CSP wurde um `img-src 'self' data:` erweitert
- Bilder dürfen damit nur noch vom eigenen Origin oder als `data:`-Ressource geladen werden
- Login-Logo, Login-Hintergrund, Sidebar-Logo, Favicon und Dokumentvorlagen-Vorschauen werden weiterhin korrekt aus internen Routen bzw. lokalem Storage geladen
- CSS-SVGs als `data:image` bleiben ausdrücklich erlaubt
- die vollständige Ressourcen-Policy bleibt parallel weiterhin als `Content-Security-Policy-Report-Only` aktiv
- Script-, Style-, Font-, Media-, Worker- und Manifest-Regeln bleiben weiterhin Report-Only
- vor der Aktivierung wurde erneut ein eigener Rollback-Punkt der Phase 4 angelegt
- Nginx wurde ausschließlich per graceful Reload neu geladen
- HTTPS/TLS, HTTP-zu-HTTPS-Weiterleitung, ACME und CSP-Report-Endpunkt blieben funktionsfähig
- nach dem manuellen Live-Test wurde kein echter neuer `img-src`-Verstoß der Anwendung protokolliert
- der Eintrag `https://blocked.invalid/phase4e4-image.png` war ein absichtlicher Test des Report-Endpunkts
- Logos, Hintergründe, Favicons, Dokumentvorlagen-Vorschauen sowie die zentralen Lagerfunktionen wurden anschließend produktiv als funktionierend bestätigt

#### Phase 4E.5 – `font-src 'self' data:` im Enforcement ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und manuell bestätigt:

- die bestehende scharfe CSP wurde um `font-src 'self' data:` erweitert
- Browser-Schriften dürfen damit nur noch vom eigenen Origin oder als `data:`-Ressource geladen werden
- Bootstrap Icons und die per Vite gebündelten Frontend-Schriften funktionieren weiterhin
- vor der Aktivierung wurden keine externen Google-/Bunny-Font-Aufrufe in den Browser-Ressourcen gefunden
- PDF-Schriften werden serverseitig aus lokalen Dateien geladen und sind von der Browser-CSP nicht betroffen
- die vollständige Ressourcen-Policy bleibt parallel weiterhin als `Content-Security-Policy-Report-Only` aktiv
- Script-, Style-, Media-, Worker- und Manifest-Regeln bleiben weiterhin Report-Only
- vor der Aktivierung wurde erneut ein eigener Rollback-Punkt der Phase 4 angelegt
- Nginx wurde ausschließlich per graceful Reload neu geladen
- HTTPS/TLS, HTTP-zu-HTTPS-Weiterleitung, ACME und CSP-Report-Endpunkt blieben funktionsfähig
- nach dem manuellen Live-Test wurde kein echter neuer `font-src`-Verstoß der Anwendung protokolliert
- der Eintrag `https://blocked.invalid/phase4e5-font.woff2` war ein absichtlicher Test des Report-Endpunkts
- Schriften, Icons, Layout und die zentralen Lagerfunktionen wurden anschließend produktiv als funktionierend bestätigt

#### Phase 4E.6 – `media-src 'self'` im Enforcement ✅ abgeschlossen

Am 08.09.2026 produktiv aktiviert und manuell bestätigt:

- die bestehende scharfe CSP wurde um `media-src 'self'` erweitert
- Audio- und Video-Ressourcen dürfen damit nur noch vom eigenen Origin geladen werden
- vor der Aktivierung wurden im aktuellen Projekt keine Browser-Abhängigkeiten über `<audio>`, `<video>`, `MediaSource`, `Audio()` oder externe Media-Ressourcen gefunden
- die vollständige Ressourcen-Policy bleibt parallel weiterhin als `Content-Security-Policy-Report-Only` aktiv
- Script-, Style-, Worker- und Manifest-Regeln bleiben weiterhin Report-Only
- vor der Aktivierung wurde erneut ein eigener Rollback-Punkt der Phase 4 angelegt
- Nginx wurde ausschließlich per graceful Reload neu geladen
- HTTPS/TLS, HTTP-zu-HTTPS-Weiterleitung, ACME und CSP-Report-Endpunkt blieben funktionsfähig
- nach dem manuellen Live-Test wurde kein echter neuer `media-src`-Verstoß der Anwendung protokolliert
- der Eintrag `https://blocked.invalid/phase4e6-media.mp3` war ein absichtlicher Test des Report-Endpunkts
- Dashboard, Angebote, Filialausgang, Einstellungen, Statistik sowie PDF-/Lieferschein-Funktionen wurden anschließend produktiv als funktionierend bestätigt

#### Phase 4F – JavaScript-CSP ✅ abgeschlossen

Bis zum 18.09.2026 wurde der JavaScript-Anteil der CSP vollständig bereinigt und anschließend scharf aktiviert.

Wesentliche Schritte:

- Inline-Scripts aus den produktiven Browser-Views in externe, selbst gehostete Runtime-Dateien verschoben
- Angebotseditor-Runtime über Pull Request **#122** externalisiert
- Produkt- und Filialausgang-Runtimes über Pull Request **#123** externalisiert
- letzte Inline-Runtimes aus Premium-Layout und Sidebar über Pull Request **#124** externalisiert
- getrackte produktive Blade-Views anschließend erneut auf echte Inline-Scripts, Inline-Event-Handler und `javascript:`-URLs geprüft
- Ergebnis der finalen JavaScript-Inventur: **0** echte Inline-Scripts, **0** Inline-Event-Handler, **0** `javascript:`-URLs
- `script-src 'self'` zuerst im Report-Only-Modus unter realer Browser-Nutzung geprüft
- nach sauberer Report-Auswertung anschließend `script-src 'self'` in das echte CSP-Enforcement übernommen
- Style-CSP wurde dabei ausdrücklich nicht gleichzeitig verschärft

Damit ist **JavaScript-CSP abgeschlossen**. Ein späterer Style-CSP-Schritt darf deshalb nicht mit der bereits abgeschlossenen Script-Härtung vermischt werden.

#### Phase 4G – Style-CSP 🔄 in Arbeit

Die Style-Bereinigung wird getrennt und in kleinen, browsergetesteten Paketen durchgeführt.

Ausgangsinventur 4G.1:

- **99** getrackte Blade-Dateien
- davon **94** Browser-Views und **5** PDF-Views
- ursprünglich **53** `<style>`-Blöcke in Browser-Views
- **301** `style=""`-Attribute
- davon **14** dynamische Style-Attribute
- **29** JavaScript-Style-Mutationen
- PDF-Views werden separat bewertet, weil serverseitig erzeugte PDFs nicht automatisch Browser-CSP-Blocker sind

Bereits abgeschlossen:

- **4G.2A / PR #125:** Dashboard-CSS aus `resources/views/dashboard.blade.php` nach `public/css/dashboard.css` ausgelagert
- Dashboard-Stylesheet wird über einen optionalen Premium-Head-Slot vor dem Body geladen
- ein im ersten Preview entdeckter FOUC wurde dadurch behoben und anschließend im Browser bestätigt
- **4G.2B / PR #126:** Login-/Browser-Branding-CSS aus `resources/views/partials/browser-branding.blade.php` nach `public/css/browser-branding.css` ausgelagert
- Login-Branding, Hintergrund, Logo, Favicon und weiße Hilfstexte anschließend im Browser geprüft
- **4G.2C / PR #129:** gemeinsame Statusfarben aus `resources/views/partials/unified-status-colors.blade.php` nach `public/css/unified-status-colors.css` ausgelagert und den alten Inline-Partial entfernt
- die Status-CSS wird jetzt direkt im `<head>` des Premium-Layouts geladen
- ein im ersten Preview sichtbarer Farbwechsel beim Laden der Angebotsseite wurde behoben: die finalen `status-unified-*`-Klassen werden für Angebote, Lager-Angebote und Filialausgänge bereits serverseitig im ersten HTML ausgegeben
- `csp-shared-runtime.js` bleibt nur noch als Absicherung für später dynamisch eingefügte Status-Badges zuständig
- der korrigierte 4G.2C-Preview wurde im Browser mit Hard-Reloads geprüft; der vorher sichtbare kurze Wechsel von gelb auf grau/blau/grün trat danach nicht mehr auf
- **4G.2 Sammelpaket / PR #130:** alle danach noch verbliebenen **50 produktiven `<style>`-Blöcke** in einem gemeinsamen Feature externalisiert
- statische Styles wurden in same-origin CSS-Dateien unter `public/css/csp/` verschoben und aus dem Premium-Layout abhängig vom jeweiligen Bereich im `<head>` geladen
- die dynamischen Button-Farben werden jetzt über den same-origin Endpunkt `/application-theme.css` ausgeliefert
- das dynamische Login-Design einschließlich konfigurierbarem Hintergrund wird jetzt über den same-origin Endpunkt `/login-styles.css` ausgeliefert
- ein eigener Regressionstest fordert für produktive Browser-Views **0** verbleibende Inline-`<style>`-Blöcke
- `git diff --check`, PHP-Syntaxprüfungen, Blade-/Route-Cache, Erreichbarkeit aller neuen CSS-Dateien sowie Nginx/PHP-FPM wurden im Produktions-Preview erfolgreich geprüft
- der gebündelte Browser-Rundgang über die zentralen ERP-Bereiche wurde anschließend manuell als funktionierend bestätigt

Damit verbleiben in den **produktiven Browser-Views 0 `<style>`-Blöcke**. Ein einzelner `<style>`-Block in der nicht produktiv gerouteten Laravel-`welcome.blade.php` bleibt bewusst außerhalb der produktiven CSP-Inventur.

#### Phase 4G.3 / PR #131 – Inline-Style-Attribute und CSSOM-Mutationen ✅ browsergetestet

Nach Abschluss von 4G.2 wurden die verbliebenen Style-Attribute und direkten JavaScript-Style-Mutationen gebündelt bereinigt:

- die unmittelbare 4G.3-Baseline bestätigte **302 getrackte `style=`/`:style=`-Treffer** in produktiven Blade-Views
- zusätzlich vorhandene **14 Treffer in ignorierten lokalen Backup-Kopien** wurden separat aus dem produktiven View-Baum verschoben und gehörten nicht zum Git-Stand
- nach der Bereinigung enthalten produktive Browser-Views **0 Inline-`style=`/`:style=`-Attribute**
- produktive Browser-Views enthalten weiterhin **0 Inline-`<style>`-Blöcke**
- statische Style-Zuordnungen werden über `public/css/csp/inline-attributes.css` bereitgestellt
- dynamische Style-Zustände werden über `public/css/csp/dynamic-attributes.css` und deklarative Datenattribute abgebildet
- die geprüften Browser-Runtimes verwenden keine direkten `.style...`-Mutationen, kein `setAttribute('style', ...)` und erzeugen keine dynamischen `<style>`-Elemente
- die CSP-Regressionstests liefen mit **17 bestandenen Tests und 198 Assertions** erfolgreich
- Vite-Produktionsbuild, Blade-Cache, Route-Cache, Nginx, PHP-FPM und die neuen CSS-Assets wurden erfolgreich geprüft
- beim ersten Live-Preview auf Commit `566b6f049ee20b40134e0e74fa13016f4eb586aa` wurde eine abgeschnittene `public/js/offers-editor-runtime.js` entdeckt; dadurch funktionierten das automatische Anlegen der nächsten Angebotsposition und die Versandblock-Positionierung nicht
- der fehlende Runtime-Dateischluss wurde anschließend aus dem stabilen Base-Stand wiederhergestellt; `node --check` ist danach erfolgreich und die beiden betroffenen Angebotsfunktionen wurden im Browser erneut ausdrücklich als funktionierend bestätigt
- ein zusätzlicher Regressionstest prüft jetzt JavaScript-Syntax sowie die Kernmarker für Auto-Position, Versandblock-Positionierung und Angebotsvalidierung

Wichtig: `style-src 'self'` wird mit 4G.3 noch **nicht** scharf aktiviert. Der nächste Schritt ist ein strenger **Report-Only-Test mit `style-src 'self'` ohne `'unsafe-inline'`** unter realer Browser-Nutzung. Erst bei sauberem Ergebnis wird Style-CSP für Enforcement bewertet.

### Was noch fehlt – Pflichtreihenfolge

Die folgenden Punkte gelten als **Pflichtprogramm** und werden vor optionalen Zusatzhärtungen abgearbeitet:

1. **Phase 4G vollständig abschließen:** produktive `<style>`-Blöcke, Inline-`style=`/`:style=`-Attribute und die geprüften direkten JavaScript-Style-Mutationen sind jetzt bei **0**; als Nächstes `style-src 'self'` ohne `'unsafe-inline'` streng im Report-Only-Modus testen und bei sauberem Ergebnis in das Enforcement übernehmen.
2. **CSP final konsolidieren:** Enforcement und Report-Only auf Konsistenz prüfen, reale CSP-Reports auswerten und die zugehörigen Regressionstests vervollständigen.
3. **Login / Session / CSRF / 2FA / Rollen prüfen:** Fortify-/2FA-Konfiguration, CSRF-Schutz, Session-Verhalten, Least-Privilege und negative Zugriffstests für direkte URLs und sensible Aktionen.
4. **Produktionskonfiguration prüfen:** insbesondere `APP_DEBUG=false`, Secure Cookies, produktive Cache-/Environment-Konfiguration und fehlende Debug-Ausgaben.
5. **Dateisystem und `.env` prüfen:** Owner, Rechte, Webroot, `storage`, `bootstrap/cache` und Schutz sensibler Konfigurationsdateien.
6. **Upload-Sicherheit prüfen:** Logos, Hintergründe und weitere Uploads auf Dateityp, MIME, Größe, Ablageort und öffentliche Erreichbarkeit prüfen.
7. **Dependency-Sicherheit prüfen:** `composer audit` und `npm audit`; Updates nur kontrolliert und mit Regressionstests übernehmen.
8. **Backup-Betrieb überwachen:** automatische Sicherungen, Retention, Speicherverbrauch, Audit-Logs und Wiederherstellbarkeit im laufenden Betrieb regelmäßig kontrollieren.
9. **Logs und Datenschutz prüfen:** Logs auf Secrets, Tokens, personenbezogene oder unnötig sensible Daten untersuchen und Aufbewahrung bewerten.
10. **Security-Header final prüfen:** aktive Header, CSP und TLS-Konfiguration noch einmal als Gesamtpaket validieren.
11. **Vollständigen Regressionstest durchführen:** Produkte, Chargen/FIFO, Kunden, Lieferanten, Angebote, PDFs, Filialausgänge, Rollen, Statistik, Warnungen, Einstellungen und Benachrichtigungen.
12. **Security-Dokumentation finalisieren:** diese README sowie `docs/SECURITY_HARDENING_LOG.md` nach Abschluss der technischen Arbeiten auf den endgültigen Stand bringen.
13. **Finalen Produktions-Closeout durchführen:** Git/`main`, Dienste, HTTPS, CSP, Backups, Health und Wiederherstellbarkeit abschließend bestätigen.

### Optional / später

Diese Punkte sind bewusst **nicht** Teil des aktuellen Pflichtprogramms und werden erst danach bewertet:

- HSTS bei späterer Nutzung einer eigenen Domain
- zusätzliche `default-src 'self'`-Konsolidierung im Enforcement, falls danach noch sinnvoll
- spätere Reduzierung oder Entfernung des Report-Only-Headers
- COOP / COEP / CORP
- Subresource Integrity (SRI)
- automatisierte Security-Monitoring-/Alerting-Lösungen
- externer Pentest bzw. zusätzlicher Security-Scan
- automatisierte Dependency-Updates

### Bekannter technischer Punkt für neue Installationen

Die bestehende Produktionsdatenbank ist davon nicht betroffen. Bei einer komplett neuen Datenbank wurde jedoch eine historische Migrationsreihenfolge erkannt, bei der einzelne Fremdschlüssel auf Tabellen verweisen, deren Migration zeitlich später eingeordnet ist. Bis dies separat bereinigt ist, muss ein frischer Deployment-Test besonders kontrolliert durchgeführt werden.

## Sicherheitsprinzip für Produktionsänderungen

Für sicherheitsrelevante Produktionsänderungen gilt:

```text
Ist-Zustand prüfen
  → Sicherung / Rückfallpunkt
  → Änderung möglichst isoliert vorbereiten
  → Syntax-/Konfigurationsprüfung
  → graceful reload statt unnötigem Neustart
  → technischer Test
  → manueller Funktionstest
  → erst danach dauerhafte Aktivierung
```

Produktionsstabilität und Wiederherstellbarkeit haben während der Security-Härtung die gleiche Priorität wie die eigentliche Sicherheitsmaßnahme.

## Tech Stack

### Backend

- PHP **8.3+**
- Laravel **13.7+**
- Livewire **4.1+**
- Laravel Fortify
- DomPDF
- PhpSpreadsheet
- libphonenumber-for-php
- Pest **4** für Tests

### Frontend

- Blade
- JavaScript
- Vite **8**
- Tailwind CSS **4**
- Tom Select **2.6+**
- Chart.js **4.5+**
- Bootstrap Icons
- Exo Font

### Betrieb

- MySQL / MariaDB
- Nginx
- PHP-FPM
- Linux / Ubuntu

## Projektstruktur

Wichtige Bereiche:

```text
app/Http/Controllers/    Controller und Workflows
app/Models/               Eloquent-Modelle
app/Services/             Geschäftslogik und Services
app/Support/              Hilfslogik, Sortierung, Zahlenformatierung
database/migrations/      Datenbankmigrationen
resources/views/pages/    Backend-Oberflächen
resources/views/pdf/      PDF-Grundvorlagen
resources/js/             Frontend-JavaScript
routes/                   Web- und Zusatzrouten
tests/Feature/            Feature-Tests
docs/                     Projektdokumentation
```

## Installation

Die ausführliche Server-Installation befindet sich in:

```text
docs/INSTALLATION.md
```

Kurzfassung für eine neue Umgebung:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

Für Produktion werden Composer-Abhängigkeiten üblicherweise ohne Dev-Pakete installiert:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm install
npm run build
php artisan optimize:clear
```

## Deployment bestehender Installation

Produktivpfad: `/var/www/lager-system`. Deployment-Benutzer: `lager`; bestätigter PHP-FPM-Pool: `www-data:www-data`, PHP 8.5. Vor jedem Update den tatsächlichen Serverstand, sauberen Git-Arbeitsbaum, geplanten Commit und Rückfallpunkt prüfen. Nur geprüfte Fast-Forward-Updates aus `main` installieren. Bei Migrationen, Datenänderungen oder sonstigen relevanten Risiken vorher ein verifiziertes Backup und den passenden Wartungsablauf verwenden.

Vorbereitung und Git-Update:

```bash
cd /var/www/lager-system
umask 027
test "$(git branch --show-current)" = main
test -z "$(git status --porcelain)"
git fetch origin --prune
git log -1 --oneline origin/main
# Zielcommit und Änderungen prüfen, erst danach:
git merge --ff-only origin/main
```

**Dateirechte (verbindlicher Prüfschritt seit 03.12.2026):** Neu geschriebene Dateien können trotz `umask 027` eine für PHP-FPM unpassende Gruppe erhalten. Geänderte PHP-, Blade-, Routen- und Konfigurationsdateien gezielt kontrollieren; für die beiden betroffenen Preisexport-/Import-Dateien ist `lager:www-data` mit Modus `640` bestätigt. Beispiel für eine tatsächlich geänderte Datei:

```bash
FILE=app/Support/PriceExcelCompactWorkbook.php
sudo chgrp www-data "$FILE"
sudo chmod 640 "$FILE"
sudo -u www-data test -r "$FILE"
sudo -u www-data php -l "$FILE"
```

Keine pauschalen rekursiven Rechteänderungen an der Anwendung, `.env`, Backups oder Vendor-Dateien. Auch die übergeordneten Verzeichnisse müssen für den PHP-FPM-Benutzer durchsuchbar sein. Laufzeitverzeichnisse (`storage`, `bootstrap/cache`) benötigen die vorgesehenen Schreib- und Leserechte.

Je nach Änderung nach der Rechteprüfung:

- Konfiguration geändert (z. B. `config/livewire.php`): `sudo -u www-data php artisan config:cache`; aktive Einstellung kontrollieren.
- Routen oder Blade geändert: die betroffenen Laravel-Caches mit passenden Benutzerrechten gezielt neu erzeugen; Route- und View-Cache nicht versehentlich als nicht lesbare Dateien anlegen.
- Migration erforderlich: nach Backup und geprüfter Freigabe `php artisan migrate --force` im vorgesehenen Deployment-/Wartungsablauf.
- Vite-Quellcode geändert: Abhängigkeiten bei Bedarf mit `npm ci` installieren, `npm run build` ausführen und Asset-Auslieferung prüfen.
- Reine README-Änderungen erfordern kein PHP-FPM-Reload, keine Migration und keinen Cache-Neuaufbau.

Bei PHP-/Konfigurationsänderungen abschließend:

```bash
sudo php-fpm8.5 -t
sudo systemctl reload php8.5-fpm
systemctl is-active php8.5-fpm
git status --short
git log -1 --oneline
```

Danach den konkret betroffenen Workflow im Browser testen und neue Laravel-/PHP-FPM-Fehler prüfen. Bei einem Fehler keine unkontrollierten Migrationen oder Preisimporte durchführen; zuerst Ursache und Rückfallpunkt prüfen. Die erfolgreiche CI allein ersetzt keinen Produktiv-Funktionstest.

## Tests

Lokale Entwicklungsumgebung:

```bash
php artisan test
```

Oder über Composer:

```bash
composer test
```

Hinweis: Eine Produktionsinstallation kann mit `composer install --no-dev` betrieben werden. In diesem Fall stehen die Pest-/Dev-Testpakete auf dem Produktionsserver nicht zur Verfügung.

## Repository-Sicherheit

Folgende Dateien und Verzeichnisse gehören nicht in Git:

- `.env`
- `vendor/`
- `node_modules/`
- `storage/app/public/*`
- `storage/logs/*`
- `public/build/`
- SQL-Dumps
- ZIP-/Backup-Dateien
- Zugangsdaten und Secrets

Die Datei `.env.example` darf und soll als Vorlage im Repository bleiben.

## Entwicklungsworkflow

Änderungen werden über eigene Branches und Pull Requests durchgeführt.

### Verbindliche README-Pflege

Die `README.md` ist Bestandteil jeder erfolgreich abgeschlossenen Änderung und muss den tatsächlichen Stand von `main` widerspiegeln.

> **Hinweis – verpflichtend:** Nach **jeder erfolgreichen Änderung** muss die README im Closeout geprüft werden. Sobald sich Funktionen, Security, Betrieb, Deployment, offene Punkte oder Produktionsstatus geändert haben, muss die README **direkt mit aktualisiert** werden. Erfolgreich umgesetzt, aber nicht dokumentiert, gilt als **nicht vollständig abgeschlossen**.

Ab sofort gilt verbindlich:

- nach **jeder erfolgreich getesteten Änderung** wird geprüft, ob Funktionsumfang, Security-Status, Deployment, offene Punkte oder Betriebsabläufe in der README angepasst werden müssen
- wenn die Änderung dokumentationsrelevant ist, wird die README **noch im selben Arbeitsablauf auf GitHub aktualisiert**
- bevorzugt wird die README im **gleichen Feature-/Fix-Branch und Pull Request** aktualisiert, sobald die Änderung erfolgreich validiert wurde
- falls eine Änderung erst nach Merge bzw. direkt in der Produktionskonfiguration final bestätigt werden kann, folgt unmittelbar ein eigener Dokumentations-Commit bzw. Dokumentations-PR
- ein Arbeitspaket gilt erst als vollständig abgeschlossen, wenn Code/Produktionsänderung **und** der dazugehörige README-Stand auf GitHub aktuell sind
- bei Security-Hardening werden zusätzlich erledigte Phasen, aktuelle Enforcement-/Report-Only-Regeln und die verbleibenden Pflichtpunkte fortgeschrieben
- reine interne Refactorings ohne Auswirkungen auf Verhalten, Betrieb, Security oder Projektstatus benötigen keine künstliche Inhaltsänderung; die README-Prüfung findet trotzdem statt

Für die weitere Arbeit mit ChatGPT an diesem Projekt bedeutet das: Nach jeder erfolgreich bestätigten Änderung wird die README-Pflege automatisch als fester Closeout-Schritt mitgeführt und nicht mehr separat vergessen.

Empfohlener Ablauf:

```text
main
  └── feature/... oder fix/...
        └── Änderung vorbereiten
              └── technische Tests / Browser-Test
                    └── README auf aktuellen Stand bringen
                          └── Pull Request / CI
                                └── Merge nach Freigabe
                                      └── Produktions-Deploy / Health-Check
                                            └── README-Stand auf GitHub final bestätigen
```

Dadurch bleibt `main` möglichst stabil, getestete Änderungen können kontrolliert übernommen werden und die Projektdokumentation bleibt synchron mit dem tatsächlichen Produktionsstand.

## Namensbasierte URLs – Oktober 2026

Die Links für Produkte, Kategorien, Kunden und Lieferanten
wurden vereinheitlicht.

### Umsetzung

- Produkte nutzen den tatsächlichen Produktnamen in der URL,
  beispielsweise `/products/1` und `/products/3A`.
- Kategorien verwenden lesbare Slugs aus dem Kategorienamen.
- Lieferanten verwenden Slugs aus dem Firmennamen.
- Kunden verwenden Slugs aus dem Firmennamen.
- Sonderzeichen, Leerzeichen und Schrägstriche werden
  für die URL umgewandelt.
- Gespeicherte Namen bleiben unverändert.
- Vorschau, Bearbeitung und Aktualisierung verwenden
  die jeweilige Model-Routenauflösung.
- Filialausgang und Bestand buchen nutzen für die
  Vorbelegung `?produkt=PRODUKTNAME`.
- Die Formulare und Lagerbuchungen verwenden weiterhin
  die ursprünglichen numerischen Datenbank-IDs.
- Eindeutig auflösbare ältere Links bleiben unterstützt.
- Namenskonflikte werden in den Verwaltungsbereichen
  und beim Produkt-Excel-Import geprüft.

### Validierung und Betrieb

- PHP-Syntax und Laravel-Ansichten geprüft.
- Funktionsprüfung der neuen Links auf dem Live-Server
  vom Betreiber bestätigt.
- Die automatisierten Laravel-Tests konnten auf dem
  Produktivserver nicht ausgeführt werden, weil dort
  der Artisan-Befehl `test` nicht verfügbar ist.
- Automatisierte Tests müssen vor dem Merge in einer
  Entwicklungs- oder CI-Umgebung ausgeführt werden.
- Keine bestehenden Datenbank-IDs, Lagerbestände,
  Chargen oder Zuordnungen umnummeriert.

### PDF-Positionen und Chargen

- Angebote, Rechnungen und Kunden-Lieferscheine (mit und ohne Logo) sowie Filial-Lieferscheine zeigen eine fortlaufende Positionsnummer über alle Seiten. Versandkosten und Leerzeilen werden nicht nummeriert.
- Nur Lieferscheine zeigen unter der Produktbezeichnung in kleiner grauer Schrift die jüngste tatsächlich zugeordnete Charge (Wareneingangsdatum, bei Gleichstand Batch-ID). Kunden-Lieferscheine nutzen die FIFO-Ausgangsbewegungen des konkreten Angebots, Filial-Lieferscheine die gespeicherten Positionszuordnungen. Explizite Kopfspaltenbreiten sorgen für eine schmale Positionsspalte und mehr Platz für Produktnamen.
- Bei offenen, in Bearbeitung befindlichen und abholbereiten Kundenbestellungen wird ohne Lagerbewegungen eine ausdrücklich vorläufige FIFO-Vorschau aus dem aktuellen physischen Bestand angezeigt. Die Vorschau reserviert oder bucht nichts, berücksichtigt keine Reihenfolge anderer Bestellungen und kann sich bis zur Erledigung ändern. Bei unzureichendem Bestand, Storno, abgelaufener Reservierung oder nicht eindeutig rekonstruierbaren historischen Zuordnungen bleibt die Batchzeile leer. Bestehende Kundenbewegungen referenzieren die aktuelle Batch-Stammdatenzeile; gelöschte oder nicht mehr zuordenbare Chargen werden nicht geraten.
- Die dynamischen Kunden-Lieferscheinlayouts aus der bisherigen Produktion einschließlich Bestellnotizen wurden in Git übernommen. Seitenplanung berücksichtigt den zusätzlichen Platz für Batchzeilen; Filial-Lagernotizen und bestehende arabische Darstellung bleiben erhalten.
- Keine Migration, keine Änderung der Lagerbuchung, Reservierung, Preisberechnung oder FIFO-Logik.

### Produktverwaltung: Sammelaktionen und Seitenkontext

- Manager und Lagerpersonal können Produkte der aktuellen Seite über einzelne Checkboxen oder die Kopf-Checkbox markieren, die Aktion „Ausgewählte löschen“ wählen und nach einer Bestätigung anwenden. Die Auswahl ist auf die aktuelle Seite (15 Produkte) begrenzt; der Vertrieb erhält keine Löschrechte.
- Einzel- und Sammellöschen behalten die aktuelle Suchanfrage, das Suchfeld, die Exaktsuche, Sortierung und Seitenzahl bei. Existiert die bisherige Seite nicht mehr, wird auf die letzte verfügbare Seite des gefilterten Ergebnisses zurückgekehrt. Die aktuelle Produktliste hat eine feste Seitengröße von 15 und keinen separaten Kategoriefilter.
- Beide Löschwege verwenden denselben serverseitigen Schutz. Produkte mit Angeboten, Chargen (auch bei Nullbestand), Lagerbewegungen oder Filialausgängen sowie archivierte Produkte werden nicht gelöscht. Bei einer gemischten Auswahl werden nur unbenutzte Produkte gelöscht; geschützte und fehlende Produkte werden separat gemeldet.
- Die Sammelaktion akzeptiert ausschließlich gültige eindeutige Datenbank-IDs und die zugelassene Aktion. CSRF, bestehende Rollenberechtigungen und historische Belege bleiben geschützt. Keine Datenbankmigration oder Änderung der Lagerbuchungslogik.


## ERP 14/15 – Mindestbestand und Echtzeitprüfung

### Angebote und Lagerbestand

- Mindestbestand wird bei der Angebotserstellung und Bearbeitung berücksichtigt.
- Maximal verkaufbare Menge = Gesamtbestand minus aktive Reservierungen minus Mindestbestand, mindestens 0.
- Reservierungen aus Angeboten und Filialausgängen werden berücksichtigt.
- Mehrere Positionen desselben Produkts werden gemeinsam geprüft.
- Beim Bearbeiten wird die eigene Reservierung nicht doppelt berücksichtigt.
- Beim Löschen oder Stornieren werden aktive Reservierungen freigegeben.
- Der physische Lagerbestand bleibt bei der Freigabe unverändert.
- Abgeschlossene Angebote mit FIFO-Abbuchungen werden geschützt.
- Serverseitige Bestandsprüfung innerhalb von Datenbanktransaktionen.
- Mengenberechnung mit drei Nachkommastellen.

### Echtzeitprüfung im Angebotsformular

- Sofortige Prüfung bei der Mengeneingabe.
- Rote Markierung bei Überschreitung der verkaufbaren Menge.
- Anzeige der maximal verkaufbaren Menge.
- Aktualisierung des Bestands alle fünf Sekunden.
- Erneute serverseitige Prüfung beim Speichern.
- Bestandsinformationen werden gesammelt geladen, um unnötige Datenbankabfragen zu vermeiden.

### Technische Umsetzung

- Zentraler Service: InventoryAvailability.
- API-Endpunkt: GET /offers/stock-preview.
- Zugriff auf die API ausschließlich für berechtigte Benutzer.
- JavaScript: public/js/offer-stock-validation.js.
- Automatisierte Tests für Bestandslogik und Performance ergänzt.

### Prüfstatus

- PHP- und JavaScript-Syntaxprüfungen erfolgreich.
- Sechs JavaScript-Berechnungstests erfolgreich.
- Manuelle Browser-Funktionsprüfung erfolgreich.
- Mindestbestand, Reservierungsfreigabe und Preisberechnung manuell bestätigt.
- Die spätere vollständige CI der PR #161–#165 wurde unter PHP 8.4/8.5 erfolgreich ausgeführt. Eine separate MySQL-Parallelitätsprüfung im produktionsnahen Umfeld ist weiterhin nicht bestätigt.


## Benutzerverwaltung – Benutzername und E-Mail-Anmeldung

### Anmeldung

- Anmeldung mit Benutzername oder E-Mail-Adresse.
- Passwort bleibt verpflichtend.
- Benutzernamen werden unabhängig von Groß- und Kleinschreibung erkannt.
- Keine dauerhafte Anmeldung über Remember-Me-Cookies.
- Manipulierte Remember-Me-Anfragen werden ignoriert.
- Deaktivierte Benutzer können sich nicht anmelden.
- Benutzername und E-Mail teilen sich dasselbe kontobezogene Anmeldeversuchslimit.
- Zusätzliches IP-basiertes Anmeldeversuchslimit.

### Benutzerverwaltung

- Separates und eindeutiges Datenbankfeld username.
- Kurze Benutzernamen wie lager, verkauf oder admin.
- Benutzernamen mit 2 bis 40 Zeichen.
- E-Mail-Adresse ist optional.
- Benutzernamen können durch Administratoren geändert werden.
- Bestehende Rollen und Berechtigungen bleiben erhalten.
- Bestehende zentrale Passwortregeln bleiben aktiv.
- Schutz des letzten aktiven Administrators bleibt erhalten.
- Bestehende Sitzungen werden bei administrativen Änderungen
  von Benutzername, E-Mail, Passwort, Rolle oder Status widerrufen.

### Bestehende Benutzerkonten

- Automatische Vergabe eindeutiger Benutzernamen während der Migration.
- Bestehende E-Mail-Adressen, Passwörter und Rollen bleiben erhalten.
- Vorhandene Remember-Me-Tokens werden ungültig gemacht.
- Alle acht vorhandenen Benutzerkonten wurden erfolgreich migriert.

### Profil und Passwort-Wiederherstellung

- Persönliche Profilverwaltung unterstützt Konten ohne E-Mail-Adresse.
- Benutzername wird im persönlichen Profil angezeigt.
- Konten mit E-Mail behalten die bestehende Passwort-Wiederherstellung.
- Konten ohne E-Mail können ihr Passwort durch einen Administrator
  zurücksetzen lassen.
- Alle angemeldeten aktiven Benutzer können ihr eigenes Passwort über **Mein Konto & Sicherheit** ändern, auch ohne hinterlegte E-Mail. Das aktuelle Passwort muss korrekt sein; die zentralen Passwortregeln und Bestätigung gelten. Nach erfolgreicher Änderung werden bestehende Sitzungen widerrufen und der Benutzer meldet sich neu an.
- **Fehlerbehebung 03.12.2026 (PR #164):** Livewire 4.3.0 im CSP-safe-Modus (`config/livewire.php`). Die zuvor ausgegraut bleibende Passwort-Schaltfläche funktioniert laut Betreiber wieder. Keine Änderung an Passwortregeln, Admin-Passwortverwaltung oder CSP-Headern; keine Migration.

### Technische Umsetzung

- Bestehende Laravel-Fortify-Authentifizierung erweitert.
- Datenbankmigration:
  2026_11_29_213300_add_username_to_users_table.php
- Bestehendes Login-Design und Branding bleiben erhalten.
- Aus Kompatibilitätsgründen bleibt der interne Login-Feldname email erhalten.
- Keine zusätzlichen Composer- oder JavaScript-Abhängigkeiten.

### Prüfstatus

- Datenbank-Backup erfolgreich erstellt und geprüft.
- Datenbankmigration erfolgreich abgeschlossen.
- PHP-Syntaxprüfungen erfolgreich.
- Laravel-Route- und View-Cache erfolgreich erstellt.
- Lesende Benutzernamen-, E-Mail- und Remember-Me-Prüfungen
  für alle acht vorhandenen Konten erfolgreich.
- Manueller Funktionstest durch Betreiber bestätigt.
- 13 zusätzliche automatisierte Funktionstests wurden für dieses Arbeitspaket ergänzt.
- Die nachfolgende vollständige GitHub-Actions-CI ist erfolgreich (PHP 8.4/8.5); eigene Passwortänderung nach PR #164 im Browser bestätigt.

### Hinweis zur Datenbanksicherung

Backups mit älterer Tabellenstruktur können aufgrund der
Schemaänderung eine gesonderte Wiederherstellung erfordern.


## Angebote – Sortierung nach letzter Statusänderung

### Funktion

- Angebote werden nach der letzten tatsächlichen Statusänderung
  absteigend sortiert.
- Zuletzt im Status geänderte Angebote stehen oben.
- Einheitliche Sortierung für Verwaltung, Manager, Verkauf und Lager.
- Neue Angebote erhalten einen initialen Status-Zeitstempel.
- Änderungen von Preisen, Mengen, Notizen und Dokumentvorlagen
  verändern die Sortierung nicht.
- Automatische Reservierungsabläufe werden berücksichtigt.
- Identische Statuszeitpunkte werden zusätzlich nach ID
  absteigend sortiert.
- Suchfunktionen, Filter, Berechtigungen und Seitenaufteilung
  bleiben unverändert.

### Technische Umsetzung

- Neues indiziertes Datenbankfeld status_changed_at.
- Zentrale Aktualisierung im Eloquent-Angebotsmodell.
- Gemeinsamer Query-Scope latestStatusChange.
- Migration:
  2026_11_29_220000_add_status_changed_at_to_offers_table.php
- Historische Zeitpunkte werden aus Aktivitätsprotokollen und
  vorhandenen Statuszeitpunkten rekonstruiert.
- Falls keine passende Historie existiert, wird das
  Erstellungsdatum verwendet.
- Keine Änderung an der FIFO- und Mindestbestandslogik.
- Keine zusätzlichen Abhängigkeiten.

### Prüfstatus

- Datenbank-Backup erfolgreich geprüft.
- Migration erfolgreich abgeschlossen.
- Alle 83 bestehenden Angebote besitzen einen Status-Zeitstempel.
- PHP-Syntaxprüfungen erfolgreich.
- Serverseitige Sortierung erfolgreich geprüft.
- Manueller Funktionstest durch Betreiber bestätigt.
- Preis- und Vorlagenänderungen verändern die Sortierung nicht.
- Neun zusätzliche automatisierte Funktionstests wurden ergänzt.
- Nachfolgende vollständige GitHub-Actions-CI unter PHP 8.4/8.5 erfolgreich.

### Hinweis

Historische Statuszeitpunkte sind nur so genau wie die
vorhandenen Aktivitätsprotokolle und Statusdaten.
Nach der Schemaänderung wird ein neues Datenbank-Backup erstellt.


## Produktdetails – Bestellverlauf

### Funktionen

- Eigener Bestellverlauf unterhalb der Chargen jedes Produkts.
- Anzeige der Angebotsnummer, des Kunden, des Erstellungsdatums,
  der Produktmenge, des aktuellen Status und der letzten Statusänderung.
- Direkter Link zur jeweiligen Angebots- oder Bestellansicht.
- Ausschließlich Bestellpositionen des geöffneten Produkts.
- Mehrere Positionen desselben Produkts werden pro Einheit
  zusammengefasst.
- Historische Einheiten werden berücksichtigt.
- Sortierung nach letzter Statusänderung, neueste zuerst.
- Seitenaufteilung mit 15 Bestellungen pro Seite.
- Hinweis bei Produkten ohne Bestellungen.

### Berechtigungen

- Administrator, Manager und Verkauf sehen alle vorhandenen
  Angebote und Bestellungen des Produkts.
- Lager sieht ausschließlich In Bearbeitung, Abholbereit
  und Erledigt.
- CRM erhält keinen zusätzlichen Zugriff.
- Verkaufspreise werden nicht zusätzlich offengelegt.
- Bestehende Routen und Rollen bleiben erhalten.

### Technische Umsetzung

- Bestehende Verknüpfung über offers und offer_items.
- Gefiltertes Eager Loading der Produktpositionen.
- Keine neue Datenbanktabelle oder Migration.
- Keine Änderung an Lagerbestand, Preisen, Chargen oder FIFO.
- Neue Bestellungen erscheinen automatisch.
- Bestehende Premium-Oberfläche wird weiterverwendet.

### Prüfstatus

- Datenbank-Backup erfolgreich geprüft.
- Ausgangsbestand: 598 Produkte, 83 Angebote,
  1013 Bestellpositionen und 343 Produkte mit Bestellverlauf.
- Sieben Browser-Funktionstests durch Betreiber bestätigt.
- Zehn zusätzliche automatisierte Funktionstests wurden ergänzt.
- HTTP-Tests prüfen die tatsächlich gerenderte HTML-Tabelle
  einschließlich Mengen, Reihenfolge, Seitenaufteilung und Rollen.
- Kompatibilität mit der vorhandenen SortableTables-
  Nachbearbeitung der HTTP-Antworten berücksichtigt.
- Nachfolgende vollständige GitHub-Actions-CI unter PHP 8.4/8.5 erfolgreich.

### Einschränkungen

Der Bestellverlauf basiert auf vorhandenen Angebotspositionen.
Gelöschte Bestellungen und frühere Versionen bearbeiteter
Positionen werden nicht rekonstruiert.
