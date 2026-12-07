import { t } from './i18n.js';
import { sameOriginUrl } from './same-origin-url.js';
import { announceStatus, statusRegion } from './announce-status.js';
import { connectPrivateNotificationSocket, getCsrfToken } from './notification-socket.js';

function makeElement(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    if (text != null) node.textContent = text;
    return node;
}

function notificationTitle(data) {
    const url = sameOriginUrl(data.url);
    const className = 'font-semibold text-ink-primary' + (url ? ' hover:text-cyan-glow transition' : '');
    const node = makeElement(url ? 'a' : 'span', className, data.title || t('notifications.default_title', 'Shipment Update'));
    if (url) node.href = url;
    return node;
}

function markNotificationRead(readUrl) {
    const url = sameOriginUrl(readUrl);
    if (!url) return Promise.resolve(false);
    return fetch(url, {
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
    let stack = document.getElementById('fcNotificationToastStack');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'fcNotificationToastStack';
        stack.className = 'fixed top-20 right-4 z-[60] flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2 pointer-events-none';
        document.body.appendChild(stack);
    }

    const toast = makeElement('div', 'pointer-events-auto rounded-xl border border-cyan-glow/40 bg-surface-1/95 p-3 shadow-xl backdrop-blur text-xs text-ink-primary transition-opacity duration-300');
    const row = makeElement('div', 'flex items-start justify-between gap-2');
    const dismissButton = makeElement('button', 'text-ink-muted hover:text-ink-primary cursor-pointer px-1', '×');
    dismissButton.type = 'button';
    dismissButton.setAttribute('aria-label', t('notifications.dismiss', 'Dismiss notification'));
    row.append(notificationTitle(d), dismissButton);
    toast.append(row);
    if (d.message) toast.append(makeElement('p', 'mt-1 text-[11px] text-ink-secondary leading-snug', d.message));

    let timer;
    const dismiss = () => {
        clearTimeout(timer);
        toast.style.opacity = '0';
        setTimeout(() => toast.remove(), 250);
    };
    const scheduleDismiss = () => {
        clearTimeout(timer);
        if (!toast.matches(':hover, :focus-within')) timer = setTimeout(dismiss, 7000);
    };
    toast.addEventListener('pointerenter', () => clearTimeout(timer));
    toast.addEventListener('pointerleave', scheduleDismiss);
    toast.addEventListener('focusin', () => clearTimeout(timer));
    toast.addEventListener('focusout', () => requestAnimationFrame(scheduleDismiss));
    dismissButton.addEventListener('click', dismiss);
    stack.prepend(toast);
    scheduleDismiss();
    announceStatus([d.title || t('notifications.default_title', 'Shipment Update'), d.message].filter(Boolean).join(' '));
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
    if (roots.length) statusRegion();
    roots.forEach((root) => {
        if (root.dataset.fcNotifBound === '1') {
            return;
        }
        root.dataset.fcNotifBound = '1';

        const listUrl = sameOriginUrl(root.getAttribute('data-notifications-url'));
        const readAllUrl = sameOriginUrl(root.getAttribute('data-read-all-url'));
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

        const renderItems = (items, restoreFocus = false) => {
            if (!listEl) return;
            if (!Array.isArray(items) || items.length === 0) {
                listEl.replaceChildren(makeElement('p', 'py-4 text-center text-ink-muted', t('notifications.empty', 'No new operational notifications.')));
                if (restoreFocus) triggerEl?.focus({ preventScroll: true });
                return;
            }
            const fragment = document.createDocumentFragment();
            for (const item of items) {
                const data = item.data || {};
                const unread = !item.read_at;
                const variant = unread ? 'border-cyan-glow/45 bg-cyan-glow/10' : 'border-border-subtle bg-surface-0/70';
                const card = makeElement('div', `rounded-xl border ${variant} p-2.5 space-y-1`);
                const heading = makeElement('div', 'flex items-start justify-between gap-2');
                const title = notificationTitle(data);
                const readUrl = unread && item.id && listUrl ? `${listUrl}/${encodeURIComponent(item.id)}/read` : null;
                if (readUrl && title.tagName === 'A') title.dataset.markReadOnClick = readUrl;
                heading.append(title);
                if (readUrl) {
                    const button = makeElement('button', 'text-[10px] font-semibold text-cyan-glow hover:underline shrink-0 cursor-pointer', t('notifications.mark_read', 'Mark read'));
                    button.type = 'button';
                    button.dataset.markReadId = item.id;
                    button.addEventListener('click', async (event) => {
                        event.stopPropagation();
                        if (await markNotificationRead(readUrl)) await fetchList(true);
                    });
                    heading.append(button);
                }
                const details = makeElement('div', 'flex items-center justify-between gap-2 text-[10px] font-mono text-ink-muted');
                details.append(makeElement('span', '', data.tracking_number), makeElement('span', '', item.time_ago));
                card.append(heading, makeElement('p', 'text-[11px] text-ink-secondary', data.message), details);
                fragment.append(card);
            }
            listEl.replaceChildren(fragment);
            if (restoreFocus) {
                (listEl.querySelector('a[href], button') || triggerEl)?.focus({ preventScroll: true });
            }
        };

        const fetchList = async (restoreFocus = false) => {
            if (!listUrl) return;
            try {
                const resp = await fetch(listUrl, { headers: { 'Accept': 'application/json' } });
                if (!resp.ok) return;
                const payload = await resp.json();
                updateBadge(payload.unread_count);
                renderItems(payload.notifications, restoreFocus);
            } catch {
                // Keep drawer silent on transient offline errors.
            }
        };

        triggerEl?.addEventListener('show.bs.dropdown', () => fetchList());
        triggerEl?.addEventListener('click', () => {
            if (triggerEl.getAttribute('aria-expanded') !== 'true') fetchList();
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
                await fetchList(true);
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
