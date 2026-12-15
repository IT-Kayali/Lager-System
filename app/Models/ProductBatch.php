<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBatch extends Model
{
    protected $fillable = [
        'product_id',
        'batch_number',
        'quantity',
        'expires_at',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'expires_at' => 'date',
            'received_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ProductBatch $batch): void {
            if (! $batch->batch_number) {
                $batch->batch_number = self::generateBatchNumber();
            }
        });
    }

    /**
     * ERP 03: Automatische Chargennummer mit maximal 10 Zeichen und Praefix "OW".
     * Format: OW + JJMMTT + laufende Tagesnummer (01-99), z. B. OW26121501.
     * Bestehende Chargennummern bleiben unveraendert.
     */
    public static function generateBatchNumber(): string
    {
        $prefix = 'OW' . now()->format('ymd');

        $used = self::query()
            ->where('batch_number', 'like', $prefix . '__')
            ->pluck('batch_number')
            ->filter(fn (string $number) => preg_match('/^' . $prefix . '\d{2}$/', $number) === 1)
            ->map(fn (string $number) => (int) substr($number, -2));

        $next = ($used->max() ?? 0) + 1;

        while ($next <= 99) {
            $candidate = $prefix . str_pad((string) $next, 2, '0', STR_PAD_LEFT);

            if (! self::query()->where('batch_number', $candidate)->exists()) {
                return $candidate;
            }

            $next++;
        }

        // Mehr als 99 automatische Chargen an einem Tag: zufaellige 8 Ziffern.
        do {
            $candidate = 'OW' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (self::query()->where('batch_number', $candidate)->exists());

        return $candidate;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
