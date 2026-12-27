<?php

namespace App\Support;

use App\Models\Offer;

/** PDF-Dokumente eines Angebots; das Lager sieht nur die beiden Lieferscheine ohne Preise. */
final class OfferDocuments
{
    /** @return list<array{label: string, icon: string, url: string}> */
    public static function for(Offer $offer): array
    {
        $warehouse = (bool) auth()->user()?->isWarehouse();

        $documents = $warehouse ? [] : [
            ['label' => 'Angebot', 'icon' => 'file-earmark-pdf', 'url' => route('offers.pdf', [$offer, 'offer'])],
            ['label' => 'Rechnung', 'icon' => 'receipt', 'url' => route('offers.pdf', [$offer, 'invoice'])],
        ];

        return [
            ...$documents,
            ['label' => 'Lieferschein', 'icon' => 'truck', 'url' => $warehouse ? route('warehouse.offers.delivery-note', $offer) : route('offers.pdf', [$offer, 'delivery-note'])],
            ['label' => 'Kundenlieferschein', 'icon' => 'file-earmark-person', 'url' => $warehouse ? route('warehouse.offers.customer-delivery-note', $offer) : route('offers.pdf', [$offer, 'customer-delivery-note'])],
        ];
    }
}
