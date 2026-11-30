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

function formatTick(val, isVolume) {
    if (isVolume) return String(Math.round(val));
    if (val >= 1_000_000) return (val / 1_000_000).toFixed(1).replace(/\.0$/, '') + 'M';
    if (val >= 1_000) return (val / 1_000).toFixed(1).replace(/\.0$/, '') + 'K';
    return String(Math.round(val));
}

function smoothLinePath(points, top, baseY) {
    if (points.length === 0) return '';
    let d = `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)}`;
    for (let i = 0; i < points.length - 1; i += 1) {
        const p0 = points[Math.max(0, i - 1)];
        const p1 = points[i];
        const p2 = points[i + 1];
        const p3 = points[Math.min(points.length - 1, i + 2)];
        const cp1x = p1.x + (p2.x - p0.x) / 6;
        const cp1y = Math.min(baseY, Math.max(top, p1.y + (p2.y - p0.y) / 6));
        const cp2x = p2.x - (p3.x - p1.x) / 6;
        const cp2y = Math.min(baseY, Math.max(top, p2.y - (p3.y - p1.y) / 6));
        d += ` C ${cp1x.toFixed(1)} ${cp1y.toFixed(1)}, ${cp2x.toFixed(1)} ${cp2y.toFixed(1)}, ${p2.x.toFixed(1)} ${p2.y.toFixed(1)}`;
    }
    return d;
}

