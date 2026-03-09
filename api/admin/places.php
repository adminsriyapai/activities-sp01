<?php
/**
 * API: Admin - Manage place master (CRUD)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();

$pdo = getDB();
ensureClubsTable($pdo);
ensurePlacesTable($pdo);
ensureClubOwnershipSchema($pdo);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

if ($method === 'GET') {
    $stmt = $pdo->query("
        SELECT p.id, p.place_name, p.is_active, p.created_at,
               (SELECT COUNT(*) FROM clubs c WHERE c.place_id = p.id) AS clubs_count
        FROM club_places p
        ORDER BY p.is_active DESC, p.place_name ASC
    ");

    jsonResponse([
        'success' => true,
        'places' => $stmt->fetchAll(),
    ]);
}

requireCsrf();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = strtolower(trim((string)($input['action'] ?? '')));

try {
    if ($action === 'create') {
        $name = trim((string)($input['place_name'] ?? ''));
        if ($name === '') {
            jsonResponse(['success' => false, 'message' => 'กรุณาระบุชื่อสถานที่'], 400);
        }

        $stmt = $pdo->prepare("INSERT INTO club_places (place_name, is_active) VALUES (?, 1)");
        $stmt->execute([$name]);

        jsonResponse(['success' => true, 'message' => 'เพิ่มสถานที่เรียบร้อย']);
    }

    if ($action === 'update') {
        $id = (int)($input['id'] ?? 0);
        $name = trim((string)($input['place_name'] ?? ''));
        $isActive = (int)($input['is_active'] ?? 1) === 1 ? 1 : 0;

        if ($id <= 0 || $name === '') {
            jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ถูกต้อง'], 400);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("UPDATE club_places SET place_name = ?, is_active = ? WHERE id = ?");
        $stmt->execute([$name, $isActive, $id]);

        // Keep legacy text column synchronized.
        $stmt = $pdo->prepare("UPDATE clubs SET place = ? WHERE place_id = ?");
        $stmt->execute([$name, $id]);

        $pdo->commit();
        jsonResponse(['success' => true, 'message' => 'บันทึกการแก้ไขเรียบร้อย']);
    }

    if ($action === 'delete') {
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ถูกต้อง'], 400);
        }

        $pdo->beginTransaction();

        // Detach place_id but keep place text in clubs.
        $stmt = $pdo->prepare("UPDATE clubs SET place_id = NULL WHERE place_id = ?");
        $stmt->execute([$id]);

        $stmt = $pdo->prepare("DELETE FROM club_places WHERE id = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() <= 0) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => 'ไม่พบสถานที่ที่ต้องการลบ'], 404);
        }

        $pdo->commit();
        jsonResponse(['success' => true, 'message' => 'ลบสถานที่เรียบร้อย']);
    }

    jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string)$e->getCode() === '23000') {
        jsonResponse(['success' => false, 'message' => 'ชื่อสถานที่ซ้ำในระบบ'], 400);
    }
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
}
