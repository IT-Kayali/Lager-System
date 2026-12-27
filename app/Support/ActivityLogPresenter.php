<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * ERP13: Aktivitätsprotokoll lesbar darstellen (Dashboard „Letzte Aktivitäten“).
 *
 * Interne Aktionsschlüssel (z. B. "offer.pdf.generated") und Klassennamen
 * (z. B. "Offer #123") werden nie direkt angezeigt, sondern in deutsche
 * Texte übersetzt. Unbekannte Aktionen erscheinen als „Systemaktion“.
 */
final class ActivityLogPresenter
{
    public const LABELS = [
        'offer.created' => 'Angebot erstellt',
        'offer.updated' => 'Angebot bearbeitet',
        'offer.deleted' => 'Angebot gelöscht',
        'offer.cancelled' => 'Angebot storniert',
        'offer.completed' => 'Bestellung erledigt',
        'offer.reservation_expired' => 'Reservierung abgelaufen',
        'offer.status.updated' => 'Status geändert',
        'offer.internal_note.created' => 'Interne Notiz hinzugefügt',
        'offer.pdf.generated' => 'Angebots-PDF erstellt',
        'invoice.pdf.generated' => 'Rechnungs-PDF erstellt',
        'delivery_note.pdf.generated' => 'Lieferschein-PDF erstellt',
        'customer_delivery_note.pdf.generated' => 'Kundenlieferschein-PDF erstellt',
        'offer.repriced_current_prices' => 'Bestellung auf heutige Preise umgestellt',
        'price.updated' => 'Preis geändert',
        'price.excel_updated' => 'Preis per Excel geändert',
        'price.excel_created' => 'Preis per Excel angelegt',
        'manual_prices.updated' => 'Manuelle Preise geändert',
        'customers.excel_export' => 'Kunden als Excel exportiert',
        'customers.excel_import' => 'Kunden per Excel importiert',
        'customers.profile_export' => 'Kundenauszug exportiert',
        'statistics.yearly_report' => 'Jahresübersicht exportiert',
        'customers.wallet_automatic_removed' => 'Automatische Kundenguthaben entfernt',
        'wallet.erp07_erroneous_debits_removed' => 'Fehlerhafte Guthabenbuchungen entfernt',
        'batch.deleted' => 'Charge gelöscht',
        'supplier.created' => 'Lieferant angelegt',
        'supplier.updated' => 'Lieferant bearbeitet',
        'supplier.deleted' => 'Lieferant gelöscht',
        'user.created' => 'Benutzer angelegt',
        'user.updated' => 'Benutzer bearbeitet',
        'user.deleted' => 'Benutzer gelöscht',
        'document_template.updated' => 'Dokumentvorlage geändert',
        'system.backup_created' => 'Datensicherung erstellt',
        'system.backup_deleted' => 'Datensicherung gelöscht',
        'system.backup_restored' => 'Datensicherung wiederhergestellt',
        'system.backup_settings_updated' => 'Sicherungseinstellungen geändert',
        'system.data_reset' => 'Daten zurückgesetzt',
    ];

    public const ENTITY_LABELS = [
        'Offer' => 'Angebot',
        'Customer' => 'Kunde',
        'Product' => 'Produkt',
        'ProductBatch' => 'Charge',
        'ProductPriceTier' => 'Preisstufe',
        'ManualPriceRule' => 'Manueller Preis',
        'Supplier' => 'Lieferant',
        'User' => 'Benutzer',
        'DocumentTemplate' => 'Dokumentvorlage',
    ];

    /** Lesbare Namen der gespeicherten Angaben für die Detailansicht im Protokoll. */
    private const PROPERTY_LABELS = [
        'offer_number' => 'Angebotsnummer', 'customer' => 'Kunde', 'customer_number' => 'Kundennummer', 'customer_group' => 'Kundengruppe',
        'product_name' => 'Produkt', 'product' => 'Produkt', 'product_code' => 'Code-Nummer', 'batch_number' => 'Charge', 'quantity' => 'Menge',
        'supplier_number' => 'Lieferantennummer', 'company_name' => 'Firma', 'username' => 'Benutzername', 'email' => 'E-Mail', 'role' => 'Rolle',
        'total' => 'Gesamt', 'old_total' => 'Gesamt vorher', 'new_total' => 'Gesamt nachher', 'old_price' => 'Preis vorher', 'new_price' => 'Preis nachher',
        'old_status' => 'Status vorher', 'new_status' => 'Status nachher', 'old_role' => 'Rolle vorher', 'new_role' => 'Rolle nachher',
        'old_active' => 'Aktiv vorher', 'new_active' => 'Aktiv nachher', 'sessions_revoked' => 'Abgemeldete Sitzungen', 'balance_old' => 'Guthaben vorher',
        'balance_new' => 'Guthaben nachher', 'changed_items' => 'Geänderte Positionen', 'tier' => 'Preisstufe', 'rules_count' => 'Anzahl Regeln',
        'template' => 'Vorlage', 'format' => 'Dateiformat', 'filename' => 'Datei', 'size' => 'Größe', 'type' => 'Art', 'mode' => 'Modus', 'source' => 'Quelle',
        'from' => 'Von', 'to' => 'Bis', 'year' => 'Jahr', 'orders' => 'Bestellungen', 'customers' => 'Kunden', 'created' => 'Neu', 'updated' => 'Aktualisiert',
        'deleted' => 'Gelöscht', 'interval' => 'Intervall', 'retention' => 'Aufbewahrung', 'enabled' => 'Aktiv', 'sum' => 'Summe', 'sections' => 'Bereiche',
        'statuses' => 'Status', 'copied_from_group' => 'Übernommen von Gruppe', 'show_logo' => 'Logo anzeigen', 'manual_rebalanced' => 'Manuell angeglichen',
        'product_id' => 'Produkt-ID', 'offer_item_id' => 'Positions-ID', 'note_id' => 'Notiz-ID',
    ];

