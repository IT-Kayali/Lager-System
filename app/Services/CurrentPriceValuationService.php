<?php

namespace App\Services;

use App\Models\ManualPriceRule;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPriceTier;
use Illuminate\Support\Facades\Schema;

/**
 * Bewertet gespeicherte Angebotspositionen rein lesend mit den heute gültigen
 * Verkaufspreisen (ERP07). Die Regeln entsprechen OfferController::resolvePrice():
 * manuelle Mengenpreise bei Kategorien ohne Preisstaffel, sonst Preisstaffeln,
 * jeweils für die aktuelle Kundengruppe des Kunden und nur mit Preis > 0.
 *
 * Es werden keine Daten gespeichert. Vereinbarte Angebots-, Rechnungs- und
 * Guthabenbeträge bleiben unverändert.
 */
class CurrentPriceValuationService
{
    /** @var array<int, Product|null> */
    private array $products = [];

    /** @var array<int, bool> */
    private array $usesTiers = [];

    /** @var array<string, array{key: string, label: string, price: float}|null> */
    private array $priceCache = [];

    private ?bool $tierColumnExists = null;

    /**
     * Ermittelt den heutigen Stückpreis oder null, wenn kein gültiger Preis existiert.
     */
    public function unitPrice(?int $productId, ?int $customerGroupId, float $quantity): ?float
    {
        return $this->pricing($productId, $customerGroupId, $quantity)['price'] ?? null;
    }

    /**
     * Heutige Preisregel wie OfferController::resolvePrice():
     * ['key' => ..., 'label' => ..., 'price' => float] oder null.
     *
     * @return array{key: string, label: string, price: float}|null
     */
    public function pricing(?int $productId, ?int $customerGroupId, float $quantity): ?array
    {
        if (! $productId || ! $customerGroupId || $quantity <= 0) {
            return null;
        }

        $key = $productId . '|' . $customerGroupId . '|' . $quantity;
        if (array_key_exists($key, $this->priceCache)) {
            return $this->priceCache[$key];
        }

        $this->preloadProducts([$productId]);
        $product = $this->products[$productId] ?? null;

        if (! $product) {
            return $this->priceCache[$key] = null;
        }

        $usesTiers = $this->usesTiers[$productId] ??= $this->usesPriceTiers($product);
        $pricing = null;

        if (! $usesTiers) {
            $rule = $product->manualPriceRules
                ->filter(fn (ManualPriceRule $rule) => (int) $rule->customer_group_id === $customerGroupId
                    && (float) $rule->min_quantity <= $quantity
                    && ($rule->max_quantity === null || (float) $rule->max_quantity >= $quantity))
                ->sortByDesc(fn (ManualPriceRule $rule) => (float) $rule->min_quantity)
                ->first();

            if ($rule && $rule->price !== null && (float) $rule->price > 0) {
                $pricing = [
                    'key' => 'manual:' . $rule->id,
                    'label' => $rule->rangeLabel($product->unitLabel('de')),
                    'price' => (float) $rule->price,
                ];
            }
        } else {
            $tier = $product->priceTiers
                ->filter(fn (ProductPriceTier $tier) => (int) $tier->customer_group_id === $customerGroupId
                    && (float) $tier->min_grams <= $quantity
                    && ($tier->max_grams === null || (float) $tier->max_grams >= $quantity))
                ->sortByDesc(fn (ProductPriceTier $tier) => (float) $tier->min_grams)
                ->first();

            if ($tier && $tier->price !== null && (float) $tier->price > 0) {
                $pricing = [
                    'key' => (string) $tier->tier_key,
                    'label' => (string) $tier->tier_label,
                    'price' => (float) $tier->price,
                ];
            }
        }

        return $this->priceCache[$key] = $pricing;
    }

    /**
     * Heutiger Positionsbetrag (gerundet auf Cent) oder null ohne gültigen Preis.
     */
    public function lineTotal(?int $productId, ?int $customerGroupId, float $quantity): ?float
    {
        $price = $this->unitPrice($productId, $customerGroupId, $quantity);

        return $price === null ? null : round($quantity * $price, 2);
    }

    /**
     * Entspricht Product::usesPriceTiers(), prüft die Schemaspalte aber nur einmal
     * statt einmal pro Produkt.
     */
    private function usesPriceTiers(Product $product): bool
    {
        $this->tierColumnExists ??= Schema::hasColumn('product_categories', 'price_tiers_enabled');

        if (! $this->tierColumnExists || $product->categories->isEmpty()) {
            return true;
        }

        return $product->categories->contains(fn (ProductCategory $category) => $category->price_tiers_enabled);
    }

    /**
     * @param  array<int, int|string>  $productIds
     */
    public function preloadProducts(array $productIds): void
    {
        $missing = collect($productIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0 && ! array_key_exists($id, $this->products))
            ->unique()
            ->values();

        if ($missing->isEmpty()) {
            return;
        }

        $loaded = Product::query()
            ->with(['categories', 'priceTiers', 'manualPriceRules'])
            ->whereIn('id', $missing)
            ->get()
            ->keyBy('id');

        foreach ($missing as $id) {
            $this->products[$id] = $loaded->get($id);
        }
    }
}
