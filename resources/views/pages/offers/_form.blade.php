@php
    $unitLabels = ['gram' => 'g', 'liter' => 'L', 'piece' => 'Stk.'];

    $oldItems = old('items');
    $itemsForForm = $oldItems ? collect($oldItems) : collect($formItems);
    if ($itemsForForm->isEmpty()) {
        $itemsForForm = collect([['product_id' => '', 'quantity' => '', 'line_total' => '']]);
    }

    $selectedTemplateType = (string) old('template_type', $offer->template_type ?? '');
    $shippingMethodValue = old('shipping_method', $offer->shipping_method ?? '');
    $shippingPriceValue = old('shipping_price_gross', $offer->shipping_price_gross ?? '');

    $defaultVatEnabled = $offer->vat_rate !== null
        ? (int) $offer->vat_rate === 19
        : ($offer->exists && $offer->template_type === 'with_company');
    $vatEnabled = in_array(old('vat_enabled', $defaultVatEnabled), [true, 1, '1'], true);
@endphp

@csrf
<input type="hidden" name="shipping_method" id="shipping_method_real" value="{{ $shippingMethodValue }}">
<input type="hidden" name="shipping_price_gross" id="shipping_price_gross_real" value="{{ $shippingPriceValue }}">
<input type="hidden" name="carton_count" id="carton_count_real" value="{{ old('carton_count', $offer->carton_count ?? '') }}">

<div class="g2">
    <div class="stack">
        <x-section title="Kunde und Dokument">
            <div class="pad fg">
                <x-field label="Kunde" for="customer_id" name="customer_id" full required>
                    <select id="customer_id" name="customer_id" class="in" required>
                        <option value="">Kunde auswählen</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" data-customer-note="{{ $customer->notes }}" @selected((string) old('customer_id', $offer->customer_id ?: request()->integer('customer_id')) === (string) $customer->id)>{{ $customer->customer_number }} — {{ $customer->company_name }} — {{ $customer->group?->name }}</option>
                        @endforeach
                    </select>
                    <div id="offer-customer-note" class="note offer-customer-note" hidden><i class="bi bi-info-circle" aria-hidden="true"></i><span><b>Kundenhinweis</b><br><span class="offer-customer-note-text pw"></span></span></div>
                </x-field>
                <x-field label="PDF-Vorlage" for="template_type" name="template_type" required>
                    <select id="template_type" name="template_type" class="in no-tomselect" required>
                        <option value="">PDF-Vorlage auswählen</option>
                        @foreach ($templates as $value => $label)
                            <option value="{{ $value }}" @selected($selectedTemplateType === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="HelloCash-Rechnungsnummer (optional)" for="hellocash_invoice_number" name="hellocash_invoice_number" hint="Nur intern, erscheint nicht auf PDFs.">
                    <input id="hellocash_invoice_number" name="hellocash_invoice_number" type="text" maxlength="100" autocomplete="off" class="in" value="{{ old('hellocash_invoice_number', $offer->hellocash_invoice_number) }}">
                </x-field>
            </div>
        </x-section>

        <x-section title="Positionen">
            <div class="pad">
                <div class="pos ph0" aria-hidden="true"><span>Produkt</span><span>Menge</span><span>Gesamtpreis</span></div>
                <div id="offer-items"
                    data-stock-preview-url="{{ route('offers.stock-preview') }}"
                    data-stock-offer-id="{{ $offer->exists ? $offer->id : '' }}"
                    data-stock-limits="{{ json_encode($products->mapWithKeys(fn ($product) => [(string) $product->id => $product->offer_editor_stock])) }}">
                    @foreach ($itemsForForm as $index => $item)
                        <div class="pos offer-item-row" role="group" aria-label="Position">
                            <div class="f">
                                <select name="items[{{ $index }}][product_id]" class="in" aria-label="Produkt">
                                    <option value="">Produkt auswählen</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}" @selected((string) ($item['product_id'] ?? '') === (string) $product->id)>{{ $product->name }} | {{ number_format($product->offer_editor_available_stock, 3, ',', '.') }} {{ $unitLabels[$product->unit] ?? $product->unit }} verkaufbar</option>
                                    @endforeach
                                </select>
                                <p class="hint num offer-stock-message" aria-live="polite"></p>
                                @foreach (['product_id', 'quantity', 'line_total'] as $itemField)
                                    @error("items.$index.$itemField")<p class="er" role="alert">{{ $message }}</p>@enderror
                                @endforeach
                            </div>
                            <div class="f"><input name="items[{{ $index }}][quantity]" type="number" step="0.01" min="0.01" class="in num right" value="{{ $item['quantity'] ?? '' }}" placeholder="Menge" aria-label="Menge"></div>
                            <div class="f"><input name="items[{{ $index }}][line_total]" type="number" step="0.01" min="0" class="in num right offer-line-total-input" value="{{ $item['line_total'] ?? '' }}" placeholder="automatisch" aria-label="Gesamtpreis in Euro, automatisch berechnet und änderbar"></div>
                            <button type="button" class="btn ic plain bad remove-offer-item" title="Position entfernen" aria-label="Position entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            <p class="hint num offer-line-total-hint"></p>
                            <button type="button" class="psum"><span class="g"><b></b><small class="num"></small></span><b class="num"></b><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                        </div>
                    @endforeach
                </div>
                @error('items')<p class="er" role="alert">{{ $message }}</p>@enderror
                <p class="hint">Die nächste Zeile erscheint automatisch, sobald Produkt und Menge eingetragen sind.</p>
            </div>
        </x-section>

        <x-section id="offer-shipping-card" title="Versand und Notiz">
            <div class="pad fg">
                <x-field label="Versandart" for="shipping_method" name="shipping_method" required>
                    <select id="shipping_method" class="in no-tomselect" required>
                        <option value="">Versandart auswählen</option>
                        <option value="Lieferung" @selected($shippingMethodValue === 'Lieferung')>Lieferung</option>
                        <option value="Abholung" @selected($shippingMethodValue === 'Abholung')>Abholung</option>
                    </select>
                </x-field>
                <x-field id="carton_count_field" label="Anzahl Kartons" for="carton_count" name="carton_count" class="csp-hidden" required>
                    <input id="carton_count" type="number" step="1" min="1" max="9999" inputmode="numeric" class="in num" value="{{ old('carton_count', $offer->carton_count ?? '') }}" placeholder="z. B. 3">
                </x-field>
                <x-field id="shipping_price_gross_field" label="Versandpreis netto" for="shipping_price_net" name="shipping_price_gross" class="csp-hidden" hint="19 % MwSt. kommen automatisch dazu. Steht auf Angebot und Rechnung, nicht auf dem Lieferschein." full>
                    <input id="shipping_price_net" type="text" inputmode="decimal" autocomplete="off" class="in num" placeholder="z. B. 5,80">
                    <input id="shipping_price_gross" type="hidden" value="{{ $shippingPriceValue }}">
                </x-field>
                <x-field label="Notiz (optional)" for="notes" name="notes" full hint="Erscheint auf den Dokumenten.">
                    <textarea id="notes" name="notes" rows="3" class="in">{{ old('notes', $offer->notes) }}</textarea>
                </x-field>
            </div>
        </x-section>
    </div>

    <section class="panel sticky">
        <div class="ph"><h2 class="h">Zusammenfassung</h2></div>
        <div class="pad">
            <input type="hidden" name="vat_enabled" value="0">
            <label class="sum tgl" for="vat_enabled"><span>19 % MwSt. hinzufügen</span><input type="checkbox" class="sw" id="vat_enabled" name="vat_enabled" value="1" @checked($vatEnabled)></label>
            @error('vat_enabled')<p class="er" role="alert">{{ $message }}</p>@enderror
            <div class="sum offer-price-summary"><span>Warensumme</span><span class="num" id="offer-products-total">0,00 €</span></div>
            <div id="offer-vat-summary" class="sum offer-price-summary @unless ($vatEnabled) csp-hidden @endunless"><span>19 % MwSt. auf Waren</span><span class="num" id="offer-vat-total">0,00 €</span></div>
            <div id="offer-shipping-summary" class="sum offer-price-summary csp-hidden"><span>Versand (brutto)</span><span class="num" id="offer-shipping-total">0,00 €</span></div>
            <div class="sum tot offer-price-summary"><span>Gesamtbetrag</span><span class="num" id="offer-document-total" aria-live="polite">0,00 €</span></div>
            <div class="note w" id="nul" role="alert" hidden><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span></span></div>
            <button class="btn pri obs" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>{{ $submitLabel }}</button>
        </div>
    </section>
