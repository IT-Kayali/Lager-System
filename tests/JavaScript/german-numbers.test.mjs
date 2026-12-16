import assert from 'node:assert/strict';
import test from 'node:test';

class FakeInput {
    constructor(name, value, type = 'text', container = null) {
        this.name = name;
        this.value = value;
        this.type = type;
        this.container = container;
        this.dataset = {};
        this.listeners = new Map();
    }

    closest(selector) {
        return this.container === selector ? {} : null;
    }

    getAttribute(attribute) {
        return attribute === 'name' ? this.name : null;
    }

    addEventListener(event, listener) {
        this.listeners.set(event, listener);
    }

    dispatch(event) {
        this.listeners.get(event)?.();
    }
}

const tier = new FakeInput('prices[42]', '12,34567');
const wholeTier = new FakeInput('prices[43]', '2,00000');
const verySmallTier = new FakeInput('prices[44]', '0,00001');
const manualPrice = new FakeInput('rules[0][price]', '3,12345');
const quantity = new FakeInput('quantity', '12,345');
const amount = new FakeInput('amount', '12,34');
const hidden = new FakeInput('prices[45]', '8,12345', 'hidden');
// ERP I: Mengen in den Angebotspositionen (#offer-items) ohne erzwungene Nachkommastellen.
const offerQuantity = new FakeInput('items[0][quantity]', '1000.000', 'number', '#offer-items');
const offerFraction = new FakeInput('items[1][quantity]', '12,5', 'number', '#offer-items');
const offerTemplateQuantity = new FakeInput(null, '1.000,00', 'number', '#offer-items');
offerTemplateQuantity.dataset.name = 'quantity';
const branchQuantity = new FakeInput('items[0][quantity]', '1000', 'number', '#branch-items');
const inputs = [tier, wholeTier, verySmallTier, manualPrice, quantity, amount, hidden, offerQuantity, offerFraction, offerTemplateQuantity, branchQuantity];
const documentListeners = new Map();
let selectedFields = '';

globalThis.window = { parseFloat: Number.parseFloat };
globalThis.HTMLInputElement = FakeInput;
globalThis.document = {
    activeElement: null,
    documentElement: {},
    querySelectorAll: (selector) => {
        selectedFields = selector;
        return inputs;
    },
    querySelector: () => null,
    addEventListener: (event, listener) => documentListeners.set(event, listener),
};
globalThis.MutationObserver = class {
    observe() {}
};

const { initGermanNumbers } = await import('../../resources/js/german-numbers.js');

test('keeps five decimal places on tier and manual prices after initialization', () => {
    assert.match(selectedFields, /name\^="prices\["/);
    assert.match(selectedFields, /name\^="rules\["/);
    assert.equal(tier.value, '12,34567');
    assert.equal(wholeTier.value, '2,00000');
    assert.equal(verySmallTier.value, '0,00001');
    assert.equal(manualPrice.value, '3,12345');
});

test('does not affect existing quantity and ordinary money formatting', () => {
    assert.equal(quantity.value, '12,345');
    assert.equal(amount.value, '12,34');
    assert.equal(window.formatGermanNumber('12,34567'), '12,35');
    assert.equal(hidden.value, '8,12345');
    assert.equal(hidden.type, 'hidden');
});

test('preserves five decimals after blur, change and repeated initialization', () => {
    tier.value = '3,00009';
    tier.dispatch('blur');
    assert.equal(tier.value, '3,00009');

    manualPrice.value = '0.00001';
    manualPrice.dispatch('change');
    assert.equal(manualPrice.value, '0,00001');

    const listeners = tier.listeners.size;
    initGermanNumbers();
    documentListeners.get('DOMContentLoaded')?.();
    documentListeners.get('livewire:navigated')?.();
    assert.equal(tier.value, '3,00009');
    assert.equal(tier.listeners.size, listeners);
});

test('formats offer item quantities without forced decimals and without thousands dot', () => {
    assert.equal(offerQuantity.value, '1000');
    assert.equal(offerFraction.value, '12,5');
    assert.equal(offerTemplateQuantity.value, '1000');
    assert.equal(offerQuantity.type, 'text');

    offerQuantity.value = '2.530,25';
    offerQuantity.dispatch('blur');
    assert.equal(offerQuantity.value, '2530,25');

    offerQuantity.value = '1500,000';
    offerQuantity.dispatch('blur');
    assert.equal(offerQuantity.value, '1500');

    offerQuantity.value = '0,125';
    offerQuantity.dispatch('blur');
    assert.equal(offerQuantity.value, '0,125');
});

test('keeps the existing two-decimal quantity format outside offer items', () => {
    assert.equal(branchQuantity.value, '1.000,00');
});
