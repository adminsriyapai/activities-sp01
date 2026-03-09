<?php
/**
 * API: club details + member list + student attendance view (for own club only)
 * GET /api/club_details.php?id=1
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

startSession();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    jsonResponse(['success' => false, 'message' => 'Invalid ID'], 400);
}

$pdo = getDB();

$normalizeStatus = static function (?string $value, bool $allowPending = true): string {
    $raw = strtolower(trim((string)$value));
    if ($raw === 'late') {
        $raw = 'present';
    }
    if (in_array($raw, ['present', 'leave', 'absent'], true)) {
        return $raw;
    }
    return $allowPending ? 'pending' : 'absent';
};

// 1) Club info
$stmt = $pdo->prepare("SELECT * FROM clubs WHERE id = ?");
$stmt->execute([$id]);
$club = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$club) {
    jsonResponse(['success' => false, 'message' => 'ไม่พบข้อมูลชุมนุม'], 404);
}

// 2) Current member count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id = ?");
$stmt->execute([$id]);
$currentCount = (int)$stmt->fetchColumn();

// 3) Member list
$stmt = $pdo->prepare("
    SELECT s.prefix, s.name, s.student_id, s.level, s.room, s.number
    FROM bookings b
    JOIN students s ON b.student_id = s.student_id
    WHERE b.table_id = ?
    ORDER BY s.level, s.room, s.number
");
$stmt->execute([$id]);
$students = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $students[] = [
        'student_id' => (string)$row['student_id'],
        'prefix' => (string)($row['prefix'] ?? ''),
        'name' => (string)($row['name'] ?? ''),
        'level' => (string)($row['level'] ?? ''),
        'room' => (int)($row['room'] ?? 0),
        'number' => (int)($row['number'] ?? 0),
    ];
}

// 4) Attendance data (allowed only for student who is currently in this club)
$attendance = [
    'can_view' => false,
    'summary' => [
        'present_days' => 0,
        'leave_days' => 0,
        'absent_days' => 0,
        'total_days' => 0,
        'present_rate' => 0.0,
    ],
    'latest_date' => null,
    'latest_stats' => [
        'present' => 0,
        'leave' => 0,
        'absent' => 0,
        'pending' => 0,
        'total' => count($students),
    ],
    'my_recent' => [],
    'members_latest' => [],
];

$user = getCurrentUser();
$viewerStudentId = '';
$canViewAttendance = false;

if (is_array($user) && ($user['type'] ?? '') === 'student') {
    $viewerStudentId = trim((string)($user['student_id'] ?? ''));
    if ($viewerStudentId !== '') {
        $stmt = $pdo->prepare("SELECT table_id FROM bookings WHERE student_id = ? LIMIT 1");
        $stmt->execute([$viewerStudentId]);
        $myBooking = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($myBooking && (int)($myBooking['table_id'] ?? 0) === (int)$id) {
            $canViewAttendance = true;
        }
    }
}

if ($canViewAttendance) {
    $attendance['can_view'] = true;
    $totalSessions = getClubAttendanceTotalSessions();

    // 4.1 Summary for current student (dedupe by latest status per date)
    $stmt = $pdo->prepare("
        SELECT
            SUM(t.status IN ('present', 'late')) AS present_days,
            SUM(t.status = 'leave') AS leave_days,
            SUM(t.status = 'absent') AS absent_days,
            COUNT(*) AS total_days
        FROM (
            SELECT attendance_date,
                   SUBSTRING_INDEX(GROUP_CONCAT(status ORDER BY id DESC), ',', 1) AS status
            FROM club_attendance
            WHERE club_id = ? AND student_id = ?
            GROUP BY attendance_date
        ) t
    ");
    $stmt->execute([$id, $viewerStudentId]);
    $sumRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $presentDays = (int)($sumRow['present_days'] ?? 0);
    $leaveDays = (int)($sumRow['leave_days'] ?? 0);
    $absentDays = (int)($sumRow['absent_days'] ?? 0);
    $totalDays = (int)($sumRow['total_days'] ?? 0);
    $presentRate = getClubAttendanceRatePercent($presentDays, $totalSessions);

    $attendance['summary'] = [
        'present_days' => $presentDays,
        'leave_days' => $leaveDays,
        'absent_days' => $absentDays,
        'total_days' => $totalDays,
        'present_rate' => $presentRate,
    ];

    // 4.2 Current student's latest records
    $stmt = $pdo->prepare("
        SELECT x.attendance_date, x.status
        FROM (
            SELECT attendance_date,
                   SUBSTRING_INDEX(GROUP_CONCAT(status ORDER BY id DESC), ',', 1) AS status
            FROM club_attendance
            WHERE club_id = ? AND student_id = ?
            GROUP BY attendance_date
        ) x
        ORDER BY x.attendance_date DESC
        LIMIT 12
    ");
    $stmt->execute([$id, $viewerStudentId]);
    $recentRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $myRecent = [];
    foreach ($recentRows as $row) {
        $myRecent[] = [
            'date' => (string)($row['attendance_date'] ?? ''),
            'status' => $normalizeStatus((string)($row['status'] ?? ''), false),
        ];
    }
    $attendance['my_recent'] = $myRecent;

    // 4.3 Latest attendance date of this club
    $stmt = $pdo->prepare("SELECT MAX(attendance_date) AS latest_date FROM club_attendance WHERE club_id = ?");
    $stmt->execute([$id]);
    $latestDate = (string)($stmt->fetchColumn() ?: '');
    if ($latestDate !== '') {
        $attendance['latest_date'] = $latestDate;
    }

    // 4.4 Member statuses at latest date (or pending if none)
    $membersLatest = [];
    $latestStats = [
        'present' => 0,
        'leave' => 0,
        'absent' => 0,
        'pending' => 0,
        'total' => count($students),
    ];

    if ($latestDate !== '') {
        $stmt = $pdo->prepare("
            SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number, a.status
            FROM bookings b
            JOIN students s ON b.student_id = s.student_id
            LEFT JOIN (
                SELECT student_id,
                       SUBSTRING_INDEX(GROUP_CONCAT(status ORDER BY id DESC), ',', 1) AS status
                FROM club_attendance
                WHERE club_id = ? AND attendance_date = ?
                GROUP BY student_id
            ) a ON a.student_id = s.student_id
            WHERE b.table_id = ?
            ORDER BY s.level, s.room, s.number
        ");
        $stmt->execute([$id, $latestDate, $id]);
        $memberRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($memberRows as $row) {
            $status = $normalizeStatus((string)($row['status'] ?? ''), true);
            if (isset($latestStats[$status])) {
                $latestStats[$status] += 1;
            }

            $sid = (string)($row['student_id'] ?? '');
            $membersLatest[] = [
                'student_id' => $sid,
                'prefix' => (string)($row['prefix'] ?? ''),
                'name' => (string)($row['name'] ?? ''),
                'level' => (string)($row['level'] ?? ''),
                'room' => (int)($row['room'] ?? 0),
                'number' => (int)($row['number'] ?? 0),
                'status' => $status,
                'is_me' => $sid === $viewerStudentId,
            ];
        }
    } else {
        foreach ($students as $s) {
            $latestStats['pending'] += 1;
            $membersLatest[] = [
                'student_id' => (string)$s['student_id'],
                'prefix' => (string)($s['prefix'] ?? ''),
                'name' => (string)($s['name'] ?? ''),
                'level' => (string)($s['level'] ?? ''),
                'room' => (int)($s['room'] ?? 0),
                'number' => (int)($s['number'] ?? 0),
                'status' => 'pending',
                'is_me' => (string)$s['student_id'] === $viewerStudentId,
            ];
        }
    }

    $attendance['latest_stats'] = $latestStats;
    $attendance['members_latest'] = $membersLatest;
}

$clubData = [
    'id' => (int)$club['id'],
    'name' => (string)$club['name'],
    'description' => (string)($club['description'] ?? ''),
    'teacher_name' => (string)($club['teacher_name'] ?? ''),
    'place' => (string)($club['place'] ?? ''),
    'max_seats' => (int)($club['max_seats'] ?? 0),
    'level_required' => (string)($club['level_required'] ?? 'all'),
    'student_count' => $currentCount,
    'is_full' => $currentCount >= (int)($club['max_seats'] ?? 0),
    'students' => $students,
    'attendance' => $attendance,
];

jsonResponse(['success' => true, 'club' => $clubData]);
