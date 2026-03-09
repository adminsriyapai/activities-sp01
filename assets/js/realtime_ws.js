/*
 * Lightweight WebSocket manager with automatic reconnect and
 * fallback polling (20-30s by default) when socket is unavailable.
 */
(function attachRealtimeSocket(globalScope) {
    'use strict';

    function randomBetween(minMs, maxMs) {
        const min = Number.isFinite(Number(minMs)) ? Number(minMs) : 20000;
        const max = Number.isFinite(Number(maxMs)) ? Number(maxMs) : 30000;
        const low = Math.max(1000, Math.min(min, max));
        const high = Math.max(low, Math.max(min, max));
        return low + Math.floor(Math.random() * (high - low + 1));
    }

    function normalizePath(pathValue) {
        const path = String(pathValue || '/ws').trim();
        if (!path) return '/ws';
        if (/^wss?:\/\//i.test(path)) return path;
        return path.startsWith('/') ? path : `/${path}`;
    }

    function buildWsUrl(config) {
        const cfg = config || {};
        const path = normalizePath(cfg.wsPath);
        if (/^wss?:\/\//i.test(path)) return path;

        const pageIsHttps = globalScope.location && globalScope.location.protocol === 'https:';
        const schemeRaw = String(cfg.wsScheme || '').trim().toLowerCase();
        const scheme = (schemeRaw === 'ws' || schemeRaw === 'wss')
            ? schemeRaw
            : (pageIsHttps ? 'wss' : 'ws');

        const host = String(cfg.wsHost || (globalScope.location ? globalScope.location.hostname : '') || '').trim();
        const configuredPort = Number(cfg.wsPort || 0);
        const pagePort = Number((globalScope.location && globalScope.location.port) || 0);
        const portNum = configuredPort > 0 ? configuredPort : pagePort;
        const hasExplicitPort = Number.isFinite(portNum) && portNum > 0;
        const isDefaultPort = (scheme === 'wss' && portNum === 443) || (scheme === 'ws' && portNum === 80);
        const portPart = hasExplicitPort && !isDefaultPort ? `:${portNum}` : '';

        return `${scheme}://${host}${portPart}${path}`;
    }

    function createRealtimeSocket(config, handlers) {
        const cfg = config || {};
        const cb = handlers || {};
        const socketName = String(cb.name || 'realtime');
        const wsEnabled = cfg.wsEnabled !== false;
        const wsUrl = buildWsUrl(cfg);

        const fallbackMinMs = Number(cfg.fallbackMinMs || 20000);
        const fallbackMaxMs = Number(cfg.fallbackMaxMs || 30000);
        const reconnectMinMs = Number(cfg.reconnectMinMs || 1000);
        const reconnectMaxMs = Number(cfg.reconnectMaxMs || 15000);

        let started = false;
        let stopped = false;
        let ws = null;
        let reconnectTimer = null;
        let fallbackTimer = null;
        let keepAliveTimer = null;
        let snapshotProbeTimer = null;
        let reconnectAttempt = 0;
        let connecting = false;
        let fallbackRunning = false;
        let sawBookingUpdate = false;

        const safeCall = (fn, ...args) => {
            if (typeof fn !== 'function') return;
            try {
                fn(...args);
            } catch (err) {
                if (typeof cb.onDebug === 'function') {
                    cb.onDebug(`[${socketName}] callback error: ${err && err.message ? err.message : err}`);
                }
            }
        };

        const clearTimers = () => {
            if (reconnectTimer) {
                clearTimeout(reconnectTimer);
                reconnectTimer = null;
            }
            if (fallbackTimer) {
                clearTimeout(fallbackTimer);
                fallbackTimer = null;
            }
            if (keepAliveTimer) {
                clearInterval(keepAliveTimer);
                keepAliveTimer = null;
            }
            if (snapshotProbeTimer) {
                clearTimeout(snapshotProbeTimer);
                snapshotProbeTimer = null;
            }
        };

        const scheduleFallbackPoll = () => {
            if (stopped || fallbackRunning) return;
            fallbackRunning = true;

            const tick = async () => {
                if (stopped || !fallbackRunning) return;
                safeCall(cb.onDebug, `[${socketName}] fallback polling tick`);
                try {
                    if (typeof cb.onFallbackPoll === 'function') {
                        await cb.onFallbackPoll();
                    }
                } finally {
                    if (!stopped && fallbackRunning) {
                        fallbackTimer = setTimeout(tick, randomBetween(fallbackMinMs, fallbackMaxMs));
                    }
                }
            };

            fallbackTimer = setTimeout(tick, randomBetween(fallbackMinMs, fallbackMaxMs));
        };

        const stopFallbackPoll = () => {
            fallbackRunning = false;
            if (fallbackTimer) {
                clearTimeout(fallbackTimer);
                fallbackTimer = null;
            }
        };

        const scheduleReconnect = () => {
            if (stopped || !wsEnabled) return;
            if (reconnectTimer) return;

            const expDelay = Math.min(
                reconnectMaxMs,
                reconnectMinMs * Math.max(1, Math.pow(1.6, reconnectAttempt))
            );
            const jitter = Math.floor(Math.random() * 500);
            const delay = expDelay + jitter;

            reconnectAttempt += 1;
            reconnectTimer = setTimeout(() => {
                reconnectTimer = null;
                connect();
            }, delay);
        };

        const startSnapshotProbe = () => {
            if (snapshotProbeTimer) {
                clearTimeout(snapshotProbeTimer);
                snapshotProbeTimer = null;
            }
            // If the endpoint never emits booking_update, don't stay "connected but stale".
            snapshotProbeTimer = setTimeout(async () => {
                if (stopped) return;
                const socketOpen = Boolean(ws && ws.readyState === WebSocket.OPEN);
                if (!socketOpen || sawBookingUpdate) return;

                safeCall(cb.onDebug, `[${socketName}] no booking_update snapshot, switching to fallback`);
                try {
                    if (typeof cb.onFallbackPoll === 'function') {
                        await cb.onFallbackPoll();
                    }
                } catch (err) {
                    safeCall(cb.onError, err);
                } finally {
                    closeSocket();
                    scheduleFallbackPoll();
                    scheduleReconnect();
                }
            }, 6000);
        };

        const send = (payload) => {
            if (!ws || ws.readyState !== WebSocket.OPEN) return false;
            try {
                const data = typeof payload === 'string' ? payload : JSON.stringify(payload);
                ws.send(data);
                return true;
            } catch (err) {
                safeCall(cb.onDebug, `[${socketName}] send failed: ${err && err.message ? err.message : err}`);
                return false;
            }
        };

        const closeSocket = () => {
            if (!ws) return;
            try {
                ws.onopen = null;
                ws.onmessage = null;
                ws.onerror = null;
                ws.onclose = null;
                ws.close();
            } catch (err) {
                safeCall(cb.onDebug, `[${socketName}] close failed: ${err && err.message ? err.message : err}`);
            } finally {
                ws = null;
            }
        };

        const connect = () => {
            if (!started || stopped || !wsEnabled) return;
            if (connecting) return;
            if (ws && (ws.readyState === WebSocket.OPEN || ws.readyState === WebSocket.CONNECTING)) return;

            connecting = true;

            try {
                ws = new WebSocket(wsUrl);
            } catch (err) {
                connecting = false;
                safeCall(cb.onError, err);
                scheduleFallbackPoll();
                scheduleReconnect();
                return;
            }

            ws.onopen = () => {
                connecting = false;
                reconnectAttempt = 0;
                stopFallbackPoll();
                safeCall(cb.onOpen);
                safeCall(cb.onDebug, `[${socketName}] connected`);
                sawBookingUpdate = false;

                send({ type: 'hello', source: socketName, ts: Date.now() });
                keepAliveTimer = setInterval(() => {
                    send({ type: 'ping', ts: Date.now() });
                }, 15000);
                startSnapshotProbe();
            };

            ws.onmessage = (evt) => {
                if (!evt || typeof evt.data !== 'string') return;
                let payload = null;
                try {
                    payload = JSON.parse(evt.data);
                } catch (err) {
                    safeCall(cb.onDebug, `[${socketName}] invalid JSON payload`);
                    return;
                }
                const eventType = String(payload && payload.type ? payload.type : '').toLowerCase();
                if (eventType === 'booking_update') {
                    sawBookingUpdate = true;
                    if (snapshotProbeTimer) {
                        clearTimeout(snapshotProbeTimer);
                        snapshotProbeTimer = null;
                    }
                }
                safeCall(cb.onMessage, payload);
            };

            ws.onerror = (err) => {
                safeCall(cb.onError, err);
                safeCall(cb.onDebug, `[${socketName}] socket error`);
            };

            ws.onclose = () => {
                connecting = false;
                sawBookingUpdate = false;
                if (keepAliveTimer) {
                    clearInterval(keepAliveTimer);
                    keepAliveTimer = null;
                }
                if (snapshotProbeTimer) {
                    clearTimeout(snapshotProbeTimer);
                    snapshotProbeTimer = null;
                }
                safeCall(cb.onClose);
                safeCall(cb.onDebug, `[${socketName}] disconnected`);
                scheduleFallbackPoll();
                scheduleReconnect();
            };
        };

        return {
            start() {
                if (started) return;
                started = true;
                stopped = false;
                if (wsEnabled) {
                    connect();
                } else {
                    scheduleFallbackPoll();
                }
            },
            stop() {
                stopped = true;
                started = false;
                clearTimers();
                stopFallbackPoll();
                closeSocket();
            },
            send,
            isConnected() {
                return Boolean(ws && ws.readyState === WebSocket.OPEN);
            },
            url: wsUrl
        };
    }

    globalScope.createRealtimeSocket = createRealtimeSocket;
})(window);
