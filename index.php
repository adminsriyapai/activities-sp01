<?php
/**
 * หน้าหลัก — Dashboard + Login + Table Grid
 * ใช้ Vanilla JS เรียก API แทน React
 */

declare(strict_types = 1)
;

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/realtime.php';
require_once __DIR__ . '/includes/functions.php';
startSession();
header('Content-Type: text/html; charset=UTF-8');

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
$schoolNameShort = trim((string)preg_replace('/^โรงเรียน/u', '', $schoolName));
if ($schoolNameShort === '') {
    $schoolNameShort = $schoolName;
}
$seoMainKeywords = [
    'ชุมนุม',
    'ศรียาภัย',
    'ชุมนุม ศรียาภัย',
    'ลงทะเบียนชุมนุม',
    'เลือกชุมนุม',
    'โรงเรียนศรียาภัย',
];
$seoSecondaryKeywords = [
    'ชุมนุมโรงเรียนศรียาภัย',
    'ลงทะเบียนชุมนุม ศรียาภัย',
    'เลือกชุมนุม ศรียาภัย',
    'ระบบชุมนุม ศรียาภัย',
    'กิจกรรมชุมนุม ศรียาภัย',
];
$seoLongTailKeywords = [
    'ชุมนุมออนไลน์ โรงเรียนศรียาภัย',
    'เว็บไซต์ชุมนุม โรงเรียนศรียาภัย',
    'ระบบเลือกชุมนุม โรงเรียนศรียาภัย',
    'ลงทะเบียนกิจกรรมชุมนุม โรงเรียนศรียาภัย',
    'กิจกรรมนักเรียน ศรียาภัย',
];
$seoLocalKeywords = [
    'ชุมนุม ' . $schoolNameShort,
    'ศรียาภัย ชุมนุม',
    'ชุมนุม ' . $schoolName,
    'เลือกชุมนุม ' . $schoolName,
    'ลงทะเบียนชุมนุม ' . $schoolNameShort,
];
$seoEnglishKeywords = [
    'Sriyapai club',
    'Sriyapai school club',
    'club registration Sriyapai',
];
$seoKeywords = array_values(array_unique(array_merge(
    $seoMainKeywords,
    $seoSecondaryKeywords,
    $seoLongTailKeywords,
    $seoLocalKeywords,
    $seoEnglishKeywords
)));
$seoHeading = 'ชุมนุม ศรียาภัย';
$seoIntro = 'ลงทะเบียนชุมนุมออนไลน์ โรงเรียนศรียาภัย สำหรับนักเรียนและครู ใช้เลือกชุมนุม ดูรายละเอียด และลงทะเบียนได้ในหน้าเดียว';
$pageTitle = 'ชุมนุม ศรียาภัย | ลงทะเบียนชุมนุมออนไลน์ โรงเรียนศรียาภัย';

// Prevent browser caching of this page
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

/**
 * Build stable cache-busting version from real file contents.
 * This avoids stale assets when deploy tools preserve filemtime.
 *
 * @param array<int, string> $paths
 */
$assetVersionFromPaths = static function (array $paths): string {
    $hashes = [];
    foreach ($paths as $path) {
        if (!is_string($path) || $path === '' || !is_file($path)) {
            continue;
        }
        $fileHash = hash_file('sha1', $path);
        if (is_string($fileHash) && $fileHash !== '') {
            $hashes[] = $fileHash;
        }
    }

    if (empty($hashes)) {
        return (string)time();
    }

    return substr(sha1(implode('|', $hashes)), 0, 16);
};

$cssVer = $assetVersionFromPaths([
    __DIR__ . '/assets/css/style.css',
]);
$jsVer = $assetVersionFromPaths(glob(__DIR__ . '/assets/js/*.js') ?: []);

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
$seoImageUrl = preg_match('/^https?:\/\//i', $siteLogo)
    ? (string)$siteLogo
    : $baseUrl . '/' . ltrim((string)$siteLogo, '/');
$metaDescription = 'ชุมนุม ศรียาภัย ระบบลงทะเบียนชุมนุมออนไลน์ ' . $schoolName
    . ' สำหรับนักเรียนและครู ใช้เลือกชุมนุม ดูรายละเอียดกิจกรรม และลงทะเบียนออนไลน์ '
    . $activeTermLabel;
