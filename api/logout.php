<?php
/**
 * API: ออกจากระบบ (Logout)
 * POST /api/logout.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

startSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

logout();
jsonResponse(['success' => true, 'message' => 'ออกจากระบบสำเร็จ']);