function initTraffic(root) {
    const raw = JSON.parse(root.querySelector('[data-traffic-series]').textContent);
    const series = raw.ranges || raw;
    const totals = raw.totals || {};
    const chart = root.querySelector('[data-traffic-chart]');
    const tip = root.querySelector('[data-chart-tip]');
    const totalEl = root.querySelector('[data-traffic-total]');
    let metric = 'volume';
    let range = '6m';

    function draw() {
        tip.hidden = true;
        const width = Math.max(320, Math.round(chart.clientWidth || 560));
        const height = Math.max(144, Math.round(chart.clientHeight || 175));
        chart.setAttribute('viewBox', `0 0 ${width} ${height}`);

        const entries = series[range] || [];
        const isVolume = metric === 'volume';
        if (totalEl && totals[range]) {
            totalEl.textContent = isVolume ? totals[range].volume_label : totals[range].spend_label;
        }
        const values = entries.map((entry) => (isVolume ? Number(entry.volume || 0) : Number(entry.spend_display || 0)));
        const maxVal = Math.max(0, ...values);
        const ceil = maxVal === 0 ? 1 : (isVolume ? Math.max(2, Math.ceil(maxVal / 2) * 2) : maxVal * 1.12);
        const [left, right, top, baseY] = [44, width - 16, 24, height - 28];
        const plotW = Math.max(120, right - left);
        const plotH = Math.max(60, baseY - top);

        const defs = svgElement('defs', {});
        const gradId = isVolume ? 'fc-bar-grad' : 'fc-area-grad';
        const grad = svgElement('linearGradient', { id: gradId, x1: '0%', y1: '0%', x2: '0%', y2: '100%' });
        grad.append(
            svgElement('stop', { offset: '0%', 'stop-color': isVolume ? '#2563EB' : '#10B981', 'stop-opacity': isVolume ? 0.96 : 0.26 }),
            svgElement('stop', { offset: '100%', 'stop-color': isVolume ? '#1D4ED8' : '#047857', 'stop-opacity': isVolume ? 0.85 : 0.02 }),
        );
        defs.append(grad);

        const nodes = [defs];
        const ticks = maxVal === 0 ? [0] : [0, ceil / 2, ceil];
        for (const t of ticks) {
            const y = baseY - (plotH * t) / ceil;
            nodes.push(svgElement('line', {
                x1: left, y1: y, x2: right, y2: y,
                stroke: t === 0 ? 'rgba(15, 41, 74, 0.14)' : 'rgba(15, 41, 74, 0.08)',
                'stroke-dasharray': t === 0 ? 'none' : '4 4',
            }));
            nodes.push(svgElement('text', {
                x: left - 8, y: y + 4, 'text-anchor': 'end', fill: '#475569', 'font-size': 11.5,
            }, formatTick(t, isVolume)));
        }

        const step = plotW / Math.max(1, entries.length);
        const points = entries.map((entry, i) => {
            const x = isVolume ? left + step * (i + 0.5) : left + (entries.length > 1 ? (plotW * i) / (entries.length - 1) : plotW / 2);
            const y = maxVal === 0 ? baseY : baseY - (plotH * values[i]) / ceil;
            return { x, y, val: values[i], entry, text: `${entry.label} · ${isVolume ? entry.volume : entry.spend_formatted}` };
        });

        const showTip = (pt) => {
            tip.value = pt.text;
            const pctX = Math.max(14, Math.min(86, (pt.x / width) * 100));
            const pctY = Math.max(2, Math.min(68, ((pt.y - 34) / height) * 100));
            tip.style.left = `${pctX}%`;
            tip.style.top = `${pctY}%`;
            tip.hidden = false;
        };

        if (isVolume) {
            const barW = Math.min(54, Math.max(12, Math.min(step * 0.46, step - 6)));
            for (const pt of points) {
                nodes.push(svgElement('rect', {
                    x: pt.x - barW / 2, y: top, width: barW, height: plotH, rx: 6, fill: '#EFF4FA',
                }));
                if (pt.val > 0) {
                    const h = Math.max(6, baseY - pt.y);
                    nodes.push(svgElement('rect', {
                        x: pt.x - barW / 2, y: baseY - h, width: barW, height: h, rx: 6, fill: `url(#${gradId})`,
                    }));
                    nodes.push(svgElement('text', {
                        x: pt.x, y: baseY - h - 7, 'text-anchor': 'middle', fill: '#0F294A', 'font-size': 12, 'font-weight': 700,
                    }, String(pt.val)));
                }
            }
        } else {
            const path = smoothLinePath(points, top, baseY);
            if (path) {
                nodes.push(svgElement('path', { d: `${path} L ${points[points.length - 1].x.toFixed(1)} ${baseY} L ${points[0].x.toFixed(1)} ${baseY} Z`, fill: `url(#${gradId})` }));
                nodes.push(svgElement('path', { d: path, fill: 'none', stroke: '#047857', 'stroke-width': 2.5, 'stroke-linecap': 'round' }));
            }
        }

        points.forEach((pt, i) => {
            const group = svgElement('g', { tabindex: 0, role: 'img', 'aria-label': pt.text, style: 'cursor:pointer' });
            if (!isVolume && pt.val > 0) {
                group.append(svgElement('circle', { cx: pt.x, cy: pt.y, r: 5, fill: '#047857', stroke: '#FFFFFF', 'stroke-width': 2.5 }));
            }
            group.append(svgElement('rect', { x: pt.x - step / 2, y: top, width: step, height: plotH + 14, fill: 'transparent' }));
            group.addEventListener('pointerenter', () => showTip(pt));
            group.addEventListener('focus', () => showTip(pt));
            group.addEventListener('blur', () => { tip.hidden = true; });
            group.addEventListener('pointerleave', () => { if (document.activeElement !== group) tip.hidden = true; });
            nodes.push(group);

            if (range !== '30d' || width >= 540 || i % 2 === 0 || i === points.length - 1) {
                const axisLabel = width < 420 ? pt.entry.label.replace(/\s+\d{4}$/, '') : pt.entry.label;
                nodes.push(svgElement('text', {
                    x: pt.x, y: height - 8, 'text-anchor': 'middle', fill: '#475569', 'font-size': width < 420 ? 11 : 12, 'font-weight': 500,
                }, axisLabel));
            }
        });

        chart.replaceChildren(...nodes);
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
    if (typeof ResizeObserver !== 'undefined' && chart.parentElement) {
        let lastW = 0;
        new ResizeObserver(() => {
            const nextW = Math.round(chart.clientWidth || 0);
            if (nextW > 0 && Math.abs(nextW - lastW) > 4) {
                lastW = nextW;
                draw();
            }
        }).observe(chart.parentElement);
    }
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
