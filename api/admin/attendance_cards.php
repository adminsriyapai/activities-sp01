<?php
/**
 * API: Admin - Attendance Cards by Club
 * GET /api/admin/attendance_cards.php?start_date=2026-02-01&end_date=2026-02-17
 */

declare(strict_types = 1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

startSession();
requireAdmin();

$pdo = getDB();
ensureAttendanceSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Method Not Allowed'], 405);
}

$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate = trim((string)($_GET['end_date'] ?? ''));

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

    $clubs = $pdo->query("
        SELECT id, name, teacher_name, place, max_seats, is_active
        FROM clubs
        ORDER BY id ASC
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $memberRows = $pdo->query("
        SELECT table_id AS club_id, COUNT(*) AS member_count
        FROM bookings
        GROUP BY table_id
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $memberMap = [];
    foreach ($memberRows as $row) {
        $memberMap[(int)$row['club_id']] = (int)$row['member_count'];
    }

    $summaryRows = [];
    $stmt = $pdo->prepare("
        SELECT t.club_id,
               SUM(t.status IN ('present', 'late')) AS present_count,
               SUM(t.status = 'leave') AS leave_count,
               SUM(t.status = 'absent') AS absent_count,
               COUNT(*) AS total_records,
               MAX(t.attendance_date) AS last_date
        FROM (
            SELECT club_id, student_id, attendance_date,
                   SUBSTRING_INDEX(GROUP_CONCAT(status ORDER BY id DESC), ',', 1) AS status
            FROM club_attendance
            WHERE attendance_date BETWEEN ? AND ?
            GROUP BY club_id, student_id, attendance_date
        ) t
        GROUP BY t.club_id
    ");
    $stmt->execute([$startDate, $endDate]);
    $summaryRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $summaryMap = [];
    foreach ($summaryRows as $row) {
        $cid = (int)($row['club_id'] ?? 0);
        if ($cid <= 0) continue;
        $summaryMap[$cid] = [
            'present_count' => (int)($row['present_count'] ?? 0),
            'leave_count' => (int)($row['leave_count'] ?? 0),
            'absent_count' => (int)($row['absent_count'] ?? 0),
            'total_records' => (int)($row['total_records'] ?? 0),
            'last_date' => (string)($row['last_date'] ?? ''),
        ];
    }

    $reportRows = [];
    $stmt = $pdo->prepare("
        SELECT agg.club_id,
               agg.report_count,
               latest.activity_date AS report_activity_date,
               latest.created_at AS report_submitted_at,
               CASE
                   WHEN (TRIM(COALESCE(latest.image1_path, '')) <> '' OR TRIM(COALESCE(latest.image2_path, '')) <> '')
                   THEN 1
                   ELSE 0
               END AS has_image_report
        FROM (
            SELECT club_id, COUNT(*) AS report_count, MAX(id) AS latest_id
            FROM club_reports
            GROUP BY club_id
        ) agg
        INNER JOIN club_reports latest ON latest.id = agg.latest_id
    ");
    $stmt->execute();
    $reportRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $reportMap = [];
    foreach ($reportRows as $row) {
        $cid = (int)($row['club_id'] ?? 0);
        if ($cid <= 0) continue;
        $reportCount = (int)($row['report_count'] ?? 0);
        $reportMap[$cid] = [
            'report_count' => $reportCount,
            'report_submitted' => $reportCount > 0 ? 1 : 0,
            'report_activity_date' => (string)($row['report_activity_date'] ?? ''),
            'report_submitted_at' => (string)($row['report_submitted_at'] ?? ''),
            'has_image_report' => (int)($row['has_image_report'] ?? 0) > 0 ? 1 : 0,
        ];
    }

    $cards = [];
    $overall = [
        'present' => 0,
        'leave' => 0,
        'absent' => 0,
        'total_records' => 0,
    ];
    $overallMemberCount = 0;

    foreach ($clubs as $club) {
        $cid = (int)$club['id'];
        $s = $summaryMap[$cid] ?? [
            'present_count' => 0,
            'leave_count' => 0,
            'absent_count' => 0,
            'total_records' => 0,
            'last_date' => '',
        ];
        $r = $reportMap[$cid] ?? [
            'report_count' => 0,
            'report_submitted' => 0,
            'report_activity_date' => '',
            'report_submitted_at' => '',
            'has_image_report' => 0,
        ];
        $memberCount = (int)($memberMap[$cid] ?? 0);
        $presentRate = getClubAttendanceOverallRatePercent($s['present_count'], $memberCount, $totalSessions);

        $cards[] = [
            'club_id' => $cid,
            'club_name' => (string)$club['name'],
            'teacher_name' => (string)($club['teacher_name'] ?? ''),
            'place' => (string)($club['place'] ?? ''),
            'max_seats' => (int)($club['max_seats'] ?? 0),
            'member_count' => $memberCount,
            'is_active' => (int)($club['is_active'] ?? 1),
            'present_count' => $s['present_count'],
            'leave_count' => $s['leave_count'],
            'absent_count' => $s['absent_count'],
            'total_records' => $s['total_records'],
            'present_rate' => $presentRate,
            'last_date' => $s['last_date'],
            'report_count' => $r['report_count'],
            'report_submitted' => $r['report_submitted'],
            'has_image_report' => $r['has_image_report'],
            'last_report_date' => $r['report_activity_date'],
            'report_submitted_at' => $r['report_submitted_at'],
        ];

        $overall['present'] += $s['present_count'];
        $overall['leave'] += $s['leave_count'];
        $overall['absent'] += $s['absent_count'];
        $overall['total_records'] += $s['total_records'];
        $overallMemberCount += $memberCount;
    }

    $overall['present_rate'] = getClubAttendanceOverallRatePercent(
        (int)$overall['present'],
        $overallMemberCount,
        $totalSessions
    );

    jsonResponse([
        'success' => true,
        'range' => [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days' => (int)$start->diff($end)->format('%a') + 1,
        ],
        'overall' => $overall,
        'cards' => $cards,
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
