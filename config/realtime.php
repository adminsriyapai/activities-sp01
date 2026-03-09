<?php
/**
 * Realtime/WebSocket configuration helpers.
 */

declare(strict_types=1);

function getRealtimeConfig(): array
{
    $enabledEnv = getenv('REALTIME_WS_ENABLED');
    $enabledParsed = filter_var(
        $enabledEnv === false || $enabledEnv === '' ? '1' : $enabledEnv,
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    );

    $path = trim((string)(getenv('REALTIME_WS_PATH') ?: '/ws'));
    if ($path === '') {
        $path = '/ws';
    } elseif ($path[0] !== '/' && stripos($path, 'ws://') !== 0 && stripos($path, 'wss://') !== 0) {
        $path = '/' . $path;
    }

    return [
        'ws_enabled' => $enabledParsed !== false,
        'ws_scheme' => trim((string)(getenv('REALTIME_WS_SCHEME') ?: 'auto')),
        'ws_host' => trim((string)(getenv('REALTIME_WS_HOST') ?: '')),
        // 0 = use current page port (recommended behind nginx reverse proxy /ws).
        'ws_port' => (int)(getenv('REALTIME_WS_PORT') ?: 0),
        'ws_path' => $path,
        'fallback_min_ms' => (int)(getenv('REALTIME_FALLBACK_MIN_MS') ?: 20000),
        'fallback_max_ms' => (int)(getenv('REALTIME_FALLBACK_MAX_MS') ?: 30000),
    ];
}
