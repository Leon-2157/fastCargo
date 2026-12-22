import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import { scheduleLandingGlobe } from '../../resources/js/maps/landing-globe-loader.js';

function runLandingScript(name, context) {
    const file = new URL(`../../resources/views/landing/partials/${name}.blade.php`, import.meta.url);
    const script = readFileSync(file, 'utf8')
        .replace(/<\/?script>/g, '')
        .replace(/@json\(session\(\)->has\('success'\) \|\| \$errors->any\(\)\)/g, 'false')
        .replace(/@js\(__\('([^']+)'\)\)/g, (_, label) => JSON.stringify(label));
    vm.runInNewContext(script, context);
}

function element(props = {}) {
    return {
        listeners: {},
        addEventListener(name, callback) { this.listeners[name] = callback; },
        setAttribute(name, value) { this[name] = value; },
        classList: {
            values: new Set(['hidden']),
            add(name) { this.values.add(name); },
            remove(name) { this.values.delete(name); },
            toggle(name, active) { active ? this.add(name) : this.remove(name); },
        },
        ...props,
    };
}

test('landing tracking and estimator work before the deferred globe import', async (t) => {
    const idle = [];
    const window = { requestIdleCallback: (callback) => idle.push(callback), location: {} };

    const priorWindow = globalThis.window;
    globalThis.window = window;
    t.after(() => { globalThis.window = priorWindow; });

    const container = { isConnected: true, dataset: {} };
    let imports = 0;
    let boots = 0;
    const load = async () => {
        imports++;
        return { initLandingGlobe({ container: target }) { assert.equal(target, container); boots++; } };
    };
    scheduleLandingGlobe(null, load);
    scheduleLandingGlobe(container, load);
    scheduleLandingGlobe(container, load);
    assert.equal(idle.length, 1);

    const track = element({ getAttribute: () => 'track' });
    const estimate = element({ getAttribute: () => 'estimate' });
    const ids = Object.fromEntries([
        'trackForm', 'trackingInput', 'panelTrackShipment', 'panelEstimateRate', 'estimateRateForm',
        'estimateResultCard', 'estimateErrorMsg', 'estimateSubmitBtn', 'estFormattedAmount',
        'estIdrReference', 'estDistance', 'estEtaLabel', 'estModeMeta', 'estBookRouteLink',
    ].map((id) => [id, element()]));
    ids.trackingInput.value = ' FC 123 ';
    ids.estimateRateForm.action = '/estimate-rate';
    const document = {
        readyState: 'complete',
        documentElement: { lang: 'en' },
        getElementById: (id) => ids[id] ?? null,
        querySelectorAll: (selector) => selector === '[data-landing-tab]' ? [track, estimate] : [],
    };
    let posts = 0;
    const context = {
        window, document,
        FormData: class { constructor(form) { assert.equal(form, ids.estimateRateForm); } },
        fetch: async (url, init) => {
            assert.equal(url, '/estimate-rate');
            assert.equal(init.method, 'POST');
            posts++;
            return { ok: true, json: async () => ({
                success: true, formatted_amount: 'Rp100,000', display_currency: 'IDR', total_distance_km: 100,
                eta_days: 1, eta_hours: 8, service_tier: 'REGULAR', linehaul_mode: 'SEA', legs_count: 2, book_url: '/book',
            }) };
        },
    };
    runLandingScript('deck-script', context);
    runLandingScript('estimator-script', context);

    const event = { preventDefault() {} };
    ids.trackForm.listeners.submit(event);
    assert.equal(window.location.href, '/track/FC%20123');
    estimate.listeners.click();
    assert.equal(estimate['aria-selected'], 'true');
    assert.equal(ids.panelEstimateRate.classList.values.has('hidden'), false);
    await ids.estimateRateForm.listeners.submit(event);
    assert.equal(posts, 1);
    assert.equal(ids.estFormattedAmount.textContent, 'Rp100,000');
    assert.equal(ids.estimateResultCard.classList.values.has('hidden'), false);
    assert.equal(imports, 0);

    await idle[0]();
    assert.equal(imports, 1);
    assert.equal(boots, 1);
});

test('timer fallback is deferred and skips a removed landing globe', async (t) => {
    const timers = [];
    const priorWindow = globalThis.window;
    globalThis.window = { setTimeout: (callback) => timers.push(callback) };
    t.after(() => { globalThis.window = priorWindow; });
    const container = { isConnected: true, dataset: {} };
    let imports = 0;
    scheduleLandingGlobe(container, async () => { imports++; });
    assert.equal(timers.length, 1);
    assert.equal(imports, 0);
    container.isConnected = false;
    await timers[0]();
    assert.equal(imports, 0);
});
