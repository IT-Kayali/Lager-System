<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Merkt sich Filter, Suche und Seite der Listen, solange der Benutzer im
 * selben Bereich bleibt (z. B. Angebotsliste → Angebot → zurück zur Liste).
 *
 * - Wird eine Liste ohne Parameter aufgerufen und ist für sie ein Filter
 *   gemerkt, wird auf die gefilterte Ansicht weitergeleitet.
 * - Beim Aufruf einer Seite außerhalb des Bereichs wird der Filter verworfen.
 * - „Zurücksetzen“ (?reset=1) verwirft den Filter ausdrücklich.
 * - Der Filter gilt nur für die laufende Browsersitzung: Er ist an ein
 *   Sitzungs-Cookie ohne Ablaufdatum gebunden, das beim Schließen des
 *   Browsers verfällt (die Login-Sitzung selbst bleibt unverändert).
 * - Zusätzlich verfällt der Filter nach IDLE_MINUTES ohne Seitenaufruf.
 *   Das deckt Browser ab, die beim Neustart Sitzungs-Cookies wiederherstellen.
 *
 * Es werden nur echte Seitenaufrufe (GET, keine AJAX-/JSON-Anfragen)
 * berücksichtigt. Gespeichert wird ausschließlich in der eigenen Sitzung;
 * die Controller validieren die Parameter wie bei jedem anderen Aufruf.
 */
class RememberListFilters
{
    public const SESSION_KEY = 'list_filters';

    public const COOKIE = 'erp_list_context';

    /** Gemerkte Filter verfallen nach dieser Zeit ohne Seitenaufruf. */
    public const IDLE_MINUTES = 30;

    /** Listenroute => Routennamen-Präfix ihres Bereichs. */
    public const LISTS = [
        'offers.index' => 'offers.',
        'warehouse.offers.index' => 'warehouse.offers.',
        'customers.index' => 'customers.',
        'products.index' => 'products.',
        'sales.products.index' => 'sales.products.',
        'batches.index' => 'batches.',
        'branch-withdrawals.index' => 'branch-withdrawals.',
        'sales.branch-withdrawals.index' => 'sales.branch-withdrawals.',
        'product-categories.index' => 'product-categories.',
        'suppliers.index' => 'suppliers.',
        'warnings.index' => 'warnings.',
        'security.index' => 'security.',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isPageNavigation($request) || ! $request->user()) {
            return $next($request);
        }

        $context = (string) $request->cookie(self::COOKIE, '');
        $state = $request->session()->get(self::SESSION_KEY);

        if ($context === '' || ! is_array($state) || ($state['context'] ?? null) !== $context) {
            $context = Str::random(32);
            $state = ['context' => $context, 'lists' => []];
            Cookie::queue(Cookie::make(
                self::COOKIE, $context, 0, '/', config('session.domain'),
                config('session.secure'), true, false, config('session.same_site', 'lax')
            ));
        }

        $routeName = (string) $request->route()?->getName();
        $lists = is_array($state['lists'] ?? null) ? $state['lists'] : [];

        $lastSeen = (int) ($state['seen_at'] ?? 0);
        if ($lastSeen > 0 && now()->getTimestamp() - $lastSeen > self::IDLE_MINUTES * 60) {
            $lists = [];
        }

        // Filter anderer Bereiche verwerfen (auch beim Wechsel Liste → andere Liste).
        foreach (array_keys($lists) as $listRoute) {
            $area = self::LISTS[$listRoute] ?? null;

            if ($area === null || ! str_starts_with($routeName, $area)) {
                unset($lists[$listRoute]);
            }
        }

        if (isset(self::LISTS[$routeName])) {
            $query = $request->query();
            $reset = array_key_exists('reset', $query);
            // Leere Felder (z. B. „Alle Status“) nicht merken: sonst Weiterleitung auf sich selbst.
            $query = $this->withoutEmptyValues($query);

            if ($reset) {
                unset($lists[$routeName]);
                $this->store($request, $context, $lists);
                $request->session()->reflash();

                return redirect()->route($routeName);
            }

            if ($request->query() !== []) {
                if ($query === []) {
                    unset($lists[$routeName]);
                } else {
                    $lists[$routeName] = $query;
                }
                $this->store($request, $context, $lists);

                return $next($request);
            }

            if (! empty($lists[$routeName]) && is_array($lists[$routeName])) {
                $this->store($request, $context, $lists);
                // Erfolgs-/Fehlermeldungen und alte Eingaben über die Weiterleitung retten.
                $request->session()->reflash();

                return redirect()->route($routeName, $lists[$routeName]);
            }

            $this->store($request, $context, $lists);

            return $next($request);
        }

        $this->store($request, $context, $lists);

        return $next($request);
    }

    private function isPageNavigation(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson() || ! $request->hasSession()) {
            return false;
        }

        $destination = $request->headers->get('Sec-Fetch-Dest');

        // Suche ohne Neuladen (erp.js) zählt wie ein Seitenaufruf der Liste.
        return $destination === null || $destination === 'document' || $request->headers->get('X-Erp-Liste') === '1';
    }

    private function withoutEmptyValues(array $query): array
    {
        $clean = [];

        foreach ($query as $key => $value) {
            if (is_array($value)) {
                $value = $this->withoutEmptyValues($value);

                if ($value !== []) {
                    $clean[$key] = $value;
                }
            } elseif ($value !== null && $value !== '') {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function store(Request $request, string $context, array $lists): void
    {
        $request->session()->put(self::SESSION_KEY, [
            'context' => $context,
            'lists' => $lists,
            'seen_at' => now()->getTimestamp(),
        ]);
    }
}
