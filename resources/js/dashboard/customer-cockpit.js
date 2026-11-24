const svgNamespace = 'http://www.w3.org/2000/svg';
const dashboards = new WeakMap();

function svgElement(tag, attributes, text) {
    const node = document.createElementNS(svgNamespace, tag);
    for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, String(value));
    if (text !== undefined) node.textContent = text;
    return node;
}

function selectOption(root, key, value) {
    for (const button of root.querySelectorAll('[data-' + key + ']')) {
        button.setAttribute('aria-pressed', String(button.dataset[key] === value));
    }
}

function initTraffic(root) {
    const series = JSON.parse(root.querySelector('[data-traffic-series]').textContent);
    const chart = root.querySelector('[data-traffic-chart]');
    const tip = root.querySelector('[data-chart-tip]');
    let metric = 'volume';
    let range = '6m';

    function draw() {
        tip.hidden = true;
        const entries = series[range];
        const values = entries.map((entry) => metric === 'volume' ? entry.volume : entry.spend_display);
        const maximum = Math.max(1, ...values);
        const points = entries.map((entry, i) => ({
            x: 35 + 490 * i / (entries.length - 1), y: 133 - 117 * values[i] / maximum,
            text: entry.label + ' · ' + (metric === 'volume' ? entry.volume : entry.spend_formatted),
        }));
        const defs = svgElement('defs', {});
        const gradient = svgElement('linearGradient', { id: 'traffic-fill', x1: '0%', y1: '0%', x2: '0%', y2: '100%' });
        const accent = metric === 'volume' ? '#67e8f9' : '#6ee7b7';
        gradient.append(svgElement('stop', { offset: '0%', 'stop-color': accent, 'stop-opacity': 0.35 }),
            svgElement('stop', { offset: '100%', 'stop-color': accent, 'stop-opacity': 0.02 }));
        defs.append(gradient);
        const line = points.map((p, i) => (i ? 'L' : 'M') + p.x + ' ' + p.y).join(' ');
        chart.replaceChildren(defs,
            svgElement('path', { d: line + ' L525 133 H35 Z', fill: 'url(#traffic-fill)' }),
            svgElement('path', { d: line, fill: 'none', stroke: accent, 'stroke-width': 2 }),
            svgElement('text', { x: 12, y: 136, fill: '#cbd5e1', 'font-size': 12 }, '0'));
        points.forEach((point, i) => {
            const group = svgElement('g', { tabindex: 0, role: 'img', 'aria-label': point.text });
            group.append(svgElement('circle', { cx: point.x, cy: point.y, r: values[i] ? 4 : 0, fill: accent }),
                svgElement('rect', { x: point.x - 23, y: 2, width: 46, height: 141, fill: 'transparent' }));
            const show = () => { tip.value = point.text; tip.hidden = false; };
            group.addEventListener('pointerenter', show);
            group.addEventListener('focus', show);
            group.addEventListener('blur', () => { tip.hidden = true; });
            group.addEventListener('pointerleave', () => { if (document.activeElement !== group) tip.hidden = true; });
            chart.append(group);
            if (range !== '30d' || i % 2 === 0 || i === points.length - 1) {
                chart.append(svgElement('text', { x: point.x, y: 158, 'text-anchor': 'middle', fill: '#cbd5e1', 'font-size': 12 }, entries[i].label));
            }
        });
    }
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-metric], [data-range]');
        if (!button) return;
        metric = button.dataset.metric ?? metric;
        range = button.dataset.range ?? range;
        selectOption(root, 'metric', metric);
        selectOption(root, 'range', range);
        draw();
    });
    draw();
}

function initDeck(root, rows) {
    const input = root.querySelector('[data-deck-search]');
    if (!input) return;
    let tier = 'all';
    const filter = () => {
        const query = input.value.trim().toLocaleLowerCase();
        let visible = 0;
        for (const row of rows.values()) {
            row.hidden = (tier !== 'all' && row.dataset.service !== tier) || !row.dataset.search.includes(query);
            if (!row.hidden) visible++;
        }
        root.querySelector('[data-no-matches]').hidden = visible > 0;
    };
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-tier], [data-reset]');
        if (!button) return;
        tier = button.dataset.tier ?? 'all';
        if (button.hasAttribute('data-reset')) {
            input.value = '';
            input.focus();
        }
        selectOption(root, 'tier', tier);
        filter();
    });
    input.addEventListener('input', filter);
}

function initActivity(root) {
    const form = root.querySelector('[data-read-feed]');
    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        const error = root.querySelector('[data-read-error]');
        button.disabled = true;
        error.hidden = true;
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
            if (!response.ok || !(await response.json()).success) throw new Error();
            form.hidden = true;
            root.querySelectorAll('[data-unread-dot]').forEach((dot) => dot.remove());
            for (const badge of document.querySelectorAll('[data-notification-badge]')) {
                badge.textContent = '0';
                badge.classList.add('hidden');
            }
        } catch {
            error.hidden = false;
        } finally {
            button.disabled = false;
        }
    });
}

document.addEventListener('fastcargo:cockpit-updated', ({ detail }) => {
    const rows = dashboards.get(document.querySelector('[data-customer-cockpit]'));
    const layers = detail?.payload?.layers;
    if (detail?.mapId !== 'customerCockpitMap' || !rows || !layers) return;
    const items = [...(layers.all?.items ?? []), ...(layers[detail.layer]?.items ?? [])];
    for (const item of items) {
        const row = rows.get(String(item.id));
        if (!row) continue;
        const loc = row.querySelector('[data-live-location]');
        if (item.realtime_location && loc) loc.textContent = item.realtime_location;
        if (Number.isFinite(item.progress_pct)) {
            const pct = Math.max(0, Math.min(100, item.progress_pct)) + '%';
            const label = row.querySelector('[data-live-progress]');
            const bar = row.querySelector('[data-progress-bar]');
            if (label) label.textContent = pct;
            if (bar) bar.style.width = pct;
        }
    }
});

export function initCustomerCockpit() {
    const root = document.querySelector('[data-customer-cockpit]');
    if (!root || dashboards.has(root)) return;
    const rows = new Map(Array.from(root.querySelectorAll('[data-waybill]'), (row) => [row.dataset.waybill, row]));
    dashboards.set(root, rows);
    initTraffic(root);
    initDeck(root, rows);
    initActivity(root);
}
