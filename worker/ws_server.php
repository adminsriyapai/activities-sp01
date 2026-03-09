<?php
/**
 * Lightweight WebSocket broadcaster (PHP CLI).
 *
 * Pushes booking/system state updates to connected clients.
 *
 * Usage:
 *   php worker/ws_server.php
 *   php worker/ws_server.php --host=0.0.0.0 --port=8081 --tick=1000
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/realtime.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/seat_authority.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must run in CLI mode.\n");
    exit(1);
}

set_time_limit(0);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Bangkok');

$opts = getopt('', ['host::', 'port::', 'tick::']);

$host = trim((string)($opts['host'] ?? getenv('REALTIME_WS_BIND') ?: '0.0.0.0'));
$port = (int)($opts['port'] ?? getenv('REALTIME_WS_SERVER_PORT') ?: 8081);
$tickMs = max(200, (int)($opts['tick'] ?? getenv('REALTIME_WS_TICK_MS') ?: 1000));

if ($port <= 0 || $port > 65535) {
    fwrite(STDERR, "Invalid port: {$port}\n");
    exit(1);
}

$socketContext = stream_context_create();
$server = @stream_socket_server(
    "tcp://{$host}:{$port}",
    $errno,
    $errstr,
    STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    $socketContext
);

if (!$server) {
    fwrite(STDERR, "Cannot start WebSocket server: {$errstr} ({$errno})\n");
    exit(1);
}

stream_set_blocking($server, false);

$pdo = getDB();

/**
 * @param resource $client
 */
function wsSendFrame($client, string $payload, int $opcode = 0x1): bool
{
    $finAndOpcode = 0x80 | ($opcode & 0x0f);
    $len = strlen($payload);

    if ($len <= 125) {
        $header = pack('CC', $finAndOpcode, $len);
    } elseif ($len <= 65535) {
        $header = pack('CCn', $finAndOpcode, 126, $len);
    } else {
        $header = pack('CCNN', $finAndOpcode, 127, 0, $len);
    }

    $written = @fwrite($client, $header . $payload);
    return $written !== false;
}

/**
 * @param resource $client
 */
function wsSendJson($client, array $payload): bool
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return false;
    }
    return wsSendFrame($client, $json, 0x1);
}

/**
 * @param resource $client
 */
function wsHandshake($client, string $buffer): bool
{
    if (!preg_match('/Sec-WebSocket-Key:\s*(.+)\r\n/i', $buffer, $m)) {
        return false;
    }
    $key = trim($m[1]);
    $accept = base64_encode(
        sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true)
    );

    $response = "HTTP/1.1 101 Switching Protocols\r\n"
        . "Upgrade: websocket\r\n"
        . "Connection: Upgrade\r\n"
        . "Sec-WebSocket-Accept: {$accept}\r\n\r\n";

    return @fwrite($client, $response) !== false;
}

/**
 * Parse masked websocket frames from client.
 *
 * @return array{frames: array<int, array{opcode:int,payload:string}>, remaining:string}
 */
function wsParseFrames(string $buffer): array
{
    $frames = [];
    $offset = 0;
    $total = strlen($buffer);

    while (($total - $offset) >= 2) {
        $b1 = ord($buffer[$offset]);
        $b2 = ord($buffer[$offset + 1]);
        $opcode = $b1 & 0x0f;
        $masked = ($b2 & 0x80) !== 0;
        $len = $b2 & 0x7f;
        $cursor = $offset + 2;

        if ($len === 126) {
            if (($total - $cursor) < 2) break;
            $len = unpack('n', substr($buffer, $cursor, 2))[1];
            $cursor += 2;
        } elseif ($len === 127) {
            if (($total - $cursor) < 8) break;
            $parts = unpack('N2', substr($buffer, $cursor, 8));
            $len = ($parts[1] << 32) + $parts[2];
            $cursor += 8;
        }

        $maskKey = '';
        if ($masked) {
            if (($total - $cursor) < 4) break;
            $maskKey = substr($buffer, $cursor, 4);
            $cursor += 4;
        }

        if (($total - $cursor) < $len) break;
        $payload = substr($buffer, $cursor, $len);
        $cursor += $len;

        if ($masked) {
            $decoded = '';
            for ($i = 0; $i < $len; $i++) {
                $decoded .= $payload[$i] ^ $maskKey[$i % 4];
            }
            $payload = $decoded;
        }

        $frames[] = [
            'opcode' => $opcode,
            'payload' => $payload,
        ];
        $offset = $cursor;
    }

    return [
        'frames' => $frames,
        'remaining' => substr($buffer, $offset),
    ];
}

