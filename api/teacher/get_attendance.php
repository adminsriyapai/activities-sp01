<?php
/**
 * API: Teacher - Get Daily Attendance + latest club report
 * GET /api/teacher/get_attendance.php?club_id=1&date=2026-02-17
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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Method Not Allowed'], 405);
}

$clubId = (int)($_GET['club_id'] ?? 0);
$dateParam = trim((string)($_GET['date'] ?? $_GET['activity_date'] ?? ''));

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
    // 1) Attendance by selected date
    $stmt = $pdo->prepare("
        SELECT student_id, status
        FROM club_attendance
        WHERE club_id = ? AND attendance_date = ?
        ORDER BY id DESC
    ");
    $stmt->execute([$clubId, $selectedDate]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $attendance = [];
    foreach ($rows as $row) {
        $studentId = (string)($row['student_id'] ?? '');
        if ($studentId === '' || isset($attendance[$studentId])) {
            continue;
        }
        $status = strtolower(trim((string)($row['status'] ?? 'present')));
        $attendance[$studentId] = ($status === 'late') ? 'present' : $status;
    }

    // 2) Report by club (latest row)
    $stmt = $pdo->prepare("
        SELECT id, image1_path, image2_path, notes, activity_date, created_at
        FROM club_reports
        WHERE club_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$clubId]);
    $report = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    jsonResponse([
        'success' => true,
        'attendance' => $attendance ?: new stdClass(),
        'report' => $report,
        'report_submitted' => $report ? 1 : 0,
        'meta' => [
            'week' => $week,
            'date' => $selectedDate,
        ],
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
