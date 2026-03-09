<?php
/**
 * API: Admin - import club places from CSV
 * POST /api/admin/import_places.php
 * Required columns: place_name
 * Optional columns: is_active (1/0)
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
            'message' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}",
        ], JSON_UNESCAPED_UNICODE);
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
if ($csrfToken === '' || !verifyCsrfToken($csrfToken)) {
    jsonResponse(['success' => false, 'message' => 'CSRF token ไม่ถูกต้อง'], 403);
}

$file = null;
if (isset($_FILES['file']) && (int)$_FILES['file']['error'] === UPLOAD_ERR_OK) {
    $file = $_FILES['file'];
}
if (!$file) {
    jsonResponse(['success' => false, 'message' => 'กรุณาเลือกไฟล์'], 400);
}

$ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
if ($ext !== 'csv') {
    jsonResponse(['success' => false, 'message' => 'รองรับเฉพาะไฟล์ .csv เท่านั้น'], 400);
}
if ((int)$file['size'] > 5 * 1024 * 1024) {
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
$header = array_map(static function ($h) {
    return trim((string)preg_replace('/[\x{FEFF}\x{200B}]/u', '', (string)$h));
}, $header);

$requiredColumns = ['place_name'];
$optionalColumns = ['is_active'];
$headerLower = array_map('strtolower', $header);
$columnMap = [];

foreach ($requiredColumns as $col) {
    $idx = array_search($col, $headerLower, true);
    if ($idx === false) {
        fclose($handle);
        jsonResponse([
            'success' => false,
            'message' => "ไม่พบคอลัมน์ '{$col}' ในไฟล์ CSV",
            'required_columns' => $requiredColumns,
            'optional_columns' => $optionalColumns,
        ], 400);
    }
    $columnMap[$col] = (int)$idx;
}

foreach ($optionalColumns as $col) {
    $idx = array_search($col, $headerLower, true);
    if ($idx !== false) {
        $columnMap[$col] = (int)$idx;
    }
}

$pdo = getDB();
ensurePlacesTable($pdo);

$checkStmt = $pdo->prepare("SELECT id FROM club_places WHERE place_name = ? LIMIT 1");
$insertStmt = $pdo->prepare("INSERT INTO club_places (place_name, is_active) VALUES (?, ?)");

$inserted = 0;
$skipped = 0;
$errors = [];
$warnings = [];
$lineNum = 1;

$activeTrueValues = ['1', 'true', 'yes', 'y', 'open', 'active', 'เปิด'];
$activeFalseValues = ['0', 'false', 'no', 'n', 'close', 'closed', 'inactive', 'ปิด'];

$pdo->beginTransaction();
try {
    while (($row = fgetcsv($handle)) !== false) {
        $lineNum++;
        $row = normalizeUtf8Array($row);

        if (empty(array_filter($row, static fn($v) => trim((string)$v) !== ''))) {
            continue;
        }

        $placeName = trim((string)($row[$columnMap['place_name']] ?? ''));
        $isActiveRaw = '';
        if (isset($columnMap['is_active'])) {
            $isActiveRaw = strtolower(trim((string)($row[$columnMap['is_active']] ?? '')));
        }

        if ($placeName === '') {
            $errors[] = "บรรทัด {$lineNum}: กรุณาระบุชื่อสถานที่";
            continue;
        }

        $isActive = 1;
        if ($isActiveRaw !== '') {
            if (in_array($isActiveRaw, $activeTrueValues, true)) {
                $isActive = 1;
            } elseif (in_array($isActiveRaw, $activeFalseValues, true)) {
                $isActive = 0;
            } else {
                $errors[] = "บรรทัด {$lineNum}: is_active ต้องเป็น 1/0 หรือ true/false";
                continue;
            }
        }

        $checkStmt->execute([$placeName]);
        if ($checkStmt->fetch()) {
            $skipped++;
            $warnings[] = "บรรทัด {$lineNum}: ชื่อสถานที่ '{$placeName}' มีอยู่แล้ว จึงข้ามรายการนี้";
            continue;
        }

        $insertStmt->execute([$placeName, $isActive]);
        $inserted++;
    }

    $pdo->commit();
    fclose($handle);

    $message = "นำเข้าสำเร็จ: เพิ่มสถานที่ {$inserted} รายการ";
    if ($skipped > 0) {
        $message .= ", ข้าม {$skipped} รายการ";
    }
    if (count($errors) > 0) {
        $message .= ", ผิดพลาด " . count($errors) . " รายการ";
    }

    jsonResponse([
        'success' => true,
        'message' => $message,
        'inserted' => $inserted,
        'skipped' => $skipped,
        'stats' => [
            'inserted' => $inserted,
            'skipped' => $skipped,
            'errors' => count($errors),
            'warnings' => count($warnings),
        ],
        'required_columns' => $requiredColumns,
        'optional_columns' => $optionalColumns,
        'error_details' => array_slice($errors, 0, 20),
        'warning_details' => array_slice($warnings, 0, 20),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fclose($handle);
    jsonResponse([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการนำเข้าข้อมูล: ' . $e->getMessage(),
        'error_details' => ['ไม่สามารถบันทึกข้อมูลสถานที่ได้ กรุณาตรวจสอบรูปแบบข้อมูลอีกครั้ง'],
    ], 500);
}
