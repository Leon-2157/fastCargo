function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
}

const MODE_COLORS = {
    SEA: 'border-cyan-400/40 bg-cyan-400/12 text-cyan-200',
    AIR: 'border-indigo-400/40 bg-indigo-400/12 text-indigo-200',
    TRUCK: 'border-amber-400/40 bg-amber-400/12 text-amber-200',
};

const LEG_STATUS = {
    COMPLETED: 'border-emerald-400/45 bg-emerald-400/12 text-emerald-200',
    IN_TRANSIT: 'border-cyan-400/50 bg-cyan-400/15 text-cyan-200',
    ARRIVED_HUB: 'border-indigo-400/45 bg-indigo-400/12 text-indigo-200',
    HANDED_OVER: 'border-emerald-400/40 bg-emerald-400/10 text-emerald-200',
    FAILED: 'border-crimson-glow/50 bg-crimson-glow/15 text-rose-200',
};

export function setVisible(node, visible) {
    if (!node) return;
    node.hidden = !visible;
    node.classList.toggle('hidden', !visible);
}

export function renderTrackingFocusStrip(item, labels = {}) {
    const overview = document.querySelector('[data-strip-overview]');
    const focus = document.querySelector('[data-strip-focus]');
    if (!overview || !focus) return;

    if (!item) {
        setVisible(overview, true);
        setVisible(focus, false);
        return;
    }

    setVisible(overview, false);
    setVisible(focus, true);

    const setTxt = (sel, val) => {
        const node = focus.querySelector(sel);
        if (node) node.textContent = val;
    };
    setTxt('[data-focus-waybill]', item.tracking_number);
    setTxt('[data-focus-status]', String(item.cargo_status || '').replace(/_/g, ' '));
    setTxt('[data-focus-route]', item.route_label || '');
    setTxt('[data-focus-progress]', `${item.progress_pct ?? 0}%`);

    const detailBtn = focus.querySelector('[data-focus-detail-link]');
    if (detailBtn && item.detail_url) detailBtn.setAttribute('href', item.detail_url);

    const metaWrap = focus.querySelector('[data-focus-meta]');
    if (metaWrap) {
        metaWrap.replaceChildren();
        const chips = [];
        if (item.carrier_name) chips.push(item.carrier_name);
        if (item.speed_knots) chips.push(`${item.speed_knots} kn`);
        if (item.eta_label) chips.push(`${labels.etaPrefix || 'Est. Arrival'}: ${item.eta_label}`);
        chips.forEach((txt) => metaWrap.append(
            el('span', 'rounded-md border border-border-subtle bg-surface-2/80 px-2 py-0.5 text-[11px] font-medium text-ink-secondary tabular-nums', txt),
        ));
    }

    const legsWrap = focus.querySelector('[data-focus-legs]');
    if (!legsWrap) return;
    legsWrap.replaceChildren();
    const legs = Array.isArray(item.legs) ? item.legs : [];
    if (legs.length === 0) {
        legsWrap.append(el('p', 'text-xs text-ink-muted py-2', labels.noLegs || 'Multi-leg route details will appear once dispatched.'));
        return;
    }

    legs.forEach((leg, idx) => {
        if (idx > 0) legsWrap.append(el('span', 'shrink-0 text-cyan-400/70 font-mono text-xs select-none', '→'));
        const card = el('div', 'fc-surface-elevated shrink-0 min-w-[215px] max-w-[260px] px-3 py-2 space-y-1');
        const top = el('div', 'flex items-center justify-between gap-2');
        top.append(
            el('span', `rounded border px-1.5 py-0.5 font-mono text-[10px] font-bold ${MODE_COLORS[leg.mode] || MODE_COLORS.SEA}`, `L${leg.seq} · ${leg.mode}`),
            el('span', `rounded border px-1.5 py-0.5 font-mono text-[10px] font-semibold ${LEG_STATUS[leg.status] || 'border-border-subtle bg-surface-2 text-ink-muted'}`, String(leg.status || '').replace(/_/g, ' ')),
        );
        const route = el('p', 'truncate text-xs font-semibold text-ink-primary', `${leg.from} → ${leg.to}`);
        const sub = el('p', 'truncate text-[11px] text-ink-muted tabular-nums', leg.distance_km ? `${leg.type} · ${leg.distance_km} km` : leg.type);
        card.append(top, route, sub);
        legsWrap.append(card);
    });
}

