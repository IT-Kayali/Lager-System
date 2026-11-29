<?php

namespace App\Services;

use App\Models\BranchWithdrawal;
use App\Models\Offer;
use App\Models\Product;
use App\Support\GermanNumber;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryAvailability
{
    /** Inventory quantities use the same three decimal places as the database. */
    public static function units(mixed $quantity): int
    {
        return (int) round((float) $quantity * 1000);
    }

    /**
     * All reservation writers acquire the product locks in ID order.
     * Call inside the same transaction that writes the reservation or deduction.
     */
    public function lockProducts(iterable $ids): Collection
    {
        return Product::query()->whereIn('id', collect($ids)->map(fn ($id) => (int) $id)->unique()->values())
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * Bulk read for the editor; current locking reads for write validation.
     * The latter also work under MySQL REPEATABLE READ if an earlier read
     * has already established a transaction snapshot.
     *
     * @return array<int, array{total:int, reserved:int, minimum:int, available:int, max:int, unit:string}>
     */
    public function snapshot(Collection $products, ?int $excludeOffer = null, ?int $excludeBranch = null, bool $lock = false): array
    {
        $ids = $products->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $batches = DB::table('product_batches')->whereIn('product_id', $ids);
        $offers = DB::table('offer_items')
            ->join('offers', 'offers.id', '=', 'offer_items.offer_id')
            ->whereIn('offer_items.product_id', $ids)
            ->whereIn('offers.status', Offer::RESERVING_STATUSES)
            ->where(function ($query) {
                $query->whereNotIn('offers.status', Offer::EXPIRING_RESERVATION_STATUSES)
                    ->orWhereNull('offers.reserved_until')
                    ->orWhere('offers.reserved_until', '>=', now());
            })
            ->when($excludeOffer !== null, fn ($query) => $query->where('offers.id', '!=', $excludeOffer));

        $branches = DB::table('branch_withdrawal_items')
            ->join('branch_withdrawals', 'branch_withdrawals.id', '=', 'branch_withdrawal_items.branch_withdrawal_id')
            ->whereIn('branch_withdrawal_items.product_id', $ids)
            ->whereIn('branch_withdrawals.status', BranchWithdrawal::RESERVING_STATUSES)
            ->when($excludeBranch !== null, fn ($query) => $query->where('branch_withdrawals.id', '!=', $excludeBranch));

        $total = $this->amounts($batches, 'product_batches', $lock);
        $offerReserved = $this->amounts($offers, 'offer_items', $lock);
        $branchReserved = $this->amounts($branches, 'branch_withdrawal_items', $lock);

        $result = [];
        foreach ($products as $product) {
            $id = $product->id;
            $physical = $total[$id] ?? 0;
            $reserved = ($offerReserved[$id] ?? 0) + ($branchReserved[$id] ?? 0);
            $minimum = max(0, self::units($product->minimum_stock));
            $result[$id] = [
                'total' => $physical,
                'reserved' => $reserved,
                'minimum' => $minimum,
                'available' => max(0, $physical - $reserved),
                'max' => max(0, $physical - $reserved - $minimum),
                'unit' => $product->unitLabel('de'),
            ];
        }

        return $result;
    }

    private function amounts(Builder $query, string $table, bool $lock): array
    {
        if (! $lock) {
            return $query->select($table . '.product_id')
                ->selectRaw('SUM(' . $table . '.quantity) AS amount')
                ->groupBy($table . '.product_id')->pluck('amount', 'product_id')
                ->map(fn ($amount) => self::units($amount))->all();
        }

        $amounts = [];
        // Aggregated locking SELECTs are not portable. Lock the actual rows.
        foreach ($query->select($table . '.product_id', $table . '.quantity')
            ->orderBy($table . '.product_id')->orderBy($table . '.id')
            ->lockForUpdate()->get() as $row) {
            $amounts[$row->product_id] = ($amounts[$row->product_id] ?? 0) + self::units($row->quantity);
        }

        return $amounts;
    }

    public function assertOffer(Collection $items, Collection $products, ?int $excludeOffer = null, bool $allowArchived = false): void
    {
        $requested = $items->groupBy('product_id')->map(
            fn (Collection $rows) => $rows->sum(fn ($row) => self::units(data_get($row, 'quantity')))
        );
        $stock = $this->snapshot($products, excludeOffer: $excludeOffer, lock: true);

        foreach ($requested as $id => $quantity) {
            $product = $products->get((int) $id);
            if (! $product || (! $allowArchived && $product->archived_at !== null)) {
                throw ValidationException::withMessages(['items' => 'Ein Produkt ist nicht mehr verfügbar. Bitte Produktauswahl aktualisieren.']);
            }

            $limit = $stock[$id]['max'];
            if ($quantity <= 0 || $quantity > $limit) {
                throw ValidationException::withMessages([
                    'items' => 'Nicht genügend verkaufbarer Bestand für „' . $product->name . '“. Maximal verkaufbar: '
                        . GermanNumber::format($limit / 1000, 3) . ' ' . $product->unitLabel('de')
                        . ' (Mindestbestand und andere Reservierungen berücksichtigt).',
                ]);
            }
        }
    }
}
