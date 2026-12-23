import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../public/js/warehouse-alerts.js', import.meta.url), 'utf8');

function load() {
    const context = {};
    runInNewContext(source, context);
    return context.ErpWarehouseAlerts;
}

const items = [
    { id: 12, title: 'Neuer Lagerauftrag AL00262', message: 'Kunde A', open_url: '/lager/benachrichtigungen/12/oeffnen' },
    { id: 11, title: 'Neue Notiz zu AL00261', message: 'Bitte eilig', open_url: '/lager/benachrichtigungen/11/oeffnen' },
];

test('beim ersten Aufruf klingeln vorhandene Hinweise nicht', () => {
    const result = load().detectNew(null, items);
    assert.equal(result.fresh.length, 0);
    assert.deepEqual([...result.seen], [12, 11]);
});

test('nur neue IDs gelten als neu', () => {
    const result = load().detectNew([11], items);
    assert.deepEqual(result.fresh.map((item) => item.id), [12]);
    assert.deepEqual([...result.seen], [12, 11]);
});

test('bekannte Hinweise klingeln nicht erneut', () => {
    const result = load().detectNew([12, 11], items);
    assert.equal(result.fresh.length, 0);
});

test('die Liste bekannter IDs bleibt begrenzt', () => {
    const alerts = load();
    const seen = Array.from({ length: alerts.MAX_SEEN }, (_, index) => 1000 + index);
    const result = alerts.detectNew(seen, items);
    assert.equal(result.seen.length, alerts.MAX_SEEN);
    assert.equal(result.seen[0], 12);
});

test('Inhalt der Benachrichtigung für einen und mehrere Hinweise', () => {
    const alerts = load();
    const single = alerts.notificationFor([items[0]]);
    assert.equal(single.title, 'Neuer Lagerauftrag AL00262');
    assert.equal(single.body, 'Kunde A');
    assert.equal(single.url, '/lager/benachrichtigungen/12/oeffnen');
    assert.equal(single.tag, 'warehouse-12');

    const many = alerts.notificationFor(items);
    assert.equal(many.title, '2 neue Lager-Benachrichtigungen');
    assert.match(many.body, /AL00262.*AL00261/);
    assert.equal(many.url, '');
});

test('ungültige IDs werden ignoriert', () => {
    const result = load().detectNew([], [{ id: null }, { id: 'x' }, { id: 5, title: 'T' }]);
    assert.deepEqual(result.fresh.map((item) => item.id), [5]);
});
