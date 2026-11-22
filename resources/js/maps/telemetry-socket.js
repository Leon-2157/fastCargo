export function updateStreamBadge(badgeEl, connected, meta = {}) {
    if (!badgeEl) return;
    const isOnline = Boolean(connected);
    const state = meta.state || (isOnline ? 'online' : 'reconnecting');
    const label = isOnline
        ? 'Live AIS Stream Online'
        : state === 'offline'
            ? 'Offline — Reconnecting Telemetry Stream...'
            : 'Reconnecting Telemetry Stream...';

    if (badgeEl.dataset.cornerBadge === '1' || badgeEl.hasAttribute('data-fc-stream-badge')) {
        badgeEl.style.background = isOnline ? 'rgba(6, 78, 59, 0.92)' : 'rgba(120, 53, 15, 0.92)';
        badgeEl.style.border = `1px solid ${isOnline ? '#10B981' : '#F59E0B'}`;
        badgeEl.style.color = isOnline ? '#ECFDF5' : '#FEF3C7';
        badgeEl.innerHTML =
            `<span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:${isOnline ? '#10B981' : '#F59E0B'};flex-shrink:0;"></span>` +
            `<span>${label}</span>`;
        return;
    }

    badgeEl.className = `fc-badge ${isOnline ? 'fc-badge-emerald' : 'fc-badge-amber'}`;
    badgeEl.innerHTML =
        `<span style="display:inline-block;width:7px;height:7px;border-radius:9999px;background:${isOnline ? '#10B981' : '#F59E0B'};" aria-hidden="true"></span>` +
        `<span>${label}</span>`;
}

