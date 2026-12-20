<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * ERP15: Bestand je Einheit statt einer Mischsumme aus Gramm, Liter und Stück.
 * Gramm wird für die Anzeige in Kilogramm umgerechnet; Liter und Stück bleiben
 * separat. Nur Anzeige: gespeicherte Bestände werden nicht gerundet/verändert.
 */
final class StockUnitTotals
{
    public const UNITS = [
        'gram' => ['label' => 'kg', 'divisor' => 1000],
        'liter' => ['label' => 'L', 'divisor' => 1],
        'piece' => ['label' => 'Stück', 'divisor' => 1],
    ];

    /**
     * @param  iterable<array{unit: ?string, total: float, reserved: float, available: float}>  $rows
     * @return list<array{unit: string, label: string, products: int, total: float, reserved: float, available: float}>
     */
    public static function fromRows(iterable $rows): array
    {
        $order = array_keys(self::UNITS);

        return collect($rows)
            ->groupBy(fn (array $row) => (string) ($row['unit'] ?? ''))
            ->map(function (Collection $group, string $unit) {
                $config = self::UNITS[$unit] ?? ['label' => $unit !== '' ? $unit : 'ohne Einheit', 'divisor' => 1];

                return [
                    'unit' => $unit,
                    'label' => $config['label'],
                    'products' => $group->count(),
                    'total' => (float) $group->sum('total') / $config['divisor'],
                    'reserved' => (float) $group->sum('reserved') / $config['divisor'],
                    'available' => (float) $group->sum('available') / $config['divisor'],
                ];
            })
            ->sortBy(function (array $total) use ($order) {
                $position = array_search($total['unit'], $order, true);

                return [$position === false ? 99 : $position, $total['label']];
            })
            ->values()
            ->all();
    }

    /**
     * Produkte mit gebündelt geladenem Bestand (Product::preloadStock) –
     * gleiche Berechnung wie „Verfügbare Menge“ in Produkt- und Kategorielisten.
     *
     * @param  iterable<Product>  $products
     */
    public static function fromProducts(iterable $products): array
    {
        return self::fromRows(collect($products)->map(fn (Product $product) => [
            'unit' => $product->unit,
            'total' => (float) $product->total_stock,
            'reserved' => (float) $product->reserved_stock,
            'available' => (float) $product->available_stock,
        ]));
    }

    /**
     * Bestand je Einheit für mehrere Kategorien (nur aktive Produkte, wie die
     * Produktanzahl der Kategorieliste). Wenige gruppierte Abfragen.
     *
     * @param  iterable<int>  $categoryIds
     * @return array<int, list<array>>  Kategorie-ID => Einheitensummen
     */
    public static function forCategories(iterable $categoryIds): array
    {
        $ids = collect($categoryIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $products = Product::query()
            ->active()
            ->whereHas('categories', fn ($query) => $query->whereIn('product_categories.id', $ids))
            ->with(['categories' => fn ($query) => $query->whereIn('product_categories.id', $ids)->select('product_categories.id')])
            ->get(['products.id', 'products.unit']);
        Product::preloadStock($products);

        $byCategory = [];
        foreach ($products as $product) {
            foreach ($product->categories as $category) {
                $byCategory[$category->id][] = $product;
            }
        }

        return collect($byCategory)->map(fn (array $products) => self::fromProducts($products))->all();
    }

    /** z. B. „1.750,5 kg + 500 L + 200 Stück“; ohne Bestand „0“. */
    public static function line(array $units, string $key): string
    {
        $line = collect($units)
            ->map(fn (array $unit) => GermanNumber::quantity($unit[$key]).' '.$unit['label'])
            ->implode(' + ');

        return $line !== '' ? $line : '0';
    }
}