$metaKeywords = implode(', ', $seoKeywords);
$websiteSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => $systemName,
    'alternateName' => $seoHeading,
    'url' => $baseUrl . '/',
    'inLanguage' => 'th-TH',
    'description' => $metaDescription,
    'keywords' => $metaKeywords,
];
$organizationSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'EducationalOrganization',
    'name' => $schoolName,
    'url' => $baseUrl . '/',
    'logo' => $seoImageUrl,
    'description' => $metaDescription,
];
$webPageSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'WebPage',
    'name' => $seoHeading,
    'url' => $canonicalUrl,
    'description' => $metaDescription,
    'inLanguage' => 'th-TH',
    'keywords' => $metaKeywords,
    'isPartOf' => [
        '@type' => 'WebSite',
        'name' => $systemName,
        'url' => $baseUrl . '/',
    ],
];
$publicClubs = getPublicActiveClubs($pdo);
$publicClubDirectoryUrl = $baseUrl . '/clubs.php';
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <title><?php echo e($pageTitle); ?></title>
    <meta name="description" content="<?php echo e($metaDescription); ?>">
    <meta name="keywords" content="<?php echo e($metaKeywords); ?>">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <meta name="googlebot" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <meta name="application-name" content="<?php echo e($systemName); ?>">
    <meta name="author" content="<?php echo e($schoolName); ?>">
    <meta name="subject" content="ชุมนุม ศรียาภัย">
    <meta name="theme-color" content="<?php echo e($themeColors['theme_primary_color'] ?? '#ff8a00'); ?>">
    <link rel="canonical" href="<?php echo e($canonicalUrl); ?>">
    <link rel="icon" href="<?php echo e($siteFavicon); ?>" type="image/png">

    <!-- Open Graph -->
    <meta property="og:locale" content="th_TH">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?php echo e($pageTitle); ?>">
    <meta property="og:description" content="<?php echo e($metaDescription); ?>">
    <meta property="og:url" content="<?php echo e($canonicalUrl); ?>">
    <meta property="og:site_name" content="<?php echo e($systemName); ?>">
    <meta property="og:image" content="<?php echo e($seoImageUrl); ?>">
    <meta property="og:image:alt" content="<?php echo e($seoHeading); ?>">

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo e($pageTitle); ?>">
    <meta name="twitter:description" content="<?php echo e($metaDescription); ?>">
    <meta name="twitter:image" content="<?php echo e($seoImageUrl); ?>">
    <meta name="twitter:image:alt" content="<?php echo e($seoHeading); ?>">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

    <!-- Google Fonts: Sarabun -->
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;700&display=swap" rel="stylesheet">

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Custom CSS -->
    <!-- Custom CSS (Cache-busted) -->
        <link rel="stylesheet" href="assets/css/style.css?v=<?php echo e($cssVer); ?>">
    <style>
        :root {
            <?php echo e($themeCssVariables); ?>
        }

        body.login-modal-open {
            overflow: hidden !important;
        }

        #login-view {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.26s ease, visibility 0s linear 0.26s;
        }

        #login-view.login-modal-visible {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
            transition: opacity 0.26s ease, visibility 0s;
        }

        #login-view .login-modal-card {
            opacity: 0;
            transform: translateY(14px) scale(0.97);
            transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.24s ease;
            will-change: transform, opacity;
        }

        #login-view.login-modal-visible .login-modal-card {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        @media (prefers-reduced-motion: reduce) {
            #login-view,
            #login-view .login-modal-card {
                transition: none !important;
            }
        }

        #countdown-container .countdown-inner {
            margin-top: 0 !important;
            width: min(100%, 980px) !important;
            display: block !important;
            background: transparent !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            backdrop-filter: none !important;
            padding: 0.25rem 0 !important;
        }

        #countdown-container .flip-clock {
            gap: 12px !important;
        }

        #countdown-container .flip-unit {
            gap: 9px !important;
        }

        #countdown-container .flip-unit-label {
            font-size: 1.125rem !important;
            letter-spacing: 0.06em !important;
        }

        #countdown-container .flip-card {
            width: 90px !important;
            height: 105px !important;
            border-radius: 9px !important;
        }

        #countdown-container .flip-card .top,
        #countdown-container .flip-card .top-flip {
            border-radius: 9px 9px 0 0 !important;
        }

        #countdown-container .flip-card .bottom,
        #countdown-container .flip-card .bottom-flip {
            border-radius: 0 0 9px 9px !important;
        }

        #countdown-container .flip-card .top span,
        #countdown-container .flip-card .top-flip span,
        #countdown-container .flip-card .bottom span,
        #countdown-container .flip-card .bottom-flip span {
            font-size: 3.75rem !important;
        }

        #countdown-container .separator {
            font-size: 3rem !important;
            padding-bottom: 30px !important;
        }

        @media (max-width: 480px) {
            #countdown-container .countdown-inner {
                padding: 0.25rem 0 !important;
            }

            #countdown-container .flip-clock {
                gap: 8px !important;
            }

            #countdown-container .flip-card {
                width: 63px !important;
                height: 84px !important;
                border-radius: 8px !important;
            }

            #countdown-container .flip-card .top,
            #countdown-container .flip-card .top-flip {
                border-radius: 8px 8px 0 0 !important;
            }

            #countdown-container .flip-card .bottom,
            #countdown-container .flip-card .bottom-flip {
                border-radius: 0 0 8px 8px !important;
            }

            #countdown-container .flip-card .top span,
            #countdown-container .flip-card .bottom span,
            #countdown-container .flip-card .top-flip span,
            #countdown-container .flip-card .bottom-flip span {
                font-size: 2.7rem !important;
            }

            #countdown-container .separator {
                font-size: 2.25rem !important;
                padding-bottom: 24px !important;
            }

            #countdown-container .flip-unit-label {
                font-size: 0.92rem !important;
            }
        }
    </style>
    <noscript>
        <style>
            #dashboard-view {
                display: block !important;
            }

            #login-view,
            #loading-overlay,
            #login-loading-overlay {
                display: none !important;
            }
        </style>
    </noscript>
