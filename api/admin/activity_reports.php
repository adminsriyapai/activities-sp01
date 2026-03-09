<?php
/**
 * API: Admin - Club Activity Report (latest submission)
 * GET /api/admin/activity_reports.php?club_id=1&start_date=2026-02-01&end_date=2026-02-17
 */

declare(strict_types = 1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

startSession();
requireAdmin();

$pdo = getDB();
ensureAttendanceSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Method Not Allowed'], 405);
}

$clubId = (int)($_GET['club_id'] ?? 0);
$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate = trim((string)($_GET['end_date'] ?? ''));

if ($clubId <= 0) {
    jsonResponse(['success' => false, 'message' => 'กรุณาระบุชุมนุม'], 400);
}

if ($endDate === '') {
    $endDate = date('Y-m-d');
}
if ($startDate === '') {
    $startDate = date('Y-m-01', strtotime($endDate));
}

$start = DateTime::createFromFormat('Y-m-d', $startDate);
$end = DateTime::createFromFormat('Y-m-d', $endDate);
if (!$start || $start->format('Y-m-d') !== $startDate || !$end || $end->format('Y-m-d') !== $endDate) {
    jsonResponse(['success' => false, 'message' => 'รูปแบบวันที่ไม่ถูกต้อง (Y-m-d)'], 400);
}
if ($startDate > $endDate) {
    jsonResponse(['success' => false, 'message' => 'start_date ต้องไม่มากกว่า end_date'], 400);
}

try {
    $clubStmt = $pdo->prepare("SELECT id, name FROM clubs WHERE id = ? LIMIT 1");
    $clubStmt->execute([$clubId]);
    $club = $clubStmt->fetch(PDO::FETCH_ASSOC);
    if (!$club) {
        jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมที่ระบุ'], 404);
    }

    $stmt = $pdo->prepare("
        SELECT r.id, r.activity_date, r.notes, r.image1_path, r.image2_path, r.created_at
        FROM club_reports r
        WHERE r.club_id = ?
        ORDER BY r.id DESC
        LIMIT 1
    ");
    $stmt->execute([$clubId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $reports = [];
    foreach ($rows as $row) {
        $reports[] = [
            'id' => (int)($row['id'] ?? 0),
            'activity_date' => (string)($row['activity_date'] ?? ''),
            'notes' => (string)($row['notes'] ?? ''),
            'image1_path' => (string)($row['image1_path'] ?? ''),
            'image2_path' => (string)($row['image2_path'] ?? ''),
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
    }

    jsonResponse([
        'success' => true,
        'club' => [
            'id' => (int)$club['id'],
            'name' => (string)$club['name'],
        ],
        'range' => [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days' => (int)$start->diff($end)->format('%a') + 1,
        ],
        'report_count' => count($reports),
        'report_submitted' => count($reports) > 0 ? 1 : 0,
        'reports' => $reports,
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
