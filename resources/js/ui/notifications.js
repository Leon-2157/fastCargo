import { t } from './i18n.js';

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

function buildPusherWsUrl(key, configuredHost, configuredPort) {
    const scheme = window.location.protocol === 'https:' ? 'wss' : 'ws';
    const isProxied = !configuredHost || configuredHost === 'soketi' || configuredHost === window.location.hostname;
    const query = 'protocol=7&client=js&version=8.0.0&flash=false';
    if (isProxied && window.location.port !== '8000') {
        return `${scheme}://${window.location.host}/app/${encodeURIComponent(key)}?${query}`;
    }
    const wsHost = configuredHost === 'soketi' || configuredHost === '' ? window.location.hostname : configuredHost;
    const portPart = configuredPort ? `:${configuredPort}` : '';
    return `${scheme}://${wsHost}${portPart}/app/${encodeURIComponent(key)}?${query}`;
}

function markNotificationRead(readUrl) {
    if (!readUrl) return Promise.resolve(false);
    return fetch(readUrl, {
        method: 'POST',
        keepalive: true,
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': getCsrfToken(),
        },
        credentials: 'same-origin',
    }).then((resp) => resp.ok).catch(() => false);
}

function showNotificationToast(item) {
    if (typeof document === 'undefined' || !item) return;
    const d = item.data || item;
    const title = escapeText(d.title || t('notifications.default_title', 'Shipment Update'));
    const message = escapeText(d.message || '');
    const rawUrl = typeof d.url === 'string' && d.url.trim() !== '' && d.url.trim() !== '#' ? d.url.trim() : '';
    const titleMarkup = rawUrl
        ? `<a href="${escapeText(rawUrl)}" class="font-semibold text-ink-primary hover:text-cyan-glow transition">${title}</a>`
        : `<span class="font-semibold text-ink-primary">${title}</span>`;

    let stack = document.getElementById('fcNotificationToastStack');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'fcNotificationToastStack';
        stack.className = 'fixed top-20 right-4 z-[60] flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2 pointer-events-none';
        document.body.appendChild(stack);
    }

    const toast = document.createElement('div');
    toast.setAttribute('role', 'status');
    toast.className = 'pointer-events-auto rounded-xl border border-cyan-glow/40 bg-surface-1/95 p-3 shadow-xl backdrop-blur text-xs text-ink-primary transition-opacity duration-300';
    toast.innerHTML = `
        <div class="flex items-start justify-between gap-2">
            ${titleMarkup}
            <button type="button" aria-label="${escapeText(t('notifications.dismiss', 'Dismiss notification'))}" class="text-ink-muted hover:text-ink-primary cursor-pointer px-1">&times;</button>
        </div>
        ${message ? `<p class="mt-1 text-[11px] text-ink-secondary leading-snug">${message}</p>` : ''}
    `;

    const dismiss = () => {
        toast.style.opacity = '0';
        setTimeout(() => toast.remove(), 250);
    };
    toast.querySelector('button')?.addEventListener('click', dismiss);
    stack.prepend(toast);
    setTimeout(dismiss, 7000);
}

