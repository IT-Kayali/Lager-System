(() => {
    'use strict';

    function toMilli(value) {
        let raw = String(value ?? '').replace(/\s/g, '');

        if (raw.includes(',') && raw.includes('.')) {
            raw = raw.lastIndexOf(',') > raw.lastIndexOf('.')
                ? raw.replace(/\./g, '').replace(',', '.')
                : raw.replace(/,/g, '');
        } else {
            raw = raw.replace(',', '.');
        }

        if (!/^(?:\d+(?:\.\d{0,3})?|\.\d{1,3})$/.test(raw)) {
            return null;
        }

        const amount = Math.round(Number(raw) * 1000);

        return Number.isSafeInteger(amount) ? amount : null;
    }

    function totals(rows) {
        const sums = new Map();

        for (const { id, quantity } of rows) {
            if (id && quantity !== null) {
                sums.set(id, (sums.get(id) || 0) + quantity);
            }
        }

        return sums;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { toMilli, totals };
    }

    if (typeof document === 'undefined') return;

    document.addEventListener('DOMContentLoaded', () => {
        const wrapper = document.getElementById('offer-items');
        const form = document.getElementById('offer-main-form');

        if (!wrapper || !form) return;

        let stock = JSON.parse(wrapper.dataset.stockLimits || '{}');
        let timer;
        let pending;
        let sequence = 0;

        const fmt = new Intl.NumberFormat('de-DE', {
            maximumFractionDigits: 3
        });

        function rows() {
            return [...wrapper.querySelectorAll('.offer-item-row')]
                .map(row => {
                    const product = row.querySelector(
                        'select[name*="[product_id]"], select[data-name="product_id"]'
                    );

                    const input = row.querySelector(
                        'input[name*="[quantity]"], input[data-name="quantity"]'
                    );

                    return {
                        id: product?.value || '',
                        input,
                        quantity: toMilli(input?.value)
                    };
                })
                .filter(row => row.input);
        }

        function validate() {
            const current = rows();
            const sums = totals(current);
            let firstInvalid = null;

            for (const { id, input, quantity } of current) {
                const info = stock[id];
                const limit = info?.max;
                let message = '';
                let error = false;

                if (id) {
                    if (!Number.isSafeInteger(limit)) {
                        error = true;
                        message = 'Bestand konnte nicht ermittelt werden.';
                    } else {
                        const other = (sums.get(id) || 0) - (quantity || 0);
                        const allowed = Math.max(0, limit - other);

                        message = `Maximal verkaufbar: ${fmt.format(allowed / 1000)} ${info.unit}`;

                        if (input.value.trim() &&
                            (quantity === null || quantity <= 0)) {
                            error = true;
                            message = 'Bitte eine positive Menge mit maximal drei Nachkommastellen eingeben.';
                        } else if ((sums.get(id) || 0) > limit) {
                            error = true;
                            message = `Nicht genügend Bestand! ${message}.`;
                        }
                    }
                }

                input.classList.toggle('offer-stock-invalid', error);

                if (error) {
                    input.setAttribute('aria-invalid', 'true');
                    firstInvalid ||= input;
                } else if (!input.classList.contains('offer-required-invalid')) {
                    input.removeAttribute('aria-invalid');
                }

                const field = input.closest('.premium-form-field');

                let hint = field?.querySelector('.offer-stock-message');

                if (!message) {
                    hint?.remove();
                    continue;
                }

                if (!hint && field) {
                    hint = document.createElement('div');
                    hint.className = 'offer-stock-message';
                    hint.setAttribute('aria-live', 'polite');
                    field.appendChild(hint);
                }

                if (hint) {
                    hint.classList.toggle('is-error', error);
                    if (hint.textContent !== message) {
                        hint.textContent = message;
                    }
                }
            }

            return firstInvalid;
        }

        async function refresh() {
            const ids = [...new Set(
                rows().map(row => row.id).filter(Boolean)
            )];

            const request = ++sequence;
            pending?.abort();

            if (!ids.length) {
                validate();
                return;
            }

            const controller = new AbortController();
            pending = controller;

            try {
                const next = {};

                for (let offset = 0; offset < ids.length; offset += 100) {
                    const url = new URL(
                        wrapper.dataset.stockPreviewUrl,
                        location.href
                    );

                    for (const id of ids.slice(offset, offset + 100)) {
                        url.searchParams.append('product_ids[]', id);
                    }

                    if (wrapper.dataset.stockOfferId) {
                        url.searchParams.set(
                            'offer_id',
                            wrapper.dataset.stockOfferId
                        );
                    }

                    const response = await fetch(url, {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                        cache: 'no-store'
                    });

                    if (!response.ok) {
                        throw new Error('Bestandsabfrage fehlgeschlagen');
                    }

                    const data = await response.json();
                    Object.assign(next, data.stock);
                }

                if (request !== sequence) return;

                for (const id of ids) delete stock[id];

                Object.assign(stock, next);
                validate();

            } catch (error) {
                if (error.name !== 'AbortError' && request === sequence) {
                    console.warn('Bestandsaktualisierung fehlgeschlagen.', error);
                }
            }
        }

        function schedule() {
            validate();
            clearTimeout(timer);
            timer = setTimeout(refresh, 300);
        }

        wrapper.addEventListener('input', validate);
        wrapper.addEventListener('change', schedule);

        wrapper.addEventListener('click', event => {
            if (event.target.closest('.remove-offer-item')) {
                queueMicrotask(schedule);
            }
        });

        new MutationObserver(records => {
            const changed = records.some(record =>
                [...record.addedNodes, ...record.removedNodes]
                    .some(node =>
                        node.nodeType === 1 &&
                        node.matches('.offer-item-row')
                    )
            );

            if (changed) schedule();
        }).observe(wrapper, { childList: true });

        form.addEventListener('submit', event => {
            const invalid = validate();

            if (invalid) {
                event.preventDefault();
                invalid.focus();
            }
        }, true);

        window.addEventListener('focus', refresh);

        setInterval(() => {
            if (!document.hidden) refresh();
        }, 5000);

        schedule();
    });
})();
