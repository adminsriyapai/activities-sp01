<?php
/**
 * หน้า Admin Panel — Dashboard Layout
 * Sidebar + Header + Main Content + Footer
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/realtime.php';
require_once __DIR__ . '/includes/functions.php';
startSession();
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);

if (!isAdmin()) {
    header('Location: index.php');
    exit;
}

$pdo = getDB();
$rawBrandingConfig = getSystemConfig($pdo);
$branding = getBrandingConfig($rawBrandingConfig);
$realtimeConfig = getRealtimeConfig();
$systemName = (string)($branding['system_name'] ?? 'ระบบเลือกกิจกรรมชุมนุม');
$schoolName = (string)($branding['school_name'] ?? 'โรงเรียนศรียาภัย');
$siteLogo = (string)($branding['site_logo'] ?? 'SP_LOGO-1536x1536-1.png');
$siteFavicon = (string)($branding['site_favicon'] ?? 'SP_LOGO-1536x1536-1.png');
$themeColors = getThemeColorConfig($rawBrandingConfig);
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

// Prevent caching
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <title><?php echo e($systemName); ?> - Admin Panel</title>
    <link rel="icon" href="<?php echo e($siteFavicon); ?>" type="image/png">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

    <!-- Google Fonts: Sarabun -->
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo file_exists('assets/css/style.css') ? filemtime('assets/css/style.css') : time(); ?>">

    <!-- SlimSelect (v2.8.2 via cdnjs) -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/slim-select/2.8.2/slimselect.min.js"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/slim-select/2.8.2/slimselect.min.css" rel="stylesheet">
    <!-- SheetJS (xlsx) -->
    <script src="https://cdn.sheetjs.com/xlsx-0.20.1/package/dist/xlsx.full.min.js"></script>

    <!-- PDF Support -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    <style>
        :root {
            <?php echo e($themeCssVariables); ?>
            --club-primary: #0b6cf0;
            --club-primary-strong: #0a4dc9;
            --club-primary-soft: #eaf3ff;
            --club-secondary: #0d9488;
            --club-secondary-soft: #ecfeff;
            --club-warm-soft: #fff7ed;
        }

        body {
            font-family: 'Sarabun', sans-serif;
            min-height: 100vh;
            display: flex !important;
            flex-direction: column !important;
            margin: 0;
        }

        #club-form-modal.club-form-backdrop {
            background: rgba(15, 23, 42, 0.56);
            backdrop-filter: blur(8px);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.22s ease;
        }

        #club-form-modal.club-form-backdrop.modal-visible {
            opacity: 1;
            pointer-events: auto;
        }

        .club-form-modal-panel {
            border: 1px solid #d8e7ff;
            border-radius: 22px;
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            box-shadow: 0 26px 64px rgba(15, 23, 42, 0.3);
            overflow: hidden;
            transform: translateY(16px) scale(0.985);
            opacity: 0;
            transition: transform 0.3s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.22s ease;
        }

        #club-form-modal.club-form-backdrop.modal-visible .club-form-modal-panel {
            transform: translateY(0) scale(1);
            opacity: 1;
        }

        .club-form-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 16px;
            border-bottom: 1px solid #e2e8f0;
            background: linear-gradient(130deg, #eaf3ff 0%, #ffffff 52%, #ecfeff 100%);
        }

        .club-form-head-main {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            min-width: 0;
        }

        .club-form-head-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--club-primary), var(--club-secondary));
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 10px 24px rgba(11, 108, 240, 0.3);
            flex: 0 0 auto;
        }

        .club-form-head-kicker {
            margin: 0;
            font-size: 11px;
            line-height: 1.2;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-weight: 700;
            color: var(--club-primary);
        }

        .club-form-head-subtitle {
            margin: 3px 0 0;
            font-size: 12px;
            line-height: 1.4;
            color: #64748b;
        }

        .club-form-close {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            border: 1px solid transparent;
            color: #94a3b8;
            background: rgba(255, 255, 255, 0.9);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .club-form-close:hover {
            color: #475569;
            border-color: #cbd5e1;
            background: #ffffff;
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
        }

        .club-form-scroll {
            padding: 14px 16px 12px;
            max-height: min(82vh, 760px);
            overflow-y: auto;
        }

        .club-form-grid {
            display: grid;
            gap: 12px;
        }

        .club-form-section {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #ffffff;
            padding: 12px;
            box-shadow: 0 1px 0 rgba(15, 23, 42, 0.02);
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .club-form-section:hover {
            border-color: #c7dbff;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.06);
        }

        .club-form-section--info {
            background: linear-gradient(180deg, #ffffff 0%, var(--club-primary-soft) 100%);
        }

        .club-form-section--advisor {
            border-color: #bfdbfe;
            background: linear-gradient(180deg, #eff6ff 0%, #ffffff 100%);
        }

        .club-form-section--levels {
            border-color: #fed7aa;
            background: linear-gradient(180deg, var(--club-warm-soft) 0%, #ffffff 100%);
        }

        .club-form-section--place {
            border-color: #99f6e4;
            background: linear-gradient(180deg, var(--club-secondary-soft) 0%, #ffffff 100%);
        }

        .club-form-section--status {
            border-color: #bae6fd;
            background: linear-gradient(180deg, #f0f9ff 0%, #ffffff 100%);
        }

        .club-form-section-title {
            margin: 0;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #0f172a;
            font-size: 14px;
            font-weight: 800;
            line-height: 1.25;
        }

        .club-form-section-title svg {
            width: 16px;
            height: 16px;
            color: var(--club-primary);
        }

        .club-form-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 6px;
            color: #334155;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.3;
        }

        .club-form-label svg {
            width: 14px;
            height: 14px;
            color: var(--club-primary);
            flex: 0 0 auto;
        }

        .club-form-input-wrap {
            position: relative;
        }

        .club-form-input-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
        }

        .club-form-input-icon--top {
            top: 12px;
            transform: none;
        }

        .club-form-input,
        .club-form-select,
        .club-form-textarea {
            width: 100%;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            background: #ffffff;
            color: #0f172a;
            font-size: 15px;
            line-height: 1.4;
            padding: 10px 12px;
            outline: none;
            transition: all 0.2s ease;
        }

        .club-form-input:focus,
        .club-form-select:focus,
        .club-form-textarea:focus {
            border-color: var(--club-primary);
            box-shadow: 0 0 0 3px rgba(11, 108, 240, 0.16);
        }

        .club-form-input--icon,
        .club-form-textarea--icon {
            padding-left: 36px;
        }

        .club-form-select {
            padding-right: 36px;
            -webkit-appearance: none;
            appearance: none;
            background-image: linear-gradient(45deg, transparent 50%, #64748b 50%), linear-gradient(135deg, #64748b 50%, transparent 50%);
            background-position: calc(100% - 16px) calc(50% - 3px), calc(100% - 11px) calc(50% - 3px);
            background-size: 5px 5px, 5px 5px;
            background-repeat: no-repeat;
        }

        .club-form-helper {
            margin-top: 6px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.35;
        }

        .club-form-add-teacher-btn {
            width: 100%;
            padding: 10px 12px;
            border-radius: 12px;
            border: 2px dashed #93c5fd;
            background: #ffffff;
            color: var(--club-primary);
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: all 0.2s ease;
        }

        .club-form-add-teacher-btn:hover {
            border-color: var(--club-primary);
            background: #eff6ff;
            color: var(--club-primary-strong);
        }

        .teacher-search-row {
            display: flex;
            align-items: center;
            gap: 8px;
            position: relative;
        }

        .teacher-search-leading {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
            z-index: 2;
        }

        .teacher-search-row .teacher-search-input {
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            background: #ffffff;
            font-size: 14px;
            line-height: 1.35;
            padding: 10px 12px 10px 34px;
        }

        .teacher-search-row .teacher-search-input:focus {
            border-color: var(--club-primary);
            box-shadow: 0 0 0 3px rgba(11, 108, 240, 0.14);
            outline: none;
        }

        .teacher-search-row .teacher-search-dropdown {
            margin-top: 6px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.14);
        }

        .teacher-search-remove {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            border: 1px solid #fecaca;
            color: #dc2626;
            background: #fff1f2;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            flex: 0 0 auto;
        }

        .teacher-search-remove:hover {
            background: #fee2e2;
            border-color: #fda4af;
            color: #b91c1c;
        }

        .club-level-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 8px;
        }

        .club-level-option {
            border: 1px solid #dbe3ef;
            border-radius: 12px;
            background: #ffffff;
            padding: 9px 10px;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 700;
            color: #1e293b;
            transition: all 0.2s ease;
        }

        .club-level-option:hover {
            border-color: #7dd3fc;
            background: #f0f9ff;
        }

        .club-level-option input[type="checkbox"],
        .club-level-option input[type="radio"] {
            width: 16px;
            height: 16px;
            accent-color: var(--club-primary);
            flex: 0 0 auto;
        }

        .club-level-option--preset {
            align-items: flex-start;
            gap: 10px;
            padding: 10px 11px;
        }

        .club-level-option-body {
            display: grid;
            gap: 2px;
            min-width: 0;
        }

        .club-level-option-title {
            font-size: 13px;
            line-height: 1.25;
            font-weight: 800;
            color: #0f172a;
        }

        .club-level-option-desc {
            font-size: 11px;
            line-height: 1.3;
            color: #64748b;
        }

        .club-form-actions {
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.2), rgba(248, 250, 252, 0.82));
            position: sticky;
            bottom: 0;
            z-index: 4;
        }

        .club-form-btn-cancel,
        .club-form-btn-submit {
            flex: 1;
            border-radius: 12px;
            padding: 10px 14px;
            font-size: 14px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: all 0.2s ease;
        }

        .club-form-btn-cancel {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #475569;
        }

        .club-form-btn-cancel:hover {
            background: #f8fafc;
            color: #1e293b;
            border-color: #94a3b8;
        }

        .club-form-btn-submit {
            border: 1px solid var(--club-primary-strong);
            color: #ffffff;
            background: linear-gradient(90deg, var(--club-primary) 0%, var(--club-secondary) 100%);
            box-shadow: 0 12px 24px rgba(11, 108, 240, 0.25);
        }

        .club-form-btn-submit:hover {
            filter: brightness(1.03);
            transform: translateY(-1px);
        }

        @media (max-width: 640px) {
            .club-form-head {
                padding: 12px 12px;
            }

            .club-form-head-icon {
                width: 36px;
                height: 36px;
                border-radius: 10px;
            }

            .club-form-scroll {
                padding: 10px 10px 10px;
                max-height: 82vh;
            }

            .club-form-section {
                border-radius: 14px;
                padding: 10px;
            }

            .club-form-input,
            .club-form-select,
            .club-form-textarea {
                font-size: 16px;
            }

            .club-level-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
</head>

<body class="admin-page" style="display:flex;flex-direction:column;min-height:100vh;margin:0;">


    <!-- ========== HEADER (Full Width Top) ========== -->
    <header class="admin-header">
        <div class="flex items-center gap-3">
            <!-- Mobile Hamburger -->
            <button id="sidebar-toggle" onclick="toggleSidebar()"
                class="lg:hidden p-2 rounded-lg hover:bg-gray-100 text-gray-500 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center gap-3">
                 <img id="brand-logo-header" src="<?php echo e($siteLogo); ?>" alt="Logo" class="w-8 h-8 object-contain">
                 <div>
                    <h1 id="page-title" class="text-base font-bold text-gray-800"><?php echo e($systemName); ?></h1>
                    <p id="header-brand-meta" class="text-[11px] text-gray-500 leading-tight truncate max-w-[52vw] sm:max-w-none">
                        <span id="header-school-name"><?php echo e($schoolName); ?></span>
                        <span id="header-meta-divider" class="mx-1">|</span>
                        <span id="header-term-label"><?php echo e($activeTermLabel); ?></span>
                    </p>
                 </div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <!-- System Status Badge -->
            <div id="header-status-badge" class="hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span>
                <span id="header-status-text">ระบบเปิด</span>
            </div>
            <span class="text-sm text-gray-400 hidden md:inline">Welcome, Admin</span>
        </div>
    </header>

    <!-- ==================== LAYOUT WRAPPER (Sidebar + Content) ==================== -->
    <div class="admin-layout">

        <!-- ========== SIDEBAR ========== -->
        <aside id="admin-sidebar" class="admin-sidebar">
            <!-- Sidebar Header removed (now in top header) or kept minimal used for mobile brand if needed, 
                 but for this layout request, sidebar usually just starts with nav. 
                 Let's keep the user profile/brand part optional or simplified if it duplicates the top header. 
                 For now, I will keep the sidebar structure but maybe hide the top brand part via CSS if preferred, or keep it.
                 Actually, the user asked for Header Top. The Sidebar usually sits below.
            -->
            
            <!-- Navigation -->
            <nav class="admin-sidebar-nav flex-1 py-4 px-3 space-y-1 overflow-y-auto custom-scrollbar">
                <p class="px-3 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-widest">เมนูหลัก</p>

                <button id="nav-dashboard" onclick="showAdminView('dashboard')"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                    </svg>
                    <span>Dashboard</span>
                </button>

                <p class="px-3 mt-4 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-widest">จัดการข้อมูล</p>

                <button id="nav-clubs" onclick="showAdminView('clubs')"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                    <span>จัดการชุมนุม</span>
                </button>

                <button id="nav-teachers" onclick="showAdminView('teachers')"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                    <span>จัดการครู</span>
                </button>

                <button id="nav-students" onclick="showAdminView('students')"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5l4-2.222"></path>
                    </svg>
                    <span>จัดการนักเรียน</span>
                </button>

                <button id="nav-places" onclick="showAdminView('places')"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0L6.343 16.657A8 8 0 1117.657 16.657z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                    <span>จัดการสถานที่เรียน</span>
                </button>

                <button id="nav-attendance" onclick="showAdminView('attendance')"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2m-4 0h4m-4 0a2 2 0 104 0m-4 0a2 2 0 11-4 0"></path>
                    </svg>
                    <span>สรุปรายงานกิจกรรม</span>
                </button>

                <p class="px-3 mt-4 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-widest">ระบบ</p>

                <button id="nav-system" onclick="showAdminView('system')"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                    <span>ตั้งค่าระบบ</span>
                </button>
                    
                <button id="nav-system-update" onclick="runMigration()"
                    class="sidebar-link w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                    </svg>
                    <span>อัปเดตฐานข้อมูล</span>
                </button>
            </nav>

            <!-- Sidebar Footer -->
            <div class="admin-sidebar-user p-4 border-t border-gray-100">
                <div class="flex items-center gap-3 mb-3 px-1">
                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-orange-400 to-red-500 flex items-center justify-center text-white text-xs font-bold shadow-sm">A</div>
                    <div class="sidebar-brand">
                        <p class="text-sm font-semibold text-gray-700">Admin</p>
                        <p class="text-xs text-gray-400">ผู้ดูแลระบบ</p>
                    </div>
                </div>
                <div class="flex gap-2">
                    <a href="reset_password.php"
                        class="flex-1 text-center text-xs px-2 py-1.5 rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200 transition font-medium">เปลี่ยน</a>
                    <button onclick="adminLogout()"
                        class="flex-1 text-xs px-2 py-1.5 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition font-medium">ออกจากระบบ</button>
                </div>
            </div>
        </aside>

        <!-- ========== MAIN AREA (Header + Content + Footer) ========== -->
        <div class="admin-main">


            <!-- ========== HEADER MOVED TO TOP ========== -->

            <!-- ========== CONTENT ========== -->
            <main class="admin-content custom-scrollbar">

                <!-- ===== VIEW: DASHBOARD ===== -->
                <div id="view-dashboard" class="view-section">
                    <!-- Stats Cards -->
                    <div id="admin-stats-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6"></div>

                    <!-- Charts -->
                    <div id="admin-charts-grid" class="mb-6"></div>

                    <!-- Level Capacity Insights -->
                    <div id="admin-level-capacity-insights" class="mb-6"></div>
                </div>

                <!-- ===== VIEW: CLUBS ===== -->
                <div id="view-clubs" class="view-section hidden">
                    <!-- Club Header -->
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">จัดการชุมนุม</h2>
                            <p class="text-sm text-gray-400 mt-0.5">เพิ่ม แก้ไข ลบข้อมูลชุมนุมกิจกรรม</p>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <button onclick="openClubImportModal()"
                                class="text-sm font-medium bg-emerald-600 text-white hover:bg-emerald-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                                นำเข้า CSV
                            </button>
                            <button onclick="openPasteImportModal('clubs')"
                                class="text-sm font-medium bg-sky-600 text-white hover:bg-sky-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h8m-8 4h8m-8 4h5m5 4H6a2 2 0 01-2-2V5a2 2 0 012-2h8.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                วาง Google Sheet
                            </button>
                            <button onclick="exportClubsExcel()"
                                class="text-sm font-medium bg-emerald-600 text-white hover:bg-emerald-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3M3 17V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"></path></svg>
                                Export Excel
                            </button>
                            <button onclick="openClubForm()"
                                class="text-sm font-medium bg-indigo-600 text-white hover:bg-indigo-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                เพิ่มชุมนุมใหม่
                            </button>
                        </div>
                    </div>
                    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 mb-4">
                        <div class="grid grid-cols-1 xl:grid-cols-4 gap-3 items-end">
                            <div class="relative xl:col-span-2">
                                <label class="block text-xs font-semibold text-gray-500 mb-1.5">ค้นหาชุมนุม</label>
                                <svg class="absolute left-3 top-[33px] w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                                <input type="text" id="club-search" placeholder="ชื่อชุมนุม, ครูที่ปรึกษา, สถานที่, ระดับชั้น..."
                                    class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 mb-1.5">สถานะการเปิดรับ</label>
                                <select id="club-status-filter"
                                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="active">เปิดรับ</option>
                                    <option value="inactive">ปิดรับ</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 mb-1.5">ระดับชั้นที่รับ</label>
                                <select id="club-level-filter"
                                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="all_levels">ทุกระดับชั้น</option>
                                    <option value="m123">ม.1, ม.2, ม.3</option>
                                    <option value="m456">ม.4, ม.5, ม.6</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 xl:grid-cols-4 gap-3 items-end mt-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 mb-1.5">ความจุชุมนุม</label>
                                <select id="club-capacity-filter"
                                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="available">ยังไม่เต็ม</option>
                                    <option value="full">เต็มแล้ว</option>
                                </select>
                            </div>
                            <div id="club-info-bar" class="xl:col-span-3 px-4 py-2.5 rounded-lg bg-indigo-50/60 border border-indigo-100 text-sm text-indigo-900">
                                กำลังโหลดข้อมูลชุมนุม...
                            </div>
                        </div>
                    </div>
                    <!-- Club Grid -->
                    <div id="admin-club-list" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-5"></div>
                </div>

                <!-- ===== VIEW: TEACHERS ===== -->
                <div id="view-teachers" class="view-section hidden">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">จัดการครูที่ปรึกษา</h2>
                            <p class="text-sm text-gray-400 mt-0.5">ดูข้อมูล รีเซ็ตรหัสผ่าน จัดการบัญชีครู</p>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <button onclick="downloadTeacherTemplate()"
                                class="text-sm font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3M3 17V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"></path></svg>
                                Template CSV
                            </button>
                            <button onclick="openTeacherImportModal()"
                                class="text-sm font-medium bg-blue-600 text-white hover:bg-blue-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                                นำเข้า CSV
                            </button>
                            <button onclick="openPasteImportModal('teachers')"
                                class="text-sm font-medium bg-sky-600 text-white hover:bg-sky-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h8m-8 4h8m-8 4h5m5 4H6a2 2 0 01-2-2V5a2 2 0 012-2h8.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                วาง Google Sheet
                            </button>
                            <button onclick="openTeacherForm()"
                                class="text-sm font-medium bg-indigo-600 text-white hover:bg-indigo-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                เพิ่มครูใหม่
                            </button>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 mb-4">
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 items-end">
                            <div class="relative lg:col-span-2">
                                <label class="block text-xs font-semibold text-gray-500 mb-1.5">ค้นหาข้อมูลครู</label>
                                <svg class="absolute left-3 top-[33px] w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                                <input type="text" id="teacher-search" placeholder="ชื่อครู, รหัสครู, เลขประชาชน, ชื่อชุมนุม..."
                                    class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 mb-1.5">ตัวกรองสถานะชุมนุม</label>
                                <select id="teacher-club-filter"
                                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="has_club">มีชุมนุมแล้ว</option>
                                    <option value="no_club">ยังไม่มีชุมนุม</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Teacher Table Container -->
                    <div id="teacher-panel-card" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                        <div id="teacher-info-bar" class="bg-indigo-50/50 px-6 py-2 border-b border-gray-100 text-sm text-indigo-900">
                            กำลังโหลดข้อมูลครู...
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-100/80 border-b border-slate-200 text-[11px] uppercase text-slate-600 font-semibold tracking-wider">
                                        <th class="px-6 py-4 w-16">ลำดับ</th>
                                        <th class="px-6 py-4 w-32">รหัสครู</th>
                                        <th class="px-6 py-4 min-w-[220px]">ชื่อครู</th>
                                        <th class="px-6 py-4 w-44">เลขประชาชน</th>
                                        <th class="px-6 py-4 w-36">สถานะชุมนุม</th>
                                        <th class="px-6 py-4 min-w-[280px]">ชุมนุมที่รับผิดชอบ</th>
                                        <th class="px-6 py-4 w-44 text-center">จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody id="teacher-list-tbody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                        <div id="teacher-list-cards" class="hidden"></div>
                        <div id="teacher-empty" class="hidden py-12 text-center text-gray-400">
                            <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                            <p class="text-sm">ยังไม่มีข้อมูลครู</p>
                        </div>
                        <div id="teacher-pagination" class="bg-white px-6 py-4 border-t border-gray-100 flex items-center justify-between hidden"></div>
                    </div>
                </div>

                <!-- ===== VIEW: STUDENTS ===== -->
                <div id="view-students" class="view-section hidden">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">จัดการนักเรียน</h2>
                            <p class="text-sm text-gray-400 mt-0.5">ค้นหา กรองข้อมูล นำเข้า/ส่งออกรายชื่อ</p>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <button onclick="openStudentForm()"
                                class="text-sm font-medium bg-indigo-600 text-white hover:bg-indigo-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                เพิ่มนักเรียน
                            </button>
                            <button onclick="showImportModal()"
                                class="text-sm font-medium bg-blue-600 text-white hover:bg-blue-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                                นำเข้า CSV
                            </button>
                            <button onclick="openPasteImportModal('students')"
                                class="text-sm font-medium bg-sky-600 text-white hover:bg-sky-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h8m-8 4h8m-8 4h5m5 4H6a2 2 0 01-2-2V5a2 2 0 012-2h8.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                วาง Google Sheet
                            </button>
                            <button onclick="exportExcel()"
                                class="text-sm font-medium bg-emerald-600 text-white hover:bg-emerald-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3M3 17V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"></path></svg>
                                Export Excel
                            </button>
                            <button onclick="exportTablesPDF()"
                                class="text-sm font-medium bg-rose-600 text-white hover:bg-rose-700 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                                Export PDF
                            </button>
                            <button onclick="deleteAllStudents()"
                                class="text-sm font-medium bg-red-700 text-white hover:bg-red-800 px-4 py-2 rounded-lg shadow-sm hover:shadow transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3M4 7h16"></path></svg>
                                ลบข้อมูลนักเรียนทั้งหมด
                            </button>
                        </div>
                    </div>

                    <!-- Student Filters -->
                    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-5 border-b border-gray-100">
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                                <div class="relative">
                                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                    </svg>
                                    <input type="text" id="admin-search" placeholder="ค้นหาชื่อ หรือ รหัสนักเรียน..."
                                        class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-orange-500 focus:border-orange-500 outline-none transition">
                                </div>
                                <select id="admin-filter-level"
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-orange-500 outline-none transition">
                                    <option value="all">ทุกระดับชั้น</option>
                                    <option value="ม.1">ม.1</option>
                                    <option value="ม.2">ม.2</option>
                                    <option value="ม.3">ม.3</option>
                                    <option value="ม.4">ม.4</option>
                                    <option value="ม.5">ม.5</option>
                                    <option value="ม.6">ม.6</option>
                                </select>
                                <select id="admin-filter-room"
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-orange-500 outline-none transition">
                                    <option value="all">ทุกห้องเรียน</option>
                                </select>
                                <select id="admin-filter-status"
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-orange-500 outline-none transition">
                                    <option value="all">การจอง: ทั้งหมด</option>
                                    <option value="booked">✅ จองแล้ว</option>
                                    <option value="unbooked">❌ ยังไม่จอง</option>
                                </select>
                                <select id="admin-filter-student-status"
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-orange-500 outline-none transition">
                                    <option value="all">สถานะนักเรียน: ทั้งหมด</option>
                                    <option value="active">active (ใช้งานปกติ)</option>
                                    <option value="moved_in">moved_in (ย้ายเข้า)</option>
                                    <option value="moved_out">moved_out (ย้ายออก)</option>
                                    <option value="resigned">resigned (ลาออก)</option>
                                    <option value="graduated">graduated (จบ)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Info Bar -->
                        <div id="admin-info-bar"
                            class="bg-orange-50/50 px-6 py-2 border-b border-gray-100 flex items-center gap-2 text-sm text-orange-900">
                        </div>

                        <!-- Student Table -->
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-gray-50 border-b border-gray-100 text-xs uppercase text-gray-500 font-semibold tracking-wider">
                                        <th class="px-6 py-4">รหัสนักเรียน</th>
                                        <th class="px-6 py-4">ชื่อ-นามสกุล</th>
                                        <th class="px-6 py-4">เพศ</th>
                                        <th class="px-6 py-4">ชั้น / ห้อง / เลขที่</th>
                                        <th class="px-6 py-4">สถานะนักเรียน</th>
                                        <th class="px-6 py-4">สถานะการจอง</th>
                                        <th class="px-6 py-4">กิจกรรมที่จอง</th>
                                        <th class="px-6 py-4 text-center">จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody id="admin-student-tbody" class="divide-y divide-gray-50"></tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <div id="admin-pagination"
                            class="bg-white px-6 py-4 border-t border-gray-100 flex items-center justify-between hidden"></div>
                    </div>
                </div>

                <!-- ===== VIEW: PLACES ===== -->
                <div id="view-places" class="view-section hidden">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">จัดการสถานที่เรียนชุมนุม</h2>
                            <p class="text-sm text-gray-500">เพิ่ม/แก้ไข/ลบ สถานที่ที่ครูเลือกได้ตอนสร้างชุมนุม</p>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <button onclick="openPasteImportModal('places')"
                                class="px-4 py-2 rounded-lg bg-sky-600 text-white hover:bg-sky-700 text-sm font-medium flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h8m-8 4h8m-8 4h5m5 4H6a2 2 0 01-2-2V5a2 2 0 012-2h8.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                วาง Google Sheet
                            </button>
                            <button onclick="openPlaceForm()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 text-sm font-medium">เพิ่มสถานที่</button>
                        </div>
                    </div>
                    <!-- Places Search & Filter -->
                    <div class="bg-white rounded-xl border border-gray-100 p-4 mb-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div class="relative sm:col-span-2 lg:col-span-1">
                                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                                <input type="text" id="places-search" placeholder="ค้นหาชื่อสถานที่..."
                                    class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                            </div>
                            <select id="places-filter-status"
                                class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 outline-none transition">
                                <option value="all">สถานะ: ทั้งหมด</option>
                                <option value="active">เปิดใช้งาน</option>
                                <option value="inactive">ปิดใช้งาน</option>
                            </select>
                            <select id="places-filter-usage"
                                class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 outline-none transition">
                                <option value="all">ใช้งานในชุมนุม: ทั้งหมด</option>
                                <option value="used">มีชุมนุมใช้งาน</option>
                                <option value="unused">ยังไม่มีชุมนุมใช้งาน</option>
                            </select>
                        </div>
                        <p id="places-info-bar" class="text-xs text-gray-500 mt-2"></p>
                    </div>
                    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-slate-100/80 border-b border-slate-200 text-[11px] uppercase text-slate-600 font-semibold tracking-wider">
                                    <tr>
                                        <th class="px-4 py-3 text-left w-16">#</th>
                                        <th class="px-4 py-3 text-left">สถานที่</th>
                                        <th class="px-4 py-3 text-center w-32">สถานะ</th>
                                        <th class="px-4 py-3 text-center w-40">ใช้งานในชุมนุม</th>
                                        <th class="px-4 py-3 text-center w-44">จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody id="admin-places-list" class="divide-y divide-slate-100">
                                    <tr>
                                        <td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">กำลังโหลดข้อมูลสถานที่...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div id="places-pagination"
                            class="px-6 py-4 border-t border-gray-100 flex items-center justify-between hidden"></div>
                    </div>
                </div>

                <!-- ===== VIEW: ATTENDANCE ===== -->
                <div id="view-attendance" class="view-section hidden">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">สรุปรายงานกิจกรรมรายชุมนุม</h2>
                            <p class="text-sm text-gray-400 mt-0.5">แสดงเป็นการ์ดรายชุมนุม พร้อมสถิติด้านขวา และคลิกที่การ์ดเพื่อดูรายงานเชิงลึก</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <input id="admin-attendance-start" type="date" class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                            <span class="text-sm text-gray-500">ถึง</span>
                            <input id="admin-attendance-end" type="date" class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                            <button onclick="loadAdminAttendanceOverview()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 transition">ดูข้อมูล</button>
                            <button onclick="exportAdminAttendanceAllPdf()" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700 transition">Export PDF (รวมทุกชุมนุม)</button>
                        </div>
                    </div>
                    <div class="mb-4">
                        <div class="relative max-w-xl">
                            <input id="admin-attendance-search" type="text" placeholder="ค้นหาชุมนุม, ครูที่ปรึกษา, สถานที่, รหัสชุมนุม" class="w-full pl-10 pr-3 py-2.5 rounded-lg border border-gray-300 bg-white text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                            <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.35-4.35m1.35-5.65a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                        <p id="admin-attendance-search-meta" class="text-xs text-gray-500 mt-1"></p>
                    </div>

                    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_360px] gap-4 mb-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="bg-white rounded-xl border border-sky-200 p-4">
                                <p class="text-xs text-sky-700">ชุมนุมที่แนบรูปกิจกรรม</p>
                                <p id="admin-report-image-count" class="text-2xl font-bold text-sky-800">0 ชุมนุม</p>
                                <p id="admin-report-image-meta" class="text-xs text-slate-500 mt-1">ยังไม่มีข้อมูลในช่วงวันที่นี้</p>
                            </div>
                            <div class="bg-white rounded-xl border border-emerald-200 p-4">
                                <p class="text-xs text-emerald-700">ชุมนุมที่ส่งรายงาน</p>
                                <p id="admin-report-submitted-count" class="text-2xl font-bold text-emerald-800">0 ชุมนุม</p>
                                <p id="admin-report-submitted-meta" class="text-xs text-slate-500 mt-1">ยังไม่มีข้อมูลในช่วงวันที่นี้</p>
                            </div>
                        </div>
                        <div class="bg-white rounded-xl border border-gray-100 p-4">
                            <div class="flex items-start justify-between gap-3 mb-3">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">สัดส่วนการส่งรายงาน</p>
                                    <p id="admin-report-status-caption" class="text-xs text-slate-500 mt-1">ส่งรายงานแล้ว เทียบกับ ยังไม่ส่งรายงาน</p>
                                </div>
                                <div id="admin-report-pending-count" class="text-right text-xs text-rose-600 font-semibold">ยังไม่ส่ง 0 ชุมนุม</div>
                            </div>
                            <div id="admin-report-status-chart" class="min-h-[220px]"></div>
                        </div>
                    </div>

                    <div id="admin-attendance-cards" class="space-y-4">
                        <div class="bg-white rounded-xl border border-gray-100 p-8 text-center text-gray-500">
                            กำลังโหลดข้อมูลรายชุมนุม...
                        </div>
                    </div>
                </div>

                <!-- ===== VIEW: SYSTEM ===== -->
                <div id="view-system" class="view-section hidden">
                    <div class="mb-6">
                        <h2 class="text-xl font-bold text-gray-800">ตั้งค่าระบบ</h2>
                        <p class="text-sm text-gray-400 mt-0.5">เปิด/ปิดระบบ ตั้งค่าเว็บไซต์ จัดการภาคเรียน และรีเซ็ตข้อมูลตามภาคเรียน</p>
                    </div>

                    <div class="space-y-6">
                        <!-- System Status Toggle -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                            <h3 class="text-base font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <svg class="w-5 h-5 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                                สถานะระบบ
                            </h3>
                            <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                                <div class="flex items-center gap-3">
                                    <div id="system-status-icon" class="w-12 h-12 rounded-full flex items-center justify-center bg-green-100 text-green-600">
                                        <svg id="system-icon-svg" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"></path>
                                        </svg>
                                    </div>
                                    <div>
                                        <p class="font-semibold text-gray-700">สถานะการจอง</p>
                                        <p id="system-status-text" class="text-sm text-gray-500">กำลังโหลด...</p>
                                    </div>
                                </div>
                                <button id="system-toggle-btn" onclick="toggleSystem()"
                                    class="relative inline-flex h-10 w-16 items-center rounded-full transition-colors duration-300 focus:outline-none bg-green-500">
                                    <span id="system-toggle-dot" class="inline-block h-8 w-8 transform rounded-full bg-white transition-transform duration-300 shadow-md translate-x-7"></span>
                                </button>
                            </div>
                            <!-- Schedule Info Display -->
                            <div id="schedule-info-display" class="mt-4 p-3 bg-indigo-50/50 rounded-lg border border-indigo-100">
                                <p class="text-sm text-gray-400 italic">กำลังโหลดข้อมูลเวลา...</p>
                            </div>
                        </div>

                        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                            <h3 class="text-base font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m6 4H6a2 2 0 01-2-2v-6a2 2 0 012-2h12a2 2 0 012 2v6a2 2 0 01-2 2zM8 11V7a4 4 0 118 0v4"></path></svg>
                                ALLOW_STUDENT_CANCEL
                            </h3>
                            <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                                <div>
                                    <p class="font-semibold text-gray-700">การยกเลิกด้วยตนเอง</p>
                                    <p class="text-sm text-gray-500">เปิดให้นักเรียนกดยกเลิกการลงทะเบียนเอง</p>
                                </div>
                                <label class="inline-flex items-center cursor-pointer">
                                    <input id="config-allow-student-cancel" type="checkbox" class="sr-only peer">
                                    <div class="relative w-12 h-7 bg-gray-300 peer-focus:outline-none rounded-full peer-checked:bg-red-500 transition-colors after:content-[''] after:absolute after:top-[3px] after:left-[3px] after:bg-white after:border after:border-gray-200 after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-5"></div>
                                </label>
                            </div>
                        </div>
                        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                            <h3 class="text-base font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                ช่วงเวลาเปิด-ปิดการลงทะเบียน
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">เวลาเริ่มให้ลงทะเบียน</label>
                                    <input type="datetime-local" id="config-start-datetime" class="w-full px-3 py-2.5 border border-gray-200 rounded-lg focus:ring-2 focus:ring-amber-500 outline-none text-sm">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">เวลาสิ้นสุด</label>
                                    <input type="datetime-local" id="config-end-datetime" class="w-full px-3 py-2.5 border border-gray-200 rounded-lg focus:ring-2 focus:ring-amber-500 outline-none text-sm">
                                </div>
                            </div>
                        </div>

                        <!-- Config -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                            <h3 class="text-base font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                ตั้งค่าเว็บไซต์
                            </h3>

                            <div class="space-y-4">
                                <section class="rounded-xl border border-indigo-100 bg-indigo-50/50 p-4">
                                    <div class="flex items-center gap-2 mb-3">
                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-indigo-600 text-white text-xs font-bold">1</span>
                                        <h4 class="text-sm font-bold text-indigo-700">ข้อมูลระบบและโรงเรียน</h4>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อระบบ</label>
                                            <input type="text" id="config-system-name" class="w-full px-3 py-2.5 border border-gray-200 rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none text-sm" placeholder="เช่น ระบบเลือกกิจกรรมชุมนุม">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อโรงเรียน</label>
                                            <input type="text" id="config-school-name" class="w-full px-3 py-2.5 border border-gray-200 rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none text-sm" placeholder="เช่น โรงเรียนศรียาภัย">
                                        </div>
                                    </div>
                                </section>

                                <section class="rounded-xl border border-cyan-100 bg-cyan-50/50 p-4">
                                    <div class="flex items-center gap-2 mb-3">
                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-cyan-600 text-white text-xs font-bold">2</span>
                                        <h4 class="text-sm font-bold text-cyan-700">โลโก้และ Favicon</h4>
                                    </div>
                                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
                                        <div class="rounded-lg border border-cyan-100 bg-white p-3">
                                            <div class="flex items-center justify-between gap-2 mb-3">
                                                <p class="text-sm font-semibold text-gray-800">โลโก้ระบบ</p>
                                                <span class="text-[11px] text-gray-500">ปรับขนาดอัตโนมัติ 512x512</span>
                                            </div>
                                            <div class="flex items-center gap-3 mb-3">
                                                <div class="w-16 h-16 rounded-xl border border-gray-200 bg-white flex items-center justify-center p-2">
                                                    <img id="config-logo-preview" src="<?php echo e($siteLogo); ?>" alt="Logo Preview" class="w-full h-full object-contain rounded">
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p id="config-logo-upload-status" class="text-xs text-gray-500 break-all">ยังไม่ได้เลือกไฟล์ใหม่</p>
                                                </div>
                                            </div>
                                            <input id="config-site-logo-file" type="file" accept=".png,.jpg,.jpeg,.webp,.gif" class="hidden" onchange="handleBrandingFileChange('logo', this)">
                                            <div class="flex flex-wrap gap-2 mb-3">
                                                <button type="button" onclick="triggerBrandingFile('logo')" class="px-3 py-2 rounded-lg bg-cyan-600 text-white text-xs font-semibold hover:bg-cyan-700">อัปโหลดโลโก้</button>
                                                <button type="button" id="config-logo-clear-btn" onclick="clearBrandingFile('logo')" class="hidden px-3 py-2 rounded-lg border border-gray-300 bg-white text-gray-600 text-xs font-semibold hover:bg-gray-50">ล้างไฟล์</button>
                                            </div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Path/URL (ถ้าต้องการระบุเอง)</label>
                                            <input type="text" id="config-site-logo" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-cyan-500 outline-none text-xs" placeholder="เช่น assets/logo.png">
                                        </div>

                                        <div class="rounded-lg border border-cyan-100 bg-white p-3">
                                            <div class="flex items-center justify-between gap-2 mb-3">
                                                <p class="text-sm font-semibold text-gray-800">Favicon</p>
                                                <span class="text-[11px] text-gray-500">ปรับขนาดอัตโนมัติ 256x256</span>
                                            </div>
                                            <div class="flex items-center gap-3 mb-3">
                                                <div class="w-14 h-14 rounded-xl border border-gray-200 bg-white flex items-center justify-center p-2">
                                                    <img id="config-favicon-preview" src="<?php echo e($siteFavicon); ?>" alt="Favicon Preview" class="w-full h-full object-contain rounded">
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p id="config-favicon-upload-status" class="text-xs text-gray-500 break-all">ยังไม่ได้เลือกไฟล์ใหม่</p>
                                                </div>
                                            </div>
                                            <input id="config-site-favicon-file" type="file" accept=".png,.jpg,.jpeg,.webp,.gif" class="hidden" onchange="handleBrandingFileChange('favicon', this)">
                                            <div class="flex flex-wrap gap-2 mb-3">
                                                <button type="button" onclick="triggerBrandingFile('favicon')" class="px-3 py-2 rounded-lg bg-cyan-600 text-white text-xs font-semibold hover:bg-cyan-700">อัปโหลด Favicon</button>
                                                <button type="button" id="config-favicon-clear-btn" onclick="clearBrandingFile('favicon')" class="hidden px-3 py-2 rounded-lg border border-gray-300 bg-white text-gray-600 text-xs font-semibold hover:bg-gray-50">ล้างไฟล์</button>
                                            </div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Path/URL (ถ้าต้องการระบุเอง)</label>
                                            <input type="text" id="config-site-favicon" class="w-full px-3 py-2 border border-gray-200 rounded-lg focus:ring-2 focus:ring-cyan-500 outline-none text-xs" placeholder="เช่น assets/favicon.png">
                                        </div>
                                    </div>
                                </section>

                                <section class="rounded-xl border border-violet-100 bg-violet-50/50 p-4">
                                    <div class="flex items-center gap-2 mb-3">
                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-violet-600 text-white text-xs font-bold">3</span>
                                        <h4 class="text-sm font-bold text-violet-700">โทนสีเว็บไซต์</h4>
                                    </div>
                                    <p class="text-xs text-gray-500 mb-3">ปรับสีหลัก/รอง ปุ่ม Badge และ Progress bar ให้ใช้งานทั้งระบบ</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                                        <label class="block">
                                            <span class="block text-xs font-semibold text-gray-700 mb-1">สีหลัก (หัวการ์ด)</span>
                                            <input type="color" id="config-theme-primary-color" value="<?php echo e($themeColors['theme_primary_color'] ?? '#ff8a00'); ?>" class="h-10 w-full rounded-lg border border-gray-200 bg-white cursor-pointer">
                                        </label>
                                        <label class="block">
                                            <span class="block text-xs font-semibold text-gray-700 mb-1">สีรอง (ไล่เฉด)</span>
                                            <input type="color" id="config-theme-secondary-color" value="<?php echo e($themeColors['theme_secondary_color'] ?? '#ff5f6d'); ?>" class="h-10 w-full rounded-lg border border-gray-200 bg-white cursor-pointer">
                                        </label>
                                        <label class="block">
                                            <span class="block text-xs font-semibold text-gray-700 mb-1">สีปุ่ม</span>
                                            <input type="color" id="config-theme-button-color" value="<?php echo e($themeColors['theme_button_color'] ?? '#1d4ed8'); ?>" class="h-10 w-full rounded-lg border border-gray-200 bg-white cursor-pointer">
                                        </label>
                                        <label class="block">
                                            <span class="block text-xs font-semibold text-gray-700 mb-1">สี Badge สถานะ</span>
                                            <input type="color" id="config-theme-badge-color" value="<?php echo e($themeColors['theme_badge_color'] ?? '#16a34a'); ?>" class="h-10 w-full rounded-lg border border-gray-200 bg-white cursor-pointer">
                                        </label>
                                        <label class="block">
                                            <span class="block text-xs font-semibold text-gray-700 mb-1">สี Progress bar</span>
                                            <input type="color" id="config-theme-progress-color" value="<?php echo e($themeColors['theme_progress_color'] ?? '#ff7605'); ?>" class="h-10 w-full rounded-lg border border-gray-200 bg-white cursor-pointer">
                                        </label>
                                    </div>

                                    <div class="mt-4 rounded-lg border border-violet-100 bg-white p-3 space-y-3">
                                        <p class="text-xs font-semibold text-gray-600">ตัวอย่างสี</p>
                                        <div class="rounded-lg px-3 py-2 text-white text-sm font-bold" style="background: linear-gradient(136deg, var(--site-primary-color) 0%, var(--site-secondary-color) 100%);">
                                            ตัวอย่างหัวการ์ดชุมนุม
                                        </div>
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold text-white" style="background: var(--site-badge-color);">
                                            เปิดรับสมัคร
                                        </span>
                                        <div class="h-2 rounded-full bg-slate-200 overflow-hidden">
                                            <div class="h-full rounded-full" style="width: 60%; background: var(--site-progress-color);"></div>
                                        </div>
                                        <button type="button" class="w-full px-3 py-2 rounded-lg text-white text-sm font-bold" style="background: var(--site-button-color);">ลงทะเบียนทันที</button>
                                    </div>
                                </section>

                                <button onclick="saveConfig()" class="w-full px-4 py-2.5 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium transition text-sm">
                                    บันทึกการตั้งค่า
                                </button>
                            </div>
                        </div>

                        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                            <h3 class="text-base font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                ระบบภาคเรียน
                            </h3>
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">ภาคเรียนที่ใช้งานอยู่</label>
                                    <div class="flex flex-col sm:flex-row gap-2">
                                        <select id="active-term-select" class="flex-1 px-3 py-2.5 border border-gray-200 rounded-lg focus:ring-2 focus:ring-emerald-500 outline-none text-sm"></select>
                                        <button onclick="switchAcademicTerm()" class="px-4 py-2.5 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 text-sm font-medium whitespace-nowrap">สลับภาคเรียน</button>
                                    </div>
                                    <p id="active-term-meta" class="text-xs text-gray-500 mt-1"></p>
                                </div>
                                <div class="rounded-lg border border-emerald-100 bg-emerald-50/60 p-3">
                                    <p class="text-sm font-semibold text-emerald-700 mb-2">เพิ่มภาคเรียนใหม่</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                                        <select id="create-term-no" class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 outline-none">
                                            <option value="1">ภาคเรียนที่ 1</option>
                                            <option value="2">ภาคเรียนที่ 2</option>
                                            <option value="3">ภาคเรียนที่ 3</option>
                                        </select>
                                        <input id="create-term-year" type="number" min="2400" max="3000" class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 outline-none" placeholder="ปีการศึกษา เช่น 2568">
                                        <label class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 bg-white text-sm text-gray-700">
                                            <input id="create-term-set-active" type="checkbox" class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                                            <span>ใช้งานทันที</span>
                                        </label>
                                        <button onclick="createAcademicTerm()" class="px-4 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 text-sm font-medium">เพิ่มภาคเรียน</button>
                                    </div>
                                    <p class="text-xs text-emerald-700/80 mt-2">ระบบจะคัดลอกข้อมูลครู และใช้ข้อมูลสถานที่เดิมให้อัตโนมัติเมื่อสร้างภาคเรียนใหม่</p>
                                </div>
                                <div class="rounded-lg border border-red-100 bg-red-50/60 p-3">
                                    <p class="text-sm font-semibold text-red-700 mb-2">ลบภาคเรียน/ปีการศึกษา</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_auto] gap-2">
                                        <select id="delete-term-select" class="px-3 py-2 border border-red-200 rounded-lg text-sm focus:ring-2 focus:ring-red-500 outline-none"></select>
                                        <button onclick="deleteAcademicTerm()" class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 text-sm font-medium whitespace-nowrap">ลบภาคเรียนที่เลือก</button>
                                    </div>
                                    <p class="text-xs text-red-700/80 mt-2">หากลบภาคเรียนที่ใช้งานอยู่ ระบบจะสลับไปยังภาคเรียนอื่นให้อัตโนมัติ</p>
                                </div>
                            </div>
                        </div>

                        <!-- Legacy Config (hidden inputs for backward compatibility) -->
                        <input type="hidden" id="config-m3" value="53">
                        <input type="hidden" id="config-m6" value="52">

                        <!-- Danger Zone -->
                        <div class="bg-white rounded-xl shadow-sm border border-red-100 p-6">
                            <h3 class="text-base font-bold text-red-600 mb-2 flex items-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4.5c-.77-.833-2.694-.833-3.464 0L3.34 16.5c-.77.833.192 2.5 1.732 2.5z"></path></svg>
                                โซนอันตราย
                            </h3>
                            <p class="text-sm text-gray-500 mb-4">ล้างข้อมูลทั้งหมดเฉพาะภาคเรียนที่เลือก (นักเรียน/ครู/ชุมนุม/สมาชิก/การมาเรียน/รายงานกิจกรรม)</p>
                            <div class="flex flex-col sm:flex-row gap-2">
                                <select id="reset-term-select" class="flex-1 px-3 py-2.5 border border-red-200 rounded-lg focus:ring-2 focus:ring-red-500 outline-none text-sm"></select>
                                <button onclick="resetSelectedTermData()"
                                    class="px-5 py-2.5 bg-red-600 text-white rounded-lg hover:bg-red-700 font-medium transition text-sm flex items-center justify-center gap-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    ล้างข้อมูลภาคเรียนที่เลือก
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

            </main>

            <!-- ========== FOOTER ========== -->
            <footer class="admin-footer site-footer-shell">
                <p class="site-footer-line">&copy; 2025 นายกษิดิ์พัฒน์ สุมนัสพงศ์ ครูโรงเรียนศรียาภัย. All rights reserved.</p>
            </footer>
        </div>
    </div>

    <!-- ========== MOBILE SIDEBAR OVERLAY ========== -->
    <div id="sidebar-overlay" onclick="toggleSidebar()" class="fixed inset-0 bg-black/50 z-30 hidden lg:hidden"></div>

    <!-- ==================== MODALS ==================== -->

    <!-- Attendance Detail Modal -->
    <div id="attendance-detail-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
        <div class="absolute inset-0" onclick="closeAdminAttendanceDetail()"></div>
        <div class="relative z-10 bg-white rounded-2xl shadow-2xl w-full max-w-6xl max-h-[92vh] overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-gray-100 bg-gradient-to-r from-indigo-600 to-blue-600 text-white flex items-start justify-between gap-4">
                <div>
                    <h3 id="attendance-detail-title" class="text-lg sm:text-xl font-bold">รายละเอียดการมาเรียนรายชุมนุม</h3>
                    <p id="attendance-detail-subtitle" class="text-xs sm:text-sm text-indigo-100 mt-1">กำลังโหลดข้อมูล...</p>
                </div>
                <button onclick="closeAdminAttendanceDetail()" class="p-1.5 rounded-lg hover:bg-white/15 transition" aria-label="Close">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>

            <div class="p-4 sm:p-5 overflow-y-auto custom-scrollbar bg-slate-50/70 flex-1">
                <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3 mb-4">
                    <div class="bg-white rounded-xl border border-gray-100 px-3 py-3">
                        <p class="text-[11px] text-gray-500">บันทึกทั้งหมด</p>
                        <p id="detail-ov-total" class="text-xl font-bold text-gray-800">0 ครั้ง</p>
                    </div>
                    <div class="bg-white rounded-xl border border-green-200 px-3 py-3">
                        <p class="text-[11px] text-green-700">มาเรียน</p>
                        <p id="detail-ov-present" class="text-xl font-bold text-green-800">0 ครั้ง</p>
                    </div>
                    <div class="bg-white rounded-xl border border-yellow-200 px-3 py-3">
                        <p class="text-[11px] text-yellow-700">ลา</p>
                        <p id="detail-ov-leave" class="text-xl font-bold text-yellow-800">0 ครั้ง</p>
                    </div>
                    <div class="bg-white rounded-xl border border-red-200 px-3 py-3">
                        <p class="text-[11px] text-red-700">ขาด</p>
                        <p id="detail-ov-absent" class="text-xl font-bold text-red-800">0 ครั้ง</p>
                    </div>
                    <div class="bg-white rounded-xl border border-indigo-200 px-3 py-3">
                        <p class="text-[11px] text-indigo-700">อัตรามาเรียน</p>
                        <p id="detail-ov-rate" class="text-xl font-bold text-indigo-800">0%</p>
                    </div>
                </div>

                <div id="attendance-detail-loading" class="hidden bg-white rounded-xl border border-gray-100 p-6 text-center text-gray-500 mb-4">
                    กำลังโหลดรายงาน...
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                        <div class="px-4 py-3 border-b border-gray-100 bg-gray-50">
                            <h4 class="font-semibold text-gray-800 text-sm">รายงานรายคน</h4>
                            <p class="text-xs text-gray-500">สรุปการมาเรียนของสมาชิกแต่ละคน</p>
                        </div>
                        <div class="overflow-x-auto max-h-[46vh]">
                            <table class="w-full text-sm">
                                <thead class="bg-white sticky top-0 z-10">
                                    <tr class="text-gray-500 text-xs uppercase tracking-wide border-b">
                                        <th class="px-3 py-2 text-left">#</th>
                                        <th class="px-3 py-2 text-left">นักเรียน</th>
                                        <th class="px-3 py-2 text-center">มา</th>
                                        <th class="px-3 py-2 text-center">ลา</th>
                                        <th class="px-3 py-2 text-center">ขาด</th>
                                        <th class="px-3 py-2 text-center">รวม</th>
                                        <th class="px-3 py-2 text-center">%</th>
                                    </tr>
                                </thead>
                                <tbody id="attendance-detail-students" class="divide-y divide-gray-100"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                        <div class="px-4 py-3 border-b border-gray-100 bg-gray-50">
                            <h4 class="font-semibold text-gray-800 text-sm">รายงานรายวัน</h4>
                            <p class="text-xs text-gray-500">สรุปการมาเรียนของทั้งชุมนุมในแต่ละวัน</p>
                        </div>
                        <div class="overflow-x-auto max-h-[46vh]">
                            <table class="w-full text-sm">
                                <thead class="bg-white sticky top-0 z-10">
                                    <tr class="text-gray-500 text-xs uppercase tracking-wide border-b">
                                        <th class="px-3 py-2 text-left">วันที่</th>
                                        <th class="px-3 py-2 text-center">มา</th>
                                        <th class="px-3 py-2 text-center">ลา</th>
                                        <th class="px-3 py-2 text-center">ขาด</th>
                                        <th class="px-3 py-2 text-center">รวม</th>
                                    </tr>
                                </thead>
                                <tbody id="attendance-detail-daily" class="divide-y divide-gray-100"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="mt-4 bg-white rounded-xl border border-gray-100 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100 bg-gray-50">
                        <h4 class="font-semibold text-gray-800 text-sm">รายงานผลกิจกรรมชุมนุม (แนบรูป)</h4>
                        <p class="text-xs text-gray-500">แสดงบันทึกกิจกรรมรายวันจากครูที่ปรึกษา พร้อมรูปภาพประกอบ</p>
                    </div>
                    <div id="attendance-detail-reports" class="p-4 space-y-3">
                        <div class="rounded-lg border border-gray-100 bg-gray-50 p-4 text-sm text-gray-500 text-center">
                            ยังไม่มีข้อมูลรายงานกิจกรรม
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Import Modal (Students) -->
    <div id="import-modal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeImportModal()"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg w-full">
                <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div class="mx-auto flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-blue-100 sm:mx-0 sm:h-10 sm:w-10">
                            <svg class="h-6 w-6 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" /></svg>
                        </div>
                        <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                            <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title">นำเข้าข้อมูลนักเรียน</h3>
                            <div class="mt-2">
                                <p class="text-sm text-gray-500">อัปโหลดไฟล์ Excel (.xlsx) หรือ CSV เพื่อนำเข้าข้อมูลนักเรียนเข้าระบบ</p>
                                <button onclick="downloadTemplate()" class="mt-4 w-full flex justify-center items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                                    <svg class="mr-2 h-5 w-5 text-green-500" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                    ดาวน์โหลด Template (.xlsx)
                                </button>
                                <div id="import-dropzone" class="mt-4 flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 border-dashed rounded-md cursor-pointer hover:border-blue-500 hover:bg-blue-50 transition-all duration-200 group"
                                     onclick="document.getElementById('import-file-input').click()"
                                     ondragover="event.preventDefault(); this.classList.add('border-blue-500','bg-blue-50')"
                                     ondragleave="this.classList.remove('border-blue-500','bg-blue-50')"
                                     ondrop="handleDropFile(event)">
                                    <div class="space-y-1 text-center">
                                        <svg class="mx-auto h-12 w-12 text-gray-400 group-hover:text-blue-500 transition-colors" stroke="currentColor" fill="none" viewBox="0 0 48 48"><path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                        <div class="flex text-sm text-gray-600 justify-center">
                                            <span class="relative cursor-pointer bg-white rounded-md font-medium text-blue-600 hover:text-blue-500">
                                                <span>อัปโหลดไฟล์</span>
                                                <input id="import-file-input" type="file" class="sr-only" accept=".xlsx, .xls, .csv" onchange="handleFileSelect(this)">
                                            </span>
                                            <p class="pl-1">หรือลากไฟล์มาวาง</p>
                                        </div>
                                        <p class="text-xs text-gray-500">XLSX, CSV สูงสุด 5MB</p>
                                    </div>
                                </div>
                                <div id="file-info" class="hidden mt-2 flex items-center justify-between bg-blue-50 p-2 rounded-md">
                                    <span id="import-filename" class="text-sm font-medium text-blue-700 truncate">filename.xlsx</span>
                                    <button onclick="clearImportFile(event)" class="text-gray-400 hover:text-red-500">
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                    </button>
                                </div>
                                <div class="mt-4">
                                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">ตัวเลือกการนำเข้า</span>
                                    <div class="mt-2 space-y-2">
                                        <div class="flex items-center">
                                            <input id="mode-skip" name="import_mode" type="radio" value="skip" checked class="focus:ring-blue-500 h-4 w-4 text-blue-600 border-gray-300">
                                            <label for="mode-skip" class="ml-3 block text-sm font-medium text-gray-700">ข้ามรหัสซ้ำ (เก็บข้อมูลเดิมไว้)</label>
                                        </div>
                                        <div class="flex items-center">
                                            <input id="mode-update" name="import_mode" type="radio" value="update" class="focus:ring-blue-500 h-4 w-4 text-blue-600 border-gray-300">
                                            <label for="mode-update" class="ml-3 block text-sm font-medium text-gray-700">อัปเดตทับ (ใช้ข้อมูลใหม่แทนที่)</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                    <button type="button" id="import-submit-btn" onclick="submitImport()" disabled class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50 disabled:cursor-not-allowed transition-colors">นำเข้าข้อมูล</button>
                    <button type="button" onclick="closeImportModal()" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm transition-colors">ยกเลิก</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Config Modal (kept for backward compatibility, hidden by default) -->
    <div id="config-modal" class="hidden fixed inset-0 modal-overlay flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-sm animate-fade-in-up">
            <h3 class="text-lg font-bold text-gray-800 mb-4">ตั้งค่าระบบ</h3>
            <div class="space-y-4">
                <div><label class="block text-sm font-medium text-gray-700 mb-1">จำนวนกิจกรรม ม.3</label><input type="number" id="config-m3-modal" class="w-full px-3 py-2 border rounded-lg" min="1"></div>
                <div><label class="block text-sm font-medium text-gray-700 mb-1">จำนวนกิจกรรม ม.6</label><input type="number" id="config-m6-modal" class="w-full px-3 py-2 border rounded-lg" min="1"></div>
            </div>
            <div class="mt-6 flex gap-3">
                <button onclick="closeConfigModal()" class="flex-1 px-4 py-2 border rounded-lg text-gray-600 hover:bg-gray-50">ยกเลิก</button>
                <button onclick="saveConfig()" class="flex-1 px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">บันทึก</button>
            </div>
        </div>
    </div>

    <!-- Club Members Modal -->
    <div id="admin-table-modal" class="hidden fixed inset-0 modal-overlay flex items-center justify-center p-4 z-50 bg-black/50 backdrop-blur-sm">
        <div class="fixed inset-0 transition-opacity" onclick="closeAdminTableModal()"></div>
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden animate-fade-in-up flex flex-col max-h-[90vh] relative z-10">
            <div class="bg-white p-4 border-b flex justify-between items-center sticky top-0 z-10">
                <div>
                     <h3 id="admin-modal-title" class="text-xl font-bold text-gray-800"></h3>
                     <p id="admin-modal-seat-info" class="text-sm text-gray-500"></p>
                </div>
                <button onclick="closeAdminTableModal()" class="text-gray-400 hover:text-gray-600 p-1"><svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg></button>
            </div>
            
            <!-- Add Member Section -->
            <!-- Add Member Section (Custom Tag Input) -->
            <div class="p-4 bg-indigo-50 border-b border-indigo-100">
                <h4 class="text-xs font-bold text-indigo-800 uppercase mb-2">เพิ่มสมาชิกใหม่</h4>
                <div class="flex flex-col gap-2 relative">
                    <label class="text-xs font-semibold text-gray-500">ค้นหาและเลือกนักเรียน</label>
                    
                    <!-- Tag Input Container -->
                    <div class="w-full bg-white border border-gray-300 rounded-lg p-1.5 flex flex-wrap gap-1.5 focus-within:ring-2 focus-within:ring-orange-500 focus-within:border-orange-500 transition shadow-sm min-h-[42px]" onclick="document.getElementById('tag-search-input').focus()">
                        <div id="selected-tags-container" class="contents">
                            <!-- Tags injected here -->
                        </div>
                        <input type="text" id="tag-search-input" class="flex-1 min-w-[120px] outline-none text-sm px-1 py-1" placeholder="พิมพ์ชื่อ, รหัสนักเรียน หรือ ห้อง...">
                    </div>

                    <!-- Dropdown Results -->
                    <div id="tag-search-results" class="hidden absolute top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-xl max-h-60 overflow-y-auto z-50 divide-y divide-gray-50">
                        <!-- Results injected here -->
                    </div>

                    <!-- Action Button -->
                    <button onclick="batchAddMembers()" id="btn-batch-add" class="w-full py-2.5 bg-gradient-to-r from-orange-500 to-red-500 text-white rounded-lg text-sm font-bold hover:from-orange-600 hover:to-red-600 transition shadow-md hover:shadow-lg transform active:scale-[0.98] mt-1 disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg class="w-4 h-4 inline-block mr-1 -mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                        เพิ่มสมาชิกที่เลือก (<span id="selected-count">0</span>)
                    </button>
                </div>
            </div>

            <div id="admin-modal-body" class="p-4 overflow-y-auto flex-1 custom-scrollbar bg-gray-50"></div>
        </div>
    </div>

    <!-- Club Form Modal -->
    <div id="club-form-modal" class="hidden fixed inset-0 club-form-backdrop flex items-center justify-center p-3 sm:p-4 z-50" onclick="if(event.target===this) closeClubForm()">
        <div class="club-form-modal-panel w-full max-w-3xl">
            <div class="club-form-head">
                <div class="club-form-head-main">
                    <span class="club-form-head-icon" aria-hidden="true">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"></path>
                        </svg>
                    </span>
                    <div>
                        <p class="club-form-head-kicker">Club Management</p>
                        <h3 class="text-lg font-black text-slate-800 leading-tight" id="club-form-title">เพิ่มชุมนุมใหม่</h3>
                        <p id="club-form-subtitle" class="club-form-head-subtitle">กำหนดข้อมูลชุมนุม ครูที่ปรึกษา ระดับชั้น และสถานที่เรียนให้ครบ</p>
                    </div>
                </div>
                <button type="button" onclick="closeClubForm()" class="club-form-close" aria-label="Close">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>

            <form id="club-form" onsubmit="handleClubFormSubmit(event)" class="club-form-scroll custom-scrollbar">
                <input type="hidden" id="club-id">
                <div class="club-form-grid">
                    <section class="club-form-section club-form-section--info">
                        <h4 class="club-form-section-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"></path>
                            </svg>
                            ข้อมูลชุมนุม
                        </h4>
                        <div class="mt-3 space-y-3">
                            <div>
                                <label class="club-form-label" for="club-name">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M4 12h16M4 17h10"></path>
                                    </svg>
                                    ชื่อชุมนุม <span class="text-red-500">*</span>
                                </label>
                                <div class="club-form-input-wrap">
                                    <span class="club-form-input-icon" aria-hidden="true">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M4 12h16M4 17h10"></path>
                                        </svg>
                                    </span>
                                    <input type="text" id="club-name" required class="club-form-input club-form-input--icon" placeholder="เช่น การวิเคราะห์และประมวลผลข้อมูลชั้นสูง">
                                </div>
                            </div>
                            <div>
                                <label class="club-form-label" for="club-description">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8m-8 4h5M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"></path>
                                    </svg>
                                    คำอธิบายชุมนุม
                                </label>
                                <div class="club-form-input-wrap">
                                    <span class="club-form-input-icon club-form-input-icon--top" aria-hidden="true">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8m-8 4h5M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"></path>
                                        </svg>
                                    </span>
                                    <textarea id="club-description" rows="4" class="club-form-textarea club-form-textarea--icon resize-y" placeholder="พิมพ์คำอธิบายชุมนุมโดยย่อ"></textarea>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="club-form-section club-form-section--advisor">
                        <h4 class="club-form-section-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                                <circle cx="8.5" cy="7" r="3"></circle>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 8v6M23 11h-6"></path>
                            </svg>
                            ครูที่ปรึกษา <span class="text-slate-400 text-xs font-semibold">(1-4 คน)</span>
                        </h4>
                        <div class="mt-3 space-y-2">
                            <div id="teacher-inputs" class="space-y-2.5"></div>
                            <button type="button" onclick="addTeacherSearchField()" class="club-form-add-teacher-btn">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m7-7H5"></path>
                                </svg>
                                เพิ่มครูที่ปรึกษา
                            </button>
                        </div>
                    </section>

                    <section class="club-form-section club-form-section--levels">
                        <h4 class="club-form-section-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l8 4.5-8 4.5-8-4.5L12 3z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 12l8 4.5 8-4.5"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16.5L12 21l8-4.5"></path>
                            </svg>
                            ระดับชั้นที่รับ <span class="text-red-500">*</span>
                        </h4>
                        <div class="club-level-grid mt-3">
                            <label class="club-level-option club-level-option--preset">
                                <input type="radio" name="level_preset" value="m123">
                                <span class="club-level-option-body">
                                    <span class="club-level-option-title">ม.1, ม.2, ม.3</span>
                                    <span class="club-level-option-desc">รับเฉพาะระดับชั้นต้น</span>
                                </span>
                            </label>
                            <label class="club-level-option club-level-option--preset">
                                <input type="radio" name="level_preset" value="m456">
                                <span class="club-level-option-body">
                                    <span class="club-level-option-title">ม.4, ม.5, ม.6</span>
                                    <span class="club-level-option-desc">รับเฉพาะระดับชั้นปลาย</span>
                                </span>
                            </label>
                            <label class="club-level-option club-level-option--preset">
                                <input type="radio" name="level_preset" value="all" checked>
                                <span class="club-level-option-body">
                                    <span class="club-level-option-title">ม.1, ม.2, ม.3, ม.4, ม.5, ม.6</span>
                                    <span class="club-level-option-desc">เปิดรับทุกระดับชั้น</span>
                                </span>
                            </label>
                        </div>
                        <p class="club-form-helper">เลือกรูปแบบการรับได้ 1 แบบเท่านั้น</p>
                    </section>

                    <section class="club-form-section club-form-section--place">
                        <h4 class="club-form-section-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                                <circle cx="12" cy="10" r="2.5"></circle>
                            </svg>
                            จำนวนรับและสถานที่เรียน
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-3">
                            <div>
                                <label class="club-form-label" for="club-seats">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16v10H4z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V5h8v2"></path>
                                    </svg>
                                    จำนวนรับสมาชิก
                                </label>
                                <input type="text" id="club-seats" readonly class="club-form-input bg-slate-50 text-slate-600" value="อัตโนมัติ: ครู 1 คน = 25 คน, ครู 2 คนขึ้นไป = 20 คนต่อครู">
                                <label for="club-seat-manual-toggle" class="flex items-center gap-2 mt-3 text-sm font-semibold text-slate-700">
                                    <input type="checkbox" id="club-seat-manual-toggle" onchange="toggleClubSeatMode()" class="h-4 w-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                                    กำหนดจำนวนรับเอง
                                </label>
                                <div id="club-manual-seat-wrap" class="mt-2 hidden">
                                    <input type="number" id="club-manual-seats" min="1" step="1" class="club-form-input bg-white" placeholder="ระบุจำนวนที่รับได้" oninput="refreshClubSeatPreview()">
                                </div>
                                <p id="club-seat-helper" class="club-form-helper mt-2">ระบบจะคำนวณจำนวนรับให้อัตโนมัติตามจำนวนครูที่ปรึกษา</p>
                            </div>
                            <div>
                                <label class="club-form-label" for="club-place-id">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                                        <circle cx="12" cy="10" r="2.5"></circle>
                                    </svg>
                                    สถานที่เรียน (เพิ่มได้หลายห้อง)
                                </label>
                                <div class="flex gap-2">
                                    <select id="club-place-id" class="club-form-select bg-white flex-1">
                                        <option value="">-- เลือกสถานที่ --</option>
                                    </select>
                                    <button type="button" onclick="addClubPlaceSelection()" class="px-3 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 text-sm font-semibold hover:bg-emerald-100 transition whitespace-nowrap">เพิ่มห้อง</button>
                                </div>
                                <div id="club-selected-places" class="mt-2 min-h-[48px] rounded-xl border border-dashed border-emerald-200 bg-emerald-50/40 px-3 py-2 flex flex-wrap items-center gap-2">
                                    <span class="text-sm text-gray-500">ยังไม่ได้เลือกห้องเรียน</span>
                                </div>
                                <input type="text" id="club-place" class="club-form-input mt-2" placeholder="หรือพิมพ์สถานที่เองเพิ่มอีก 1 ห้อง (ถ้าไม่มีในรายการ)">
                                <p id="club-place-helper" class="club-form-helper">เลือกจากรายการแล้วกดเพิ่มห้องได้หลายครั้ง ระบบจะบันทึกทุกห้องที่เลือกไว้ให้ชุมนุมนี้</p>
                            </div>
                        </div>
                    </section>

                    <section class="club-form-section club-form-section--status">
                        <label for="club-active" class="club-form-label mb-0">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            เปิดใช้งานชุมนุมนี้
                        </label>
                        <p class="club-form-helper mt-1">เมื่อปิดใช้งาน นักเรียนจะไม่สามารถลงทะเบียนชุมนุมนี้ได้</p>
                        <div class="mt-2">
                            <input type="checkbox" id="club-active" checked class="h-4 w-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        </div>
                    </section>
                </div>

                <div class="club-form-actions flex gap-3">
                    <button type="button" onclick="closeClubForm()" class="club-form-btn-cancel">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        ยกเลิก
                    </button>
                    <button type="submit" class="club-form-btn-submit">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        บันทึกข้อมูลชุมนุม
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Club Import Modal -->
    <div id="club-import-modal" class="hidden fixed inset-0 modal-overlay flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-md animate-fade-in-up">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold text-gray-800">นำเข้าข้อมูลชุมนุม (CSV)</h3>
                <button onclick="closeClubImportModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div class="space-y-4">
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                    <p class="text-sm text-blue-800 mb-2 font-medium">📋 คอลัมน์ที่ต้องมีในไฟล์ CSV:</p>
                    <code class="text-xs text-blue-700 bg-blue-100 px-2 py-1 rounded block">name, teacher_name, level_required, max_seats, place</code>
                    <p class="text-xs text-blue-600 mt-2">• teacher_name: คั่นด้วย | เช่น ครูA|ครูB<br>• level_required: ใช้ได้เฉพาะ ม.1|ม.2|ม.3 หรือ ม.4|ม.5|ม.6 หรือ all</p>
                </div>
                <button onclick="downloadClubTemplate()" class="w-full px-4 py-2 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 font-medium text-sm transition">📥 ดาวน์โหลด Template CSV</button>
                <div>
                    <input type="file" id="club-import-file" accept=".csv" class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                </div>
                <button onclick="submitClubImport()" class="w-full px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium transition">นำเข้าข้อมูล</button>
            </div>
        </div>
    </div>
    <!-- Teacher Form Modal -->
    <div id="teacher-form-modal" class="hidden fixed inset-0 modal-overlay flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-md animate-fade-in-up">
            <h3 class="text-lg font-bold text-gray-800 mb-4" id="teacher-form-title">เพิ่มครูที่ปรึกษา</h3>
            <form id="teacher-form" onsubmit="handleTeacherFormSubmit(event)">
                <input type="hidden" id="teacher-id">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">รหัสประจำตัวครู <span class="text-red-500">*</span></label>
                        <input type="text" id="teacher-tc-id" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="เช่น T12345">
                        <p class="text-xs text-gray-400 mt-1">ใช้เป็น Username สำหรับเข้าสู่ระบบ</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">เลขประจำตัวประชาชน <span class="text-red-500">*</span></label>
                        <input type="text" id="teacher-tc-citizen-id" required maxlength="13" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none" placeholder="เลข 13 หลัก">
                        <p class="text-xs text-gray-400 mt-1">ใช้เป็น Password สำหรับเข้าสู่ระบบ</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อ-นามสกุล <span class="text-red-500">*</span></label>
                        <input type="text" id="teacher-name" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                </div>
                <div class="mt-6 flex gap-3">
                    <button type="button" onclick="closeTeacherForm()" class="flex-1 px-4 py-2 border rounded-lg text-gray-600 hover:bg-gray-50">ยกเลิก</button>
                    <button type="submit" class="flex-1 px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">บันทึก</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Student Form Modal -->
    <div id="student-form-modal" class="hidden fixed inset-0 modal-overlay flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-lg animate-fade-in-up">
            <h3 class="text-lg font-bold text-gray-800 mb-4" id="student-form-title">เพิ่มข้อมูลนักเรียน</h3>
            <form id="student-form" onsubmit="handleStudentFormSubmit(event)">
                <input type="hidden" id="student-action" value="create">
                <input type="hidden" id="student-old-id">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">รหัสนักเรียน <span class="text-red-500">*</span></label>
                        <input type="text" id="student-id" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">เลขประชาชน (Option)</label>
                        <input type="text" id="student-citizen" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">คำนำหน้า <span class="text-red-500">*</span></label>
                                <select id="student-prefix" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
                                    <option value="เด็กชาย">เด็กชาย</option>
                                    <option value="นาย">นาย</option>
                                    <option value="เด็กหญิง">เด็กหญิง</option>
                                    <option value="นางสาว">นางสาว</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">เพศ</label>
                                <select id="student-gender" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
                                    <option value="male">ชาย</option>
                                    <option value="female">หญิง</option>
                                </select>
                            </div>
                            <div class="sm:col-span-1">
                                <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อ-นามสกุล <span class="text-red-500">*</span></label>
                                <input type="text" id="student-name" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none">
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">ระดับชั้น <span class="text-red-500">*</span></label>
                        <select id="student-level" required class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
                            <option value="ม.1">ม.1</option>
                            <option value="ม.2">ม.2</option>
                            <option value="ม.3">ม.3</option>
                            <option value="ม.4">ม.4</option>
                            <option value="ม.5">ม.5</option>
                            <option value="ม.6">ม.6</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">สถานะนักเรียน</label>
                        <select id="student-status" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
                            <option value="active">active (ใช้งานปกติ)</option>
                            <option value="moved_in">moved_in (ย้ายเข้า)</option>
                            <option value="moved_out">moved_out (ย้ายออก)</option>
                            <option value="resigned">resigned (ลาออก)</option>
                            <option value="graduated">graduated (จบ)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">วันที่เข้าเรียน (entry_date)</label>
                        <input type="date" id="student-entry-date" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                    <div class="sm:col-span-2" id="student-club-wrapper">
                         <label class="block text-sm font-medium text-gray-700 mb-1">ชุมนุม (จองทันที)</label>
                         <select id="student-club" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none bg-white">
                             <option value="">-- ไม่ระบุ (ยังไม่จอง) --</option>
                         </select>
                         <p class="text-xs text-red-500 mt-1">* หากเลือกจะทำการจองให้ทันที (ข้อมูลเดิมจะถูกลบ)</p>
                    </div>
                    <div class="flex gap-4">
                        <div class="flex-1">
                            <label class="block text-sm font-medium text-gray-700 mb-1">ห้อง <span class="text-red-500">*</span></label>
                            <input type="number" id="student-room" required min="1" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none">
                        </div>
                        <div class="flex-1">
                            <label class="block text-sm font-medium text-gray-700 mb-1">เลขที่ (ระบบจัดลำดับอัตโนมัติ)</label>
                            <input type="number" id="student-number" min="0" class="w-full px-3 py-2 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none">
                            <p class="text-xs text-gray-500 mt-1">นับเลขที่เฉพาะสถานะ active และ moved_in</p>
                        </div>
                    </div>
                </div>
                <div class="mt-6 flex gap-3">
                    <button type="button" onclick="closeStudentForm()" class="flex-1 px-4 py-2 border rounded-lg text-gray-600 hover:bg-gray-50">ยกเลิก</button>
                    <button type="submit" class="flex-1 px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">บันทึก</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Paste Import Modal (Google Sheet) -->
    <div id="paste-import-modal" class="hidden fixed inset-0 modal-overlay flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl p-6 w-full max-w-3xl animate-fade-in-up max-h-[90vh] overflow-y-auto">
            <div class="flex items-start justify-between gap-4 mb-4">
                <div>
                    <h3 id="paste-import-title" class="text-lg font-bold text-gray-800">นำเข้าข้อมูลจาก Google Sheet</h3>
                    <p id="paste-import-description" class="text-sm text-gray-500 mt-1">คัดลอกข้อมูลจาก Google Sheet แล้ววางในช่องด้านล่าง</p>
                </div>
                <button type="button" onclick="closePasteImportModal()" class="text-gray-400 hover:text-gray-600 p-1">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <input type="hidden" id="paste-import-type" value="">

            <div class="space-y-3">
                <div class="rounded-lg border border-sky-100 bg-sky-50 p-3">
                    <p class="text-xs font-semibold text-sky-700 uppercase tracking-wide">รูปแบบคอลัมน์</p>
                    <code id="paste-import-columns" class="mt-1 block text-sm text-sky-800 break-all"></code>
                    <p id="paste-import-hint" class="text-xs text-sky-700 mt-2"></p>
                </div>

                <div id="paste-import-student-mode" class="hidden rounded-lg border border-gray-200 bg-gray-50 p-3">
                    <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide mb-2">ตัวเลือกการนำเข้าข้อมูลนักเรียน</p>
                    <div class="space-y-2">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="radio" name="paste_import_mode" value="skip" checked class="h-4 w-4 text-sky-600 border-gray-300">
                            ข้ามรหัสที่มีอยู่แล้ว
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="radio" name="paste_import_mode" value="update" class="h-4 w-4 text-sky-600 border-gray-300">
                            อัปเดตข้อมูลทับรหัสที่มีอยู่
                        </label>
                    </div>
                </div>

                <div>
                    <label for="paste-import-text" class="block text-sm font-medium text-gray-700 mb-1">ข้อมูลที่คัดลอกจาก Google Sheet</label>
                    <textarea id="paste-import-text" rows="12" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-sky-500 outline-none font-mono text-sm" placeholder="วางข้อมูลที่คัดลอกจาก Google Sheet ที่นี่..."></textarea>
                    <p class="text-xs text-gray-500 mt-1">รองรับการวางหลายบรรทัด (Tab-separated). ถ้ามีแถวหัวคอลัมน์ ระบบจะตรวจจับและข้ามให้อัตโนมัติ</p>
                </div>
            </div>

            <div class="mt-6 flex gap-3">
                <button type="button" onclick="closePasteImportModal()" class="flex-1 px-4 py-2 border rounded-lg text-gray-600 hover:bg-gray-50">ยกเลิก</button>
                <button type="button" id="paste-import-submit-btn" onclick="submitPasteImport()" class="flex-1 px-4 py-2 bg-sky-600 text-white rounded-lg hover:bg-sky-700">นำเข้าจากข้อมูลที่วาง</button>
            </div>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div id="admin-loading" class="fixed inset-0 bg-white/80 flex items-center justify-center z-50">
        <div class="text-center">
            <div class="spinner mb-4"></div>
            <p class="text-orange-600 font-medium">กำลังโหลดข้อมูล...</p>
        </div>
    </div>

    <!-- Upload Loading Overlay -->
    <div id="upload-loading-overlay" class="hidden upload-loading-overlay">
        <div id="upload-loading-card" class="upload-loading-card">
            <div id="upload-loading-live">
                <div class="upload-loading-orb">
                    <span class="upload-loading-ring"></span>
                    <span class="upload-loading-ring upload-loading-ring--delay"></span>
                    <span class="upload-loading-dot"></span>
                </div>
                <h4 id="upload-loading-title" class="text-base font-semibold text-slate-800">กำลังอัปโหลดไฟล์</h4>
                <p id="upload-loading-detail" class="text-sm text-slate-500 mt-1">กำลังตรวจสอบและนำเข้าข้อมูล โปรดรอสักครู่...</p>
                <div class="upload-loading-progress">
                    <span class="upload-loading-progress-bar"></span>
                </div>
            </div>

            <div id="upload-feedback-panel" class="hidden text-left">
                <div id="upload-feedback-title-wrap" class="rounded-lg px-3 py-2 mb-3 bg-emerald-50 border border-emerald-200">
                    <h4 id="upload-feedback-title" class="text-sm font-semibold text-emerald-700">นำเข้าเสร็จสิ้น</h4>
                </div>
                <div id="upload-feedback-body" class="text-sm text-slate-700 max-h-72 overflow-y-auto pr-1"></div>
                <div class="mt-4 flex justify-end">
                    <button type="button" id="upload-feedback-close-btn" class="px-4 py-2 rounded-lg bg-slate-800 text-white hover:bg-slate-700 transition">ปิด</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Responsive Table Cards -->
    <script src="assets/js/responsive_tables.js?v=<?php echo time(); ?>"></script>

    <!-- Admin JS -->
    <script>
    window.APP_BRANDING = {
        systemName: <?php echo json_encode($systemName, JSON_UNESCAPED_UNICODE); ?>,
        schoolName: <?php echo json_encode($schoolName, JSON_UNESCAPED_UNICODE); ?>,
        siteLogo: <?php echo json_encode($siteLogo, JSON_UNESCAPED_UNICODE); ?>,
        siteFavicon: <?php echo json_encode($siteFavicon, JSON_UNESCAPED_UNICODE); ?>,
        activeTermLabel: <?php echo json_encode($activeTermLabel, JSON_UNESCAPED_UNICODE); ?>,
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
    </script>
    <script src="assets/js/realtime_ws.js?v=<?php echo time(); ?>"></script>
    <script src="assets/js/admin.js?v=<?php echo time(); ?>&r=14"></script>
</body>

</html>