</div>

{{-- Auf Handy und Tablet: Summe und Speichern immer sichtbar. --}}
<div class="save obar"><div id="obt"><small></small><b class="num">0,00 €</b></div><button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>{{ $shortLabel ?? $submitLabel }}</button></div>

<template id="offer-item-template">
    <div class="pos offer-item-row" role="group" aria-label="Position">
        <div class="f">
            <select data-name="product_id" class="in" aria-label="Produkt">
                <option value="">Produkt auswählen</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}">{{ $product->name }} | {{ number_format($product->offer_editor_available_stock, 3, ',', '.') }} {{ $unitLabels[$product->unit] ?? $product->unit }} verkaufbar</option>
                @endforeach
            </select>
            <p class="hint num offer-stock-message" aria-live="polite"></p>
        </div>
        <div class="f"><input data-name="quantity" type="number" step="0.01" min="0.01" class="in num right" placeholder="Menge" aria-label="Menge"></div>
        <div class="f"><input data-name="line_total" type="number" step="0.01" min="0" class="in num right offer-line-total-input" placeholder="automatisch" aria-label="Gesamtpreis in Euro, automatisch berechnet und änderbar"></div>
        <button type="button" class="btn ic plain bad remove-offer-item" title="Position entfernen" aria-label="Position entfernen"><i class="bi bi-trash" aria-hidden="true"></i></button>
        <p class="hint num offer-line-total-hint"></p>
        <button type="button" class="psum"><span class="g"><b></b><small class="num"></small></span><b class="num"></b><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
    </div>
</template>
