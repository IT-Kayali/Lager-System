<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CustomerWalletTransaction;
use App\Models\Offer;
use App\Models\OfferItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ERP07: Überträgt die heute gültigen Verkaufspreise auf abgeschlossene
 * (finale) Bestellungen. Standardmäßig nur Vorschau; Änderungen erfolgen
 * ausschließlich über apply() je Bestellung in einer Transaktion.
 *
 * - Nur Bestellungen mit finalem Status (erledigt, storniert, Reservierung abgelaufen).
 *   Offene Bestellungen bleiben unberührt, damit spätere automatische
 *   Guthabenbuchungen nicht mit geänderten Beträgen entstehen.
 * - Positionen ohne heute gültigen Preis bleiben unverändert.
 * - Kundenguthaben-Buchungen werden NICHT verändert und auch nicht neu erzeugt
 *   (Speichern ohne Model-Events, siehe ERP12).
 * - Lagerbewegungen, Mengen, Chargen und Produktnamen bleiben unverändert.
 */
class OfferRepricingService
{
    public const STATUSES = [
        Offer::STATUS_COMPLETED,
        Offer::STATUS_CANCELLED,
        Offer::STATUS_RESERVATION_EXPIRED,
    ];

    public function __construct(
        private readonly CurrentPriceValuationService $valuation,
    ) {
    }

    /**
     * @param  array{until?: ?string, offers?: array<int, string>}  $options
     * @return Collection<int, array<string, mixed>>
     */
    public function plan(array $options = []): Collection
    {
        $query = Offer::query()
            ->whereIn('status', self::STATUSES)
            ->with(['customer:id,customer_number,company_name,customer_group_id', 'items'])
            ->orderBy('id');

        if (! empty($options['until'])) {
            $query->where('created_at', '<=', Carbon::parse($options['until'])->endOfDay());
        }

        if (! empty($options['offers'])) {
            $query->whereIn('offer_number', $options['offers']);
        }

        $offers = $query->get();

        $this->valuation->preloadProducts(
            $offers->flatMap(fn (Offer $offer) => $offer->items->pluck('product_id'))->filter()->unique()->values()->all()
        );

        $wallet = CustomerWalletTransaction::query()
            ->whereIn('offer_id', $offers->pluck('id'))
            ->whereIn('type', [
                CustomerWalletTransaction::TYPE_OFFER_DEBIT,
                CustomerWalletTransaction::TYPE_OFFER_PAYMENT_CREDIT,
                CustomerWalletTransaction::TYPE_OFFER_CANCEL_ADJUSTMENT,
            ])
            ->get(['offer_id', 'type', 'amount'])
            ->groupBy('offer_id');

        return $offers
            ->map(fn (Offer $offer) => $this->planOffer($offer, $wallet->get($offer->id, collect())))
            ->filter(fn (array $plan) => $plan['changed_items'] > 0 || $plan['missing_items'] > 0)
            ->values();
    }

    /**
     * Wendet die heutigen Preise auf genau eine Bestellung an.
     * Der Plan wird innerhalb der Transaktion mit gesperrten Datensätzen neu berechnet.
     *
     * @return array<string, mixed>|null  Ergebnis oder null, wenn nichts zu ändern war
     */
    public function apply(int $offerId): ?array
    {
        return DB::transaction(function () use ($offerId) {
            $offer = Offer::query()->lockForUpdate()->find($offerId);

            if (! $offer || ! in_array($offer->status, self::STATUSES, true)) {
                return null;
            }

            $offer->load(['customer:id,customer_number,company_name,customer_group_id', 'items' => fn ($items) => $items->lockForUpdate()]);
            $plan = $this->planOffer($offer, collect());

            if ($plan['changed_items'] === 0) {
                return null;
            }

            $items = $offer->items->keyBy('id');

            foreach ($plan['items'] as $line) {
                if ($line['action'] !== 'change') {
                    continue;
                }

                /** @var OfferItem $item */
                $item = $items->get($line['id']);
                if (! $item) {
                    throw new RuntimeException('Position ' . $line['id'] . ' nicht gefunden.');
                }

                $item->forceFill([
                    'tier_key' => $line['new_key'],
                    'tier_label' => $line['new_label'],
                    'unit_price' => $line['new_unit_price'],
                    'line_total' => $line['new_line_total'],
                ]);
                $item->timestamps = false;
                // Ohne Model-Events speichern: keine automatischen Folgeaktionen.
                $item->saveQuietly();
            }

            $offer->forceFill([
                'subtotal' => $plan['new_total'],
                'total' => $plan['new_total'],
            ]);
            $offer->timestamps = false;
            // Ohne Model-Events speichern: Der OfferWalletObserver würde sonst bei
            // bisher 0-€-Bestellungen nachträglich automatische Guthabenbelastungen erzeugen.
            $offer->saveQuietly();

            ActivityLog::record('offer.repriced_current_prices', $offer, [
                'offer_number' => $offer->offer_number,
                'old_total' => $plan['old_total'],
                'new_total' => $plan['new_total'],
                'changed_items' => collect($plan['items'])
                    ->where('action', 'change')
                    ->map(fn (array $line) => [
                        'offer_item_id' => $line['id'],
                        'product' => $line['product_name'],
                        'quantity' => $line['quantity'],
                        'old_tier_key' => $line['old_key'],
                        'old_unit_price' => $line['old_unit_price'],
                        'old_line_total' => $line['old_line_total'],
                        'new_tier_key' => $line['new_key'],
                        'new_unit_price' => $line['new_unit_price'],
                        'new_line_total' => $line['new_line_total'],
                    ])
                    ->values()
                    ->all(),
                'source' => 'ERP07',
            ]);

            return $plan;
        }, 3);
    }

