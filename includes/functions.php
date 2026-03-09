<?php
/**
 * ฟังก์ชันช่วยเหลือสำหรับระบบ
 * - คำนวณ table config, แสดงชื่อโต๊ะ, JSON response, sanitize
 */

declare(strict_types = 1)
;

require_once __DIR__ . '/../config/constants.php';

if (!defined('CLUB_SEATS_PER_TEACHER')) {
    define('CLUB_SEATS_PER_TEACHER', 20);
}
if (!defined('CLUB_SINGLE_TEACHER_SEATS')) {
    define('CLUB_SINGLE_TEACHER_SEATS', 25);
}

/**
 * ดึงค่า config จากฐานข้อมูล แล้วคำนวณ range ของโต๊ะแต่ละโซน
 */
function getSystemConfig(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("SELECT config_key, config_value FROM system_config");
    } catch (PDOException $e) {
        // Fallback for first-run installation only.
        ensureConfigTable($pdo);
        $stmt = $pdo->query("SELECT config_key, config_value FROM system_config");
    }
    $rows = $stmt->fetchAll();

    $raw = [];
    foreach ($rows as $row) {
        $raw[$row['config_key']] = $row['config_value'];
    }

    return $raw;
}

/**
 * ค่าเริ่มต้นของ Branding
 */
function getBrandingDefaults(): array
{
    return [
        'system_name' => 'ระบบเลือกกิจกรรมชุมนุม',
        'school_name' => 'โรงเรียนศรียาภัย',
        'site_logo' => 'SP_LOGO-1536x1536-1.png',
        'site_favicon' => 'SP_LOGO-1536x1536-1.png',
    ];
}

/**
 * Normalize path/url สำหรับ asset (logo/favicon) อย่างปลอดภัยเบื้องต้น
 */
function getThemeColorDefaults(): array
{
    return [
        'theme_primary_color' => '#ff8a00',
        'theme_secondary_color' => '#ff5f6d',
        'theme_button_color' => '#1d4ed8',
        'theme_badge_color' => '#16a34a',
        'theme_progress_color' => '#ff7605',
    ];
}

function normalizeHexColor(string $value, string $fallback): string
{
    $normalize = static function (string $input): ?string {
        $raw = trim($input);
        if ($raw === '') {
            return null;
        }

        if (substr($raw, 0, 1) === '#') {
            $raw = substr($raw, 1);
        }

        $raw = strtoupper($raw);
        if (preg_match('/^[0-9A-F]{3}$/', $raw)) {
            $raw = $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
        } elseif (!preg_match('/^[0-9A-F]{6}$/', $raw)) {
            return null;
        }

        return '#' . strtolower($raw);
    };

    $fallbackColor = $normalize($fallback) ?? '#ff8a00';
    return $normalize($value) ?? $fallbackColor;
}

function getThemeColorConfig(array $raw): array
{
    $defaults = getThemeColorDefaults();
    $out = [];
    foreach ($defaults as $key => $fallback) {
        $out[$key] = normalizeHexColor((string)($raw[$key] ?? ''), $fallback);
    }
    return $out;
}

function buildThemeCssVariableString(array $themeColors): string
{
    $colors = getThemeColorConfig($themeColors);
    $map = [
        '--site-primary-color' => $colors['theme_primary_color'],
        '--site-secondary-color' => $colors['theme_secondary_color'],
        '--site-button-color' => $colors['theme_button_color'],
        '--site-badge-color' => $colors['theme_badge_color'],
        '--site-progress-color' => $colors['theme_progress_color'],
    ];

    $pairs = [];
    foreach ($map as $cssVar => $value) {
        $pairs[] = $cssVar . ': ' . $value;
    }

    return implode('; ', $pairs) . ';';
}
function normalizeBrandingAsset(string $value, string $fallback): string
{
    $path = trim($value);
    if ($path === '') {
        return $fallback;
    }

    $lower = strtolower($path);
    if (substr($lower, 0, 11) === 'javascript:') {
        return $fallback;
    }
    if (strpos($path, '..') !== false) {
        return $fallback;
    }

    if (preg_match('#^(https?:)?//#i', $path)) {
        return $path;
    }
    if (substr($path, 0, 1) === '/') {
        return ltrim($path, '/');
    }

    return $path;
}

/**
 * ดึงค่า Branding ที่พร้อมใช้งาน (พร้อม fallback และ sanitize)
 */
function getBrandingConfig(array $raw): array
{
    $defaults = getBrandingDefaults();

    $systemName = trim((string)($raw['system_name'] ?? $defaults['system_name']));
    $schoolName = trim((string)($raw['school_name'] ?? $defaults['school_name']));

    if ($systemName === '') {
        $systemName = $defaults['system_name'];
    }
    if ($schoolName === '') {
        $schoolName = $defaults['school_name'];
    }

    $logo = normalizeBrandingAsset((string)($raw['site_logo'] ?? ''), $defaults['site_logo']);
    $favicon = normalizeBrandingAsset((string)($raw['site_favicon'] ?? ''), $defaults['site_favicon']);

    $trimText = static function (string $text, int $max = 120): string {
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $max);
        }
        return substr($text, 0, $max);
    };

    return [
        'system_name' => $trimText($systemName, 120),
        'school_name' => $trimText($schoolName, 120),
        'site_logo' => $logo,
        'site_favicon' => $favicon,
    ];
}

/**
 * คำนวณ range ของโต๊ะแต่ละโซน (internal IDs)
 */
function getTableConfig(array $raw): array
{
    $m3Count = (int)($raw['m3_tables'] ?? 53);
    $m6Count = (int)($raw['m6_tables'] ?? 52);
    $tM3Count = (int)($raw['teacher_m3_tables'] ?? 5);
    $tM6Count = (int)($raw['teacher_m6_tables'] ?? 5);

    $m3Start = 1;
    $m3End = $m3Count;
    $m6Start = $m3End + 1;
    $m6End = $m3End + $m6Count;
    $tM3Start = $m6End + 1;
    $tM3End = $m6End + $tM3Count;
    $tM6Start = $tM3End + 1;
    $tM6End = $tM3End + $tM6Count;

    return [
        'm3Count' => $m3Count,
        'm6Count' => $m6Count,
        'tM3Count' => $tM3Count,
        'tM6Count' => $tM6Count,
        'm3Start' => $m3Start,
        'm3End' => $m3End,
        'm6Start' => $m6Start,
        'm6End' => $m6End,
        'tM3Start' => $tM3Start,
        'tM3End' => $tM3End,
        'tM6Start' => $tM6Start,
        'tM6End' => $tM6End,
        'start_datetime' => $raw['start_datetime'] ?? '',
        'end_datetime' => $raw['end_datetime'] ?? '',
        'is_enabled' => !isset($raw['is_open']) || (int)$raw['is_open'] === 1,
        'allow_student_cancel' => !isset($raw['allow_student_cancel']) || (int)$raw['allow_student_cancel'] === 1,
        'isOpen' => (function () use ($raw) {
        // Manual override: if is_open is explicitly 0, it's closed.
        if (isset($raw['is_open']) && (int)$raw['is_open'] === 0)
            return false;

        // Time check (only if dates are set)
        $now = time();
        $start = !empty($raw['start_datetime']) ? strtotime($raw['start_datetime']) : 0;
        $end = !empty($raw['end_datetime']) ? strtotime($raw['end_datetime']) : 0;

        if ($start > 0 && $now < $start)
            return false; // Not started yet
        if ($end > 0 && $now > $end)
            return false; // Ended

        return true;
    })(),
    ];
}

/**
 * แปลง internal table ID → เลขโต๊ะที่แสดงผล
 */
function getDisplayTableNumber(int $internalId, array $config): int
{
    if ($internalId >= $config['tM6Start'])
        return $internalId - $config['tM3End'];
    if ($internalId >= $config['tM3Start'])
        return $internalId - $config['m6End'];
    if ($internalId >= $config['m6Start'])
        return $internalId - $config['m3End'];
    return $internalId;
}

/**
 * แปลง internal table ID → ป้ายชื่อโซน + เลขโต๊ะ
 */
function getTableLabel(int $internalId, array $config): string
{
    if ($internalId >= $config['tM6Start'])
        return 'ครู ม.6 โต๊ะ ' . ($internalId - $config['tM3End']);
    if ($internalId >= $config['tM3Start'])
        return 'ครู ม.3 โต๊ะ ' . ($internalId - $config['m6End']);
    if ($internalId >= $config['m6Start'])
        return 'ม.6 โต๊ะ ' . ($internalId - $config['m3End']);
    return 'ม.3 โต๊ะ ' . $internalId;
}

/**
 * บอกโซนของโต๊ะ (m3 / m6 / teacher_m3 / teacher_m6)
 */
function getTableZone(int $internalId, array $config): string
{
    if ($internalId >= $config['tM6Start'])
        return 'teacher_m6';
    if ($internalId >= $config['tM3Start'])
        return 'teacher_m3';
    if ($internalId >= $config['m6Start'])
        return 'm6';
    return 'm3';
}

/**
 * ส่ง JSON response พร้อม HTTP status code
 */
function jsonResponse(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    $json = json_encode(normalizeUtf8Data($data), JSON_UNESCAPED_UNICODE);

    if ($json === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'JSON Encode Error: ' . json_last_error_msg()]);
        exit;
    }

    echo $json;
    exit;
}

/**
 * ป้องกัน XSS — sanitize string สำหรับ output
 */
function e(string $str): string
{
    return htmlspecialchars(normalizeUtf8String($str), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Convert a potentially mixed-encoding string to UTF-8 safely.
 * Supports common Thai CSV encodings (Windows-874/TIS-620) and UTF-8.
 */
function normalizeUtf8String(string $value): string
{
    if ($value === '') {
        return '';
    }

    // Remove null bytes and UTF-8 BOM if present.
    $value = str_replace("\0", '', $value);
    $value = preg_replace('/^\xEF\xBB\xBF/u', '', $value) ?? $value;

    if (preg_match('//u', $value)) {
        return repairThaiMojibake($value);
    }

    if (function_exists('mb_detect_encoding') && function_exists('mb_convert_encoding')) {
        $encoding = mb_detect_encoding(
            $value,
            ['UTF-8', 'Windows-874', 'TIS-620', 'ISO-8859-1', 'ASCII'],
            true
        );
        if ($encoding !== false && $encoding !== 'UTF-8') {
            $converted = @mb_convert_encoding($value, 'UTF-8', $encoding);
            if (is_string($converted) && preg_match('//u', $converted)) {
                return $converted;
            }
        }

        // Common fallback for Thai files generated by legacy Windows apps.
        $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-874');
        if (is_string($converted) && preg_match('//u', $converted)) {
            return $converted;
        }
    }

    if (function_exists('iconv')) {
        $converted = @iconv('Windows-874', 'UTF-8//IGNORE', $value);
        if ($converted !== false && preg_match('//u', $converted)) {
            return repairThaiMojibake($converted);
        }

        $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
        if ($converted !== false) {
            return repairThaiMojibake($converted);
        }
    }

    return repairThaiMojibake($value);
}

/**
 * Repair common Thai mojibake caused by UTF-8 bytes being decoded as Windows-874.
 *
 * Example:
 * - "mojibake" => "ระบบ"
 */
function repairThaiMojibake(string $value): string
{
    if ($value === '' || !function_exists('iconv')) {
        return $value;
    }

    // Quick heuristic: only attempt when suspicious Thai mojibake markers exist.
    if (!preg_match('/(?:[\x{00C3}\x{00C2}\x{00E0}][\x80-\xBF]|\x{0E40}\x{0E19}\x{20AC}|\x{0E40}\x{0E18}|\x{0E4F}\x{0E1F}\x{0E1D})/u', $value)) {
        return $value;
    }

    $bytes = @iconv('UTF-8', 'Windows-874//IGNORE', $value);
    if ($bytes === false || $bytes === '') {
        return $value;
    }

    // If converted bytes form a valid UTF-8 string, use it.
    if (preg_match('//u', $bytes) === 1) {
        return $bytes;
    }

    return $value;
}

/**
 * Recursively normalize UTF-8 strings for API output.
 */
function normalizeUtf8Data(mixed $value): mixed
{
    if (is_string($value)) {
        return normalizeUtf8String($value);
    }

    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = normalizeUtf8Data($item);
        }
        return $value;
    }

    return $value;
}

/**
 * Convert all string fields in a row/array to UTF-8.
 */
function normalizeUtf8Array(array $row): array
{
    foreach ($row as $key => $value) {
        if (is_string($value)) {
            $row[$key] = normalizeUtf8String($value);
        }
    }
    return $row;
}

/**
 * Normalize Thai student prefix to one of:
 * เด็กชาย, นาย, เด็กหญิง, นางสาว
 */
