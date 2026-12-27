(() => {
    'use strict';

    function getOfferRuntimeConfig() {
        return document.getElementById(
            'offer-editor-runtime-config'
        );
    }

    function parseOfferRuntimeJson(key, fallback) {
        const raw = getOfferRuntimeConfig()?.dataset[key];

        if (!raw) {
            return fallback;
        }

        try {
            return JSON.parse(raw);
        } catch (error) {
            console.error(
                `Invalid offer runtime JSON: ${key}`,
                error
            );

            return fallback;
        }
    }

    // ==============================================
    // Offer item pricing, rows and customer note
    // ==============================================

    document.addEventListener('DOMContentLoaded', function () {
            const wrapper = document.getElementById('offer-items');
            const template = document.getElementById('offer-item-template');
            const customer = document.getElementById('customer_id');
            const customerNoteBox = document.getElementById('offer-customer-note');
            const customerNoteText = customerNoteBox?.querySelector('.offer-customer-note-text');
            const totalOutput = document.getElementById('offer-products-total');
            const pricePreviewUrl = getOfferRuntimeConfig()?.dataset.pricePreviewUrl || '';

            function refreshCustomerNote() {
                if (!customer || !customerNoteBox || !customerNoteText) return;

                const selectedOption = customer.querySelector(`option[value="${CSS.escape(customer.value || '')}"]`);
                const note = (selectedOption?.dataset.customerNote || '').trim();

                customerNoteText.textContent = note;
                customerNoteBox.hidden = note === '';
            }

            function getRows() {
                return Array.from(wrapper.querySelectorAll('.offer-item-row'));
            }

            function getRowFields(row) {
                return {
                    product: row.querySelector('select[name*="[product_id]"], select[data-name="product_id"]'),
                    quantity: row.querySelector('input[name*="[quantity]"], input[data-name="quantity"]'),
                    total: row.querySelector('input[name*="[line_total]"], input[data-name="line_total"]'),
                    hint: row.querySelector('.offer-line-total-hint'),
                };
            }

            function rowHasData(row) {
                const { product, quantity } = getRowFields(row);
                return Boolean(product && product.value) || Boolean(quantity && quantity.value);
            }

            function normalizedDecimal(value) {
                let raw = String(value ?? '')
                    .replace(/\s/g, '')
                    .trim();

                if (!raw) return NaN;

                if (raw.includes(',') && raw.includes('.')) {
                    raw = raw.lastIndexOf(',') > raw.lastIndexOf('.')
                        ? raw.replace(/\./g, '').replace(',', '.')
                        : raw.replace(/,/g, '');
                } else {
                    raw = raw.replace(',', '.');
                }

                if (!/^(?:\d+(?:\.\d*)?|\.\d+)$/.test(raw)) {
                    return NaN;
                }

                const parsed = Number(raw);

                return Number.isFinite(parsed)
                    ? parsed
                    : NaN;
            }

            function rowIsComplete(row) {
                const { product, quantity } = getRowFields(row);

                return Boolean(product?.value)
                    && normalizedDecimal(quantity?.value) > 0;
            }

            function priceContext(row) {
                const { product, quantity } = getRowFields(row);

                const amount = normalizedDecimal(quantity?.value);

                return JSON.stringify([
                    customer?.value || '',
                    product?.value || '',
                    Number.isFinite(amount) ? amount : null,
                ]);
            }

            function formatMoney(value) {
                return new Intl.NumberFormat('de-DE', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                }).format(Number(value || 0)) + ' €';
            }

            const manualHint = (row) => row.dataset.automaticTotal
                ? `Preis manuell, automatisch wären es ${formatMoney(row.dataset.automaticTotal)}`
                : 'Preis manuell';

            const automaticHint = (data, amount) => {
                const unitPrice = new Intl.NumberFormat('de-DE', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 5,
                }).format(Number(data.line_total || 0) / amount);

                return `Automatisch ${unitPrice} € je Einheit, ${data.tier_label || 'Preisregel'}. Änderbar.`;
            };

            // Fertige Positionen sind auf dem Handy eingeklappt, 0 € wird rot markiert.
            function refreshRowState(row) {
                const { product, quantity, total } = getRowFields(row);
                const complete = rowIsComplete(row);
                const free = complete && total?.value !== '' && moneyCents(total?.value) === 0;
                const invalid = quantity?.classList.contains('offer-stock-invalid')
                    || row.querySelector('.er') !== null;
                // Beim Feldwechsel ist kurz nichts aktiv, deshalb zählt die Markierung statt activeElement.
                const open = row.dataset.open === '1';
                const name = product?.tomselect?.getItem(product.value)?.textContent
                    || product?.selectedOptions?.[0]?.textContent.split('|')[0].trim()
                    || '';
                const unit = stockUnit(product?.value);

                row.classList.toggle('null', free);
                row.classList.toggle('leer', !rowHasData(row));
                row.classList.toggle('fin', complete && !free && !invalid && !open && total?.value !== '');

                const summary = row.querySelector('.psum');
                if (!summary) return;
                const [title, price] = summary.querySelectorAll('b');
                title.textContent = name;
                price.textContent = formatMoney(moneyCents(total?.value) / 100);
                summary.querySelector('small').textContent = `${formatQuantity(quantity?.value)} ${unit}`.trim()
                    + (total?.dataset.manualOverride === '1' ? ', Preis manuell' : '');
                summary.setAttribute('aria-label', `${name || 'Position'} bearbeiten`);
            }

            const stockLimits = JSON.parse(wrapper.dataset.stockLimits || '{}');
            const shortUnits = { Gramm: 'g', Liter: 'L', 'Stück': 'Stk.' };
            const stockUnit = (id) => shortUnits[stockLimits[id]?.unit] || stockLimits[id]?.unit || '';
            const formatQuantity = (value) => {
                const amount = normalizedDecimal(value);
                return Number.isFinite(amount)
                    ? new Intl.NumberFormat('de-DE', { maximumFractionDigits: 3 }).format(amount)
                    : '';
            };

            const freeRows = () => getRows().filter((row) => rowIsComplete(row)
                && moneyCents(getRowFields(row).total?.value) === 0);

            function refreshSummaryBar(totalText) {
                const bar = document.getElementById('obt');
                const warning = document.getElementById('nul');
                const free = getRows().filter((row) => row.classList.contains('null')).length;
                const count = getRows().filter(rowIsComplete).length;

                if (bar) {
                    bar.querySelector('small').textContent = `${count} ${count === 1 ? 'Position' : 'Positionen'}`;
                    bar.querySelector('b').textContent = totalText;
                    bar.classList.toggle('bad', free > 0);
                }

                if (warning) {
                    warning.hidden = free === 0;
                    warning.querySelector('span').textContent = free === 1
                        ? '1 Position hat den Preis 0 €.'
                        : `${free} Positionen haben den Preis 0 €.`;
                }
            }

            const vatCheckbox = document.getElementById('vat_enabled');
            const vatSummary = document.getElementById('offer-vat-summary');
            const vatOutput = document.getElementById('offer-vat-total');
            const shippingSummary = document.getElementById('offer-shipping-summary');
            const shippingOutput = document.getElementById('offer-shipping-total');
            const documentTotal = document.getElementById('offer-document-total');
            const shippingMethod = document.getElementById('shipping_method');
            const shippingPrice = document.getElementById('shipping_price_gross');

            function moneyCents(value) {
                const amount = normalizedDecimal(value);

                return Number.isFinite(amount) && amount >= 0
                    ? Math.round((amount + Number.EPSILON) * 100)
                    : 0;
            }

            function updateGrandTotal() {
                const goodsCents = getRows().reduce((sum, row) => {
                    if (!rowIsComplete(row)) return sum;

                    const field = getRowFields(row).total;

                    return sum + moneyCents(field?.value);
                }, 0);

                const vatEnabled = Boolean(vatCheckbox?.checked);

                const vatCents = vatEnabled
                    ? Math.round(goodsCents * 19 / 100)
                    : 0;

                const shippingCents = shippingMethod?.value === 'Lieferung'
                    ? moneyCents(shippingPrice?.value)
                    : 0;

                if (totalOutput) {
                    totalOutput.textContent = formatMoney(goodsCents / 100);
                }

                if (vatOutput) {
                    vatOutput.textContent = formatMoney(vatCents / 100);
                }

                if (vatSummary) {
                    vatSummary.classList.toggle('csp-hidden', !vatEnabled);
                }

                if (shippingOutput) {
                    shippingOutput.textContent = formatMoney(shippingCents / 100);
                }

                if (shippingSummary) {
                    shippingSummary.classList.toggle('csp-hidden', shippingCents <= 0);
                }

                const totalText = formatMoney((goodsCents + vatCents + shippingCents) / 100);

                if (documentTotal) {
                    documentTotal.textContent = totalText;
                }

                getRows().forEach(refreshRowState);
                refreshSummaryBar(totalText);
            }

            vatCheckbox?.addEventListener('change', updateGrandTotal);
            shippingMethod?.addEventListener('change', updateGrandTotal);
            shippingPrice?.addEventListener('input', updateGrandTotal);
            shippingPrice?.addEventListener('change', updateGrandTotal);

            // Die vorhandene Versandlogik kann den Bruttowert
            // über ein dynamisch erzeugtes Nettofeld aktualisieren.
            const syncShippingSummary = (event) => {
                if ([
                    'shipping_price_net',
                    'shipping_price_gross',
                    'shipping_method',
                ].includes(event.target?.id)) {
                    queueMicrotask(updateGrandTotal);
                }
            };

            document.addEventListener('input', syncShippingSummary);
            document.addEventListener('change', syncShippingSummary);

            function markInitialState(row) {
                if (row.dataset.priceStateInitialized === '1') return;
                const { product, quantity, total } = getRowFields(row);
                row.dataset.priceStateInitialized = '1';
                row.dataset.initialProduct = product?.value || '';
                row.dataset.initialQuantity = String(
                    normalizedDecimal(quantity?.value)
                );
                row.dataset.priceContext = priceContext(row);
                row.dataset.initialTotal = total?.value || '';
                row.dataset.keepSavedTotal = total?.value !== '' ? '1' : '0';
                if (total) total.dataset.manualOverride = '0';
            }

            function setWaitingState(row) {
                const { hint } = getRowFields(row);
                delete row.dataset.automaticTotal;

                if (hint) {
                    hint.textContent = !customer?.value && rowHasData(row)
                        ? 'Kunde auswählen, damit der Preis berechnet wird.'
                        : '';
                }
            }

            async function refreshAutomaticPrice(row, forceOverwrite = false) {
                const { product, quantity, total, hint } = getRowFields(row);
                if (!product || !quantity || !total) return;

                markInitialState(row);

                const amount = normalizedDecimal(quantity.value);

                // Bereits laufende Preisabfragen immer entwerten.
                const requestId = String(
                    Number(row.dataset.priceRequestId || 0) + 1
                );

                row.dataset.priceRequestId = requestId;

                if (!customer?.value || !product.value || !(amount > 0)) {
                    total.value = '';
                    total.dataset.manualOverride = '0';
                    row.dataset.keepSavedTotal = '0';

                    setWaitingState(row);
                    updateGrandTotal();

                    return;
                }

                const requestedContext = priceContext(row);

                const isCurrentRequest = () =>
                    row.isConnected
                    && row.dataset.priceRequestId === requestId
                    && priceContext(row) === requestedContext;

                try {
                    const url = new URL(pricePreviewUrl, window.location.origin);
                    url.searchParams.set('customer_id', customer.value);
                    url.searchParams.set('product_id', product.value);
                    url.searchParams.set('quantity', String(amount));

                    const response = await fetch(url.toString(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                    });

                    if (response.status === 422) {
                        const failure = await response.json();
                        if (!isCurrentRequest()) return;
                        delete row.dataset.automaticTotal;
                        if (hint) hint.textContent = failure.errors?.items?.[0] || 'Für diese Auswahl ist kein gültiger Preis hinterlegt.';
                        if (row.dataset.keepSavedTotal !== '1') {
                            total.value = '';
                            total.dataset.manualOverride = '0';
                        }
                        updateGrandTotal();
                        return;
                    }
                    if (!response.ok) throw new Error('Preis konnte nicht berechnet werden.');

                    const data = await response.json();
                    if (!isCurrentRequest()) return;

                    const automaticTotal = Number(data.line_total || 0);
                    row.dataset.automaticTotal = String(automaticTotal);

                    const savedTotal = row.dataset.keepSavedTotal === '1' && row.dataset.initialTotal !== ''
                        ? normalizedDecimal(row.dataset.initialTotal)
                        : null;

                    const shouldKeepSavedTotal = Number.isFinite(savedTotal)
                        && product.value === row.dataset.initialProduct
                        && String(amount) === row.dataset.initialQuantity
                        && !forceOverwrite;

                    if (shouldKeepSavedTotal) {
                        total.value = Number(savedTotal).toFixed(2);
                        const differs = Math.abs(Number(savedTotal) - automaticTotal) > 0.004;
                        total.dataset.manualOverride = differs ? '1' : '0';
                        if (hint) {
                            hint.textContent = differs ? manualHint(row) : automaticHint(data, amount);
                        }
                    } else if (total.dataset.manualOverride !== '1') {
                        total.value = automaticTotal.toFixed(2);
                        total.dataset.manualOverride = '0';
                        row.dataset.keepSavedTotal = '0';
                        if (hint) hint.textContent = automaticHint(data, amount);
                    }

                    updateGrandTotal();
                } catch (error) {
                    if (!isCurrentRequest()) return;
                    delete row.dataset.automaticTotal;
                    if (hint) hint.textContent = 'Automatischer Preis konnte nicht geladen werden. Bitte erneut prüfen; ohne gültigen Preis ist kein Verkauf möglich.';
                    updateGrandTotal();
                }
            }

            function reindexRows() {
                getRows().forEach((row, index) => {
                    row.querySelectorAll('[data-name], select[name], input[name]').forEach((field) => {
                        const key = field.dataset.name || field.name.match(/\[(product_id|quantity|line_total)\]/)?.[1];
                        if (key) field.name = `items[${index}][${key}]`;
                    });
                });
            }

            function addEmptyRow() {
                wrapper.appendChild(template.content.cloneNode(true));
                reindexRows();
                bindRowEvents();
            }

            function ensureTrailingEmptyRow() {
                const rows = getRows();
                const lastRow = rows[rows.length - 1];
                if (!lastRow || rowIsComplete(lastRow)) addEmptyRow();
            }

            function removeExtraEmptyRows() {
                const rows = getRows();
                rows.forEach((row, index) => {
                    if (index !== rows.length - 1 && !rowHasData(row) && rows.length > 1) row.remove();
                });
                reindexRows();
            }

            function bindRowEvents() {
                getRows().forEach((row) => {
                    markInitialState(row);

                    if (row.dataset.pricingEventsBound === '1') {
                        return;
                    }

                    row.dataset.pricingEventsBound = '1';
                    const { product, quantity, total, hint } = getRowFields(row);
                    const removeButton = row.querySelector('.remove-offer-item');

                    [product, quantity].forEach((field) => {
                        if (!field || field.dataset.autoBound === '1') return;
                        field.dataset.autoBound = '1';

                        const changed = function () {
                            const context = priceContext(row);

                            // Eine reine Zahlenformatierung ist kein Preiswechsel.
                            if (row.dataset.priceContext === context) {
                                updateGrandTotal();
                                return;
                            }

                            row.dataset.priceContext = context;
                            row.dataset.keepSavedTotal = '0';

                            if (total) {
                                total.dataset.manualOverride = '0';

                                // Der Preis des alten Produkts darf nicht bleiben.
                                total.value = '';
                            }

                            updateGrandTotal();
                            refreshAutomaticPrice(row, true);

                            ensureTrailingEmptyRow();
                            removeExtraEmptyRows();
                        };

                        field.addEventListener('change', changed);
                        field.addEventListener('input', changed);
                    });

                    if (total && total.dataset.totalBound !== '1') {
                        total.dataset.totalBound = '1';
                        total.addEventListener('input', function () {
                            total.dataset.manualOverride = '1';
                            row.dataset.keepSavedTotal = '0';
                            if (hint) hint.textContent = manualHint(row);
                            updateGrandTotal();
                        });
                    }

                    if (removeButton && removeButton.dataset.autoBound !== '1') {
                        removeButton.dataset.autoBound = '1';
                        removeButton.addEventListener('click', function () {
                            if (getRows().length > 1) {
                                row.remove();
                                reindexRows();
                                ensureTrailingEmptyRow();
                                removeExtraEmptyRows();
                                updateGrandTotal();
                            }
                        });
                    }

                    setWaitingState(row);
                    if (rowIsComplete(row) && customer?.value) refreshAutomaticPrice(row, false);
                });
            }

            if (customer && customer.dataset.priceBound !== '1') {
                customer.dataset.priceBound = '1';
                customer.addEventListener('change', function () {
                    refreshCustomerNote();

                    getRows().forEach((row) => {
                        const context = priceContext(row);

                        if (row.dataset.priceContext === context) {
                            return;
                        }

                        row.dataset.priceContext = context;
                        row.dataset.keepSavedTotal = '0';

                        const total = getRowFields(row).total;

                        if (total) {
                            total.dataset.manualOverride = '0';
                            total.value = '';
                        }

                        refreshAutomaticPrice(row, true);
                    });

                    updateGrandTotal();
                });
            }

            // Handy: Position auf- und zuklappen.
            wrapper.addEventListener('click', (event) => {
                const summary = event.target.closest('.psum');
                if (!summary) return;
                const row = summary.closest('.offer-item-row');
                row.dataset.open = '1';
                refreshRowState(row);
                getRowFields(row).quantity?.focus();
            });
            wrapper.addEventListener('focusin', (event) => {
                const row = event.target.closest('.offer-item-row');
                if (row) row.dataset.open = '1';
            });
            wrapper.addEventListener('focusout', (event) => {
                const row = event.target.closest('.offer-item-row');
                if (!row) return;
                window.setTimeout(() => {
                    if (row.contains(document.activeElement)) return;
                    delete row.dataset.open;
                    updateGrandTotal();
                }, 150);
            });
            wrapper.addEventListener('offer:stock', updateGrandTotal);

            // Positionen mit 0 € nur nach Rückfrage speichern.
            const form = document.getElementById('offer-main-form');
            form?.addEventListener('submit', (event) => {
                const free = freeRows().length;
                if (event.defaultPrevented || free === 0 || form.dataset.freeConfirmed === '1') return;
                const submitter = event.submitter || undefined;
                event.preventDefault();
                window.erpAsk({
                    title: free === 1 ? '1 Position mit 0 € speichern?' : `${free} Positionen mit 0 € speichern?`,
                    text: 'Bitte prüfe die Preise der rot markierten Positionen.',
                    ok: 'Trotzdem speichern',
                    cancel: 'Preise prüfen',
                    danger: true,
                }).then((confirmed) => {
                    if (!confirmed) {
                        freeRows()[0]?.scrollIntoView({ block: 'center' });
                        return;
                    }
                    form.dataset.freeConfirmed = '1';
                    form.requestSubmit(submitter);
                });
            });

            refreshCustomerNote();
            bindRowEvents();
            reindexRows();
            ensureTrailingEmptyRow();
            removeExtraEmptyRows();
            updateGrandTotal();
        });

    // ==============================================
    // Shipping visibility
    // ==============================================

    document.addEventListener('DOMContentLoaded', function () {
            const method = document.getElementById('shipping_method');
            const priceField = document.getElementById('shipping_price_gross_field');
            const priceInput = document.getElementById('shipping_price_gross');

            function syncShippingPrice() {
                if (!method || !priceField || !priceInput) {
                    return;
                }

                const isDelivery = method.value === 'Lieferung';

                priceField.classList.toggle('csp-hidden', !isDelivery);
                priceInput.disabled = !isDelivery;

                if (!isDelivery) {
                    priceInput.value = '';
                }
            }

            if (method) {
                method.addEventListener('change', syncShippingPrice);
                syncShippingPrice();
            }
        });

    // ==============================================
    // Category/product filtering
    // ==============================================

    document.addEventListener('DOMContentLoaded', function () {
            const offerCategories = parseOfferRuntimeJson(
                'offerCategories',
                []
            );

            const productCategoryMap = parseOfferRuntimeJson(
                'productCategoryMap',
                {}
            );

            function isProductSelect(select) {
                const name = select.getAttribute('name') || '';
                return name.includes('product_id') || name.includes('[product]');
            }

            function getFieldWrapper(element) {
                return element.closest('.f')
                    || element.closest('.form-group')
                    || element.parentElement;
            }

            function getPositionRow(productSelect) {
                return productSelect.closest('[data-position-row]')
                    || productSelect.closest('.product-position-row')
                    || productSelect.closest('.offer-position-row')
                    || productSelect.closest('.position-row')
                    || productSelect.closest('.premium-form-grid')
                    || productSelect.closest('.premium-card')
                    || productSelect.parentElement;
            }

            function buildCategoryField() {
                const wrapper = document.createElement('div');
                wrapper.className = 'premium-form-field offer-category-filter-field';

                const label = document.createElement('label');
                label.textContent = 'Kategorie';

                const select = document.createElement('select');
                select.className = 'premium-select offer-category-select';
                select.setAttribute('data-offer-category-select', '1');

                const emptyOption = document.createElement('option');
                emptyOption.value = '';
                emptyOption.textContent = 'Kategorie auswählen';
                select.appendChild(emptyOption);

                offerCategories.forEach((category) => {
                    const option = document.createElement('option');
                    option.value = category.id;
                    option.textContent = category.name;
                    select.appendChild(option);
                });

                wrapper.appendChild(label);
                wrapper.appendChild(select);

                return wrapper;
            }

            function rememberOriginalOptions(productSelect) {
                if (productSelect.dataset.originalOptionsSaved === '1') {
                    return;
                }

                productSelect.dataset.originalOptionsSaved = '1';

                const options = Array.from(productSelect.options).map((option) => ({
                    value: option.value,
                    text: option.textContent,
                    selected: option.selected,
                    disabled: option.disabled,
                }));

                productSelect.dataset.originalOptions = JSON.stringify(options);
            }

            function getOriginalOptions(productSelect) {
                rememberOriginalOptions(productSelect);

                try {
                    return JSON.parse(productSelect.dataset.originalOptions || '[]');
                } catch (e) {
                    return [];
                }
            }

            function setProductDisabled(productSelect, disabled) {
                productSelect.disabled = disabled;

                if (productSelect.tomselect) {
                    if (disabled) {
                        productSelect.tomselect.disable();
                    } else {
                        productSelect.tomselect.enable();
                    }
                }
            }

            function clearTomSelect(productSelect) {
                if (!productSelect.tomselect) {
                    return false;
                }

                productSelect.tomselect.clear(true);
                productSelect.tomselect.clearOptions();

                return true;
            }

            function addTomSelectOption(productSelect, option) {
                if (!productSelect.tomselect) {
                    return;
                }

                productSelect.tomselect.addOption({
                    value: option.value,
                    text: option.text,
                });
            }

            function refreshTomSelect(productSelect) {
                if (!productSelect.tomselect) {
                    return;
                }

                productSelect.tomselect.refreshOptions(false);
                productSelect.tomselect.refreshItems();
            }

            function chooseCategoryForExistingProduct(productSelect, categorySelect) {
                if (categorySelect.value || !productSelect.value) {
                    return;
                }

                const categories = productCategoryMap[String(productSelect.value)] || [];

                if (categories.length > 0) {
                    categorySelect.value = String(categories[0]);
                }
            }

            function filterProducts(productSelect, categorySelect, resetProduct = true) {
                const categoryId = categorySelect.value;
                const currentValue = resetProduct ? '' : productSelect.value;
                const originalOptions = getOriginalOptions(productSelect);

                const hasTomSelect = clearTomSelect(productSelect);

                productSelect.innerHTML = '';

                if (!categoryId) {
                    const placeholder = document.createElement('option');
                    placeholder.value = '';
                    placeholder.textContent = 'Erst Kategorie auswählen';
                    productSelect.appendChild(placeholder);

                    if (hasTomSelect) {
                        addTomSelectOption(productSelect, {
                            value: '',
                            text: 'Erst Kategorie auswählen',
                        });
                    }

                    productSelect.value = '';
                    refreshTomSelect(productSelect);
                    setProductDisabled(productSelect, true);

                    return;
                }

                originalOptions.forEach((option) => {
                    const isEmpty = option.value === '';
                    const categories = productCategoryMap[String(option.value)] || [];
                    const allowed = isEmpty || categories.includes(String(categoryId));

                    if (!allowed) {
                        return;
                    }

                    const newOption = document.createElement('option');
                    newOption.value = option.value;
                    newOption.textContent = isEmpty ? 'Produkt auswählen' : option.text;
                    newOption.disabled = option.disabled;

                    if (!resetProduct && option.value === currentValue) {
                        newOption.selected = true;
                    }

                    productSelect.appendChild(newOption);

                    if (hasTomSelect) {
                        addTomSelectOption(productSelect, {
                            value: option.value,
                            text: isEmpty ? 'Produkt auswählen' : option.text,
                        });
                    }
                });

                setProductDisabled(productSelect, false);

                if (resetProduct) {
                    productSelect.value = '';

                    if (productSelect.tomselect) {
                        productSelect.tomselect.clear(true);
                    }
                } else {
                    productSelect.value = currentValue;

                    if (productSelect.tomselect && currentValue) {
                        productSelect.tomselect.setValue(currentValue, true);
                    }
                }

                refreshTomSelect(productSelect);
                productSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }

            function enhanceProductSelect(productSelect) {
                if (!productSelect || productSelect.dataset.categoryFilterEnhanced === '1') {
                    return;
                }

                rememberOriginalOptions(productSelect);

                const productField = getFieldWrapper(productSelect);
                if (!productField || !productField.parentElement) {
                    return;
                }

                let categoryField = productField.parentElement.querySelector('.offer-category-filter-field');

                if (!categoryField) {
                    categoryField = buildCategoryField();
                    productField.parentElement.insertBefore(categoryField, productField);
                }

                const categorySelect = categoryField.querySelector('[data-offer-category-select]');

                productSelect.dataset.categoryFilterEnhanced = '1';

                const row = getPositionRow(productSelect);
                if (row) {
                    row.classList.add('offer-category-product-row');
                }

                chooseCategoryForExistingProduct(productSelect, categorySelect);

                categorySelect.addEventListener('change', function () {
                    filterProducts(productSelect, categorySelect, true);
                });

                filterProducts(productSelect, categorySelect, false);
            }

            function enhanceAll() {
                document.querySelectorAll('select').forEach((select) => {
                    if (isProductSelect(select)) {
                        enhanceProductSelect(select);
                    }
                });
            }

            enhanceAll();

            const observer = new MutationObserver(function () {
                enhanceAll();
            });

            observer.observe(document.body, {
                childList: true,
                subtree: true,
            });
        });

    // ==============================================
    // Shipping hidden field synchronization
    // ==============================================

    document.addEventListener('DOMContentLoaded', function () {
            const methodVisible = document.getElementById('shipping_method');
            const priceVisible = document.getElementById('shipping_price_gross');
            const methodReal = document.getElementById('shipping_method_real');
            const priceReal = document.getElementById('shipping_price_gross_real');

            function syncShippingHiddenFields() {
                if (!methodVisible || !methodReal) {
                    return;
                }

                methodReal.value = methodVisible.value || '';

                if (priceReal) {
                    if (methodVisible.value === 'Lieferung' && priceVisible) {
                        priceReal.value = priceVisible.value || '';
                    } else {
                        priceReal.value = '';
                    }
                }
            }

            if (methodVisible) {
                methodVisible.addEventListener('change', syncShippingHiddenFields);
                methodVisible.addEventListener('input', syncShippingHiddenFields);
            }

            if (priceVisible) {
                priceVisible.addEventListener('change', syncShippingHiddenFields);
                priceVisible.addEventListener('input', syncShippingHiddenFields);
            }

            document.querySelectorAll('form').forEach(function (form) {
                form.addEventListener('submit', syncShippingHiddenFields);
            });

            syncShippingHiddenFields();
        });

    // ==============================================
    // Create-only required field validation
    // ==============================================

    document.addEventListener('DOMContentLoaded', function () {
            const runtimeConfig = getOfferRuntimeConfig();

            if (runtimeConfig?.dataset.requiredValidation !== '1') {
                return;
            }

            const form = document.getElementById('offer-main-form');

            if (!form) {
                return;
            }

            const getFieldContainer = (field) => field?.closest('.f') || field?.parentElement || null;

            function getVisualField(field) {
                if (!field) {
                    return null;
                }

                if (field.tomselect?.wrapper) {
                    return field.tomselect.wrapper;
                }

                const wrapper = field.closest('.ts-wrapper');
                return wrapper || field;
            }

            function clearFieldError(field) {
                if (!field) {
                    return;
                }

                const visual = getVisualField(field);
                const container = getFieldContainer(field);

                visual?.classList.remove('offer-required-invalid');
                field.classList.remove('offer-required-invalid');
                container?.classList.remove('offer-required-field-invalid');

                const message = container?.querySelector('.offer-required-message[data-client-required="1"]');
                message?.remove();
            }

            function setFieldError(field, message) {
                if (!field) {
                    return;
                }

                clearFieldError(field);

                const visual = getVisualField(field);
                const container = getFieldContainer(field);

                visual?.classList.add('offer-required-invalid');
                field.classList.add('offer-required-invalid');
                container?.classList.add('offer-required-field-invalid');

                // Der allgemeine Browserhinweis am selben Feld wäre doppelt.
                container?.querySelectorAll('.er[data-client]').forEach((element) => element.remove());

                if (container && message) {
                    const error = document.createElement('div');
                    error.className = 'er offer-required-message';
                    error.dataset.clientRequired = '1';
                    error.textContent = message;
                    container.appendChild(error);
                }
            }

            function valuePresent(field) {
                return Boolean(field && String(field.value ?? '').trim() !== '');
            }

            function positiveNumber(field) {
                if (!valuePresent(field)) {
                    return false;
                }

                const parser = window.parseGermanNumber || ((value) => Number.parseFloat(String(value).replace(',', '.')));
                const parsed = parser(field.value);

                return Number.isFinite(parsed) && parsed > 0;
            }

            function clearAllClientErrors() {
                document
                    .querySelectorAll('.offer-required-invalid')
                    .forEach((element) => element.classList.remove('offer-required-invalid'));

                document
                    .querySelectorAll('.offer-required-field-invalid')
                    .forEach((element) => element.classList.remove('offer-required-field-invalid'));

                document
                    .querySelectorAll('.offer-required-message[data-client-required="1"]')
                    .forEach((element) => element.remove());
            }

            function validateOfferForm() {
                clearAllClientErrors();

                const invalidFields = [];

                const requireValue = (field, message) => {
                    if (!valuePresent(field)) {
                        setFieldError(field, message);
                        invalidFields.push(field);
                        return false;
                    }

                    return true;
                };

                const customer = document.getElementById('customer_id');
                const template = document.getElementById('template_type');
                const shippingMethod = document.getElementById('shipping_method');

                requireValue(customer, 'Bitte Kunde auswählen.');
                requireValue(template, 'Bitte PDF-Vorlage auswählen.');
                requireValue(shippingMethod, 'Bitte Versandart auswählen.');

                if (shippingMethod?.value === 'Lieferung') {
                    const cartonCount = document.getElementById('carton_count');

                    if (!positiveNumber(cartonCount)) {
                        setFieldError(cartonCount, 'Bitte Anzahl Kartons eingeben.');
                        invalidFields.push(cartonCount);
                    }
                }

                const rows = Array.from(document.querySelectorAll('#offer-items .offer-item-row'));
                let completePositions = 0;
                const partialRows = [];

                rows.forEach((row) => {
                    const product = row.querySelector('select[name*="[product_id]"], select[data-name="product_id"]');
                    const quantity = row.querySelector('input[name*="[quantity]"], input[data-name="quantity"]');

                    const hasProduct = valuePresent(product);
                    const hasQuantity = valuePresent(quantity);

                    if (!hasProduct && !hasQuantity) {
                        return;
                    }

                    partialRows.push({ product, quantity, hasProduct, hasQuantity });

                    if (hasProduct && positiveNumber(quantity)) {
                        completePositions += 1;
                        return;
                    }

                    if (!hasProduct) {
                        setFieldError(product, 'Bitte Produkt auswählen.');
                        invalidFields.push(product);
                    }

                    if (!positiveNumber(quantity)) {
                        setFieldError(quantity, 'Bitte Menge/Gewicht größer als 0 eingeben.');
                        invalidFields.push(quantity);
                    }
                });

                if (completePositions === 0 && partialRows.length === 0) {
                    const firstRow = rows[0];
                    const firstProduct = firstRow?.querySelector('select[name*="[product_id]"], select[data-name="product_id"]');
                    const firstQuantity = firstRow?.querySelector('input[name*="[quantity]"], input[data-name="quantity"]');

                    setFieldError(firstProduct, 'Bitte mindestens ein Produkt auswählen.');
                    setFieldError(firstQuantity, 'Bitte Menge/Gewicht eingeben.');

                    if (firstProduct) invalidFields.push(firstProduct);
                    if (firstQuantity) invalidFields.push(firstQuantity);
                }

                return invalidFields;
            }

            form.addEventListener('submit', function (event) {
                const invalidFields = validateOfferForm();

                if (invalidFields.length === 0) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();

                const firstInvalid = invalidFields.find(Boolean);
                const firstContainer = getFieldContainer(firstInvalid) || getVisualField(firstInvalid);

                firstContainer?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center',
                });
            }, true);

            document.addEventListener('input', function (event) {
                const field = event.target;

                if (!(field instanceof HTMLInputElement) && !(field instanceof HTMLSelectElement)) {
                    return;
                }

                if (
                    field.id === 'customer_id'
                    || field.id === 'template_type'
                    || field.id === 'shipping_method'
                    || field.id === 'carton_count'
                    || field.name?.includes('[product_id]')
                    || field.name?.includes('[quantity]')
                    || field.dataset.name === 'product_id'
                    || field.dataset.name === 'quantity'
                ) {
                    clearFieldError(field);
                }
            }, true);

            document.addEventListener('change', function (event) {
                const field = event.target;

                if (!(field instanceof HTMLInputElement) && !(field instanceof HTMLSelectElement)) {
                    return;
                }

                clearFieldError(field);
            }, true);
        });

})();
