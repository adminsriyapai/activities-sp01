<?php
/**
 * API: Admin - นำเข้าข้อมูลนักเรียนจากไฟล์ CSV
 * POST /api/admin/import_students.php
 */

declare(strict_types=1);

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'message' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}",
        ], JSON_UNESCAPED_UNICODE);
    }
});

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/seat_authority.php';

startSession();
requireAdmin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if ($csrfToken === '' || !verifyCsrfToken($csrfToken)) {
    jsonResponse(['success' => false, 'message' => 'CSRF token ไม่ถูกต้อง'], 403);
}

$file = null;
if (isset($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    $file = $_FILES['file'];
} elseif (isset($_FILES['csv_file']) && ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    $file = $_FILES['csv_file'];
}

if (!$file) {
    jsonResponse(['success' => false, 'message' => 'กรุณาเลือกไฟล์'], 400);
}

$ext = strtolower((string)pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
if ($ext !== 'csv') {
    jsonResponse(['success' => false, 'message' => 'รองรับเฉพาะไฟล์ .csv เท่านั้น'], 400);
}

if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
    jsonResponse(['success' => false, 'message' => 'ไฟล์ใหญ่เกินไป (สูงสุด 5MB)'], 400);
}

$handle = fopen((string)$file['tmp_name'], 'r');
if (!$handle) {
    jsonResponse(['success' => false, 'message' => 'ไม่สามารถอ่านไฟล์ได้'], 500);
}

$bom = fread($handle, 3);
if ($bom !== "\xEF\xBB\xBF") {
    rewind($handle);
}

$header = fgetcsv($handle);
if (!$header) {
    fclose($handle);
    jsonResponse(['success' => false, 'message' => 'ไฟล์ว่างเปล่า'], 400);
}

$header = normalizeUtf8Array($header);
$header = array_map(static function ($h): string {
    return trim((string)(preg_replace('/[\x{FEFF}\x{200B}]/u', '', (string)$h) ?? $h));
}, $header);
$headerLower = array_map(static fn($h): string => strtolower((string)$h), $header);

$requiredColumns = ['student_id', 'citizen_id', 'prefix', 'name', 'level', 'room'];
$optionalColumns = ['number', 'gender', 'status', 'entry_date'];
$columnMap = [];

foreach ($requiredColumns as $col) {
    $idx = array_search($col, $headerLower, true);
    if ($idx === false) {
        fclose($handle);
        jsonResponse([
            'success' => false,
            'message' => "ไม่พบคอลัมน์ '{$col}' ในไฟล์ CSV",
            'expected_columns' => array_merge($requiredColumns, $optionalColumns),
        ], 400);
    }
    $columnMap[$col] = $idx;
}
foreach ($optionalColumns as $col) {
    $idx = array_search($col, $headerLower, true);
    if ($idx !== false) {
        $columnMap[$col] = $idx;
    }
}

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);