function normalizeStudentPrefix(string $prefix): string
{
    $raw = trim(normalizeUtf8String($prefix));
    if ($raw === '') {
        return '';
    }

    $key = preg_replace('/\s+/u', '', $raw) ?? $raw;

    $boy = "\u{0E40}\u{0E14}\u{0E47}\u{0E01}\u{0E0A}\u{0E32}\u{0E22}";
    $man = "\u{0E19}\u{0E32}\u{0E22}";
    $girl = "\u{0E40}\u{0E14}\u{0E47}\u{0E01}\u{0E2B}\u{0E0D}\u{0E34}\u{0E07}";
    $miss = "\u{0E19}\u{0E32}\u{0E07}\u{0E2A}\u{0E32}\u{0E27}";

    $aliases = [
        $boy => $boy,
        "\u{0E14}.\u{0E0A}." => $boy,
        "\u{0E14}.\u{0E0A}" => $boy,
        $man => $man,
        $girl => $girl,
        "\u{0E14}.\u{0E0D}." => $girl,
        "\u{0E14}.\u{0E0D}" => $girl,
        $miss => $miss,
        "\u{0E19}\u{0E32}\u{0E07}" => $miss,
        "\u{0E19}.\u{0E2A}." => $miss,
        "\u{0E19}.\u{0E2A}" => $miss,
    ];

    return $aliases[$key] ?? $raw;
}

function getStudentGenderFromPrefix(string $prefix): ?string
{
    $normalized = normalizeStudentPrefix($prefix);

    $boy = "\u{0E40}\u{0E14}\u{0E47}\u{0E01}\u{0E0A}\u{0E32}\u{0E22}";
    $man = "\u{0E19}\u{0E32}\u{0E22}";
    $girl = "\u{0E40}\u{0E14}\u{0E47}\u{0E01}\u{0E2B}\u{0E0D}\u{0E34}\u{0E07}";
    $miss = "\u{0E19}\u{0E32}\u{0E07}\u{0E2A}\u{0E32}\u{0E27}";

    if ($normalized === $boy || $normalized === $man) {
        return 'male';
    }
    if ($normalized === $girl || $normalized === $miss) {
        return 'female';
    }
    return null;
}

function isValidStudentPrefix(string $prefix): bool
{
    return getStudentGenderFromPrefix($prefix) !== null;
}

function getStudentGenderSortWeightByPrefix(string $prefix): int
{
    $gender = getStudentGenderFromPrefix($prefix);
    if ($gender === 'male') {
        return 1;
    }
    if ($gender === 'female') {
        return 2;
    }
    return 9;
}

function normalizeStudentGender(string $gender, string $prefix = ''): string
{
    $raw = strtolower(trim(normalizeUtf8String($gender)));
    if ($raw !== '') {
        $aliases = [
            'male' => 'male',
            'm' => 'male',
            'boy' => 'male',
            'man' => 'male',
            'female' => 'female',
            'f' => 'female',
            'girl' => 'female',
            'woman' => 'female',
        ];
        if (isset($aliases[$raw])) {
            return $aliases[$raw];
        }

        $thaiMale = "\u{0E0A}\u{0E32}\u{0E22}";
        $thaiFemale = "\u{0E2B}\u{0E0D}\u{0E34}\u{0E07}";
        if ($raw === $thaiMale) {
            return 'male';
        }
        if ($raw === $thaiFemale) {
            return 'female';
        }
    }

    $fromPrefix = getStudentGenderFromPrefix($prefix);
    if ($fromPrefix !== null) {
        return $fromPrefix;
    }
    return 'male';
}

function isValidStudentGender(string $gender): bool
{
    return in_array($gender, ['male', 'female'], true);
}

function getStudentStatusConfig(): array
{
    return [
        'active' => [
            'label' => 'ใช้งานปกติ',
            'count_number' => true,
        ],
        'moved_in' => [
            'label' => 'ย้ายเข้า',
            'count_number' => true,
        ],
        'moved_out' => [
            'label' => 'ย้ายออก',
            'count_number' => false,
        ],
        'resigned' => [
            'label' => 'ลาออก',
            'count_number' => false,
        ],
        'graduated' => [
            'label' => 'จบการศึกษา',
            'count_number' => false,
        ],
    ];
}

function normalizeStudentStatus(string $status): string
{
    $raw = strtolower(trim(normalizeUtf8String($status)));
    if ($raw === '') {
        return 'active';
    }

    $aliases = [
        'active' => 'active',
        'normal' => 'active',
        'moved_in' => 'moved_in',
        'movedin' => 'moved_in',
        'move_in' => 'moved_in',
        'moved_out' => 'moved_out',
        'movedout' => 'moved_out',
        'move_out' => 'moved_out',
        'resigned' => 'resigned',
        'quit' => 'resigned',
        'graduated' => 'graduated',
        'graduate' => 'graduated',
    ];
    if (isset($aliases[$raw])) {
        return $aliases[$raw];
    }

    $thai = [
        "\u{0E43}\u{0E0A}\u{0E49}\u{0E07}\u{0E32}\u{0E19}\u{0E1B}\u{0E01}\u{0E15}\u{0E34}" => 'active',
        "\u{0E22}\u{0E49}\u{0E32}\u{0E22}\u{0E40}\u{0E02}\u{0E49}\u{0E32}" => 'moved_in',
        "\u{0E22}\u{0E49}\u{0E32}\u{0E22}\u{0E2D}\u{0E2D}\u{0E01}" => 'moved_out',
        "\u{0E25}\u{0E32}\u{0E2D}\u{0E2D}\u{0E01}" => 'resigned',
        "\u{0E08}\u{0E1A}" => 'graduated',
        "\u{0E08}\u{0E1A}\u{0E01}\u{0E32}\u{0E23}\u{0E28}\u{0E36}\u{0E01}\u{0E29}\u{0E32}" => 'graduated',
    ];

    return $thai[$raw] ?? 'active';
}

function isValidStudentStatus(string $status): bool
{
    $cfg = getStudentStatusConfig();
    return isset($cfg[$status]);
}

function getStudentNumberedStatuses(): array
{
    $out = [];
    foreach (getStudentStatusConfig() as $key => $meta) {
        if (!empty($meta['count_number'])) {
            $out[] = $key;
        }
    }
    return $out;
}

function shouldStudentStatusHaveNumber(string $status): bool
{
    $cfg = getStudentStatusConfig();
    return !empty($cfg[$status]['count_number']);
}

function getClubAttendanceTotalSessions(): int
{
    return 20;
}

function getClubAttendancePassThresholdPercent(): float
{
    return 80.0;
}

function getClubAttendanceMinPresentCount(
    ?int $totalSessions = null,
    ?float $passThresholdPercent = null
): int {
    $sessions = $totalSessions ?? getClubAttendanceTotalSessions();
    if ($sessions <= 0) {
        return 0;
    }

    $threshold = $passThresholdPercent ?? getClubAttendancePassThresholdPercent();
    $raw = ($sessions * $threshold) / 100;
    return (int)ceil($raw);
}

function getClubAttendanceRatePercent(int $presentDays, ?int $totalSessions = null): float
{
    $sessions = $totalSessions ?? getClubAttendanceTotalSessions();
    if ($sessions <= 0) {
        return 0.0;
    }

    $rate = ($presentDays * 100) / $sessions;
    if ($rate < 0) {
        $rate = 0.0;
    } elseif ($rate > 100) {
        $rate = 100.0;
    }

    return round($rate, 2);
}

function getClubAttendanceOverallRatePercent(
    int $presentCount,
    int $memberCount,
    ?int $totalSessions = null
): float {
    $sessions = $totalSessions ?? getClubAttendanceTotalSessions();
    if ($sessions <= 0 || $memberCount <= 0) {
        return 0.0;
    }

    $rate = ($presentCount * 100) / ($memberCount * $sessions);
    if ($rate < 0) {
        $rate = 0.0;
    } elseif ($rate > 100) {
        $rate = 100.0;
    }

    return round($rate, 2);
}

function isClubAttendancePassed(
    int $presentDays,
    ?int $totalSessions = null,
    ?float $passThresholdPercent = null
): bool {
    $minPresentCount = getClubAttendanceMinPresentCount($totalSessions, $passThresholdPercent);
    return $presentDays >= $minPresentCount;
}

function getStudentStatusSortWeightForNumbering(string $status): int
{
    $normalizedStatus = normalizeStudentStatus($status);
    if ($normalizedStatus === 'active') {
        return 1;
    }
    if ($normalizedStatus === 'moved_in') {
        return 2;
    }
    if (shouldStudentStatusHaveNumber($normalizedStatus)) {
        return 3;
    }
    return 9;
}

function getStudentGenderSortWeight(string $gender, string $prefix = ''): int
{
    $normalizedGender = normalizeStudentGender($gender, $prefix);
    if ($normalizedGender === 'male') {
        return 1;
    }
    if ($normalizedGender === 'female') {
        return 2;
    }
    return 9;
}

function normalizeDateYmd(string $value): ?string
{
    $raw = trim($value);
    if ($raw === '') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return $raw;
    }

    $ts = strtotime($raw);
    if ($ts === false) {
        return null;
    }
    return date('Y-m-d', $ts);
}

function dateSortWeight(?string $entryDate, ?string $createdAt): int
{
    $entryTs = $entryDate ? strtotime($entryDate . ' 00:00:00') : false;
    if ($entryTs !== false) {
        return (int)$entryTs;
    }

    $createdTs = $createdAt ? strtotime($createdAt) : false;
    if ($createdTs !== false) {
        return (int)$createdTs;
    }

    return PHP_INT_MAX;
}

