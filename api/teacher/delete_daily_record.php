<?php
/**
 * API: Teacher - Delete daily attendance/report records by date
 * POST /api/teacher/delete_daily_record.php
 * Body: { club_id: number, date: "YYYY-MM-DD", delete_mode?: "all" | "attendance" | "report" }
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

startSession();
requireTeacher();
requireCsrf();
$user = getCurrentUser();

$pdo = getDB();
ensureAttendanceSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method Not Allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$clubId = (int)($input['club_id'] ?? 0);
$dateParam = trim((string)($input['date'] ?? $input['activity_date'] ?? ''));
$deleteMode = strtolower(trim((string)($input['delete_mode'] ?? 'all')));

if (!in_array($deleteMode, ['all', 'attendance', 'report'], true)) {
    $deleteMode = 'all';
}

if ($clubId <= 0 || $dateParam === '') {
    jsonResponse(['success' => false, 'message' => 'Invalid parameters'], 400);
}

$dt = DateTime::createFromFormat('Y-m-d', $dateParam);
if (!$dt || $dt->format('Y-m-d') !== $dateParam) {
    jsonResponse(['success' => false, 'message' => 'Invalid date format (Y-m-d required)'], 400);
}
$selectedDate = $dt->format('Y-m-d');

if ($clubId !== (int)($user['club_id'] ?? 0)) {
    jsonResponse(['success' => false, 'message' => 'Forbidden'], 403);
}

try {
    $pdo->beginTransaction();

    $deletedAttendance = 0;
    $deletedReports = 0;
    $reportImagePaths = [];

    if ($deleteMode === 'all' || $deleteMode === 'attendance') {
        $stmt = $pdo->prepare("DELETE FROM club_attendance WHERE club_id = ? AND attendance_date = ?");
        $stmt->execute([$clubId, $selectedDate]);
        $deletedAttendance = (int)$stmt->rowCount();
    }

    if ($deleteMode === 'all' || $deleteMode === 'report') {
        $stmt = $pdo->prepare("
            SELECT image1_path, image2_path
            FROM club_reports
            WHERE club_id = ? AND activity_date = ?
        ");
        $stmt->execute([$clubId, $selectedDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $img1 = trim((string)($row['image1_path'] ?? ''));
            $img2 = trim((string)($row['image2_path'] ?? ''));
            if ($img1 !== '') {
                $reportImagePaths[] = $img1;
            }
            if ($img2 !== '') {
                $reportImagePaths[] = $img2;
            }
        }

        $stmt = $pdo->prepare("DELETE FROM club_reports WHERE club_id = ? AND activity_date = ?");
        $stmt->execute([$clubId, $selectedDate]);
        $deletedReports = (int)$stmt->rowCount();
    }

    $pdo->commit();

    // Cleanup files after DB commit (best-effort)
    if (!empty($reportImagePaths)) {
        $reportImagePaths = array_values(array_unique($reportImagePaths));
        foreach ($reportImagePaths as $relativePath) {
            $relativePath = ltrim((string)$relativePath, '/');
            if (strpos($relativePath, 'uploads/reports/') !== 0) {
                continue;
            }
            $fullPath = __DIR__ . '/../../' . ltrim((string)$relativePath, '/');
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    $message = 'ลบข้อมูลเรียบร้อยแล้ว';
    if ($deletedAttendance === 0 && $deletedReports === 0) {
        $message = 'ไม่พบข้อมูลที่ต้องการลบในวันที่เลือก';
    }

    jsonResponse([
        'success' => true,
        'message' => $message,
        'deleted_attendance' => $deletedAttendance,
        'deleted_reports' => $deletedReports,
        'date' => $selectedDate,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
}
