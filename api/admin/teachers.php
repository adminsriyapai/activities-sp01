<?php
/**
 * API: Admin — ดึงรายชื่อครูทั้งหมด (พร้อมชุมนุมที่สังกัด)
 * GET /api/admin/teachers.php
 * POST /api/admin/teachers.php — Create / Update / Delete
 */

declare(strict_types = 1)
;

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();

$pdo = getDB();

// Ensure schema
ensureCoreSchema($pdo);
ensureTeacherSchemaUpdated($pdo);
ensureClubsTable($pdo);

// --- GET: Fetch all teachers ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        // Check which columns exist for safe SELECT
        $cols = $pdo->query("SHOW COLUMNS FROM teachers")->fetchAll(PDO::FETCH_COLUMN);
        $hasTcId = in_array('tc_id', $cols);
        $hasTcCitizenId = in_array('tc_citizen_id', $cols);

        $selectCols = "t.id";
        if ($hasTcId) $selectCols .= ", t.tc_id";
        if ($hasTcCitizenId) $selectCols .= ", t.tc_citizen_id";
        $selectCols .= ", t.name, t.username, t.club_id, c.name as club_name, t.created_at";

        $sql = "
            SELECT {$selectCols}
            FROM teachers t
            LEFT JOIN clubs c ON t.club_id = c.id
            ORDER BY t.id ASC
        ";

        $stmt = $pdo->query($sql);
        $teachers = $stmt->fetchAll();

        // Ensure tc_id and tc_citizen_id keys always exist in response
        foreach ($teachers as &$t) {
            if (!isset($t['tc_id'])) $t['tc_id'] = $t['username'] ?? '';
            if (!isset($t['tc_citizen_id'])) $t['tc_citizen_id'] = '';
        }

        jsonResponse([
            'success' => true,
            'teachers' => $teachers
        ]);
    }
    catch (Throwable $e) {
        jsonResponse([
            'success' => false,
            'message' => 'API Error: ' . $e->getMessage()
        ], 500);
    }
}

// --- POST: Create / Update / Delete ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $input['action'] ?? '';

    try {
        if ($action === 'create') {
            $tcId = trim($input['tc_id'] ?? '');
            $tcCitizenId = trim($input['tc_citizen_id'] ?? '');
            $name = trim($input['name'] ?? '');
            $clubId = (int)($input['club_id'] ?? 0);

            if (empty($tcId) || empty($tcCitizenId) || empty($name)) {
                throw new Exception('กรุณาระบุรหัสประจำตัวครู, เลขประชาชน และชื่อครู');
            }

            // Verify Club Exists (only if club_id provided)
            if ($clubId > 0) {
                $stmt = $pdo->prepare("SELECT id FROM clubs WHERE id = ?");
                $stmt->execute([$clubId]);
                if (!$stmt->fetch()) throw new Exception('ไม่พบข้อมูลชุมนุมที่ระบุ');
            }

            // Check if tc_id exists
            $stmt = $pdo->prepare("SELECT id FROM teachers WHERE tc_id = ?");
            $stmt->execute([$tcId]);
            if ($stmt->fetch()) {
                throw new Exception('รหัสประจำตัวครูนี้มีอยู่ในระบบแล้ว');
            }

            // username = tc_id, password = tc_citizen_id (hashed)
            $username = $tcId;
            $passwordHash = password_hash($tcCitizenId, PASSWORD_DEFAULT);

            // Check if username already exists
            $stmt = $pdo->prepare("SELECT id FROM teachers WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                throw new Exception('Username (รหัสประจำตัว) นี้มีผู้ใช้งานแล้ว');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO teachers (tc_id, tc_citizen_id, name, username, password_hash, club_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$tcId, $tcCitizenId, $name, $username, $passwordHash, $clubId]);

            if ($clubId > 0) {
                syncClubTeacherNames($pdo, $clubId);
            }
            bumpBookingVersion($pdo);

            $pdo->commit();

            jsonResponse(['success' => true, 'message' => 'เพิ่มครูสำเร็จ']);
        }
        elseif ($action === 'update') {
            $id = (int)($input['id'] ?? 0);
            $tcId = trim($input['tc_id'] ?? '');
            $tcCitizenId = trim($input['tc_citizen_id'] ?? '');
            $name = trim($input['name'] ?? '');
            $clubId = (int)($input['club_id'] ?? 0);

            if ($id <= 0 || empty($tcId) || empty($tcCitizenId) || empty($name)) {
                throw new Exception('ข้อมูลไม่ครบถ้วน');
            }

            if ($clubId > 0) {
                $stmt = $pdo->prepare("SELECT id FROM clubs WHERE id = ?");
                $stmt->execute([$clubId]);
                if (!$stmt->fetch()) {
                    throw new Exception('Club not found');
                }
            }

            // Get old info
            $stmt = $pdo->prepare("SELECT club_id, tc_id, username FROM teachers WHERE id = ?");
            $stmt->execute([$id]);
            $old = $stmt->fetch();
            if (!$old) {
                throw new Exception('ไม่พบข้อมูลครู');
            }
            $oldClubId = (int)$old['club_id'];

            // Check duplicate tc_id if changed
            if ($tcId !== ($old['tc_id'] ?? '')) {
                $stmt = $pdo->prepare("SELECT id FROM teachers WHERE tc_id = ? AND id != ?");
                $stmt->execute([$tcId, $id]);
                if ($stmt->fetch()) {
                    throw new Exception('รหัสประจำตัวครูนี้มีอยู่ในระบบแล้ว');
                }
            }

            $pdo->beginTransaction();

            // username = tc_id, password = tc_citizen_id (hashed)
            $username = $tcId;
            $passwordHash = password_hash($tcCitizenId, PASSWORD_DEFAULT);

            $sql = "UPDATE teachers SET tc_id = ?, tc_citizen_id = ?, name = ?, username = ?, password_hash = ?, club_id = ? WHERE id = ?";
            $params = [$tcId, $tcCitizenId, $name, $username, $passwordHash, $clubId, $id];
            $pdo->prepare($sql)->execute($params);

            // Sync names
            if ($clubId > 0) {
                syncClubTeacherNames($pdo, $clubId);
            }
            if ($oldClubId > 0 && $oldClubId !== $clubId) {
                syncClubTeacherNames($pdo, $oldClubId);
            }
            bumpBookingVersion($pdo);

            $pdo->commit();

            jsonResponse(['success' => true, 'message' => 'แก้ไขข้อมูลสำเร็จ']);
        }
        elseif ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('ID ไม่ถูกต้อง');
            }

            $chk = $pdo->prepare("SELECT id FROM teachers WHERE id = ?");
            $chk->execute([$id]);
            if (!$chk->fetch()) throw new Exception('ไม่พบข้อมูลครูในระบบ');

            $stmt = $pdo->prepare("SELECT club_id FROM teachers WHERE id = ?");
            $stmt->execute([$id]);
            $clubId = (int)$stmt->fetchColumn();

            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM teachers WHERE id = ?")->execute([$id]);

            if ($clubId > 0) {
                syncClubTeacherNames($pdo, $clubId);
            }
            bumpBookingVersion($pdo);

            $pdo->commit();
            jsonResponse(['success' => true, 'message' => 'ลบครูสำเร็จ']);
        }
        else {
            throw new Exception('Unknown action: ' . $action);
        }
    }
    catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
    catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Teacher API Error: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาดภายในระบบ'], 500);
    }
}
