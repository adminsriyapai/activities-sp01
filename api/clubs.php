<?php
/**
 * API: Fetch active clubs with current seat usage.
 * GET /api/clubs.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/seat_authority.php';

startSession();

try {
    $pdo = getDB();
    $redis = getSeatRedis();
    $seatReady = $redis && ensureSeatAuthorityReady($pdo, $redis);

    $sysConfig = getSystemConfig($pdo);
    $tableConfig = getTableConfig($sysConfig);
    $isOpen = $tableConfig['isOpen'];
    $bookingVersion = $seatReady
        ? seatAuthorityGetVersion($pdo, $redis)
        : getBookingVersion($pdo);
    $clientVersion = max(0, (int)($_GET['v'] ?? 0));

    if ($clientVersion > 0 && $clientVersion === $bookingVersion) {
        jsonResponse([
            'success' => true,
            'unchanged' => true,
            'version' => $bookingVersion,
            'is_open' => $isOpen,
            'is_enabled' => $tableConfig['is_enabled'] ?? true,
            'allow_student_cancel' => $tableConfig['allow_student_cancel'] ?? true,
            'start_datetime' => $tableConfig['start_datetime'] ?? '',
            'end_datetime' => $tableConfig['end_datetime'] ?? '',
        ]);
    }

    $payloadCacheKey = null;
    $payloadCacheTtl = 3;
    if ($redis) {
        $configSignature = implode('|', [
            $isOpen ? '1' : '0',
            ($tableConfig['is_enabled'] ?? true) ? '1' : '0',
            ($tableConfig['allow_student_cancel'] ?? true) ? '1' : '0',
            (string)($tableConfig['start_datetime'] ?? ''),
            (string)($tableConfig['end_datetime'] ?? ''),
        ]);
        $payloadCacheKey = seatKey('api:clubs:payload:v' . $bookingVersion . ':cfg:' . substr(sha1($configSignature), 0, 12));
        try {
            $cachedPayload = $redis->get($payloadCacheKey);
            if (is_string($cachedPayload) && $cachedPayload !== '') {
                $cachedData = json_decode($cachedPayload, true);
                if (is_array($cachedData) && isset($cachedData['success'])) {
                    jsonResponse($cachedData);
                }
            }
        } catch (Throwable $e) {
            // ignore cache read errors and continue with DB/Redis compute
        }
    }

    if ($seatReady) {
        $clubMetaMap = seatAuthorityGetClubMetaMap($redis, true);
        $clubsData = array_values($clubMetaMap);
        $clubIds = array_keys($clubMetaMap);
        $bookedMap = seatAuthorityGetBookedCounts($redis, $clubIds);
    } else {
        $stmt = $pdo->query("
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
        ");
        $clubsData = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $bookedMap = [];
    }

    $clubs = [];
    foreach ($clubsData as $row) {
        $clubId = (int)$row['id'];
        $maxSeats = max(0, (int)($row['max_seats'] ?? 0));
        $currentCount = $seatReady
            ? max(0, (int)($bookedMap[$clubId] ?? 0))
            : max(0, (int)($row['student_count'] ?? 0));

        if ($currentCount > $maxSeats) {
            $currentCount = $maxSeats;
        }

        $clubs[] = [
            'id' => $clubId,
            'name' => $row['name'],
            'description' => $row['description'],
            'teacher_name' => $row['teacher_name'],
            'place' => $row['place'],
            'max_seats' => $maxSeats,
            'level_required' => $row['level_required'],
            'student_count' => $currentCount,
            'is_full' => $currentCount >= $maxSeats,
            // lock fields are kept for compatibility with existing frontend
            'locked_by' => null,
            'locked_by_me' => false,
        ];
    }

    // Stats by level (DB final-state, Redis-optimized when seat authority is ready).
    $levelKeys = ['m1', 'm2', 'm3', 'm4', 'm5', 'm6'];
    $statsMap = array_fill_keys($levelKeys, ['total' => 0, 'booked' => 0]);
    $statsLoadedFromRedis = false;
    $numberedStatuses = getStudentNumberedStatuses();
    if (empty($numberedStatuses)) {
        $numberedStatuses = ['active'];
    }
    $statusInSql = "'" . implode("','", array_map('addslashes', $numberedStatuses)) . "'";

    if ($seatReady) {
        $redisStats = seatAuthorityGetLevelStats($redis);
        if (!empty($redisStats)) {
            foreach ($levelKeys as $levelKey) {
                $statsMap[$levelKey] = [
                    'total' => max(0, (int)($redisStats[$levelKey]['total'] ?? 0)),
                    'booked' => max(0, (int)($redisStats[$levelKey]['booked'] ?? 0)),
                ];
            }
            $statsLoadedFromRedis = true;
        }
    }

    if (!$statsLoadedFromRedis) {
        $stmt = $pdo->query("
            SELECT s.level,
                   COUNT(*) AS total,
                   SUM(CASE WHEN b.id IS NULL THEN 0 ELSE 1 END) AS booked
            FROM students s
            LEFT JOIN bookings b ON b.student_id = s.student_id
            WHERE s.status IN ({$statusInSql})
            GROUP BY s.level
        ");
        $statsRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($statsRows as $row) {
            $levelKey = seatAuthorityNormalizeLevelKey((string)($row['level'] ?? ''));
            if ($levelKey === '') {
                continue;
            }
            $statsMap[$levelKey] = [
                'total' => (int)($row['total'] ?? 0),
                'booked' => (int)($row['booked'] ?? 0),
            ];
        }
    }

    $stats = [];
    foreach ($levelKeys as $levelKey) {
        $total = (int)($statsMap[$levelKey]['total'] ?? 0);
        $booked = (int)($statsMap[$levelKey]['booked'] ?? 0);
        $stats['total_' . $levelKey] = $total;
        $stats['booked_' . $levelKey] = $booked;
    }

    // Backward-compatible keys.
    $stats['total_m3'] = $stats['total_m3'] ?? 0;
    $stats['booked_m3'] = $stats['booked_m3'] ?? 0;
    $stats['total_m6'] = $stats['total_m6'] ?? 0;
    $stats['booked_m6'] = $stats['booked_m6'] ?? 0;
    $thaiM = "\u{0E21}";
    $stats['total_' . $thaiM . '3'] = $stats['total_m3'];
    $stats['booked_' . $thaiM . '3'] = $stats['booked_m3'];
    $stats['total_' . $thaiM . '6'] = $stats['total_m6'];
    $stats['booked_' . $thaiM . '6'] = $stats['booked_m6'];

    $response = [
        'success' => true,
        'version' => $bookingVersion,
        'clubs' => $clubs,
        'stats' => $stats,
        'is_open' => $isOpen,
        'is_enabled' => $tableConfig['is_enabled'] ?? true,
        'allow_student_cancel' => $tableConfig['allow_student_cancel'] ?? true,
        'start_datetime' => $tableConfig['start_datetime'] ?? '',
        'end_datetime' => $tableConfig['end_datetime'] ?? '',
    ];

    if ($payloadCacheKey !== null && $redis) {
        try {
            $encodedResponse = json_encode($response, JSON_UNESCAPED_UNICODE);
            if (is_string($encodedResponse)) {
                $redis->setex($payloadCacheKey, $payloadCacheTtl, $encodedResponse);
            }
        } catch (Throwable $e) {
            // ignore cache write errors
        }
    }

    jsonResponse($response);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'API Error: ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine()
    ]);
    exit;
}
