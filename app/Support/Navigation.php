<?php

namespace App\Support;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Menü an einer Stelle: Seitenleiste, Leiste unten auf dem Handy, Blatt „Mehr“
 * und das Symbol im Seitenkopf benutzen dieselben Einträge. Die Rechte prüfen
 * weiterhin die Routen; hier wird nur ausgeblendet, was die Rolle nicht darf.
 */
final class Navigation
{
    /** @return Collection<int, array{key: string, label: string, short: string, icon: string, group: string, url: string, active: bool}> */
    public static function for(?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        return collect(self::items($user))
            ->filter(fn (array $item) => $user->canAccessMenu($item['roles']))
            ->map(fn (array $item) => [
                'key' => $item['key'],
                'label' => $item['label'],
                'short' => $item['short'] ?? $item['label'],
                'icon' => $item['icon'],
                'group' => $item['group'],
                'url' => route($item['route']),
                'active' => request()->routeIs(...$item['active']),
            ])
            ->values();
    }

    /** Eintrag der aktuellen Seite (Symbol und Farbe im Seitenkopf). */
    public static function current(?User $user): ?array
    {
        return self::for($user)->firstWhere('active', true);
    }

    /** Höchstens vier Einträge für die Leiste unten auf Handy und Tablet. */
    public static function tabs(?User $user, Collection $items): Collection
    {
        if ($items->count() <= 4) {
            return $items;
        }

        $keys = match (true) {
            $user?->isSales() => ['offers', 'customers', 'products', 'branch'],
            $user?->isWarehouse() => ['offers', 'products', 'branch', 'warnings'],
            default => ['dashboard', 'offers', 'products', 'customers'],
        };

        return collect($keys)->map(fn (string $key) => $items->firstWhere('key', $key))->filter()->values();
    }

    /** Anzahl der Bestandswarnungen im Menü; höchstens eine Minute alt. */
    public static function warningCount(): int
    {
        return (int) Cache::remember('erp.navigation.warnings', 60, function () {
            $products = Product::query()->withoutGlobalScope('table_sort')->active()->get();
            Product::preloadStock($products);

            return $products->filter(fn (Product $product) => in_array($product->stock_status, ['low', 'critical'], true))->count();
        });
    }

    private static function items(User $user): array
    {
        $manager = User::ROLE_MANAGER;
        $sales = User::ROLE_SALES;
        $warehouse = User::ROLE_WAREHOUSE;
        $crm = User::ROLE_CRM;

        $offers = $user->isWarehouse() ? 'warehouse.offers.' : 'offers.';
        $products = $user->isSales() ? 'sales.products.' : 'products.';
        $branch = $user->isSales() ? 'sales.branch-withdrawals.' : 'branch-withdrawals.';

        return [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'speedometer2', 'group' => '', 'route' => 'dashboard', 'active' => ['dashboard'], 'roles' => [$manager]],
            ['key' => 'offers', 'label' => 'Angebote & Rechnungen', 'short' => 'Angebote', 'icon' => 'receipt', 'group' => 'Verkauf', 'route' => $offers.'index', 'active' => [$offers.'*'], 'roles' => [$manager, $sales, $warehouse]],
            ['key' => 'customers', 'label' => 'Kunden', 'icon' => 'people', 'group' => 'Verkauf', 'route' => 'customers.index', 'active' => ['customers.*'], 'roles' => [$manager, $sales, $crm]],
            ['key' => 'prices', 'label' => 'Preise', 'icon' => 'currency-euro', 'group' => 'Verkauf', 'route' => 'prices.index', 'active' => ['prices.*'], 'roles' => [$manager, $sales]],
            ['key' => 'products', 'label' => 'Produkte', 'icon' => 'box-seam', 'group' => 'Lager', 'route' => $products.'index', 'active' => [$products.'*'], 'roles' => [$manager, $sales, $warehouse]],
            ['key' => 'categories', 'label' => 'Kategorien', 'icon' => 'tags', 'group' => 'Lager', 'route' => 'product-categories.index', 'active' => ['product-categories.*'], 'roles' => [$manager, $warehouse]],
            ['key' => 'batches', 'label' => 'Chargen & FIFO', 'icon' => 'layers', 'group' => 'Lager', 'route' => 'batches.index', 'active' => ['batches.*'], 'roles' => [$manager, $warehouse]],
            ['key' => 'branch', 'label' => 'Filialausgang', 'icon' => 'shop', 'group' => 'Lager', 'route' => $branch.'index', 'active' => [$branch.'*'], 'roles' => [$manager, $sales, $warehouse]],
            ['key' => 'suppliers', 'label' => 'Lieferanten', 'icon' => 'truck', 'group' => 'Lager', 'route' => 'suppliers.index', 'active' => ['suppliers.*'], 'roles' => [$manager, $warehouse]],
            ['key' => 'warnings', 'label' => 'Warnungen', 'icon' => 'exclamation-triangle', 'group' => 'Lager', 'route' => 'warnings.index', 'active' => ['warnings.*'], 'roles' => [$manager, $warehouse]],
            ['key' => 'stats', 'label' => 'Statistik', 'icon' => 'bar-chart', 'group' => 'Auswertung', 'route' => 'statistics.index', 'active' => ['statistics.*'], 'roles' => [$manager]],
            ['key' => 'account', 'label' => 'Mein Konto', 'short' => 'Konto', 'icon' => 'person-circle', 'group' => 'footer', 'route' => 'security.edit', 'active' => ['security.edit', 'profile.edit', 'appearance.edit'], 'roles' => [User::ROLE_ADMIN, $manager, $sales, $warehouse, $crm]],
            ['key' => 'settings', 'label' => 'Einstellungen', 'icon' => 'gear', 'group' => 'footer', 'route' => 'settings.index', 'active' => ['settings.*', 'document-templates.*'], 'roles' => [User::ROLE_ADMIN]],
            ['key' => 'users', 'label' => 'Rechte & Sicherheit', 'short' => 'Rechte', 'icon' => 'shield-lock', 'group' => 'footer', 'route' => 'security.index', 'active' => ['security.index', 'security.users.*'], 'roles' => [User::ROLE_ADMIN]],
        ];
    }
}
