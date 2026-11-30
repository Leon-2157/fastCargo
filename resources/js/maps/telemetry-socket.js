export function updateStreamBadge() {}

export function ensureCornerStatusBadge() {
    return null;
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

    const role = document.body.dataset.portalRole;
    const operatorCountry = document.body.dataset.operatorCountry;
    const channel = role === 'admin'
        ? 'private-cargo-fleet.admin'
        : options.bookingId
            ? `private-cargo-fleet.booking.${options.bookingId}`
            : role === 'operator' && operatorCountry
                ? `private-cargo-fleet.country.${operatorCountry}`
                : null;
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

    if (!key || !channel || typeof WebSocket === 'undefined') {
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
                closeSocketQuietly();
                emitStatus(false, { state: navigator.onLine === false ? 'offline' : 'reconnecting', attempt, online: navigator.onLine });
                scheduleReconnect();
            }, 8000);

            ws.addEventListener('message', async (ev) => {
                if (socket !== ws || closed) return;
                if (wsConnected) resetHeartbeat(ws);
                try {
                    const msg = JSON.parse(ev.data);
                    if (msg?.event === 'pusher:connection_established' && !subscribed) {
                        subscribed = true;
                        const handshake = typeof msg.data === 'string' ? JSON.parse(msg.data) : msg.data;
                        const response = await fetch('/broadcasting/auth', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                            },
                            body: JSON.stringify({ socket_id: handshake.socket_id, channel_name: channel }),
                        });
                        if (!response.ok || closed || socket !== ws) return;
                        const authorization = await response.json();
                        if (!authorization.auth || ws.readyState !== WebSocket.OPEN) return;
                        ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel, auth: authorization.auth } }));
                        return;
                    }
                    if (msg?.event === 'pusher_internal:subscription_succeeded' && msg.channel === channel) {
                        const wasDisconnected = !wsConnected && attempt > 0;
                        wsConnected = true;
                        attempt = 0;
                        clearReconnectTimer();
                        clearTimeout(connectTimeoutTimer);
                        connectTimeoutTimer = null;
                        stopFallbackPolling();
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
                    if (wsConnected && msg?.event === 'fleet.location.updated' && msg.channel === channel && msg.data) {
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
    startFallbackPolling();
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
