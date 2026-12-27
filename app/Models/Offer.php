<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    public const STATUS_OFFER = 'offer';
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_PROCESSING = 'in_progress';
    public const STATUS_READY = 'ready';
    public const STATUS_READY_FOR_PICKUP = 'ready';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_RESERVATION_EXPIRED = 'reservation_expired';

    public const STATUSES = [self::STATUS_OFFER, self::STATUS_IN_PROGRESS, self::STATUS_READY, self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_RESERVATION_EXPIRED];
    public const EXPIRING_RESERVATION_STATUSES = [self::STATUS_OFFER];
    public const RESERVING_STATUSES = [self::STATUS_OFFER, self::STATUS_IN_PROGRESS, self::STATUS_READY];
    public const STATUS_LABELS = [self::STATUS_OFFER => 'Angebot', self::STATUS_IN_PROGRESS => 'In Bearbeitung', self::STATUS_READY => 'Abholbereit', self::STATUS_COMPLETED => 'Erledigt', self::STATUS_CANCELLED => 'Storniert', self::STATUS_RESERVATION_EXPIRED => 'Reservierung abgelaufen'];

    protected $fillable = ['vat_rate', 'shipping_price_gross', 'shipping_method', 'carton_count', 'offer_number', 'customer_id', 'user_id', 'status', 'template_type', 'document_type', 'subtotal', 'total', 'reserved_until', 'completed_at', 'cancelled_at', 'reservation_released_at', 'notes', 'hellocash_invoice_number', 'content_updated_at'];

    protected function casts(): array
    {
        return ['vat_rate' => 'integer', 'shipping_price_gross' => 'decimal:2', 'carton_count' => 'integer', 'subtotal' => 'decimal:2', 'total' => 'decimal:2', 'reserved_until' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'reservation_released_at' => 'datetime', 'status_changed_at' => 'datetime', 'in_progress_at' => 'datetime', 'content_updated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Offer $offer): void {
            if (! $offer->exists) {
                $offer->status_changed_at = $offer->created_at
                    ?? $offer->freshTimestamp();
            } elseif ($offer->isDirty('status')) {
                $offer->status_changed_at = $offer->freshTimestamp();
            }

            // ERP A/C: Übergabedatum an das Lager (= festes Lieferscheindatum)
            // bei der Übergabe aus dem Verkauf setzen; ein Zurücksetzen
            // innerhalb des Lagers (z. B. Abholbereit → In Bearbeitung)
            // ändert es nicht. Rückgabe an den Verkauf leert es wieder.
            if (! $offer->exists || $offer->isDirty('status')) {
                if ($offer->status === self::STATUS_IN_PROGRESS && $offer->in_progress_at === null) {
                    $offer->in_progress_at = $offer->freshTimestamp();
                } elseif ($offer->status === self::STATUS_OFFER) {
                    $offer->in_progress_at = null;
                }
            }
        });

        static::creating(function (Offer $offer): void {
            if (! $offer->offer_number) {
                $offer->offer_number = static::nextOfferNumber();
            }
        });
    }

    /**
     * ERP C: Festes Datum des Lagerlieferscheins – Beginn der Bearbeitung im
     * Lager (Übergabe „In Bearbeitung“); ohne Übergabe das Erstellungsdatum.
     * Seit dem Angebotsverlauf (20.12.2026) drucken die PDFs documentDate();
     * diese Methode liefert weiterhin das Übergabedatum an das Lager.
     */
    public function deliveryNoteDate(): \Carbon\CarbonInterface
    {
        return ($this->in_progress_at ?? $this->created_at ?? $this->freshTimestamp())->copy();
    }

    /**
     * Dokumentdatum aller Angebots-PDFs (Angebot, Rechnung, Lager- und
     * Kundenlieferschein): letzte inhaltliche Bearbeitung, sonst das
     * Erstellungsdatum. Statuswechsel und Übergaben ändern es nicht.
     */
    public function documentDate(): \Carbon\CarbonInterface
    {
        return ($this->content_updated_at ?? $this->created_at ?? $this->freshTimestamp())->copy();
    }

    /**
     * Angebotsnummer ohne Buchstaben-Präfix (z. B. „AL00111“ → „00111“) für die
     * PDF-Vorlage ohne Logo. Die gespeicherte Nummer bleibt unverändert; ohne
     * Ziffernteil wird die vollständige Nummer ausgegeben.
     */
    public function offerNumberWithoutPrefix(): string
    {
        $number = (string) $this->offer_number;
        $digits = preg_replace('/^[^0-9]+/', '', $number);

        return $digits === '' || $digits === null ? $number : $digits;
    }

    public function scopeLatestStatusChange(
        \Illuminate\Database\Eloquent\Builder $query
    ): \Illuminate\Database\Eloquent\Builder {
        return $query
            ->orderByDesc('status_changed_at')
            ->orderByDesc('id');
    }

    public function documentAmounts(): array
    {
        $rate = (int) ($this->vat_rate ?? 0);

        $goodsCents = (int) round(
            (float) $this->total * 100
        );

        $shippingCents = $this->shipping_method === 'Lieferung'
            ? (int) round((float) ($this->shipping_price_gross ?? 0) * 100)
            : 0;

        $shippingNetCents = (int) round(
            $shippingCents * 100 / (100 + $rate)
        );

        $goodsTaxCents = (int) round(
            $goodsCents * $rate / 100
        );

        $shippingTaxCents = $shippingCents - $shippingNetCents;

        return [
            'rate' => $rate,
            'goods_net' => $goodsCents / 100,
            'shipping_gross' => $shippingCents / 100,
            'shipping_net' => $shippingNetCents / 100,
            'goods_vat' => $goodsTaxCents / 100,
            'shipping_vat' => $shippingTaxCents / 100,
            'net' => ($goodsCents + $shippingNetCents) / 100,
            'vat' => ($goodsTaxCents + $shippingTaxCents) / 100,
            'total' => ($goodsCents + $goodsTaxCents + $shippingCents) / 100,
        ];
    }

    public static function nextOfferNumber(): string
    {
        $parts = ApplicationSetting::offerNumberParts();
        $prefix = $parts['prefix'];
        $start = $parts['number'];
        $digits = $parts['digits'];
        $pattern = '/^' . preg_quote($prefix, '/') . '(\d+)$/i';

        $highestExisting = static::query()
            ->pluck('offer_number')
            ->map(function ($number) use ($pattern) {
                return preg_match($pattern, (string) $number, $matches) === 1
                    ? (int) $matches[1]
                    : null;
            })
            ->filter(fn ($number) => $number !== null)
            ->max();

        $next = $highestExisting === null ? $start : max($start, $highestExisting + 1);

        return $prefix . str_pad((string) $next, $digits, '0', STR_PAD_LEFT);
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function items(): HasMany { return $this->hasMany(OfferItem::class); }
    public function internalNotes(): HasMany { return $this->hasMany(OfferInternalNote::class)->latest(); }
    public function isReservationActive(): bool { return in_array($this->status, self::RESERVING_STATUSES, true); }
    /** Verwaltung bis zum Abschluss, Verkauf nur vor der Übergabe an das Lager (wie OfferController). */
    public function isEditableBy(?User $user): bool
    {
        return match (true) {
            $user === null => false,
            $user->isManager() => ! $this->isFinal(),
            $user->isSales() => $this->status === self::STATUS_OFFER,
            default => false,
        };
    }

    public function isFinal(): bool { return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_RESERVATION_EXPIRED], true); }
    public function isCompleted(): bool { return $this->status === self::STATUS_COMPLETED; }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_OFFER => 'Angebot', self::STATUS_IN_PROGRESS => 'In Bearbeitung', self::STATUS_READY => 'Abholbereit', self::STATUS_COMPLETED => 'Erledigt', self::STATUS_CANCELLED => 'Storniert', self::STATUS_RESERVATION_EXPIRED => 'Reservierung abgelaufen', default => $this->status,
        };
    }

    public function templateLabel(): string
    {
        return match ($this->template_type) {
            'with_company' => 'Mit Firmendaten & Logo', 'without_company' => 'Ohne Firmendaten & Logo', default => $this->template_type,
        };
    }
}
