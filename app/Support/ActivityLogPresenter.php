<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Offer;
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

    /**
     * @param  Collection<int, ActivityLog>  $activities
     * @return Collection<int, array{date: string, time: string, user: string, action: string, subject: string}>
     */
    public function present(Collection $activities): Collection
    {
        $customers = $this->customers($activities);

        return $activities->map(fn (ActivityLog $activity) => [
            'date' => (string) $activity->created_at?->format('d.m.Y H:i'),
            'time' => (string) $activity->created_at?->format('d.m. H:i'),
            'user' => $activity->user?->name ?? 'System',
            'action' => $this->action($activity),
            'subject' => $this->subject($activity, $customers),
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