/**
 * @return array<string, mixed>
 */
function getRealtimeSnapshot(PDO $pdo): array
{
    $raw = getSystemConfig($pdo);
    $tableConfig = getTableConfig($raw);
    $redis = getSeatRedis();
    $seatReady = $redis && ensureSeatAuthorityReady($pdo, $redis);
    $version = $seatReady
        ? seatAuthorityGetVersion($pdo, $redis)
        : getBookingVersion($pdo);

    $snapshot = [
        'type' => 'booking_update',
        'version' => $version,
        'changed' => true,
        'is_open' => $tableConfig['isOpen'],
        'is_enabled' => $tableConfig['is_enabled'] ?? true,
        'allow_student_cancel' => $tableConfig['allow_student_cancel'] ?? true,
        'start_datetime' => (string)($tableConfig['start_datetime'] ?? ''),
        'end_datetime' => (string)($tableConfig['end_datetime'] ?? ''),
        'server_time' => time(),
        'club_counts' => [],
        'club_meta_hash' => '',
    ];

    if ($seatReady) {
        $clubMetaMap = seatAuthorityGetClubMetaMap($redis, false);
        $clubIds = array_keys($clubMetaMap);
        $snapshot['club_counts'] = seatAuthorityGetBookedCounts($redis, $clubIds);
        $metaJson = json_encode($clubMetaMap, JSON_UNESCAPED_UNICODE);
        $snapshot['club_meta_hash'] = is_string($metaJson)
            ? substr(sha1($metaJson), 0, 16)
            : '';
    } else {
        // DB fallback path keeps ws deltas alive even when Redis seat authority is unavailable.
        $rows = $pdo->query("
            SELECT c.id, c.name, c.description, c.teacher_name, c.place, c.max_seats, c.level_required, c.is_active,
                   COALESCE(b.cnt, 0) AS student_count
            FROM clubs c
            LEFT JOIN (
                SELECT table_id, COUNT(*) AS cnt
                FROM bookings
                GROUP BY table_id
            ) b ON b.table_id = c.id
            WHERE c.is_active = 1
            ORDER BY c.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $clubCounts = [];
        $clubMetaMap = [];
        foreach ($rows as $row) {
            $clubId = (int)($row['id'] ?? 0);
            if ($clubId <= 0) {
                continue;
            }
            $maxSeats = max(0, (int)($row['max_seats'] ?? 0));
            $booked = max(0, (int)($row['student_count'] ?? 0));
            if ($booked > $maxSeats) {
                $booked = $maxSeats;
            }
            $clubCounts[$clubId] = $booked;
            $clubMetaMap[$clubId] = [
                'id' => $clubId,
                'name' => (string)($row['name'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
                'teacher_name' => (string)($row['teacher_name'] ?? ''),
                'place' => (string)($row['place'] ?? ''),
                'max_seats' => $maxSeats,
                'level_required' => (string)($row['level_required'] ?? 'all'),
                'is_active' => (int)($row['is_active'] ?? 1) === 1 ? 1 : 0,
            ];
        }

        $snapshot['club_counts'] = $clubCounts;
        $metaJson = json_encode($clubMetaMap, JSON_UNESCAPED_UNICODE);
        $snapshot['club_meta_hash'] = is_string($metaJson)
            ? substr(sha1($metaJson), 0, 16)
            : '';
    }

    return $snapshot;
}

/**
 * @param mixed $rawCounts
 * @return array<int, int>
 */
function normalizeClubCounts($rawCounts): array
{
    if (!is_array($rawCounts)) {
        return [];
    }

    $normalized = [];
    foreach ($rawCounts as $clubIdRaw => $countRaw) {
        $clubId = (int)$clubIdRaw;
        if ($clubId <= 0) {
            continue;
        }
        $normalized[$clubId] = max(0, (int)$countRaw);
    }

    if (!empty($normalized)) {
        ksort($normalized, SORT_NUMERIC);
    }
    return $normalized;
}

/**
 * @param array<int, int> $previous
 * @param array<int, int> $current
 * @return array<int>
 */
function diffClubCounts(array $previous, array $current): array
{
    $changed = [];
    $clubIds = array_values(array_unique(array_merge(array_keys($previous), array_keys($current))));
    foreach ($clubIds as $clubIdRaw) {
        $clubId = (int)$clubIdRaw;
        if ($clubId <= 0) {
            continue;
        }
        $before = max(0, (int)($previous[$clubId] ?? 0));
        $after = max(0, (int)($current[$clubId] ?? 0));
        if ($before !== $after) {
            $changed[] = $clubId;
        }
    }
    sort($changed, SORT_NUMERIC);
    return $changed;
}

/**
 * @param array<int, array{stream: resource, handshake: bool, buffer: string}> $clients
 */
function broadcastSnapshot(array &$clients, array $snapshot): void
{
    foreach ($clients as $id => $client) {
        if (!$client['handshake']) {
            continue;
        }
        if (!wsSendJson($client['stream'], $snapshot)) {
            @fclose($client['stream']);
            unset($clients[$id]);
        }
    }
}

$clients = [];
$lastSignature = '';
$lastTickAt = 0;
$lastClubCounts = [];
$lastClubMetaHash = '';
$latestSnapshot = null;

fwrite(STDOUT, "[ws] started on {$host}:{$port}, tick={$tickMs}ms\n");

while (true) {
    $readSockets = [$server];
    foreach ($clients as $c) {
        $readSockets[] = $c['stream'];
    }

    $write = null;
    $except = null;
    $sec = 0;
    $usec = 200000; // 200ms

    $changed = @stream_select($readSockets, $write, $except, $sec, $usec);
    if ($changed === false) {
        usleep(100000);
        continue;
    }

    foreach ($readSockets as $sock) {
        if ($sock === $server) {
            $client = @stream_socket_accept($server, 0);
            if ($client) {
                stream_set_blocking($client, false);
                $id = (int)$client;
                $clients[$id] = [
                    'stream' => $client,
                    'handshake' => false,
                    'buffer' => '',
                ];
            }
            continue;
        }

        $id = (int)$sock;
        if (!isset($clients[$id])) {
            continue;
        }

        $chunk = @fread($sock, 8192);
        if ($chunk === '' || $chunk === false) {
            @fclose($sock);
            unset($clients[$id]);
            continue;
        }

        $clients[$id]['buffer'] .= $chunk;

        if (!$clients[$id]['handshake']) {
            if (strpos($clients[$id]['buffer'], "\r\n\r\n") === false) {
                continue;
            }
            $ok = wsHandshake($sock, $clients[$id]['buffer']);
            $clients[$id]['buffer'] = '';
            if (!$ok) {
                @fclose($sock);
                unset($clients[$id]);
                continue;
            }
            $clients[$id]['handshake'] = true;
            // Send immediate snapshot to fresh client.
            if (!is_array($latestSnapshot)) {
                $latestSnapshot = getRealtimeSnapshot($pdo);
                $initialCounts = normalizeClubCounts($latestSnapshot['club_counts'] ?? []);
                $latestSnapshot['changed_club_ids'] = array_values(array_keys($initialCounts));
                $latestSnapshot['meta_changed'] = true;
                $lastClubCounts = $initialCounts;
                $lastClubMetaHash = (string)($latestSnapshot['club_meta_hash'] ?? '');
            }
            wsSendJson($sock, $latestSnapshot);
            continue;
        }

        $parsed = wsParseFrames($clients[$id]['buffer']);
        $clients[$id]['buffer'] = $parsed['remaining'];

        foreach ($parsed['frames'] as $frame) {
            $opcode = (int)$frame['opcode'];
            $payload = $frame['payload'];

            if ($opcode === 0x8) { // close
                @fclose($sock);
                unset($clients[$id]);
                continue 2;
            }
            if ($opcode === 0x9) { // ping
                wsSendFrame($sock, $payload, 0xA); // pong
                continue;
            }
            if ($opcode !== 0x1) {
                continue;
            }

            $data = json_decode($payload, true);
            if (!is_array($data)) {
                continue;
            }

            $type = strtolower(trim((string)($data['type'] ?? '')));
            if ($type === 'ping') {
                wsSendJson($sock, [
                    'type' => 'pong',
                    'server_time' => time(),
                ]);
                continue;
            }
            if ($type === 'hello' || $type === 'sync') {
                if (!is_array($latestSnapshot)) {
                    $latestSnapshot = getRealtimeSnapshot($pdo);
                    $initialCounts = normalizeClubCounts($latestSnapshot['club_counts'] ?? []);
                    $latestSnapshot['changed_club_ids'] = array_values(array_keys($initialCounts));
                    $latestSnapshot['meta_changed'] = true;
                    $lastClubCounts = $initialCounts;
                    $lastClubMetaHash = (string)($latestSnapshot['club_meta_hash'] ?? '');
                }
                wsSendJson($sock, $latestSnapshot);
                continue;
            }
        }
    }

    $nowMs = (int)floor(microtime(true) * 1000);
    if (($nowMs - $lastTickAt) < $tickMs) {
        continue;
    }
    $lastTickAt = $nowMs;

    $hasHandshakeClient = false;
    foreach ($clients as $clientState) {
        if (!empty($clientState['handshake'])) {
            $hasHandshakeClient = true;
            break;
        }
    }
    if (!$hasHandshakeClient) {
        $latestSnapshot = null;
        continue;
    }

    try {
        $snapshot = getRealtimeSnapshot($pdo);
        $currentCounts = normalizeClubCounts($snapshot['club_counts'] ?? []);
        $changedClubIds = diffClubCounts($lastClubCounts, $currentCounts);
        $clubMetaHash = (string)($snapshot['club_meta_hash'] ?? '');
        $countsJson = json_encode($currentCounts);
        $clubCountsHash = is_string($countsJson)
            ? substr(sha1($countsJson), 0, 16)
            : '';
        $metaChanged = ($clubMetaHash !== $lastClubMetaHash);

        if (empty($lastClubCounts) && empty($changedClubIds) && !empty($currentCounts)) {
            $changedClubIds = array_values(array_keys($currentCounts));
        }

        $snapshot['changed_club_ids'] = $changedClubIds;
        $snapshot['meta_changed'] = $metaChanged;
        $latestSnapshot = $snapshot;

        $signature = implode('|', [
            (string)($snapshot['version'] ?? 0),
            !empty($snapshot['is_open']) ? '1' : '0',
            !empty($snapshot['is_enabled']) ? '1' : '0',
            !empty($snapshot['allow_student_cancel']) ? '1' : '0',
            (string)($snapshot['start_datetime'] ?? ''),
            (string)($snapshot['end_datetime'] ?? ''),
            $clubMetaHash,
            $clubCountsHash,
        ]);

        $hasCountDelta = !empty($changedClubIds);
        if ($signature !== $lastSignature || $hasCountDelta) {
            $lastSignature = $signature;
            broadcastSnapshot($clients, $snapshot);
        }

        $lastClubCounts = $currentCounts;
        $lastClubMetaHash = $clubMetaHash;
    } catch (Throwable $e) {
        fwrite(STDERR, '[ws] snapshot error: ' . $e->getMessage() . "\n");
    }
}
