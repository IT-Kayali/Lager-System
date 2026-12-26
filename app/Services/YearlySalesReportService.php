<?php

namespace App\Services;

use App\Models\BranchWithdrawal;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Support\StockUnitTotals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Jahresübersicht der Verkäufe je Monat (Excel und PDF aus denselben Zahlen).
 *
 * - Grundlage: erledigte Bestellungen mit vereinbarten Preisen.
 * - Monat: Dokumentdatum (letzte inhaltliche Bearbeitung, sonst Erstellung) –
 *   wie auf Angebot/Rechnung (Offer::documentDate()).
 * - Beträge wie auf den Rechnungen (Offer::documentAmounts()): Warenwert netto,
 *   Versand netto (nur Lieferung), MwSt. (nur Bestellungen mit MwSt.), Brutto.
 *   Gerechnet wird in Cent.
 * - Mengen je Einheit: Gramm → kg, Liter und Stück separat.
 * - Filialausgänge: nur ausgegebene, Monat nach Ausgabedatum (sonst Erstellung).
 */
class YearlySalesReportService
{
    public const MONTHS = [
        1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April', 5 => 'Mai', 6 => 'Juni',
        7 => 'Juli', 8 => 'August', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember',
    ];

    public const UNCATEGORIZED = 'Ohne Kategorie';

    /** Verfügbare Jahre: vom ältesten erledigten Angebot bis zum laufenden Jahr. */
    public function years(): array
    {
        $first = Offer::query()
            ->where('status', Offer::STATUS_COMPLETED)
            ->min(DB::raw('COALESCE(content_updated_at, created_at)'));

        $current = (int) now()->year;
        $start = $first ? min((int) CarbonImmutable::parse($first)->year, $current) : $current;

        return range($current, $start);
    }

    public function build(int $year, int $topLimit = 50): array
    {
        $from = CarbonImmutable::create($year, 1, 1)->startOfDay();
        $to = $from->endOfYear();

        $offers = Offer::query()
            ->where('status', Offer::STATUS_COMPLETED)
            ->whereRaw('COALESCE(content_updated_at, created_at) BETWEEN ? AND ?', [$from, $to])
            ->with(['customer:id,customer_number,company_name,contact_person', 'items.product.categories'])
            ->orderBy('id')
            ->get();

        $months = $this->emptyMonths();
        $productRows = [];
        $customerRows = [];
        $categoryRevenue = [];
        $categoryQuantity = [];

        foreach ($offers as $offer) {
            $month = (int) $offer->documentDate()->month;
            $amounts = $offer->documentAmounts();
            $cents = [
                'goods_net' => $this->cents($amounts['goods_net']),
                'shipping_net' => $this->cents($amounts['shipping_net']),
                'vat' => $this->cents($amounts['vat']),
            ];
            $cents['gross'] = $cents['goods_net'] + $cents['shipping_net'] + $cents['vat'];

            $months[$month]['orders']++;
            $months[$month]['customer_ids'][(int) $offer->customer_id] = true;
            foreach ($cents as $key => $value) {
                $months[$month][$key.'_cents'] += $value;
            }

            $customerKey = (int) $offer->customer_id;
            $customerRows[$customerKey] ??= [
                'customer_number' => (string) ($offer->customer?->customer_number ?? ''),
                'company_name' => (string) ($offer->customer?->company_name ?: ($offer->customer?->contact_person ?: 'Unbekannt')),
                'orders' => 0,
                'goods_net_cents' => 0,
                'gross_cents' => 0,
            ];
            $customerRows[$customerKey]['orders']++;
            $customerRows[$customerKey]['goods_net_cents'] += $cents['goods_net'];
            $customerRows[$customerKey]['gross_cents'] += $cents['gross'];

            foreach ($offer->items as $item) {
                $unit = (string) ($item->unit ?: ($item->product?->unit ?? ''));
                $quantity = $this->displayQuantity((float) $item->quantity, $unit);
                $lineCents = $this->cents($item->line_total);
                $category = $this->categoryName($item);

                $months[$month]['units'][$unit] = ($months[$month]['units'][$unit] ?? 0) + $quantity;

                $productKey = $item->product_id ? 'p'.$item->product_id : 'n'.$item->product_name;
                $productRows[$productKey] ??= [
                    'product_name' => (string) ($item->product?->name ?? $item->product_name),
                    'product_code' => (string) ($item->product_code ?? $item->product?->product_code ?? ''),
                    'unit' => $unit,
                    'unit_label' => $this->unitLabel($unit),
                    'quantity' => 0.0,
                    'revenue_cents' => 0,
                    'offer_ids' => [],
                ];
                $productRows[$productKey]['quantity'] += $quantity;
                $productRows[$productKey]['revenue_cents'] += $lineCents;
                $productRows[$productKey]['offer_ids'][$offer->id] = true;

                $categoryRevenue[$category][$month] = ($categoryRevenue[$category][$month] ?? 0) + $lineCents;
                $categoryQuantity[$category.'|'.$unit][$month] = ($categoryQuantity[$category.'|'.$unit][$month] ?? 0) + $quantity;
            }
        }

        $months = array_map(fn (array $month) => $this->finishMonth($month), $months);

        return [
            'year' => $year,
            'generated_at' => now(),
            'months' => $months,
            'totals' => $this->totals($months),
            'categories' => $this->categories($categoryRevenue, $categoryQuantity),
            'top_products' => $this->topProducts($productRows, $topLimit),
            'products' => $this->soldProducts($productRows),
            'top_customers' => $this->topCustomers($customerRows, $topLimit),
            'branches' => $this->branchWithdrawals($from, $to),
        ];
    }