</head>

<body class="student-dashboard">
    <!-- ============================================= -->
    <!-- LOGIN VIEW -->
    <!-- ============================================= -->
    <div id="login-view" onclick="if (event.target === this) showView('dashboard')"
        class="hidden fixed inset-0 z-[80] flex items-center justify-center bg-slate-900/55 backdrop-blur-sm p-4">
        <div class="login-modal-card bg-white p-8 rounded-2xl shadow-xl w-full max-w-md relative" onclick="event.stopPropagation()">
            <button onclick="showView('dashboard')" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600"
                title="เข้าใช้งานแบบผู้เยี่ยมชม">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                    </path>
                </svg>
            </button>
            <div class="text-center mb-8">
                <div class="w-24 h-24 mx-auto mb-4">
                    <img src="<?php echo e($siteLogo); ?>" alt="Logo" class="w-full h-full object-contain">
                </div>
                <h2 class="text-2xl font-bold text-gray-800">เข้าสู่ระบบ</h2>
                <p class="text-gray-500"><?php echo e($systemName); ?></p>
            </div>
            <form id="login-form" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">USERNAME</label>
                    <input type="text" id="login-student-id"
                        class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-orange-500 focus:border-orange-500 outline-none transition"
                        placeholder="USERNAME" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">PASSWORD</label>
                    <div class="relative">
                        <input type="password" id="login-card-id"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-orange-500 focus:border-orange-500 outline-none transition pr-12"
                            placeholder="PASSWORD" required>
                        <button type="button" onclick="togglePassword('login-card-id', this)"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                </path>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="flex items-center">
                    <input type="checkbox" id="remember-me" class="w-4 h-4 text-orange-600 border-gray-300 rounded focus:ring-orange-500">
                    <label for="remember-me" class="ml-2 block text-sm text-gray-900">จดจำการเข้าสู่ระบบ</label>
                </div>
                <button type="submit"
                    class="w-full bg-gradient-to-r from-red-500 to-orange-500 text-white py-3 rounded-lg font-semibold hover:from-red-600 hover:to-orange-600 transition shadow-md hover:shadow-lg">เข้าสู่ระบบ</button>
                <button type="button" onclick="showView('dashboard')"
                    class="w-full bg-gray-100 text-gray-600 py-3 rounded-lg font-medium hover:bg-gray-200 transition">กลับไปหน้าหลัก</button>
            </form>
        </div>
    </div>

    <!-- ============================================= -->
    <!-- DASHBOARD VIEW -->
    <!-- ============================================= -->
    <div id="dashboard-view" class="min-h-screen bg-slate-200 flex flex-col font-sarabun">
        <!-- Sticky Nav -->
        <nav class="glass student-topbar fixed top-0 w-full z-50 shadow-md">
            <div class="w-full max-w-[95%] mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16 items-center">
                    <button type="button" id="header-home-trigger" onclick="goHome()" class="flex items-center gap-3 text-left rounded-lg px-1 py-1 hover:bg-white/60 transition" title="กลับหน้าหลัก">
                        <div class="w-8 h-8 bg-orange-100 rounded-lg p-1">
                            <img src="<?php echo e($siteLogo); ?>" alt="Logo" class="w-full h-full object-contain">
                        </div>
                        <div class="leading-tight">
                            <div class="mobile-brand-title font-bold text-gray-800 text-lg tracking-tight whitespace-nowrap"><?php echo e($systemName); ?></div>
                            <div class="text-[10px] text-gray-500 max-w-[52vw] header-subline-nowrap"><?php echo e($schoolName); ?> <span class="mx-1">|</span> <?php echo e($activeTermLabel); ?></div>
                        </div>
                    </button>
                    <div id="header-auth-btn"></div>
                </div>
            </div>
        </nav>

        <!-- Main Content -->
        <main class="student-main w-full max-w-[95%] mx-auto px-4 pt-24 md:pt-28 relative z-20 pb-12 flex-grow">
            <!-- Banners -->
            <div id="system-closed-banner" class="hidden bg-red-500 text-white p-4 rounded-xl shadow-lg mb-6 flex items-center animate-pulse border border-red-400">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <div>
                    <h3 class="font-bold text-lg">ระบบปิดการเลือกกิจกรรมชั่วคราว</h3>
                    <p class="text-red-100">สามารถดูข้อมูลได้ แต่ไม่สามารถเลือกเพิ่มได้</p>
                </div>
            </div>

            <div id="guest-banner" class="hidden glass-card p-6 rounded-xl mb-6 border-l-4 border-l-orange-500">
                <div class="flex items-center text-orange-800">
                    <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <div>
                        <span class="font-bold text-lg">โหมดผู้เยี่ยมชม</span>
                        <p class="text-sm text-orange-600">คุณกำลังใช้งานในฐานะบุคคลทั่วไป กรุณาเข้าสู่ระบบเพื่อทำการเลือกชุมนุม</p>
                    </div>
                </div>
            </div>

            <div id="countdown-container" class="countdown-shell hidden mb-6" aria-live="polite">
                <div class="countdown-inner w-full">
                    <p id="countdown-label" class="countdown-label text-center">ระบบลงทะเบียนชุมนุมจะเปิดใน</p>
                    <div class="flip-clock" role="timer" aria-atomic="true">
                        <div class="flip-unit">
                            <div id="flip-days" class="flip-card" data-value="0" data-initialized="0" data-flipping="0">
                                <div class="top"><span>0</span></div>
                                <div class="bottom"><span>0</span></div>
                            </div>
                            <span class="flip-unit-label">วัน</span>
                        </div>
                        <span class="separator">:</span>
                        <div class="flip-unit">
                            <div id="flip-hours" class="flip-card" data-value="00" data-initialized="0" data-flipping="0">
                                <div class="top"><span>00</span></div>
                                <div class="bottom"><span>00</span></div>
                            </div>
                            <span class="flip-unit-label">ชั่วโมง</span>
                        </div>
                        <span class="separator">:</span>
                        <div class="flip-unit">
                            <div id="flip-minutes" class="flip-card" data-value="00" data-initialized="0" data-flipping="0">
                                <div class="top"><span>00</span></div>
                                <div class="bottom"><span>00</span></div>
                            </div>
                            <span class="flip-unit-label">นาที</span>
                        </div>
                        <span class="separator">:</span>
                        <div class="flip-unit">
                            <div id="flip-seconds" class="flip-card" data-value="00" data-initialized="0" data-flipping="0">
                                <div class="top"><span>00</span></div>
                                <div class="bottom"><span>00</span></div>
                            </div>
                            <span class="flip-unit-label">วินาที</span>
                        </div>
                    </div>
                </div>
            </div>

            <section class="glass-card rounded-[28px] p-6 md:p-8 mb-8 border border-white/70 shadow-lg shadow-slate-200/60">
                <div class="max-w-6xl">
                    <p class="text-[11px] font-bold uppercase tracking-[0.28em] text-orange-600">Online Club Registration</p>
                    <h1 class="text-2xl md:text-4xl font-black text-slate-800 leading-tight mt-2"><?php echo e($seoHeading); ?></h1>
                    <p class="text-slate-600 mt-3 text-sm md:text-base leading-7">
                        <?php echo e($seoIntro); ?>
                    </p>
                    <p class="text-xs md:text-sm text-slate-500 mt-3"><?php echo e($activeTermLabel); ?></p>
                    <div class="mt-5 flex flex-wrap gap-3">
                        <a href="<?php echo e($publicClubDirectoryUrl); ?>" class="inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-red-500 to-orange-500 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:from-red-600 hover:to-orange-600">
                            <span>หน้ารวมชุมนุมทั้งหมด</span>
                        </a>
                        <a href="#club-directory-links" class="inline-flex items-center gap-2 rounded-full border border-orange-200 bg-white px-5 py-2.5 text-sm font-bold text-orange-700 shadow-sm transition hover:border-orange-300 hover:bg-orange-50">
                            <span>ลิงก์รายละเอียดชุมนุม</span>
                        </a>
                    </div>
                </div>
            </section>

            <?php if (!empty($publicClubs)): ?>
                <section id="club-directory-links" class="glass-card rounded-[28px] p-6 md:p-8 mb-8 border border-white/70 shadow-lg shadow-slate-200/60">
                    <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                        <div class="max-w-3xl">
                            <p class="text-[11px] font-bold uppercase tracking-[0.28em] text-orange-600">Search-Friendly Links</p>
                            <h2 class="mt-2 text-2xl font-black text-slate-800">หน้ารายละเอียดชุมนุมแบบอ่านง่าย</h2>
                            <p class="mt-3 text-sm leading-7 text-slate-600">
                                รวมลิงก์หน้ารายละเอียดของทุกชุมนุมแบบ server-side เพื่อให้ผู้ใช้และ Google เข้าถึงข้อมูลของแต่ละชุมนุมได้โดยตรง
                            </p>
                        </div>
                        <a href="<?php echo e($publicClubDirectoryUrl); ?>" class="inline-flex items-center justify-center rounded-full border border-slate-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50">
                            เปิดหน้ารวมชุมนุม
                        </a>
                    </div>
                    <div class="mt-6 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        <?php foreach ($publicClubs as $publicClub): ?>
                            <a
                                href="club.php?id=<?php echo (int)($publicClub['id'] ?? 0); ?>"
                                class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm transition hover:-translate-y-0.5 hover:border-orange-200 hover:shadow-md"
                            >
                                <span class="block text-xs font-bold uppercase tracking-[0.18em] text-orange-500">ชุมนุม #<?php echo (int)($publicClub['id'] ?? 0); ?></span>
                                <span class="mt-1 block text-base font-bold leading-6 text-slate-800"><?php echo e((string)($publicClub['name'] ?? '-')); ?></span>
                                <span class="mt-2 block text-xs leading-5 text-slate-500">
                                    <?php echo e((string)($publicClub['level_label'] ?? 'ทุกระดับชั้น')); ?>
                                    <span class="mx-1">|</span>
                                    <?php echo e((string)($publicClub['place'] ?? '-')); ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Info & Stats Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                <!-- User Info -->
                <div id="student-info-card" class="h-full"></div>
                
                <!-- Stats -->
                <div id="stats-grid" class="contents"></div>
            </div>

            <!-- Charts removed -->
            <div id="charts-container" class="hidden"></div>

            <!-- Club Section -->
            <div class="animate-fade-in-up" style="animation-delay: 0.2s;">
                <div class="club-section-head mb-4">
                    <h2 class="club-section-title text-2xl font-bold text-gray-800 flex items-center gap-3">
                        <span class="w-3 h-8 bg-gradient-to-b from-orange-500 to-red-500 rounded-full shadow-md"></span>
                        <span class="bg-clip-text text-transparent bg-gradient-to-r from-gray-800 to-gray-600">รายการชุมนุมทั้งหมด</span>
                    </h2>
                    <p class="club-section-subtitle">เลือกดูแบบย่อก่อน แล้วค่อยกดดูรายละเอียดเพื่อตัดสินใจ</p>
                </div>

                <div class="club-toolbar-shell mb-6">
                    <div class="flex flex-col md:flex-row gap-4 justify-between items-center">
                        <!-- Filters -->
                        <div class="flex flex-wrap gap-2" id="club-filters">
                            <button onclick="setClubFilter('all')" class="filter-btn mobile-filter-btn club-filter-pill club-filter-pill--active px-4 py-1.5 rounded-full text-sm font-medium transition bg-orange-500 text-white shadow-md shadow-orange-200 transform hover:-translate-y-0.5 whitespace-nowrap" data-filter="all">ทั้งหมด</button>
                            <button onclick="setClubFilter('my_level')" class="filter-btn mobile-filter-btn club-filter-pill px-4 py-1.5 rounded-full text-sm font-medium transition bg-white text-gray-600 border border-gray-200 hover:bg-gray-50 hover:border-gray-300 whitespace-nowrap" data-filter="my_level">ระดับชั้นของฉัน</button>
                            <button onclick="setClubFilter('available')" class="filter-btn mobile-filter-btn club-filter-pill px-4 py-1.5 rounded-full text-sm font-medium transition bg-white text-gray-600 border border-gray-200 hover:bg-gray-50 hover:border-gray-300 whitespace-nowrap" data-filter="available">ที่ว่าง</button>
                        </div>

                        <!-- Search -->
                        <div class="relative w-full md:w-72">
                            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                            <input type="text" id="content-search" placeholder="ค้นหากิจกรรม..." class="w-full pl-9 pr-4 py-2 bg-white border border-gray-200 rounded-full text-sm focus:ring-2 focus:ring-orange-500 focus:border-orange-500 outline-none transition shadow-sm">
                        </div>
                    </div>
                    <div class="club-toolbar-note">
                        <p id="club-results-meta" class="club-results-meta">แสดง 0 จาก 0 ชุมนุม</p>
                    </div>
                </div>

                <div id="table-grid-container"></div>
            </div>
        </main>

        <!-- Footer -->
        <footer class="bg-white/80 border-t py-4 backdrop-blur-sm site-footer-shell">
            <p class="site-footer-line">&copy; 2025 นายกษิดิ์พัฒน์ สุมนัสพงศ์ ครูโรงเรียนศรียาภัย. สงวนลิขสิทธิ์</p>
        </footer>
    </div>

    <!-- ============================================= -->
    <!-- TABLE MODAL -->
    <!-- ============================================= -->
    <div id="table-modal" class="hidden fixed inset-0 modal-overlay flex items-center justify-center p-4 z-50 bg-black/50 backdrop-blur-sm">
        <!-- Backdrop -->
        <div class="fixed inset-0 transition-opacity" onclick="closeClubModal()"></div>
        <div
            class="club-modal-panel bg-white w-full max-w-xl overflow-hidden animate-fade-in-up flex flex-col max-h-[92dvh] relative z-10">
            <div class="club-modal-header flex justify-between items-start gap-3 sticky top-0 z-10">
                <div class="min-w-0">
                    <h3 id="modal-title" class="club-modal-title text-xl font-bold text-gray-800 flex items-center"></h3>
                    <p id="modal-seat-info" class="club-modal-seat-info text-sm text-gray-500"></p>
                </div>
                <button onclick="closeClubModal()" class="club-modal-close text-gray-400 hover:text-gray-600 p-1">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                        </path>
                    </svg>
                </button>
            </div>
            <div id="modal-body" class="club-modal-body p-6 overflow-y-auto flex-1 custom-scrollbar club-modal-scroll"></div>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div id="loading-overlay" class="fixed inset-0 bg-white/80 flex items-center justify-center z-50">
        <div class="text-center">
            <div class="spinner mb-4 border-orange-600 border-b-transparent"></div>
            <p class="text-orange-600 font-medium">กำลังโหลดระบบ...</p>
        </div>
    </div>

    <!-- Login Loading Overlay -->
    <div id="login-loading-overlay" class="login-loading-overlay hidden" aria-live="polite" aria-busy="true">
        <div class="login-loading-card">
            <div class="login-loading-orb" aria-hidden="true">
                <span class="login-loading-ring"></span>
                <span class="login-loading-ring login-loading-ring--delay"></span>
                <span class="login-loading-core"></span>
            </div>
            <p class="login-loading-title">กำลังเข้าสู่ระบบ</p>
            <p class="login-loading-subtitle">โปรดรอสักครู่...</p>
        </div>
    </div>
    <script>window.__JSVER = <?php echo json_encode($jsVer, JSON_UNESCAPED_UNICODE); ?>;</script>
    <script>
    window.PUBLIC_BRANDING = {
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
    <script src="assets/js/realtime_ws.js?v=<?php echo e($jsVer); ?>"></script>
    <script src="assets/js/responsive_tables.js?v=<?php echo e($jsVer); ?>"></script>
    <script type="module" src="assets/js/main.js?v=<?php echo e($jsVer); ?>"></script>
</body>

</html>

