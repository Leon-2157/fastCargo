import { currentLocale, t, translateStatus } from '../ui/i18n.js';

const health = document.querySelector('#systemHealth');
const updated = document.querySelector('#systemHealthUpdated');
const refreshBtn = document.querySelector('[data-health-refresh]');
let timerId = null;
let inFlight = false;

const isVisible = () => Boolean(health && health.isConnected && health.offsetParent !== null);

async function refreshHealth(force = false) {
    if (!health || !updated || inFlight) return;
    if (!force && !isVisible()) return;
    inFlight = true;
    if (refreshBtn) {
        refreshBtn.disabled = true;
        refreshBtn.setAttribute('aria-busy', 'true');
        refreshBtn.querySelector('[data-health-spinner]')?.classList.remove('hidden');
    }
    clearTimeout(timerId);
    try {
        const response = await fetch(health.dataset.url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(t('health.request_failed', 'Health check request failed'));

        const { checks, checked_at: checkedAt } = await response.json();
        for (const card of health.querySelectorAll('[data-health-check]')) {
            const check = checks[card.dataset.healthCheck];
            if (!check) continue;
            const status = card.querySelector('[data-status]');
            const isAiStandby = card.dataset.healthCheck === 'ai' && check.status === 'DEGRADED' && !check.metrics?.calls;
            status.textContent = isAiStandby
                ? t('health.ai_standby', 'STANDBY')
                : translateStatus(check.status);
            status.classList.remove('text-cyan-glow');
            status.classList.toggle('text-emerald-glow', check.status === 'UP');
            status.classList.toggle('text-amber-glow', check.status === 'DEGRADED');
            status.classList.toggle('text-crimson-glow', check.status === 'DOWN');

            const detail = [];
            if (isAiStandby && check.configured === false) {
                detail.push(t('health.ai_unconfigured', 'API key not configured'));
            }
            if (check.latency_ms !== null) detail.push(t('health.latency_ms', ':ms ms', { ms: check.latency_ms }));
            if (check.depth !== undefined) detail.push(t('health.queue_depth', ':depth queued, :failed failed', { depth: check.depth, failed: check.failed }));
            if (check.metrics?.calls) {
                detail.push(t('health.metrics', ':calls requests today · :avg ms average', { calls: check.metrics.calls, avg: check.metrics.average_latency_ms }));
            }
            card.querySelector('[data-detail]').textContent = detail.join(' · ');
        }
        updated.textContent = t('health.updated_at', 'Updated :time', {
            time: new Date(checkedAt).toLocaleTimeString(currentLocale() === 'id' ? 'id-ID' : undefined),
        });
    } catch {
        updated.textContent = t('health.refresh_failed', 'Service status could not be refreshed.');
    } finally {
        inFlight = false;
        if (refreshBtn) {
            refreshBtn.disabled = false;
            refreshBtn.removeAttribute('aria-busy');
            refreshBtn.querySelector('[data-health-spinner]')?.classList.add('hidden');
        }
        if (isVisible()) timerId = setTimeout(() => refreshHealth(false), 15_000);
    }
}

if (health && updated) {
    if (isVisible()) refreshHealth(true);
    window.addEventListener('fastcargo:health-tab-shown', () => refreshHealth(true));
    refreshBtn?.addEventListener('click', () => refreshHealth(true));
}
