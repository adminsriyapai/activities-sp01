<?php
/**
 * API: Lightweight booking version heartbeat for realtime UI updates.
 * GET /api/booking_version.php?v=<clientVersion>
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

    $version = $seatReady
        ? seatAuthorityGetVersion($pdo, $redis)
        : getBookingVersion($pdo);

    $clientVersion = max(0, (int)($_GET['v'] ?? 0));
    $changed = ($clientVersion <= 0) || ($clientVersion !== $version);

    jsonResponse([
        'success' => true,
        'version' => $version,
        'changed' => $changed,
        'is_open' => $tableConfig['isOpen'],
        'is_enabled' => $tableConfig['is_enabled'] ?? true,
        'allow_student_cancel' => $tableConfig['allow_student_cancel'] ?? true,
        'start_datetime' => $tableConfig['start_datetime'] ?? '',
        'end_datetime' => $tableConfig['end_datetime'] ?? '',
        'server_time' => time(),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'API Error: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
