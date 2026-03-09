<?php
/**
 * API: Add Student to Teacher Club (Teacher Only)
 * POST /api/teacher/add_student.php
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$user = getCurrentUser();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$studentId = trim((string)($input['student_id'] ?? ''));
$clubId = (int)($input['club_id'] ?? 0);

if ($studentId === '' || $clubId <= 0) {
    jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน'], 400);
}

// Security: teacher can only manage own club
if ($clubId !== (int)($user['club_id'] ?? 0)) {
    jsonResponse(['success' => false, 'message' => 'คุณไม่สามารถจัดการชุมนุมอื่นได้'], 403);
}

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);

// Teacher can add/remove members only while registration is open.
$rawConfig = getSystemConfig($pdo);
$tableConfig = getTableConfig($rawConfig);
if (!(bool)($tableConfig['isOpen'] ?? false)) {
    jsonResponse(['success' => false, 'message' => 'ระบบลงทะเบียนปิดอยู่ ไม่สามารถเพิ่มสมาชิกได้'], 400);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT id, max_seats, is_active FROM clubs WHERE id = ? FOR UPDATE");
    $stmt->execute([$clubId]);
    $club = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$club) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมที่ระบุ'], 404);
    }

    if ((int)($club['is_active'] ?? 1) !== 1) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'ชุมนุมนี้ถูกปิดใช้งาน ไม่สามารถเพิ่มสมาชิกได้'], 400);
    }

    $stmt = $pdo->prepare("SELECT student_id, status FROM students WHERE student_id = ? LIMIT 1");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'ไม่พบนักเรียนในระบบ'], 404);
    }
    $studentStatus = normalizeStudentStatus((string)($student['status'] ?? 'active'));
    if (!shouldStudentStatusHaveNumber($studentStatus)) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'สถานะนักเรียนไม่สามารถลงทะเบียนชุมนุมได้'], 400);
    }

    $stmt = $pdo->prepare("SELECT table_id FROM bookings WHERE student_id = ? LIMIT 1 FOR UPDATE");
    $stmt->execute([$studentId]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        $currentClubId = (int)($existing['table_id'] ?? 0);
        $pdo->rollBack();
        if ($currentClubId === $clubId) {
            jsonResponse(['success' => false, 'message' => 'นักเรียนคนนี้อยู่ในชุมนุมนี้แล้ว'], 400);
        }
        jsonResponse(['success' => false, 'message' => 'นักเรียนจองชุมนุมอื่นแล้ว ไม่สามารถเพิ่มซ้ำได้'], 400);
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id = ?");
    $stmt->execute([$clubId]);
    $currentCount = (int)$stmt->fetchColumn();
    $maxSeats = (int)($club['max_seats'] ?? 0);
    if ($currentCount >= $maxSeats) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'ชุมนุมเต็มแล้ว ไม่สามารถเพิ่มสมาชิกได้'], 400);
    }

    $stmt = $pdo->prepare("INSERT INTO bookings (student_id, table_id, booked_at) VALUES (?, ?, NOW())");
    $stmt->execute([$studentId, $clubId]);
    $version = bumpBookingVersion($pdo);

    $pdo->commit();
    try {
        seatAuthorityResyncFromDatabase($pdo);
    } catch (Throwable $e) {
        // Redis sync is best-effort for admin/teacher manual adjustments.
    }
    jsonResponse(['success' => true, 'message' => 'เพิ่มสมาชิกเข้าชุมนุมเรียบร้อย', 'version' => $version]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
}
