(() => {
    'use strict';

    // ERP 02: Sicherheitsabfrage, bevor Preise fuer alle Kundengruppen ueberschrieben werden.
    function initPriceApplyAllRuntime() {
        const form = document.getElementById('pricing-form');

        if (!form || !form.hasAttribute('data-apply-all-groups') || form.dataset.applyAllBound === '1') {
            return;
        }

        form.dataset.applyAllBound = '1';

        form.addEventListener('submit', (event) => {
            const count = Number.parseInt(form.dataset.groupCount || '0', 10);
            const message = count > 1
                ? `Preise wirklich für alle ${count} Kundengruppen speichern? Die bisherigen Preise aller Gruppen für dieses Produkt werden ersetzt.`
                : 'Preise wirklich für alle Kundengruppen speichern?';

            if (!window.confirm(message)) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPriceApplyAllRuntime, { once: true });
    } else {
        initPriceApplyAllRuntime();
    }
})();
