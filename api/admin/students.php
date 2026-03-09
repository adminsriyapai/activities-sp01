<?php
/**
 * API: Admin - จัดการข้อมูลนักเรียน (list/create/update/delete)
 * GET  /api/admin/students.php
 * POST /api/admin/students.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/seat_authority.php';

startSession();
requireAdmin();

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$validLevels = [
    "\u{0E21}.1",
    "\u{0E21}.2",
    "\u{0E21}.3",
    "\u{0E21}.4",
    "\u{0E21}.5",
    "\u{0E21}.6",
];
$studentStatusConfig = getStudentStatusConfig();
$validStudentStatuses = array_keys($studentStatusConfig);
$numberedStatuses = getStudentNumberedStatuses();

if ($method === 'GET') {
    $level = trim((string)($_GET['level'] ?? 'all'));
    $room = trim((string)($_GET['room'] ?? 'all'));
    $bookingStatus = trim((string)($_GET['status'] ?? 'all')); // booked/unbooked
    $studentStatus = trim((string)($_GET['student_status'] ?? 'all')); // active/moved_in/...
    $search = trim((string)($_GET['q'] ?? ''));
    $clubId = (int)($_GET['club_id'] ?? 0);
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(max(1, (int)($_GET['per_page'] ?? 10)), 1000);

    $conditions = [];
    $params = [];

    if ($clubId > 0) {
        $conditions[] = 'b.table_id = ?';
        $params[] = $clubId;
    }

    if ($level !== 'all' && in_array($level, $validLevels, true)) {
        $conditions[] = 's.level = ?';
        $params[] = $level;
    }

    if ($room !== 'all' && is_numeric($room)) {
        $conditions[] = 's.room = ?';
        $params[] = (int)$room;
    }

    if ($studentStatus !== 'all') {
        $normalizedStatus = normalizeStudentStatus($studentStatus);
        if (in_array($normalizedStatus, $validStudentStatuses, true)) {
            $conditions[] = 's.status = ?';
            $params[] = $normalizedStatus;
        }
    }

    if ($search !== '') {
        if (preg_match('/^(?:ม\.?|m\.?)?(\d+)\/(\d+)$/ui', $search, $m)) {
            $searchLevel = "ม.{$m[1]}";
            $searchRoom = (int)$m[2];
            $conditions[] = '(s.level = ? AND s.room = ?)';
            $params[] = $searchLevel;
            $params[] = $searchRoom;
        } else {
            $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($terms as $term) {
                $termSql = [];
                $termParams = [];

                $termSql[] = 's.student_id LIKE ?';
                $termParams[] = "%{$term}%";

                $termSql[] = 's.name LIKE ?';
                $termParams[] = "%{$term}%";

                $termSql[] = 's.prefix LIKE ?';
                $termParams[] = "%{$term}%";

                $termSql[] = 's.citizen_id LIKE ?';
                $termParams[] = "%{$term}%";

                if (is_numeric($term)) {
                    $termSql[] = 's.room = ?';
                    $termParams[] = (int)$term;
                    $termSql[] = 's.level = ?';
                    $termParams[] = "ม.{$term}";
                }

                $conditions[] = '(' . implode(' OR ', $termSql) . ')';
                $params = array_merge($params, $termParams);
            }
        }
    }

    $whereClause = '';
    if (!empty($conditions)) {
        $whereClause = 'WHERE ' . implode(' AND ', $conditions);
    }

    $bookingClause = '';
    if ($bookingStatus === 'booked') {
        $bookingClause = ($whereClause ? ' AND ' : 'WHERE ') . 'b.id IS NOT NULL';
    } elseif ($bookingStatus === 'unbooked') {
        $bookingClause = ($whereClause ? ' AND ' : 'WHERE ') . 'b.id IS NULL';
    }

    $countSql = "
        SELECT COUNT(*)
        FROM students s
        LEFT JOIN bookings b ON s.student_id = b.student_id
        {$whereClause} {$bookingClause}
    ";
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $totalItems = (int)$stmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalItems / $perPage));
    $offset = ($page - 1) * $perPage;

    $m1 = "\u{0E21}.1";
    $m2 = "\u{0E21}.2";
    $m3 = "\u{0E21}.3";
    $m4 = "\u{0E21}.4";
    $m5 = "\u{0E21}.5";
    $m6 = "\u{0E21}.6";

    $dataSql = "
        SELECT
            s.student_id,
            s.citizen_id,
            s.prefix,
            s.gender,
            s.status,
            s.entry_date,
            s.name,
            s.level,
            s.room,
            s.number,
            b.table_id,
            b.booked_at,
            c.name AS club_name
        FROM students s
        LEFT JOIN bookings b ON s.student_id = b.student_id
        LEFT JOIN clubs c ON b.table_id = c.id
        {$whereClause} {$bookingClause}
        ORDER BY FIELD(s.level, '{$m1}','{$m2}','{$m3}','{$m4}','{$m5}','{$m6}'),
                 s.room ASC,
                 CASE WHEN s.number <= 0 THEN 99999 ELSE s.number END ASC,
                 s.number ASC,
                 s.student_id ASC
        LIMIT {$perPage} OFFSET {$offset}
    ";
    $stmt = $pdo->prepare($dataSql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $numberedPh = implode(',', array_fill(0, count($numberedStatuses), '?'));
    $statsSql = "
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN b.id IS NOT NULL THEN 1 ELSE 0 END) AS booked,
            SUM(CASE WHEN s.status IN ({$numberedPh}) THEN 1 ELSE 0 END) AS numbered
        FROM students s
        LEFT JOIN bookings b ON s.student_id = b.student_id
        {$whereClause}
    ";
    $stmt = $pdo->prepare($statsSql);
    $stmt->execute(array_merge($numberedStatuses, $params));
    $filteredStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $statusDistSql = "
        SELECT s.status, COUNT(*) AS cnt
        FROM students s
        LEFT JOIN bookings b ON s.student_id = b.student_id
        {$whereClause}
        GROUP BY s.status
    ";
    $stmt = $pdo->prepare($statusDistSql);
    $stmt->execute($params);
    $statusRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $statusCounts = array_fill_keys($validStudentStatuses, 0);
    foreach ($statusRows as $row) {
        $k = normalizeStudentStatus((string)($row['status'] ?? 'active'));
        if (!array_key_exists($k, $statusCounts)) {
            continue;
        }
        $statusCounts[$k] = (int)($row['cnt'] ?? 0);
    }

    foreach ($students as &$student) {
        $student['room'] = (int)($student['room'] ?? 0);
        $student['number'] = (int)($student['number'] ?? 0);
        $student['table_id'] = isset($student['table_id']) && $student['table_id'] !== null ? (int)$student['table_id'] : null;
        $student['table_label'] = $student['club_name'] ?? null;
        $student['gender'] = normalizeStudentGender((string)($student['gender'] ?? ''), (string)($student['prefix'] ?? ''));
        $student['status'] = normalizeStudentStatus((string)($student['status'] ?? 'active'));
        $student['status_label'] = (string)($studentStatusConfig[$student['status']]['label'] ?? $student['status']);
        $student['is_numbered'] = shouldStudentStatusHaveNumber($student['status']);
        $student['entry_date'] = normalizeDateYmd((string)($student['entry_date'] ?? ''));
    }
    unset($student);

    $roomSql = 'SELECT DISTINCT room FROM students';
    $roomParams = [];
    if ($level !== 'all' && in_array($level, $validLevels, true)) {
        $roomSql .= ' WHERE level = ?';
        $roomParams[] = $level;
    }
    $roomSql .= ' ORDER BY room ASC';
    $stmt = $pdo->prepare($roomSql);
    $stmt->execute($roomParams);
    $rooms = array_map(static fn(array $row): int => (int)$row['room'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

    jsonResponse([
        'success' => true,
        'students' => $students,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total_items' => $totalItems,
            'total_pages' => $totalPages,
        ],
        'filtered_stats' => [
            'total' => (int)($filteredStats['total'] ?? 0),
            'booked' => (int)($filteredStats['booked'] ?? 0),
            'unbooked' => (int)($filteredStats['total'] ?? 0) - (int)($filteredStats['booked'] ?? 0),
            'numbered' => (int)($filteredStats['numbered'] ?? 0),
        ],
        'student_status_counts' => $statusCounts,
        'student_statuses' => $studentStatusConfig,
        'available_rooms' => $rooms,
    ]);
}

requireCsrf();
$input = json_decode((string)file_get_contents('php://input'), true) ?? [];
$action = (string)($input['action'] ?? '');

if (!in_array($action, ['create', 'update', 'delete', 'delete_all'], true)) {
    jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
}

if ($action === 'delete_all') {
    $confirmText = strtoupper(trim((string)($input['confirm_text'] ?? '')));
    if ($confirmText !== 'DELETE') {
        jsonResponse(['success' => false, 'message' => 'กรุณาพิมพ์ DELETE เพื่อยืนยัน'], 400);
    }

    try {
        $pdo->beginTransaction();

        $studentCount = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
        $bookingCount = (int)$pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();

        $pdo->exec('DELETE FROM club_attendance');
        $pdo->exec('DELETE FROM table_locks');
        $pdo->exec('DELETE FROM bookings');
        $pdo->exec('DELETE FROM students');

        recalculateAllStudentNumbers($pdo);

        $version = 0;
        if ($studentCount > 0 || $bookingCount > 0) {
            $version = bumpBookingVersion($pdo);
        }

        $pdo->commit();

        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // best effort
        }

        jsonResponse([
            'success' => true,
            'message' => $studentCount > 0
                ? "ลบข้อมูลนักเรียนทั้งหมด {$studentCount} คนเรียบร้อย"
                : 'ไม่มีข้อมูลนักเรียนให้ลบ',
            'deleted_students' => $studentCount,
            'version' => $version,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
    }
}

if ($action === 'delete') {
    $studentId = trim((string)($input['student_id'] ?? ''));
    if ($studentId === '') {
        jsonResponse(['success' => false, 'message' => 'กรุณาระบุรหัสนักเรียน'], 400);
    }

    try {
        $pdo->beginTransaction();

        $hasBookingStmt = $pdo->prepare('SELECT id FROM bookings WHERE student_id = ? LIMIT 1');
        $hasBookingStmt->execute([$studentId]);
        $hasBooking = (bool)$hasBookingStmt->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare('DELETE FROM students WHERE student_id = ?');
        $stmt->execute([$studentId]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('ไม่พบข้อมูลนักเรียน');
        }

        recalculateAllStudentNumbers($pdo);

        $version = 0;
        if ($hasBooking) {
            $version = bumpBookingVersion($pdo);
        }

        $pdo->commit();

        if ($hasBooking) {
            try {
                seatAuthorityResyncFromDatabase($pdo);
            } catch (Throwable $e) {
                // best effort
            }
        }

        jsonResponse(['success' => true, 'message' => 'ลบนักเรียนสำเร็จ', 'version' => $version]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
    }
}

$oldStudentId = trim((string)($input['old_student_id'] ?? ''));
$studentId = trim((string)($input['student_id'] ?? ''));
$citizenId = trim((string)($input['citizen_id'] ?? ''));
$prefix = normalizeStudentPrefix((string)($input['prefix'] ?? ''));
$name = trim((string)($input['name'] ?? ''));
$level = trim((string)($input['level'] ?? ''));
$room = (int)($input['room'] ?? 0);
$number = max(0, (int)($input['number'] ?? 0));
$gender = normalizeStudentGender((string)($input['gender'] ?? ''), $prefix);
$studentStatus = normalizeStudentStatus((string)($input['student_status'] ?? $input['status'] ?? 'active'));
$entryDate = normalizeDateYmd((string)($input['entry_date'] ?? ''));

if ($studentId === '' || $name === '' || $level === '' || $room < 1) {
    jsonResponse(['success' => false, 'message' => 'กรุณากรอกข้อมูลให้ครบถ้วน'], 400);
}
if ($action === 'update' && $oldStudentId === '') {
    jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน'], 400);
}
if (!in_array($level, $validLevels, true)) {
    jsonResponse(['success' => false, 'message' => 'ระดับชั้นไม่ถูกต้อง'], 400);
}
if (!isValidStudentPrefix($prefix)) {
    jsonResponse(['success' => false, 'message' => 'คำนำหน้าต้องเป็น เด็กชาย/นาย/เด็กหญิง/นางสาว'], 400);
}
if (!isValidStudentGender($gender)) {
    jsonResponse(['success' => false, 'message' => 'เพศไม่ถูกต้อง'], 400);
}
if (!isValidStudentStatus($studentStatus)) {
    jsonResponse(['success' => false, 'message' => 'สถานะนักเรียนไม่ถูกต้อง'], 400);
}
if ($entryDate === null && $studentStatus === 'moved_in') {
    $entryDate = date('Y-m-d');
}
if (!shouldStudentStatusHaveNumber($studentStatus)) {
    $number = 0;
}

try {
    $pdo->beginTransaction();

    $bookingChanged = false;

    if ($action === 'create') {
        $dup = $pdo->prepare('SELECT id FROM students WHERE student_id = ? LIMIT 1');
        $dup->execute([$studentId]);
        if ($dup->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('รหัสประจำตัวนักเรียนซ้ำในระบบ');
        }

        $stmt = $pdo->prepare('
            INSERT INTO students (
                student_id, citizen_id, prefix, gender, status, entry_date,
                name, level, room, number, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ');
        $stmt->execute([
            $studentId, $citizenId, $prefix, $gender, $studentStatus, $entryDate,
            $name, $level, $room, $number
        ]);
    } else {
        $chk = $pdo->prepare('SELECT student_id FROM students WHERE student_id = ? LIMIT 1');
        $chk->execute([$oldStudentId]);
        if (!$chk->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('ไม่พบข้อมูลนักเรียน');
        }

        if ($oldStudentId !== $studentId) {
            $dup = $pdo->prepare('SELECT id FROM students WHERE student_id = ? LIMIT 1');
            $dup->execute([$studentId]);
            if ($dup->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException('รหัสประจำตัวนักเรียนซ้ำในระบบ');
            }
        }

        $stmt = $pdo->prepare('
            UPDATE students
            SET student_id = ?, citizen_id = ?, prefix = ?, gender = ?, status = ?, entry_date = ?,
                name = ?, level = ?, room = ?, number = ?
            WHERE student_id = ?
        ');
        $stmt->execute([
            $studentId, $citizenId, $prefix, $gender, $studentStatus, $entryDate,
            $name, $level, $room, $number, $oldStudentId
        ]);
    }

    // Booking behavior:
    // - Preserve booking only when status is allowed to count number.
    // - If status is moved_out/resigned/graduated -> force remove booking.
    $bookingSourceStudentId = $action === 'update' ? $oldStudentId : $studentId;

    $currentBookingStmt = $pdo->prepare('SELECT table_id FROM bookings WHERE student_id = ? LIMIT 1');
    $currentBookingStmt->execute([$bookingSourceStudentId]);
    $currentBooking = $currentBookingStmt->fetch(PDO::FETCH_ASSOC);
    $currentClubId = $currentBooking ? (int)($currentBooking['table_id'] ?? 0) : 0;

    $desiredClubId = $currentClubId;
    if (array_key_exists('club_id', $input)) {
        $desiredClubId = max(0, (int)($input['club_id'] ?? 0));
    }
    if (!shouldStudentStatusHaveNumber($studentStatus)) {
        $desiredClubId = 0;
    }

    $mustRewriteBooking = ($studentId !== $bookingSourceStudentId) || ($desiredClubId !== $currentClubId);
    if ($mustRewriteBooking) {
        // Remove old booking row first (including old student_id when id changed)
        $deleteBookingStmt = $pdo->prepare('DELETE FROM bookings WHERE student_id = ?');
        $deleteBookingStmt->execute([$bookingSourceStudentId]);
        if ($deleteBookingStmt->rowCount() > 0) {
            $bookingChanged = true;
        }

        if ($desiredClubId > 0) {
            $stmtClub = $pdo->prepare('SELECT id, max_seats FROM clubs WHERE id = ? FOR UPDATE');
            $stmtClub->execute([$desiredClubId]);
            $club = $stmtClub->fetch(PDO::FETCH_ASSOC);
            if (!$club) {
                throw new RuntimeException('ไม่พบชุมนุมที่ระบุ');
            }

            $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE table_id = ?');
            $stmtCount->execute([$desiredClubId]);
            $currentCount = (int)$stmtCount->fetchColumn();
            if ($currentCount >= (int)($club['max_seats'] ?? 0)) {
                throw new RuntimeException('ชุมนุมเต็มแล้ว ไม่สามารถเพิ่มนักเรียนได้');
            }

            $insertBookingStmt = $pdo->prepare('INSERT INTO bookings (student_id, table_id, booked_at) VALUES (?, ?, NOW())');
            $insertBookingStmt->execute([$studentId, $desiredClubId]);
            $bookingChanged = true;
        }
    }

    recalculateAllStudentNumbers($pdo);

    $version = 0;
    if ($bookingChanged) {
        $version = bumpBookingVersion($pdo);
    }

    $pdo->commit();

    if ($bookingChanged) {
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // best effort
        }
    }

    jsonResponse([
        'success' => true,
        'message' => $action === 'create' ? 'เพิ่มนักเรียนสำเร็จ' : 'แก้ไขข้อมูลสำเร็จ',
        'version' => $version,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $statusCode = $e instanceof RuntimeException ? 400 : 500;
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], $statusCode);
}
