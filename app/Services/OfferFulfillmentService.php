<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\ApplicationSetting;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OfferFulfillmentService
{
    public function complete(Offer $offer): void
    {
        DB::transaction(function () use ($offer): void {
            $offer = $this->lockEditableOffer($offer);
            $items = $offer->items()->orderBy('id')->get();
            $inventory = app(InventoryAvailability::class);
            $products = $inventory->lockProducts($items->pluck('product_id'));
            $inventory->assertOffer($items, $products, $offer->id, allowArchived: true);

            foreach ($items as $item) {
                $this->deductProductByFifo(
                    product: $products->get($item->product_id),
                    quantity: (float) $item->quantity,
                    offer: $offer
                );
            }

            $offer->update([
                'status' => Offer::STATUS_COMPLETED,
                'completed_at' => now(),
                'reservation_released_at' => now(),
            ]);

            ActivityLog::record('offer.completed', $offer, [
                'offer_number' => $offer->offer_number,
                'total' => (float) $offer->total,
            ]);
        }, 5);
    }

    public function cancel(Offer $offer, string $status = Offer::STATUS_CANCELLED): void
    {
        if (! in_array($status, [Offer::STATUS_CANCELLED, Offer::STATUS_RESERVATION_EXPIRED], true)) {
            throw new RuntimeException('Ungültiger Stornierungsstatus.');
        }

        DB::transaction(function () use ($offer, $status): void {
            $offer = $this->lockEditableOffer($offer, allowExpired: true);
            app(InventoryAvailability::class)->lockProducts($offer->items()->pluck('product_id'));
            $offer->update([
                'status' => $status,
                'cancelled_at' => now(),
                'reservation_released_at' => now(),
            ]);

            ActivityLog::record(
                $status === Offer::STATUS_CANCELLED ? 'offer.cancelled' : 'offer.reservation_expired',
                $offer,
                ['offer_number' => $offer->offer_number],
            );
        }, 5);
    }

    /** Active status transitions must use the same inventory check as saving. */
    public function changeStatus(Offer $offer, string $status, ?string $source = null): void
    {
        if ($status === Offer::STATUS_COMPLETED) {
            $this->complete($offer);

            return;
        }

        if (in_array($status, [Offer::STATUS_CANCELLED, Offer::STATUS_RESERVATION_EXPIRED], true)) {
            $this->cancel($offer, $status);

            return;
        }

        if (! in_array($status, Offer::RESERVING_STATUSES, true)) {
            throw new RuntimeException('Ungültiger Angebotsstatus.');
        }

        DB::transaction(function () use ($offer, $status, $source): void {
            $offer = $this->lockEditableOffer($offer);
            $oldStatus = $offer->status;
            if ($oldStatus === $status) {
                return;
            }

            $items = $offer->items()->get();
            $inventory = app(InventoryAvailability::class);
            $products = $inventory->lockProducts($items->pluck('product_id'));
            $inventory->assertOffer($items, $products, $offer->id, allowArchived: true);

            $attributes = ['status' => $status];
            if ($status === Offer::STATUS_OFFER) {
                $attributes['reserved_until'] = now()->addHours(ApplicationSetting::reservationHours());
            }
            $offer->update($attributes);
            ActivityLog::record('offer.status.updated', $offer, [
                'offer_number' => $offer->offer_number,
                'old_status' => $oldStatus,
                'new_status' => $status,
            ] + ($source === null ? [] : ['source' => $source]));
        }, 5);
    }

    private function lockEditableOffer(Offer $expected, bool $allowExpired = false): Offer
    {
        $offer = Offer::query()->lockForUpdate()->findOrFail($expected->id);
        if ($offer->status !== $expected->status || $offer->isFinal() || $offer->completed_at !== null
            || (! $allowExpired && $offer->status === Offer::STATUS_OFFER && $offer->reserved_until?->isPast())
            || StockMovement::query()->where('reference_type', Offer::class)
                ->where('reference_id', $offer->id)->where('type', 'out')->exists()) {
            throw new RuntimeException('Das Angebot wurde bereits geändert, ist abgelaufen oder enthält eine Lagerabbuchung. Bitte aktualisieren.');
        }

        return $offer;
    }

    private function deductProductByFifo(Product $product, float $quantity, Offer $offer): void
    {
        $remaining = $quantity;

        $batches = ProductBatch::query()
            ->where('product_id', $product->id)
            ->where('quantity', '>', 0)
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $availableInBatch = (float) $batch->quantity;
            $deduct = min($availableInBatch, $remaining);
            $newQuantity = round($availableInBatch - $deduct, 3);

            if ($newQuantity < 0) {
                throw new RuntimeException('FIFO-Abbuchung würde eine negative Charge erzeugen.');
            }

            $batch->update([
                'quantity' => $newQuantity,
            ]);

            StockMovement::create([
                'product_id' => $product->id,
                'product_batch_id' => $batch->id,
                'user_id' => auth()->id(),
                'type' => 'out',
                'quantity' => -$deduct,
                'reference_type' => Offer::class,
                'reference_id' => $offer->id,
                'note' => 'FIFO-Abbuchung durch Erledigung von ' . $offer->offer_number,
            ]);

            $remaining = round($remaining - $deduct, 3);
        }

        if ($remaining > 0.0001) {
            throw new RuntimeException('FIFO-Abbuchung konnte nicht vollständig abgeschlossen werden.');
        }
    }
}
