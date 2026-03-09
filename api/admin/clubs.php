<?php
/**
 * API: Admin - clubs CRUD
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/seat_authority.php';

startSession();
requireAdmin();

$pdo = getDB();
ensureClubsTable($pdo);
ensureTableLocks($pdo);
ensurePlacesTable($pdo);
ensureClubOwnershipSchema($pdo);
ensureTeacherSchemaUpdated($pdo);

function normalizeTeacherNamesInput($teachers): array
{
    if (is_array($teachers)) {
        $parts = $teachers;
    } else {
        $parts = preg_split('/[|,]/', (string)$teachers) ?: [];
    }

    $parts = array_map(static fn($t) => trim((string)$t), $parts);
    $parts = array_values(array_unique(array_filter($parts, static fn($t) => $t !== '')));

    return $parts;
}

function normalizeLevelInput($levels): string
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

function normalizeSeatSettingInput(array $input): array
{
    $seatMode = strtolower(trim((string)($input['seat_mode'] ?? 'auto')));
    if ($seatMode !== 'manual') {
        return [
            'seat_mode' => 'auto',
            'manual_max_seats' => null,
        ];
    }

    $manualRaw = trim((string)($input['manual_max_seats'] ?? ''));
    if ($manualRaw === '') {
        throw new InvalidArgumentException('กรุณาระบุจำนวนรับสมาชิกแบบกำหนดเอง');
    }

    $manualMaxSeats = filter_var($manualRaw, FILTER_VALIDATE_INT);
    if ($manualMaxSeats === false || (int)$manualMaxSeats <= 0) {
        throw new InvalidArgumentException('จำนวนรับสมาชิกต้องเป็นจำนวนเต็มมากกว่า 0');
    }

    return [
        'seat_mode' => 'manual',
        'manual_max_seats' => (int)$manualMaxSeats,
    ];
}

function resolveAdminRequestedPlaceIds(PDO $pdo, array $input): array
{
    $placeIds = normalizeClubPlaceIds($input['place_ids'] ?? []);

    $placeId = (int)($input['place_id'] ?? 0);
    $placeName = trim((string)($input['place'] ?? ''));
    if ($placeId > 0 || $placeName !== '') {
        $resolved = resolveClubPlace($pdo, $placeId, $placeName);
        $resolvedId = (int)($resolved['place_id'] ?? 0);
        if ($resolvedId > 0) {
            $placeIds[] = $resolvedId;
        }
    }

    return normalizeClubPlaceIds($placeIds);
}

function getDashboardLevelOrder(): array
{
    return ['ม.1', 'ม.2', 'ม.3', 'ม.4', 'ม.5', 'ม.6'];
}

function parseClubLevelsForDashboard(string $rawLevels, array $levelOrder): array
{
    $raw = trim($rawLevels);
    if ($raw === '') {
        return $levelOrder;
    }

    $lower = strtolower($raw);
    if (in_array($lower, ['all', 'ทุกระดับ', 'ทุกระดับชั้น', 'ทุกชั้น'], true)) {
        return $levelOrder;
    }

    $parts = preg_split('/[,\|\/]+/u', $raw) ?: [];
    $parsed = [];
    foreach ($parts as $part) {
        $token = trim((string)$part);
        if ($token === '') {
            continue;
        }

        if (preg_match('/^(?:ม\.?|m\.?)([1-6])$/ui', $token, $m)) {
            $token = 'ม.' . $m[1];
        }

        if (in_array($token, $levelOrder, true)) {
            $parsed[] = $token;
        }
    }

    $parsed = array_values(array_unique($parsed));
    if (empty($parsed) || count($parsed) >= count($levelOrder)) {
        return $levelOrder;
    }

    return $parsed;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $redis = getSeatRedis();
    $seatReady = $redis && ensureSeatAuthorityReady($pdo, $redis);
    $bookingVersion = $seatReady
        ? seatAuthorityGetVersion($pdo, $redis)
        : getBookingVersion($pdo);

    $stmt = $pdo->query("SELECT c.*, p.place_name FROM clubs c LEFT JOIN club_places p ON p.id = c.place_id ORDER BY c.id ASC");
    $clubs = $stmt->fetchAll();

    $counts = [];
    if ($seatReady) {
        $clubIds = [];
        foreach ($clubs as $clubRow) {
            $clubIds[] = (int)($clubRow['id'] ?? 0);
        }
        $counts = seatAuthorityGetBookedCounts($redis, $clubIds);
    } else {
        $stmt = $pdo->query("SELECT table_id, COUNT(*) AS cnt FROM bookings GROUP BY table_id");
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int)$row['table_id']] = (int)$row['cnt'];
        }
    }

    foreach ($clubs as &$club) {
        $cid = (int)$club['id'];
        $memberCount = (int)($counts[$cid] ?? 0);
        $club['current_members'] = $memberCount;
        $club['student_count'] = $memberCount;
        $club['max_seats'] = (int)($club['max_seats'] ?? 0);
        $club['manual_max_seats'] = array_key_exists('manual_max_seats', $club) && $club['manual_max_seats'] !== null
            ? (int)$club['manual_max_seats']
            : null;
        $club['seat_mode'] = $club['manual_max_seats'] !== null ? 'manual' : 'auto';
        $club['teacher_count'] = count(normalizeTeacherNamesInput((string)($club['teacher_name'] ?? '')));
        $club['auto_max_seats'] = calculateClubMaxSeatsByTeacherCount((int)$club['teacher_count']);
        $clubPlaceRows = getClubAssignedPlaceRows($pdo, $cid);
        if (!empty($clubPlaceRows)) {
            $club['place_ids'] = array_values(array_map(static fn($row) => (int)($row['id'] ?? 0), $clubPlaceRows));
            $club['place_names'] = array_values(array_map(static fn($row) => (string)($row['place_name'] ?? ''), $clubPlaceRows));
            $club['place'] = buildClubPlaceDisplay($club['place_names']);
            $club['place_id'] = $club['place_ids'][0] ?? null;
        } else {
            $club['place_ids'] = [];
            $club['place_names'] = [];
        }
        if (empty($club['place']) && !empty($club['place_name'])) {
            $club['place'] = $club['place_name'];
        }
        $club['place_id'] = isset($club['place_id']) ? (int)$club['place_id'] : null;
        $club['created_by_teacher_id'] = isset($club['created_by_teacher_id']) ? (int)$club['created_by_teacher_id'] : null;
    }
    unset($club);

    $levelOrder = getDashboardLevelOrder();
    $levelAccumulator = [];
    foreach ($levelOrder as $level) {
        $levelAccumulator[$level] = [
            'open_clubs_count' => 0,
            'total_open_seats' => 0,
            'total_booked_in_open_clubs' => 0,
            'total_remaining_seats' => 0,
            'open_club_names' => [],
        ];
    }

    $activeClubsTotal = 0;
    foreach ($clubs as $club) {
        if ((int)($club['is_active'] ?? 0) !== 1) {
            continue;
        }

        $activeClubsTotal += 1;
        $allowedLevels = parseClubLevelsForDashboard((string)($club['level_required'] ?? 'all'), $levelOrder);
        $clubSeats = max(0, (int)($club['max_seats'] ?? 0));
        $clubBooked = max(0, (int)($club['current_members'] ?? 0));
        $clubRemaining = max(0, $clubSeats - $clubBooked);
        $clubName = trim((string)($club['name'] ?? '')) ?: ('ชุมนุม #' . (int)($club['id'] ?? 0));

        foreach ($allowedLevels as $level) {
            if (!isset($levelAccumulator[$level])) {
                continue;
            }
            $levelAccumulator[$level]['open_clubs_count'] += 1;
            $levelAccumulator[$level]['total_open_seats'] += $clubSeats;
            $levelAccumulator[$level]['total_booked_in_open_clubs'] += $clubBooked;
            $levelAccumulator[$level]['total_remaining_seats'] += $clubRemaining;
            $levelAccumulator[$level]['open_club_names'][] = $clubName;
        }
    }

    $studentByLevel = [];
    foreach ($levelOrder as $level) {
        $studentByLevel[$level] = [
            'students_total' => 0,
            'students_booked' => 0,
        ];
    }

    $numberedStatuses = getStudentNumberedStatuses();
    if (!empty($numberedStatuses)) {
        try {
            $statusPh = implode(',', array_fill(0, count($numberedStatuses), '?'));
            $levelPh = implode(',', array_fill(0, count($levelOrder), '?'));
            $sql = "
                SELECT
                    s.level,
                    COUNT(*) AS students_total,
                    SUM(CASE WHEN b.id IS NOT NULL THEN 1 ELSE 0 END) AS students_booked
                FROM students s
                LEFT JOIN bookings b ON b.student_id = s.student_id
                WHERE s.status IN ({$statusPh})
                  AND s.level IN ({$levelPh})
                GROUP BY s.level
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge($numberedStatuses, $levelOrder));
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                $level = (string)($row['level'] ?? '');
                if (!isset($studentByLevel[$level])) {
                    continue;
                }
                $studentByLevel[$level]['students_total'] = (int)($row['students_total'] ?? 0);
                $studentByLevel[$level]['students_booked'] = (int)($row['students_booked'] ?? 0);
            }
        } catch (Throwable $e) {
            // Keep dashboard available even if student schema is temporarily unavailable.
        }
    }

    $levelDetails = [];
    $summaryTotals = [
        'active_clubs_total' => $activeClubsTotal,
        'students_total' => 0,
        'students_booked' => 0,
        'students_unbooked' => 0,
        'levels_sufficient_now' => 0,
        'levels_insufficient_now' => 0,
        'total_shortage_now' => 0,
    ];

    foreach ($levelOrder as $level) {
        $studentsTotal = (int)($studentByLevel[$level]['students_total'] ?? 0);
        $studentsBooked = min($studentsTotal, max(0, (int)($studentByLevel[$level]['students_booked'] ?? 0)));
        $studentsUnbooked = max(0, $studentsTotal - $studentsBooked);

        $openClubsCount = (int)($levelAccumulator[$level]['open_clubs_count'] ?? 0);
        $totalOpenSeats = (int)($levelAccumulator[$level]['total_open_seats'] ?? 0);
        $totalBookedInOpenClubs = (int)($levelAccumulator[$level]['total_booked_in_open_clubs'] ?? 0);
        $totalRemainingSeats = (int)($levelAccumulator[$level]['total_remaining_seats'] ?? 0);

        $sufficientNow = $totalRemainingSeats >= $studentsUnbooked;
        $shortageNow = max(0, $studentsUnbooked - $totalRemainingSeats);
        $surplusNow = max(0, $totalRemainingSeats - $studentsUnbooked);
        $seatCoveragePercent = $studentsTotal > 0 ? round(($totalOpenSeats / $studentsTotal) * 100, 1) : 100.0;
        $remainingCoveragePercent = $studentsUnbooked > 0 ? round(($totalRemainingSeats / $studentsUnbooked) * 100, 1) : 100.0;

        $openClubNames = array_values(array_unique(array_filter(
            array_map(static fn($name) => trim((string)$name), $levelAccumulator[$level]['open_club_names'] ?? []),
            static fn($name) => $name !== ''
        )));

        $levelDetails[] = [
            'level' => $level,
            'students_total' => $studentsTotal,
            'students_booked' => $studentsBooked,
            'students_unbooked' => $studentsUnbooked,
            'open_clubs_count' => $openClubsCount,
            'open_club_names' => $openClubNames,
            'total_open_seats' => $totalOpenSeats,
            'total_booked_in_open_clubs' => $totalBookedInOpenClubs,
            'total_remaining_seats' => $totalRemainingSeats,
            'seat_coverage_percent' => $seatCoveragePercent,
            'remaining_coverage_percent' => $remainingCoveragePercent,
            'sufficient_now' => $sufficientNow ? 1 : 0,
            'shortage_now' => $shortageNow,
            'surplus_now' => $surplusNow,
        ];

        $summaryTotals['students_total'] += $studentsTotal;
        $summaryTotals['students_booked'] += $studentsBooked;
        $summaryTotals['students_unbooked'] += $studentsUnbooked;
        if ($sufficientNow) {
            $summaryTotals['levels_sufficient_now'] += 1;
        } else {
            $summaryTotals['levels_insufficient_now'] += 1;
        }
        $summaryTotals['total_shortage_now'] += $shortageNow;
    }

    jsonResponse([
        'success' => true,
        'version' => $bookingVersion,
        'clubs' => $clubs,
        'level_capacity_summary' => [
            'levels' => $levelDetails,
            'totals' => $summaryTotals,
            'meta' => [
                'level_order' => $levelOrder,
                'counting_mode' => 'potential_per_level',
                'note' => 'ที่นั่งของชุมนุมที่เปิดรับหลายระดับชั้นจะถูกนับในแต่ละระดับเพื่อการวิเคราะห์เชิงสนเทศ',
                'generated_at' => date(DATE_ATOM),
            ],
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

requireCsrf();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = trim((string)($input['action'] ?? ''));

if ($action === 'create') {
    $name = trim((string)($input['name'] ?? ''));
    $desc = trim((string)($input['description'] ?? ''));
    $teachers = normalizeTeacherNamesInput($input['teacher_name'] ?? '');
    $levels = normalizeLevelInput($input['level_required'] ?? 'all');
    try {
        $seatSetting = normalizeSeatSettingInput($input);
    } catch (InvalidArgumentException $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }

    if ($name === '') {
        jsonResponse(['success' => false, 'message' => 'กรุณาระบุชื่อชุมนุม'], 400);
    }

    $selectedPlaceIds = resolveAdminRequestedPlaceIds($pdo, $input);
    $teacherNameStr = implode('|', $teachers);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO clubs (name, place, place_id, teacher_name, description, max_seats, manual_max_seats, level_required, is_active, created_by_teacher_id) VALUES (?, '', NULL, ?, ?, 0, ?, ?, 1, NULL)");
        $stmt->execute([
            $name,
            $teacherNameStr,
            $desc,
            $seatSetting['manual_max_seats'],
            $levels,
        ]);

        $clubId = (int)$pdo->lastInsertId();
        syncClubMembers($pdo, $clubId, $teacherNameStr);
        syncClubPlaceAssignments($pdo, $clubId, $selectedPlaceIds);
        bumpBookingVersion($pdo);

        $pdo->commit();
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // Redis sync is best-effort for admin manual adjustments.
        }
        jsonResponse(['success' => true, 'message' => 'สร้างชุมนุมสำเร็จ']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
    }
}

if ($action === 'update') {
    $id = (int)($input['id'] ?? 0);
    $name = trim((string)($input['name'] ?? ''));
    $desc = trim((string)($input['description'] ?? ''));
    $teachers = normalizeTeacherNamesInput($input['teacher_name'] ?? '');
    $levels = normalizeLevelInput($input['level_required'] ?? 'all');
    $isActive = !empty($input['is_active']) ? 1 : 0;
    try {
        $seatSetting = normalizeSeatSettingInput($input);
    } catch (InvalidArgumentException $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
    }

    if ($id <= 0 || $name === '') {
        jsonResponse(['success' => false, 'message' => 'ข้อมูลไม่ถูกต้อง'], 400);
    }

    $selectedPlaceIds = resolveAdminRequestedPlaceIds($pdo, $input);
    $teacherNameStr = implode('|', $teachers);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("UPDATE clubs SET name = ?, teacher_name = ?, description = ?, manual_max_seats = ?, level_required = ?, is_active = ? WHERE id = ?");
        $stmt->execute([
            $name,
            $teacherNameStr,
            $desc,
            $seatSetting['manual_max_seats'],
            $levels,
            $isActive,
            $id,
        ]);

        syncClubMembers($pdo, $id, $teacherNameStr);
        syncClubPlaceAssignments($pdo, $id, $selectedPlaceIds);
        bumpBookingVersion($pdo);

        $pdo->commit();
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // Redis sync is best-effort for admin manual adjustments.
        }
        jsonResponse(['success' => true, 'message' => 'แก้ไขข้อมูลสำเร็จ']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
    }
}

if ($action === 'delete') {
    $id = (int)($input['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'ID ไม่ถูกต้อง'], 400);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("DELETE FROM bookings WHERE table_id = ?");
        $stmt->execute([$id]);

        $stmt = $pdo->prepare("DELETE FROM table_locks WHERE table_id = ?");
        $stmt->execute([$id]);

        $stmt = $pdo->prepare("UPDATE teachers SET club_id = 0 WHERE club_id = ?");
        $stmt->execute([$id]);

        $stmt = $pdo->prepare("DELETE FROM clubs WHERE id = ?");
        $stmt->execute([$id]);

        bumpBookingVersion($pdo);
        $pdo->commit();
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // Redis sync is best-effort for admin manual adjustments.
        }

        jsonResponse(['success' => true, 'message' => 'ลบชุมนุมและล้างสมาชิกเรียบร้อย']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
    }
}

if ($action === 'toggle_active') {
    $id = (int)($input['id'] ?? 0);
    $isActive = (int)($input['is_active'] ?? 0) === 1 ? 1 : 0;

    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'ID ไม่ถูกต้อง'], 400);
    }

    try {
        $stmt = $pdo->prepare("SELECT id FROM clubs WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            jsonResponse(['success' => false, 'message' => 'ไม่พบชุมนุมที่ต้องการ'], 404);
        }

        $stmt = $pdo->prepare("UPDATE clubs SET is_active = ? WHERE id = ?");
        $stmt->execute([$isActive, $id]);

        bumpBookingVersion($pdo);
        try {
            seatAuthorityResyncFromDatabase($pdo);
        } catch (Throwable $e) {
            // Redis sync is best-effort for admin manual adjustments.
        }

        jsonResponse([
            'success' => true,
            'message' => $isActive === 1 ? 'เปิดรับลงทะเบียนเรียบร้อย' : 'ปิดรับลงทะเบียนเรียบร้อย',
            'is_active' => $isActive,
        ]);
    } catch (Throwable $e) {
        jsonResponse(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], 500);
    }
}

jsonResponse(['success' => false, 'message' => 'Unknown action'], 400);
