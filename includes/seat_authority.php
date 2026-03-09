<?php
/**
 * Redis-first seat authority for high-concurrency booking.
 * Database remains final-state storage (write-through or async worker).
 */

declare(strict_types=1);

function seatAuthorityEnabled(): bool
{
    return defined('SEAT_AUTHORITY_ENABLED') ? (bool)SEAT_AUTHORITY_ENABLED : false;
}

function seatDbWriteThroughEnabled(): bool
{
    return defined('SEAT_DB_WRITE_THROUGH') ? (bool)SEAT_DB_WRITE_THROUGH : true;
}

function seatKey(string $suffix): string
{
    $prefix = defined('REDIS_PREFIX') ? (string)REDIS_PREFIX : 'activities:';
    return $prefix . $suffix;
}

function getSeatRedis(): ?Redis
{
    static $redis = null;
    static $attempted = false;

    if ($attempted) {
        return $redis;
    }
    $attempted = true;

    if (!seatAuthorityEnabled() || !class_exists('Redis')) {
        return null;
    }

    $host = defined('REDIS_HOST') ? (string)REDIS_HOST : '127.0.0.1';
    $port = defined('REDIS_PORT') ? (int)REDIS_PORT : 6379;
    $password = defined('REDIS_PASSWORD') ? (string)REDIS_PASSWORD : '';
    $db = defined('REDIS_DB') ? (int)REDIS_DB : 0;
    $timeout = defined('REDIS_TIMEOUT') ? (float)REDIS_TIMEOUT : 1.0;

    try {
        $client = new Redis();
        if (!$client->connect($host, $port, $timeout)) {
            return null;
        }
        if ($password !== '') {
            $client->auth($password);
        }
        if ($db > 0) {
            $client->select($db);
        }
        $redis = $client;
    } catch (Throwable $e) {
        $redis = null;
    }

    return $redis;
}

function seatAuthorityGetVersion(PDO $pdo, ?Redis $redis = null): int
{
    $redis = $redis ?? getSeatRedis();
    if ($redis) {
        try {
            $version = (int)$redis->get(seatKey('booking:version'));
            if ($version > 0) {
                return $version;
            }
        } catch (Throwable $e) {
            // fallback to DB
        }
    }

    return getBookingVersion($pdo);
}

function seatAuthorityDeletePattern(Redis $redis, string $pattern): void
{
    $iterator = null;
    while (true) {
        $keys = $redis->scan($iterator, $pattern, 200);
        if ($keys === false) {
            break;
        }
        if (!empty($keys)) {
            $redis->del($keys);
        }
    }
}

function seatAuthorityLevelKeys(): array
{
    return ['m1', 'm2', 'm3', 'm4', 'm5', 'm6'];
}

function seatAuthorityNormalizeLevelKey(string $level): string
{
    $raw = trim($level);
    if ($raw === '') {
        return '';
    }

    $compact = strtolower(str_replace([' ', '.', '-', '_'], '', $raw));
    if (preg_match('/([1-6])/', $compact, $m)) {
        return 'm' . $m[1];
    }

    return '';
}