    /**
     * Aktionsschlüssel, deren deutscher Text zum Suchwort passt.
     *
     * @return list<string>
     */
    public static function actionsMatching(string $search): array
    {
        $needle = mb_strtolower($search);

        return array_keys(array_filter(self::LABELS, fn (string $label) => str_contains(mb_strtolower($label), $needle)));
    }

    /** Alle Angaben eines Eintrags für das Fenster „Protokolleintrag“ (data-pv in erp.js). */
    public function preview(ActivityLog $activity, string $subject): array
    {
        $rows = [
            ['Aktion', $this->action($activity)],
            ['Betrifft', $subject],
            ['Bereich', $activity->entity ? (self::ENTITY_LABELS[$activity->entity] ?? $activity->entity) : 'System'],
            ['Benutzer', $activity->user?->name ?? 'System'],
            ['Zeit', (string) $activity->created_at?->format('d.m.Y, H:i:s')],
            ['IP-Adresse', $activity->ip_address ?: '—'],
        ];

        foreach ((array) ($activity->properties ?? []) as $key => $value) {
            $rows[] = [self::PROPERTY_LABELS[$key] ?? (string) $key, $this->propertyValue((string) $key, $value)];
        }

        return ['t' => 'Protokolleintrag', 'r' => $rows];
    }

    private function propertyValue(string $key, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' || $value === [] => '—',
            is_bool($value) => $value ? 'Ja' : 'Nein',
            is_array($value) => (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            in_array($key, ['old_active', 'new_active'], true) => $value ? 'Ja' : 'Nein',
            in_array($key, ['old_status', 'new_status'], true) => $this->status((string) $value),
            in_array($key, ['role', 'old_role', 'new_role'], true) => User::ROLE_LABELS[$value] ?? (string) $value,
            is_numeric($value) && preg_match('/total|price|balance|sum/', $key) === 1 => Ui::money($value),
            default => (string) $value,
        };
    }

    /**
     * @param  Collection<int, ActivityLog>  $activities
     * @return Collection<int, array{date: string, time: string, user: string, action: string, subject: string, preview: array}>
     */
    public function present(Collection $activities): Collection
    {
        $customers = $this->customers($activities);

        return $activities->map(fn (ActivityLog $activity) => [
            'date' => (string) $activity->created_at?->format('d.m.Y H:i'),
            'time' => (string) $activity->created_at?->format('d.m. H:i'),
            'user' => $activity->user?->name ?? 'System',
            'action' => $this->action($activity),
            'subject' => $subject = $this->subject($activity, $customers),
            'preview' => $this->preview($activity, $subject),
        ])->values();
    }

    public function action(ActivityLog $activity): string
    {
        $properties = (array) ($activity->properties ?? []);

        if ($activity->action === 'offer.status.updated' && isset($properties['new_status'])) {
            return 'Status geändert: '.$this->status((string) ($properties['old_status'] ?? '')).' → '.$this->status((string) $properties['new_status']);
        }

        if ($activity->action === 'system.backup_created') {
            return ($properties['type'] ?? null) === 'automatic' ? 'Automatische Datensicherung erstellt' : 'Datensicherung erstellt';
        }

        return self::LABELS[$activity->action] ?? 'Systemaktion';
    }

    /**
     * @param  Collection<int, Customer>  $customers
     */
    public function subject(ActivityLog $activity, Collection $customers): string
    {
        $properties = (array) ($activity->properties ?? []);
        $text = fn (string $key) => trim((string) (is_scalar($properties[$key] ?? null) ? $properties[$key] : ''));

        if ($text('offer_number') !== '') {
            return 'Angebot '.$text('offer_number').($text('customer') !== '' ? ' · '.$text('customer') : '');
        }

        if ($activity->entity === 'Customer' && $customers->has($activity->entity_id)) {
            $customer = $customers->get($activity->entity_id);

            return 'Kunde '.trim($customer->customer_number.' · '.$customer->company_name, ' ·');
        }

        if ($text('batch_number') !== '') {
            return trim('Charge '.$text('batch_number').($text('product_name') !== '' ? ' · Produkt '.$text('product_name') : ''));
        }

        if ($text('product_name') !== '') {
            return trim('Produkt '.$text('product_name').($text('customer_group') !== '' ? ' · '.$text('customer_group') : ''));
        }

        if ($text('company_name') !== '') {
            return 'Lieferant '.$text('company_name');
        }

        if ($text('username') !== '') {
            return 'Benutzer '.$text('username');
        }

        if ($activity->action === 'customers.excel_import') {
            return sprintf('%d neu, %d aktualisiert', (int) ($properties['created'] ?? 0), (int) ($properties['updated'] ?? 0));
        }

        if (isset($properties['deleted']) && is_numeric($properties['deleted'])) {
            return (int) $properties['deleted'].' Buchungen';
        }

        return self::ENTITY_LABELS[$activity->entity] ?? '—';
    }

    private function status(string $status): string
    {
        return Offer::STATUS_LABELS[$status] ?? ($status === '' ? '—' : 'Unbekannt');
    }

    /**
     * @param  Collection<int, ActivityLog>  $activities
     * @return Collection<int, Customer>
     */
    private function customers(Collection $activities): Collection
    {
        $ids = $activities->where('entity', 'Customer')->pluck('entity_id')->filter()->unique()->values();

        return $ids->isEmpty()
            ? collect()
            : Customer::query()->whereKey($ids)->get(['id', 'customer_number', 'company_name'])->keyBy('id');
    }
}
