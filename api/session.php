<?php
/**
 * API: ตรวจสอบ Session ปัจจุบัน
 * GET /api/session.php
 * — ดึงข้อมูล user ที่ login อยู่ + CSRF token
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/seat_authority.php';

startSession();

$user = getCurrentUser();

if (!$user) {
    jsonResponse([
        'success' => true,
        'logged_in' => false,
        'user' => null,
        'csrf_token' => generateCsrfToken(),
    ]);
}

// ถ้าเป็นนักเรียน — ดึงข้อมูล booking ล่าสุด
if ($user['type'] === 'student') {
    $pdo = getDB();
    $booking = null;

    $redis = getSeatRedis();
    $seatReady = $redis && ensureSeatAuthorityReady($pdo, $redis);
    if ($seatReady) {
        $clubId = seatAuthorityGetStudentClub($redis, (string)$user['student_id']);
        if ($clubId !== null) {
            $booking = [
                'table_id' => $clubId,
                'booked_at' => null,
            ];
        }
    }

    if (!$booking) {
        $stmt = $pdo->prepare("SELECT table_id, booked_at FROM bookings WHERE student_id = ?");
        $stmt->execute([$user['student_id']]);
        $booking = $stmt->fetch();
    }

    $user['booking'] = $booking ? [
        'table_id' => (int) $booking['table_id'],
        'booked_at' => $booking['booked_at'],
    ] : null;
}

jsonResponse([
    'success' => true,
    'logged_in' => true,
    'user' => $user,
    'csrf_token' => generateCsrfToken(),
]);
