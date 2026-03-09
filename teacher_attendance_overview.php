<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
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

$stmt = $pdo->prepare("SELECT club_id, tc_id, username FROM teachers WHERE id = ?");
$stmt->execute([(int)($user['id'] ?? 0)]);
if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $user['club_id'] = (int)$row['club_id'];
    $user['tc_id'] = (string)($row['tc_id'] ?? '');
    $user['username'] = (string)($row['username'] ?? ($user['username'] ?? ''));
}

$sysConfig = getSystemConfig($pdo);
$branding = getBrandingConfig($sysConfig);
$systemName = (string)($branding['system_name'] ?? 'ระบบเลือกกิจกรรมชุมนุม');
$schoolName = (string)($branding['school_name'] ?? 'โรงเรียนศรียาภัย');
$siteFavicon = (string)($branding['site_favicon'] ?? 'SP_LOGO-1536x1536-1.png');
$siteLogo = (string)($branding['site_logo'] ?? 'SP_LOGO-1536x1536-1.png');
$themeColors = getThemeColorConfig($sysConfig);
$themeCssVariables = buildThemeCssVariableString($themeColors);

$stmt = $pdo->prepare("SELECT c.*, p.place_name FROM clubs c LEFT JOIN club_places p ON p.id = c.place_id WHERE c.id = ?");
$stmt->execute([(int)($user['club_id'] ?? 0)]);
$club = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if (is_array($club) && empty($club['place']) && !empty($club['place_name'])) {
    $club['place'] = $club['place_name'];
}

$teacherName = trim((string)($user['name'] ?? '')) ?: '-';
$pageTitle = $systemName . ' - ภาพรวมการมาเรียนครบทุกคน';
$endDate = date('Y-m-d');
$startDate = date('Y-m-01', strtotime($endDate));

