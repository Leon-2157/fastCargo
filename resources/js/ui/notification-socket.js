export function getCsrfToken() {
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

export function connectPrivateNotificationSocket(root, userId, onNotification) {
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
    const pollTimer = setInterval(() => {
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