export function ensureCornerStatusBadge(containerEl) {
    if (!containerEl) return null;
    const existing = containerEl.querySelector('[data-fc-stream-badge]');
    if (existing) return existing;
    if (window.getComputedStyle(containerEl).position === 'static') {
        containerEl.style.position = 'relative';
    }
    const badge = document.createElement('div');
    badge.setAttribute('data-fc-stream-badge', '1');
    badge.setAttribute('role', 'status');
    badge.setAttribute('aria-live', 'polite');
    badge.dataset.cornerBadge = '1';
    updateStreamBadge(badge, false, { state: 'reconnecting' });
    containerEl.appendChild(badge);
    return badge;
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

export function connectFleetSocket(options = {}) {
    const onEvent = typeof options.onEvent === 'function' ? options.onEvent : () => {};
    const onStatus = typeof options.onStatus === 'function' ? options.onStatus : () => {};
    const statusBadgeEl = options.statusBadgeEl || null;
    const pollFn = typeof options.pollFn === 'function' ? options.pollFn : null;
    const pollIntervalMs = Math.max(1500, Number(options.pollIntervalMs || 2500));
    const pingIntervalMs = Math.max(5000, Number(options.pingIntervalMs || 20000));
    const pongTimeoutMs = Math.max(2000, Number(options.pongTimeoutMs || 6000));

    const emitStatus = (connected, meta = {}) => {
        updateStreamBadge(statusBadgeEl, connected, meta);
        onStatus(connected, meta);
    };

    if (window.Echo) {
        try {
            window.Echo.channel('cargo-fleet-telemetry').listen('.fleet.location.updated', onEvent);
            emitStatus(true, { state: 'online', attempt: 0, online: navigator.onLine });
            return () => {};
        } catch {
            // Fall back to direct Pusher v7 WebSocket when Echo channel binding throws.
        }
    }

    const key = String(options.pusherKey || '').trim();
    const configuredHost = String(options.pusherHost || '').trim();
    const configuredPort = String(options.pusherPort || '6001').trim();

    let closed = false;
    let socket = null;
    let reconnectTimer = null;
    let connectTimeoutTimer = null;
    let fallbackPollTimer = null;
    let pingTimer = null;
    let pongTimer = null;
    let attempt = 0;
    let wsConnected = false;

    const startFallbackPolling = () => {
        if (!pollFn || fallbackPollTimer) return;
        fallbackPollTimer = setInterval(() => {
            if (closed || wsConnected || document.visibilityState === 'hidden' || navigator.onLine === false) return;
            try { pollFn(); } catch { /* keep silent polling resilient */ }
        }, pollIntervalMs);
    };

    const stopFallbackPolling = () => {
        if (fallbackPollTimer) {
            clearInterval(fallbackPollTimer);
            fallbackPollTimer = null;
        }
    };

    if (!key || typeof WebSocket === 'undefined') {
        emitStatus(false, { state: 'polling', attempt: 0, online: navigator.onLine });
        startFallbackPolling();
        return () => {
            closed = true;
            stopFallbackPolling();
        };
    }

    const wsUrl = buildPusherWsUrl(key, configuredHost, configuredPort);
    const clearReconnectTimer = () => { if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; } };
    const clearHeartbeatTimers = () => {
        clearTimeout(connectTimeoutTimer);
        clearTimeout(pingTimer);
        clearTimeout(pongTimer);
        connectTimeoutTimer = pingTimer = pongTimer = null;
    };

    const closeSocketQuietly = () => {
        clearHeartbeatTimers();
        if (!socket) return;
        const ref = socket;
        socket = null;
        try {
            if (ref.readyState === WebSocket.OPEN || ref.readyState === WebSocket.CONNECTING) ref.close();
        } catch { /* ignore teardown errors */ }
    };

    const scheduleReconnect = () => {
        if (closed || navigator.onLine === false) return;
        clearReconnectTimer();
        const delay = Math.min(30000, 1000 * Math.pow(2, attempt)) + Math.floor(Math.random() * 400);
        attempt += 1;
        reconnectTimer = setTimeout(openSocket, delay);
    };

    const resetHeartbeat = (ws) => {
        clearHeartbeatTimers();
        if (closed || socket !== ws || !wsConnected) return;
        pingTimer = setTimeout(() => {
            if (closed || socket !== ws || !wsConnected || ws.readyState !== WebSocket.OPEN) return;
            try { ws.send(JSON.stringify({ event: 'pusher:ping', data: {} })); } catch { return; }
            pongTimer = setTimeout(() => {
                if (closed || socket !== ws) return;
                wsConnected = false;
                closeSocketQuietly();
                emitStatus(false, { state: navigator.onLine === false ? 'offline' : 'reconnecting', attempt, online: navigator.onLine });
                startFallbackPolling();
                scheduleReconnect();
            }, pongTimeoutMs);
        }, pingIntervalMs);
    };

    function openSocket() {
        if (closed) return;
        if (navigator.onLine === false) {
            wsConnected = false;
            emitStatus(false, { state: 'offline', attempt, online: false });
            startFallbackPolling();
            return;
        }

        closeSocketQuietly();
        let subscribed = false;

        try {
            const ws = new WebSocket(wsUrl);
            socket = ws;

            connectTimeoutTimer = setTimeout(() => {
                if (closed || socket !== ws || wsConnected) return;
                startFallbackPolling();
                if (ws.readyState === WebSocket.CONNECTING) {
                    closeSocketQuietly();
                    emitStatus(false, { state: navigator.onLine === false ? 'offline' : 'reconnecting', attempt, online: navigator.onLine });
                    scheduleReconnect();
                }
            }, 8000);

            ws.addEventListener('message', (ev) => {
                if (socket !== ws || closed) return;
                if (wsConnected) resetHeartbeat(ws);
                try {
                    const msg = JSON.parse(ev.data);
                    if (msg?.event === 'pusher:connection_established' && !subscribed) {
                        subscribed = true;
                        const wasDisconnected = !wsConnected && attempt > 0;
                        wsConnected = true;
                        attempt = 0;
                        clearReconnectTimer();
                        clearTimeout(connectTimeoutTimer);
                        connectTimeoutTimer = null;
                        stopFallbackPolling();
                        ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel: 'cargo-fleet-telemetry' } }));
                        emitStatus(true, { state: 'online', attempt: 0, online: true });
                        resetHeartbeat(ws);
                        if (wasDisconnected && pollFn) {
                            try { pollFn(); } catch { /* ignore */ }
                        }
                        return;
                    }
                    if (msg?.event === 'pusher:pong') return;
                    if (msg?.event === 'pusher:ping') {
                        ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
                        return;
                    }
                    if (msg?.event === 'fleet.location.updated' && msg.data) {
                        onEvent(typeof msg.data === 'string' ? JSON.parse(msg.data) : msg.data);
                    }
                } catch { /* ignore malformed frames */ }
            });

            ws.addEventListener('error', () => {
                if (socket !== ws || closed) return;
                clearHeartbeatTimers();
                wsConnected = false;
                emitStatus(false, { state: 'reconnecting', attempt, online: navigator.onLine });
                startFallbackPolling();
            });

            ws.addEventListener('close', () => {
                if (socket !== ws || closed) return;
                clearHeartbeatTimers();
                wsConnected = false;
                emitStatus(false, { state: navigator.onLine === false ? 'offline' : 'reconnecting', attempt, online: navigator.onLine });
                startFallbackPolling();
                scheduleReconnect();
            });
        } catch {
            wsConnected = false;
            emitStatus(false, { state: 'reconnecting', attempt, online: navigator.onLine });
            startFallbackPolling();
            scheduleReconnect();
        }
    }

    const handleOnline = () => {
        if (closed) return;
        attempt = 0;
        clearReconnectTimer();
        emitStatus(false, { state: 'reconnecting', attempt: 0, online: true });
        if (pollFn) {
            try { pollFn(); } catch { /* ignore */ }
        }
        openSocket();
    };

    const handleOffline = () => {
        if (closed) return;
        wsConnected = false;
        clearReconnectTimer();
        closeSocketQuietly();
        emitStatus(false, { state: 'offline', attempt, online: false });
    };

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    emitStatus(false, { state: navigator.onLine === false ? 'offline' : 'reconnecting', attempt: 0, online: navigator.onLine });
    openSocket();

    return () => {
        closed = true;
        clearReconnectTimer();
        stopFallbackPolling();
        window.removeEventListener('online', handleOnline);
        window.removeEventListener('offline', handleOffline);
        closeSocketQuietly();
    };
}

const socketApi = { updateStreamBadge, ensureCornerStatusBadge, connectFleetSocket };
if (typeof window !== 'undefined') {
    window.FastCargoTelemetrySocket = socketApi;
    window.FastCargoVehicleIcons = Object.assign(window.FastCargoVehicleIcons || {}, socketApi);
    delete window.FastCargoVehicleIcons.__fcShim;
}
