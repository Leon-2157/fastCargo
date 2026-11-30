export const ALERT_TONES = {
    success: 'border-emerald-glow/35 bg-emerald-glow/10 text-ink-primary',
    danger: 'border-crimson-glow/40 bg-crimson-glow/10 text-ink-primary',
    warning: 'border-amber-glow/40 bg-amber-glow/10 text-ink-primary',
    info: 'border-cyan-glow/35 bg-cyan-glow/10 text-ink-primary',
};

export const byId = (id) => document.getElementById(id);

export const escapeHtml = (v) =>
    String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);

export function bindOnce(el, event, handler) {
    if (!el || el.dataset.fcBound === '1') return;
    el.dataset.fcBound = '1';
    el.addEventListener(event, handler);
}

export async function withBusyButton(btn, label, fn) {
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `<i class="fas fa-circle-notch fa-spin mr-1.5" aria-hidden="true"></i> ${label}`;
    try {
        return await fn();
    } finally {
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}

export async function postJson(url, method, headers, body) {
    const res = await fetch(url, { method, headers, body: JSON.stringify(body) });
    return { ok: res.ok, data: await res.json() };
}
