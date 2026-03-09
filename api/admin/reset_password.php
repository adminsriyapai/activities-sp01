<?php
/**
 * API: Admin — เปลี่ยนรหัสผ่าน
 * POST /api/admin/reset_password.php
 * Body: { current_password, new_password, confirm_password }
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

requireCsrf();

$input = json_decode(file_get_contents('php://input'), true) ?? [];

$currentPassword = $input['current_password'] ?? '';
$newPassword = $input['new_password'] ?? '';
$confirmPassword = $input['confirm_password'] ?? '';

// --- Validation ---
if (empty($newPassword) || empty($confirmPassword)) {
    jsonResponse(['success' => false, 'message' => 'กรุณากรอกข้อมูลให้ครบ'], 400);
}

if ($newPassword !== $confirmPassword) {
    jsonResponse(['success' => false, 'message' => 'รหัสผ่านใหม่ไม่ตรงกัน'], 400);
}

if (mb_strlen($newPassword) < 4) {
    jsonResponse(['success' => false, 'message' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 4 ตัวอักษร'], 400);
}

$pdo = getDB();

// ดึง hash ปัจจุบัน
$username = $_SESSION['admin_username'] ?? 'admin';
$stmt = $pdo->prepare("SELECT id FROM admins WHERE username = ?");
$stmt->execute([$username]);
$admin = $stmt->fetch();

if (!$admin) {
    jsonResponse(['success' => false, 'message' => 'ไม่พบบัญชี admin'], 404);
}

// อัปเดตรหัสผ่านใหม่
$newHash = password_hash($newPassword, PASSWORD_BCRYPT);
$stmt = $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?");
$stmt->execute([$newHash, $admin['id']]);

jsonResponse(['success' => true, 'message' => 'เปลี่ยนรหัสผ่านสำเร็จ']);
