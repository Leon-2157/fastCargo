function escapeText(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value
        || '';
}

export function initNotificationCenter() {
    const roots = document.querySelectorAll('[data-notification-bell-root]');
    roots.forEach((root) => {
        if (root.dataset.fcNotifBound === '1') {
            return;
        }
        root.dataset.fcNotifBound = '1';

        const listUrl = root.getAttribute('data-notifications-url');
        const readAllUrl = root.getAttribute('data-read-all-url');
        const badgeEl = root.querySelector('[data-notification-badge]');
        const listEl = root.querySelector('[data-notification-list]');
        const triggerEl = root.querySelector('[data-notification-bell-trigger]');
        const readAllBtn = root.querySelector('[data-notification-read-all]');

        const updateBadge = (count) => {
            if (!badgeEl) return;
            const n = Number(count || 0);
            badgeEl.textContent = n > 99 ? '99+' : String(n);
            badgeEl.classList.toggle('hidden', n <= 0);
        };

        const renderItems = (items) => {
            if (!listEl) return;
            if (!Array.isArray(items) || items.length === 0) {
                listEl.innerHTML = '<p class="py-4 text-center text-ink-muted">No new operational notifications.</p>';
                return;
            }
            listEl.innerHTML = items.map((item) => {
                const d = item.data || {};
                const unread = !item.read_at;
                const url = d.url ? escapeText(d.url) : '#';
                return `
                    <div class="rounded-xl border ${unread ? 'border-cyan-glow/45 bg-cyan-glow/10' : 'border-border-subtle bg-surface-0/70'} p-2.5 space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            <a href="${url}" class="font-semibold text-ink-primary hover:text-cyan-glow transition">${escapeText(d.title || 'Shipment Update')}</a>
                            ${unread ? `<button type="button" data-mark-read-id="${escapeText(item.id)}" class="text-[10px] font-semibold text-cyan-glow hover:underline shrink-0 cursor-pointer">Mark read</button>` : ''}
                        </div>
                        <p class="text-[11px] text-ink-secondary">${escapeText(d.message || '')}</p>
                        <div class="flex items-center justify-between text-[10px] font-mono text-ink-muted">
                            <span>${escapeText(d.tracking_number || '')}</span>
                            <span>${escapeText(item.time_ago || '')}</span>
                        </div>
                    </div>
                `;
            }).join('');

            listEl.querySelectorAll('[data-mark-read-id]').forEach((btn) => {
                btn.addEventListener('click', async (ev) => {
                    ev.stopPropagation();
                    const id = btn.getAttribute('data-mark-read-id');
                    if (!id || !listUrl) return;
                    const resp = await fetch(`${listUrl}/${encodeURIComponent(id)}/read`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                        },
                    });
                    if (resp.ok) {
                        await fetchList();
                    }
                });
            });
        };

        const fetchList = async () => {
            if (!listUrl) return;
            try {
                const resp = await fetch(listUrl, { headers: { 'Accept': 'application/json' } });
                if (!resp.ok) return;
                const payload = await resp.json();
                updateBadge(payload.unread_count);
                renderItems(payload.notifications);
            } catch {
                // Keep drawer silent on transient offline errors.
            }
        };

        triggerEl?.addEventListener('click', () => {
            fetchList();
        });

        readAllBtn?.addEventListener('click', async (ev) => {
            ev.stopPropagation();
            if (!readAllUrl) return;
            const resp = await fetch(readAllUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });
            if (resp.ok) {
                updateBadge(0);
                await fetchList();
            }
        });

        const userId = root.getAttribute('data-user-id');
        if (userId && window.Echo && typeof window.Echo.private === 'function') {
            try {
                window.Echo.private(`App.User.${userId}`).notification(() => {
                    fetchList();
                });
            } catch {
                // Fall back to periodic polling when Echo private channel is unavailable.
            }
        }
    });
}