    public function unitLabel(string $unit): string
    {
        return StockUnitTotals::UNITS[$unit]['label'] ?? ($unit !== '' ? $unit : '–');
    }

    /** Einheiten in fester Reihenfolge kg, L, Stück, danach weitere. */
    public function orderedUnits(iterable $units): array
    {
        $order = array_keys(StockUnitTotals::UNITS);

        return collect($units)->unique()->sortBy(function (string $unit) use ($order) {
            $position = array_search($unit, $order, true);

            return [$position === false ? 99 : $position, $unit];
        })->values()->all();
    }

    private function emptyMonths(): array
    {
        $months = [];
        foreach (self::MONTHS as $number => $name) {
            $months[$number] = [
                'month' => $number,
                'label' => $name,
                'orders' => 0,
                'customer_ids' => [],
                'goods_net_cents' => 0,
                'shipping_net_cents' => 0,
                'vat_cents' => 0,
                'gross_cents' => 0,
                'units' => [],
            ];
        }

        return $months;
    }

    private function finishMonth(array $month): array
    {
        $customers = count($month['customer_ids']);
        unset($month['customer_ids']);
        $month['units'] = array_map(fn ($quantity) => round($quantity, 3), $month['units']);

        return $month + [
            'customers' => $customers,
            'goods_net' => $month['goods_net_cents'] / 100,
            'shipping_net' => $month['shipping_net_cents'] / 100,
            'vat' => $month['vat_cents'] / 100,
            'gross' => $month['gross_cents'] / 100,
            'average_net' => $month['orders'] > 0
                ? round(($month['goods_net_cents'] + $month['shipping_net_cents']) / $month['orders']) / 100
                : 0.0,
        ];
    }

