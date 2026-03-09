<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/realtime.php';
require_once __DIR__ . '/includes/functions.php';

startSession();
if (!isTeacher()) {
    header('Location: index.php');
    exit;
}

$user = getCurrentUser();
$pdo = getDB();
ensureClubsTable($pdo);
ensurePlacesTable($pdo);
ensureClubOwnershipSchema($pdo);

$stmt = $pdo->prepare("SELECT club_id, tc_id, username FROM teachers WHERE id = ?");
$stmt->execute([(int)($user['id'] ?? 0)]);
if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $user['club_id'] = (int)$row['club_id'];
    $user['tc_id'] = (string)($row['tc_id'] ?? '');
    $user['username'] = (string)($row['username'] ?? ($user['username'] ?? ''));
}

$sysConfig = getSystemConfig($pdo);
$tableConfig = getTableConfig($sysConfig);
$isOpen = (bool)($tableConfig['isOpen'] ?? true);
$realtimeConfig = getRealtimeConfig();
$branding = getBrandingConfig($sysConfig);
$systemName = (string)($branding['system_name'] ?? 'ระบบเลือกกิจกรรมชุมนุม');
$schoolName = (string)($branding['school_name'] ?? 'โรงเรียนศรียาภัย');
$siteLogo = (string)($branding['site_logo'] ?? 'SP_LOGO-1536x1536-1.png');
$siteFavicon = (string)($branding['site_favicon'] ?? 'SP_LOGO-1536x1536-1.png');
$themeColors = getThemeColorConfig($sysConfig);
$themeCssVariables = buildThemeCssVariableString($themeColors);
$defaultAcademicYear = (int)date('Y') + 543;
$formatTermLabel = static function (int $termNo, int $academicYear): string {
    if (function_exists('formatAcademicTermLabel')) {
        return formatAcademicTermLabel($termNo, $academicYear);
    }
    return 'ภาคเรียนที่ ' . $termNo . ' ปีการศึกษา ' . $academicYear;
};
$activeTermLabel = $formatTermLabel(1, $defaultAcademicYear);
try {
    if (function_exists('getActiveAcademicTerm')) {
        $activeTerm = getActiveAcademicTerm($pdo);
        $activeTermLabel = $formatTermLabel(
            (int)($activeTerm['term_no'] ?? 1),
            (int)($activeTerm['academic_year'] ?? $defaultAcademicYear)
        );
    }
} catch (Throwable $e) {
    // Keep page available even if term table/config is not ready.
}

$stmt = $pdo->prepare("SELECT c.*, p.place_name FROM clubs c LEFT JOIN club_places p ON p.id = c.place_id WHERE c.id = ?");
$stmt->execute([(int)($user['club_id'] ?? 0)]);
$club = $stmt->fetch(PDO::FETCH_ASSOC);
$isClubCreator = false;
$canManageClub = false;
if ($club) {
    if (empty($club['place']) && !empty($club['place_name'])) {
        $club['place'] = $club['place_name'];
    }
    $isClubCreator = (int)($club['created_by_teacher_id'] ?? 0) === (int)($user['id'] ?? 0);
    $canManageClub = (int)($user['club_id'] ?? 0) === (int)($club['id'] ?? 0);
}

$currentCount = 0;
$remainingSeats = 0;
if ($club) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id = ?");
    $stmt->execute([(int)$club['id']]);
    $currentCount = (int)$stmt->fetchColumn();
    $remainingSeats = max(0, (int)$club['max_seats'] - $currentCount);
}

$teacherCode = trim((string)($user['tc_id'] ?? ''));
if ($teacherCode === '') {
    $teacherCode = trim((string)($user['username'] ?? ''));
}
$teacherCodeDisplay = $teacherCode !== '' ? $teacherCode : '-';
$teacherNameDisplay = trim((string)($user['name'] ?? '')) ?: '-';
$teacherUsernameDisplay = trim((string)($user['username'] ?? '')) ?: '-';
$clubNameDisplay = $club ? (string)$club['name'] : 'ยังไม่ได้สร้างชุมนุม';
$roleDisplay = $isClubCreator ? 'ผู้สร้างชุมนุม' : 'ครูที่ปรึกษา';

$clubAdvisorLines = ['-'];
if ($club) {
    $rawAdvisorNames = (string)($club['teacher_name'] ?? '');
    $parts = preg_split('/[|,]/', $rawAdvisorNames) ?: [];
    $parts = array_map(static fn($name) => trim((string)$name), $parts);
    $parts = array_values(array_filter($parts, static fn($name) => $name !== ''));
    if (!empty($parts)) {
        $clubAdvisorLines = $parts;
    }
}

