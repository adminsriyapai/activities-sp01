<?php
/**
 * API: Admin - Attendance Overview by Club
 * GET /api/admin/attendance_overview.php?club_id=1&start_date=2026-02-01&end_date=2026-02-17
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

startSession();
requireAdmin();

$pdo = getDB();
ensureAttendanceSchema($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Method Not Allowed'], 405);
}

$clubId = (int)($_GET['club_id'] ?? 0);
$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate = trim((string)($_GET['end_date'] ?? ''));

if ($clubId <= 0) {
    jsonResponse(['success' => false, 'message' => 'กรุณาระบุชุมนุม'], 400);
}

if ($endDate === '') {
    $endDate = date('Y-m-d');
}
if ($startDate === '') {
    $startDate = date('Y-m-01', strtotime($endDate));
}

$start = DateTime::createFromFormat('Y-m-d', $startDate);
$end = DateTime::createFromFormat('Y-m-d', $endDate);
if (!$start || $start->format('Y-m-d') !== $startDate || !$end || $end->format('Y-m-d') !== $endDate) {
    jsonResponse(['success' => false, 'message' => 'รูปแบบวันที่ไม่ถูกต้อง (Y-m-d)'], 400);
}
if ($startDate > $endDate) {
    jsonResponse(['success' => false, 'message' => 'start_date ต้องไม่มากกว่า end_date'], 400);
}

try {
    $totalSessions = getClubAttendanceTotalSessions();

    $clubStmt = $pdo->prepare("SELECT id, name FROM clubs WHERE id = ? LIMIT 1");
    $clubStmt->execute([$clubId]);
    $club = $clubStmt->fetch(PDO::FETCH_ASSOC);
    if (!$club) {
        jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมที่ระบุ'], 404);
    }

    $stmt = $pdo->prepare("
        SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number
        FROM bookings b
        JOIN students s ON b.student_id = s.student_id
        WHERE b.table_id = ?
        ORDER BY s.level, s.room, s.number
    ");
    $stmt->execute([$clubId]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Load latest attendance row per student/day once, then aggregate in PHP.
    $stmt = $pdo->prepare("
        SELECT ca.student_id, ca.attendance_date, ca.status
        FROM club_attendance ca
        INNER JOIN (
            SELECT student_id, attendance_date, MAX(id) AS max_id
            FROM club_attendance
            WHERE club_id = ? AND attendance_date BETWEEN ? AND ?
            GROUP BY student_id, attendance_date
        ) latest ON latest.max_id = ca.id
        WHERE ca.club_id = ?
    ");
    $stmt->execute([$clubId, $startDate, $endDate, $clubId]);
    $latestRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $summaryMap = [];
    $dailyMap = [];

    foreach ($latestRows as $row) {
        $sid = trim((string)($row['student_id'] ?? ''));
        $attendanceDate = trim((string)($row['attendance_date'] ?? ''));
        if ($sid === '' || $attendanceDate === '') {
            continue;
        }

        $status = strtolower(trim((string)($row['status'] ?? 'present')));

        if (!isset($summaryMap[$sid])) {
            $summaryMap[$sid] = [
                'present_days' => 0,
                'leave_days' => 0,
                'absent_days' => 0,
                'total_days' => 0,
            ];
        }
        if (!isset($dailyMap[$attendanceDate])) {
            $dailyMap[$attendanceDate] = [
                'present_count' => 0,
                'leave_count' => 0,
                'absent_count' => 0,
                'total_count' => 0,
            ];
        }

        if ($status === 'leave') {
            $summaryMap[$sid]['leave_days'] += 1;
            $dailyMap[$attendanceDate]['leave_count'] += 1;
        } elseif ($status === 'absent') {
            $summaryMap[$sid]['absent_days'] += 1;
            $dailyMap[$attendanceDate]['absent_count'] += 1;
        } elseif ($status === 'present' || $status === 'late') {
            $summaryMap[$sid]['present_days'] += 1;
            $dailyMap[$attendanceDate]['present_count'] += 1;
        }

        $summaryMap[$sid]['total_days'] += 1;
        $dailyMap[$attendanceDate]['total_count'] += 1;
    }

    $students = [];
    $overall = [
        'present' => 0,
        'leave' => 0,
        'absent' => 0,
        'total_records' => 0,
    ];

    foreach ($members as $member) {
        $sid = (string)($member['student_id'] ?? '');
        $sum = $summaryMap[$sid] ?? [
            'present_days' => 0,
            'leave_days' => 0,
            'absent_days' => 0,
            'total_days' => 0,
        ];

        $presentRate = getClubAttendanceRatePercent((int)$sum['present_days'], $totalSessions);

        $students[] = [
            'student_id' => $sid,
            'prefix' => (string)($member['prefix'] ?? ''),
            'name' => (string)($member['name'] ?? ''),
            'level' => (string)($member['level'] ?? ''),
            'room' => (string)($member['room'] ?? ''),
            'number' => (string)($member['number'] ?? ''),
            'present_days' => $sum['present_days'],
            'leave_days' => $sum['leave_days'],
            'absent_days' => $sum['absent_days'],
            'total_days' => $sum['total_days'],
            'present_rate' => $presentRate,
        ];

        $overall['present'] += $sum['present_days'];
        $overall['leave'] += $sum['leave_days'];
        $overall['absent'] += $sum['absent_days'];
        $overall['total_records'] += $sum['total_days'];
    }

    $overall['present_rate'] = getClubAttendanceOverallRatePercent(
        (int)$overall['present'],
        count($members),
        $totalSessions
    );

    if (!empty($dailyMap)) {
        krsort($dailyMap, SORT_STRING);
    }
    $daily = [];
    foreach ($dailyMap as $date => $counts) {
        $daily[] = [
            'date' => (string)$date,
            'present_count' => (int)($counts['present_count'] ?? 0),
            'leave_count' => (int)($counts['leave_count'] ?? 0),
            'absent_count' => (int)($counts['absent_count'] ?? 0),
            'total_count' => (int)($counts['total_count'] ?? 0),
        ];
    }

    $days = (int)$start->diff($end)->format('%a') + 1;

    jsonResponse([
        'success' => true,
        'club' => [
            'id' => (int)$club['id'],
            'name' => (string)$club['name'],
        ],
        'range' => [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days' => $days,
        ],
        'overall' => $overall,
        'students' => $students,
        'daily' => $daily,
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
