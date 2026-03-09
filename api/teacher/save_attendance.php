<?php
/**
 * API: Teacher - Save Daily Attendance and club report
 * POST /api/teacher/save_attendance.php
 */

declare(strict_types = 1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

startSession();
requireTeacher();
$user = getCurrentUser();

$pdo = getDB();
ensureAttendanceSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method Not Allowed'], 405);
}

$clubId = (int)($_POST['club_id'] ?? 0);
$dateParam = trim((string)($_POST['date'] ?? $_POST['activity_date'] ?? ''));
$attendanceJson = $_POST['attendance'] ?? '{}';
$attData = json_decode($attendanceJson, true) ?? [];
$saveMode = strtolower(trim((string)($_POST['save_mode'] ?? 'all')));

if (!is_array($attData)) {
    $attData = [];
}
if (!in_array($saveMode, ['attendance', 'report', 'all'], true)) {
    $saveMode = 'all';
}

if ($dateParam === '') {
    $dateParam = date('Y-m-d');
}

$dt = DateTime::createFromFormat('Y-m-d', $dateParam);
if (!$dt || $dt->format('Y-m-d') !== $dateParam) {
    jsonResponse(['success' => false, 'message' => 'Invalid date format (Y-m-d required)'], 400);
}
$selectedDate = $dt->format('Y-m-d');
$week = (int)date('W', strtotime($selectedDate));

if ($clubId <= 0) {
    jsonResponse(['success' => false, 'message' => 'Invalid parameters'], 400);
}

if ($clubId !== (int)($user['club_id'] ?? 0)) {
    jsonResponse(['success' => false, 'message' => 'Forbidden'], 403);
}

