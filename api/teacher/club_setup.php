<?php
/**
 * API: Teacher club self-service
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/seat_authority.php';

startSession();
requireTeacher();

$pdo = getDB();
ensureCoreSchema($pdo);
ensureConfigTable($pdo);
ensureTeacherSchemaUpdated($pdo);
ensureClubsTable($pdo);
ensurePlacesTable($pdo);
ensureClubOwnershipSchema($pdo);
ensureClubPlaceAssignmentsTable($pdo);

$user = getCurrentUser() ?? [];
$teacherId = (int)($user['id'] ?? 0);
if ($teacherId <= 0) {
    jsonResponse(['success' => false, 'message' => 'Unauthorized'], 401);
}

function normalizeLevels($levels): string
{
    $normalizeToken = static function ($token): ?string {
        $raw = trim((string)$token);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(?:ม\.?|m\.?)([1-6])$/ui', $raw, $m) === 1) {
            return 'ม.' . $m[1];
        }
        if (preg_match('/^([1-6])$/', $raw, $m) === 1) {
            return 'ม.' . $m[1];
        }
        return null;
    };

    if (is_array($levels)) {
        $parts = $levels;
    } else {
        $raw = trim((string)$levels);
        $lowerRaw = strtolower($raw);
        if ($raw === '' || in_array($lowerRaw, ['all', 'ทุกระดับ', 'ทุกระดับชั้น', 'ทุกชั้น'], true)) {
            return 'all';
        }
        $parts = preg_split('/[|,\/]+/u', $raw) ?: [];
    }

    $parsed = [];
    foreach ($parts as $part) {
        $normalized = $normalizeToken($part);
        if ($normalized !== null) {
            $parsed[] = $normalized;
        }
    }
    $parsed = array_values(array_unique($parsed));
    if (empty($parsed)) {
        return 'all';
    }

    $lowerGroup = ['ม.1', 'ม.2', 'ม.3'];
    $upperGroup = ['ม.4', 'ม.5', 'ม.6'];

    if (count(array_diff($parsed, $lowerGroup)) === 0) {
        return implode(',', $lowerGroup);
    }
    if (count(array_diff($parsed, $upperGroup)) === 0) {
        return implode(',', $upperGroup);
    }

    return 'all';
}

function normalizeTeacherIds($ids): array
{
    if (!is_array($ids)) {
        return [];
    }
    return array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
}

function resolveRequestedPlaceIds(PDO $pdo, array $input): array
{
    $placeIds = normalizeClubPlaceIds($input['place_ids'] ?? []);
    if (!empty($placeIds)) {
        return $placeIds;
    }

    $placeId = (int)($input['place_id'] ?? 0);
    $placeName = trim((string)($input['place'] ?? ''));
    if ($placeId > 0 || $placeName !== '') {
        $resolved = resolveClubPlace($pdo, $placeId, $placeName);
        $resolvedId = (int)($resolved['place_id'] ?? 0);
        if ($resolvedId > 0) {
            return [$resolvedId];
        }
    }
    return [];
}

function ensureAdvisorManageWindowOpen(PDO $pdo): void
{
    $rawConfig = getSystemConfig($pdo);
    $tableConfig = getTableConfig($rawConfig);
    if (!(bool)($tableConfig['isOpen'] ?? false)) {
        throw new Exception('Registration is closed. Advisor management is disabled.');
    }
}

function resyncSeatAuthorityBestEffort(PDO $pdo): void
{
    try {
        seatAuthorityResyncFromDatabase($pdo);
    } catch (Throwable $e) {
        // Redis sync is best-effort; primary DB transaction already committed.
    }
}

function getTeacherClubAccess(PDO $pdo, int $teacherId, bool $forUpdate = false): array
{
    $sql = "SELECT t.club_id, c.created_by_teacher_id
            FROM teachers t
            LEFT JOIN clubs c ON c.id = t.club_id
            WHERE t.id = ?
            LIMIT 1";
    if ($forUpdate) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$teacherId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $clubId = (int)($row['club_id'] ?? 0);
    $creatorTeacherId = (int)($row['created_by_teacher_id'] ?? 0);

    return [
        'club_id' => $clubId,
        'created_by_teacher_id' => $creatorTeacherId,
        'is_creator' => $clubId > 0 && $creatorTeacherId === $teacherId,
        'can_manage_club' => $clubId > 0,
    ];
}

function determineNextClubCreatorId(int $currentCreatorId, int $actingTeacherId, array $teacherIds): ?int
{
    $teacherIds = normalizeTeacherIds($teacherIds);
    if (empty($teacherIds)) {
        return null;
    }

    if ($currentCreatorId > 0 && in_array($currentCreatorId, $teacherIds, true)) {
        return $currentCreatorId;
    }

    if ($actingTeacherId > 0 && in_array($actingTeacherId, $teacherIds, true)) {
        return $actingTeacherId;
    }

    return (int)$teacherIds[0];
}

function updateClubCreatorTeacherId(PDO $pdo, int $clubId, ?int $teacherId): void
{
    if ($clubId <= 0) {
        return;
    }

    $stmt = $pdo->prepare("UPDATE clubs SET created_by_teacher_id = ? WHERE id = ?");
    $stmt->execute([$teacherId, $clubId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare("SELECT id, tc_id, name, club_id FROM teachers WHERE id = ? LIMIT 1");
    $stmt->execute([$teacherId]);
    $teacher = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$teacher) {
        jsonResponse(['success' => false, 'message' => 'ไม่พบข้อมูลครู'], 404);
    }

    $club = null;
    $advisorTeachers = [];
    $isCreator = false;
    $clubPlaceRows = [];

    $clubId = (int)($teacher['club_id'] ?? 0);
    if ($clubId > 0) {
        $stmt = $pdo->prepare("SELECT c.*, p.place_name FROM clubs c LEFT JOIN club_places p ON p.id = c.place_id WHERE c.id = ? LIMIT 1");
        $stmt->execute([$clubId]);
        $club = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $clubPlaceRows = getClubAssignedPlaceRows($pdo, $clubId);

        if ($club) {
            $isCreator = (int)($club['created_by_teacher_id'] ?? 0) === $teacherId;
            if (empty($club['place']) && !empty($club['place_name'])) {
                $club['place'] = $club['place_name'];
            }
            if (!empty($clubPlaceRows)) {
                $clubPlaceIds = array_values(array_map(static fn($row) => (int)($row['id'] ?? 0), $clubPlaceRows));
                $clubPlaceNames = array_values(array_map(static fn($row) => (string)($row['place_name'] ?? ''), $clubPlaceRows));
                $club['place_ids'] = $clubPlaceIds;
                $club['place_names'] = $clubPlaceNames;
                $club['place'] = buildClubPlaceDisplay($clubPlaceNames);
                $club['place_id'] = $clubPlaceIds[0] ?? (isset($club['place_id']) ? (int)$club['place_id'] : null);
            } else {
                $club['place_ids'] = [];
                $club['place_names'] = [];
            }
            $club['max_seats'] = (int)($club['max_seats'] ?? 0);
            $club['place_id'] = isset($club['place_id']) ? (int)$club['place_id'] : null;
        }

        $stmt = $pdo->prepare("SELECT id, tc_id, name, club_id FROM teachers WHERE club_id = ? ORDER BY id ASC");
        $stmt->execute([$clubId]);
        $advisorTeachers = $stmt->fetchAll();
    }

    $stmt = $pdo->prepare("
        SELECT p.id, p.place_name, p.is_active,
               CASE WHEN a.club_id IS NULL OR a.club_id = ? THEN 1 ELSE 0 END AS is_available,
               COALESCE(a.club_id, 0) AS assigned_club_id
        FROM club_places p
        LEFT JOIN club_place_assignments a ON a.place_id = p.id
        WHERE p.is_active = 1 OR a.club_id = ?
        ORDER BY p.is_active DESC, p.place_name ASC
    ");
    $stmt->execute([$clubId, $clubId]);
    $places = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $places = array_map(static fn($row) => [
        'id' => (int)($row['id'] ?? 0),
        'place_name' => (string)($row['place_name'] ?? ''),
        'is_active' => (int)($row['is_active'] ?? 0) === 1 ? 1 : 0,
        'is_available' => (int)($row['is_available'] ?? 0) === 1 ? 1 : 0,
        'assigned_club_id' => (int)($row['assigned_club_id'] ?? 0),
    ], $places);

    $teacherCountForLimit = $clubId > 0
        ? max(1, count($advisorTeachers))
        : 1;
    $maxPlaceLimit = getClubPlaceLimitByTeacherCount($teacherCountForLimit);

    $canManageClub = $clubId > 0;

    if ($clubId > 0 && $canManageClub) {
        $stmt = $pdo->prepare("SELECT id, tc_id, name FROM teachers WHERE id != ? AND club_id = 0 ORDER BY name ASC");
        $stmt->execute([$teacherId]);
    } elseif ($clubId <= 0) {
        $stmt = $pdo->prepare("SELECT id, tc_id, name FROM teachers WHERE id != ? AND club_id = 0 ORDER BY name ASC");
        $stmt->execute([$teacherId]);
    } else {
        $stmt = $pdo->prepare("SELECT id, tc_id, name FROM teachers WHERE 1 = 0");
        $stmt->execute();
    }
    $availableTeachers = $stmt->fetchAll();

    jsonResponse([
        'success' => true,
        'teacher' => [
            'id' => (int)$teacher['id'],
            'tc_id' => (string)($teacher['tc_id'] ?? ''),
            'name' => (string)($teacher['name'] ?? ''),
            'club_id' => (int)($teacher['club_id'] ?? 0),
        ],
        'club' => $club,
        'is_creator' => $isCreator,
        'can_manage_club' => $canManageClub,
        'advisor_teachers' => $advisorTeachers,
        'available_teachers' => $availableTeachers,
        'places' => $places,
        'max_place_limit' => $maxPlaceLimit,
        'seats_per_teacher' => (int)CLUB_SEATS_PER_TEACHER,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

requireCsrf();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = strtolower(trim((string)($input['action'] ?? '')));

if ($action === 'create') {
    $name = trim((string)($input['name'] ?? ''));
    $description = trim((string)($input['description'] ?? ''));
    $levels = normalizeLevels($input['level_required'] ?? 'all');
    $coTeacherIds = normalizeTeacherIds($input['co_teacher_ids'] ?? []);

    if ($name === '') {
        jsonResponse(['success' => false, 'message' => 'กรุณาระบุชื่อชุมนุม'], 400);
    }

    // Creator cannot add self in co-teachers.
    $coTeacherIds = array_values(array_filter($coTeacherIds, static fn($id) => $id !== $teacherId));

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT id, name, club_id FROM teachers WHERE id = ? FOR UPDATE");
        $stmt->execute([$teacherId]);
        $creator = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$creator) {
            throw new Exception('ไม่พบข้อมูลครู');
        }
        if ((int)$creator['club_id'] > 0) {
            throw new Exception('ครูมีชุมนุมอยู่แล้ว ไม่สามารถสร้างเพิ่มได้');
        }

        if (!empty($coTeacherIds)) {
            $placeholders = implode(',', array_fill(0, count($coTeacherIds), '?'));
            $stmt = $pdo->prepare("SELECT id, club_id FROM teachers WHERE id IN ($placeholders) FOR UPDATE");
            $stmt->execute($coTeacherIds);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (count($rows) !== count($coTeacherIds)) {
                throw new Exception('พบครูที่เลือกไม่ครบในระบบ');
            }

            foreach ($rows as $row) {
                if ((int)($row['club_id'] ?? 0) > 0) {
                    throw new Exception('มีครูที่เลือกบางท่านมีชุมนุมแล้ว');
                }
            }
        }

        $selectedPlaceIds = resolveRequestedPlaceIds($pdo, $input);
        if (empty($selectedPlaceIds)) {
            throw new Exception('กรุณาเลือกห้องเรียนอย่างน้อย 1 ห้อง');
        }

        $teacherCount = 1 + count($coTeacherIds);
        $maxPlaceLimit = getClubPlaceLimitByTeacherCount($teacherCount);
        if (count($selectedPlaceIds) > $maxPlaceLimit) {
            throw new Exception('จำนวนห้องเรียนเกินสิทธิ์ตามจำนวนครู (สูงสุด ' . $maxPlaceLimit . ' ห้อง)');
        }

        $stmt = $pdo->prepare("INSERT INTO clubs (name, description, teacher_name, place, place_id, max_seats, level_required, is_active, created_by_teacher_id) VALUES (?, ?, '', '', NULL, 0, ?, 1, ?)");
        $stmt->execute([
            $name,
            $description,
            $levels,
            $teacherId,
        ]);

        $clubId = (int)$pdo->lastInsertId();
        $assignIds = array_merge([$teacherId], $coTeacherIds);
        syncClubMembersByTeacherIds($pdo, $clubId, $assignIds);
        syncClubPlaceAssignments($pdo, $clubId, $selectedPlaceIds);

        bumpBookingVersion($pdo);
        $pdo->commit();
        resyncSeatAuthorityBestEffort($pdo);

        $_SESSION['teacher_club_id'] = $clubId;

        jsonResponse([
            'success' => true,
            'message' => 'สร้างชุมนุมเรียบร้อย',
            'club_id' => $clubId,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
}
if ($action === 'update_club') {
    $name = trim((string)($input['name'] ?? ''));
    $description = trim((string)($input['description'] ?? ''));
    $levels = normalizeLevels($input['level_required'] ?? 'all');

    if ($name === '') {
        jsonResponse(['success' => false, 'message' => 'กรุณาระบุชื่อชุมนุม'], 400);
    }

    try {
        $pdo->beginTransaction();

        $clubAccess = getTeacherClubAccess($pdo, $teacherId, true);
        $clubId = (int)($clubAccess['club_id'] ?? 0);

        if ($clubId <= 0 || empty($clubAccess['can_manage_club'])) {
            throw new Exception('ไม่มีสิทธิ์แก้ไขข้อมูลชุมนุม');
        }

        $selectedPlaceIds = resolveRequestedPlaceIds($pdo, $input);
        if (empty($selectedPlaceIds)) {
            $selectedPlaceIds = getClubAssignedPlaceIds($pdo, $clubId);
        }
        if (empty($selectedPlaceIds)) {
            throw new Exception('กรุณาเลือกห้องเรียนอย่างน้อย 1 ห้อง');
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM teachers WHERE club_id = ?");
        $stmt->execute([$clubId]);
        $teacherCount = (int)$stmt->fetchColumn();
        $maxPlaceLimit = getClubPlaceLimitByTeacherCount($teacherCount);
        if (count($selectedPlaceIds) > $maxPlaceLimit) {
            throw new Exception('จำนวนห้องเรียนเกินสิทธิ์ตามจำนวนครู (สูงสุด ' . $maxPlaceLimit . ' ห้อง)');
        }

        $stmt = $pdo->prepare("UPDATE clubs SET name = ?, description = ?, level_required = ? WHERE id = ?");
        $stmt->execute([$name, $description, $levels, $clubId]);
        syncClubPlaceAssignments($pdo, $clubId, $selectedPlaceIds);

        bumpBookingVersion($pdo);
        $pdo->commit();
        resyncSeatAuthorityBestEffort($pdo);

        jsonResponse(['success' => true, 'message' => 'บันทึกข้อมูลชุมนุมเรียบร้อย']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
}
if ($action === 'add_advisors') {
    $addTeacherIds = normalizeTeacherIds($input['teacher_ids'] ?? []);
    if (empty($addTeacherIds)) {
        jsonResponse(['success' => false, 'message' => 'กรุณาเลือกครูที่จะเพิ่ม'], 400);
    }

    try {
        // Validate registration window before opening DB transaction
        // to avoid implicit commit from lazy config-table creation.
        ensureAdvisorManageWindowOpen($pdo);
        $pdo->beginTransaction();

        $clubAccess = getTeacherClubAccess($pdo, $teacherId, true);
        $clubId = (int)($clubAccess['club_id'] ?? 0);
        $currentCreatorId = (int)($clubAccess['created_by_teacher_id'] ?? 0);
        if ($clubId <= 0 || empty($clubAccess['can_manage_club'])) {
            throw new Exception('ไม่มีสิทธิ์เพิ่มครูที่ปรึกษา');
        }
        $addTeacherIds = array_values(array_filter($addTeacherIds, static fn($id) => $id !== $teacherId));
        if (empty($addTeacherIds)) {
            throw new Exception('กรุณาเลือกครูที่จะเพิ่ม');
        }

        $placeholders = implode(',', array_fill(0, count($addTeacherIds), '?'));
        $stmt = $pdo->prepare("SELECT id, club_id FROM teachers WHERE id IN ($placeholders) FOR UPDATE");
        $stmt->execute($addTeacherIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($rows) !== count($addTeacherIds)) {
            throw new Exception('พบครูที่เลือกไม่ครบในระบบ');
        }

        foreach ($rows as $row) {
            $rowClubId = (int)($row['club_id'] ?? 0);
            if ($rowClubId !== 0 && $rowClubId !== $clubId) {
                throw new Exception('มีครูที่เลือกบางท่านมีชุมนุมแล้ว');
            }
        }

        $stmt = $pdo->prepare("SELECT id FROM teachers WHERE club_id = ? ORDER BY id ASC");
        $stmt->execute([$clubId]);
        $currentIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $newIds = array_values(array_unique(array_merge($currentIds, $addTeacherIds)));

        syncClubMembersByTeacherIds($pdo, $clubId, $newIds);
        $nextCreatorId = determineNextClubCreatorId($currentCreatorId, $teacherId, $newIds);
        updateClubCreatorTeacherId($pdo, $clubId, $nextCreatorId);
        bumpBookingVersion($pdo);

        $pdo->commit();
        resyncSeatAuthorityBestEffort($pdo);
        jsonResponse(['success' => true, 'message' => 'เพิ่มครูที่ปรึกษาเรียบร้อย']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

if ($action === 'remove_advisors') {
    $removeTeacherIds = normalizeTeacherIds($input['teacher_ids'] ?? []);
    if (empty($removeTeacherIds)) {
        jsonResponse(['success' => false, 'message' => 'กรุณาเลือกครูที่จะลบ'], 400);
    }

    try {
        // Validate registration window before opening DB transaction
        // to avoid implicit commit from lazy config-table creation.
        ensureAdvisorManageWindowOpen($pdo);
        $pdo->beginTransaction();

        $clubAccess = getTeacherClubAccess($pdo, $teacherId, true);
        $clubId = (int)($clubAccess['club_id'] ?? 0);
        $currentCreatorId = (int)($clubAccess['created_by_teacher_id'] ?? 0);
        if ($clubId <= 0 || empty($clubAccess['can_manage_club'])) {
            throw new Exception('ไม่มีสิทธิ์ลบครูที่ปรึกษา');
        }
        $removeTeacherIds = array_values(array_filter($removeTeacherIds, static fn($id) => $id !== $teacherId));
        if (empty($removeTeacherIds)) {
            throw new Exception('ไม่สามารถลบตัวเองออกจากชุมนุมผ่านหน้าจอนี้ได้');
        }

        $stmt = $pdo->prepare("SELECT id FROM teachers WHERE club_id = ? FOR UPDATE");
        $stmt->execute([$clubId]);
        $currentTeacherIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (!in_array($teacherId, $currentTeacherIds, true)) {
            $currentTeacherIds[] = $teacherId;
        }

        $removeSet = array_fill_keys($removeTeacherIds, true);
        $nextTeacherIds = [];
        foreach ($currentTeacherIds as $id) {
            if (!isset($removeSet[$id])) {
                $nextTeacherIds[] = $id;
            }
        }
        $nextTeacherIds = array_values(array_unique(array_filter($nextTeacherIds, static fn($id) => $id > 0)));
        if (!in_array($teacherId, $nextTeacherIds, true)) {
            $nextTeacherIds[] = $teacherId;
        }

        syncClubMembersByTeacherIds($pdo, $clubId, $nextTeacherIds);
        $nextCreatorId = determineNextClubCreatorId($currentCreatorId, $teacherId, $nextTeacherIds);
        updateClubCreatorTeacherId($pdo, $clubId, $nextCreatorId);

        $maxPlaceLimit = getClubPlaceLimitByTeacherCount(count($nextTeacherIds));
        $currentPlaceIds = getClubAssignedPlaceIds($pdo, $clubId);
        if (!empty($currentPlaceIds) && count($currentPlaceIds) > $maxPlaceLimit) {
            $trimmedPlaceIds = array_slice($currentPlaceIds, 0, $maxPlaceLimit);
            syncClubPlaceAssignments($pdo, $clubId, $trimmedPlaceIds);
        }
        bumpBookingVersion($pdo);

        $pdo->commit();
        resyncSeatAuthorityBestEffort($pdo);
        jsonResponse(['success' => true, 'message' => 'ลบครูที่ปรึกษาเรียบร้อย']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);



