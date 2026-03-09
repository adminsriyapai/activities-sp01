<?php
/**
 * API: Add multiple students to teacher club (Teacher Only)
 * POST /api/teacher/add_students.php
 * Body: { club_id: number, student_ids: string[] }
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

/**
 * @param array<int, string> $items
 */
function inPlaceholders(array $items): string
{
    return implode(',', array_fill(0, count($items), '?'));
}

$user = getCurrentUser();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$clubId = (int)($input['club_id'] ?? 0);
$rawStudentIds = $input['student_ids'] ?? [];

if (!is_array($rawStudentIds)) {
    jsonResponse(['success' => false, 'message' => 'รูปแบบข้อมูล student_ids ไม่ถูกต้อง'], 400);
}

$studentIds = [];
foreach ($rawStudentIds as $sid) {
    $value = trim((string)$sid);
    if ($value !== '') {
        $studentIds[] = $value;
    }
}
$studentIds = array_values(array_unique($studentIds));

if ($clubId <= 0 || count($studentIds) === 0) {
    jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน'], 400);
}
if (count($studentIds) > 120) {
    jsonResponse(['success' => false, 'message' => 'เพิ่มได้ไม่เกิน 120 คนต่อครั้ง'], 400);
}

if ($clubId !== (int)($user['club_id'] ?? 0)) {
    jsonResponse(['success' => false, 'message' => 'คุณไม่สามารถจัดการชุมนุมอื่นได้'], 403);
}

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);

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

    $stmt = $pdo->prepare("SELECT student_id FROM bookings WHERE table_id = ? FOR UPDATE");
    $stmt->execute([$clubId]);
    $currentCount = count($stmt->fetchAll(PDO::FETCH_COLUMN));
    $maxSeats = (int)($club['max_seats'] ?? 0);
    $availableSeats = max(0, $maxSeats - $currentCount);

    $ph = inPlaceholders($studentIds);

    $stmt = $pdo->prepare("SELECT student_id, status FROM students WHERE student_id IN ({$ph})");
    $stmt->execute($studentIds);
    $existingStudentRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $existingStudentMap = [];
    foreach ($existingStudentRows as $row) {
        $sid = (string)($row['student_id'] ?? '');
        if ($sid === '') {
            continue;
        }
        $existingStudentMap[$sid] = normalizeStudentStatus((string)($row['status'] ?? 'active'));
    }

    $stmt = $pdo->prepare("SELECT student_id, table_id FROM bookings WHERE student_id IN ({$ph}) FOR UPDATE");
    $stmt->execute($studentIds);
    $bookedRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $bookedMap = [];
    foreach ($bookedRows as $row) {
        $bookedMap[(string)$row['student_id']] = (int)($row['table_id'] ?? 0);
    }

    $missing = [];
    $ineligibleStatus = [];
    $alreadyInThisClub = [];
    $alreadyInOtherClub = [];
    $eligible = [];
    foreach ($studentIds as $sid) {
        if (!array_key_exists($sid, $existingStudentMap)) {
            $missing[] = $sid;
            continue;
        }
        if (!shouldStudentStatusHaveNumber($existingStudentMap[$sid])) {
            $ineligibleStatus[] = $sid;
            continue;
        }
        if (isset($bookedMap[$sid])) {
            if ((int)$bookedMap[$sid] === $clubId) {
                $alreadyInThisClub[] = $sid;
            } else {
                $alreadyInOtherClub[] = $sid;
            }
            continue;
        }
        $eligible[] = $sid;
    }

    $overflow = [];
    $toInsert = $eligible;
    if (count($eligible) > $availableSeats) {
        $toInsert = array_slice($eligible, 0, $availableSeats);
        $overflow = array_slice($eligible, $availableSeats);
    }

    $addedStudentIds = [];
    $raceBooked = [];
    if (!empty($toInsert)) {
        $insertStmt = $pdo->prepare("INSERT IGNORE INTO bookings (student_id, table_id, booked_at) VALUES (?, ?, NOW())");
        foreach ($toInsert as $sid) {
            $insertStmt->execute([$sid, $clubId]);
            if ($insertStmt->rowCount() > 0) {
                $addedStudentIds[] = $sid;
            } else {
                $raceBooked[] = $sid;
            }
        }
    }

    $version = null;
    if (!empty($addedStudentIds)) {
        $version = bumpBookingVersion($pdo);
    }

    $pdo->commit();
    if (!empty($addedStudentIds)) {
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // Redis sync is best-effort for admin/teacher manual adjustments.
        }
    }

    $errors = [];
    foreach ($missing as $sid) {
        $errors[] = "ไม่พบนักเรียนรหัส {$sid} ในระบบ";
    }
    foreach ($ineligibleStatus as $sid) {
        $errors[] = "นักเรียนรหัส {$sid} มีสถานะที่ไม่สามารถลงทะเบียนชุมนุมได้";
    }
    foreach ($alreadyInThisClub as $sid) {
        $errors[] = "นักเรียนรหัส {$sid} อยู่ในชุมนุมนี้แล้ว";
    }
    foreach ($alreadyInOtherClub as $sid) {
        $errors[] = "นักเรียนรหัส {$sid} จองชุมนุมอื่นแล้ว";
    }
    foreach ($overflow as $sid) {
        $errors[] = "ชุมนุมเต็ม ไม่สามารถเพิ่มรหัส {$sid} ได้";
    }
    foreach ($raceBooked as $sid) {
        $errors[] = "นักเรียนรหัส {$sid} ถูกจองไปแล้วระหว่างดำเนินการ";
    }

    $requested = count($studentIds);
    $inserted = count($addedStudentIds);
    $failed = max(0, $requested - $inserted);

    $message = $inserted > 0
        ? ($failed > 0
            ? "เพิ่มสมาชิกสำเร็จ {$inserted} จาก {$requested} คน"
            : "เพิ่มสมาชิกสำเร็จครบ {$inserted} คน")
        : 'ไม่สามารถเพิ่มสมาชิกได้';

    $response = [
        'success' => $inserted > 0,
        'message' => $message,
        'requested' => $requested,
        'inserted' => $inserted,
        'failed' => $failed,
        'added_student_ids' => $addedStudentIds,
        'errors' => $errors,
    ];
    if ($version !== null) {
        $response['version'] = $version;
    }

    if ($inserted > 0) {
        jsonResponse($response);
    }
    jsonResponse($response, 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
}
