const test = require('node:test');
const assert = require('node:assert');
const { EventEmitter } = require('node:events');
const w = require('../weather');
const doc = require('../apl/meteo.json');

const data = {
    city: 'Saint-Maur-des-Fossés', updated: '15:30',
    now: { t: '8,5°', emoji: '🌧️', label: 'Pluie faible', wind: '20 km/h SO', range: '6° / 10°' },
    hours: [{ h: '16h', t: '8°', emoji: '🌧️', rain: '60 %' }],
    days: [{ label: "Aujourd'hui", emoji: '🌧️', cond: 'Pluie faible', tmax: '10°', tmin: '6°', rain: '3 mm' },
        { label: 'Demain', emoji: '☀️', cond: 'Ciel clair', tmax: '12°', tmin: '4°', rain: '' }],
    speech: { today: 'Pluie faible, 8,5° & vent', tomorrow: 'Demain : soleil' },
};

test('speech for today and tomorrow, escaped for SSML', () => {
    assert.strictEqual(w.speechFor(data, 'today'), 'Pluie faible, 8,5° &amp; vent');
    assert.strictEqual(w.speechFor(data, 'tomorrow'), 'Demain : soleil');
    assert.match(w.speechFor({}, 'today'), /pas encore/);
});

test('APL data source: today, then tomorrow first', () => {
    const today = w.datasource(data, 'today').meteo;
    assert.strictEqual(today.now.t, '8,5°');
    assert.strictEqual(today.days.length, 2);
    assert.strictEqual(today.updated, 'Mis à jour à 15:30');
    const tomorrow = w.datasource(data, 'tomorrow').meteo;
    assert.deepStrictEqual([tomorrow.title, tomorrow.now.t, tomorrow.now.label, tomorrow.days.length], ['Demain', '12°', 'Ciel clair', 1]);
});

test('APL support from the request', () => {
    assert.strictEqual(w.supportsApl({ context: { System: { device: { supportedInterfaces: { 'Alexa.Presentation.APL': {} } } } } }), true);
    assert.strictEqual(w.supportsApl({ context: { System: { device: { supportedInterfaces: {} } } } }), false);
});

test('APL document uses the data source names', () => {
    assert.deepStrictEqual(doc.mainTemplate.parameters, ['meteo']);
    const json = JSON.stringify(doc);
    for (const k of ['meteo.city', 'meteo.now.t', 'meteo.hours', 'meteo.days', 'day.tmax', 'hour.h']) assert.ok(json.includes(k), k);
});

function fakeGet(status, body) {
    return (url, cb) => {
        const res = new EventEmitter();
        res.statusCode = status;
        res.setEncoding = () => {};
        const req = new EventEmitter();
        req.setTimeout = () => {};
        process.nextTick(() => { cb(res); res.emit('data', body); res.emit('end'); });
        return req;
    };
}

test('fetchJson: data, Jeedom error, unreadable answer', async () => {
    assert.deepStrictEqual(await w.fetchJson('u', 100, fakeGet(200, '{"a":1}')), { a: 1 });
    await assert.rejects(w.fetchJson('u', 100, fakeGet(401, '{"error":"Clé API invalide"}')), /Clé API invalide/);
    await assert.rejects(w.fetchJson('u', 100, fakeGet(502, '<html>')), /illisible/);
});
