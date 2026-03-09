<?php
/**
 * API: ค้นหานักเรียน (สำหรับ friend selector / admin search)
 * GET /api/search.php?q=...&level=...&exclude_booked=1
 */

declare(strict_types = 1)
;

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

startSession();

$q = trim($_GET['q'] ?? '');
$level = trim($_GET['level'] ?? '');
$excludeBooked = ($_GET['exclude_booked'] ?? '0') === '1';
$limit = min((int)($_GET['limit'] ?? 10), 20);

$room = isset($_GET['room']) ? (int)$_GET['room'] : null;

// ถ้าไม่มี keyword และไม่มี room ให้ return empty
if (mb_strlen($q) < 2 && $room === null) {
    jsonResponse(['success' => true, 'results' => []]);
}

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);
$numberedStatuses = getStudentNumberedStatuses();

// ดึง student_id ของ user ปัจจุบัน
$currentStudentId = $_SESSION['student_id'] ?? null;

// Ensure student_locks table exists + cleanup expired locks
ensureStudentLocksTable($pdo);
$pdo->exec("DELETE FROM student_locks WHERE locked_at < NOW() - INTERVAL 3 MINUTE");

// สร้าง query แบบ dynamic
$sql = "SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number";
if (!$excludeBooked) {
    $sql .= ", b.table_id, b.booked_at";
}
$sql .= " FROM students s";

if ($excludeBooked) {
    $sql .= " LEFT JOIN bookings b ON s.student_id = b.student_id";
}

// LEFT JOIN student_locks เพื่อกรองคนที่ถูกเลือกโดยคนอื่น
$sql .= " LEFT JOIN student_locks sl ON s.student_id = sl.student_id AND sl.locked_by != ?";
$lockParams = [$currentStudentId ?? ''];

$conditions = [];
$params = [];

// ค้นหาด้วยชื่อหรือรหัส หรือ ห้อง (รูปแบบ 3/2)
if (!empty($q)) {
    if (preg_match('/^(\d)\/(\d+)$/', $q, $matches)) {
        // ค้นหาด้วยห้อง (เช่น 3/2)
        $searchLevel = 'ม.' . $matches[1];
        $searchRoom = $matches[2];
        $conditions[] = "s.level = ? AND s.room = ?";
        $params[] = $searchLevel;
        $params[] = $searchRoom;
    }
    else {
        // ค้นหาปกติ
        $conditions[] = "(s.name LIKE ? OR s.student_id LIKE ?)";
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
    }
}

// กรองระดับชั้น
if (!empty($level) && in_array($level, ['ม.1', 'ม.2', 'ม.3', 'ม.4', 'ม.5', 'ม.6'])) {
    $conditions[] = "s.level = ?";
    $params[] = $level;
}

// กรองห้อง
if ($room !== null) {
    $conditions[] = "s.room = ?";
    $params[] = $room;
}

if (!empty($numberedStatuses)) {
    $placeholders = implode(',', array_fill(0, count($numberedStatuses), '?'));
    $conditions[] = "s.status IN ($placeholders)";
    $params = array_merge($params, $numberedStatuses);
}

// กรองเฉพาะที่ยังไม่จอง
if ($excludeBooked) {
    $conditions[] = "b.id IS NULL";
}

// กรองคนที่ถูกเลือกโดยคนอื่น
$conditions[] = "sl.id IS NULL";

// ถ้าเป็นการค้นหาด้วยห้อง ให้แสดงเยอะหน่อย
if (isset($searchRoom)) {
    $limit = 60;

}

$sql .= " WHERE " . implode(" AND ", $conditions);
// ถ้าเพื่อนร่วมห้อง เรียงตามเลขที่, ค้นหาทั่วไป เรียงตามรหัส
if ($room !== null || isset($searchRoom)) {
    $sql .= " ORDER BY s.number ASC LIMIT ?";
}
else {
    $sql .= " ORDER BY s.student_id ASC LIMIT ?";
}
$params[] = $limit;

$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge($lockParams, $params));
$results = $stmt->fetchAll();

// แปลง types
foreach ($results as &$r) {
    $r['room'] = (int)$r['room'];
    $r['number'] = (int)$r['number'];
    if (isset($r['table_id']))
        $r['table_id'] = $r['table_id'] ? (int)$r['table_id'] : null;
}

jsonResponse(['success' => true, 'results' => $results]);