function connectPrivateNotificationSocket(root, userId, onNotification) {
    const key = String(root.getAttribute('data-pusher-key') || '').trim();
    const host = String(root.getAttribute('data-pusher-host') || '').trim();
    const port = String(root.getAttribute('data-pusher-port') || '6001').trim();
    const channelName = `private-App.User.${userId}`;

    if (window.Echo && typeof window.Echo.private === 'function') {
        try {
            window.Echo.private(`App.User.${userId}`).notification(onNotification);
            return;
        } catch {
            // Fall through to direct Pusher v7 WebSocket.
        }
    }

    let wsConnected = false;
    let pollTimer = setInterval(() => {
        if (!wsConnected && document.visibilityState !== 'hidden' && navigator.onLine !== false) {
            onNotification();
        }
    }, 30000);

    if (!key || typeof WebSocket === 'undefined') {
        return () => clearInterval(pollTimer);
    }

    let socket = null;
    let reconnectTimer = null;
    let attempt = 0;

    const open = () => {
        if (navigator.onLine === false) return;
        try {
            socket = new WebSocket(buildPusherWsUrl(key, host, port));
            socket.addEventListener('message', async (ev) => {
                try {
                    const msg = JSON.parse(ev.data);
                    if (msg?.event === 'pusher:connection_established') {
                        const data = typeof msg.data === 'string' ? JSON.parse(msg.data) : msg.data;
                        const socketId = data?.socket_id;
                        if (!socketId) return;
                        const authResp = await fetch('/broadcasting/auth', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': getCsrfToken(),
                            },
                            body: JSON.stringify({ socket_id: socketId, channel_name: channelName }),
                        });
                        if (!authResp.ok) return;
                        const authData = await authResp.json();
                        if (authData?.auth && socket?.readyState === WebSocket.OPEN) {
                            socket.send(JSON.stringify({
                                event: 'pusher:subscribe',
                                data: { channel: channelName, auth: authData.auth },
                            }));
                            wsConnected = true;
                            attempt = 0;
                        }
                        return;
                    }
                    if (msg?.event === 'pusher:ping') {
                        socket?.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
                        return;
                    }
                    if (
                        msg?.event === 'Illuminate\\Notifications\\Events\\BroadcastNotificationCreated'
                        || msg?.event === 'shipment.status.notification'
                    ) {
                        let payload = null;
                        try {
                            payload = typeof msg.data === 'string' ? JSON.parse(msg.data) : msg.data;
                        } catch {
                            payload = null;
                        }
                        onNotification(payload);
                    }
                } catch {
                    // Ignore malformed socket frames.
                }
            });
            socket.addEventListener('close', () => {
                wsConnected = false;
                clearTimeout(reconnectTimer);
                const delay = Math.min(30000, 1500 * Math.pow(2, attempt++));
                reconnectTimer = setTimeout(open, delay);
            });
        } catch {
            wsConnected = false;
        }
    };

    open();
    return () => {
        clearInterval(pollTimer);
        clearTimeout(reconnectTimer);
        try { socket?.close(); } catch { /* ignore */ }
    };
}

export function initNotificationCenter() {
    if (typeof document !== 'undefined' && document.documentElement.dataset.fcNotifClickBound !== '1') {
        document.documentElement.dataset.fcNotifClickBound = '1';
        document.addEventListener('click', (ev) => {
            const link = ev.target?.closest?.('[data-mark-read-on-click]');
            if (!link) return;
            const readUrl = link.getAttribute('data-mark-read-on-click');
            if (readUrl) {
                markNotificationRead(readUrl);
            }
        });
    }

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
                listEl.innerHTML = `<p class="py-4 text-center text-ink-muted">${escapeText(t('notifications.empty', 'No new operational notifications.'))}</p>`;
                return;
            }
            listEl.innerHTML = items.map((item) => {
                const d = item.data || {};
                const unread = !item.read_at;
                const rawUrl = typeof d.url === 'string' && d.url.trim() !== '' && d.url.trim() !== '#' ? d.url.trim() : '';
                const titleText = escapeText(d.title || t('notifications.default_title', 'Shipment Update'));
                const readUrl = unread && item.id && listUrl ? `${listUrl}/${encodeURIComponent(item.id)}/read` : '';
                const titleMarkup = rawUrl
                    ? `<a href="${escapeText(rawUrl)}" ${readUrl ? `data-mark-read-on-click="${escapeText(readUrl)}"` : ''} class="font-semibold text-ink-primary hover:text-cyan-glow transition">${titleText}</a>`
                    : `<span class="font-semibold text-ink-primary">${titleText}</span>`;
                return `
                    <div class="rounded-xl border ${unread ? 'border-cyan-glow/45 bg-cyan-glow/10' : 'border-border-subtle bg-surface-0/70'} p-2.5 space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            ${titleMarkup}
                            ${unread ? `<button type="button" data-mark-read-id="${escapeText(item.id)}" class="text-[10px] font-semibold text-cyan-glow hover:underline shrink-0 cursor-pointer">${escapeText(t('notifications.mark_read', 'Mark read'))}</button>` : ''}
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
                    const ok = await markNotificationRead(`${listUrl}/${encodeURIComponent(id)}/read`);
                    if (ok) {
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
        if (userId) {
            connectPrivateNotificationSocket(root, userId, (livePayload) => {
                if (livePayload && (livePayload.title || livePayload.message)) {
                    showNotificationToast(livePayload);
                }
                fetchList();
            });
        }
    });
}
