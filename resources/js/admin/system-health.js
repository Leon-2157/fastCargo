const health = document.querySelector('#systemHealth');
const updated = document.querySelector('#systemHealthUpdated');

async function refreshHealth() {
    try {
        const response = await fetch(health.dataset.url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Health check request failed');

        const { checks, checked_at: checkedAt } = await response.json();
        for (const card of health.querySelectorAll('[data-health-check]')) {
            const check = checks[card.dataset.healthCheck];
            const status = card.querySelector('[data-status]');
            status.textContent = check.status;
            status.classList.toggle('text-emerald-glow', check.status === 'UP');
            status.classList.toggle('text-amber-glow', check.status === 'DEGRADED');
            status.classList.toggle('text-crimson-glow', check.status === 'DOWN');

            const detail = [];
            if (check.latency_ms !== null) detail.push(`${check.latency_ms} ms`);
            if (check.depth !== undefined) detail.push(`${check.depth} queued, ${check.failed} failed`);
            if (check.metrics?.calls) {
                detail.push(`${check.metrics.calls} requests today · ${check.metrics.average_latency_ms} ms average`);
            }
            card.querySelector('[data-detail]').textContent = detail.join(' · ');
        }
        updated.textContent = `Updated ${new Date(checkedAt).toLocaleTimeString()}`;
    } catch {
        updated.textContent = 'Service status could not be refreshed.';
    } finally {
        if (health.isConnected) setTimeout(refreshHealth, 15_000);
    }
}

if (health && updated) refreshHealth();
