<?php
/**
 * API: Admin - Import teachers from CSV
 * POST /api/admin/import_teachers.php
 * Required columns: tc_id, tc_citizen_id, name
 * Optional columns: club_name
 */

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'message' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}"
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

$requiredColumns = ['tc_id', 'tc_citizen_id', 'name'];
$optionalColumns = ['club_name'];
$headerLower = array_map('strtolower', $header);
$columnMap = [];

foreach ($requiredColumns as $col) {
    $idx = array_search($col, $headerLower, true);
    if ($idx === false) {
        fclose($handle);
        jsonResponse([
            'success' => false,
            'message' => "ไม่พบคอลัมน์ '{$col}' ในไฟล์ CSV กรุณาใช้ template ล่าสุด",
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
ensureCoreSchema($pdo);
ensureClubsTable($pdo);
ensureTeacherSchemaUpdated($pdo);

$stmt = $pdo->query("SELECT id, name FROM clubs WHERE is_active = 1");
$clubMap = [];
foreach ($stmt->fetchAll() as $row) {
    $clubMap[mb_strtolower(trim((string)$row['name']))] = (int)$row['id'];
}

$inserted = 0;
$skipped = 0;
$errors = [];
$warnings = [];
$lineNum = 1;

$pdo->beginTransaction();

try {
    while (($row = fgetcsv($handle)) !== false) {
        $lineNum++;
        $row = normalizeUtf8Array($row);

        if (empty(array_filter($row, static fn($v) => trim((string)$v) !== ''))) {
            continue;
        }

        if (count($row) < count($requiredColumns)) {
            $errors[] = "บรรทัด {$lineNum}: ข้อมูลไม่ครบ (ต้องมีอย่างน้อย " . count($requiredColumns) . " คอลัมน์หลัก)";
            continue;
        }

        $tcId = trim((string)($row[$columnMap['tc_id']] ?? ''));
        $tcCitizenId = trim((string)($row[$columnMap['tc_citizen_id']] ?? ''));
        $name = trim((string)($row[$columnMap['name']] ?? ''));

        $clubName = '';
        if (isset($columnMap['club_name'])) {
            $clubName = trim((string)($row[$columnMap['club_name']] ?? ''));
        }

        if ($tcId === '' || $tcCitizenId === '' || $name === '') {
            $errors[] = "บรรทัด {$lineNum}: tc_id, tc_citizen_id และ name ห้ามว่าง";
            continue;
        }

        $clubId = 0;
        if ($clubName !== '') {
            $resolvedClubId = $clubMap[mb_strtolower($clubName)] ?? null;
            if ($resolvedClubId) {
                $clubId = (int)$resolvedClubId;
            } else {
                $warnings[] = "บรรทัด {$lineNum}: ไม่พบชุมนุม '{$clubName}' จึงนำเข้าครูแบบยังไม่สังกัดชุมนุม";
            }
        }

        $checkStmt = $pdo->prepare("SELECT id FROM teachers WHERE tc_id = ? LIMIT 1");
        $checkStmt->execute([$tcId]);
        if ($checkStmt->fetch()) {
            $warnings[] = "บรรทัด {$lineNum}: รหัสครู '{$tcId}' มีอยู่แล้ว จึงข้ามรายการนี้";
            $skipped++;
            continue;
        }

        $username = $tcId;
        $passwordHash = password_hash($tcCitizenId, PASSWORD_DEFAULT);

        $insertStmt = $pdo->prepare("INSERT INTO teachers (tc_id, tc_citizen_id, name, username, password_hash, club_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $insertStmt->execute([$tcId, $tcCitizenId, $name, $username, $passwordHash, $clubId]);
        $inserted++;
    }

    $stmt = $pdo->query("SELECT DISTINCT id FROM clubs");
    foreach ($stmt->fetchAll() as $row) {
        syncClubTeacherNames($pdo, (int)$row['id']);
    }

    if ($inserted > 0) {
        bumpBookingVersion($pdo);
    }

    $pdo->commit();
    fclose($handle);

    $message = "นำเข้าสำเร็จ: เพิ่มครู {$inserted} คน";
    if ($skipped > 0) {
        $message .= ", ข้ามซ้ำ {$skipped} คน";
    }
    if (count($errors) > 0) {
        $message .= ", ข้อผิดพลาด " . count($errors) . " รายการ";
    }
    if (count($warnings) > 0) {
        $message .= ", คำเตือน " . count($warnings) . " รายการ";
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
        'message' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage(),
        'error_details' => ['ไม่สามารถบันทึกข้อมูลได้ กรุณาตรวจสอบรูปแบบข้อมูลในไฟล์'],
    ], 500);
}
