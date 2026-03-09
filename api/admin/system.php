<?php
/**
 * API: Admin - system actions
 * POST /api/admin/system.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();
requireCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = strtolower(trim((string)($input['action'] ?? '')));

$pdo = getDB();
ensureAcademicTermSystem($pdo);

switch ($action) {
    case 'toggle_system':
        $rawConfig = getSystemConfig($pdo);
        $currentStatus = (int)($rawConfig['is_open'] ?? 1);
        $newStatus = $currentStatus ? '0' : '1';

        $stmt = $pdo->prepare("
            INSERT INTO system_config (config_key, config_value)
            VALUES ('is_open', ?)
            ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)
        ");
        $stmt->execute([$newStatus]);

        jsonResponse([
            'success' => true,
            'is_open' => (bool)(int)$newStatus,
            'message' => $newStatus === '1' ? 'เปิดระบบแล้ว' : 'ปิดระบบแล้ว',
        ]);
        break;

    case 'reset_term_data':
        $termId = (int)($input['term_id'] ?? 0);
        if ($termId <= 0) {
            jsonResponse(['success' => false, 'message' => 'กรุณาระบุภาคเรียนที่ต้องการล้างข้อมูล'], 400);
        }

        try {
            $result = resetAcademicTermData($pdo, $termId);
            jsonResponse([
                'success' => true,
                'message' => $result['is_active_term']
                    ? 'ล้างข้อมูลภาคเรียนที่ใช้งานอยู่เรียบร้อย'
                    : 'ล้างข้อมูลภาคเรียนที่เลือกเรียบร้อย',
                'result' => $result,
                'terms' => getAcademicTerms($pdo),
                'active_term' => getActiveAcademicTerm($pdo),
            ]);
        } catch (Throwable $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
        }
        break;

    case 'reset_all':
        try {
            $active = getActiveAcademicTerm($pdo);
            $result = resetAcademicTermData($pdo, (int)$active['id']);
            jsonResponse([
                'success' => true,
                'message' => 'ล้างข้อมูลภาคเรียนปัจจุบันเรียบร้อย',
                'result' => $result,
                'terms' => getAcademicTerms($pdo),
                'active_term' => getActiveAcademicTerm($pdo),
            ]);
        } catch (Throwable $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
        }
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
}

