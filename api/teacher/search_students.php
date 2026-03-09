<?php
/**
 * API: Search available students for teacher club member add
 * GET /api/teacher/search_students.php?club_id=1&q=keyword&limit=80
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireTeacher();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$user = getCurrentUser();
$teacherClubId = (int)($user['club_id'] ?? 0);
$clubId = (int)($_GET['club_id'] ?? $teacherClubId);
$query = trim((string)($_GET['q'] ?? ''));
$queryNoSpace = preg_replace('/\s+/u', '', $query) ?? '';
$limit = (int)($_GET['limit'] ?? 80);
$limit = max(20, min(120, $limit));

if ($teacherClubId <= 0) {
    jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมของครูในระบบ'], 400);
}
if ($clubId !== $teacherClubId) {
    jsonResponse(['success' => false, 'message' => 'คุณไม่สามารถจัดการชุมนุมอื่นได้'], 403);
}

$pdo = getDB();
ensureStudentSchemaUpdated($pdo);
$numberedStatuses = getStudentNumberedStatuses();

try {
    $sql = "
        SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number
        FROM students s
        LEFT JOIN bookings b ON b.student_id = s.student_id
        WHERE b.student_id IS NULL
    ";
    $params = [];

    if (!empty($numberedStatuses)) {
        $ph = implode(',', array_fill(0, count($numberedStatuses), '?'));
        $sql .= " AND s.status IN ({$ph}) ";
        $params = array_merge($params, $numberedStatuses);
    }

    if ($query !== '') {
        $matchedLevelRoom = false;
        if (preg_match('/^(?:ม\.?|m\.?)?([1-6])\/(\d{1,2})$/ui', $queryNoSpace, $matches)) {
            $searchLevel = 'ม.' . $matches[1];
            $searchRoom = (int)$matches[2];
            $sql .= " AND s.level = ? AND s.room = ? ";
            $params[] = $searchLevel;
            $params[] = $searchRoom;
            $matchedLevelRoom = true;
        }

        if (!$matchedLevelRoom) {
            $like = '%' . $query . '%';
            $sql .= "
                AND (
                    s.student_id LIKE ?
                    OR s.prefix LIKE ?
                    OR s.name LIKE ?
                    OR s.level LIKE ?
                    OR CAST(s.room AS CHAR) LIKE ?
                    OR CAST(s.number AS CHAR) LIKE ?
                    OR CONCAT_WS(
                        ' ',
                        s.student_id,
                        s.prefix,
                        s.name,
                        s.level,
                        s.room,
                        s.number,
                        CONCAT(s.level, '/', s.room, '/', s.number),
                        CONCAT('ห้อง', s.room),
                        CONCAT('เลขที่', s.number)
                    ) LIKE ?
                )
            ";
            $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like]);
        }
    }

    $sql .= "
        ORDER BY FIELD(s.level, 'ม.1','ม.2','ม.3','ม.4','ม.5','ม.6'), s.room ASC, s.number ASC, s.student_id ASC
        LIMIT {$limit}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    jsonResponse([
        'success' => true,
        'query' => $query,
        'count' => count($students),
        'students' => $students,
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
}