    private function totals(array $months): array
    {
        $sum = fn (string $key) => array_sum(array_column($months, $key));
        $units = [];
        foreach ($months as $month) {
            foreach ($month['units'] as $unit => $quantity) {
                $units[$unit] = ($units[$unit] ?? 0) + $quantity;
            }
        }

        $orders = $sum('orders');
        $netCents = $sum('goods_net_cents') + $sum('shipping_net_cents');

        return [
            'orders' => $orders,
            'goods_net' => $sum('goods_net_cents') / 100,
            'shipping_net' => $sum('shipping_net_cents') / 100,
            'vat' => $sum('vat_cents') / 100,
            'gross' => $sum('gross_cents') / 100,
            'average_net' => $orders > 0 ? round($netCents / $orders) / 100 : 0.0,
            'units' => array_map(fn ($quantity) => round($quantity, 3), $units),
            'max_month_net' => max(array_map(fn ($month) => $month['goods_net'], $months)) ?: 0.0,
        ];
    }

    private function categoryName(OfferItem $item): string
    {
        $names = $item->product?->categories?->pluck('name')->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return $names && $names->isNotEmpty() ? (string) $names->first() : self::UNCATEGORIZED;
    }

    private function categories(array $revenue, array $quantity): array
    {
        $revenueRows = collect($revenue)->map(function (array $months, string $category) {
            $values = [];
            foreach (array_keys(self::MONTHS) as $month) {
                $values[$month] = ($months[$month] ?? 0) / 100;
            }

            return ['category' => $category, 'months' => $values, 'total' => array_sum($months) / 100];
        })->sortByDesc('total')->values()->all();

        $quantityRows = collect($quantity)->map(function (array $months, string $key) {
            [$category, $unit] = explode('|', $key, 2);
            $values = [];
            foreach (array_keys(self::MONTHS) as $month) {
                $values[$month] = round((float) ($months[$month] ?? 0), 3);
            }

            return [
                'category' => $category,
                'unit' => $unit,
                'unit_label' => $this->unitLabel($unit),
                'months' => $values,
                'total' => round(array_sum($values), 3),
            ];
        });

        $unitOrder = array_flip($this->orderedUnits($quantityRows->pluck('unit')));
        $categoryOrder = array_flip(array_column($revenueRows, 'category'));

        return [
            'revenue' => $revenueRows,
            'quantity' => $quantityRows
                ->sortBy(fn (array $row) => [$categoryOrder[$row['category']] ?? 999, $unitOrder[$row['unit']] ?? 99])
                ->values()
                ->all(),
        ];
    }

