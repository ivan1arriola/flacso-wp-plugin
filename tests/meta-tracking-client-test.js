/** Identificador del clic, dominio de producción y reintento en el navegador. Uso: node tests/meta-tracking-client-test.js */
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const read = file => fs.readFileSync(file, 'utf8');
const DAY = 24 * 60 * 60 * 1000;

function boot({ hostname = 'flacso.edu.uy', search = '', stored = {}, cookie = '', status = 200, productionHost = 'flacso.edu.uy' } = {}) {
    const store = new Map(Object.entries(stored));
    const calls = { pixel: [], capi: [] };
    const document = { cookie, addEventListener() {}, querySelectorAll: () => [], visibilityState: 'visible' };
    const window = {
        location: { href: `https://${hostname}/x${search}`, hostname, protocol: 'https:', search },
        flacsoMetaConfig: { enabled: true, pixelId: '1', capiEnabled: true, ajaxUrl: '/ajax', ajaxAction: 'relay', productionHost },
        __flacsoMetaInitialized: true,
        fbq(...args) { calls.pixel.push(args); },
        fetch(url, options) { calls.capi.push(new URLSearchParams(options.body)); return Promise.resolve({ ok: status < 400, status }); },
        localStorage: { getItem: k => (store.has(k) ? store.get(k) : null), setItem: (k, v) => store.set(k, v), removeItem: k => store.delete(k) },
    };
    const context = vm.createContext({ window, document, navigator: {}, URLSearchParams, URL, console });
    return { window, store, calls, run: file => vm.runInContext(read(file), context) };
}
const TRACKING = 'includes/core/assets/meta-tracking.js';

(async () => {
    const long = 'a'.repeat(212);
    let b = boot({ search: `?utm_source=${'b'.repeat(300)}&fbclid=${long}` });
    b.run('includes/core/assets/utm-links.js');
    const saved = JSON.parse(b.store.get('flacso_utm')).utm;
    assert.strictEqual(saved.fbclid, long, 'fbclid no se recorta');
    assert.strictEqual(saved.utm_source.length, 200, 'los demás siguen acotados');

    const clickedAt = Date.now() - 5 * DAY;
    b = boot({ stored: { flacso_utm: JSON.stringify({ utm: { fbclid: 'Ab_c' }, exp: clickedAt + 30 * DAY }) } });
    b.run(TRACKING);
    b.window.flacsoMetaTrack('Lead', {});
    assert.strictEqual(b.calls.capi[0].get('fbc'), `fb.1.${clickedAt}.Ab_c`, 'fbc desde el clic guardado, con su hora');

    b = boot({ cookie: '_fbc=fb.1.9.cookie', stored: { flacso_utm: JSON.stringify({ utm: { fbclid: 'x' }, exp: Date.now() + DAY }) } });
    b.run(TRACKING);
    b.window.flacsoMetaTrack('Lead', {});
    assert.strictEqual(b.calls.capi[0].get('fbc'), 'fb.1.9.cookie', 'la cookie manda');

    b = boot({ stored: { flacso_utm: JSON.stringify({ utm: { fbclid: 'x' }, exp: Date.now() - 1 }) } });
    b.run(TRACKING);
    b.window.flacsoMetaTrack('Lead', {});
    assert.strictEqual(b.calls.capi[0].get('fbc'), null, 'un clic vencido no cuenta');

    b = boot({ hostname: 'www.flacso.edu.uy' });
    b.run(TRACKING);
    b.window.flacsoMetaTrack('Lead', {});
    assert.deepStrictEqual([b.calls.pixel.length, b.calls.capi.length], [0, 0], 'otro host no envía nada a Meta');

    b = boot({ productionHost: null });
    b.run(TRACKING);
    b.window.flacsoMetaTrack('Lead', {});
    assert.strictEqual(b.calls.capi.length, 1, 'HTML en caché anterior a esta versión sigue midiendo');

    for (const [status, left] of [[200, 0], [429, 1]]) {
        b = boot({ status });
        b.run(TRACKING);
        b.window.flacsoMetaTrack('Lead', {});
        await new Promise(resolve => setImmediate(resolve));
        assert.strictEqual(JSON.parse(b.store.get('flacso_meta_pending_events') || '[]').length, left, `cola tras HTTP ${status}`);
    }
    console.log('OK');
})().catch(error => { console.error(error); process.exit(1); });
