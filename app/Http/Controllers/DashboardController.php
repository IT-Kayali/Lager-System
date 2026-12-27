<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\ReservationReleaseService;
use App\Support\ActivityLogPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Standard-Anzahl und Obergrenze der Verkaufsranglisten (ERP14). */
    public const RANKING_DEFAULT = 10;

    public const RANKING_MAX = 1000;

    public const RANKING_SESSION_KEY = 'dashboard.ranking_limit';

    public function __invoke(Request $request, ReservationReleaseService $reservationReleaseService): View|RedirectResponse
    {
        $user = auth()->user();

        abort_unless($user?->is_active, 403, 'Dieser Benutzer ist deaktiviert.');

        if ($user->isWarehouse()) {
            return redirect()->route('products.index');
        }

        if ($user->isSales()) {
            return redirect()->route('offers.index');
        }

        if ($user->isCrm()) {
            return redirect()->route('customers.index');
        }

        abort_unless($user->hasRole(User::ROLE_MANAGER), 403, 'Keine Berechtigung für das Dashboard.');

        $reservationReleaseService->releaseExpired();

        $products = Schema::hasTable('products') ? Product::query()->active()->get() : collect();
        // Bestände gebündelt laden und den Status je Produkt nur einmal berechnen.
        Product::preloadStock($products);
        $stockStatusCounts = $products->countBy(fn (Product $product) => $product->stock_status);
        $criticalProducts = (int) ($stockStatusCounts['critical'] ?? 0);
        $lowProducts = (int) ($stockStatusCounts['low'] ?? 0);

        $stats = [
            'products' => $products->count(),
            'reservations' => Schema::hasTable('offers')
                ? DB::table('offers')->whereIn('status', Offer::RESERVING_STATUSES)->count()
                : 0,
            'offers' => Schema::hasTable('offers') ? DB::table('offers')->count() : 0,
            'critical' => $criticalProducts,
            'low' => $lowProducts,
            'users' => User::count(),
        ];

        $latestActivities = Schema::hasTable('activity_logs')
            ? ActivityLog::query()->with('user')->latest()->limit(20)->get()
            : collect();
        $latestActivities = app(ActivityLogPresenter::class)->present($latestActivities);

        $salesRanking = collect();

        if (Schema::hasTable('products') && Schema::hasTable('offer_items') && Schema::hasTable('offers')) {
            $salesRanking = DB::table('products')
                ->leftJoin('offer_items', 'offer_items.product_id', '=', 'products.id')
                ->leftJoin('offers', function ($join): void {
                    $join->on('offers.id', '=', 'offer_items.offer_id')
                        ->where('offers.status', '=', Offer::STATUS_COMPLETED);
                })
                ->select([
                    'products.id',
                    'products.name',
                    'products.unit',
                    'products.created_at',
                    DB::raw('COALESCE(SUM(CASE WHEN offers.id IS NOT NULL THEN offer_items.quantity ELSE 0 END), 0) as sold_quantity'),
                ])
                ->groupBy('products.id', 'products.name', 'products.unit', 'products.created_at')
                ->get();
        }

        $rankingLimit = $this->rankingLimit($request);
        $rankingTotal = $salesRanking->count();

        $topSellingProducts = $salesRanking
            ->sort(function ($a, $b): int {
                $quantityComparison = (float) $b->sold_quantity <=> (float) $a->sold_quantity;
                if ($quantityComparison !== 0) {
                    return $quantityComparison;
                }

                return strcmp((string) $a->created_at, (string) $b->created_at);
            })
            ->when($rankingLimit !== null, fn ($ranking) => $ranking->take($rankingLimit))
            ->values();

        $leastSellingProducts = $salesRanking
            ->sort(function ($a, $b): int {
                $quantityComparison = (float) $a->sold_quantity <=> (float) $b->sold_quantity;
                if ($quantityComparison !== 0) {
                    return $quantityComparison;
                }

                return strcmp((string) $a->created_at, (string) $b->created_at);
            })
            ->when($rankingLimit !== null, fn ($ranking) => $ranking->take($rankingLimit))
            ->values();

        return view('dashboard', compact(
            'stats',
            'latestActivities',
            'topSellingProducts',
            'leastSellingProducts',
            'rankingLimit',
            'rankingTotal'
        ));
    }

    /**
     * Anzahl der angezeigten meist-/wenigstverkauften Artikel: frei wählbar
     * (1 bis RANKING_MAX) oder "alle" (null). Die Auswahl bleibt in der
     * Sitzung erhalten; ungültige Werte werden ignoriert.
     */
    private function rankingLimit(Request $request): ?int
    {
        $requested = trim((string) $request->query('anzahl', ''));

        if ($requested !== '') {
            if (strtolower($requested) === 'alle') {
                $request->session()->put(self::RANKING_SESSION_KEY, 'alle');
            } elseif (ctype_digit($requested) && (int) $requested >= 1 && (int) $requested <= self::RANKING_MAX) {
                $request->session()->put(self::RANKING_SESSION_KEY, (int) $requested);
            }
        }

        $stored = $request->session()->get(self::RANKING_SESSION_KEY, self::RANKING_DEFAULT);

        if ($stored === 'alle') {
            return null;
        }

        return is_int($stored) && $stored >= 1 && $stored <= self::RANKING_MAX ? $stored : self::RANKING_DEFAULT;
    }
}
