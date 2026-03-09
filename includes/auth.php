<?php
/**
 * การจัดการ Session และ Authentication
 * - เริ่ม session
 * - ตรวจสอบสิทธิ์ (auth middleware)
 * - CSRF token management
 */

declare(strict_types = 1)
;

/**
 * เริ่ม session ถ้ายังไม่ได้เริ่ม
 */
function startSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * ตรวจสอบว่า login อยู่หรือไม่
 */
function isLoggedIn(): bool
{
    startSession();
    return isset($_SESSION['user_type']);
}

/**
 * ตรวจสอบว่าเป็น admin หรือไม่
 */
function isAdmin(): bool
{
    startSession();
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin';
}

/**
 * ตรวจสอบว่าเป็น student หรือไม่
 */
function isStudent(): bool
{
    startSession();
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'student';
}

/**
 * ตรวจสอบว่าเป็น teacher หรือไม่
 */
function isTeacher(): bool
{
    startSession();
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'teacher';
}

/**
 * Sync teacher session data with latest DB state (club assignment/name/username)
 * to avoid stale session after admin/creator changed advisor mapping.
 */
function refreshTeacherSessionData(): void
{
    startSession();
    if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'teacher') {
        return;
    }

    $teacherId = (int)($_SESSION['teacher_id'] ?? 0);
    if ($teacherId <= 0 || !function_exists('getDB')) {
        return;
    }

    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT id, name, username, tc_id, club_id FROM teachers WHERE id = ? LIMIT 1");
        $stmt->execute([$teacherId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }

        $_SESSION['teacher_name'] = (string)($row['name'] ?? ($_SESSION['teacher_name'] ?? ''));
        $_SESSION['teacher_username'] = (string)($row['username'] ?? ($_SESSION['teacher_username'] ?? ''));
        $_SESSION['teacher_club_id'] = (int)($row['club_id'] ?? 0);
        $_SESSION['teacher_tc_id'] = (string)($row['tc_id'] ?? ($_SESSION['teacher_tc_id'] ?? ''));
    } catch (Throwable $e) {
        // Ignore sync errors and keep current session as fallback.
    }
}

/**
 * ดึงข้อมูล session ของ user ที่ login อยู่
 */
function getCurrentUser(): ?array
{
    startSession();
    if (!isLoggedIn())
        return null;

    if (isAdmin()) {
        return [
            'type' => 'admin',
            'username' => $_SESSION['admin_username'] ?? 'admin',
        ];
    }

    if (isTeacher()) {
        refreshTeacherSessionData();
        return [
            'type' => 'teacher',
            'id' => $_SESSION['teacher_id'] ?? 0,
            'name' => $_SESSION['teacher_name'] ?? '',
            'username' => $_SESSION['teacher_username'] ?? '',
            'club_id' => $_SESSION['teacher_club_id'] ?? 0,
            'tc_id' => $_SESSION['teacher_tc_id'] ?? '',
        ];
    }

    return [
        'type' => 'student',
        'student_id' => $_SESSION['student_id'] ?? null,
        'prefix' => $_SESSION['student_prefix'] ?? '',
        'name' => $_SESSION['student_name'] ?? '',
        'level' => $_SESSION['student_level'] ?? '',
        'room' => $_SESSION['student_room'] ?? 0,
        'number' => $_SESSION['student_number'] ?? 0,
    ];
}

/**
 * ต้อง login ก่อนถึงจะเข้าถึงหน้านี้ได้
 */
function requireAuth(): void
{
    if (!isLoggedIn()) {
        jsonResponse(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ'], 401);
    }
}

/**
 * ต้องเป็น admin เท่านั้น
 */
function requireAdmin(): void
{
    requireAuth();
    if (!isAdmin()) {
        jsonResponse(['success' => false, 'message' => 'คุณไม่มีสิทธิ์เข้าถึง (สำหรับ Admin เท่านั้น)'], 403);
    }
}

/**
 * ต้องเป็น teacher เท่านั้น
 */
function requireTeacher(): void
{
    requireAuth();
    if (!isTeacher()) {
        jsonResponse(['success' => false, 'message' => 'คุณไม่มีสิทธิ์เข้าถึง (สำหรับครูเท่านั้น)'], 403);
    }
}

/**
 * Generate CSRF Token
 */
function generateCsrfToken(): string
{
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Keep remembered session for a long period (until explicit logout in normal usage).
 */
const REMEMBER_SESSION_MAX_AGE = 315360000; // 10 years

/**
 * Apply long-lived remember-me cookie/session settings before session_start().
 */
function applyRememberSessionPolicy(): void
{
    ini_set('session.gc_maxlifetime', (string)REMEMBER_SESSION_MAX_AGE);
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(REMEMBER_SESSION_MAX_AGE);
    }
}

/**
 * Extend current session cookie lifetime for remember-me logins.
 */
function extendRememberSessionCookie(): void
{
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        session_id(),
        time() + REMEMBER_SESSION_MAX_AGE,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

/**
 * Verify CSRF Token
 */
function verifyCsrfToken(?string $token): bool
{
    startSession();
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Require CSRF Token (Middleware)
 */
function requireCsrf(): void
{
    // Try header first, then POST/JSON body if needed
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    
    if (!$token) {
        // Fallback for direct POST
        $token = $_POST['csrf_token'] ?? null;
    }

    if (!verifyCsrfToken($token)) {
        jsonResponse(['success' => false, 'message' => 'CSRF Token Invalid หรือหมดอายุ'], 403);
    }
}

/**
 * Refresh CSRF Token
 */
function refreshCsrfToken(): string
{
    startSession();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

/**
 * Login เป็นนักเรียน — เก็บข้อมูลใน session
 */
function loginAsStudent(array $student, bool $remember = false): void
{
    if ($remember) {
        applyRememberSessionPolicy();
    }
    startSession();
    session_regenerate_id(true);

    if ($remember) {
        extendRememberSessionCookie();
    }

    $_SESSION['user_type'] = 'student';
    $_SESSION['student_id'] = $student['student_id'];
    $_SESSION['student_prefix'] = $student['prefix'];
    $_SESSION['student_name'] = $student['name'];
    $_SESSION['student_level'] = $student['level'];
    $_SESSION['student_room'] = $student['room'];
    $_SESSION['student_number'] = $student['number'];
}

/**
 * Login เป็น Teacher
 */
function loginAsTeacher(array $teacher, bool $remember = false): void
{
    if ($remember) {
        applyRememberSessionPolicy();
    }
    startSession();
    session_regenerate_id(true);

    if ($remember) {
        extendRememberSessionCookie();
    }

    $_SESSION['user_type'] = 'teacher';
    $_SESSION['teacher_id'] = $teacher['id'];
    $_SESSION['teacher_name'] = $teacher['name'];
    $_SESSION['teacher_username'] = $teacher['username'];
    $_SESSION['teacher_tc_id'] = $teacher['tc_id'] ?? '';
    // Support both club_id (new) and table_id (old schema compatible)
    $_SESSION['teacher_club_id'] = $teacher['club_id'] ?? $teacher['table_id'] ?? 0;
}

/**
 * Login เป็น admin
 */
function loginAsAdmin(string $username, bool $remember = false): void
{
    if ($remember) {
        applyRememberSessionPolicy();
    }
    startSession();
    session_regenerate_id(true);

    if ($remember) {
        extendRememberSessionCookie();
    }

    $_SESSION['user_type'] = 'admin';
    $_SESSION['admin_username'] = $username;
}

/**
 * Logout — ทำลาย session
 */
function logout(): void
{
    startSession();
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }
    session_destroy();
}
