<?php
/**
 * API: Admin — จัดการสมาชิกในโต๊ะ
 * POST /api/admin/manage.php
 * Actions: add_member, remove_member, clear_table, add_teacher, remove_teacher
 */

declare(strict_types = 1)
;

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/seat_authority.php';

startSession();
requireAdmin();
requireCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);

switch ($action) {
    // --- เพิ่มนักเรียนเข้าโต๊ะ (Admin Override) ---
    case 'add_member':
        $studentId = trim($input['student_id'] ?? '');
        $tableId = (int)($input['table_id'] ?? 0);

        if (empty($studentId) || $tableId < 1) {
            jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบ'], 400);
        }

        $pdo->beginTransaction();
        try {
            // ตรวจว่าชุมนุมมีอยู่จริง + lock row เพื่อกันเกินจำนวน
            $stmt = $pdo->prepare("SELECT id, max_seats FROM clubs WHERE id = ? FOR UPDATE");
            $stmt->execute([$tableId]);
            $club = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$club) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมที่ระบุ'], 404);
            }

            // ตรวจว่านักเรียนมีตัวตน
            $stmt = $pdo->prepare("SELECT student_id, status FROM students WHERE student_id = ?");
            $stmt->execute([$studentId]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$student) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'ไม่พบนักเรียน'], 404);
            }
            $studentStatus = normalizeStudentStatus((string)($student['status'] ?? 'active'));
            if (!shouldStudentStatusHaveNumber($studentStatus)) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'สถานะนักเรียนไม่สามารถลงทะเบียนชุมนุมได้'], 400);
            }

            // ตรวจว่ายังไม่จอง
            $stmt = $pdo->prepare("SELECT id FROM bookings WHERE student_id = ?");
            $stmt->execute([$studentId]);
            if ($stmt->fetch()) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'นักเรียนจองโต๊ะไปแล้ว'], 400);
            }

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id = ?");
            $stmt->execute([$tableId]);
            $currentCount = (int)$stmt->fetchColumn();
            $maxSeats = (int)($club['max_seats'] ?? 0);
            if ($currentCount >= $maxSeats) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'ชุมนุมเต็มแล้ว ไม่สามารถเพิ่มสมาชิกได้'], 400);
            }

            $stmt = $pdo->prepare("INSERT INTO bookings (student_id, table_id, booked_at) VALUES (?, ?, NOW())");
            $stmt->execute([$studentId, $tableId]);
            $version = bumpBookingVersion($pdo);
            $pdo->commit();
            try {
                seatAuthorityResyncFromDatabase($pdo);
            } catch (Throwable $e) {
                // Redis sync is best-effort for admin manual adjustments.
            }
            jsonResponse(['success' => true, 'message' => 'เพิ่มสมาชิกสำเร็จ', 'version' => $version]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
        }
        break;

    // --- เพิ่มนักเรียนหลายคน (Batch) ---
    case 'add_members_batch':
        $studentIds = $input['student_ids'] ?? [];
        $tableId = (int)($input['table_id'] ?? 0);

        if (empty($studentIds) || !is_array($studentIds) || $tableId < 1) {
            jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบ'], 400);
        }

        // ตรวจว่าชุมนุมมีอยู่จริง
        $stmt = $pdo->prepare("SELECT id, max_seats FROM clubs WHERE id = ?");
        $stmt->execute([$tableId]);
        $club = $stmt->fetch();
        if (!$club) {
            jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมที่ระบุ'], 404);
        }

        // เริ่ม Transaction
        $pdo->beginTransaction();
        try {
            $stmtLockClub = $pdo->prepare("SELECT id, max_seats FROM clubs WHERE id = ? FOR UPDATE");
            $stmtLockClub->execute([$tableId]);
            $clubLocked = $stmtLockClub->fetch(PDO::FETCH_ASSOC);
            if (!$clubLocked) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมที่ระบุ'], 404);
            }

            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id = ?");
            $stmtCount->execute([$tableId]);
            $currentCount = (int)$stmtCount->fetchColumn();
            $maxSeats = (int)($clubLocked['max_seats'] ?? 0);
            $remaining = max(0, $maxSeats - $currentCount);
            if ($remaining <= 0) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'ชุมนุมเต็มแล้ว ไม่สามารถเพิ่มสมาชิกได้'], 400);
            }

            $inserted = 0;
            $skippedByStatus = 0;
            $stmtCheck = $pdo->prepare("SELECT id FROM bookings WHERE student_id = ?");
            $stmtInsert = $pdo->prepare("INSERT INTO bookings (student_id, table_id, booked_at) VALUES (?, ?, NOW())");
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $studentMetaStmt = $pdo->prepare("SELECT student_id, status FROM students WHERE student_id IN ({$placeholders})");
            $studentMetaStmt->execute($studentIds);
            $studentStatusMap = [];
            foreach (($studentMetaStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $sid = (string)($row['student_id'] ?? '');
                if ($sid === '') {
                    continue;
                }
                $studentStatusMap[$sid] = normalizeStudentStatus((string)($row['status'] ?? 'active'));
            }

            foreach ($studentIds as $sid) {
                if ($inserted >= $remaining) {
                    break;
                }
                if (!isset($studentStatusMap[$sid]) || !shouldStudentStatusHaveNumber($studentStatusMap[$sid])) {
                    $skippedByStatus++;
                    continue;
                }
                // ตรวจว่าจองไปหรือยัง (กันไว้ก่อน ถึงแม้ frontend จะกรองแล้ว)
                $stmtCheck->execute([$sid]);
                if (!$stmtCheck->fetch()) {
                    $stmtInsert->execute([$sid, $tableId]);
                    $inserted++;
                }
            }

            $version = 0;
            if ($inserted > 0) {
                $version = bumpBookingVersion($pdo);
            }
            $pdo->commit();
            if ($inserted > 0) {
                try {
                    seatAuthorityResyncFromDatabase($pdo);
                } catch (Throwable $e) {
                    // Redis sync is best-effort for admin manual adjustments.
                }
            }
            $extraMsg = $inserted < count($studentIds) ? ' (บางรายการถูกข้ามเพราะที่นั่งเต็ม/จองแล้ว/สถานะไม่พร้อมลงทะเบียน)' : '';
            if ($skippedByStatus > 0) {
                $extraMsg .= " สถานะไม่พร้อม {$skippedByStatus} คน";
            }
            jsonResponse(['success' => true, 'message' => "เพิ่มสมาชิกสำเร็จ $inserted คน{$extraMsg}", 'version' => $version]);
        }
        catch (PDOException $e) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
        }
        break;

    // --- นำนักเรียนออกจากโต๊ะ ---
    case 'remove_member':
        $studentId = trim($input['student_id'] ?? '');

        if (empty($studentId)) {
            jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบ'], 400);
        }

        $stmt = $pdo->prepare("DELETE FROM bookings WHERE student_id = ?");
        $stmt->execute([$studentId]);
        $version = 0;
        if ($stmt->rowCount() > 0) {
            $version = bumpBookingVersion($pdo);
            try {
                seatAuthorityResyncFromDatabase($pdo);
            } catch (Throwable $e) {
                // Redis sync is best-effort for admin manual adjustments.
            }
        }
        jsonResponse(['success' => true, 'message' => 'นำสมาชิกออกสำเร็จ', 'version' => $version]);
        break;

    // --- ล้างข้อมูลทั้งโต๊ะ ---
    case 'clear_table':
        $tableId = (int)($input['table_id'] ?? 0);

        if ($tableId < 1) {
            jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบ'], 400);
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("DELETE FROM bookings WHERE table_id = ?");
            $stmt->execute([$tableId]);
            $stmt = $pdo->prepare("DELETE FROM teachers WHERE club_id = ?");
            $stmt->execute([$tableId]);
            syncClubTeacherNames($pdo, $tableId);
            $version = bumpBookingVersion($pdo);
            $pdo->commit();
            try {
                seatAuthorityResyncFromDatabase($pdo);
            } catch (Throwable $e) {
                // Redis sync is best-effort for admin manual adjustments.
            }
            jsonResponse(['success' => true, 'message' => 'ล้างข้อมูลโต๊ะสำเร็จ', 'version' => $version]);
        }
        catch (PDOException $e) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด'], 500);
        }
        break;

    // --- เพิ่มครูเข้าโต๊ะ ---
    case 'add_teacher':
        $teacherName = trim($input['teacher_name'] ?? '');
        $tableId = (int)($input['table_id'] ?? 0);

        if (empty($teacherName) || $tableId < 1) {
            jsonResponse(['success' => false, 'message' => 'กรุณาระบุชื่อครูและหมายเลขโต๊ะ'], 400);
        }

        $stmt = $pdo->prepare("INSERT INTO teachers (name, club_id, created_at) VALUES (?, ?, NOW())");
        $stmt->execute([$teacherName, $tableId]);

        // Sync
        syncClubTeacherNames($pdo, $tableId);
        bumpBookingVersion($pdo);
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // Redis sync is best-effort for admin manual adjustments.
        }

        jsonResponse(['success' => true, 'message' => 'เพิ่มครูสำเร็จ', 'teacher_id' => (int)$pdo->lastInsertId()]);
        break;

    // --- ลบครูออกจากโต๊ะ ---
    case 'remove_teacher':
        $teacherId = (int)($input['teacher_id'] ?? 0);

        if ($teacherId < 1) {
            jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบ'], 400);
        }

        // Get club_id before delete
        $stmt = $pdo->prepare("SELECT club_id FROM teachers WHERE id = ?");
        $stmt->execute([$teacherId]);
        $clubId = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("DELETE FROM teachers WHERE id = ?");
        $stmt->execute([$teacherId]);
        $teacherDeleted = $stmt->rowCount() > 0;

        // Sync
        if ($clubId > 0) {
            syncClubTeacherNames($pdo, $clubId);
        }
        if ($teacherDeleted) {
            bumpBookingVersion($pdo);
            try {
                seatAuthorityResyncFromDatabase($pdo);
            } catch (Throwable $e) {
                // Redis sync is best-effort for admin manual adjustments.
            }
        }

        jsonResponse(['success' => true, 'message' => 'ลบครูสำเร็จ']);
        break;

    // --- รีเซ็ตรหัสผ่านครู (เป็น 1234) ---
    case 'reset_teacher_password':
        $teacherId = (int)($input['teacher_id'] ?? 0);
        if ($teacherId <= 0) {
            jsonResponse(['success' => false, 'message' => 'ID ไม่ถูกต้อง'], 400);
        }

        $newPass = password_hash('1234', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE teachers SET password_hash = ? WHERE id = ?");
        $stmt->execute([$newPass, $teacherId]);

        jsonResponse(['success' => true, 'message' => 'รีเซ็ตรหัสผ่านเป็น 1234 เรียบร้อย']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
}
