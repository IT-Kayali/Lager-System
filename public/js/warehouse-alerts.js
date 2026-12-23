/*
 * Lager-Hinweise mit Ton (nur bei geöffneter Seite).
 * Reine Hilfsfunktionen für warehouse-notifications-runtime.js; ohne DOM-Zugriff,
 * damit sie automatisiert getestet werden können.
 */
(function (root) {
    'use strict';

    const MAX_SEEN = 200;

    /** IDs aus der Antwort der Glocke. */
    function idsOf(items) {
        return (Array.isArray(items) ? items : [])
            .map((item) => Number(item?.id))
            .filter((id) => Number.isInteger(id) && id > 0);
    }

    /**
     * Ermittelt neue Benachrichtigungen. Beim allerersten Aufruf (seen === null)
     * gelten alle vorhandenen als bekannt, damit alte Hinweise nicht klingeln.
     */
    function detectNew(seen, items) {
        const ids = idsOf(items);

        if (!Array.isArray(seen)) {
            return { fresh: [], seen: ids.slice(0, MAX_SEEN) };
        }

        const known = new Set(seen.map(Number));
        const fresh = (Array.isArray(items) ? items : []).filter((item) => {
            const id = Number(item?.id);
            return Number.isInteger(id) && id > 0 && !known.has(id);
        });

        const merged = [...fresh.map((item) => Number(item.id)), ...seen.map(Number)];
        return { fresh, seen: Array.from(new Set(merged)).slice(0, MAX_SEEN) };
    }

    /** Inhalt der Browser-Benachrichtigung (bei mehreren eine Sammelmeldung). */
    function notificationFor(fresh) {
        if (fresh.length === 1) {
            const item = fresh[0];
            return {
                title: item.title || 'Neue Lager-Benachrichtigung',
                body: item.message || '',
                url: item.open_url || '',
                tag: `warehouse-${item.id}`,
            };
        }

        return {
            title: `${fresh.length} neue Lager-Benachrichtigungen`,
            body: fresh.slice(0, 3).map((item) => item.title).filter(Boolean).join(' · '),
            url: '',
            tag: `warehouse-batch-${fresh.map((item) => item.id).join('-')}`,
        };
    }

    root.ErpWarehouseAlerts = { MAX_SEEN, idsOf, detectNew, notificationFor };
})(typeof window !== 'undefined' ? window : globalThis);