$checkStmt = $pdo->prepare('SELECT student_id FROM students WHERE student_id = ?');
$insertStmt = $pdo->prepare('
    INSERT INTO students (
        student_id, citizen_id, prefix, gender, status, entry_date,
        name, level, room, number, created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
');
$updateStmt = $pdo->prepare('
    UPDATE students
    SET citizen_id = ?, prefix = ?, gender = ?, status = ?, entry_date = ?,
        name = ?, level = ?, room = ?, number = ?
    WHERE student_id = ?
');

$mode = (string)($_POST['mode'] ?? $_POST['import_mode'] ?? 'skip');
if (!in_array($mode, ['skip', 'update'], true)) {
    $mode = 'skip';
}

$inserted = 0;
$updated = 0;
$skipped = 0;
$errors = [];
$lineNum = 1;
$bookingChanged = false;

$validLevels = [
    "\u{0E21}.1",
    "\u{0E21}.2",
    "\u{0E21}.3",
    "\u{0E21}.4",
    "\u{0E21}.5",
    "\u{0E21}.6",
];

$pdo->beginTransaction();

try {
    while (($row = fgetcsv($handle)) !== false) {
        $lineNum++;
        $row = normalizeUtf8Array($row);

        if (empty(array_filter($row, static fn($v): bool => trim((string)$v) !== ''))) {
            continue;
        }

        $studentId = trim((string)($row[$columnMap['student_id']] ?? ''));
        $citizenId = trim((string)($row[$columnMap['citizen_id']] ?? ''));
        $prefix = normalizeStudentPrefix((string)($row[$columnMap['prefix']] ?? ''));
        $name = trim((string)($row[$columnMap['name']] ?? ''));
        $level = trim((string)($row[$columnMap['level']] ?? ''));
        $room = (int)trim((string)($row[$columnMap['room']] ?? '0'));

        $rawNumber = array_key_exists('number', $columnMap)
            ? trim((string)($row[$columnMap['number']] ?? '0'))
            : '0';
        $number = max(0, (int)$rawNumber);

        $rawGender = array_key_exists('gender', $columnMap)
            ? (string)($row[$columnMap['gender']] ?? '')
            : '';
        $gender = normalizeStudentGender($rawGender, $prefix);

        $rawStatus = array_key_exists('status', $columnMap)
            ? (string)($row[$columnMap['status']] ?? 'active')
            : 'active';
        $studentStatus = normalizeStudentStatus($rawStatus);

        $rawEntryDate = array_key_exists('entry_date', $columnMap)
            ? (string)($row[$columnMap['entry_date']] ?? '')
            : '';
        $entryDate = normalizeDateYmd($rawEntryDate);

        if ($entryDate === null && $studentStatus === 'moved_in') {
            $entryDate = date('Y-m-d');
        }
        if (!shouldStudentStatusHaveNumber($studentStatus)) {
            $number = 0;
        }

        if ($studentId === '' || $citizenId === '' || $name === '') {
            $errors[] = "บรรทัด {$lineNum}: student_id, citizen_id, name ห้ามว่าง";
            continue;
        }

        if (!in_array($level, $validLevels, true)) {
            $errors[] = "บรรทัด {$lineNum}: level ต้องเป็น ม.1 - ม.6";
            continue;
        }
        if ($room < 1 || $room > 30) {
            $errors[] = "บรรทัด {$lineNum}: room ต้องเป็น 1-30";
            continue;
        }
        if (!isValidStudentPrefix($prefix)) {
            $errors[] = "บรรทัด {$lineNum}: prefix ต้องเป็น เด็กชาย/นาย/เด็กหญิง/นางสาว";
            continue;
        }
        if (!isValidStudentGender($gender)) {
            $errors[] = "บรรทัด {$lineNum}: gender ต้องเป็น male/female หรือ ชาย/หญิง";
            continue;
        }
        if (!isValidStudentStatus($studentStatus)) {
            $errors[] = "บรรทัด {$lineNum}: status ต้องเป็น active/moved_in/moved_out/resigned/graduated";
            continue;
        }

        $checkStmt->execute([$studentId]);
        $exists = (bool)$checkStmt->fetch(PDO::FETCH_ASSOC);

        if ($exists) {
            if ($mode === 'update') {
                $updateStmt->execute([
                    $citizenId, $prefix, $gender, $studentStatus, $entryDate,
                    $name, $level, $room, $number, $studentId,
                ]);
                $updated++;
            } else {
                $skipped++;
            }
        } else {
            $insertStmt->execute([
                $studentId, $citizenId, $prefix, $gender, $studentStatus, $entryDate,
                $name, $level, $room, $number,
            ]);
            $inserted++;
        }
    }

    // หากมีสถานะที่ไม่นับเลขที่ ให้ปล่อย number = 0 และรันเลขที่สำหรับคนที่นับเลขเท่านั้น
    recalculateAllStudentNumbers($pdo);

    $nonNumberedStatuses = array_values(array_filter(
        array_keys(getStudentStatusConfig()),
        static fn(string $status): bool => !shouldStudentStatusHaveNumber($status)
    ));
    if (!empty($nonNumberedStatuses)) {
        $ph = implode(',', array_fill(0, count($nonNumberedStatuses), '?'));
        $deleteBookingStmt = $pdo->prepare("
            DELETE b
            FROM bookings b
            INNER JOIN students s ON s.student_id = b.student_id
            WHERE s.status IN ({$ph})
        ");
        $deleteBookingStmt->execute($nonNumberedStatuses);
        if ($deleteBookingStmt->rowCount() > 0) {
            $bookingChanged = true;
            bumpBookingVersion($pdo);
        }
    }

    $pdo->commit();
    fclose($handle);

    if ($bookingChanged) {
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // best effort
        }
    }

    $message = "นำเข้าสำเร็จ: เพิ่มใหม่ {$inserted} คน";
    if ($updated > 0) {
        $message .= ", อัปเดต {$updated} คน";
    }
    if ($skipped > 0) {
        $message .= ", ข้ามซ้ำ {$skipped} คน";
    }
    if (count($errors) > 0) {
        $message .= ", ผิดพลาด " . count($errors) . " รายการ";
    }

    jsonResponse([
        'success' => true,
        'message' => $message,
        'inserted' => $inserted,
        'updated' => $updated,
        'skipped' => $skipped,
        'booking_changed' => $bookingChanged,
        'stats' => [
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => count($errors),
        ],
        'error_details' => array_slice($errors, 0, 30),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fclose($handle);

    jsonResponse([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage(),
        'error_details' => ['ไม่สามารถบันทึกข้อมูลได้ กรุณาตรวจสอบรูปแบบข้อมูลในไฟล์'],
    ], 500);
}