    private function topProducts(array $rows, int $limit): array
    {
        return collect($rows)
            ->map(fn (array $row) => [
                'product_name' => $row['product_name'],
                'product_code' => $row['product_code'],
                'unit' => $row['unit'],
                'unit_label' => $row['unit_label'],
                'quantity' => round($row['quantity'], 3),
                'revenue' => $row['revenue_cents'] / 100,
                'orders' => count($row['offer_ids']),
            ])
            ->sort(fn (array $a, array $b) => [$b['revenue'], $b['quantity'], $a['product_name']] <=> [$a['revenue'], $a['quantity'], $b['product_name']])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Alle verkauften Produkte, je Einheit gruppiert (kg, L, Stück) und
     * innerhalb der Einheit nach verkaufter Menge absteigend sortiert.
     *
     * @return list<array{unit: string, unit_label: string, quantity: float, revenue: float, rows: list<array>}>
     */
    private function soldProducts(array $rows): array
    {
        $products = collect($rows)
            ->map(fn (array $row) => [
                'product_name' => $row['product_name'],
                'product_code' => $row['product_code'],
                'unit' => $row['unit'],
                'unit_label' => $row['unit_label'],
                'quantity' => round($row['quantity'], 3),
                'revenue_cents' => $row['revenue_cents'],
                'revenue' => $row['revenue_cents'] / 100,
                'orders' => count($row['offer_ids']),
            ])
            ->filter(fn (array $row) => $row['quantity'] != 0 || $row['revenue_cents'] !== 0);

        return collect($this->orderedUnits($products->pluck('unit')))
            ->map(function (string $unit) use ($products) {
                $group = $products->where('unit', $unit)
                    ->sort(fn (array $a, array $b) => [$b['quantity'], $b['revenue_cents'], $a['product_name']] <=> [$a['quantity'], $a['revenue_cents'], $b['product_name']])
                    ->values();

                return [
                    'unit' => $unit,
                    'unit_label' => $this->unitLabel($unit),
                    'quantity' => round((float) $group->sum('quantity'), 3),
                    'revenue' => $group->sum('revenue_cents') / 100,
                    'rows' => $group->map(fn (array $row) => collect($row)->except('revenue_cents')->all())->all(),
                ];
            })
            ->values()
            ->all();
    }

    private function topCustomers(array $rows, int $limit): array
    {
        return collect($rows)
            ->map(fn (array $row) => [
                'customer_number' => $row['customer_number'],
                'company_name' => $row['company_name'],
                'orders' => $row['orders'],
                'goods_net' => $row['goods_net_cents'] / 100,
                'gross' => $row['gross_cents'] / 100,
            ])
            ->sort(fn (array $a, array $b) => [$b['goods_net'], $b['orders'], $a['company_name']] <=> [$a['goods_net'], $a['orders'], $b['company_name']])
            ->take($limit)
            ->values()
            ->all();
    }

    private function branchWithdrawals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $withdrawals = BranchWithdrawal::query()
            ->where('status', BranchWithdrawal::STATUS_ISSUED)
            ->where(function ($query) use ($from, $to) {
                $query->where(fn ($processed) => $processed->whereNotNull('processed_at')->whereBetween('processed_at', [$from, $to]))
                    ->orWhere(fn ($legacy) => $legacy->whereNull('processed_at')->whereBetween('created_at', [$from, $to]));
            })
            ->with('items.product:id,unit')
            ->get();

        $rows = [];
        $counts = [];
        foreach ($withdrawals as $withdrawal) {
            $month = (int) ($withdrawal->processed_at ?? $withdrawal->created_at)->month;
            $branch = (string) $withdrawal->branch_name;
            $counts[$branch][$month] = ($counts[$branch][$month] ?? 0) + 1;

            foreach ($withdrawal->items as $item) {
                $unit = (string) ($item->product?->unit ?? '');
                $key = $branch.'|'.$unit;
                $rows[$key][$month] = ($rows[$key][$month] ?? 0) + $this->displayQuantity((float) $item->quantity, $unit);
            }
        }

        $branches = collect(array_keys(BranchWithdrawal::branches()))
            ->merge(array_keys($counts))
            ->unique()
            ->values();

        $quantityRows = collect($rows)->map(function (array $months, string $key) {
            [$branch, $unit] = explode('|', $key, 2);
            $values = [];
            foreach (array_keys(self::MONTHS) as $month) {
                $values[$month] = round((float) ($months[$month] ?? 0), 3);
            }

            return ['branch' => $branch, 'unit' => $unit, 'unit_label' => $this->unitLabel($unit), 'months' => $values, 'total' => round(array_sum($values), 3)];
        });

        $unitOrder = array_flip($this->orderedUnits($quantityRows->pluck('unit')));
        $branchOrder = $branches->flip();

        return [
            'counts' => $branches->map(function (string $branch) use ($counts) {
                $values = [];
                foreach (array_keys(self::MONTHS) as $month) {
                    $values[$month] = (int) ($counts[$branch][$month] ?? 0);
                }

                return ['branch' => $branch, 'months' => $values, 'total' => array_sum($values)];
            })->all(),
            'quantity' => $quantityRows
                ->sortBy(fn (array $row) => [$branchOrder[$row['branch']] ?? 99, $unitOrder[$row['unit']] ?? 99])
                ->values()
                ->all(),
        ];
    }

    private function displayQuantity(float $quantity, string $unit): float
    {
        return $quantity / (StockUnitTotals::UNITS[$unit]['divisor'] ?? 1);
    }

    private function cents(mixed $value): int
    {
        return (int) round((float) $value * 100);
    }
}