try {
    $uploadedReportPaths = [];
    $obsoleteReportPaths = [];

    $pdo->beginTransaction();

    if ($saveMode !== 'report') {
        // Replace attendance snapshot for selected day
        $stmtDel = $pdo->prepare("DELETE FROM club_attendance WHERE club_id = ? AND attendance_date = ?");
        $stmtDel->execute([$clubId, $selectedDate]);

        $stmtInsert = $pdo->prepare("
            INSERT INTO club_attendance (club_id, student_id, week_no, attendance_date, status, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");

        foreach ($attData as $stdId => $status) {
            $studentId = trim((string)$stdId);
            if ($studentId === '') {
                continue;
            }
            $status = strtolower(trim((string)$status));
            if ($status === 'late') {
                // Backward compatibility: old clients may still send late.
                $status = 'present';
            }
            if (!in_array($status, ['present', 'absent', 'leave'], true)) {
                $status = 'present';
            }
            $stmtInsert->execute([$clubId, $studentId, $week, $selectedDate, $status]);
        }
    }

    if ($saveMode !== 'attendance') {
        $uploadDir = __DIR__ . '/../../uploads/reports/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $stmtRep = $pdo->prepare("
            SELECT id, image1_path, image2_path, notes
            FROM club_reports
            WHERE club_id = ?
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmtRep->execute([$clubId]);
        $existingReport = $stmtRep->fetch(PDO::FETCH_ASSOC) ?: null;
        $processImage = function (string $key) use ($uploadDir, $clubId, $selectedDate, &$uploadedReportPaths): ?string {
            if (!isset($_FILES[$key])) {
                return null;
            }

            $errorCode = (int)($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($errorCode === UPLOAD_ERR_NO_FILE) {
                return null;
            }
            if ($errorCode !== UPLOAD_ERR_OK) {
                throw new RuntimeException('อัปโหลดรูปภาพไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
            }

            $ext = strtolower(pathinfo((string)$_FILES[$key]['name'], PATHINFO_EXTENSION));
            if ($ext === '') {
                $ext = 'jpg';
            }
            $safeDate = str_replace('-', '', $selectedDate);
            $entropy = function_exists('random_bytes')
                ? bin2hex(random_bytes(4))
                : substr(md5((string)mt_rand()), 0, 8);
            $filename = "report_{$clubId}_{$safeDate}_{$key}_" . time() . '_' . $entropy . ".{$ext}";
            $target = $uploadDir . $filename;

            if (!move_uploaded_file((string)$_FILES[$key]['tmp_name'], $target)) {
                throw new RuntimeException('บันทึกไฟล์รูปภาพไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
            }

            $relativePath = 'uploads/reports/' . $filename;
            $uploadedReportPaths[] = $relativePath;
            return $relativePath;
        };

        $newImg1 = $processImage('image1');
        $newImg2 = $processImage('image2');
        $notes = trim((string)($_POST['notes'] ?? ''));
        $incomingHasReportData = ($notes !== '') || !empty($newImg1) || !empty($newImg2);

        if ($existingReport) {
            $prevImg1 = trim((string)($existingReport['image1_path'] ?? ''));
            $prevImg2 = trim((string)($existingReport['image2_path'] ?? ''));
            $img1 = $newImg1 ?? ($prevImg1 !== '' ? $prevImg1 : null);
            $img2 = $newImg2 ?? ($prevImg2 !== '' ? $prevImg2 : null);

            $finalHasReportData = ($notes !== '') || !empty($img1) || !empty($img2);
            if ($saveMode === 'report' && !$finalHasReportData) {
                throw new RuntimeException('กรุณากรอกสรุปกิจกรรมหรือแนบรูปอย่างน้อย 1 รูปก่อนบันทึกรายงาน');
            }

            $shouldWriteReport = ($saveMode === 'report') || $incomingHasReportData;
            if ($shouldWriteReport && $finalHasReportData) {
                $stmtUpd = $pdo->prepare("
                    UPDATE club_reports
                    SET week_no = ?, activity_date = ?, image1_path = ?, image2_path = ?, notes = ?, created_at = NOW()
                    WHERE id = ?
                ");
                $stmtUpd->execute([$week, $selectedDate, $img1, $img2, $notes, (int)$existingReport['id']]);
            }

            if ($newImg1 && $prevImg1 !== '' && $prevImg1 !== $newImg1) {
                $obsoleteReportPaths[] = $prevImg1;
            }
            if ($newImg2 && $prevImg2 !== '' && $prevImg2 !== $newImg2) {
                $obsoleteReportPaths[] = $prevImg2;
            }
        } else {
            if ($incomingHasReportData) {
                $stmtIns = $pdo->prepare("
                    INSERT INTO club_reports (club_id, week_no, activity_date, image1_path, image2_path, notes, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmtIns->execute([$clubId, $week, $selectedDate, $newImg1, $newImg2, $notes]);
            } elseif ($saveMode === 'report') {
                throw new RuntimeException('กรุณากรอกสรุปกิจกรรมหรือแนบรูปอย่างน้อย 1 รูปก่อนบันทึกรายงาน');
            }
        }
    }

    $pdo->commit();

    if (!empty($obsoleteReportPaths)) {
        $obsoleteReportPaths = array_values(array_unique($obsoleteReportPaths));
        foreach ($obsoleteReportPaths as $relativePath) {
            $relativePath = ltrim((string)$relativePath, '/');
            if (strpos($relativePath, 'uploads/reports/') !== 0) {
                continue;
            }
            $fullPath = __DIR__ . '/../../' . $relativePath;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    $successMessage = $saveMode === 'report'
        ? 'บันทึกรายงานกิจกรรมเรียบร้อย ข้อมูลล่าสุดแทนที่ข้อมูลเดิมแล้ว'
        : 'บันทึกข้อมูลรายวันเรียบร้อย';
    jsonResponse(['success' => true, 'message' => $successMessage]);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (!empty($uploadedReportPaths)) {
        foreach ($uploadedReportPaths as $relativePath) {
            $relativePath = ltrim((string)$relativePath, '/');
            if (strpos($relativePath, 'uploads/reports/') !== 0) {
                continue;
            }
            $fullPath = __DIR__ . '/../../' . $relativePath;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }
    jsonResponse(['success' => false, 'message' => (string)$e->getMessage()], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (!empty($uploadedReportPaths)) {
        foreach ($uploadedReportPaths as $relativePath) {
            $relativePath = ltrim((string)$relativePath, '/');
            if (strpos($relativePath, 'uploads/reports/') !== 0) {
                continue;
            }
            $fullPath = __DIR__ . '/../../' . $relativePath;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
}