function seedSeatAuthorityFromDatabase(PDO $pdo, Redis $redis, bool $bumpVersion = false): void
{
    $numberedStatuses = getStudentNumberedStatuses();
    if (empty($numberedStatuses)) {
        $numberedStatuses = ['active'];
    }
    $statusInSql = "'" . implode("','", array_map('addslashes', $numberedStatuses)) . "'";

    $clubs = $pdo->query("
        SELECT id, name, description, teacher_name, place, max_seats, level_required, is_active
        FROM clubs
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $bookedRows = $pdo->query("
        SELECT table_id, COUNT(*) AS cnt
        FROM bookings
        GROUP BY table_id
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $bookedMap = [];
    foreach ($bookedRows as $row) {
        $bookedMap[(int)$row['table_id']] = (int)$row['cnt'];
    }

    $studentRows = $pdo->query("
        SELECT student_id, table_id
        FROM bookings
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $studentTotalsRows = $pdo->query("
        SELECT level, COUNT(*) AS cnt
        FROM students
        WHERE status IN ({$statusInSql})
        GROUP BY level
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $bookedByLevelRows = $pdo->query("
        SELECT s.level, COUNT(*) AS cnt
        FROM bookings b
        JOIN students s ON s.student_id = b.student_id
        WHERE s.status IN ({$statusInSql})
        GROUP BY s.level
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    seatAuthorityDeletePattern($redis, seatKey('booking:club:*:max'));
    seatAuthorityDeletePattern($redis, seatKey('booking:club:*:booked'));
    seatAuthorityDeletePattern($redis, seatKey('booking:student:*'));
    seatAuthorityDeletePattern($redis, seatKey('booking:stats:total:*'));
    seatAuthorityDeletePattern($redis, seatKey('booking:stats:booked:*'));
    $redis->del(seatKey('booking:club:meta'));
    $redis->del(seatKey('booking:club:ids'));

    $currentRedisVersion = max(0, (int)$redis->get(seatKey('booking:version')));
    $dbVersion = max(1, (int)getBookingVersion($pdo));
    $version = $dbVersion;
    if ($currentRedisVersion > 0) {
        $version = max($dbVersion, $currentRedisVersion);
    }
    if ($bumpVersion) {
        $version++;
    }

    $levelTotals = array_fill_keys(seatAuthorityLevelKeys(), 0);
    foreach ($studentTotalsRows as $row) {
        $levelKey = seatAuthorityNormalizeLevelKey((string)($row['level'] ?? ''));
        if ($levelKey === '') {
            continue;
        }
        $levelTotals[$levelKey] = max(0, (int)($row['cnt'] ?? 0));
    }

    $levelBooked = array_fill_keys(seatAuthorityLevelKeys(), 0);
    foreach ($bookedByLevelRows as $row) {
        $levelKey = seatAuthorityNormalizeLevelKey((string)($row['level'] ?? ''));
        if ($levelKey === '') {
            continue;
        }
        $levelBooked[$levelKey] = max(0, (int)($row['cnt'] ?? 0));
    }

    $redis->multi();
    $clubIds = [];
    foreach ($clubs as $club) {
        $clubId = (int)$club['id'];
        $maxSeats = max(0, (int)($club['max_seats'] ?? 0));
        $booked = max(0, (int)($bookedMap[$clubId] ?? 0));
        if ($booked > $maxSeats) {
            $booked = $maxSeats;
        }
        $redis->set(seatKey('booking:club:' . $clubId . ':max'), (string)$maxSeats);
        $redis->set(seatKey('booking:club:' . $clubId . ':booked'), (string)$booked);
        $clubIds[] = $clubId;

        $clubMetaJson = json_encode([
            'id' => $clubId,
            'name' => (string)($club['name'] ?? ''),
            'description' => (string)($club['description'] ?? ''),
            'teacher_name' => (string)($club['teacher_name'] ?? ''),
            'place' => (string)($club['place'] ?? ''),
            'max_seats' => $maxSeats,
            'level_required' => (string)($club['level_required'] ?? 'all'),
            'is_active' => (int)($club['is_active'] ?? 1) === 1 ? 1 : 0,
        ], JSON_UNESCAPED_UNICODE);
        if (is_string($clubMetaJson)) {
            $redis->hSet(seatKey('booking:club:meta'), (string)$clubId, $clubMetaJson);
        }
    }

    foreach ($studentRows as $row) {
        $studentId = trim((string)($row['student_id'] ?? ''));
        $clubId = (int)($row['table_id'] ?? 0);
        if ($studentId === '' || $clubId <= 0) {
            continue;
        }
        $redis->set(seatKey('booking:student:' . $studentId), (string)$clubId);
    }

    foreach (seatAuthorityLevelKeys() as $levelKey) {
        $redis->set(seatKey('booking:stats:total:' . $levelKey), (string)max(0, (int)($levelTotals[$levelKey] ?? 0)));
        $redis->set(seatKey('booking:stats:booked:' . $levelKey), (string)max(0, (int)($levelBooked[$levelKey] ?? 0)));
    }

    $clubIdsJson = json_encode($clubIds);
    $redis->set(seatKey('booking:club:ids'), is_string($clubIdsJson) ? $clubIdsJson : '[]');
    $redis->set(seatKey('booking:version'), (string)$version);
    $redis->set(seatKey('booking:stats:ready'), '1');
    $redis->set(seatKey('booking:seat_ready'), '1');
    $redis->exec();
}

function seatAuthorityGetClubMeta(Redis $redis, int $clubId): ?array
{
    if ($clubId <= 0) {
        return null;
    }

    $raw = $redis->hGet(seatKey('booking:club:meta'), (string)$clubId);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }

    return [
        'id' => (int)($decoded['id'] ?? $clubId),
        'name' => (string)($decoded['name'] ?? ''),
        'description' => (string)($decoded['description'] ?? ''),
        'teacher_name' => (string)($decoded['teacher_name'] ?? ''),
        'place' => (string)($decoded['place'] ?? ''),
        'max_seats' => max(0, (int)($decoded['max_seats'] ?? 0)),
        'level_required' => (string)($decoded['level_required'] ?? 'all'),
        'is_active' => (int)($decoded['is_active'] ?? 1) === 1 ? 1 : 0,
    ];
}

function seatAuthorityGetClubMetaMap(Redis $redis, bool $activeOnly = false): array
{
    $rawMap = $redis->hGetAll(seatKey('booking:club:meta'));
    if (!is_array($rawMap) || empty($rawMap)) {
        return [];
    }

    $result = [];
    foreach ($rawMap as $clubIdRaw => $raw) {
        if (!is_string($raw) || $raw === '') {
            continue;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            continue;
        }

        $clubId = (int)($decoded['id'] ?? $clubIdRaw);
        if ($clubId <= 0) {
            continue;
        }
        $isActive = (int)($decoded['is_active'] ?? 1) === 1 ? 1 : 0;
        if ($activeOnly && $isActive !== 1) {
            continue;
        }

        $result[$clubId] = [
            'id' => $clubId,
            'name' => (string)($decoded['name'] ?? ''),
            'description' => (string)($decoded['description'] ?? ''),
            'teacher_name' => (string)($decoded['teacher_name'] ?? ''),
            'place' => (string)($decoded['place'] ?? ''),
            'max_seats' => max(0, (int)($decoded['max_seats'] ?? 0)),
            'level_required' => (string)($decoded['level_required'] ?? 'all'),
            'is_active' => $isActive,
        ];
    }

    if (!empty($result)) {
        ksort($result, SORT_NUMERIC);
    }
    return $result;
}

function seatAuthorityGetLevelStats(Redis $redis): array
{
    try {
        if ((string)$redis->get(seatKey('booking:stats:ready')) !== '1') {
            return [];
        }
    } catch (Throwable $e) {
        return [];
    }

    $levels = seatAuthorityLevelKeys();
    $keys = [];
    foreach ($levels as $levelKey) {
        $keys[] = seatKey('booking:stats:total:' . $levelKey);
    }
    foreach ($levels as $levelKey) {
        $keys[] = seatKey('booking:stats:booked:' . $levelKey);
    }

    $values = $redis->mGet($keys);
    if (!is_array($values) || empty($values)) {
        return [];
    }

    $stats = [];
    foreach ($levels as $idx => $levelKey) {
        $stats[$levelKey] = [
            'total' => max(0, (int)($values[$idx] ?? 0)),
            'booked' => max(0, (int)($values[$idx + count($levels)] ?? 0)),
        ];
    }
    return $stats;
}

function ensureSeatAuthorityReady(PDO $pdo, ?Redis $redis = null): bool
{
    if (!seatAuthorityEnabled()) {
        return false;
    }

    $redis = $redis ?? getSeatRedis();
    if (!$redis) {
        return false;
    }

    $readyKey = seatKey('booking:seat_ready');
    try {
        if ((string)$redis->get($readyKey) === '1') {
            $clubIdsRaw = $redis->get(seatKey('booking:club:ids'));
            $statsReady = (string)$redis->get(seatKey('booking:stats:ready')) === '1';
            if (is_string($clubIdsRaw) && $statsReady) {
                return true;
            }
        }
    } catch (Throwable $e) {
        return false;
    }

    $lockKey = seatKey('booking:seat_init_lock');
    $hasLock = false;
    try {
        $hasLock = (bool)$redis->set($lockKey, (string)time(), ['nx', 'ex' => 20]);
        if ($hasLock) {
            seedSeatAuthorityFromDatabase($pdo, $redis, false);
            return true;
        }
    } catch (Throwable $e) {
        return false;
    } finally {
        if ($hasLock) {
            try {
                $redis->del($lockKey);
            } catch (Throwable $e) {
                // ignore unlock errors
            }
        }
    }

    return (string)$redis->get($readyKey) === '1';
}

function seatAuthorityIsReady(?Redis $redis = null): bool
{
    if (!seatAuthorityEnabled()) {
        return false;
    }

    $redis = $redis ?? getSeatRedis();
    if (!$redis) {
        return false;
    }

    try {
        return (string)$redis->get(seatKey('booking:seat_ready')) === '1';
    } catch (Throwable $e) {
        return false;
    }
}

function seatAuthorityResyncFromDatabase(PDO $pdo, ?Redis $redis = null): bool
{
    if (!seatAuthorityEnabled()) {
        return false;
    }
    $redis = $redis ?? getSeatRedis();
    if (!$redis) {
        return false;
    }
    seedSeatAuthorityFromDatabase($pdo, $redis, true);
    return true;
}

function seatAuthoritySetClubMax(Redis $redis, int $clubId, int $maxSeats): void
{
    if ($clubId <= 0) {
        return;
    }
    $redis->set(seatKey('booking:club:' . $clubId . ':max'), (string)max(0, $maxSeats));
}

function seatAuthorityGetBookedCounts(Redis $redis, array $clubIds): array
{
    $clubIds = array_values(array_unique(array_map('intval', $clubIds)));
    if (empty($clubIds)) {
        return [];
    }

    $keys = [];
    foreach ($clubIds as $id) {
        $keys[] = seatKey('booking:club:' . $id . ':booked');
    }

    $values = $redis->mGet($keys);
    $result = [];
    foreach ($clubIds as $idx => $id) {
        $result[$id] = max(0, (int)($values[$idx] ?? 0));
    }
    return $result;
}

function seatAuthorityGetStudentClub(Redis $redis, string $studentId): ?int
{
    $studentId = trim($studentId);
    if ($studentId === '') {
        return null;
    }
    $clubId = (int)$redis->get(seatKey('booking:student:' . $studentId));
    return $clubId > 0 ? $clubId : null;
}

function seatAuthorityReserve(Redis $redis, string $studentId, int $clubId, int $maxSeats, string $studentLevel = ''): array
{
    $studentId = trim($studentId);
    if ($studentId === '' || $clubId <= 0) {
        return ['success' => false, 'reason' => 'invalid_input'];
    }

    $levelKey = seatAuthorityNormalizeLevelKey($studentLevel);
    seatAuthoritySetClubMax($redis, $clubId, $maxSeats);

    $script = <<<'LUA'
local studentKey = KEYS[1]
local bookedKey = KEYS[2]
local maxKey = KEYS[3]
local versionKey = KEYS[4]
local clubId = ARGV[1]
local bookedLevelPrefix = ARGV[2] or ''
local levelKey = ARGV[3] or ''

if redis.call('EXISTS', studentKey) == 1 then
    local existingClub = redis.call('GET', studentKey)
    local version = tonumber(redis.call('GET', versionKey) or '1')
    return {0, existingClub, version}
end

local maxSeats = tonumber(redis.call('GET', maxKey) or '-1')
if maxSeats < 0 then
    return {-3, 0, 0}
end

local booked = tonumber(redis.call('GET', bookedKey) or '0')
if booked >= maxSeats then
    local version = tonumber(redis.call('GET', versionKey) or '1')
    return {-1, booked, version}
end

booked = redis.call('INCR', bookedKey)
if booked > maxSeats then
    redis.call('DECR', bookedKey)
    local version = tonumber(redis.call('GET', versionKey) or '1')
    return {-1, maxSeats, version}
end

redis.call('SET', studentKey, clubId)
if levelKey ~= '' then
    redis.call('INCR', bookedLevelPrefix .. levelKey)
end
local version = redis.call('INCR', versionKey)
return {1, booked, version}
LUA;

    $payload = $redis->eval(
        $script,
        [
            seatKey('booking:student:' . $studentId),
            seatKey('booking:club:' . $clubId . ':booked'),
            seatKey('booking:club:' . $clubId . ':max'),
            seatKey('booking:version'),
            (string)$clubId,
            seatKey('booking:stats:booked:'),
            $levelKey,
        ],
        4
    );

    if (!is_array($payload) || !isset($payload[0])) {
        return ['success' => false, 'reason' => 'redis_eval_failed'];
    }

    $status = (int)$payload[0];
    if ($status === 1) {
        return [
            'success' => true,
            'club_id' => $clubId,
            'booked' => max(0, (int)($payload[1] ?? 0)),
            'version' => max(1, (int)($payload[2] ?? 1)),
        ];
    }

    if ($status === 0) {
        return [
            'success' => false,
            'reason' => 'already_booked',
            'club_id' => (int)($payload[1] ?? 0),
            'version' => max(1, (int)($payload[2] ?? 1)),
        ];
    }

    if ($status === -1) {
        return [
            'success' => false,
            'reason' => 'full',
            'version' => max(1, (int)($payload[2] ?? 1)),
        ];
    }

    return ['success' => false, 'reason' => 'club_not_ready'];
}

function seatAuthorityCancel(Redis $redis, string $studentId, string $studentLevel = ''): array
{
    $studentId = trim($studentId);
    if ($studentId === '') {
        return ['success' => false, 'reason' => 'invalid_input'];
    }

    $levelKey = seatAuthorityNormalizeLevelKey($studentLevel);
    $script = <<<'LUA'
local studentKey = KEYS[1]
local versionKey = KEYS[2]
local bookedPrefix = ARGV[1]
local bookedLevelPrefix = ARGV[2] or ''
local levelKey = ARGV[3] or ''

local clubId = redis.call('GET', studentKey)
if not clubId then
    local version = tonumber(redis.call('GET', versionKey) or '1')
    return {0, 0, version}
end

local bookedKey = bookedPrefix .. clubId .. ':booked'
local booked = tonumber(redis.call('GET', bookedKey) or '0')
if booked > 0 then
    redis.call('DECR', bookedKey)
end
if levelKey ~= '' then
    local levelBookedKey = bookedLevelPrefix .. levelKey
    local levelBooked = tonumber(redis.call('GET', levelBookedKey) or '0')
    if levelBooked > 0 then
        redis.call('DECR', levelBookedKey)
    end
end

redis.call('DEL', studentKey)
local version = redis.call('INCR', versionKey)
return {1, clubId, version}
LUA;

    $payload = $redis->eval(
        $script,
        [
            seatKey('booking:student:' . $studentId),
            seatKey('booking:version'),
            seatKey('booking:club:'),
            seatKey('booking:stats:booked:'),
            $levelKey,
        ],
        2
    );

    if (!is_array($payload) || !isset($payload[0])) {
        return ['success' => false, 'reason' => 'redis_eval_failed'];
    }

    $status = (int)$payload[0];
    if ($status === 1) {
        return [
            'success' => true,
            'club_id' => (int)($payload[1] ?? 0),
            'version' => max(1, (int)($payload[2] ?? 1)),
        ];
    }

    return [
        'success' => false,
        'reason' => 'not_booked',
        'version' => max(1, (int)($payload[2] ?? 1)),
    ];
}

function seatAuthorityEnqueueEvent(Redis $redis, array $event): void
{
    $json = json_encode($event, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return;
    }
    $redis->rPush(seatKey('booking:events'), $json);
}

function seatAuthorityPopEvent(Redis $redis): ?array
{
    $raw = $redis->lPop(seatKey('booking:events'));
    if ($raw === false || $raw === null || $raw === '') {
        return null;
    }
    $decoded = json_decode((string)$raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    return $decoded;
}

function persistSeatEventToDatabase(PDO $pdo, array $event): void
{
    static $bookStmt = null;
    static $cancelStmt = null;

    $action = strtolower(trim((string)($event['action'] ?? '')));
    $studentId = trim((string)($event['student_id'] ?? ''));
    if ($studentId === '') {
        return;
    }

    if ($action === 'book') {
        $clubId = (int)($event['club_id'] ?? 0);
        if ($clubId <= 0) {
            return;
        }
        if ($bookStmt === null) {
            $bookStmt = $pdo->prepare("
                INSERT INTO bookings (student_id, table_id, booked_at)
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    table_id = VALUES(table_id),
                    booked_at = VALUES(booked_at)
            ");
        }
        $bookStmt->execute([$studentId, $clubId]);
        return;
    }

    if ($action === 'cancel') {
        if ($cancelStmt === null) {
            $cancelStmt = $pdo->prepare("DELETE FROM bookings WHERE student_id = ?");
        }
        $cancelStmt->execute([$studentId]);
    }
}
