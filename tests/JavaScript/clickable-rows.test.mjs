import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const app = readFileSync(new URL('../../resources/js/app.js', import.meta.url), 'utf8');
const start = app.indexOf('function initClickablePreviewRows()');
const end = app.indexOf('function initializeDynamicUi()');
const source = app.slice(start, end);

function link(attributes) {
    return { href: attributes.href, dataset: attributes.dataset ?? {}, closest: (selector) => (selector.includes('a') ? {} : null) };
}

function row(links) {
    const listeners = new Map();
    const attributes = {};
    return {
        dataset: {},
        attributes,
        setAttribute(name, value) { attributes[name] = value; },
        querySelector(selector) {
            if (selector === 'a[title="Vorschau"]') return links.preview ?? null;
            if (selector === 'a[data-row-link]') return links.rowLink ?? null;
            return null;
        },
        addEventListener(name, handler) { listeners.set(name, handler); },
        fire(name, event) { listeners.get(name)?.(event); },
    };
}

function run(rows) {
    const window = { location: { href: '' } };
    const document = { querySelectorAll: () => rows };
    runInNewContext(`${source}; initClickablePreviewRows();`, { window, document, Boolean });
    return window;
}

const cell = { closest: () => null };

test('Zeile mit Vorschau-Button öffnet die Vorschau', () => {
    const r = row({ preview: link({ href: '/products/1' }) });
    const window = run([r]);
    r.fire('click', { target: cell });
    assert.equal(window.location.href, '/products/1');
    assert.equal(r.attributes['aria-label'], 'Vorschau öffnen');
});

test('Chargenzeile öffnet den mit data-row-link markierten Link', () => {
    const r = row({ rowLink: link({ href: '/batches/5/edit', dataset: { rowLink: 'Charge öffnen' } }) });
    const window = run([r]);
    r.fire('click', { target: cell });
    assert.equal(window.location.href, '/batches/5/edit');
    assert.equal(r.attributes['aria-label'], 'Charge öffnen');
    assert.equal(r.dataset.previewRow, '1');
});

test('Klick auf Buttons in der Zeile (z. B. Löschen) navigiert nicht', () => {
    const r = row({ rowLink: link({ href: '/batches/5/edit', dataset: { rowLink: 'Charge öffnen' } }) });
    const window = run([r]);
    r.fire('click', { target: { closest: () => ({}) } });
    assert.equal(window.location.href, '');
});

test('Zeile ohne Ziel-Link bleibt unverändert', () => {
    const r = row({});
    run([r]);
    assert.equal(r.dataset.previewRow, undefined);
});
