<?php
/**
 * API: Get Club Members (Teacher Only)
 * GET /api/teacher/get_members.php?club_id=123
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/seat_authority.php';

startSession();
requireTeacher();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$user = getCurrentUser();
$clubId = (int)($_GET['club_id'] ?? 0);
$clientVersion = max(0, (int)($_GET['v'] ?? 0));

// Security Check: Teachers can only view their own club
if ($clubId !== (int)$user['club_id']) {
    jsonResponse(['success' => false, 'message' => 'คุณไม่สามารถดูข้อมูลของชุมนุมอื่นได้'], 403);
}

$pdo = getDB();
$redis = getSeatRedis();
$seatReady = $redis && ensureSeatAuthorityReady($pdo, $redis);
$currentVersion = $seatReady
    ? seatAuthorityGetVersion($pdo, $redis)
    : getBookingVersion($pdo);

if ($clientVersion > 0 && $clientVersion === $currentVersion) {
    jsonResponse([
        'success' => true,
        'unchanged' => true,
        'version' => $currentVersion,
    ]);
}

// Get members
$stmt = $pdo->prepare("
    SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number, b.booked_at
    FROM bookings b
    JOIN students s ON b.student_id = s.student_id
    WHERE b.table_id = ?
    ORDER BY s.level, s.room, s.number
");
$stmt->execute([$clubId]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse([
    'success' => true,
    'version' => $currentVersion,
    'count' => count($students),
    'students' => $students,
]);