$assetVersion = static function (string $relativePath): string {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relativePath, '/\\'));
    if (is_file($fullPath)) {
        return (string)filemtime($fullPath);
    }
    return '1';
};
$styleVersion = $assetVersion('assets/css/style.css');
$overviewJsVersion = max(
    (int)$assetVersion('assets/js/teacher_attendance_overview.js'),
    (int)$assetVersion('assets/js/responsive_tables.js')
);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="theme-color" content="<?php echo e($themeColors['theme_primary_color'] ?? '#ff8a00'); ?>">
    <title><?php echo e($pageTitle); ?></title>
    <link rel="icon" href="<?php echo e($siteFavicon); ?>" type="image/png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo e($styleVersion); ?>">
    <style>
        :root {
            <?php echo e($themeCssVariables); ?>
        }

        body { font-family: 'Sarabun', sans-serif; }
        .summary-card p:last-child { line-height: 1; }

        .overview-all-table td {
            vertical-align: middle;
        }

        .overview-all-student-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .overview-all-avatar {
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

        .overview-all-student-text {
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 1px;
        }

        .overview-all-student-name {
            color: #0f172a;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .overview-all-student-meta {
            color: #64748b;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .overview-all-metric-chip {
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

        .overview-all-metric-icon {
            width: 13px;
            height: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
        }

        .overview-all-metric-icon svg {
            width: 13px;
            height: 13px;
        }

        .overview-all-metric-label {
            display: none;
        }

        .overview-all-metric-value {
            font-weight: 800;
            letter-spacing: 0.01em;
        }

        .overview-all-metric-chip--present {
            color: #166534;
            background: #ecfdf3;
            border-color: #bbf7d0;
        }

        .overview-all-metric-chip--leave {
            color: #92400e;
            background: #fff7ed;
            border-color: #fed7aa;
        }

        .overview-all-metric-chip--absent {
            color: #b91c1c;
            background: #fef2f2;
            border-color: #fecaca;
        }

        .overview-all-metric-chip--total {
            color: #334155;
            background: #f8fafc;
            border-color: #cbd5e1;
        }

        .overview-all-metric-chip--rate {
            color: #3730a3;
            background: #eef2ff;
            border-color: #c7d2fe;
        }

        @media (max-width: 767px) {
            .teacher-overview-modern .mobile-card-table.overview-all-table {
                border-spacing: 0 7px !important;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table tr {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                grid-template-areas:
                    "student student"
                    "present leave"
                    "absent total"
                    "rate rate";
                position: relative;
                border: 1px solid #dbe5f0;
                border-radius: 12px;
                background: #ffffff;
                box-shadow: 0 4px 10px rgba(15, 23, 42, 0.05);
                margin-bottom: 0.5rem;
                overflow: hidden;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table tr:last-child {
                margin-bottom: 0;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table tr:not([data-mobile-message="1"])::before {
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

            .teacher-overview-modern .mobile-card-table.overview-all-table td {
                width: auto;
                min-height: 0;
                padding: 6px 10px !important;
                border: 0 !important;
                white-space: normal !important;
                overflow: visible !important;
                display: block;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table td::before {
                content: '';
                display: none;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table td > * {
                margin-left: 0 !important;
                max-width: none !important;
                white-space: normal !important;
                overflow: visible !important;
                text-overflow: clip !important;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table td:nth-child(1) {
                display: none !important;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table td:nth-child(2) {
                grid-area: student;
                border-bottom: 1px dashed #e2e8f0 !important;
                padding-right: 42px !important;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table td:nth-child(3) { grid-area: present; }
            .teacher-overview-modern .mobile-card-table.overview-all-table td:nth-child(4) { grid-area: leave; }
            .teacher-overview-modern .mobile-card-table.overview-all-table td:nth-child(5) { grid-area: absent; }
            .teacher-overview-modern .mobile-card-table.overview-all-table td:nth-child(6) { grid-area: total; }
            .teacher-overview-modern .mobile-card-table.overview-all-table td:nth-child(7) {
                grid-area: rate;
                border-top: 1px dashed #e2e8f0 !important;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table .overview-all-avatar {
                width: 28px;
                height: 28px;
                font-size: 11px;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table .overview-all-student-name {
                font-size: 12px;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table .overview-all-student-meta {
                font-size: 10px;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table .overview-all-metric-chip {
                width: 100%;
                justify-content: space-between;
                border-radius: 10px;
                padding: 6px 8px;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table .overview-all-metric-label {
                display: inline;
            }

            .teacher-overview-modern .mobile-card-table.overview-all-table tr[data-mobile-message="1"] td {
                grid-column: 1 / -1;
                padding: 12px !important;
            }
        }
    </style>
</head>
<body class="teacher-overview-modern bg-gray-50 text-gray-800 min-h-screen">
    <div class="max-w-7xl mx-auto px-4 py-5 md:py-8 space-y-4">
        <header class="bg-white border border-gray-100 rounded-xl shadow-sm px-4 py-4 md:px-6 md:py-5">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-3">
                        <img src="<?php echo e($siteLogo); ?>" alt="Logo" class="w-10 h-10 object-contain rounded-lg bg-gray-50 border border-gray-100">
                        <div class="min-w-0">
                            <h1 class="text-lg md:text-xl font-bold text-gray-900 truncate">ภาพรวมการมาเรียนครบทุกคน</h1>
                            <p class="text-sm text-gray-500 truncate"><?php echo e($schoolName); ?></p>
                        </div>
                    </div>
                    <p class="text-xs text-gray-500 mt-3">ครูผู้ใช้งาน: <span class="font-semibold text-gray-700"><?php echo e($teacherName); ?></span></p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="teacher.php" class="inline-flex items-center justify-center px-3 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-semibold hover:bg-gray-50 transition">กลับหน้า Teacher</a>
                </div>
            </div>
        </header>

        <?php if (!$club): ?>
            <section class="bg-white border border-gray-200 rounded-xl shadow-sm p-6 text-center space-y-3">
                <h2 class="text-lg font-bold text-gray-800">ยังไม่พบชุมนุมของครูบัญชีนี้</h2>
                <p class="text-sm text-gray-500">กรุณากลับไปที่หน้า Teacher เพื่อสร้าง/ตรวจสอบข้อมูลชุมนุมก่อน</p>
                <a href="teacher.php" class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-700 transition">กลับหน้า Teacher</a>
            </section>
        <?php else: ?>
            <section class="bg-white border border-gray-200 rounded-xl shadow-sm p-4 md:p-6 space-y-4">
                <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
                    <div class="space-y-1">
                        <h2 class="text-base md:text-lg font-bold text-gray-800"><?php echo e((string)($club['name'] ?? '-')); ?></h2>
                        <p class="text-xs text-gray-500">สถานที่: <?php echo e((string)($club['place'] ?? '-')); ?></p>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                        <input id="overview-start-date" type="date" value="<?php echo e($startDate); ?>" class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                        <span class="text-xs text-gray-500 text-center">ถึง</span>
                        <input id="overview-end-date" type="date" value="<?php echo e($endDate); ?>" class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                        <button id="overview-load-btn" type="button" class="px-3 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition">โหลดข้อมูล</button>
                    </div>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 text-sm">
                    <div class="summary-card rounded-lg bg-white border border-gray-200 p-3"><p class="text-gray-500 text-xs">จำนวนบันทึกทั้งหมด</p><p id="full-ov-total-records" class="text-lg font-bold text-gray-800">0</p></div>
                    <div class="summary-card rounded-lg bg-white border border-green-200 p-3"><p class="text-green-700 text-xs">มาเรียน</p><p id="full-ov-present" class="text-lg font-bold text-green-800">0</p></div>
                    <div class="summary-card rounded-lg bg-white border border-yellow-200 p-3"><p class="text-yellow-700 text-xs">ลา</p><p id="full-ov-leave" class="text-lg font-bold text-yellow-800">0</p></div>
                    <div class="summary-card rounded-lg bg-white border border-red-200 p-3"><p class="text-red-700 text-xs">ขาด</p><p id="full-ov-absent" class="text-lg font-bold text-red-800">0</p></div>
                    <div class="summary-card rounded-lg bg-white border border-indigo-200 p-3"><p class="text-indigo-700 text-xs">อัตรามาเรียน</p><p id="full-ov-present-rate" class="text-lg font-bold text-indigo-800">0%</p></div>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                    <div class="xl:col-span-2 overflow-x-auto border border-gray-200 rounded-lg bg-white">
                        <table class="w-full text-sm text-left overview-all-table">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-500 font-semibold">
                                <tr>
                                    <th class="px-3 py-2 text-center">เลขที่</th>
                                    <th class="px-3 py-2">นักเรียน</th>
                                    <th class="px-3 py-2 text-center">มา</th>
                                    <th class="px-3 py-2 text-center">ลา</th>
                                    <th class="px-3 py-2 text-center">ขาด</th>
                                    <th class="px-3 py-2 text-center">รวม</th>
                                    <th class="px-3 py-2 text-center">มาเรียน%</th>
                                </tr>
                            </thead>
                            <tbody id="overview-all-tbody" class="divide-y divide-gray-100">
                                <tr data-mobile-message="1"><td colspan="7" class="px-4 py-6 text-center text-gray-500">กำลังโหลดข้อมูล...</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto border border-gray-200 rounded-lg bg-white">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-500 font-semibold">
                                <tr>
                                    <th class="px-3 py-2">วันที่</th>
                                    <th class="px-3 py-2 text-center">มา/ลา/ขาด</th>
                                </tr>
                            </thead>
                            <tbody id="overview-daily-body" class="divide-y divide-gray-100">
                                <tr data-mobile-message="1"><td colspan="2" class="px-4 py-6 text-center text-gray-500">กำลังโหลดข้อมูล...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <?php if ($club): ?>
    <script>
    window.TEACHER_OVERVIEW_PAGE = {
        clubId: <?php echo (int)($club['id'] ?? 0); ?>,
        startDate: <?php echo json_encode((string)$startDate, JSON_UNESCAPED_UNICODE); ?>,
        endDate: <?php echo json_encode((string)$endDate, JSON_UNESCAPED_UNICODE); ?>
    };
    window.__JSVER = <?php echo (int)$overviewJsVersion; ?>;
    </script>
    <script src="assets/js/responsive_tables.js?v=<?php echo (int)$overviewJsVersion; ?>"></script>
    <script charset="UTF-8" src="assets/js/teacher_attendance_overview.js?v=<?php echo (int)$overviewJsVersion; ?>"></script>
    <?php endif; ?>
</body>
</html>