$assetVersion = static function (string $relativePath): string {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relativePath, '/\\'));
    if (is_file($fullPath)) {
        return (string)filemtime($fullPath);
    }
    return '1';
};
$styleVersion = $assetVersion('assets/css/style.css');
$teacherJsVersion = max(
    (int)$assetVersion('assets/js/teacher_dashboard.js'),
    (int)$assetVersion('assets/js/api.js'),
    (int)$assetVersion('assets/js/state.js'),
    (int)$assetVersion('assets/js/realtime_ws.js'),
    (int)$assetVersion('assets/js/responsive_tables.js')
);

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$scheme = $isHttps ? 'https' : 'http';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$baseUrl = $scheme . '://' . $host;
$requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$requestPath = (string)(parse_url($requestUri, PHP_URL_PATH) ?? '/');
if ($requestPath === '') {
    $requestPath = '/';
}
$canonicalUrl = $baseUrl . $requestPath;
$metaDescription = trim($systemName . ' Teacher Panel ' . $schoolName);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <title><?php echo e($systemName); ?> - Teacher Panel</title>
    <meta name="description" content="<?php echo e($metaDescription); ?>">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="theme-color" content="<?php echo e($themeColors['theme_primary_color'] ?? '#ff8a00'); ?>">
    <link rel="canonical" href="<?php echo e($canonicalUrl); ?>">
    <link rel="icon" href="<?php echo e($siteFavicon); ?>" type="image/png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo e($styleVersion); ?>">
    <style>
        :root {
            <?php echo e($themeCssVariables); ?>
            --ui-bg: #F8FAFC;
            --ui-card: #ffffff;
            --ui-border: #E2E8F0;
            --ui-border-strong: #CBD5E1;
            --ui-text: #0F172A;
            --ui-muted: #64748B;
            --ui-primary: #4F46E5;
            --ui-primary-dark: #4338CA;
            --ui-danger: #DC2626;
            --ui-danger-dark: #B91C1C;
            --ui-success: #16A34A;
            --ui-warning: #D97706;
            --card-radius: 16px;
            --btn-radius: 12px;
            --shadow-soft: 0 4px 12px rgba(0, 0, 0, 0.05);
            --sp-1: 8px;
            --sp-2: 16px;
            --sp-3: 24px;
            --sp-4: 32px;
            --sp-5: 48px;
            --sp-6: 64px;
            --app-header-height: 64px;
            --mobile-sidebar-gap: 0px;
        }

        .teacher-modern-ui {
            margin: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            font-family: 'Sarabun', sans-serif;
            background: var(--ui-bg);
            color: var(--ui-text);
        }

        .teacher-modern-ui *,
        .teacher-modern-ui *::before,
        .teacher-modern-ui *::after {
            box-sizing: border-box;
        }

        .teacher-modern-ui *,
        .teacher-modern-ui *::before,
        .teacher-modern-ui *::after {
            transition-duration: 150ms;
            transition-property: background-color, border-color, color, box-shadow, opacity, transform;
            transition-timing-function: ease;
        }

        @media (prefers-reduced-motion: reduce) {
            .teacher-modern-ui *,
            .teacher-modern-ui *::before,
            .teacher-modern-ui *::after {
                transition: none !important;
            }
        }

        .teacher-modern-ui :focus-visible {
            outline: 2px solid rgba(79, 70, 229, 0.45);
            outline-offset: 2px;
        }

        .teacher-modern-ui .admin-header {
            height: var(--app-header-height);
            padding: 0 var(--sp-3);
            border-bottom: 1px solid var(--ui-border);
            background: #ffffff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            position: sticky !important;
            top: 0;
            z-index: 60;
        }

        .teacher-modern-ui .admin-layout {
            min-height: calc(100vh - var(--app-header-height)) !important;
            min-height: calc(100dvh - var(--app-header-height)) !important;
            background: var(--ui-bg);
        }

        .teacher-modern-ui .admin-sidebar {
            width: 260px;
            min-width: 260px;
            background: #ffffff;
            border-right: 1px solid var(--ui-border);
            box-shadow: none;
        }

        .teacher-modern-ui .admin-main {
            background: var(--ui-bg);
        }

        .teacher-modern-ui .admin-content {
            padding: var(--sp-3);
            background: var(--ui-bg);
        }

        .teacher-modern-ui .admin-footer {
            background: #ffffff;
            border-top: 1px solid var(--ui-border);
        }

        .teacher-modern-ui .site-footer-line {
            color: var(--ui-muted);
        }

        .teacher-sidebar-title {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: #94A3B8;
            text-transform: uppercase;
            margin: 0 0 var(--sp-1);
            padding-left: 4px;
        }

        .teacher-modern-ui .sidebar-link {
            min-height: 44px;
            border-radius: 12px;
            border: 1px solid transparent;
            color: #334155 !important;
            position: relative;
            justify-content: flex-start;
            background: transparent;
        }

        .teacher-modern-ui .sidebar-link:hover:not(.active) {
            background: #F1F5F9;
            border-color: var(--ui-border);
        }

        .teacher-modern-ui .sidebar-link.active {
            background: #EEF2FF;
            border-color: #C7D2FE;
            color: #312E81 !important;
            font-weight: 700;
        }

        .teacher-modern-ui .sidebar-link.active::before {
            content: '';
            position: absolute;
            left: -12px;
            top: 6px;
            bottom: 6px;
            width: 4px;
            border-radius: 999px;
            background: var(--ui-primary);
        }

        .teacher-modern-ui .teacher-sidebar-user {
            border-top: 1px solid var(--ui-border) !important;
        }

        .teacher-modern-ui .teacher-sidebar-logout {
            width: 100%;
        }

        .teacher-modern-ui .teacher-page-card {
            background: var(--ui-card);
            border: 1px solid var(--ui-border) !important;
            border-radius: var(--card-radius) !important;
            box-shadow: var(--shadow-soft);
            overflow: hidden;
        }

        .teacher-modern-ui .teacher-user-summary {
            display: none !important;
        }

        .teacher-header-user-chip {
            display: none;
            max-width: 44vw;
            padding: 6px 10px;
            border-radius: 999px;
            border: 1px solid #C7D2FE;
            color: #312E81;
            background: #EEF2FF;
            font-size: 12px;
            font-weight: 700;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.has-club .teacher-header-user-chip,
        body.has-club .teacher-header-logout {
            display: none !important;
        }

        body.no-club .teacher-header-logout {
            display: inline-flex;
        }

        .teacher-meta-pill {
            display: inline-flex;
            align-items: center;
            min-height: 28px;
            border-radius: 999px;
            border: 1px solid var(--ui-border);
            background: #F8FAFC;
            color: #334155;
            padding: 0 10px;
            font-size: 12px;
            font-weight: 700;
            line-height: 1;
        }

        .club-context-card {
            border-left: 4px solid var(--ui-primary) !important;
        }

        .club-context-layout {
            display: grid;
            grid-template-columns: 1fr minmax(320px, 520px);
            gap: var(--sp-3);
            padding: var(--sp-3);
        }

        .club-context-title {
            margin: 0;
            font-size: 26px;
            font-weight: 600;
            line-height: 1.3;
            color: #0F172A;
        }

        .club-meta-row {
            display: flex;
            flex-wrap: wrap;
            gap: var(--sp-1);
            margin-top: var(--sp-2);
        }

        .club-meta-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 28px;
            border-radius: 999px;
            border: 1px solid #DCE3F3;
            background: #F8FAFC;
            padding: 0 10px;
            color: #475569;
            font-size: 12px;
            font-weight: 600;
            line-height: 1;
        }

        .club-advisor-list {
            margin-top: var(--sp-2);
            color: #475569;
            font-size: 15px;
            line-height: 1.5;
        }

        #teacher-date-controls {
            align-self: end;
        }

        #teacher-date-controls label {
            display: block;
            margin-bottom: var(--sp-1);
            color: #334155;
            font-size: 14px;
            font-weight: 600;
        }

        .teacher-date-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: var(--sp-1);
        }

        #teacher-date-controls input[type="date"] {
            grid-column: 1 / -1;
            height: 44px;
            border-radius: var(--btn-radius);
            border: 1px solid var(--ui-border-strong);
            background: #fff;
            padding: 0 12px;
            font-size: 14px;
            color: #0F172A;
        }

        #teacher-date-controls input[type="date"]::-webkit-date-and-time-value {
            text-align: left;
        }

        .teacher-touch-btn {
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--btn-radius);
            font-weight: 600;
            line-height: 1.2;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 44px;
            min-height: 44px;
            border-radius: var(--btn-radius);
            border: 1px solid transparent;
            padding: 0 16px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
            text-decoration: none;
        }

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .btn-primary {
            background: var(--ui-primary);
            color: #ffffff;
            border-color: var(--ui-primary);
        }

        .btn-primary:hover:not(:disabled) {
            background: var(--ui-primary-dark);
            border-color: var(--ui-primary-dark);
        }

        .btn-secondary {
            background: transparent;
            color: var(--ui-primary);
            border-color: var(--ui-primary);
        }

        .btn-secondary:hover:not(:disabled) {
            background: #EEF2FF;
        }

        .btn-ghost {
            background: transparent;
            color: #334155;
            border-color: transparent;
        }

        .btn-ghost:hover:not(:disabled) {
            background: #EEF2F7;
        }

        .btn-danger {
            background: var(--ui-danger);
            color: #ffffff;
            border-color: var(--ui-danger);
        }

        .btn-danger:hover:not(:disabled) {
            background: var(--ui-danger-dark);
            border-color: var(--ui-danger-dark);
        }

        .btn-icon {
            width: 44px;
            min-width: 44px;
            padding: 0;
        }

        .btn-sm {
            height: 36px;
            min-height: 36px;
            border-radius: 10px;
            padding: 0 12px;
            font-size: 13px;
        }

        .teacher-action-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            justify-content: flex-end;
            width: 100%;
        }

        .teacher-card-header {
            padding: var(--sp-3);
            border-bottom: 1px solid var(--ui-border);
            display: flex;
            flex-wrap: wrap;
            gap: var(--sp-2);
            align-items: center;
            justify-content: space-between;
        }

        .teacher-card-header h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
            line-height: 1.35;
            color: #0F172A;
        }

        .teacher-card-header p {
            margin: 0;
            font-size: 12px;
            color: var(--ui-muted);
        }

        .teacher-card-body {
            padding: var(--sp-3);
        }

        .teacher-table-wrap {
            border: 1px solid var(--ui-border);
            border-radius: 16px;
            overflow: auto;
            background: #ffffff;
        }

        .teacher-table {
            width: 100%;
            text-align: left;
            border-collapse: separate;
            border-spacing: 0;
        }

        .teacher-table thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #F8FAFC;
            border-bottom: 1px solid var(--ui-border);
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            padding: 14px 16px;
            white-space: nowrap;
        }

        .teacher-table tbody td {
            padding: 16px;
            border-bottom: 1px solid #EEF2F7;
            color: #0F172A;
            vertical-align: middle;
        }

        .teacher-table tbody tr:nth-child(even) {
            background: #FCFDFF;
        }

        .teacher-table tbody tr:hover {
            background: #EEF4FF;
        }

        .teacher-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .teacher-attendance-actions {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            width: 100%;
        }

        .attendance-summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(180px, 1fr));
            gap: var(--sp-2);
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior-x: contain;
            padding-bottom: 4px;
        }

        .teacher-att-stat-card {
            border: 1px solid var(--ui-border);
            border-radius: 16px;
            padding: 16px;
            background: #ffffff;
        }

        .teacher-att-stat-card--present {
            background: #F0FDF4;
            border-color: #BBF7D0;
        }

        .teacher-att-stat-card--absent {
            background: #FEF2F2;
            border-color: #FECACA;
        }

        .teacher-att-stat-card--leave {
            background: #FFFBEB;
            border-color: #FDE68A;
        }

        .teacher-att-stat-card--rate {
            background: #EEF2FF;
            border-color: #C7D2FE;
        }

        .teacher-att-stat-label {
            margin: 0;
            font-size: 12px;
            color: #475569;
            font-weight: 700;
            line-height: 1.3;
        }

        .teacher-att-stat-value {
            margin: 8px 0 0;
            font-size: 32px;
            line-height: 1;
            font-weight: 700;
            color: #0F172A;
        }

        .teacher-att-rate-wrap {
            margin-top: 12px;
            width: 100%;
            height: 8px;
            border-radius: 999px;
            background: rgba(79, 70, 229, 0.16);
            overflow: hidden;
        }

        .teacher-att-rate-bar {
            display: block;
            height: 100%;
            width: 0%;
            border-radius: 999px;
            background: var(--ui-primary);
        }

        .teacher-attendance-date-banner {
            border-radius: 12px;
            border: 1px solid #C7D2FE;
            background: #EEF2FF;
            color: #3730A3;
            padding: 12px 16px;
            font-size: 14px;
            font-weight: 600;
        }

        .att-btn {
            min-width: 56px;
            min-height: 44px;
            padding: 0 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            background: #ffffff;
            border: 0;
            color: #334155;
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
        }

        .att-btn.is-divider {
            border-right: 1px solid var(--ui-border);
        }

        .att-btn svg {
            display: none;
            width: 16px;
            height: 16px;
            pointer-events: none;
        }

        .att-btn .att-label {
            display: inline-block;
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
        }

        .att-btn.is-inactive:hover {
            background: #EEF2F7;
        }

        .att-btn.is-active.status-present {
            background: #16A34A;
            color: #ffffff;
        }

        .att-btn.is-active.status-leave {
            background: #D97706;
            color: #ffffff;
        }

        .att-btn.is-active.status-absent {
            background: #DC2626;
            color: #ffffff;
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        .teacher-overview-panel {
            border: 1px solid var(--ui-border) !important;
            border-radius: 16px;
            background: #ffffff !important;
            padding: var(--sp-3);
        }

        .teacher-overview-stat-grid > div {
            border-radius: 12px !important;
            border: 1px solid var(--ui-border) !important;
            background: #ffffff !important;
            box-shadow: none !important;
            padding: 16px !important;
        }

        .teacher-overview-students-table td {
            vertical-align: middle;
        }

        .teacher-members-table td {
            vertical-align: middle;
        }

        .member-order-cell {
            white-space: nowrap;
        }

        .member-order-index {
            display: inline-block;
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.2;
        }

        .member-mobile-identity {
            display: none;
        }

        .member-mobile-avatar {
            width: 32px;
            height: 32px;
            border-radius: 999px;
            border: 1px solid #c7d2fe;
            background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
            color: #3730a3;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 800;
            line-height: 1;
            flex: 0 0 auto;
        }

        .member-mobile-text {
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 1px;
        }

        .member-mobile-name {
            color: #0f172a;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .member-mobile-meta {
            color: #64748b;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .overview-student-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .overview-student-avatar {
            width: 30px;
            height: 30px;
            border-radius: 999px;
            border: 1px solid #c7d2fe;
            background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
            color: #3730a3;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 800;
            line-height: 1;
            flex: 0 0 auto;
        }

        .overview-student-text {
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 1px;
        }

        .overview-student-name {
            color: #0f172a;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.3;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .overview-student-id {
            color: #64748b;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.2;
        }

        .overview-metric-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            min-width: 0;
            border: 1px solid transparent;
            border-radius: 999px;
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.1;
            white-space: nowrap;
        }

        .overview-metric-chip-icon {
            width: 13px;
            height: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
        }

        .overview-metric-chip-icon svg {
            width: 13px;
            height: 13px;
            stroke-width: 2;
        }

        .overview-metric-chip-label {
            display: none;
        }

        .overview-metric-chip-value {
            font-weight: 800;
            letter-spacing: 0.01em;
        }

        .overview-metric-chip--present {
            color: #166534;
            background: #ecfdf3;
            border-color: #bbf7d0;
        }

        .overview-metric-chip--leave {
            color: #92400e;
            background: #fff7ed;
            border-color: #fed7aa;
        }

        .overview-metric-chip--absent {
            color: #b91c1c;
            background: #fef2f2;
            border-color: #fecaca;
        }

        .overview-metric-chip--total {
            color: #334155;
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .overview-metric-chip--rate {
            color: #3730a3;
            background: #eef2ff;
            border-color: #c7d2fe;
        }

        .report-workflow {
            display: grid;
            gap: var(--sp-3);
            padding: var(--sp-3);
        }

        .report-step {
            border: 1px solid var(--ui-border);
            border-radius: 16px;
            background: #ffffff;
            padding: var(--sp-2);
        }

        .report-step-title {
            margin: 0 0 var(--sp-2);
            font-size: 18px;
            font-weight: 600;
            color: #0F172A;
        }

        .report-step-subtitle {
            margin: 0 0 var(--sp-2);
            font-size: 12px;
            color: var(--ui-muted);
        }

        .report-submission-status {
            margin: 0 0 var(--sp-2);
            border-radius: 12px;
            border: 1px solid transparent;
            padding: 10px 12px;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.4;
        }

        .report-submission-status.is-pending {
            background: #EFF6FF;
            color: #1E40AF;
            border-color: #BFDBFE;
        }

        .report-submission-status.is-submitted {
            background: #ECFDF5;
            color: #065F46;
            border-color: #A7F3D0;
        }

        #report-notes {
            width: 100%;
            border-radius: 12px;
            border: 1px solid var(--ui-border-strong);
            min-height: 220px;
            padding: 12px;
            font-size: 15px;
            line-height: 1.5;
            color: #0F172A;
            resize: vertical;
        }

        .report-dropzone-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: var(--sp-2);
        }

        .report-upload-card {
            border: 1px solid var(--ui-border);
            border-radius: 16px;
            padding: 12px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .report-upload-label {
            margin: 0;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
        }

        .report-dropzone {
            position: relative;
            min-height: 220px;
            border: 1px dashed var(--ui-border-strong);
            border-radius: 12px;
            background: #F8FAFC;
            overflow: hidden;
            cursor: pointer;
        }

        .report-dropzone.is-readonly {
            cursor: not-allowed;
            opacity: 0.74;
        }

        .report-dropzone.is-dragover {
            border-color: var(--ui-primary);
            background: #EEF2FF;
            box-shadow: inset 0 0 0 1px var(--ui-primary);
        }

        .report-dropzone img {
            width: 100%;
            height: 220px;
            object-fit: cover;
            display: block;
        }

        .report-dropzone-overlay {
            position: absolute;
            inset: auto 0 0 0;
            min-height: 56px;
            padding: 10px 12px;
            background: rgba(15, 23, 42, 0.64);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
            text-align: center;
        }

        .report-upload-actions {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 8px;
        }

        .report-file-name {
            font-size: 12px;
            color: var(--ui-muted);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .report-action-stack {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }

        .table-skeleton-line {
            display: block;
            height: 12px;
            border-radius: 999px;
            background: #E2E8F0;
            animation: skeletonPulse 1.2s ease-in-out infinite;
        }

        @keyframes skeletonPulse {
            0% { opacity: 0.55; }
            50% { opacity: 1; }
            100% { opacity: 0.55; }
        }

        .table-skeleton-row td {
            padding-top: 14px !important;
            padding-bottom: 14px !important;
        }

        .table-skeleton-row td .table-skeleton-line {
            width: 86%;
        }

        .swal2-popup {
            border-radius: 16px !important;
        }

        .sidebar-collapse-btn {
            width: 36px;
            height: 36px;
            min-width: 36px;
            min-height: 36px;
            border-radius: 10px;
            border: 1px solid var(--ui-border);
            background: #ffffff;
            color: #334155;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .sidebar-collapse-btn:hover {
            background: #EEF2F7;
        }

        @media (min-width: 1024px) {
            .teacher-modern-ui .admin-sidebar {
                position: sticky;
                top: 0;
                height: calc(100vh - var(--app-header-height));
                height: calc(100dvh - var(--app-header-height));
            }

            /* Keep account block above main menu on desktop */
            .teacher-modern-ui #teacher-sidebar .teacher-sidebar-user {
                order: -1;
                border-top: 0 !important;
                border-bottom: 1px solid var(--ui-border) !important;
                padding-bottom: 14px !important;
            }

            .teacher-modern-ui #teacher-sidebar .teacher-sidebar-nav {
                padding-top: 10px !important;
            }

            .teacher-modern-ui.sidebar-collapsed .admin-sidebar {
                width: 92px;
                min-width: 92px;
            }

            .teacher-modern-ui.sidebar-collapsed .teacher-sidebar-nav .sidebar-link span,
            .teacher-modern-ui.sidebar-collapsed .teacher-sidebar-title,
            .teacher-modern-ui.sidebar-collapsed .teacher-sidebar-user .sidebar-brand,
            .teacher-modern-ui.sidebar-collapsed .teacher-sidebar-user .flex.gap-2 {
                display: none !important;
            }

            .teacher-modern-ui.sidebar-collapsed .teacher-sidebar-nav .sidebar-link {
                justify-content: center;
                padding-left: 10px;
                padding-right: 10px;
            }

            .teacher-modern-ui.sidebar-collapsed .sidebar-link.active::before {
                left: 2px;
            }
        }

        @media (max-width: 1023px) {
            .teacher-modern-ui .admin-header {
                padding: 0 var(--sp-2);
            }

            .teacher-modern-ui .admin-content {
                padding: var(--sp-2);
            }

            .teacher-modern-ui .admin-footer {
                padding: var(--sp-2);
            }

            .teacher-modern-ui .admin-sidebar {
                width: min(88vw, 340px);
                min-width: min(88vw, 340px);
            }

            .teacher-header-meta {
                display: none !important;
            }

            .club-context-layout {
                grid-template-columns: 1fr;
            }

            /* Move user account controls above main menu on small screens */
            .teacher-modern-ui #teacher-sidebar .teacher-sidebar-user {
                order: -1;
                border-top: 0 !important;
                border-bottom: 1px solid var(--ui-border) !important;
                padding-bottom: 14px !important;
            }

            .teacher-modern-ui #teacher-sidebar .teacher-sidebar-nav {
                padding-top: 10px !important;
            }
        }

        @media (max-width: 767px) {
            .teacher-modern-ui .admin-content {
                padding: var(--sp-2);
            }

            .teacher-modern-ui .teacher-page-card {
                border-radius: 16px !important;
            }

            .teacher-card-header,
            .teacher-card-body,
            .club-context-layout,
            .report-workflow {
                padding: 16px;
            }

            .teacher-action-grid,
            .teacher-attendance-actions,
            .report-action-stack {
                grid-template-columns: 1fr !important;
                flex-direction: column;
                width: 100%;
            }

            .teacher-action-grid > *,
            .teacher-attendance-actions > *,
            .report-action-stack > * {
                width: 100%;
            }

            .teacher-touch-btn,
            .btn:not(.btn-icon) {
                width: 100%;
            }

            .teacher-date-grid {
                grid-template-columns: 1fr;
            }

            #teacher-date-controls input[type="date"] {
                grid-column: auto;
                width: 100%;
            }

            .attendance-summary-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                overflow: visible;
                padding-bottom: 0;
                gap: 10px;
            }

            .teacher-att-stat-card {
                text-align: center;
                padding: 12px;
                border-radius: 12px;
                min-height: 110px;
            }

            .teacher-att-stat-label {
                font-size: 11px;
            }

            .teacher-att-stat-value {
                font-size: 24px;
                margin-top: 6px;
            }

            .teacher-att-rate-wrap {
                margin-inline: auto;
            }

            .teacher-modern-ui .mobile-card-table.teacher-attendance-table td:nth-child(9)::before {
                content: '';
                display: none;
            }

            .teacher-modern-ui .mobile-card-table.teacher-attendance-table td:nth-child(9) > div {
                border: 1px solid #dbe5f0;
                border-radius: 10px;
                background: #ffffff;
            }

            .teacher-modern-ui .mobile-card-table.teacher-attendance-table .att-btn {
                min-height: 30px;
                padding: 4px 2px !important;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 4px;
                font-size: 10px !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-attendance-table .att-btn svg {
                display: none;
            }

            .teacher-modern-ui .mobile-card-table.teacher-attendance-table .att-btn .att-label {
                display: inline-block;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table {
                border-spacing: 0 5px !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table tr {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(56px, 22%);
                grid-template-areas: "member action";
                border: 1px solid #dbe5f0;
                border-radius: 12px;
                background: #ffffff;
                box-shadow: 0 4px 10px rgba(15, 23, 42, 0.05);
                margin-bottom: 0.5rem;
                overflow: hidden;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table tr:last-child {
                margin-bottom: 0;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table tr::before,
            .teacher-modern-ui .mobile-card-table.teacher-members-table tr::after {
                content: '';
                display: none;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td {
                width: auto;
                min-height: 0;
                padding: 0.34rem 0.58rem !important;
                border: 0 !important;
                white-space: normal !important;
                overflow: visible !important;
                font-size: 0.72rem;
                line-height: 1.2;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td::before {
                content: '';
                display: none;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td > * {
                margin-left: 0 !important;
                max-width: 100%;
                white-space: nowrap !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td:nth-child(1) {
                grid-area: member;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                border-right: 1px dashed #e5edf6 !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td:nth-child(1) > * {
                white-space: normal !important;
                overflow: visible !important;
                text-overflow: clip !important;
                max-width: none !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .member-order-index {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 22px;
                height: 22px;
                border-radius: 999px;
                border: 1px solid #d1d9e6;
                background: #f8fafc;
                color: #475569;
                font-size: 0.68rem;
                font-weight: 700;
                line-height: 1;
                margin-bottom: 0;
                flex: 0 0 auto;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .member-mobile-identity {
                display: flex;
                align-items: center;
                gap: 0.52rem;
                min-width: 0;
                flex: 1 1 auto;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .member-mobile-avatar {
                width: 34px;
                height: 34px;
                font-size: 0.82rem;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .member-mobile-text {
                min-width: 0;
                display: flex;
                flex-direction: column;
                gap: 0.08rem;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .member-mobile-name {
                font-size: 0.84rem;
                font-weight: 800;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .member-mobile-meta {
                font-size: 0.68rem;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td:nth-child(2),
            .teacher-modern-ui .mobile-card-table.teacher-members-table td:nth-child(3),
            .teacher-modern-ui .mobile-card-table.teacher-members-table td:nth-child(4) {
                display: none !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td:nth-child(5) {
                grid-area: action;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 0.24rem 0.36rem !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table td:nth-child(5) > * {
                margin-left: 0 !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .btn.btn-icon {
                width: 32px;
                min-width: 32px;
                height: 32px;
                min-height: 32px;
                border-radius: 10px;
                padding: 0 !important;
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table .btn.btn-icon svg {
                width: 14px;
                height: 14px;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table tr[data-mobile-message="1"] {
                display: block;
            }

            .teacher-modern-ui .mobile-card-table.teacher-members-table tr[data-mobile-message="1"] td {
                grid-column: 1 / -1;
                border-right: 0 !important;
                padding: 10px !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table {
                border-spacing: 0 8px !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table tr {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                grid-template-areas:
                    "student student"
                    "present leave"
                    "absent total"
                    "rate rate";
                position: relative;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table tr:not([data-mobile-message="1"])::before {
                content: "#" attr(data-mobile-order);
                position: absolute;
                top: 8px;
                right: 10px;
                min-width: 24px;
                height: 20px;
                padding: 0 6px;
                border-radius: 999px;
                border: 1px solid #dbe5f0;
                background: #f8fafc;
                color: #475569;
                font-size: 10px;
                font-weight: 700;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                line-height: 1;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td {
                display: block;
                padding: 6px 10px !important;
                border: 0 !important;
                white-space: normal !important;
                overflow: visible !important;
                min-height: 0 !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td::before {
                content: '';
                display: none;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td > * {
                margin-left: 0 !important;
                max-width: none !important;
                white-space: normal !important;
                overflow: visible !important;
                text-overflow: clip !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td:nth-child(1) {
                display: none !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td:nth-child(2) {
                grid-area: student;
                border-bottom: 1px dashed #e2e8f0 !important;
                padding-right: 44px !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td:nth-child(3) { grid-area: present; }
            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td:nth-child(4) { grid-area: leave; }
            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td:nth-child(5) { grid-area: absent; }
            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td:nth-child(6) { grid-area: total; }
            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table td:nth-child(7) {
                grid-area: rate;
                border-top: 1px dashed #e2e8f0 !important;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table .overview-student-avatar {
                width: 28px;
                height: 28px;
                font-size: 11px;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table .overview-student-name {
                font-size: 12px;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table .overview-student-id {
                font-size: 10px;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table .overview-metric-chip {
                width: 100%;
                justify-content: space-between;
                border-radius: 10px;
                padding: 6px 8px;
                font-size: 11px;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table .overview-metric-chip-label {
                display: inline;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table .overview-metric-chip-value {
                margin-left: auto;
            }

            .teacher-modern-ui .mobile-card-table.teacher-overview-students-table tr[data-mobile-message="1"] td {
                grid-column: 1 / -1;
                padding: 12px !important;
            }

            .report-dropzone-grid {
                grid-template-columns: 1fr;
            }

            .report-dropzone,
            .report-dropzone img {
                min-height: 180px;
                height: 180px;
            }

            .teacher-modern-ui .mobile-card-table tr {
                background: #ffffff !important;
                border: 1px solid var(--ui-border) !important;
                box-shadow: var(--shadow-soft) !important;
            }
        }
    </style>
</head>
<body class="teacher-modern-ui <?php echo $club ? 'has-club' : 'no-club'; ?>">
    <header class="admin-header">
        <div class="flex items-center gap-3">
            <button onclick="toggleTeacherSidebar()" class="lg:hidden p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <?php if ($club): ?>
                <button id="sidebar-collapse-toggle" type="button" onclick="toggleTeacherSidebarCollapse()" class="sidebar-collapse-btn hidden lg:inline-flex" aria-label="Toggle sidebar collapse" aria-expanded="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </button>
            <?php endif; ?>
            <img src="<?php echo e($siteLogo); ?>" alt="Logo" class="w-8 h-8 object-contain">
            <div>
                <h1 class="text-base font-bold text-gray-800"><?php echo e($systemName); ?></h1>
                <p class="text-[11px] text-gray-500 leading-tight header-subline-nowrap max-w-[58vw] sm:max-w-none">
                    <?php echo e($schoolName); ?>
                    <span class="mx-1">|</span>
                    <?php echo e($activeTermLabel); ?>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <?php if ($club): ?>
                <div class="teacher-header-meta hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold <?php echo $isOpen ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                    <span class="w-2 h-2 rounded-full <?php echo $isOpen ? 'bg-green-500' : 'bg-red-500'; ?>"></span>
                    <span><?php echo $isOpen ? 'ระบบเปิด' : 'ระบบปิด'; ?></span>
                </div>
            <?php endif; ?>
            <div class="teacher-header-user-chip lg:hidden" title="<?php echo htmlspecialchars($teacherNameDisplay); ?>">
                <?php echo htmlspecialchars($teacherNameDisplay); ?>
            </div>
            <button onclick="logout()" class="teacher-header-logout btn btn-danger btn-sm">ออกจากระบบ</button>
        </div>
    </header>

    <div class="admin-layout">
        <?php if ($club): ?>
            <aside id="teacher-sidebar" class="admin-sidebar">
                <nav class="teacher-sidebar-nav flex-1 py-4 px-3 space-y-1 overflow-y-auto custom-scrollbar">
                    <p class="teacher-sidebar-title px-3">เมนูหลัก</p>

                    <button id="menu-members" onclick="showTeacherView('members')" class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5V9H2v11h5m10 0v-5a2 2 0 00-2-2H9a2 2 0 00-2 2v5m10 0H7"></path>
                        </svg>
                        <span>จัดการสมาชิกชุมนุม</span>
                    </button>

                    <button id="menu-attendance" onclick="showTeacherView('attendance')" class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2m-4 0h4m-4 0a2 2 0 104 0m-4 0a2 2 0 11-4 0"></path>
                        </svg>
                        <span>บันทึกเวลาเรียนและกิจกรรม</span>
                    </button>

                    <button id="menu-overview" onclick="showTeacherView('overview')" class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 13h8V3H3v10zm10 8h8V3h-8v18zM3 21h8v-6H3v6z"></path>
                        </svg>
                        <span>ภาพรวมการมาเรียน</span>
                    </button>

                    <button id="menu-report" onclick="showTeacherView('report')" class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        <span>รายงานผลกิจกรรมชุมนุม</span>
                    </button>
                </nav>

                <div class="teacher-sidebar-user p-4 border-t border-gray-100">
                    <div class="flex items-center gap-3 mb-3 px-1">
                        <div class="w-8 h-8 rounded-full bg-indigo-600 flex items-center justify-center text-white text-xs font-bold shadow-sm">T</div>
                        <div class="sidebar-brand">
                            <p class="text-sm font-semibold text-gray-700"><?php echo htmlspecialchars($teacherNameDisplay); ?></p>
                            <p class="text-xs text-gray-400"><?php echo htmlspecialchars($roleDisplay); ?></p>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <a href="reset_password.php" class="btn btn-secondary btn-sm flex-1">เปลี่ยน</a>
                        <button onclick="logout()" class="btn btn-danger btn-sm flex-1">ออกจากระบบ</button>
                    </div>
                </div>
            </aside>
        <?php endif; ?>

        <div class="admin-main">
            <main class="admin-content custom-scrollbar">
                <section class="teacher-page-card teacher-user-summary hidden bg-white rounded-xl shadow-sm border border-gray-100 mb-5 <?php echo !$club ? 'max-w-5xl mx-auto' : ''; ?>">
                    <div class="teacher-user-summary-head">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">ข้อมูลผู้ใช้ที่เข้าสู่ระบบ</h2>
                            <p class="text-xs text-gray-500">แสดงข้อมูลบัญชีครูที่กำลังใช้งาน</p>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-semibold <?php echo $isOpen ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                            <?php echo $isOpen ? 'ระบบเปิดใช้งาน' : 'ระบบปิดใช้งาน'; ?>
                        </span>
                    </div>
                    <div class="teacher-user-summary-grid">
                        <div class="teacher-user-summary-item teacher-user-summary-item--name">
                            <p class="teacher-user-summary-label">ชื่อผู้ใช้</p>
                            <p class="teacher-user-summary-value"><?php echo htmlspecialchars($teacherNameDisplay); ?></p>
                        </div>
                        <div class="teacher-user-summary-item teacher-user-summary-item--extra">
                            <p class="teacher-user-summary-label">รหัสประจำตัวครู</p>
                            <p class="teacher-user-summary-value"><?php echo htmlspecialchars($teacherCodeDisplay); ?></p>
                        </div>
                        <div class="teacher-user-summary-item teacher-user-summary-item--extra">
                            <p class="teacher-user-summary-label">ชื่อผู้ใช้ระบบ</p>
                            <p class="teacher-user-summary-value"><?php echo htmlspecialchars($teacherUsernameDisplay); ?></p>
                        </div>
                        <div class="teacher-user-summary-item teacher-user-summary-item--extra">
                            <p class="teacher-user-summary-label">สถานะชุมนุม</p>
                            <p id="teacher-summary-club-name" class="teacher-user-summary-value"><?php echo htmlspecialchars($clubNameDisplay); ?></p>
                            <p class="teacher-user-summary-subvalue"><?php echo htmlspecialchars($roleDisplay); ?></p>
                        </div>
                    </div>
                </section>


                <?php if (!$club): ?>
                    <div class="max-w-5xl mx-auto space-y-5">
                        <div class="teacher-page-card p-4 sm:p-6">
                            <div class="flex items-start gap-3">
                                <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-md shadow-indigo-200">
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z"></path>
                                    </svg>
                                </span>
                                <div>
                                    <h1 class="text-lg sm:text-xl font-bold text-indigo-700">ตั้งค่าชุมนุมของครูที่ปรึกษา</h1>
                                    <p class="text-sm sm:text-base text-gray-600 mt-1.5">ครูแต่ละท่านสร้างได้ 1 ชุมนุม และจำนวนรับสมาชิกจะคำนวณอัตโนมัติ 20 คนต่อครูที่ปรึกษา</p>
                                </div>
                            </div>
                        </div>

                        <section id="club-setup-root" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6">
                            <div class="text-sm text-gray-500">กำลังโหลดข้อมูลสำหรับสร้างชุมนุม...</div>
                        </section>
                    </div>
                <?php else: ?>
                    <div class="space-y-6">
                        <section class="teacher-page-card club-context-card">
                            <div class="club-context-layout">
                                <div>
                                    <div class="flex flex-wrap gap-2">
                                        <span class="teacher-meta-pill">ชุมนุม #<?php echo (int)$club['id']; ?></span>
                                        <span id="date-label" class="teacher-meta-pill">วันที่ -</span>
                                    </div>
                                    <div class="mt-3 flex flex-wrap items-center gap-2">
                                        <h2 id="club-context-title" class="club-context-title"><?php echo htmlspecialchars((string)$club['name']); ?></h2>
                                        <?php if ($canManageClub): ?>
                                            <button type="button" onclick="openClubNameModal()" class="btn btn-secondary btn-sm">แก้ข้อมูลชุมนุม</button>
                                        <?php endif; ?>
                                    </div>
                                    <div class="club-meta-row">
                                        <span class="club-meta-item"><?php echo e($activeTermLabel); ?></span>
                                        <span class="club-meta-item">ห้อง <span id="club-context-place"><?php echo htmlspecialchars((string)($club['place'] ?? '-')); ?></span></span>
                                        <span class="club-meta-item">สมาชิก <span data-member-count><?php echo $currentCount; ?></span> / <?php echo (int)$club['max_seats']; ?></span>
                                        <span class="club-meta-item">คงเหลือ <span data-remaining-seats><?php echo $remainingSeats; ?></span></span>
                                    </div>
                                    <div class="club-advisor-list">
                                        <p class="font-semibold text-gray-700">ครูที่ปรึกษา:</p>
                                        <div class="mt-1 space-y-0.5">
                                            <?php foreach ($clubAdvisorLines as $advisorName): ?>
                                                <p class="text-gray-700 leading-6"><?php echo htmlspecialchars((string)$advisorName); ?></p>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                <div id="teacher-date-controls" class="w-full">
                                    <label for="activity-date">เลือกวันที่บันทึก</label>
                                    <div class="teacher-date-grid">
                                        <input id="activity-date" type="date">
                                        <button type="button" onclick="setTodayDate()" class="btn btn-secondary">วันนี้</button>
                                        <button onclick="refreshCurrentView()" class="btn btn-secondary">โหลดข้อมูล</button>
                                        <button type="button" onclick="shiftAttendanceDate(-1)" class="btn btn-ghost">ก่อนหน้า</button>
                                        <button type="button" onclick="shiftAttendanceDate(1)" class="btn btn-ghost">ถัดไป</button>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section id="view-members" class="teacher-view teacher-page-card overflow-hidden">
                            <div class="teacher-card-header">
                                <h3>จัดการสมาชิกชุมนุม</h3>
                                <div class="teacher-action-grid">
                                    <button onclick="loadMembers()" class="btn btn-ghost">รีโหลดรายชื่อ</button>
                                    <a href="api/export_club.php?club_id=<?php echo (int)$club['id']; ?>" target="_blank" class="btn btn-secondary">Export Excel</a>
                                </div>
                            </div>
                            <div class="teacher-card-body border-b border-indigo-100 bg-indigo-50/40 space-y-2">
                                <div id="teacher-student-picker" class="relative space-y-2">
                                    <div id="teacher-add-selected-list" class="min-h-[44px] rounded-lg border border-indigo-200 bg-white px-3 py-2 flex flex-wrap items-center gap-2">
                                        <span class="text-sm text-gray-500">ยังไม่ได้เลือกนักเรียน</span>
                                    </div>
                                    <div class="relative">
                                        <input id="teacher-add-student-search" type="text" autocomplete="off" placeholder="พิมพ์ค้นหา รหัส/ชื่อ/ชั้น/ห้อง/เลขที่ แล้วเลือกได้หลายคน"
                                            onfocus="openTeacherStudentDropdown()" oninput="onTeacherStudentSearchInput()"
                                            class="w-full rounded-lg border border-indigo-200 bg-white px-3 py-2.5 pr-10 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none"
                                            <?php echo !$isOpen ? 'disabled' : ''; ?>>
                                        <button type="button" onclick="toggleTeacherStudentDropdown()" class="absolute inset-y-0 right-0 px-3 text-gray-400 hover:text-indigo-600"
                                            aria-label="Toggle student list" <?php echo !$isOpen ? 'disabled' : ''; ?>>
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                            </svg>
                                        </button>
                                        <div id="teacher-add-student-results" class="hidden absolute z-30 mt-2 w-full bg-white border border-indigo-100 rounded-lg shadow-lg max-h-64 overflow-y-auto"></div>
                                    </div>
                                </div>
                                <div class="flex flex-wrap justify-end gap-2">
                                    <button type="button" onclick="clearSelectedStudentsToAdd()"
                                        class="btn btn-secondary <?php echo !$isOpen ? 'opacity-60 cursor-not-allowed' : ''; ?>"
                                        <?php echo !$isOpen ? 'disabled' : ''; ?>>
                                        ล้างที่เลือก
                                    </button>
                                    <button id="teacher-add-student-btn" type="button" onclick="addSelectedStudentsToClub()"
                                        class="btn <?php echo $isOpen ? 'btn-primary' : 'bg-gray-400 text-white cursor-not-allowed'; ?>"
                                        <?php echo !$isOpen ? 'disabled' : ''; ?>>
                                        เพิ่มสมาชิกที่เลือก
                                    </button>
                                </div>
                                <p id="teacher-member-action-note" class="mt-2 text-xs <?php echo $isOpen ? 'text-indigo-700' : 'text-red-600'; ?>">
                                    <?php echo $isOpen
                                        ? 'สามารถเพิ่ม/ลบสมาชิกได้ในช่วงเปิดระบบลงทะเบียน'
                                        : 'ขณะนี้ระบบลงทะเบียนปิดอยู่ ครูจะไม่สามารถเพิ่ม/ลบสมาชิกได้'; ?>
                                </p>
                            </div>
                            <div class="teacher-table-wrap overflow-x-auto">
                                <table class="teacher-table teacher-members-table text-sm">
                                    <thead>
                                        <tr>
                                            <th class="px-5 py-3">#</th>
                                            <th class="px-5 py-3">รหัสนักเรียน</th>
                                            <th class="px-5 py-3">ชื่อ-สกุล</th>
                                            <th class="px-5 py-3">ชั้น/ห้อง/เลขที่</th>
                                            <th class="px-5 py-3 text-center">จัดการ</th>
                                        </tr>
                                    </thead>
                                    <tbody id="member-table-body" class="divide-y divide-gray-100">
                                        <tr><td colspan="5" class="px-5 py-8 text-center text-gray-500">กำลังโหลดรายชื่อ...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section id="view-attendance" class="teacher-view hidden teacher-page-card teacher-attendance-section overflow-hidden">
                            <div class="teacher-card-header">
                                <h3>บันทึกเวลาเรียนและกิจกรรม</h3>
                            </div>
                            <div class="teacher-card-body space-y-4">
                                <div class="attendance-summary-grid text-sm">
                                    <div class="teacher-att-stat-card teacher-att-stat-card--present">
                                        <p class="teacher-att-stat-label">มาเรียน</p>
                                        <p id="att-present" class="teacher-att-stat-value">0</p>
                                    </div>
                                    <div class="teacher-att-stat-card teacher-att-stat-card--absent">
                                        <p class="teacher-att-stat-label">ขาด</p>
                                        <p id="att-absent" class="teacher-att-stat-value">0</p>
                                    </div>
                                    <div class="teacher-att-stat-card teacher-att-stat-card--leave">
                                        <p class="teacher-att-stat-label">ลา</p>
                                        <p id="att-leave" class="teacher-att-stat-value">0</p>
                                    </div>
                                    <div class="teacher-att-stat-card teacher-att-stat-card--rate">
                                        <p class="teacher-att-stat-label">อัตรามาเรียน</p>
                                        <p id="att-rate" class="teacher-att-stat-value">0%</p>
                                        <div class="teacher-att-rate-wrap" role="progressbar" aria-label="Attendance rate" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                            <span id="att-rate-bar" class="teacher-att-rate-bar"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="teacher-attendance-date-banner">
                                    บันทึกตามวันที่: <span id="attendance-date-label" class="font-bold">วันที่ -</span>
                                </div>
                                <div class="teacher-action-grid teacher-attendance-actions">
                                    <button id="attendance-save-btn" onclick="saveAttendanceOnly()" class="btn btn-primary">บันทึกเวลาเรียนรายวัน</button>
                                    <button onclick="markAllPresent()" class="btn btn-secondary">มาทั้งหมด</button>
                                    <button onclick="deleteDailyRecord('attendance')" class="btn btn-danger">ลบข้อมูลรายวัน</button>
                                </div>
                                <div class="teacher-table-wrap overflow-x-auto">
                                    <table class="teacher-attendance-table teacher-table text-sm text-left">
                                        <thead>
                                            <tr>
                                                <th class="px-4 py-3 text-center w-14 whitespace-nowrap">ลำดับ</th>
                                                <th class="px-4 py-3 whitespace-nowrap">รหัสนักเรียน</th>
                                                <th class="px-4 py-3 whitespace-nowrap">คำนำหน้า</th>
                                                <th class="px-4 py-3 whitespace-nowrap">ชื่อ-สกุล</th>
                                                <th class="px-4 py-3 text-center whitespace-nowrap">ชั้น</th>
                                                <th class="px-4 py-3 text-center whitespace-nowrap">ห้อง</th>
                                                <th class="px-4 py-3 text-center whitespace-nowrap">เลขที่</th>
                                                <th class="px-4 py-3 whitespace-nowrap">เวลาจองชุมนุม</th>
                                                <th class="px-4 py-3 text-center w-40 whitespace-nowrap">สถานะ</th>
                                            </tr>
                                        </thead>
                                        <tbody id="attendance-tbody" class="divide-y divide-gray-100">
                                            <tr><td colspan="9" class="px-4 py-8 text-center text-gray-500">กำลังโหลดข้อมูล...</td></tr>
                                        </tbody>
                                    </table>
                                </div>

                            </div>
                        </section>

                        <section id="view-overview" class="teacher-view hidden teacher-page-card teacher-overview-section overflow-hidden">
                            <div class="teacher-card-header">
                                <div>
                                    <h3>ภาพรวมการมาเรียน</h3>
                                    <p>ดูสถิติรายคนและรายวันตามช่วงวันที่ที่ต้องการ</p>
                                </div>
                            </div>
                            <div class="teacher-card-body">
                                <section class="teacher-overview-panel space-y-4">
                                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                        <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                            <input id="overview-start-date" type="date" class="h-11 px-3 rounded-xl border border-slate-300 bg-white text-sm text-gray-700 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                                            <span class="text-xs text-gray-500 text-center">ถึง</span>
                                            <input id="overview-end-date" type="date" class="h-11 px-3 rounded-xl border border-slate-300 bg-white text-sm text-gray-700 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                                            <button onclick="loadAttendanceOverview()" class="btn btn-primary btn-sm">ดูภาพรวม</button>
                                            <a href="teacher_attendance_overview.php" class="btn btn-secondary btn-sm">ดูครบทุกคน (หน้าแยก)</a>
                                        </div>
                                    </div>

                                    <div class="teacher-overview-stat-grid grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 text-sm">
                                        <div class="rounded-lg bg-white border border-gray-200 p-3"><p class="text-gray-500 text-xs">จำนวนบันทึกทั้งหมด</p><p id="ov-total-records" class="text-lg font-bold text-gray-800">0</p></div>
                                        <div class="rounded-lg bg-white border border-green-200 p-3"><p class="text-green-700 text-xs">มาเรียน</p><p id="ov-present" class="text-lg font-bold text-green-800">0</p></div>
                                        <div class="rounded-lg bg-white border border-yellow-200 p-3"><p class="text-yellow-700 text-xs">ลา</p><p id="ov-leave" class="text-lg font-bold text-yellow-800">0</p></div>
                                        <div class="rounded-lg bg-white border border-red-200 p-3"><p class="text-red-700 text-xs">ขาด</p><p id="ov-absent" class="text-lg font-bold text-red-800">0</p></div>
                                        <div class="rounded-lg bg-white border border-indigo-200 p-3"><p class="text-indigo-700 text-xs">อัตรามาเรียน</p><p id="ov-present-rate" class="text-lg font-bold text-indigo-800">0%</p></div>
                                    </div>

                                    <div class="teacher-overview-tables grid grid-cols-1 xl:grid-cols-3 gap-4">
                                        <div class="xl:col-span-2 teacher-table-wrap overflow-x-auto">
                                            <table class="teacher-table teacher-overview-students-table w-full text-sm text-left">
                                                <thead>
                                                    <tr>
                                                        <th class="px-3 py-2 text-center">เลขที่</th>
                                                        <th class="px-3 py-2">ชื่อ-สกุล</th>
                                                        <th class="px-3 py-2 text-center">มา</th>
                                                        <th class="px-3 py-2 text-center">ลา</th>
                                                        <th class="px-3 py-2 text-center">ขาด</th>
                                                        <th class="px-3 py-2 text-center">รวม</th>
                                                        <th class="px-3 py-2 text-center">มาเรียน%</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="overview-tbody" class="divide-y divide-gray-100">
                                                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">ยังไม่มีข้อมูลภาพรวม</td></tr>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="teacher-table-wrap overflow-x-auto">
                                            <table class="teacher-table teacher-overview-daily-table w-full text-sm text-left">
                                                <thead>
                                                    <tr>
                                                        <th class="px-3 py-2">วันที่</th>
                                                        <th class="px-3 py-2 text-center">มา/ลา/ขาด</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="overview-daily-body" class="divide-y divide-gray-100">
                                                    <tr><td colspan="2" class="px-4 py-6 text-center text-gray-500">ยังไม่มีข้อมูลรายวัน</td></tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </section>
                            </div>
                        </section>

                        <section id="view-report" class="teacher-view hidden teacher-page-card teacher-report-section overflow-hidden">
                            <div class="teacher-card-header">
                                <div>
                                    <h3>รายงานผลกิจกรรมชุมนุม (แนบรูป)</h3>
                                    <p>บันทึกผลกิจกรรม แนบภาพ และส่งออกเอกสาร PDF</p>
                                </div>
                            </div>
                            <div class="report-workflow">
                                <section class="report-step">
                                    <h4 class="report-step-title">1) สรุปกิจกรรม</h4>
                                    <div id="report-submission-status" class="report-submission-status is-pending">ยังไม่มีรายงานกิจกรรม สามารถบันทึกได้ทันที</div>
                                    <p class="report-step-subtitle">บันทึกซ้ำได้ ข้อมูลล่าสุดจะแทนที่ข้อมูลเดิมทันที</p>
                                    <textarea id="report-notes" rows="10" placeholder="บันทึกรายละเอียดกิจกรรมชุมนุม (สามารถแก้ไขและบันทึกซ้ำได้)..."></textarea>
                                </section>

                                <section class="report-step">
                                    <h4 class="report-step-title">2) กระดานรูปภาพ (Drag & Drop)</h4>
                                    <p class="report-step-subtitle">ลากรูปมาวางหรือแตะเพื่อเลือกรูป</p>
                                    <div class="report-dropzone-grid">
                                        <div class="report-upload-card">
                                            <p class="report-upload-label">รูปกิจกรรมที่ 1</p>
                                            <div class="report-dropzone" data-input-id="input-img1" data-preview-id="preview-img1" role="button" tabindex="0" aria-label="Upload activity image 1">
                                                <img id="preview-img1" src="assets/no-image.svg" alt="Activity 1">
                                                <div class="report-dropzone-overlay">
                                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.9A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                                                    </svg>
                                                    <span>Drop image or click to choose</span>
                                                </div>
                                            </div>
                                            <input type="file" id="input-img1" accept="image/*" class="hidden" onchange="previewImage(this,'preview-img1')">
                                            <div class="report-upload-actions">
                                                <span id="report-file-name-1" class="report-file-name">ยังไม่เลือกไฟล์</span>
                                            </div>
                                        </div>

                                        <div class="report-upload-card">
                                            <p class="report-upload-label">รูปกิจกรรมที่ 2</p>
                                            <div class="report-dropzone" data-input-id="input-img2" data-preview-id="preview-img2" role="button" tabindex="0" aria-label="Upload activity image 2">
                                                <img id="preview-img2" src="assets/no-image.svg" alt="Activity 2">
                                                <div class="report-dropzone-overlay">
                                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.9A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                                                    </svg>
                                                    <span>Drop image or click to choose</span>
                                                </div>
                                            </div>
                                            <input type="file" id="input-img2" accept="image/*" class="hidden" onchange="previewImage(this,'preview-img2')">
                                            <div class="report-upload-actions">
                                                <span id="report-file-name-2" class="report-file-name">ยังไม่เลือกไฟล์</span>
                                            </div>
                                        </div>
                                    </div>
                                </section>

                                <section class="report-step">
                                    <h4 class="report-step-title">3) บันทึกและส่งรายงาน</h4>
                                    <div class="report-action-stack">
                                        <button id="report-save-btn" onclick="saveReportData()" class="btn btn-primary">บันทึกผลกิจกรรม</button>
                                    </div>
                                </section>

                                <section class="report-step">
                                    <h4 class="report-step-title">4) ส่งออกเอกสาร</h4>
                                    <div class="report-action-stack">
                                        <button id="report-export-btn" onclick="exportReportPDF()" class="btn btn-secondary">Export PDF</button>
                                    </div>
                                </section>
                            </div>
                        </section>
                    </div>
                <?php endif; ?>
            </main>

            <footer class="admin-footer site-footer-shell">
                <p class="site-footer-line">&copy; 2025 นายกษิดิ์พัฒน์ สุมนัสพงศ์ ครูโรงเรียนศรียาภัย. All rights reserved.</p>
            </footer>
        </div>
    </div>

    <div id="sidebar-overlay" onclick="toggleTeacherSidebar()" class="fixed inset-0 bg-black/50 z-30 hidden lg:hidden"></div>

    <?php if ($club && $canManageClub): ?>
        <div id="club-name-modal" class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-sm p-4 overflow-y-auto">
            <div class="min-h-full flex items-center justify-center">
                <div class="w-full max-w-5xl bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden max-h-[92vh] flex flex-col">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="text-lg font-bold text-gray-800">แก้ข้อมูลชุมนุม</h3>
                    <button type="button" onclick="closeClubNameModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none" aria-label="Close">&times;</button>
                </div>
                <div class="p-5 overflow-y-auto space-y-5">
                    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,0.92fr)_minmax(0,1.08fr)] gap-5">
                        <section class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5 shadow-sm space-y-4">
                            <div>
                                <h4 class="text-sm font-bold text-gray-800 inline-flex items-center gap-2">
                                    <svg class="w-4 h-4 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"></path>
                                    </svg>
                                    ข้อมูลชุมนุม
                                </h4>
                                <p class="mt-1 text-xs text-gray-500">ปรับชื่อชุมนุมและห้องเรียนได้จากหน้าต่างเดียวกัน</p>
                            </div>
                            <div>
                                <label for="club-name-edit-input" class="block text-sm font-semibold text-gray-700 mb-2">ชื่อชุมนุม</label>
                                <input id="club-name-edit-input" type="text" maxlength="255" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none bg-white" placeholder="กรอกชื่อชุมนุม">
                            </div>
                            <div class="space-y-2.5">
                                <label class="block text-sm font-semibold text-gray-700">สถานที่เรียน</label>
                                <div id="setup-selected-places" class="min-h-[50px] rounded-xl border border-dashed border-emerald-200 bg-emerald-50/40 px-3 py-2 flex flex-wrap items-center gap-2"></div>
                                <button type="button" onclick="openSetupPlacePickerModal()" class="w-full inline-flex items-center justify-between gap-2 rounded-xl border-2 border-emerald-200 bg-white px-3 py-2.5 text-sm font-medium text-emerald-700 shadow-sm hover:bg-emerald-50 hover:border-emerald-300 transition">
                                    <span class="inline-flex items-center gap-2">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                                            <circle cx="12" cy="10" r="2.5"></circle>
                                        </svg>
                                        เปิดรายการห้องเรียน
                                    </span>
                                    <span class="inline-flex items-center gap-1 text-xs text-emerald-500">
                                        ค้นหา
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                        </svg>
                                    </span>
                                </button>
                                <p id="setup-place-helper" class="text-xs text-emerald-700">ห้องที่มีชุมนุมอื่นใช้แล้วจะไม่แสดงในรายการค้นหา</p>
                            </div>
                            <p class="text-xs text-gray-500">ระบบจะอัปเดตชื่อชุมนุมและสถานที่เรียนทันทีหลังบันทึก</p>
                        </section>

                        <section id="club-advisor-manage-panel" class="rounded-2xl border border-indigo-100 bg-indigo-50/40 p-4 sm:p-5 shadow-sm space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-sm font-bold text-gray-800 inline-flex items-center gap-2">
                                        <svg class="w-4 h-4 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                                            <circle cx="8.5" cy="7" r="3"></circle>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 8v6M23 11h-6"></path>
                                        </svg>
                                        จัดการครูที่ปรึกษา
                                    </h4>
                                    <p class="mt-1 text-xs text-gray-500">เพิ่มครูร่วมและลบครูออกจากชุมนุมได้จากส่วนนี้</p>
                                </div>
                                <span id="advisor-current-count" class="text-[11px] font-semibold px-2 py-1 rounded-full bg-indigo-100 text-indigo-700">0 คน</span>
                            </div>
                            <div class="rounded-xl border border-indigo-100 bg-white px-4 py-3">
                                <p id="advisor-manage-note" class="text-xs text-gray-500"></p>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                <section class="rounded-xl border border-gray-200 bg-white p-4 space-y-3">
                                    <div class="flex items-center justify-between">
                                        <h5 class="text-sm font-semibold text-gray-800">ครูที่ปรึกษาปัจจุบัน</h5>
                                        <span class="text-[11px] text-gray-500">ลบได้ทีละคน</span>
                                    </div>
                                    <p class="text-xs text-gray-500">แตะปุ่ม <span class="font-semibold text-rose-600">ลบออก</span> เพื่อนำครูออกจากชุมนุม</p>
                                    <div id="advisor-current-list" class="space-y-2 max-h-[360px] overflow-y-auto pr-1"></div>
                                </section>

                                <section id="advisor-teacher-picker" class="rounded-xl border border-gray-200 bg-white p-4 space-y-3">
                                    <div class="flex items-center justify-between">
                                        <h5 class="text-sm font-semibold text-gray-800">เลือกครูที่จะเพิ่ม</h5>
                                        <p id="advisor-selection-hint" class="text-[11px] text-indigo-700 bg-indigo-50 px-2 py-1 rounded-full">เลือกได้หลายคน</p>
                                    </div>

                                    <div class="rounded-lg border border-indigo-100 bg-indigo-50/50 p-3">
                                        <div class="flex items-center justify-between mb-2">
                                            <p class="text-xs font-semibold text-indigo-700">รายการที่เลือก</p>
                                            <button id="advisor-clear-selection-btn" type="button" onclick="clearAdvisorCandidates()" class="text-xs font-medium text-indigo-600 hover:text-indigo-800 disabled:opacity-40 disabled:cursor-not-allowed">ล้างรายการ</button>
                                        </div>
                                        <div id="advisor-selected-list" class="min-h-[50px] rounded-lg border border-indigo-200 bg-white px-3 py-2 flex flex-wrap items-center gap-2">
                                            <span class="text-sm text-gray-500">ยังไม่ได้เลือกครูที่จะเพิ่ม</span>
                                        </div>
                                    </div>

                                    <div>
                                        <label for="advisor-search" class="block text-xs font-semibold text-gray-600 mb-1.5">ค้นหาครูที่ว่าง (ชื่อ / รหัสครู)</label>
                                        <input id="advisor-search" type="text" autocomplete="off" onfocus="openAdvisorDropdown()" oninput="onAdvisorSearchInput()" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none bg-white" placeholder="พิมพ์ชื่อครูหรือรหัสครูเพื่อค้นหา">
                                        <p id="advisor-results-count" class="mt-1 text-[11px] text-gray-500">พบ 0 คน</p>
                                        <div id="advisor-results" class="mt-2 bg-white border border-gray-200 rounded-lg shadow-sm max-h-[280px] overflow-y-auto"></div>
                                    </div>

                                    <div class="flex justify-end">
                                        <button id="advisor-save-btn" type="button" onclick="addSelectedAdvisors()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">บันทึกการเพิ่มครู</button>
                                    </div>
                                </section>
                            </div>
                        </section>
                    </div>
                </div>
                <div class="px-5 py-4 border-t border-gray-100 bg-white flex justify-end gap-2">
                    <button type="button" onclick="closeClubNameModal()" class="btn btn-secondary btn-sm">ยกเลิก</button>
                    <button id="club-name-save-btn" type="button" onclick="saveClubName()" class="btn btn-primary btn-sm">บันทึกข้อมูลชุมนุม</button>
                </div>
            </div>
            </div>
        </div>
    <?php endif; ?>

    <script>
    window.TEACHER_DASHBOARD = {
        clubId: <?php echo (int)($club['id'] ?? 0); ?>,
        clubName: <?php echo json_encode((string)($club['name'] ?? ''), JSON_UNESCAPED_UNICODE); ?>,
        clubTeacherNames: <?php echo json_encode((string)($club['teacher_name'] ?? ''), JSON_UNESCAPED_UNICODE); ?>,
        schoolName: <?php echo json_encode((string)$schoolName, JSON_UNESCAPED_UNICODE); ?>,
        termLabel: <?php echo json_encode((string)$activeTermLabel, JSON_UNESCAPED_UNICODE); ?>,
        clubMaxSeats: <?php echo (int)($club['max_seats'] ?? 0); ?>,
        teacherName: <?php echo json_encode((string)($user['name'] ?? ''), JSON_UNESCAPED_UNICODE); ?>,
        teacherId: <?php echo (int)($user['id'] ?? 0); ?>,
        registrationOpen: <?php echo $isOpen ? 'true' : 'false'; ?>,
        isClubCreator: <?php echo $isClubCreator ? 'true' : 'false'; ?>,
        canManageClub: <?php echo $canManageClub ? 'true' : 'false'; ?>,
        creatorTeacherId: <?php echo (int)($club['created_by_teacher_id'] ?? 0); ?>,
        seatsPerTeacher: <?php echo (int)CLUB_SEATS_PER_TEACHER; ?>,
        themeColors: <?php echo json_encode($themeColors, JSON_UNESCAPED_UNICODE); ?>
    };
    window.APP_REALTIME = {
        wsEnabled: <?php echo json_encode((bool)($realtimeConfig['ws_enabled'] ?? true)); ?>,
        wsScheme: <?php echo json_encode((string)($realtimeConfig['ws_scheme'] ?? 'auto')); ?>,
        wsHost: <?php echo json_encode((string)($realtimeConfig['ws_host'] ?? '')); ?>,
        wsPort: <?php echo json_encode((int)($realtimeConfig['ws_port'] ?? 0)); ?>,
        wsPath: <?php echo json_encode((string)($realtimeConfig['ws_path'] ?? '/ws')); ?>,
        fallbackMinMs: <?php echo json_encode((int)($realtimeConfig['fallback_min_ms'] ?? 20000)); ?>,
        fallbackMaxMs: <?php echo json_encode((int)($realtimeConfig['fallback_max_ms'] ?? 30000)); ?>
    };
    window.__JSVER = <?php echo (int)$teacherJsVersion; ?>;
    </script>
    <script src="assets/js/realtime_ws.js?v=<?php echo (int)$teacherJsVersion; ?>"></script>
    <script src="assets/js/responsive_tables.js?v=<?php echo (int)$teacherJsVersion; ?>"></script>
    <script type="module" charset="UTF-8" src="assets/js/teacher_dashboard.js?v=<?php echo (int)$teacherJsVersion; ?>"></script>
</body>
</html>

