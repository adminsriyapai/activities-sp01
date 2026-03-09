<?php
/**
 * API: Remove Student from Club (Teacher Only)
 * POST /api/teacher/remove_student.php
 * Body: { student_id, club_id }
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/seat_authority.php';

startSession();
requireTeacher();
requireCsrf();

$user = getCurrentUser();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$studentId = $input['student_id'] ?? '';
$clubId = (int)($input['club_id'] ?? 0);

if (empty($studentId) || $clubId <= 0) {
    jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน'], 400);
}

// Security Check: Teachers can only manage their own club
if ($clubId !== (int)$user['club_id']) {
    jsonResponse(['success' => false, 'message' => 'คุณไม่สามารถจัดการชุมนุมอื่นได้'], 403);
}

$pdo = getDB();

// Teacher can add/remove members only while registration is open.
$rawConfig = getSystemConfig($pdo);
$tableConfig = getTableConfig($rawConfig);
if (!(bool)($tableConfig['isOpen'] ?? false)) {
    jsonResponse(['success' => false, 'message' => 'ระบบลงทะเบียนปิดอยู่ ไม่สามารถลบสมาชิกได้'], 400);
}

// Check if student is actually in this club
$stmt = $pdo->prepare("SELECT id FROM bookings WHERE student_id = ? AND table_id = ?");
$stmt->execute([$studentId, $clubId]);
$booking = $stmt->fetch();

if (!$booking) {
    jsonResponse(['success' => false, 'message' => 'นักเรียนไม่ได้อยู่ในชุมนุมนี้'], 404);
}

// Remove booking
try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("DELETE FROM bookings WHERE student_id = ? AND table_id = ?");
    $stmt->execute([$studentId, $clubId]);
    $version = 0;
    if ($stmt->rowCount() > 0) {
        $version = bumpBookingVersion($pdo);
    }

    // Update club count if necessary (not storing count in DB anymore, calculated dynamically)
    // But if we had caching, update here.

    $pdo->commit();
    if ($version > 0) {
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // Redis sync is best-effort for admin/teacher manual adjustments.
        }
    }
    jsonResponse(['success' => true, 'message' => 'ลบนักเรียนเรียบร้อยแล้ว', 'version' => $version]);

} catch (Exception $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
}
