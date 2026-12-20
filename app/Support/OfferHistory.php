<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Offer;

/**
 * Angebotsverlauf: alle Änderungen eines Angebots aus dem Aktivitätsprotokoll –
 * Erstellung, Bearbeitung, Preisumstellung, Statuswechsel sowie Übergaben
 * zwischen Verkauf und Lager – mit Benutzer, Datum und Uhrzeit.
 *
 * Reine Anzeige: Es werden keine Benachrichtigungen oder Nachrichten erzeugt.
 * PDF-Erzeugungen und interne Notizen sind keine Änderungen und erscheinen
 * hier nicht (Notizen haben einen eigenen Bereich).
 *
 * Ohne $withPrices (Lageransicht) werden keine Beträge ausgegeben.
 */
final class OfferHistory
{
    public const ACTIONS = [
        'offer.created',
        'offer.updated',
        'offer.repriced_current_prices',
        'offer.status.updated',
        'offer.completed',
        'offer.cancelled',
        'offer.reservation_expired',
    ];

    private const FIELD_LABELS = [
        'customer' => 'Kunde',
        'vat_rate' => 'MwSt.',
        'template_type' => 'Vorlage',
        'shipping_method' => 'Versandart',
        'shipping_price_gross' => 'Versandkosten',
        'carton_count' => 'Anzahl Kartons',
        'hellocash_invoice_number' => 'HelloCash-Rechnungsnummer',
        'notes' => 'Hinweis',
    ];

    private const PRICE_FIELDS = ['shipping_price_gross'];

    /**
     * @return list<array{time: \Illuminate\Support\Carbon, user: string, role: ?string, icon: string, tone: string, title: string, details: list<string>}>
     */
    public static function for(Offer $offer, bool $withPrices): array
    {
        return ActivityLog::query()
            ->with('user:id,name,role')
            ->where('entity', 'Offer')
            ->where('entity_id', $offer->getKey())
            ->whereIn('action', self::ACTIONS)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(fn (ActivityLog $log) => self::entry($log, $withPrices))
            ->all();
    }

    private static function entry(ActivityLog $log, bool $withPrices): array
    {
        $p = is_array($log->properties) ? $log->properties : [];
        $details = [];
        $icon = 'bi-pencil-square';
        $tone = 'neutral';

        switch ($log->action) {
            case 'offer.created':
                $title = 'Angebot erstellt';
                $icon = 'bi-file-earmark-plus';
                if ($withPrices && isset($p['total'])) {
                    $details[] = 'Warensumme: '.self::money($p['total']);
                }
                break;

            case 'offer.updated':
                $title = 'Angebot bearbeitet';
                $details = self::editDetails($p, $withPrices);
                break;

            case 'offer.repriced_current_prices':
                $title = 'Preise auf heutige Preise umgestellt';
                $icon = 'bi-currency-euro';
                if ($withPrices && isset($p['old_total'], $p['new_total'])) {
                    $details[] = 'Warensumme: '.self::money($p['old_total']).' → '.self::money($p['new_total']);
                }
                break;

            case 'offer.status.updated':
                $old = (string) ($p['old_status'] ?? '');
                $new = (string) ($p['new_status'] ?? '');
                [$title, $icon, $tone] = self::transition($old, $new);
                $details[] = 'Status: '.self::status($old).' → '.self::status($new);
                break;

            case 'offer.completed':
                $title = 'Erledigt – Ware ausgebucht';
                $icon = 'bi-check2-circle';
                $tone = 'success';
                break;

            case 'offer.cancelled':
                $title = 'Storniert – Reservierung freigegeben';
                $icon = 'bi-x-circle';
                $tone = 'danger';
                break;

            default: // offer.reservation_expired
                $title = 'Reservierung abgelaufen';
                $icon = 'bi-hourglass-bottom';
                $tone = 'danger';
                break;
        }

        return [
            'time' => $log->created_at,
            'user' => $log->user?->name ?? ($log->user_id === null ? 'System (automatisch)' : 'Gelöschter Benutzer'),
            'role' => $log->user?->roleLabel(),
            'icon' => $icon,
            'tone' => $tone,
            'title' => $title,
            'details' => $details,
        ];
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function transition(string $old, string $new): array
    {
        $warehouse = [Offer::STATUS_IN_PROGRESS, Offer::STATUS_READY];

        if ($old === Offer::STATUS_OFFER && in_array($new, $warehouse, true)) {
            return ['Vom Verkauf an das Lager übergeben', 'bi-box-arrow-right', 'warehouse'];
        }

        if (in_array($old, $warehouse, true) && $new === Offer::STATUS_OFFER) {
            return ['Vom Lager an den Verkauf zurückgegeben', 'bi-arrow-return-left', 'sales'];
        }

        return ['Status geändert', 'bi-arrow-repeat', 'neutral'];
    }

    /** @return list<string> */
    private static function editDetails(array $p, bool $withPrices): array
    {
        $details = [];

        foreach ((array) ($p['changes'] ?? []) as $field => $change) {
            if (! isset(self::FIELD_LABELS[$field])) {
                continue;
            }
            $label = self::FIELD_LABELS[$field];
            if ($field === 'notes') {
                $details[] = $label.' geändert';
                continue;
            }
            if (in_array($field, self::PRICE_FIELDS, true) && ! $withPrices) {
                $details[] = $label.' geändert';
                continue;
            }
            $details[] = $label.': '.self::value($field, $change['old'] ?? null).' → '.self::value($field, $change['new'] ?? null);
        }

        $items = (array) ($p['items'] ?? []);
        foreach ((array) ($items['added'] ?? []) as $item) {
            $details[] = 'Position hinzugefügt: '.($item['product'] ?? '—').' ('.GermanNumber::quantity($item['quantity'] ?? 0).')';
        }
        foreach ((array) ($items['removed'] ?? []) as $item) {
            $details[] = 'Position entfernt: '.($item['product'] ?? '—');
        }
        foreach ((array) ($items['changed'] ?? []) as $item) {
            $details[] = 'Menge '.($item['product'] ?? '—').': '.GermanNumber::quantity($item['old'] ?? 0).' → '.GermanNumber::quantity($item['new'] ?? 0);
        }

        if ($withPrices && isset($p['total'])) {
            $details[] = isset($p['old_total']) && round((float) $p['old_total'], 2) !== round((float) $p['total'], 2)
                ? 'Warensumme: '.self::money($p['old_total']).' → '.self::money($p['total'])
                : 'Warensumme: '.self::money($p['total']);
        }

        return $details;
    }

    private static function value(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($field) {
            'vat_rate' => (int) $value > 0 ? (int) $value.' %' : 'ohne',
            'template_type' => match ($value) {
                'with_company' => 'Mit Firmendaten & Logo',
                'without_company' => 'Ohne Firmendaten & Logo',
                default => (string) $value,
            },
            'shipping_price_gross' => self::money($value),
            'carton_count' => (string) (int) $value,
            default => (string) $value,
        };
    }

    private static function status(string $status): string
    {
        return Offer::STATUS_LABELS[$status] ?? ($status === '' ? '—' : $status);
    }

    private static function money(mixed $value): string
    {
        return GermanNumber::format((float) $value).' €';
    }
}
