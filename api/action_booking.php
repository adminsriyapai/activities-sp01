<?php
/**
 * API: Book / cancel club membership.
 * POST /api/action_booking.php
 * Body: { action: 'book'|'cancel', club_id?: int, table_id?: int }
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/seat_authority.php';

startSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

requireAuth();
if (!isStudent()) {
    jsonResponse(['success' => false, 'message' => 'สำหรับนักเรียนเท่านั้น'], 403);
}
requireCsrf();

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = strtolower(trim((string)($input['action'] ?? 'book')));
$clubId = (int)($input['club_id'] ?? $input['table_id'] ?? 0);

$studentId = trim((string)($_SESSION['student_id'] ?? ''));
$studentLevel = trim((string)($_SESSION['student_level'] ?? ''));
if ($studentId === '') {
    jsonResponse(['success' => false, 'message' => 'ไม่พบข้อมูลผู้ใช้'], 401);
}

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);

try {
    $studentStmt = $pdo->prepare("SELECT status FROM students WHERE student_id = ? LIMIT 1");
    $studentStmt->execute([$studentId]);
    $studentRow = $studentStmt->fetch(PDO::FETCH_ASSOC);
    if (!$studentRow) {
        jsonResponse(['success' => false, 'message' => 'ไม่พบข้อมูลนักเรียนในระบบ'], 404);
    }
    $studentStatus = normalizeStudentStatus((string)($studentRow['status'] ?? 'active'));
    if ($action === 'book' && !shouldStudentStatusHaveNumber($studentStatus)) {
        jsonResponse(['success' => false, 'message' => 'สถานะนักเรียนไม่สามารถลงทะเบียนชุมนุมได้'], 403);
    }

    $rawConfig = getSystemConfig($pdo);
    $tableConfig = getTableConfig($rawConfig);
    if ($action === 'book' && !$tableConfig['isOpen']) {
        jsonResponse(['success' => false, 'message' => 'ระบบปิดการลงทะเบียนแล้ว'], 400);
    }
    if ($action === 'cancel' && !($tableConfig['allow_student_cancel'] ?? true)) {
        jsonResponse(['success' => false, 'message' => 'Student self-cancel is disabled by admin'], 403);
    }
    if ($action === 'cancel' && !$tableConfig['isOpen']) {
        jsonResponse([
            'success' => false,
            'message' => 'Registration is closed. Student self-cancel is allowed only during open registration period.',
        ], 403);
    }

    $redis = getSeatRedis();
    $seatReady = $redis && ensureSeatAuthorityReady($pdo, $redis);

    if ($seatReady) {
        if ($action === 'cancel') {
            $cancelResult = seatAuthorityCancel($redis, $studentId, $studentLevel);
            if (!$cancelResult['success']) {
                jsonResponse(['success' => false, 'message' => 'คุณยังไม่ได้ลงทะเบียนกิจกรรมใดๆ'], 400);
            }

            $event = [
                'action' => 'cancel',
                'student_id' => $studentId,
                'club_id' => (int)($cancelResult['club_id'] ?? 0),
                'ts' => time(),
            ];
            if (seatDbWriteThroughEnabled()) {
                persistSeatEventToDatabase($pdo, $event);
            } else {
                seatAuthorityEnqueueEvent($redis, $event);
            }

            jsonResponse([
                'success' => true,
                'message' => 'ยกเลิกการลงทะเบียนเรียบร้อยแล้ว',
                'version' => max(1, (int)($cancelResult['version'] ?? 1)),
            ]);
        }

        if ($action !== 'book') {
            jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
        }
        if ($clubId <= 0) {
            jsonResponse(['success' => false, 'message' => 'ไม่พบกิจกรรมที่ระบุ'], 400);
        }

        $club = seatAuthorityGetClubMeta($redis, $clubId);
        if (!$club) {
            $stmt = $pdo->prepare("
                SELECT id, name, max_seats, level_required, is_active
                FROM clubs
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$clubId]);
            $club = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        if (!$club) {
            jsonResponse(['success' => false, 'message' => 'ไม่พบกิจกรรมที่ระบุ'], 404);
        }
        if ((int)$club['is_active'] !== 1) {
            jsonResponse(['success' => false, 'message' => 'กิจกรรมนี้ปิดรับสมัครแล้ว'], 400);
        }

        $reqLevelRaw = trim((string)($club['level_required'] ?? 'all'));
        if ($reqLevelRaw !== '' && strtolower($reqLevelRaw) !== 'all') {
            $allowedLevels = preg_split('/[|,]/', $reqLevelRaw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $allowedLevels = array_values(array_filter(array_map(static function (string $lv): string {
                $v = trim($lv);
                if ($v === 'm3') {
                    return 'ม.3';
                }
                if ($v === 'm6') {
                    return 'ม.6';
                }
                return $v;
            }, $allowedLevels)));

            if (!in_array($studentLevel, $allowedLevels, true)) {
                $levelList = implode(', ', $allowedLevels);
                jsonResponse(['success' => false, 'message' => "กิจกรรมนี้สำหรับ {$levelList} เท่านั้น"], 400);
            }
        }

        $reserveResult = seatAuthorityReserve(
            $redis,
            $studentId,
            $clubId,
            max(0, (int)($club['max_seats'] ?? 0)),
            $studentLevel
        );
        if (!$reserveResult['success']) {
            $reason = (string)($reserveResult['reason'] ?? '');
            if ($reason === 'already_booked') {
                $existingClubId = (int)($reserveResult['club_id'] ?? 0);
                $message = $existingClubId === $clubId
                    ? 'คุณได้จองกิจกรรมนี้แล้ว'
                    : 'คุณจองกิจกรรมไปแล้ว';
                jsonResponse([
                    'success' => false,
                    'message' => $message,
                    'version' => max(1, (int)($reserveResult['version'] ?? 1)),
                ], 409);
            }
            if ($reason === 'full') {
                jsonResponse([
                    'success' => false,
                    'message' => 'กิจกรรมนี้เต็มแล้ว',
                    'version' => max(1, (int)($reserveResult['version'] ?? 1)),
                ], 400);
            }

            jsonResponse([
                'success' => false,
                'message' => 'ระบบจองยังไม่พร้อมใช้งาน กรุณาลองใหม่อีกครั้ง',
            ], 503);
        }

        $event = [
            'action' => 'book',
            'student_id' => $studentId,
            'club_id' => $clubId,
            'ts' => time(),
        ];
        if (seatDbWriteThroughEnabled()) {
            persistSeatEventToDatabase($pdo, $event);
        } else {
            seatAuthorityEnqueueEvent($redis, $event);
        }

        jsonResponse([
            'success' => true,
            'message' => 'จองสำเร็จ!',
            'table_id' => $clubId,
            'version' => max(1, (int)($reserveResult['version'] ?? 1)),
        ]);
    }

    // Legacy DB fallback path (used only when Redis seat authority is unavailable).
    if ($action === 'cancel') {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT table_id FROM bookings WHERE student_id = ? FOR UPDATE");
        $stmt->execute([$studentId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$booking) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => 'คุณยังไม่ได้ลงทะเบียนกิจกรรมใดๆ'], 400);
        }

        $stmt = $pdo->prepare("DELETE FROM bookings WHERE student_id = ?");
        $stmt->execute([$studentId]);

        $version = bumpBookingVersion($pdo);
        $pdo->commit();

        jsonResponse([
            'success' => true,
            'message' => 'ยกเลิกการลงทะเบียนเรียบร้อยแล้ว',
            'version' => $version,
        ]);
    }

    if ($action !== 'book') {
        jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
    }

    if ($clubId <= 0) {
        jsonResponse(['success' => false, 'message' => 'ไม่พบกิจกรรมที่ระบุ'], 400);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id, name, max_seats, level_required, is_active
        FROM clubs
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$clubId]);
    $club = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$club) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'ไม่พบกิจกรรมที่ระบุ'], 404);
    }

    if ((int)$club['is_active'] !== 1) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'กิจกรรมนี้ปิดรับสมัครแล้ว'], 400);
    }

    $reqLevelRaw = trim((string)($club['level_required'] ?? 'all'));
    if ($reqLevelRaw !== '' && strtolower($reqLevelRaw) !== 'all') {
        $allowedLevels = preg_split('/[|,]/', $reqLevelRaw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $allowedLevels = array_values(array_filter(array_map(static function (string $lv): string {
            $v = trim($lv);
            if ($v === 'm3') {
                return 'ม.3';
            }
            if ($v === 'm6') {
                return 'ม.6';
            }
            return $v;
        }, $allowedLevels)));

        if (!in_array($studentLevel, $allowedLevels, true)) {
            $pdo->rollBack();
            $levelList = implode(', ', $allowedLevels);
            jsonResponse(['success' => false, 'message' => "กิจกรรมนี้สำหรับ {$levelList} เท่านั้น"], 400);
        }
    }

    $stmt = $pdo->prepare("SELECT table_id FROM bookings WHERE student_id = ? FOR UPDATE");
    $stmt->execute([$studentId]);
    $existingBooking = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existingBooking) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'คุณจองกิจกรรมไปแล้ว'], 400);
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id = ?");
    $stmt->execute([$clubId]);
    $currentCount = (int)$stmt->fetchColumn();
    $maxSeats = max(0, (int)($club['max_seats'] ?? 0));
    if ($currentCount >= $maxSeats) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'กิจกรรมนี้เต็มแล้ว'], 400);
    }

    $stmt = $pdo->prepare("INSERT INTO bookings (student_id, table_id, booked_at) VALUES (?, ?, NOW())");
    $stmt->execute([$studentId, $clubId]);

    $version = bumpBookingVersion($pdo);
    $pdo->commit();

    jsonResponse([
        'success' => true,
        'message' => 'จองสำเร็จ!',
        'table_id' => $clubId,
        'version' => $version,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
        jsonResponse(['success' => false, 'message' => 'คุณได้จองกิจกรรมไว้แล้ว'], 409);
    }

    jsonResponse([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage(),
    ], 500);
}
