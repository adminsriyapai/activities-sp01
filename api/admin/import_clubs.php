<?php
/**
 * API: Admin - import clubs from CSV
 */

declare(strict_types=1);

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'message' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}"
        ]);
    }
});

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($csrfToken) || !verifyCsrfToken($csrfToken)) {
    jsonResponse(['success' => false, 'message' => 'CSRF token ไม่ถูกต้อง'], 403);
}

$file = $_FILES['file'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(['success' => false, 'message' => 'กรุณาเลือกไฟล์'], 400);
}

$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($ext !== 'csv') {
    jsonResponse(['success' => false, 'message' => 'รองรับเฉพาะไฟล์ .csv'], 400);
}

$handle = fopen($file['tmp_name'], 'r');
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
$header = array_map(static function ($h) {
    return trim(preg_replace('/[\x{FEFF}\x{200B}]/u', '', (string)$h));
}, $header);

$requiredColumns = ['name', 'teacher_name', 'level_required', 'max_seats', 'place'];
$headerLower = array_map('strtolower', $header);
$columnMap = [];
foreach ($requiredColumns as $col) {
    $idx = array_search($col, $headerLower, true);
    if ($idx === false) {
        fclose($handle);
        jsonResponse([
            'success' => false,
            'message' => "ไม่พบคอลัมน์ '{$col}' ในไฟล์ CSV",
            'expected_columns' => $requiredColumns,
        ], 400);
    }
    $columnMap[$col] = $idx;
}

$pdo = getDB();
ensureClubsTable($pdo);
ensureTeacherSchemaUpdated($pdo);
ensurePlacesTable($pdo);
ensureClubOwnershipSchema($pdo);

function normalizeImportedLevelRequired(string $rawLevel): ?string
{
    $raw = trim($rawLevel);
    $lowerRaw = strtolower($raw);
    if ($raw === '' || in_array($lowerRaw, ['all', 'ทุกระดับ', 'ทุกระดับชั้น', 'ทุกชั้น'], true)) {
        return 'all';
    }

    $parts = preg_split('/[|,\/]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $normalized = [];
    foreach ($parts as $part) {
        $token = trim((string)$part);
        if ($token === '') {
            continue;
        }
        if (preg_match('/^(?:ม\.?|m\.?)([1-6])$/ui', $token, $m) === 1) {
            $normalized[] = 'ม.' . $m[1];
            continue;
        }
        if (preg_match('/^([1-6])$/', $token, $m) === 1) {
            $normalized[] = 'ม.' . $m[1];
            continue;
        }
        return null;
    }

    $normalized = array_values(array_unique($normalized));
    if (empty($normalized)) {
        return 'all';
    }

    $lowerGroup = ['ม.1', 'ม.2', 'ม.3'];
    $upperGroup = ['ม.4', 'ม.5', 'ม.6'];
    if (count(array_diff($normalized, $lowerGroup)) === 0) {
        return implode(',', $lowerGroup);
    }
    if (count(array_diff($normalized, $upperGroup)) === 0) {
        return implode(',', $upperGroup);
    }
    return 'all';
}

$insertStmt = $pdo->prepare("
    INSERT INTO clubs (name, teacher_name, level_required, max_seats, manual_max_seats, place, place_id, is_active, created_by_teacher_id)
    VALUES (?, ?, ?, 0, ?, ?, ?, 1, NULL)
");

$inserted = 0;
$errors = [];
$lineNum = 1;

$pdo->beginTransaction();
try {
    while (($row = fgetcsv($handle)) !== false) {
        $lineNum++;
        $row = normalizeUtf8Array($row);

        if (empty(array_filter($row))) {
            continue;
        }

        if (count($row) < count($requiredColumns)) {
            $errors[] = "บรรทัด {$lineNum}: ข้อมูลไม่ครบ";
            continue;
        }

        $name = trim((string)$row[$columnMap['name']]);
        $teacherRaw = trim((string)$row[$columnMap['teacher_name']]);
        $levelRaw = trim((string)$row[$columnMap['level_required']]);
        $maxSeatsRaw = trim((string)$row[$columnMap['max_seats']]);
        $placeRaw = trim((string)$row[$columnMap['place']]);

        if ($name === '') {
            $errors[] = "บรรทัด {$lineNum}: ชื่อชุมนุมห้ามว่าง";
            continue;
        }

        $teacherList = preg_split('/[|,]/', $teacherRaw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $teacherList = array_map(static fn($t) => trim((string)$t), $teacherList);
        $teacherList = array_values(array_unique(array_filter($teacherList, static fn($t) => $t !== '')));
        $teacherNameStr = implode('|', $teacherList);

        $levels = normalizeImportedLevelRequired($levelRaw);
        if ($levels === null) {
            $errors[] = "บรรทัด {$lineNum}: level_required ไม่ถูกต้อง (ใช้ได้เฉพาะ ม.1|ม.2|ม.3 หรือ ม.4|ม.5|ม.6 หรือ all)";
            continue;
        }

        $manualMaxSeats = null;
        if ($maxSeatsRaw !== '' && $maxSeatsRaw !== '0') {
            $manualMaxSeats = filter_var($maxSeatsRaw, FILTER_VALIDATE_INT);
            if ($manualMaxSeats === false || (int)$manualMaxSeats <= 0) {
                $errors[] = "บรรทัด {$lineNum}: max_seats ต้องเป็นจำนวนเต็มมากกว่า 0 หรือเว้นว่าง/0 เพื่อใช้แบบอัตโนมัติ";
                continue;
            }
            $manualMaxSeats = (int)$manualMaxSeats;
        }

        $place = resolveClubPlace($pdo, 0, $placeRaw);

        $insertStmt->execute([
            $name,
            $teacherNameStr,
            $levels,
            $manualMaxSeats,
            $place['place_name'],
            $place['place_id'],
        ]);

        $clubId = (int)$pdo->lastInsertId();
        syncClubMembers($pdo, $clubId, $teacherNameStr);
        $syncPlaceIds = [];
        if ((int)($place['place_id'] ?? 0) > 0) {
            $syncPlaceIds[] = (int)$place['place_id'];
        }
        syncClubPlaceAssignments($pdo, $clubId, $syncPlaceIds);
        $inserted++;
    }

    if ($inserted > 0) {
        bumpBookingVersion($pdo);
    }

    $pdo->commit();
    fclose($handle);

    $message = "นำเข้าสำเร็จ: เพิ่ม {$inserted} ชุมนุม";
    if (count($errors) > 0) {
        $message .= ', ข้อผิดพลาด ' . count($errors) . ' รายการ';
    }

    jsonResponse([
        'success' => true,
        'message' => $message,
        'inserted' => $inserted,
        'stats' => [
            'inserted' => $inserted,
            'errors' => count($errors),
        ],
        'error_details' => array_slice($errors, 0, 20),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fclose($handle);
    jsonResponse([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage(),
        'error_details' => ['ไม่สามารถบันทึกข้อมูลได้ กรุณาตรวจสอบรูปแบบข้อมูลในไฟล์'],
    ], 500);
}
