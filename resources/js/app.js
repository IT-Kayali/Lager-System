import Chart from 'chart.js/auto';
import 'tom-select/dist/css/tom-select.css';
import 'flag-icons/css/flag-icons.min.css';
import './searchable-selects';

window.Chart = Chart;


/**
 * Clean warnings page colors.
 * Only colors KPI boxes, filter buttons and table rows.
 */
function initCleanWarningsPageColors() {
    if (!window.location.pathname.includes('/warnings')) {
        return;
    }

    document
        .querySelectorAll('.warning-card-total, .warning-card-low, .warning-card-critical, .warning-filter-total, .warning-filter-low, .warning-filter-critical, .warning-row-low, .warning-row-critical')
        .forEach((el) => {
            el.classList.remove(
                'warning-card-total',
                'warning-card-low',
                'warning-card-critical',
                'warning-filter-total',
                'warning-filter-low',
                'warning-filter-critical',
                'warning-row-low',
                'warning-row-critical'
            );
        });

    const cards = Array.from(document.querySelectorAll('.premium-card'));

    cards.forEach((card) => {
        const text = card.textContent.replace(/\s+/g, ' ').trim();

        if (
            text.includes('Bestandswarnungen') ||
            text.includes('OK-Produkte') ||
            text.includes('Statuslogik')
        ) {
            return;
        }

        if (text.includes('Warnungen gesamt')) {
            card.classList.add('warning-card-total');
            return;
        }

        if (/^\s*\d+\s*Niedrig\s*$/.test(text) || text.endsWith(' Niedrig')) {
            card.classList.add('warning-card-low');
            return;
        }

        if (/^\s*\d+\s*Kritisch\s*$/.test(text) || text.endsWith(' Kritisch')) {
            card.classList.add('warning-card-critical');
        }
    });

    Array.from(document.querySelectorAll('a, button')).forEach((element) => {
        const text = element.textContent.replace(/\s+/g, ' ').trim();

        if (text === 'Warnungen') {
            element.classList.add('warning-filter-total');
        }

        if (text === 'Niedrig') {
            element.classList.add('warning-filter-low');
        }

        if (text === 'Kritisch') {
            element.classList.add('warning-filter-critical');
        }
    });

    Array.from(document.querySelectorAll('table tbody tr')).forEach((row) => {
        const text = row.textContent.replace(/\s+/g, ' ').trim();

        if (text.includes('Kritisch')) {
            row.classList.add('warning-row-critical');
        } else if (text.includes('Niedrig')) {
            row.classList.add('warning-row-low');
        }
    });
}

function initUnlimitedOfferQuantities() {
    if (!window.location.pathname.includes('/offers')) {
        return;
    }

    document
        .querySelectorAll('input[name$="[quantity]"], input[data-name="quantity"]')
        .forEach((input) => input.removeAttribute('max'));
}

function productNameOnly(label) {
    return (label || '')
        .replace(/\s+/g, ' ')
        .trim()
        .split('|')[0]
        .trim();
}

function restoreAllOfferProducts(productSelect) {
    const serializedOptions = productSelect.dataset.originalOptions;

    if (!serializedOptions) {
        productSelect.disabled = false;
        productSelect.tomselect?.enable();
        return;
    }

    let options;

    try {
        options = JSON.parse(serializedOptions);
    } catch (error) {
        productSelect.disabled = false;
        productSelect.tomselect?.enable();
        return;
    }

    if (!Array.isArray(options) || options.length === 0) {
        productSelect.disabled = false;
        productSelect.tomselect?.enable();
        return;
    }

    const currentValue = productSelect.value;
    const tomSelect = productSelect.tomselect;

    if (tomSelect) {
        tomSelect.clear(true);
        tomSelect.clearOptions();
    }

    productSelect.replaceChildren();

    options.forEach((optionData) => {
        const option = document.createElement('option');
        option.value = optionData.value;
        option.textContent = optionData.value === ''
            ? 'Produkt auswählen'
            : productNameOnly(optionData.text);
        option.disabled = Boolean(optionData.disabled);
        option.selected = optionData.value === currentValue;
        productSelect.appendChild(option);

        if (tomSelect) {
            tomSelect.addOption({
                value: option.value,
                text: option.textContent,
            });
        }
    });

    productSelect.disabled = false;

    if (tomSelect) {
        tomSelect.enable();
        tomSelect.setValue(currentValue, true);
        tomSelect.refreshOptions(false);
        tomSelect.refreshItems();
    }
}

function initOfferProductOnlyPositions() {
    const offerItems = document.querySelector('#offer-main-form #offer-items');

    if (!offerItems) {
        return;
    }

    document.body.classList.add('offer-product-only-positions');

    offerItems
        .querySelectorAll('select[name*="[product_id]"], select[data-name="product_id"]')
        .forEach((productSelect) => {
            productSelect.dataset.categoryFilterEnhanced = '1';
            restoreAllOfferProducts(productSelect);

            const row = productSelect.closest('.offer-item-row');
            const grid = productSelect.closest('.premium-form-grid');

            row?.querySelectorAll('.offer-category-filter-field').forEach((field) => field.remove());
            grid?.classList.remove('offer-category-product-row');
        });
}