    /**
     * @param  Collection<int, CustomerWalletTransaction>  $walletRows
     * @return array<string, mixed>
     */
    private function planOffer(Offer $offer, Collection $walletRows): array
    {
        $groupId = $offer->customer?->customer_group_id ? (int) $offer->customer->customer_group_id : null;
        $lines = [];
        $newTotal = 0.0;
        $changed = 0;
        $missing = 0;

        foreach ($offer->items as $item) {
            $quantity = (float) $item->quantity;
            $oldLine = round((float) $item->line_total, 2);
            $pricing = $this->valuation->pricing(
                $item->product_id ? (int) $item->product_id : null,
                $groupId,
                $quantity
            );

            $line = [
                'id' => (int) $item->id,
                'product_name' => $item->product_name,
                'quantity' => $quantity,
                'unit' => $item->unit,
                'old_key' => $item->tier_key,
                'old_unit_price' => (float) $item->unit_price,
                'old_line_total' => $oldLine,
                'new_key' => $item->tier_key,
                'new_label' => $item->tier_label,
                'new_unit_price' => (float) $item->unit_price,
                'new_line_total' => $oldLine,
                'current_price' => $pricing['price'] ?? null,
                'action' => 'same',
            ];

            if ($pricing === null) {
                $line['action'] = 'no_price';
                $missing++;
            } else {
                // Gleiche Rundung wie OfferController::prepareItems().
                $newLine = round($quantity * $pricing['price'], 2);

                if (abs($newLine - $oldLine) >= 0.005) {
                    $line['action'] = 'change';
                    $line['new_key'] = $pricing['key'];
                    $line['new_label'] = $pricing['label'];
                    $line['new_line_total'] = $newLine;
                    $line['new_unit_price'] = $quantity > 0 ? round($newLine / $quantity, 4) : $pricing['price'];
                    $changed++;
                }
            }

            $newTotal += $line['new_line_total'];
            $lines[] = $line;
        }

        $walletSum = fn (string $type) => round((float) $walletRows->where('type', $type)->sum(fn ($row) => (float) $row->amount), 2);

        return [
            'offer_id' => (int) $offer->id,
            'offer_number' => $offer->offer_number,
            'status' => $offer->status,
            'created_at' => $offer->created_at?->format('d.m.Y'),
            'customer' => $offer->customer?->company_name ?? '—',
            'customer_number' => $offer->customer?->customer_number ?? '—',
            'old_total' => round((float) $offer->total, 2),
            'new_total' => round($newTotal, 2),
            'changed_items' => $changed,
            'missing_items' => $missing,
            'items' => $lines,
            'wallet_debit' => $walletSum(CustomerWalletTransaction::TYPE_OFFER_DEBIT),
            'wallet_payment_credit' => $walletSum(CustomerWalletTransaction::TYPE_OFFER_PAYMENT_CREDIT),
            'wallet_cancel_adjustment' => $walletSum(CustomerWalletTransaction::TYPE_OFFER_CANCEL_ADJUSTMENT),
        ];
    }
}
