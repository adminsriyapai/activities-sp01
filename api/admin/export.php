<?php
/**
 * API: Admin — Export CSV
 * GET /api/admin/export.php
 * — ดาวน์โหลดไฟล์ CSV รายงานการจองทั้งหมด
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();

$pdo = getDB();
$rawConfig = getSystemConfig($pdo);
$config = getTableConfig($rawConfig);

// ตรวจสอบ format
$format = $_GET['format'] ?? 'csv';

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    
    $data = [];
    
    // ดึงข้อมูลนักเรียนทั้งหมด
    $stmt = $pdo->query("
        SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number,
               b.table_id, b.booked_at
        FROM students s
        LEFT JOIN bookings b ON s.student_id = b.student_id
        ORDER BY s.level, s.room, s.number
    ");

    while ($row = $stmt->fetch()) {
        $status = $row['table_id'] ? 'จองแล้ว' : 'ยังไม่จอง';
        $tableLabel = $row['table_id'] ? getTableLabel((int) $row['table_id'], $config) : '-';
        $time = $row['booked_at'] ?: '-';

        $data[] = [
            'ประเภท' => 'นักเรียน',
            'รหัส/ID' => $row['student_id'],
            'ชื่อ-สกุล' => $row['prefix'] . $row['name'],
            'ชั้น' => $row['level'],
            'ห้อง' => $row['room'],
            'เลขที่' => $row['number'],
            'สถานะการจอง' => $status,
            'โต๊ะที่' => $tableLabel,
            'เวลาที่จอง' => $time,
        ];
    }

    // ดึงข้อมูลครู
    $stmt = $pdo->query("SELECT id, name, club_id, created_at FROM teachers ORDER BY club_id");
    while ($row = $stmt->fetch()) {
        $tableLabel = getTableLabel((int) $row['club_id'], $config);
        $data[] = [
            'ประเภท' => 'ครู',
            'รหัส/ID' => '-',
            'ชื่อ-สกุล' => $row['name'],
            'ชั้น' => '-',
            'ห้อง' => '-',
            'เลขที่' => '-',
            'สถานะการจอง' => 'จองแล้ว',
            'โต๊ะที่' => $tableLabel,
            'เวลาที่จอง' => $row['created_at'],
        ];
    }

    echo json_encode(['success' => true, 'data' => $data]);
    exit;
}

// ตั้งค่า headers สำหรับ download CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="report_booking_sriyapai_' . date('Y-m-d_His') . '.csv"');
header('Pragma: no-cache');
header('Expires: 0');

// เปิด output stream
$output = fopen('php://output', 'w');

// BOM สำหรับ Excel รองรับภาษาไทย
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Header row
fputcsv($output, ['ประเภท', 'รหัส/ID', 'ชื่อ-สกุล', 'ชั้น', 'ห้อง', 'เลขที่', 'สถานะการจอง', 'โต๊ะที่ (ระบุชั้น)', 'เวลาที่จอง']);

// ดึงข้อมูลนักเรียนทั้งหมด
$stmt = $pdo->query("
    SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number,
           b.table_id, b.booked_at
    FROM students s
    LEFT JOIN bookings b ON s.student_id = b.student_id
    ORDER BY s.level, s.room, s.number
");

while ($row = $stmt->fetch()) {
    $status = $row['table_id'] ? 'จองแล้ว' : 'ยังไม่จอง';
    $tableLabel = $row['table_id'] ? getTableLabel((int) $row['table_id'], $config) : '-';
    $time = $row['booked_at'] ?: '-';

    fputcsv($output, [
        'นักเรียน',
        $row['student_id'],
        $row['prefix'] . $row['name'],
        $row['level'],
        $row['room'],
        $row['number'],
        $status,
        $tableLabel,
        $time,
    ]);
}

// ดึงข้อมูลครู
$stmt = $pdo->query("SELECT id, name, club_id, created_at FROM teachers ORDER BY club_id");
while ($row = $stmt->fetch()) {
    $tableLabel = getTableLabel((int) $row['club_id'], $config);
    fputcsv($output, [
        'ครู',
        '-',
        $row['name'],
        '-',
        '-',
        '-',
        'จองแล้ว',
        $tableLabel,
        $row['created_at'],
    ]);
}

fclose($output);
exit;
