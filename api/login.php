<?php
/**
 * API: เข้าสู่ระบบ (Login)
 * POST /api/login.php
 * Body: { student_id, citizen_id } หรือ { username, password }
 */

declare(strict_types = 1)
;

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/seat_authority.php';

startSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

// อ่าน JSON body
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$remember = !empty($input['remember_me']);

$pdo = getDB();

// --- ตรวจสอบ Admin / Teacher Login ---
if (!empty($input['username'])) {
    $username = trim($input['username']);
    $password = $input['password'] ?? '';

    // 1. Check Admin
    $stmt = $pdo->prepare("SELECT id, username, password_hash FROM admins WHERE username = ?");
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        loginAsAdmin($admin['username'], $remember);
        $csrfToken = refreshCsrfToken();

        jsonResponse([
            'success' => true,
            'user' => [
                'type' => 'admin',
                'username' => $admin['username'],
            ],
            'csrf_token' => $csrfToken,
        ]);
    }

    // 2. Check Teacher (by username or tc_id)
    $stmt = $pdo->prepare("SELECT id, name, username, password_hash, club_id, tc_id FROM teachers WHERE username = ? OR tc_id = ?");
    $stmt->execute([$username, $username]);
    $teacher = $stmt->fetch();

    if ($teacher && $teacher['password_hash'] && password_verify($password, $teacher['password_hash'])) {
        loginAsTeacher($teacher, $remember);
        $csrfToken = refreshCsrfToken();

        jsonResponse([
            'success' => true,
            'user' => [
                'type' => 'teacher',
                'id' => $teacher['id'],
                'name' => $teacher['name'],
                'username' => $teacher['username'],
                'club_id' => $teacher['club_id'],
            ],
            'csrf_token' => $csrfToken,
        ]);
    }

    // Login failed
    jsonResponse(['success' => false, 'message' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'], 401);
}

// --- ตรวจสอบ Student Login ---
$studentId = trim($input['student_id'] ?? '');
$citizenId = trim($input['citizen_id'] ?? '');

if (empty($studentId) || empty($citizenId)) {
    jsonResponse(['success' => false, 'message' => 'กรุณากรอกข้อมูลให้ครบ'], 400);
}

$stmt = $pdo->prepare("SELECT student_id, citizen_id, prefix, name, level, room, number FROM students WHERE student_id = ?");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student || $student['citizen_id'] !== $citizenId) {
    jsonResponse(['success' => false, 'message' => 'เลขประจำตัว หรือ เลขประจำตัวประชาชน ไม่ถูกต้อง'], 401);
}

// Login สำเร็จ
loginAsStudent($student, $remember);
$csrfToken = refreshCsrfToken();

// Resolve booking from Redis seat authority first (realtime), then DB fallback.
$booking = null;
$redis = getSeatRedis();
$seatReady = $redis && ensureSeatAuthorityReady($pdo, $redis);
if ($seatReady) {
    $seatClubId = seatAuthorityGetStudentClub($redis, $studentId);
    if ($seatClubId !== null) {
        $booking = [
            'table_id' => $seatClubId,
            'booked_at' => null,
        ];
    }
}
if (!$booking) {
    $stmt = $pdo->prepare("SELECT table_id, booked_at FROM bookings WHERE student_id = ?");
    $stmt->execute([$studentId]);
    $booking = $stmt->fetch();
}

jsonResponse([
    'success' => true,
    'user' => [
        'type' => 'student',
        'student_id' => $student['student_id'],
        'prefix' => $student['prefix'],
        'name' => $student['name'],
        'level' => $student['level'],
        'room' => (int)$student['room'],
        'number' => (int)$student['number'],
        'booking' => $booking ? [
            'table_id' => (int)$booking['table_id'],
            'booked_at' => $booking['booked_at'],
        ] : null,
    ],
    'csrf_token' => $csrfToken,
]);