function initOfferShippingCartonCount() {
    const form = document.getElementById('offer-main-form');
    const method = document.getElementById('shipping_method');
    const hiddenCartonCount = document.getElementById('carton_count_real');

    if (!form || !method || !hiddenCartonCount) {
        return;
    }

    const cartonField = document.getElementById('carton_count_field');
    const cartonInput = document.getElementById('carton_count');

    if (!cartonField || !cartonInput) {
        return;
    }

    function syncCartonCount() {
        const isDelivery = method.value === 'Lieferung';

        cartonField.classList.toggle('csp-hidden', !isDelivery);
        cartonInput.disabled = !isDelivery;
        cartonInput.required = isDelivery;

        if (!isDelivery) {
            cartonInput.value = '';
            hiddenCartonCount.value = '';
            return;
        }

        hiddenCartonCount.value = cartonInput.value || '';
    }

    if (method.dataset.cartonCountBound !== '1') {
        method.dataset.cartonCountBound = '1';
        method.addEventListener('change', syncCartonCount);
        method.addEventListener('input', syncCartonCount);
    }

    if (cartonInput.dataset.cartonCountBound !== '1') {
        cartonInput.dataset.cartonCountBound = '1';
        cartonInput.addEventListener('change', syncCartonCount);
        cartonInput.addEventListener('input', syncCartonCount);
    }

    if (form.dataset.cartonCountBound !== '1') {
        form.dataset.cartonCountBound = '1';
        form.addEventListener('submit', syncCartonCount);
    }

    syncCartonCount();
}

function initOfferShippingNetPrice() {
    const form = document.getElementById('offer-main-form');
    const field = document.getElementById('shipping_price_gross_field');
    const grossInput = document.getElementById('shipping_price_gross');
    const grossReal = document.getElementById('shipping_price_gross_real');
    const method = document.getElementById('shipping_method');

    if (!form || !field || !grossInput || !method) {
        return;
    }

    const netInput = document.getElementById('shipping_price_net');

    if (!netInput) {
        return;
    }

    // Gespeichert ist der Bruttopreis, eingegeben wird netto.
    if (netInput.dataset.netShippingBound !== '1') {
        const savedGross = window.parseGermanNumber(grossInput.value);

        netInput.value = Number.isFinite(savedGross)
            ? window.formatGermanNumber(String(Math.round(savedGross / 1.19 * 100) / 100))
            : '';
    }

    function syncNetToGross() {
        const isDelivery = method.value === 'Lieferung';

        netInput.classList.toggle('csp-hidden', !isDelivery);
        netInput.disabled = !isDelivery;

        if (!isDelivery) {
            netInput.value = '';
            grossInput.value = '';
            if (grossReal) grossReal.value = '';
            return;
        }

        const netValue = window.parseGermanNumber(netInput.value);
        const grossValue = Number.isFinite(netValue)
            ? (Math.round((netValue * 1.19 + Number.EPSILON) * 100) / 100).toFixed(2)
            : '';

        grossInput.value = grossValue;
        if (grossReal) grossReal.value = grossValue;
    }

    if (netInput.dataset.netShippingBound !== '1') {
        netInput.dataset.netShippingBound = '1';
        netInput.addEventListener('input', syncNetToGross);
        netInput.addEventListener('change', syncNetToGross);
    }

    if (method.dataset.netShippingBound !== '1') {
        method.dataset.netShippingBound = '1';
        method.addEventListener('input', syncNetToGross);
        method.addEventListener('change', syncNetToGross);
    }

    if (form.dataset.netShippingBound !== '1') {
        form.dataset.netShippingBound = '1';
        form.addEventListener('submit', syncNetToGross);
    }

    syncNetToGross();
}

function extendErrorToastLifetime() {
    document.querySelectorAll('.premium-toast.error:not([data-extended-lifetime="1"])').forEach((toast) => {
        const replacement = toast.cloneNode(true);
        replacement.dataset.extendedLifetime = '1';
        toast.replaceWith(replacement);

        const closeButton = replacement.querySelector('.premium-toast-close');
        let removed = false;

        function removeReplacement() {
            if (removed || !replacement.isConnected) {
                return;
            }

            removed = true;
            replacement.classList.add('csp-toast-out');
            window.setTimeout(() => replacement.remove(), 180);
        }

        closeButton?.addEventListener('click', removeReplacement);
        window.setTimeout(removeReplacement, 15000);
    });
}

function initClickablePreviewRows() {
    document.querySelectorAll('table tbody tr').forEach((row) => {
        if (row.dataset.previewRow === '1') {
            return;
        }

        // Ziel der Zeile: „Vorschau“-Button, sonst ein ausdrücklich markierter
        // Link (data-row-link), z. B. „Bearbeiten“ in der Chargenliste.
        const previewLink = row.querySelector('a[title="Vorschau"]') || row.querySelector('a[data-row-link]');
        if (!previewLink?.href) {
            return;
        }

        row.dataset.previewRow = '1';
        row.tabIndex = 0;
        row.setAttribute('aria-label', previewLink.dataset.rowLink || 'Vorschau öffnen');

        const isInteractiveTarget = (target) => Boolean(target.closest(
            'a, button, form, input, select, textarea, label, [role="button"], [contenteditable="true"]'
        ));

        row.addEventListener('click', (event) => {
            if (isInteractiveTarget(event.target)) {
                return;
            }

            window.location.href = previewLink.href;
        });

        row.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || isInteractiveTarget(event.target)) {
                return;
            }

            event.preventDefault();
            window.location.href = previewLink.href;
        });
    });
}

function initializeDynamicUi() {
    initCleanWarningsPageColors();
    initUnlimitedOfferQuantities();
    initOfferProductOnlyPositions();
    initOfferShippingCartonCount();
    initOfferShippingNetPrice();
    extendErrorToastLifetime();
    initClickablePreviewRows();
}

initializeDynamicUi();

document.addEventListener('DOMContentLoaded', initializeDynamicUi);
document.addEventListener('livewire:navigated', initializeDynamicUi);

new MutationObserver(initializeDynamicUi).observe(document.documentElement, {
    childList: true,
    subtree: true,
});