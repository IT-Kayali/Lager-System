<?php

namespace App\Support;

use App\Models\BranchWithdrawal;
use App\Models\Offer;
use App\Models\Product;

/** Texte und Farben der Oberfläche an einer Stelle: gleicher Status, gleiche Farbe auf jeder Seite. */
final class Ui
{
    public const OFFER_TONES = [
        Offer::STATUS_OFFER => 'vio',
        Offer::STATUS_IN_PROGRESS => 'info',
        Offer::STATUS_READY => 'warn',
        Offer::STATUS_COMPLETED => 'ok',
        Offer::STATUS_CANCELLED => 'bad',
        Offer::STATUS_RESERVATION_EXPIRED => 'mute',
    ];

    public const BRANCH_TONES = [
        BranchWithdrawal::STATUS_OPEN => 'vio',
        BranchWithdrawal::STATUS_IN_PROGRESS => 'info',
        BranchWithdrawal::STATUS_ISSUED => 'ok',
        BranchWithdrawal::STATUS_CANCELLED => 'bad',
    ];

    public const STOCK_TONES = ['ok' => 'ok', 'low' => 'warn', 'critical' => 'bad'];

    public const STOCK_LABELS = ['ok' => 'OK', 'low' => 'Niedrig', 'critical' => 'Kritisch'];

    public static function offerTone(?string $status): string
    {
        return self::OFFER_TONES[$status] ?? 'mute';
    }

    /** Kurzform für Listen; der volle Text bleibt Offer::STATUS_LABELS. */
    public static function offerLabel(?string $status): string
    {
        return $status === Offer::STATUS_RESERVATION_EXPIRED
            ? 'Abgelaufen'
            : (Offer::STATUS_LABELS[$status] ?? (string) $status);
    }

    public static function branchTone(?string $status): string
    {
        return self::BRANCH_TONES[$status] ?? 'mute';
    }

    public static function branchLabel(?string $status): string
    {
        return BranchWithdrawal::statusLabels()[$status] ?? (string) $status;
    }

    public static function unit(?string $unit): string
    {
        return ['gram' => 'g', 'liter' => 'L', 'piece' => 'Stk.'][$unit] ?? (string) $unit;
    }

    public static function quantity(mixed $value, ?string $unit = null): string
    {
        return trim(GermanNumber::quantity($value).' '.self::unit($unit));
    }

    public static function money(mixed $value): string
    {
        return GermanNumber::format($value).' €';
    }

    /** Produktseite passend zur Rolle; null, wenn das Produkt fehlt. */
    public static function productUrl(?Product $product): ?string
    {
        return $product ? route(auth()->user()?->isSales() ? 'sales.products.show' : 'products.show', $product) : null;
    }

    /** Anschrift aus Zusatz, Straße, Ort und Land, je Teil eine Zeile. */
    public static function address(object $record, string $prefix = ''): string
    {
        return collect([
            trim((string) ($record->{$prefix.'address_addition'} ?? '')),
            trim(($record->{$prefix.'street'} ?? '').' '.($record->{$prefix.'house_number'} ?? '')),
            trim(($record->{$prefix.'postal_code'} ?? '').' '.($record->{$prefix.'city'} ?? '')),
            trim((string) ($record->{$prefix.'country'} ?? '')),
        ])->filter()->implode("\n");
    }

    /** Angezeigte Code-Nummer: eigene Nummer, sonst der Produktcode. */
    public static function productCode(?Product $product): string
    {
        return (string) ($product?->serial_number ?: $product?->product_code);
    }

    /**
     * Breiten des Bestandsbalkens in Prozent: verfügbar, reserviert, Mindestbestand.
     *
     * @return array{available: float, reserved: float, minimum: float}
     */
    public static function stockBar(Product $product): array
    {
        $total = max(0, (float) $product->total_stock);
        $minimum = max(0, (float) $product->minimum_stock);
        $scale = max($total, $minimum * 1.6, 0.001);

        $percent = fn (float $value): float => round(min(100, max(0, $value) / $scale * 100), 2);

        return [
            'available' => $percent((float) $product->available_stock),
            'reserved' => $percent(min($total, (float) $product->reserved_stock)),
            'minimum' => $percent($minimum),
        ];
    }

    /** Suchtext und Zahl für Telefonnummern ohne Leerzeichen, mit 0 oder +49. */
    public static function phoneNeedles(string $search): array
    {
        $digits = preg_replace('/\D+/', '', $search);

        if (strlen($digits) < 4 || preg_match('/^[\d\s()+\/.-]+$/', trim($search)) !== 1) {
            return [];
        }

        $local = preg_replace('/^(00|\+)?49/', '', ltrim(preg_replace('/[^\d+]+/', '', $search)));

        return array_values(array_unique(array_filter([$digits, ltrim($local, '0+')], fn (string $part) => strlen($part) >= 4)));
    }
}