function recalculateStudentNumbersForClassroom(PDO $pdo, string $level, int $room): int
{
    $level = trim($level);
    if ($level === '' || $room <= 0) {
        return 0;
    }

    $stmt = $pdo->prepare("
        SELECT student_id, prefix, gender, status, number, entry_date, created_at
        FROM students
        WHERE level = ? AND room = ?
        ORDER BY created_at ASC, student_id ASC
    ");
    $stmt->execute([$level, $room]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (empty($students)) {
        return 0;
    }

    usort($students, static function (array $a, array $b): int {
        $statusA = normalizeStudentStatus((string)($a['status'] ?? 'active'));
        $statusB = normalizeStudentStatus((string)($b['status'] ?? 'active'));
        $numberedA = shouldStudentStatusHaveNumber($statusA);
        $numberedB = shouldStudentStatusHaveNumber($statusB);
        if ($numberedA !== $numberedB) {
            return $numberedA ? -1 : 1;
        }

        $wa = getStudentGenderSortWeight((string)($a['gender'] ?? ''), (string)($a['prefix'] ?? ''));
        $wb = getStudentGenderSortWeight((string)($b['gender'] ?? ''), (string)($b['prefix'] ?? ''));
        if ($wa !== $wb) {
            return $wa <=> $wb;
        }

        $sa = getStudentStatusSortWeightForNumbering($statusA);
        $sb = getStudentStatusSortWeightForNumbering($statusB);
        if ($sa !== $sb) {
            return $sa <=> $sb;
        }

        $da = dateSortWeight($a['entry_date'] ?? null, $a['created_at'] ?? null);
        $db = dateSortWeight($b['entry_date'] ?? null, $b['created_at'] ?? null);
        if ($da !== $db) {
            return $da <=> $db;
        }

        $na = (int)($a['number'] ?? 0);
        $nb = (int)($b['number'] ?? 0);
        if ($na !== $nb) {
            return $na <=> $nb;
        }

        return strcmp((string)($a['student_id'] ?? ''), (string)($b['student_id'] ?? ''));
    });

    $updated = 0;
    $updateStmt = $pdo->prepare("UPDATE students SET number = ? WHERE student_id = ?");
    $runningNumber = 0;
    foreach ($students as $idx => $student) {
        $status = normalizeStudentStatus((string)($student['status'] ?? 'active'));
        $newNumber = 0;
        if (shouldStudentStatusHaveNumber($status)) {
            $runningNumber++;
            $newNumber = $runningNumber;
        }

        $oldNumber = (int)($student['number'] ?? 0);
        if ($oldNumber === $newNumber) {
            continue;
        }
        $updateStmt->execute([$newNumber, (string)$student['student_id']]);
        $updated++;
    }

    return $updated;
}

function recalculateStudentNumbersForClassrooms(PDO $pdo, array $classrooms): int
{
    $targets = [];
    foreach ($classrooms as $classroom) {
        $level = trim((string)($classroom['level'] ?? ''));
        $room = (int)($classroom['room'] ?? 0);
        if ($level === '' || $room <= 0) {
            continue;
        }
        $targets[$level . '|' . $room] = ['level' => $level, 'room' => $room];
    }

    $updated = 0;
    foreach ($targets as $target) {
        $updated += recalculateStudentNumbersForClassroom($pdo, $target['level'], (int)$target['room']);
    }
    return $updated;
}

function recalculateAllStudentNumbers(PDO $pdo): int
{
    $m1 = "\u{0E21}.1";
    $m2 = "\u{0E21}.2";
    $m3 = "\u{0E21}.3";
    $m4 = "\u{0E21}.4";
    $m5 = "\u{0E21}.5";
    $m6 = "\u{0E21}.6";

    $rows = $pdo->query("
        SELECT DISTINCT level, room
        FROM students
        ORDER BY FIELD(level, '{$m1}', '{$m2}', '{$m3}', '{$m4}', '{$m5}', '{$m6}'), room ASC
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return recalculateStudentNumbersForClassrooms($pdo, $rows);
}

/**
 * นับจำนวนสมาชิกในโต๊ะ (นักเรียน + ครู)
 */
function countMembersInTable(PDO $pdo, int $tableId): int
{
    // นับนักเรียน
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id = ?");
    $stmt->execute([$tableId]);
    $studentCount = (int)$stmt->fetchColumn();

    // นับครู
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM teachers WHERE club_id = ?");
    $stmt->execute([$tableId]);
    $teacherCount = (int)$stmt->fetchColumn();

    return $studentCount + $teacherCount;
}

/**
 * ดึงรายชื่อสมาชิกในโต๊ะ
 */
function getTableMembers(PDO $pdo, int $tableId): array
{
    // ดึงนักเรียน
    $stmt = $pdo->prepare("
        SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number, b.booked_at
        FROM bookings b
        JOIN students s ON b.student_id = s.student_id
        WHERE b.table_id = ?
        ORDER BY b.booked_at ASC
    ");
    $stmt->execute([$tableId]);
    $students = $stmt->fetchAll();

    // ดึงครู
    $stmt = $pdo->prepare("
        SELECT id, name, created_at
        FROM teachers
        WHERE club_id = ?
        ORDER BY created_at ASC
    ");
    $stmt->execute([$tableId]);
    $teachers = $stmt->fetchAll();

    return ['students' => $students, 'teachers' => $teachers];
}

/**
 * Lazy migration: สร้างตาราง table_locks ถ้ายังไม่มี
 */
function ensureTableLocksTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked)
        return;
    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `table_locks` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `table_id` INT UNSIGNED NOT NULL UNIQUE,
            `student_id` VARCHAR(10) NOT NULL,
            `student_name` VARCHAR(120) NOT NULL DEFAULT '',
            `locked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_locked_at` (`locked_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * Lazy migration: สร้างตาราง student_locks ถ้ายังไม่มี
 */
function ensureStudentLocksTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked)
        return;
    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_locks` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `student_id` VARCHAR(10) NOT NULL UNIQUE,
            `locked_by` VARCHAR(10) NOT NULL,
            `locked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_locked_by` (`locked_by`),
            INDEX `idx_locked_at` (`locked_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * Lazy migration: สร้างตาราง system_config ถ้ายังไม่มี
 */
function ensureConfigTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked)
        return;
    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `system_config` (
            `config_key` VARCHAR(50) NOT NULL PRIMARY KEY,
            `config_value` VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Ensure defaults (both fresh install and old database)
    $defaults = [
        'm3_tables' => '53',
        'm6_tables' => '52',
        'teacher_m3_tables' => '5',
        'teacher_m6_tables' => '5',
        'is_open' => '1',
        'allow_student_cancel' => '1',
        'booking_version' => '1',
        'active_term_id' => '0',
        'system_name' => 'ระบบเลือกกิจกรรมชุมนุม',
        'school_name' => 'โรงเรียนศรียาภัย',
        'site_logo' => 'SP_LOGO-1536x1536-1.png',
        'site_favicon' => 'SP_LOGO-1536x1536-1.png',
        'theme_primary_color' => '#ff8a00',
        'theme_secondary_color' => '#ff5f6d',
        'theme_button_color' => '#1d4ed8',
        'theme_badge_color' => '#16a34a',
        'theme_progress_color' => '#ff7605',
    ];
    $stmt = $pdo->prepare("
        INSERT INTO system_config (config_key, config_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE config_value = config_value
    ");
    foreach ($defaults as $k => $v) {
        $stmt->execute([$k, $v]);
    }
}

function getSystemConfigValue(PDO $pdo, string $configKey): ?string
{
    ensureConfigTable($pdo);
    $stmt = $pdo->prepare("SELECT config_value FROM system_config WHERE config_key = ? LIMIT 1");
    $stmt->execute([$configKey]);
    $value = $stmt->fetchColumn();
    if ($value === false) {
        return null;
    }
    return (string)$value;
}

function setSystemConfigValue(PDO $pdo, string $configKey, string $configValue): void
{
    ensureConfigTable($pdo);
    $quotedValue = $pdo->quote($configValue);
    $quotedKey = $pdo->quote($configKey);
    $pdo->exec("
        INSERT INTO system_config (config_key, config_value)
        VALUES ({$quotedKey}, {$quotedValue})
        ON DUPLICATE KEY UPDATE config_value = {$quotedValue}
    ");
}

/**
 * เวอร์ชันข้อมูลการจอง (ใช้สำหรับ realtime polling แบบ lightweight)
 */
function quoteIdent(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function tableExists(PDO $pdo, string $tableName): bool
{
    $quotedTable = $pdo->quote($tableName);
    $stmt = $pdo->query("SHOW TABLES LIKE {$quotedTable}");
    return (bool)$stmt->fetchColumn();
}

function getTableColumns(PDO $pdo, string $tableName): array
{
    $stmt = $pdo->query("SHOW COLUMNS FROM " . quoteIdent($tableName));
    return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

function getAcademicTermDataTables(): array
{
    return [
        'students',
        'clubs',
        'teachers',
        'bookings',
        'club_attendance',
        'club_reports',
    ];
}

function getAcademicTermArchiveTableName(string $liveTable): string
{
    return 'archive_' . $liveTable;
}

function formatAcademicTermLabel(int $termNo, int $academicYear): string
{
    return 'ภาคเรียนที่ ' . $termNo . ' ปีการศึกษา ' . $academicYear;
}

function setActiveTermConfigValue(PDO $pdo, int $termId): void
{
    $termId = max(0, $termId);
    $quoted = $pdo->quote((string)$termId);
    $pdo->exec("
        INSERT INTO system_config (config_key, config_value)
        VALUES ('active_term_id', {$quoted})
        ON DUPLICATE KEY UPDATE config_value = {$quoted}
    ");
}

function normalizeAcademicTermRow(array $row, int $activeTermId = 0): array
{
    $id = (int)($row['id'] ?? 0);
    $termNo = (int)($row['term_no'] ?? 0);
    $academicYear = (int)($row['academic_year'] ?? 0);
    $isActive = $activeTermId > 0
        ? $id === $activeTermId
        : (int)($row['is_active'] ?? 0) === 1;

    return [
        'id' => $id,
        'term_no' => $termNo,
        'academic_year' => $academicYear,
        'label' => formatAcademicTermLabel($termNo, $academicYear),
        'is_active' => $isActive,
    ];
}

function ensureAcademicTermArchiveTable(PDO $pdo, string $liveTable): void
{
    $archiveTable = getAcademicTermArchiveTableName($liveTable);
    if (tableExists($pdo, $archiveTable)) {
        $cols = $pdo->query("SHOW COLUMNS FROM " . quoteIdent($archiveTable) . " LIKE 'term_id'")->fetchAll();
        if (empty($cols)) {
            $pdo->exec("ALTER TABLE " . quoteIdent($archiveTable) . " ADD COLUMN term_id INT UNSIGNED NOT NULL DEFAULT 0");
            try {
                $pdo->exec("ALTER TABLE " . quoteIdent($archiveTable) . " ADD INDEX idx_term_id (term_id)");
            } catch (Throwable $e) {
                // ignore duplicate index errors
            }
        }
        return;
    }

    $pdo->exec("
        CREATE TABLE " . quoteIdent($archiveTable) . " AS
        SELECT " . quoteIdent($liveTable) . ".*, CAST(0 AS UNSIGNED) AS term_id
        FROM " . quoteIdent($liveTable) . "
        WHERE 1 = 0
    ");
    $pdo->exec("ALTER TABLE " . quoteIdent($archiveTable) . " ADD INDEX idx_term_id (term_id)");
}

function ensureAcademicTermSystem(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    ensureConfigTable($pdo);
    ensureCoreSchema($pdo);
    ensureClubsTable($pdo);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `club_attendance` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `club_id` INT UNSIGNED NOT NULL,
            `student_id` VARCHAR(10) NOT NULL,
            `week_no` TINYINT UNSIGNED NOT NULL,
            `attendance_date` DATE NULL,
            `status` ENUM('present', 'absent', 'leave', 'late') NOT NULL DEFAULT 'present',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_club_week` (`club_id`, `week_no`),
            INDEX `idx_club_date` (`club_id`, `attendance_date`),
            INDEX `idx_club_student_date` (`club_id`, `student_id`, `attendance_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `club_reports` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `club_id` INT UNSIGNED NOT NULL,
            `week_no` TINYINT UNSIGNED NOT NULL,
            `activity_date` DATE NULL,
            `image1_path` VARCHAR(255) NULL,
            `image2_path` VARCHAR(255) NULL,
            `notes` TEXT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_report_week` (`club_id`, `week_no`),
            INDEX `idx_report_date` (`club_id`, `activity_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `academic_terms` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `term_no` TINYINT UNSIGNED NOT NULL,
            `academic_year` SMALLINT UNSIGNED NOT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_term_year` (`term_no`, `academic_year`),
            INDEX `idx_is_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $termCount = (int)$pdo->query("SELECT COUNT(*) FROM academic_terms")->fetchColumn();
    if ($termCount === 0) {
        $defaultYear = (int)date('Y') + 543;
        $pdo->exec("INSERT INTO academic_terms (term_no, academic_year, is_active) VALUES (1, {$defaultYear}, 1)");
        $pdo->exec("INSERT INTO academic_terms (term_no, academic_year, is_active) VALUES (2, {$defaultYear}, 0)");
    }

    foreach (getAcademicTermDataTables() as $liveTable) {
        ensureAcademicTermArchiveTable($pdo, $liveTable);
    }

    $stmt = $pdo->prepare("SELECT config_value FROM system_config WHERE config_key = 'active_term_id' LIMIT 1");
    $stmt->execute();
    $activeTermId = (int)$stmt->fetchColumn();

    if ($activeTermId <= 0) {
        $row = $pdo->query("
            SELECT id
            FROM academic_terms
            WHERE is_active = 1
            ORDER BY academic_year DESC, term_no DESC, id DESC
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $row = $pdo->query("
                SELECT id
                FROM academic_terms
                ORDER BY academic_year DESC, term_no DESC, id DESC
                LIMIT 1
            ")->fetch(PDO::FETCH_ASSOC);
        }
        $activeTermId = (int)($row['id'] ?? 0);
    } else {
        $check = $pdo->prepare("SELECT id FROM academic_terms WHERE id = ? LIMIT 1");
        $check->execute([$activeTermId]);
        if (!$check->fetch(PDO::FETCH_ASSOC)) {
            $activeTermId = 0;
        }
    }

    if ($activeTermId > 0) {
        $pdo->exec("UPDATE academic_terms SET is_active = 0 WHERE is_active <> 0");
        $setActiveStmt = $pdo->prepare("UPDATE academic_terms SET is_active = 1 WHERE id = ?");
        $setActiveStmt->execute([$activeTermId]);

        setActiveTermConfigValue($pdo, $activeTermId);
    }
}

function getAcademicTermById(PDO $pdo, int $termId): ?array
{
    ensureAcademicTermSystem($pdo);
    if ($termId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT id, term_no, academic_year, is_active FROM academic_terms WHERE id = ? LIMIT 1");
    $stmt->execute([$termId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    return normalizeAcademicTermRow($row);
}

function getActiveAcademicTerm(PDO $pdo): array
{
    ensureAcademicTermSystem($pdo);

    $stmt = $pdo->prepare("SELECT config_value FROM system_config WHERE config_key = 'active_term_id' LIMIT 1");
    $stmt->execute();
    $activeTermId = (int)$stmt->fetchColumn();

    if ($activeTermId > 0) {
        $checkStmt = $pdo->prepare("SELECT id, term_no, academic_year, is_active FROM academic_terms WHERE id = ? LIMIT 1");
        $checkStmt->execute([$activeTermId]);
        $row = $checkStmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return normalizeAcademicTermRow($row, $activeTermId);
        }
    }

    $row = $pdo->query("
        SELECT id, term_no, academic_year, is_active
        FROM academic_terms
        ORDER BY academic_year DESC, term_no DESC, id DESC
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new RuntimeException('No academic term found');
    }

    $activeTermId = (int)$row['id'];
    $pdo->exec("UPDATE academic_terms SET is_active = 0 WHERE is_active <> 0");
    $setStmt = $pdo->prepare("UPDATE academic_terms SET is_active = 1 WHERE id = ?");
    $setStmt->execute([$activeTermId]);

    setActiveTermConfigValue($pdo, $activeTermId);

    return normalizeAcademicTermRow($row, $activeTermId);
}

function getAcademicTerms(PDO $pdo): array
{
    ensureAcademicTermSystem($pdo);
    $active = getActiveAcademicTerm($pdo);
    $activeTermId = (int)($active['id'] ?? 0);

    $rows = $pdo->query("
        SELECT id, term_no, academic_year, is_active
        FROM academic_terms
        ORDER BY academic_year DESC, term_no DESC, id DESC
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $terms = [];
    foreach ($rows as $row) {
        $terms[] = normalizeAcademicTermRow($row, $activeTermId);
    }
    return $terms;
}

function snapshotLiveDataToAcademicTerm(PDO $pdo, int $termId): void
{
    ensureAcademicTermSystem($pdo);
    if ($termId <= 0) {
        return;
    }

    foreach (getAcademicTermDataTables() as $liveTable) {
        $archiveTable = getAcademicTermArchiveTableName($liveTable);
        ensureAcademicTermArchiveTable($pdo, $liveTable);

        $columns = getTableColumns($pdo, $liveTable);
        if (empty($columns)) {
            continue;
        }
        $columnSql = implode(', ', array_map('quoteIdent', $columns));

        $deleteStmt = $pdo->prepare("DELETE FROM " . quoteIdent($archiveTable) . " WHERE term_id = ?");
        $deleteStmt->execute([$termId]);

        $insertSql = "
            INSERT INTO " . quoteIdent($archiveTable) . " ({$columnSql}, term_id)
            SELECT {$columnSql}, ?
            FROM " . quoteIdent($liveTable) . "
        ";
        $insertStmt = $pdo->prepare($insertSql);
        $insertStmt->execute([$termId]);
    }
}

function clearLiveAcademicTermData(PDO $pdo): void
{
    ensureAcademicTermSystem($pdo);

    $deleteOrder = [
        'club_attendance',
        'club_reports',
        'bookings',
        'teachers',
        'clubs',
        'students',
        'table_locks',
        'student_locks',
    ];

    foreach ($deleteOrder as $tableName) {
        if (!tableExists($pdo, $tableName)) {
            continue;
        }
        $pdo->exec("DELETE FROM " . quoteIdent($tableName));
    }
}

function restoreLiveDataFromAcademicTerm(PDO $pdo, int $termId): void
{
    ensureAcademicTermSystem($pdo);
    if ($termId <= 0) {
        return;
    }

    $restoreOrder = [
        'clubs',
        'students',
        'teachers',
        'bookings',
        'club_attendance',
        'club_reports',
    ];

    foreach ($restoreOrder as $liveTable) {
        $archiveTable = getAcademicTermArchiveTableName($liveTable);
        if (!tableExists($pdo, $archiveTable)) {
            continue;
        }

        $columns = getTableColumns($pdo, $liveTable);
        if (empty($columns)) {
            continue;
        }
        $columnSql = implode(', ', array_map('quoteIdent', $columns));

        $insertSql = "
            INSERT INTO " . quoteIdent($liveTable) . " ({$columnSql})
            SELECT {$columnSql}
            FROM " . quoteIdent($archiveTable) . "
            WHERE term_id = ?
        ";
        $insertStmt = $pdo->prepare($insertSql);
        $insertStmt->execute([$termId]);
    }
}

function seedAcademicTermTeachersFromLiveData(PDO $pdo, int $termId): void
{
    ensureAcademicTermSystem($pdo);
    if ($termId <= 0 || !tableExists($pdo, 'teachers')) {
        return;
    }

    $archiveTable = getAcademicTermArchiveTableName('teachers');
    ensureAcademicTermArchiveTable($pdo, 'teachers');

    $columns = getTableColumns($pdo, 'teachers');
    if (empty($columns)) {
        return;
    }

    $columnSql = implode(', ', array_map('quoteIdent', $columns));
    $selectSql = [];
    foreach ($columns as $column) {
        if ($column === 'club_id') {
            $selectSql[] = 'CAST(0 AS UNSIGNED) AS `club_id`';
            continue;
        }
        $selectSql[] = quoteIdent($column);
    }

    $deleteStmt = $pdo->prepare("DELETE FROM " . quoteIdent($archiveTable) . " WHERE term_id = ?");
    $deleteStmt->execute([$termId]);

    $insertSql = "
        INSERT INTO " . quoteIdent($archiveTable) . " ({$columnSql}, term_id)
        SELECT " . implode(', ', $selectSql) . ", ?
        FROM `teachers`
    ";
    $insertStmt = $pdo->prepare($insertSql);
    $insertStmt->execute([$termId]);
}

function createAcademicTerm(PDO $pdo, int $termNo, int $academicYear): array
{
    ensureAcademicTermSystem($pdo);

    if ($termNo < 1 || $termNo > 3) {
        throw new InvalidArgumentException('term_no must be between 1 and 3');
    }
    if ($academicYear < 2400 || $academicYear > 3000) {
        throw new InvalidArgumentException('academic_year is out of range');
    }

    $termNo = (int)$termNo;
    $academicYear = (int)$academicYear;
    $createdNew = false;
    $pdo->beginTransaction();
    try {
        $pdo->exec("INSERT INTO academic_terms (term_no, academic_year, is_active) VALUES ({$termNo}, {$academicYear}, 0)");
        $termId = (int)$pdo->lastInsertId();
        $createdNew = true;
    } catch (PDOException $e) {
        if ((string)$e->getCode() !== '23000') {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        $termId = (int)$pdo->query("SELECT id FROM academic_terms WHERE term_no = {$termNo} AND academic_year = {$academicYear} LIMIT 1")->fetchColumn();
    }

    $term = getAcademicTermById($pdo, $termId);
    if (!$term) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw new RuntimeException('Unable to create academic term');
    }
    if ($createdNew) {
        seedAcademicTermTeachersFromLiveData($pdo, $termId);
    }
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
    return $term;
}

function findAcademicTermDeletionFallback(PDO $pdo, int $excludeTermId): ?array
{
    ensureAcademicTermSystem($pdo);
    $stmt = $pdo->prepare("
        SELECT id, term_no, academic_year, is_active
        FROM academic_terms
        WHERE id <> ?
        ORDER BY academic_year DESC, term_no DESC, id DESC
        LIMIT 1
    ");
    $stmt->execute([$excludeTermId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    return normalizeAcademicTermRow($row);
}

function deleteAcademicTerm(PDO $pdo, int $termId): array
{
    ensureAcademicTermSystem($pdo);
    if ($termId <= 0) {
        throw new InvalidArgumentException('Invalid term id');
    }

    $term = getAcademicTermById($pdo, $termId);
    if (!$term) {
        throw new InvalidArgumentException('Term not found');
    }

    $allTerms = getAcademicTerms($pdo);
    if (count($allTerms) <= 1) {
        throw new RuntimeException('ไม่สามารถลบภาคเรียนสุดท้ายของระบบได้');
    }

    $active = getActiveAcademicTerm($pdo);
    $isActiveTerm = (int)($active['id'] ?? 0) === $termId;
    $replacementTerm = $isActiveTerm ? findAcademicTermDeletionFallback($pdo, $termId) : null;
    if ($isActiveTerm && !$replacementTerm) {
        throw new RuntimeException('ไม่พบภาคเรียนสำรองสำหรับสลับใช้งาน');
    }

    $switchResult = null;
    if ($isActiveTerm && $replacementTerm) {
        $switchResult = switchActiveAcademicTerm($pdo, (int)$replacementTerm['id']);
    }

    $pdo->beginTransaction();
    try {
        clearArchivedAcademicTermData($pdo, $termId);
        $stmt = $pdo->prepare("DELETE FROM academic_terms WHERE id = ? LIMIT 1");
        $stmt->execute([$termId]);
        if ($stmt->rowCount() <= 0) {
            throw new RuntimeException('ไม่พบภาคเรียนที่ต้องการลบ');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'deleted_term' => $term,
        'deleted_active_term' => $isActiveTerm,
        'replacement_term' => $replacementTerm,
        'switch' => $switchResult,
        'terms' => getAcademicTerms($pdo),
        'active_term' => getActiveAcademicTerm($pdo),
    ];
}

function switchActiveAcademicTerm(PDO $pdo, int $targetTermId): array
{
    ensureAcademicTermSystem($pdo);
    if ($targetTermId <= 0) {
        throw new InvalidArgumentException('Invalid term id');
    }

    $target = getAcademicTermById($pdo, $targetTermId);
    if (!$target) {
        throw new InvalidArgumentException('Term not found');
    }

    $active = getActiveAcademicTerm($pdo);
    $currentTermId = (int)($active['id'] ?? 0);
    if ($currentTermId === $targetTermId) {
        return [
            'switched' => false,
            'version' => getBookingVersion($pdo),
            'active_term' => $target,
        ];
    }

    $pdo->beginTransaction();
    try {
        if ($currentTermId > 0) {
            snapshotLiveDataToAcademicTerm($pdo, $currentTermId);
        }
        clearLiveAcademicTermData($pdo);
        restoreLiveDataFromAcademicTerm($pdo, $targetTermId);

        $pdo->exec("UPDATE academic_terms SET is_active = 0 WHERE is_active <> 0");
        $setStmt = $pdo->prepare("UPDATE academic_terms SET is_active = 1 WHERE id = ?");
        $setStmt->execute([$targetTermId]);

        setActiveTermConfigValue($pdo, $targetTermId);

        $version = bumpBookingVersion($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $target['is_active'] = true;

    return [
        'switched' => true,
        'version' => $version,
        'active_term' => $target,
    ];
}

function clearArchivedAcademicTermData(PDO $pdo, int $termId): void
{
    ensureAcademicTermSystem($pdo);
    if ($termId <= 0) {
        return;
    }

    foreach (getAcademicTermDataTables() as $liveTable) {
        $archiveTable = getAcademicTermArchiveTableName($liveTable);
        if (!tableExists($pdo, $archiveTable)) {
            continue;
        }
        $stmt = $pdo->prepare("DELETE FROM " . quoteIdent($archiveTable) . " WHERE term_id = ?");
        $stmt->execute([$termId]);
    }
}

function resetAcademicTermData(PDO $pdo, int $termId): array
{
    ensureAcademicTermSystem($pdo);
    if ($termId <= 0) {
        throw new InvalidArgumentException('Invalid term id');
    }

    $term = getAcademicTermById($pdo, $termId);
    if (!$term) {
        throw new InvalidArgumentException('Term not found');
    }

    $active = getActiveAcademicTerm($pdo);
    $isActiveTerm = (int)($active['id'] ?? 0) === $termId;

    $pdo->beginTransaction();
    try {
        if ($isActiveTerm) {
            clearLiveAcademicTermData($pdo);
        }
        clearArchivedAcademicTermData($pdo, $termId);

        $version = $isActiveTerm ? bumpBookingVersion($pdo) : getBookingVersion($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'term' => $term,
        'is_active_term' => $isActiveTerm,
        'version' => $version,
    ];
}

function getBookingVersion(PDO $pdo): int
{
    try {
        $stmt = $pdo->prepare("SELECT config_value FROM system_config WHERE config_key = 'booking_version' LIMIT 1");
        $stmt->execute();
        $value = $stmt->fetchColumn();
        if ($value === false) {
            ensureConfigTable($pdo);
            $stmt->execute();
            $value = $stmt->fetchColumn();
        }
        return max(1, (int)$value);
    } catch (PDOException $e) {
        ensureConfigTable($pdo);
        $stmt = $pdo->prepare("SELECT config_value FROM system_config WHERE config_key = 'booking_version' LIMIT 1");
        $stmt->execute();
        $value = $stmt->fetchColumn();
        return max(1, (int)$value);
    }
}

/**
 * เพิ่มเวอร์ชันการจองแบบ atomic และคืนค่าปัจจุบัน
 */
function bumpBookingVersion(PDO $pdo): int
{
    try {
        $pdo->exec("
            INSERT INTO system_config (config_key, config_value)
            VALUES ('booking_version', '1')
            ON DUPLICATE KEY UPDATE config_value = CAST(config_value AS UNSIGNED) + 1
        ");
    } catch (PDOException $e) {
        ensureConfigTable($pdo);
        $pdo->exec("
            INSERT INTO system_config (config_key, config_value)
            VALUES ('booking_version', '1')
            ON DUPLICATE KEY UPDATE config_value = CAST(config_value AS UNSIGNED) + 1
        ");
    }
    return getBookingVersion($pdo);
}

/**
 * Lazy migration: สร้างตาราง clubs ถ้ายังไม่มี
 */
function ensureClubsTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    ensureConfigTable($pdo);
    $alreadyMigrated = getSystemConfigValue($pdo, 'clubs_schema_migrated_v2') === '1';
    if ($alreadyMigrated && tableExists($pdo, 'clubs')) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `clubs` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(191) NOT NULL,
            `description` TEXT,
            `teacher_name` VARCHAR(500) DEFAULT '' COMMENT 'ชื่อครูที่ปรึกษา คั่นด้วย |',
            `place` VARCHAR(191) DEFAULT '',
            `max_seats` INT NOT NULL DEFAULT 20,
            `manual_max_seats` INT NULL DEFAULT NULL,
            `level_required` VARCHAR(50) DEFAULT 'all',
            `is_active` TINYINT(1) DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    if ($alreadyMigrated) {
        return;
    }

    try {
        $columns = $pdo->query("SHOW COLUMNS FROM `clubs`")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columnMap = [];
        foreach ($columns as $col) {
            $columnName = (string)($col['Field'] ?? '');
            if ($columnName !== '') {
                $columnMap[$columnName] = $col;
            }
        }

        if (isset($columnMap['level_required'])) {
            $levelType = strtolower((string)($columnMap['level_required']['Type'] ?? ''));
            $levelDefault = strtolower((string)($columnMap['level_required']['Default'] ?? ''));
            if (strpos($levelType, 'varchar(50)') === false || $levelDefault !== 'all') {
                $pdo->exec("ALTER TABLE `clubs` MODIFY `level_required` VARCHAR(50) DEFAULT 'all'");
            }
        }

        if (isset($columnMap['teacher_name'])) {
            $teacherType = strtolower((string)($columnMap['teacher_name']['Type'] ?? ''));
            $teacherDefault = (string)($columnMap['teacher_name']['Default'] ?? '');
            if (strpos($teacherType, 'varchar(500)') === false || $teacherDefault !== '') {
                $pdo->exec("ALTER TABLE `clubs` MODIFY `teacher_name` VARCHAR(500) DEFAULT ''");
            }
        }

        if (isset($columnMap['max_seats'])) {
            $seatType = strtolower((string)($columnMap['max_seats']['Type'] ?? ''));
            $seatNull = strtoupper((string)($columnMap['max_seats']['Null'] ?? 'YES'));
            $seatDefault = (string)($columnMap['max_seats']['Default'] ?? '');
            if (strpos($seatType, 'int') === false || $seatNull !== 'NO' || $seatDefault !== '20') {
                $pdo->exec("ALTER TABLE `clubs` MODIFY `max_seats` INT NOT NULL DEFAULT 20");
            }
        }

        if (!isset($columnMap['manual_max_seats'])) {
            $pdo->exec("ALTER TABLE `clubs` ADD COLUMN `manual_max_seats` INT NULL DEFAULT NULL AFTER `max_seats`");
        } else {
            $manualSeatType = strtolower((string)($columnMap['manual_max_seats']['Type'] ?? ''));
            $manualSeatNull = strtoupper((string)($columnMap['manual_max_seats']['Null'] ?? 'NO'));
            if (strpos($manualSeatType, 'int') === false || $manualSeatNull !== 'YES') {
                $pdo->exec("ALTER TABLE `clubs` MODIFY `manual_max_seats` INT NULL DEFAULT NULL");
            }
        }
    } catch (\PDOException $e) {
        // ignore
    }

    try {
        $pdo->exec("
            UPDATE clubs c
            LEFT JOIN (
                SELECT club_id, COUNT(*) AS teacher_count
                FROM teachers
                WHERE club_id > 0
                GROUP BY club_id
            ) t ON t.club_id = c.id
            SET c.manual_max_seats = c.max_seats
            WHERE c.manual_max_seats IS NULL
              AND c.max_seats <> COALESCE(t.teacher_count, 0) * " . (int)CLUB_SEATS_PER_TEACHER . "
        ");
        recalculateAllClubCapacities($pdo);
    } catch (\PDOException $e) {
        // ignore
    }

    setSystemConfigValue($pdo, 'clubs_schema_migrated_v1', '1');
    setSystemConfigValue($pdo, 'clubs_schema_migrated_v2', '1');
}

/**
 * Default place list for club activities.
 */
function getDefaultClubPlaces(): array
{
    $raw = <<<'TXT'
ห้อง 111
ห้อง 112
ห้อง 113
ห้อง 114
ห้อง 115
ห้อง 116
ห้อง 121
ห้อง 122
ห้อง 123
ห้อง 124
ห้อง 125
ห้อง 126
ห้อง 131
ห้อง 132
ห้อง 133
ห้อง 134
ห้อง 135
ห้อง 136
ห้อง 141
ห้อง 142
ห้อง 143
ห้อง 144
ห้อง 145
ห้อง 146
ห้อง 211
ห้อง 222
ห้อง 223
ห้อง 214
ห้อง 215
ห้อง 216
ห้อง 221
ห้อง 222
ห้อง 223
ห้อง 224
ห้อง 225
ห้อง 226
ห้อง 231
ห้อง 232
ห้อง 233
ห้อง 234
ห้อง 235
ห้อง 236
ห้อง 311
ห้อง 312
ห้อง 313
ห้อง 314
ห้อง 315
ห้อง 316
ห้อง 321
ห้อง 322
ห้อง 323
ห้อง 324
ห้อง 325
ห้อง 326
ห้อง 331
ห้อง 332
ห้อง 333
ห้อง 334
ห้อง 335
ห้อง 336
ห้อง 341
ห้อง 342
ห้อง 343
ห้อง 344
ห้อง 345
ห้อง 346
ห้อง 411
ห้อง 412
ห้อง 413
ห้อง 414
ห้อง 415
ห้อง 416
ห้อง 417
ห้อง 421
ห้อง 422
ห้อง 423
ห้อง 424
ห้อง 425
ห้อง 426
ห้อง 427
ห้อง 431
ห้อง 432
ห้อง 433
ห้อง 434
ห้อง 435
ห้อง 436
ห้อง 437
ห้อง 441
ห้อง 442
ห้อง 443
ห้อง 444
ห้อง 445
ห้อง 446
ห้อง 447
ห้อง 521
ห้อง 522
ห้อง 523
ห้อง 524
ห้อง 525
ห้อง 526
ห้อง 531
ห้อง 532
ห้อง 533
ห้อง 534
ห้อง 535
ห้อง 536
ห้อง 541
ห้อง 542
ห้อง 543
ห้อง 544
ห้อง 545
ห้อง 546
ห้อง 1021
ห้อง 1022
ห้อง 1023
ห้อง 1024
ห้อง 1025
ห้อง 1026
ห้อง 1027
ห้อง 1028
ห้อง 1031
ห้อง 1032
ห้อง 1033
ห้อง 1034
ห้อง 1035
ห้อง 1036
ห้อง 1037
ห้อง 1038
ห้อง 1041
ห้อง 1042
ห้อง 1043
ห้อง 1044
ห้อง 1045
ห้อง 1046
ห้อง 1047
ห้อง 1048
ห้อง 1121
ห้อง 1122
ห้อง Conference
ห้องประชุมย่าชื่น
ห้องศาสตร์พระราชา
ห้องสมุด
ห้อง HCEC
ห้อง Home Theatre
ห้องคหกรรม
ห้องพยาบาล
ห้องเกษตร
อาคารอุตสาหกรรม
ห้องสวัสดิการ
ห้องอาหารครู
ห้องปฏิบัติการคอมพิวเตอร์ 1
ห้องปฏิบัติการคอมพิวเตอร์ 2
ห้องปฏิบัติการคอมพิวเตอร์ 3
ห้องปฏิบัติการคอมพิวเตอร์ 4
ห้องปฏิบัติการคอมพิวเตอร์ 5
ห้องปฏิบัติการคอมพิวเตอร์ 6
ห้องพักครูคอมพิวเตอร์
ห้องนาฏลีลา
ห้องดนตรีลูกทุ่ง
ห้องสำนักงานผู้อำนวยการ
ห้องงบประมาณ
ห้องธุรการและสารบรรณ
ห้องบุคคล
ห้องทะเบียน
ห้องอัดสำเนา
ห้องวิชาการ
ห้องประชุมยูงทอง
ศูนย์การเรียนรู้วัฒนธรรม
ห้องประชาสัมพันธ์
ป้อมยาม
ห้องโสตทัศนศึกษา
โรงยิมเนเซียมอาคาร 9
โรงยิมเนเซียมอาคาร 8
อาคาร 11
โรงอาหาร
ห้องพื้นฐานวิศวกรรม อาคาร 11
อาคารเกียรติยศ
ห้องภูมิปัญญาท้องถิ่น
ห้อง 1123
TXT;

    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
    $places = [];
    $seen = [];
    foreach ($lines as $line) {
        $name = trim($line);
        if ($name === '' || isset($seen[$name])) {
            continue;
        }
        $seen[$name] = true;
        $places[] = $name;
    }
    return $places;
}

/**
 * Lazy migration: create place master table and seed defaults.
 */
function ensurePlacesTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $tableExists = false;
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'club_places'");
        $tableExists = (bool)$stmt->fetchColumn();
    } catch (PDOException $e) {
        // ignore and treat as not exists
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `club_places` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `place_name` VARCHAR(191) NOT NULL UNIQUE,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Seed default places only on first table creation.
    if (!$tableExists) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO club_places (place_name, is_active) VALUES (?, 1)");
        foreach (getDefaultClubPlaces() as $placeName) {
            $stmt->execute([$placeName]);
        }
    }
}

/**
 * Lazy migration: map clubs to multiple places.
 * - one place can belong to only one club at a time
 * - one club can have multiple places
 */
function ensureClubPlaceAssignmentsTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    ensureClubsTable($pdo);
    ensurePlacesTable($pdo);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `club_place_assignments` (
            `club_id` INT UNSIGNED NOT NULL,
            `place_id` INT UNSIGNED NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`club_id`, `place_id`),
            UNIQUE KEY `uniq_club_place_assignments_place` (`place_id`),
            KEY `idx_club_place_assignments_club` (`club_id`),
            CONSTRAINT `fk_club_place_assignments_club`
                FOREIGN KEY (`club_id`) REFERENCES `clubs`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_club_place_assignments_place`
                FOREIGN KEY (`place_id`) REFERENCES `club_places`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Backfill legacy single-place data to mapping table.
    try {
        $pdo->exec("
            INSERT IGNORE INTO club_place_assignments (club_id, place_id)
            SELECT c.id, c.place_id
            FROM clubs c
            WHERE c.place_id IS NOT NULL
              AND c.place_id > 0
        ");
    } catch (PDOException $e) {
        // ignore backfill errors; table remains usable
    }
}

/**
 * Lazy migration: add club owner/place columns.
 */
function ensureClubOwnershipSchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    ensureConfigTable($pdo);
    ensureClubsTable($pdo);
    ensurePlacesTable($pdo);
    ensureClubPlaceAssignmentsTable($pdo);

    if (getSystemConfigValue($pdo, 'club_ownership_schema_migrated_v1') === '1') {
        return;
    }

    $columns = $pdo->query("SHOW COLUMNS FROM clubs")->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('created_by_teacher_id', $columns, true)) {
        try {
            $pdo->exec("ALTER TABLE clubs ADD COLUMN created_by_teacher_id INT UNSIGNED NULL AFTER teacher_name");
        } catch (PDOException $e) {
            // ignore
        }
    }

    if (!in_array('place_id', $columns, true)) {
        try {
            $pdo->exec("ALTER TABLE clubs ADD COLUMN place_id INT UNSIGNED NULL AFTER place");
        } catch (PDOException $e) {
            // ignore
        }
    }

    try {
        $idx = $pdo->query("SHOW INDEX FROM clubs WHERE Key_name = 'idx_clubs_created_by_teacher'")->fetchAll();
        if (empty($idx)) {
            $pdo->exec("ALTER TABLE clubs ADD INDEX idx_clubs_created_by_teacher (created_by_teacher_id)");
        }
    } catch (PDOException $e) {
        // ignore
    }

    try {
        $idx = $pdo->query("SHOW INDEX FROM clubs WHERE Key_name = 'idx_clubs_place_id'")->fetchAll();
        if (empty($idx)) {
            $pdo->exec("ALTER TABLE clubs ADD INDEX idx_clubs_place_id (place_id)");
        }
    } catch (PDOException $e) {
        // ignore
    }

    try {
        $pdo->exec("
            UPDATE clubs c
            LEFT JOIN club_places p ON p.place_name = c.place
            SET c.place_id = p.id
            WHERE c.place_id IS NULL
              AND COALESCE(c.place, '') <> ''
        ");
    } catch (PDOException $e) {
        // ignore
    }

    try {
        $pdo->exec("
            UPDATE clubs c
            JOIN club_places p ON p.id = c.place_id
            SET c.place = p.place_name
            WHERE COALESCE(c.place, '') = ''
        ");
    } catch (PDOException $e) {
        // ignore
    }

    setSystemConfigValue($pdo, 'club_ownership_schema_migrated_v1', '1');
}

/**
 * Split teacher names stored as "name1|name2" or comma separated text.
 *
 * @return array<int, string>
 */
function getClubTeacherNames(string $rawTeacherNames): array
{
    $parts = preg_split('/[|,]/u', normalizeUtf8String($rawTeacherNames)) ?: [];
    $parts = array_map(
        static fn($name): string => trim(normalizeUtf8String((string)$name)),
        $parts
    );

    return array_values(array_filter($parts, static fn($name): bool => $name !== ''));
}

function formatClubLevelRequirementLabel(string $rawLevel): string
{
    $value = trim(normalizeUtf8String($rawLevel));
    if ($value === '' || strtolower($value) === 'all') {
        return 'ทุกระดับชั้น';
    }

    $tokens = preg_split('/[|,\/;]/u', $value) ?: [];
    $map = [
        'm1' => 'ม.1',
        'm2' => 'ม.2',
        'm3' => 'ม.3',
        'm4' => 'ม.4',
        'm5' => 'ม.5',
        'm6' => 'ม.6',
        'ม.1' => 'ม.1',
        'ม.2' => 'ม.2',
        'ม.3' => 'ม.3',
        'ม.4' => 'ม.4',
        'ม.5' => 'ม.5',
        'ม.6' => 'ม.6',
    ];

    $levels = [];
    foreach ($tokens as $token) {
        $normalized = strtolower(trim((string)$token));
        $normalized = preg_replace('/\s+/u', '', $normalized) ?? $normalized;
        if ($normalized === '') {
            continue;
        }
        $levels[] = $map[$normalized] ?? trim((string)$token);
    }

    $levels = array_values(array_unique(array_filter($levels, static fn($level): bool => $level !== '')));
    if (empty($levels)) {
        return 'ทุกระดับชั้น';
    }

    return implode(', ', $levels);
}

/**
 * Normalize a raw club row for public pages.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function buildPublicClubData(array $row): array
{
    $maxSeats = max(0, (int)($row['max_seats'] ?? 0));
    $studentCount = max(0, (int)($row['student_count'] ?? 0));
    if ($maxSeats > 0 && $studentCount > $maxSeats) {
        $studentCount = $maxSeats;
    }

    $teacherNames = getClubTeacherNames((string)($row['teacher_name'] ?? ''));
    $levelRequired = (string)($row['level_required'] ?? 'all');
    $place = trim(normalizeUtf8String((string)($row['place'] ?? '')));

    return [
        'id' => (int)($row['id'] ?? 0),
        'name' => trim(normalizeUtf8String((string)($row['name'] ?? ''))),
        'description' => trim(normalizeUtf8String((string)($row['description'] ?? ''))),
        'teacher_name' => implode(' | ', $teacherNames),
        'teacher_names' => $teacherNames,
        'place' => $place !== '' ? $place : '-',
        'max_seats' => $maxSeats,
        'student_count' => $studentCount,
        'available_seats' => max(0, $maxSeats - $studentCount),
        'is_full' => $maxSeats > 0 && $studentCount >= $maxSeats,
        'level_required' => $levelRequired,
        'level_label' => formatClubLevelRequirementLabel($levelRequired),
        'created_at' => (string)($row['created_at'] ?? ''),
    ];
}

/**
 * @return array<int, array<string, mixed>>
 */
function getPublicActiveClubs(PDO $pdo): array
{
    ensureClubOwnershipSchema($pdo);

    $stmt = $pdo->query("
        SELECT
            c.id,
            c.name,
            c.description,
            c.teacher_name,
            COALESCE(NULLIF(cp.place_name, ''), NULLIF(c.place, ''), '') AS place,
            c.max_seats,
            c.level_required,
            c.is_active,
            c.created_at,
            COALESCE(b.booking_count, 0) AS student_count
        FROM clubs c
        LEFT JOIN club_places cp ON cp.id = c.place_id
        LEFT JOIN (
            SELECT table_id AS club_id, COUNT(*) AS booking_count
            FROM bookings
            GROUP BY table_id
        ) b ON b.club_id = c.id
        WHERE c.is_active = 1
        ORDER BY c.id ASC
    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $clubs = [];
    foreach ($rows as $row) {
        $clubs[] = buildPublicClubData($row);
    }

    return $clubs;
}

/**
 * @return array<string, mixed>|null
 */
function getPublicClubById(PDO $pdo, int $clubId): ?array
{
    ensureClubOwnershipSchema($pdo);

    if ($clubId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT
            c.id,
            c.name,
            c.description,
            c.teacher_name,
            COALESCE(NULLIF(cp.place_name, ''), NULLIF(c.place, ''), '') AS place,
            c.max_seats,
            c.level_required,
            c.is_active,
            c.created_at,
            COALESCE(b.booking_count, 0) AS student_count
        FROM clubs c
        LEFT JOIN club_places cp ON cp.id = c.place_id
        LEFT JOIN (
            SELECT table_id AS club_id, COUNT(*) AS booking_count
            FROM bookings
            GROUP BY table_id
        ) b ON b.club_id = c.id
        WHERE c.id = ?
          AND c.is_active = 1
        LIMIT 1
    ");
    $stmt->execute([$clubId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return null;
    }

    return buildPublicClubData($row);
}

/**
 * Resolve place_id/place_name for club records.
 */
function resolveClubPlace(PDO $pdo, int $placeId = 0, string $placeName = ''): array
{
    ensurePlacesTable($pdo);

    $placeName = trim($placeName);
    if ($placeId > 0) {
        $stmt = $pdo->prepare("SELECT id, place_name FROM club_places WHERE id = ?");
        $stmt->execute([$placeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return [
                'place_id' => (int)$row['id'],
                'place_name' => (string)$row['place_name'],
            ];
        }
    }

    if ($placeName === '') {
        return [
            'place_id' => null,
            'place_name' => '',
        ];
    }

    $stmt = $pdo->prepare("SELECT id, place_name FROM club_places WHERE place_name = ? LIMIT 1");
    $stmt->execute([$placeName]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return [
            'place_id' => (int)$row['id'],
            'place_name' => (string)$row['place_name'],
        ];
    }

    $stmt = $pdo->prepare("INSERT INTO club_places (place_name, is_active) VALUES (?, 1)");
    $stmt->execute([$placeName]);

    return [
        'place_id' => (int)$pdo->lastInsertId(),
        'place_name' => $placeName,
    ];
}

function normalizeClubPlaceIds($placeIds): array
{
    if (!is_array($placeIds)) {
        return [];
    }
    return array_values(array_unique(array_filter(array_map('intval', $placeIds), static fn($id) => $id > 0)));
}

function getClubPlaceLimitByTeacherCount(int $teacherCount): int
{
    $safeCount = max(1, $teacherCount);
    return max(1, min(3, $safeCount));
}

/**
 * @return array<int, array{id:int, place_name:string}>
 */
function getClubAssignedPlaceRows(PDO $pdo, int $clubId): array
{
    if ($clubId <= 0) {
        return [];
    }
    ensureClubPlaceAssignmentsTable($pdo);
    $stmt = $pdo->prepare("
        SELECT p.id, p.place_name
        FROM club_place_assignments a
        INNER JOIN club_places p ON p.id = a.place_id
        WHERE a.club_id = ?
        ORDER BY a.created_at ASC, p.id ASC
    ");
    $stmt->execute([$clubId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return array_map(static fn($row) => [
        'id' => (int)($row['id'] ?? 0),
        'place_name' => (string)($row['place_name'] ?? ''),
    ], $rows);
}

/**
 * @return int[]
 */
function getClubAssignedPlaceIds(PDO $pdo, int $clubId): array
{
    $rows = getClubAssignedPlaceRows($pdo, $clubId);
    return array_values(array_map(static fn($row) => (int)$row['id'], $rows));
}

function buildClubPlaceDisplay(array $placeNames): string
{
    $clean = array_values(array_filter(array_map(static fn($name) => trim((string)$name), $placeNames), static fn($name) => $name !== ''));
    return implode(' | ', $clean);
}

/**
 * Sync selected places of a club and keep legacy columns (`clubs.place`, `clubs.place_id`) updated.
 *
 * @return array{
 *   place_ids:int[],
 *   place_names:string[],
 *   primary_place_id:?int,
 *   place_display:string
 * }
 */
function syncClubPlaceAssignments(PDO $pdo, int $clubId, array $placeIds): array
{
    if ($clubId <= 0) {
        throw new Exception('Invalid club id for place assignment');
    }

    ensureClubPlaceAssignmentsTable($pdo);
    $placeIds = normalizeClubPlaceIds($placeIds);

    if (empty($placeIds)) {
        $stmt = $pdo->prepare("DELETE FROM club_place_assignments WHERE club_id = ?");
        $stmt->execute([$clubId]);

        $stmt = $pdo->prepare("UPDATE clubs SET place = '', place_id = NULL WHERE id = ?");
        $stmt->execute([$clubId]);

        return [
            'place_ids' => [],
            'place_names' => [],
            'primary_place_id' => null,
            'place_display' => '',
        ];
    }

    $placeholders = implode(',', array_fill(0, count($placeIds), '?'));
    $stmt = $pdo->prepare("SELECT id, place_name FROM club_places WHERE id IN ($placeholders)");
    $stmt->execute($placeIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (count($rows) !== count($placeIds)) {
        throw new Exception('พบห้องเรียนที่เลือกไม่ครบในระบบ');
    }

    $placeNameById = [];
    foreach ($rows as $row) {
        $placeNameById[(int)$row['id']] = (string)$row['place_name'];
    }

    // Lock target places to avoid race in concurrent setup.
    $stmt = $pdo->prepare("SELECT place_id, club_id FROM club_place_assignments WHERE place_id IN ($placeholders) FOR UPDATE");
    $stmt->execute($placeIds);
    $locks = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($locks as $lockRow) {
        $lockedPlaceId = (int)($lockRow['place_id'] ?? 0);
        $ownerClubId = (int)($lockRow['club_id'] ?? 0);
        if ($ownerClubId > 0 && $ownerClubId !== $clubId) {
            $lockedPlaceName = $placeNameById[$lockedPlaceId] ?? ('#' . $lockedPlaceId);
            throw new Exception('ห้อง "' . $lockedPlaceName . '" ถูกใช้งานโดยชุมนุมอื่นแล้ว');
        }
    }

    // Replace club assignments in this transaction.
    $stmt = $pdo->prepare("DELETE FROM club_place_assignments WHERE club_id = ?");
    $stmt->execute([$clubId]);

    $insertStmt = $pdo->prepare("INSERT INTO club_place_assignments (club_id, place_id) VALUES (?, ?)");
    foreach ($placeIds as $placeId) {
        try {
            $insertStmt->execute([$clubId, $placeId]);
        } catch (PDOException $e) {
            if ((int)$e->getCode() === 23000) {
                $name = $placeNameById[$placeId] ?? ('#' . $placeId);
                throw new Exception('ห้อง "' . $name . '" ถูกเลือกไปแล้ว กรุณาเลือกห้องอื่น');
            }
            throw $e;
        }
    }

    $placeNames = array_map(static fn($id) => $placeNameById[$id] ?? '', $placeIds);
    $placeDisplay = buildClubPlaceDisplay($placeNames);
    $primaryPlaceId = $placeIds[0] ?? null;

    $stmt = $pdo->prepare("UPDATE clubs SET place = ?, place_id = ? WHERE id = ?");
    $stmt->execute([$placeDisplay, $primaryPlaceId, $clubId]);

    return [
        'place_ids' => $placeIds,
        'place_names' => $placeNames,
        'primary_place_id' => $primaryPlaceId,
        'place_display' => $placeDisplay,
    ];
}

function calculateClubMaxSeatsByTeacherCount(int $teacherCount): int
{
    $teacherCount = max(0, $teacherCount);
    if ($teacherCount <= 0) {
        return 0;
    }
    if ($teacherCount === 1) {
        return (int)CLUB_SINGLE_TEACHER_SEATS;
    }

    return $teacherCount * (int)CLUB_SEATS_PER_TEACHER;
}

function resolveClubMaxSeatsValue(?int $manualMaxSeats, int $teacherCount): int
{
    if ($manualMaxSeats !== null) {
        return max(0, $manualMaxSeats);
    }

    return calculateClubMaxSeatsByTeacherCount($teacherCount);
}

function recalculateClubCapacity(PDO $pdo, int $clubId): int
{
    if ($clubId <= 0) {
        return 0;
    }

    ensureClubsTable($pdo);

    $stmt = $pdo->prepare("SELECT manual_max_seats FROM clubs WHERE id = ? LIMIT 1");
    $stmt->execute([$clubId]);
    $club = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$club) {
        return 0;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM teachers WHERE club_id = ?");
    $stmt->execute([$clubId]);
    $teacherCount = (int)$stmt->fetchColumn();
    $manualMaxSeats = array_key_exists('manual_max_seats', $club) && $club['manual_max_seats'] !== null
        ? (int)$club['manual_max_seats']
        : null;
    $maxSeats = resolveClubMaxSeatsValue($manualMaxSeats, $teacherCount);

    $stmt = $pdo->prepare("UPDATE clubs SET max_seats = ? WHERE id = ?");
    $stmt->execute([$maxSeats, $clubId]);

    return $maxSeats;
}

function recalculateAllClubCapacities(PDO $pdo): void
{
    ensureClubsTable($pdo);
    $pdo->exec("
        UPDATE clubs c
        LEFT JOIN (
            SELECT club_id, COUNT(*) AS teacher_count
            FROM teachers
            WHERE club_id > 0
            GROUP BY club_id
        ) t ON t.club_id = c.id
        SET c.max_seats = CASE
            WHEN c.manual_max_seats IS NOT NULL THEN GREATEST(c.manual_max_seats, 0)
            WHEN COALESCE(t.teacher_count, 0) = 1 THEN " . (int)CLUB_SINGLE_TEACHER_SEATS . "
            ELSE COALESCE(t.teacher_count, 0) * " . (int)CLUB_SEATS_PER_TEACHER . "
        END
    ");
}
function ensureStudentSchemaUpdated(PDO $pdo): void
{
    static $checked = false;
    if ($checked)
        return;
    $checked = true;

    $hasColumn = static function (string $column) use ($pdo): bool {
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM students LIKE " . $pdo->quote($column))->fetchAll();
            return count($cols) > 0;
        } catch (PDOException $e) {
            return false;
        }
    };
    $hasIndex = static function (string $indexName) use ($pdo): bool {
        try {
            $rows = $pdo->query("SHOW INDEX FROM students WHERE Key_name = " . $pdo->quote($indexName))->fetchAll();
            return count($rows) > 0;
        } catch (PDOException $e) {
            return false;
        }
    };

    if ($hasColumn('card_id') && !$hasColumn('citizen_id')) {
        try {
            $pdo->exec("ALTER TABLE `students` CHANGE `card_id` `citizen_id` VARCHAR(13) NOT NULL COMMENT 'เลขประจำตัวประชาชน'");
        } catch (PDOException $e) {
            // ignore and continue
        }
    }

    if (!$hasColumn('citizen_id')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD COLUMN `citizen_id` VARCHAR(13) NOT NULL DEFAULT '' COMMENT 'เลขประจำตัวประชาชน' AFTER `student_id`");
        } catch (PDOException $e) {
            // ignore
        }
    }

    if (!$hasColumn('gender')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD COLUMN `gender` ENUM('male','female') NOT NULL DEFAULT 'male' COMMENT 'เพศ' AFTER `prefix`");
        } catch (PDOException $e) {
            // ignore
        }
    }

    if (!$hasColumn('status')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD COLUMN `status` ENUM('active','moved_in','moved_out','resigned','graduated') NOT NULL DEFAULT 'active' COMMENT 'สถานะนักเรียน' AFTER `gender`");
        } catch (PDOException $e) {
            // ignore
        }
    }

    if (!$hasColumn('entry_date')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD COLUMN `entry_date` DATE NULL DEFAULT NULL COMMENT 'วันที่เริ่มนับเลขที่' AFTER `status`");
        } catch (PDOException $e) {
            // ignore
        }
    }

    if (!$hasColumn('created_at')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD COLUMN `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP AFTER `number`");
        } catch (PDOException $e) {
            // ignore
        }
    }

    try {
        $pdo->exec("ALTER TABLE `students` MODIFY `level` VARCHAR(10) NOT NULL COMMENT 'ระดับชั้น'");
    } catch (PDOException $e) {
        // ignore
    }

    try {
        $pdo->exec("ALTER TABLE `students` MODIFY `number` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'เลขที่'");
    } catch (PDOException $e) {
        // ignore
    }

    if (!$hasIndex('idx_status')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD INDEX `idx_status` (`status`)");
        } catch (PDOException $e) {
            // ignore
        }
    }
    if (!$hasIndex('idx_gender')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD INDEX `idx_gender` (`gender`)");
        } catch (PDOException $e) {
            // ignore
        }
    }
    if (!$hasIndex('idx_entry_date')) {
        try {
            $pdo->exec("ALTER TABLE `students` ADD INDEX `idx_entry_date` (`entry_date`)");
        } catch (PDOException $e) {
            // ignore
        }
    }

    // Backfill/normalize existing rows for compatibility.
    $stmt = $pdo->query("SELECT student_id, prefix, gender, status, entry_date, created_at FROM students");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (!empty($rows)) {
        $updateStmt = $pdo->prepare("
            UPDATE students
            SET prefix = ?, gender = ?, status = ?, entry_date = ?
            WHERE student_id = ?
        ");

        foreach ($rows as $row) {
            $studentId = trim((string)($row['student_id'] ?? ''));
            if ($studentId === '') {
                continue;
            }

            $rawPrefix = (string)($row['prefix'] ?? '');
            $rawGender = (string)($row['gender'] ?? '');
            $rawStatus = (string)($row['status'] ?? 'active');

            $prefix = normalizeStudentPrefix($rawPrefix);
            $gender = normalizeStudentGender($rawGender, $prefix);
            $status = normalizeStudentStatus($rawStatus);
            $entryDate = normalizeDateYmd((string)($row['entry_date'] ?? ''));
            $createdAt = (string)($row['created_at'] ?? '');
            if ($entryDate === null && $status === 'moved_in') {
                $entryDate = normalizeDateYmd($createdAt) ?? date('Y-m-d');
            }

            $currentEntryDate = normalizeDateYmd((string)($row['entry_date'] ?? ''));
            if (
                $prefix !== $rawPrefix
                || $gender !== $rawGender
                || $status !== $rawStatus
                || $entryDate !== $currentEntryDate
            ) {
                $updateStmt->execute([$prefix, $gender, $status, $entryDate, $studentId]);
            }
        }
    }
}

/**
 * Lazy migration: อัปเดต schema ของ teachers table
 * - เพิ่ม username, password_hash
 * - เปลี่ยน table_id -> club_id (semantic rename)
 * - เพิ่ม tc_id, tc_citizen_id
 */
function ensureTeacherSchemaUpdated(PDO $pdo): void
{
    // 1. Rename table_id -> club_id (if table_id exists and club_id does not)
    // Check columns
    $stmt = $pdo->query("SHOW COLUMNS FROM teachers");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (in_array('table_id', $columns) && !in_array('club_id', $columns)) {
        try {
            $pdo->exec("ALTER TABLE teachers CHANGE table_id club_id INT UNSIGNED NOT NULL COMMENT 'รหัสชุมนุม'");
        }
        catch (PDOException $e) {
        // ignore if error
        }
    }

    // 2. Add username (if not exists)
    if (!in_array('username', $columns)) {
        try {
            $pdo->exec("ALTER TABLE `teachers` ADD COLUMN `username` VARCHAR(50) NULL UNIQUE AFTER `id`");
        }
        catch (PDOException $e) {
        }
    }

    // 3. Add password_hash (if not exists)
    if (!in_array('password_hash', $columns)) {
        try {
            $pdo->exec("ALTER TABLE `teachers` ADD COLUMN `password_hash` VARCHAR(255) NULL AFTER `username`");
            $defaultPass = password_hash('teacher1234', PASSWORD_DEFAULT);
            $pdo->exec("UPDATE `teachers` SET `password_hash` = '$defaultPass' WHERE `password_hash` IS NULL");
        }
        catch (PDOException $e) {
        }
    }

    // 4. Add tc_id (รหัสประจำตัวครู — ใช้เป็น username)
    if (!in_array('tc_id', $columns)) {
        try {
            $pdo->exec("ALTER TABLE `teachers` ADD COLUMN `tc_id` VARCHAR(20) NULL AFTER `id`");
            // Auto-fill tc_id จาก username สำหรับข้อมูลเดิม
            $pdo->exec("UPDATE `teachers` SET `tc_id` = `username` WHERE `tc_id` IS NULL AND `username` IS NOT NULL");
            // สำหรับ row ที่ยังไม่มี tc_id ให้ใช้ id เป็น fallback
            $pdo->exec("UPDATE `teachers` SET `tc_id` = CONCAT('TC', LPAD(id, 5, '0')) WHERE `tc_id` IS NULL");
            // เพิ่ม unique index
            try {
                $pdo->exec("ALTER TABLE `teachers` ADD UNIQUE INDEX `idx_tc_id` (`tc_id`)");
            } catch (PDOException $e) { /* ignore if already exists */ }
        }
        catch (PDOException $e) {
        }
    }

    // 5. Add tc_citizen_id (เลขประจำตัวประชาชนครู — ใช้เป็น password)
    if (!in_array('tc_citizen_id', $columns)) {
        try {
            $pdo->exec("ALTER TABLE `teachers` ADD COLUMN `tc_citizen_id` VARCHAR(13) NOT NULL DEFAULT '' COMMENT 'เลขประจำตัวประชาชนครู' AFTER `tc_id`");
        }
        catch (PDOException $e) {
        }
    }
}

/**
 * Lazy Data Sync: สร้างข้อมูล Teachers จาก Clubs (Mockup)
 * - สร้าง user ครูตามจำนวนชุมนุม
 * - username: teacher_{club_id}
 * - password: 1234
 */
/**
 * Lazy migration: สร้างตารางหลักอื่นๆ (admins, students, bookings, teachers, csrf_tokens)
 * รับประกันว่ามีตารางครบถ้วนก่อนใช้งาน
 */
function ensureCoreSchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked)
        return;
    $checked = true;

    // 1. admins
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `admins` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(50) NOT NULL UNIQUE,
            `password_hash` VARCHAR(255) NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    // Insert default admin if empty
    if ($pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn() == 0) {
        $pass = password_hash('admin', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO admins (username, password_hash) VALUES ('admin', ?)");
        $stmt->execute([$pass]);
    }

    // 2. students
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `students` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `student_id` VARCHAR(10) NOT NULL UNIQUE COMMENT 'เลขประจำตัวนักเรียน',
            `citizen_id` VARCHAR(13) NOT NULL COMMENT 'เลขประจำตัวประชาชน',
            `prefix` VARCHAR(20) NOT NULL COMMENT 'คำนำหน้า',
            `gender` ENUM('male','female') NOT NULL DEFAULT 'male' COMMENT 'เพศ',
            `status` ENUM('active','moved_in','moved_out','resigned','graduated') NOT NULL DEFAULT 'active' COMMENT 'สถานะนักเรียน',
            `entry_date` DATE NULL DEFAULT NULL COMMENT 'วันที่เริ่มนับเลขที่',
            `name` VARCHAR(100) NOT NULL COMMENT 'ชื่อ-สกุล',
            `level` ENUM('ม.1','ม.2','ม.3','ม.4','ม.5','ม.6') NOT NULL COMMENT 'ระดับชั้น',
            `room` TINYINT UNSIGNED NOT NULL COMMENT 'ห้อง',
            `number` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'เลขที่',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_level` (`level`),
            INDEX `idx_room` (`level`, `room`),
            INDEX `idx_status` (`status`),
            INDEX `idx_gender` (`gender`),
            INDEX `idx_entry_date` (`entry_date`),
            INDEX `idx_name` (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 3. bookings
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `bookings` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `student_id` VARCHAR(10) NOT NULL UNIQUE COMMENT 'FK -> students.student_id',
            `table_id` INT UNSIGNED NOT NULL COMMENT 'หมายเลขโต๊ะภายในระบบ',
            `booked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_table` (`table_id`),
            CONSTRAINT `fk_booking_student` FOREIGN KEY (`student_id`)
                REFERENCES `students`(`student_id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 4. teachers
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `teachers` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `tc_id` VARCHAR(20) NULL UNIQUE COMMENT 'รหัสประจำตัวครู (ใช้เป็น username)',
            `tc_citizen_id` VARCHAR(13) NOT NULL DEFAULT '' COMMENT 'เลขประจำตัวประชาชนครู (ใช้เป็น password)',
            `name` VARCHAR(100) NOT NULL COMMENT 'ชื่อครู',
            `username` VARCHAR(50) NULL UNIQUE,
            `password_hash` VARCHAR(255) NULL,
            `club_id` INT UNSIGNED NOT NULL COMMENT 'รหัสชุมนุม',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_club` (`club_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 5. csrf_tokens
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `csrf_tokens` (
            `token` VARCHAR(64) NOT NULL PRIMARY KEY,
            `session_id` VARCHAR(128) NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_session` (`session_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

function ensureAttendanceSchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    ensureConfigTable($pdo);
    $alreadyMigrated = getSystemConfigValue($pdo, 'attendance_schema_migrated_v2') === '1';
    if ($alreadyMigrated && tableExists($pdo, 'club_attendance') && tableExists($pdo, 'club_reports')) {
        return;
    }

    // 1. club_attendance
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `club_attendance` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `club_id` INT UNSIGNED NOT NULL,
            `student_id` VARCHAR(10) NOT NULL,
            `week_no` TINYINT UNSIGNED NOT NULL,
            `attendance_date` DATE NULL,
            `status` ENUM('present', 'absent', 'leave', 'late') NOT NULL DEFAULT 'present',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_club_week` (`club_id`, `week_no`),
            INDEX `idx_club_date` (`club_id`, `attendance_date`),
            INDEX `idx_club_student_date` (`club_id`, `student_id`, `attendance_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 2. club_reports
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `club_reports` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `club_id` INT UNSIGNED NOT NULL,
            `week_no` TINYINT UNSIGNED NOT NULL,
            `activity_date` DATE NULL,
            `image1_path` VARCHAR(255) NULL,
            `image2_path` VARCHAR(255) NULL,
            `notes` TEXT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_report_week` (`club_id`, `week_no`),
            INDEX `idx_report_date` (`club_id`, `activity_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    if ($alreadyMigrated) {
        return;
    }

    // Lazy migration: add attendance_date if missing
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM club_attendance LIKE 'attendance_date'")->fetchAll();
        if (empty($cols)) {
            $pdo->exec("ALTER TABLE `club_attendance` ADD COLUMN `attendance_date` DATE NULL AFTER `week_no`");
            $pdo->exec("ALTER TABLE `club_attendance` ADD INDEX `idx_club_date` (`club_id`, `attendance_date`)");
        }
    } catch (Throwable $e) {
        // ignore migration errors to avoid breaking runtime
    }

    // Lazy migration: add activity_date if missing
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM club_reports LIKE 'activity_date'")->fetchAll();
        if (empty($cols)) {
            $pdo->exec("ALTER TABLE `club_reports` ADD COLUMN `activity_date` DATE NULL AFTER `week_no`");
            $pdo->exec("ALTER TABLE `club_reports` ADD INDEX `idx_report_date` (`club_id`, `activity_date`)");
        }
    } catch (Throwable $e) {
        // ignore migration errors to avoid breaking runtime
    }

    // Backfill date columns for old rows
    try {
        $hasNullDate = $pdo->query("SELECT 1 FROM `club_attendance` WHERE `attendance_date` IS NULL LIMIT 1")->fetchColumn();
        if ($hasNullDate !== false) {
            $pdo->exec("
                UPDATE `club_attendance`
                SET `attendance_date` = COALESCE(`attendance_date`, DATE(`created_at`), CURDATE())
                WHERE `attendance_date` IS NULL
            ");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }
    try {
        $hasNullDate = $pdo->query("SELECT 1 FROM `club_reports` WHERE `activity_date` IS NULL LIMIT 1")->fetchColumn();
        if ($hasNullDate !== false) {
            $pdo->exec("
                UPDATE `club_reports`
                SET `activity_date` = COALESCE(`activity_date`, DATE(`created_at`), CURDATE())
                WHERE `activity_date` IS NULL
            ");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }

    // Keep week_no aligned with date for legacy compatibility
    try {
        $hasZeroWeek = $pdo->query("SELECT 1 FROM `club_attendance` WHERE `week_no` = 0 LIMIT 1")->fetchColumn();
        if ($hasZeroWeek !== false) {
            $pdo->exec("
                UPDATE `club_attendance`
                SET `week_no` = WEEK(COALESCE(`attendance_date`, DATE(`created_at`)), 3)
                WHERE `week_no` = 0
            ");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }
    try {
        $hasZeroWeek = $pdo->query("SELECT 1 FROM `club_reports` WHERE `week_no` = 0 LIMIT 1")->fetchColumn();
        if ($hasZeroWeek !== false) {
            $pdo->exec("
                UPDATE `club_reports`
                SET `week_no` = WEEK(COALESCE(`activity_date`, DATE(`created_at`)), 3)
                WHERE `week_no` = 0
            ");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }

    // Drop legacy unique constraints that block daily recording
    try {
        $idx = $pdo->query("SHOW INDEX FROM `club_attendance` WHERE Key_name = 'uniq_att'")->fetchAll();
        if (!empty($idx)) {
            $pdo->exec("ALTER TABLE `club_attendance` DROP INDEX `uniq_att`");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }
    try {
        $idx = $pdo->query("SHOW INDEX FROM `club_reports` WHERE Key_name = 'uniq_report'")->fetchAll();
        if (!empty($idx)) {
            $pdo->exec("ALTER TABLE `club_reports` DROP INDEX `uniq_report`");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }

    // Ensure daily-support indexes exist
    try {
        $idx = $pdo->query("SHOW INDEX FROM `club_attendance` WHERE Key_name = 'idx_club_student_date'")->fetchAll();
        if (empty($idx)) {
            $pdo->exec("ALTER TABLE `club_attendance` ADD INDEX `idx_club_student_date` (`club_id`, `student_id`, `attendance_date`)");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }
    try {
        $idx = $pdo->query("SHOW INDEX FROM `club_reports` WHERE Key_name = 'idx_report_week'")->fetchAll();
        if (empty($idx)) {
            $pdo->exec("ALTER TABLE `club_reports` ADD INDEX `idx_report_week` (`club_id`, `week_no`)");
        }
    } catch (Throwable $e) {
        // ignore migration errors
    }

    setSystemConfigValue($pdo, 'attendance_schema_migrated_v2', '1');
}

function ensureTableLocks(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `table_locks` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `table_id` INT UNSIGNED NOT NULL,
            `student_id` VARCHAR(10) NOT NULL,
            `student_name` VARCHAR(100) NOT NULL,
            `locked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_table` (`table_id`),
            INDEX `idx_student` (`student_id`),
            INDEX `idx_time` (`locked_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

/**
 * Sync teachers from 'clubs.teacher_name' (string) to 'teachers' table
 * Logic: Parse names -> Update existing or Create new -> Remove extras
 */
function syncTeachersFromClubs(PDO $pdo): void
{
    // [DEPRECATED] Completely disabled to prevent data loss.
    return;

    // Ensure table exists
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM teachers LIKE 'club_id'");
        if ($stmt->rowCount() === 0)
            return;
    }
    catch (PDOException $e) {
        return;
    }

    $stmt = $pdo->query("SELECT id, name, teacher_name FROM clubs");
    $clubs = $stmt->fetchAll();

    $defaultPass = password_hash('1234', PASSWORD_DEFAULT);

    foreach ($clubs as $club) {
        $clubId = (int)$club['id'];
        $rawNames = (string)($club['teacher_name'] ?? '');

        // Split by | or ,
        $names = preg_split('/[|,]/', $rawNames, -1, PREG_SPLIT_NO_EMPTY);
        $names = array_map('trim', $names);
        $names = array_filter($names); // remove empty strings

        if (empty($names)) {
            // If no names, remove all teachers for this club?
            // Maybe keep them to be safe? Or delete?
            // Let's delete to reflect empty string.
            $pdo->prepare("DELETE FROM teachers WHERE club_id = ?")->execute([$clubId]);
            continue;
        }

        // Get existing teachers for this club
        $stmt = $pdo->prepare("SELECT id, name, username FROM teachers WHERE club_id = ? ORDER BY id ASC");
        $stmt->execute([$clubId]);
        $existingTeachers = $stmt->fetchAll();

        // Update or Create
        foreach ($names as $index => $name) {
            if (isset($existingTeachers[$index])) {
                // Update existing
                $t = $existingTeachers[$index];
                if ($t['name'] !== $name) {
                    $pdo->prepare("UPDATE teachers SET name = ? WHERE id = ?")->execute([$name, $t['id']]);
                }
            }
            else {
                // Create new
                // Generate username: teaher_{club_id}_{index+1}
                $username = 'teacher_' . $clubId . '_' . ($index + 1);
                // Check if username exists globally (unlikely but possible)
                // If exists, try appending random suffix
                // For simplicity, just use club_id_index

                try {
                    $stmt = $pdo->prepare("INSERT INTO teachers (name, club_id, username, password_hash) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$name, $clubId, $username, $defaultPass]);
                }
                catch (PDOException $e) {
                // Ignore duplicate username error
                }
            }
        }

        // Remove extras (teachers in DB but not in new list)
        // [DEPRECATED] This logic causes issues with the new Teacher Management system.
        // Teachers table is now the Source of Truth.
        /*
        if (count($existingTeachers) > count($names)) {
            $extraCount = count($existingTeachers) - count($names);
            // Delete from end
            for ($i = count($names); $i < count($existingTeachers); $i++) {
                $pdo->prepare("DELETE FROM teachers WHERE id = ?")->execute([$existingTeachers[$i]['id']]);
            }
        }
        */
    }
}


/**
 * Sync teacher names from 'teachers' table to 'clubs.teacher_name'
 * เพื่อให้หน้าเว็บโหลดข้อมูลได้เร็วโดยไม่ต้อง JOIN ตารางทุกครั้ง
 */
function syncClubTeacherNames(PDO $pdo, int $clubId): void
{
    if ($clubId <= 0) {
        return;
    }

    $stmt = $pdo->prepare("SELECT name FROM teachers WHERE club_id = ? ORDER BY id ASC");
    $stmt->execute([$clubId]);
    $names = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Concatenate with pipe (legacy format)
    $teacherNameStr = implode('|', $names);

    $stmt = $pdo->prepare("UPDATE clubs SET teacher_name = ? WHERE id = ?");
    $stmt->execute([$teacherNameStr, $clubId]);

    // Capacity follows the auto/manual seat rule for the club.
    recalculateClubCapacity($pdo, $clubId);
}
/**
 * Sync teachers FROM Club TO Teachers Table
 * When a club is updated/created, we parse the teacher_name string
 * and update the 'club_id' in the teachers table for those teachers.
 */
function syncClubMembers(PDO $pdo, int $clubId, string $teacherNames): void
{
    if ($clubId <= 0) {
        return;
    }

    // 1. Parse names
    $names = preg_split('/[|,]/', $teacherNames, -1, PREG_SPLIT_NO_EMPTY);
    $names = array_map('trim', $names);
    $names = array_values(array_unique(array_filter($names)));

    $affectedClubIds = [$clubId];

    if (!empty($names)) {
        $placeholders = implode(',', array_fill(0, count($names), '?'));
        $stmt = $pdo->prepare("SELECT DISTINCT club_id FROM teachers WHERE name IN ($placeholders) AND club_id > 0");
        $stmt->execute($names);
        $oldClubIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $affectedClubIds = array_merge($affectedClubIds, $oldClubIds);
    }

    // 2. Reset all teachers currently in this club to 0
    $stmt = $pdo->prepare("UPDATE teachers SET club_id = 0 WHERE club_id = ?");
    $stmt->execute([$clubId]);

    // 3. Assign target teachers by name
    if (!empty($names)) {
        $placeholders = implode(',', array_fill(0, count($names), '?'));
        $sql = "UPDATE teachers SET club_id = ? WHERE name IN ($placeholders)";
        $params = array_merge([$clubId], $names);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }

    $affectedClubIds = array_values(array_unique(array_filter($affectedClubIds, static fn($id) => $id > 0)));
    foreach ($affectedClubIds as $affectedClubId) {
        syncClubTeacherNames($pdo, (int)$affectedClubId);
    }
}

/**
 * Sync teachers by teacher IDs (source of truth from UI/API).
 */
function syncClubMembersByTeacherIds(PDO $pdo, int $clubId, array $teacherIds): void
{
    if ($clubId <= 0) {
        return;
    }

    $teacherIds = array_values(array_unique(array_filter(array_map('intval', $teacherIds), static fn($id) => $id > 0)));
    $affectedClubIds = [$clubId];

    if (!empty($teacherIds)) {
        $placeholders = implode(',', array_fill(0, count($teacherIds), '?'));
        $stmt = $pdo->prepare("SELECT DISTINCT club_id FROM teachers WHERE id IN ($placeholders) AND club_id > 0");
        $stmt->execute($teacherIds);
        $affectedClubIds = array_merge($affectedClubIds, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    if (empty($teacherIds)) {
        $stmt = $pdo->prepare("UPDATE teachers SET club_id = 0 WHERE club_id = ?");
        $stmt->execute([$clubId]);
    } else {
        $placeholders = implode(',', array_fill(0, count($teacherIds), '?'));
        $params = array_merge([$clubId], $teacherIds);
        $stmt = $pdo->prepare("UPDATE teachers SET club_id = 0 WHERE club_id = ? AND id NOT IN ($placeholders)");
        $stmt->execute($params);
    }

    if (!empty($teacherIds)) {
        $placeholders = implode(',', array_fill(0, count($teacherIds), '?'));
        $params = array_merge([$clubId], $teacherIds);
        $stmt = $pdo->prepare("UPDATE teachers SET club_id = ? WHERE id IN ($placeholders)");
        $stmt->execute($params);
    }

    $affectedClubIds = array_values(array_unique(array_filter($affectedClubIds, static fn($id) => $id > 0)));
    foreach ($affectedClubIds as $affectedClubId) {
        syncClubTeacherNames($pdo, (int)$affectedClubId);
    }
}
