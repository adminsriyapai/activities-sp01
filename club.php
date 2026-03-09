<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

startSession();
header('Content-Type: text/html; charset=UTF-8');

$clubId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$pdo = getDB();
$rawBrandingConfig = getSystemConfig($pdo);
$branding = getBrandingConfig($rawBrandingConfig);
$systemName = (string)($branding['system_name'] ?? 'ระบบลงทะเบียนชุมนุม');
$schoolName = (string)($branding['school_name'] ?? 'โรงเรียนศรียาภัย');
$siteLogo = (string)($branding['site_logo'] ?? 'SP_LOGO-1536x1536-1.png');
$siteFavicon = (string)($branding['site_favicon'] ?? 'SP_LOGO-1536x1536-1.png');
$themeColors = getThemeColorConfig($rawBrandingConfig);
$themeCssVariables = buildThemeCssVariableString($themeColors);

$club = $clubId ? getPublicClubById($pdo, $clubId) : null;
if (!$club) {
    http_response_code(404);
}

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
    // Keep the page available even when term config is not ready.
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$scheme = $isHttps ? 'https' : 'http';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$baseUrl = $scheme . '://' . $host;
$requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/club.php');
$requestPath = (string)(parse_url($requestUri, PHP_URL_PATH) ?? '/club.php');
if ($requestPath === '') {
    $requestPath = '/club.php';
}
$canonicalUrl = $baseUrl . $requestPath . ($clubId ? '?id=' . (int)$clubId : '');
$seoImageUrl = preg_match('/^https?:\/\//i', $siteLogo)
    ? $siteLogo
    : $baseUrl . '/' . ltrim($siteLogo, '/');

$summarize = static function (string $text, int $max = 200): string {
    $value = trim($text);
    if ($value === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($value) <= $max) {
            return $value;
        }
        return rtrim(mb_substr($value, 0, $max - 1)) . '…';
    }
    if (strlen($value) <= $max) {
        return $value;
    }
    return rtrim(substr($value, 0, $max - 1)) . '...';
};

if ($club) {
    $pageTitle = (string)$club['name'] . ' | ' . $systemName;
    $descriptionSource = trim((string)($club['description'] ?? ''));
    $metaDescription = $descriptionSource !== ''
        ? $summarize($descriptionSource, 220)
        : 'รายละเอียดชุมนุม ' . (string)$club['name'] . ' ของ ' . $schoolName
            . ' พร้อมครูที่ปรึกษา สถานที่ ระดับชั้นที่สมัครได้ และจำนวนที่นั่งคงเหลือ';

    $breadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'หน้าแรก',
                'item' => $baseUrl . '/',
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => 'รวมชุมนุมทั้งหมด',
                'item' => $baseUrl . '/clubs.php',
            ],
            [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => (string)$club['name'],
                'item' => $canonicalUrl,
            ],
        ],
    ];

    $pageSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        'name' => $pageTitle,
        'url' => $canonicalUrl,
        'description' => $metaDescription,
        'inLanguage' => 'th-TH',
        'isPartOf' => [
            '@type' => 'WebSite',
            'name' => $systemName,
            'url' => $baseUrl . '/',
        ],
    ];
} else {
    $pageTitle = 'ไม่พบชุมนุม | ' . $systemName;
    $metaDescription = 'ไม่พบข้อมูลชุมนุมที่ร้องขอในระบบของ ' . $schoolName;
    $breadcrumbSchema = null;
    $pageSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        'name' => $pageTitle,
        'url' => $canonicalUrl,
        'description' => $metaDescription,
        'inLanguage' => 'th-TH',
    ];
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?></title>
    <meta name="description" content="<?php echo e($metaDescription); ?>">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <meta name="googlebot" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <meta name="theme-color" content="<?php echo e($themeColors['theme_primary_color'] ?? '#ff8a00'); ?>">
    <link rel="canonical" href="<?php echo e($canonicalUrl); ?>">
    <link rel="icon" href="<?php echo e($siteFavicon); ?>" type="image/png">
    <meta property="og:locale" content="th_TH">
    <meta property="og:type" content="article">
    <meta property="og:title" content="<?php echo e($pageTitle); ?>">
    <meta property="og:description" content="<?php echo e($metaDescription); ?>">
    <meta property="og:url" content="<?php echo e($canonicalUrl); ?>">
    <meta property="og:site_name" content="<?php echo e($systemName); ?>">
    <meta property="og:image" content="<?php echo e($seoImageUrl); ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo e($pageTitle); ?>">
    <meta name="twitter:description" content="<?php echo e($metaDescription); ?>">
    <meta name="twitter:image" content="<?php echo e($seoImageUrl); ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo e((string)(file_exists(__DIR__ . '/assets/css/style.css') ? filemtime(__DIR__ . '/assets/css/style.css') : time())); ?>">
    <style>
        :root {
            <?php echo e($themeCssVariables); ?>
        }

        body {
            font-family: 'Sarabun', sans-serif;
            background:
                radial-gradient(circle at top left, rgba(255, 138, 0, 0.10), transparent 24%),
                radial-gradient(circle at top right, rgba(255, 95, 109, 0.10), transparent 22%),
                #f8fafc;
        }
    </style>
    <script type="application/ld+json"><?php echo json_encode($pageSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
    <?php if ($breadcrumbSchema !== null): ?>
        <script type="application/ld+json"><?php echo json_encode($breadcrumbSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
    <?php endif; ?>
</head>
<body class="text-slate-800">
    <header class="border-b border-white/70 bg-white/80 backdrop-blur">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <a href="index.php" class="flex items-center gap-3">
                <img src="<?php echo e($siteLogo); ?>" alt="<?php echo e($schoolName); ?>" class="h-11 w-11 rounded-xl bg-white object-contain p-1 shadow-sm">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.24em] text-orange-600">Public Club Page</p>
                    <p class="text-lg font-extrabold text-slate-900 sm:text-xl"><?php echo e($systemName); ?></p>
                </div>
            </a>
            <div class="flex items-center gap-3">
                <a href="clubs.php" class="rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50">รวมชุมนุม</a>
                <a href="index.php" class="rounded-full border border-orange-200 bg-white px-4 py-2 text-sm font-semibold text-orange-700 shadow-sm transition hover:border-orange-300 hover:bg-orange-50">กลับหน้าแรก</a>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6 sm:py-10">
        <?php if (!$club): ?>
            <section class="rounded-[28px] border border-slate-200 bg-white p-8 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-[0.28em] text-rose-600">404</p>
                <h1 class="mt-3 text-3xl font-black text-slate-900">ไม่พบชุมนุมที่ต้องการ</h1>
                <p class="mt-4 text-sm leading-7 text-slate-600">ลิงก์นี้อาจถูกลบ เปลี่ยนแปลง หรือมีรหัสชุมนุมไม่ถูกต้อง</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="clubs.php" class="rounded-full bg-slate-900 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800">ดูชุมนุมทั้งหมด</a>
                    <a href="index.php" class="rounded-full border border-orange-200 bg-orange-50 px-5 py-2.5 text-sm font-bold text-orange-700 transition hover:bg-orange-100">กลับหน้าแรก</a>
                </div>
            </section>
        <?php else: ?>
            <?php $teacherNames = $club['teacher_names'] ?? []; ?>
            <section class="overflow-hidden rounded-[28px] border border-white/70 bg-white/85 p-6 shadow-lg shadow-slate-200/60 sm:p-8">
                <p class="text-xs font-bold uppercase tracking-[0.28em] text-orange-600"><?php echo e($activeTermLabel); ?></p>
                <h1 class="mt-3 text-3xl font-black tracking-tight text-slate-900 sm:text-4xl"><?php echo e((string)$club['name']); ?></h1>
                <p class="mt-4 text-sm leading-7 text-slate-600 sm:text-base">
                    <?php
                    $description = trim((string)($club['description'] ?? ''));
                    echo e($description !== '' ? $description : 'หน้านี้สรุปข้อมูลชุมนุมแบบอ่านง่ายสำหรับผู้ปกครอง นักเรียน และระบบค้นหา');
                    ?>
                </p>
                <div class="mt-6 flex flex-wrap gap-3 text-sm">
                    <span class="rounded-full px-4 py-2 font-bold <?php echo !empty($club['is_full']) ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'; ?>">
                        <?php echo !empty($club['is_full']) ? 'เต็มแล้ว' : 'ยังมีที่นั่งว่าง'; ?>
                    </span>
                    <span class="rounded-full bg-slate-100 px-4 py-2 font-bold text-slate-700"><?php echo (int)($club['student_count'] ?? 0); ?>/<?php echo (int)($club['max_seats'] ?? 0); ?> คน</span>
                    <span class="rounded-full bg-orange-50 px-4 py-2 font-bold text-orange-700"><?php echo e((string)($club['level_label'] ?? 'ทุกระดับชั้น')); ?></span>
                </div>
            </section>

            <section class="mt-8 grid gap-6 lg:grid-cols-[1.5fr_0.9fr]">
                <article class="rounded-[28px] border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-xl font-black text-slate-900">รายละเอียดชุมนุม</h2>
                    <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <dt class="text-xs font-bold uppercase tracking-[0.22em] text-slate-500">รหัสชุมนุม</dt>
                            <dd class="mt-2 text-lg font-bold text-slate-900">#<?php echo (int)$club['id']; ?></dd>
                        </div>
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <dt class="text-xs font-bold uppercase tracking-[0.22em] text-slate-500">สถานที่</dt>
                            <dd class="mt-2 text-lg font-bold text-slate-900"><?php echo e((string)($club['place'] ?? '-')); ?></dd>
                        </div>
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <dt class="text-xs font-bold uppercase tracking-[0.22em] text-slate-500">ครูที่ปรึกษา</dt>
                            <dd class="mt-2 text-base font-bold leading-7 text-slate-900"><?php echo e(!empty($teacherNames) ? implode(', ', $teacherNames) : '-'); ?></dd>
                        </div>
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <dt class="text-xs font-bold uppercase tracking-[0.22em] text-slate-500">รับสมัคร</dt>
                            <dd class="mt-2 text-base font-bold leading-7 text-slate-900"><?php echo e((string)($club['level_label'] ?? 'ทุกระดับชั้น')); ?></dd>
                        </div>
                    </dl>
                </article>

                <aside class="rounded-[28px] border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-xl font-black text-slate-900">สถานะที่นั่ง</h2>
                    <div class="mt-5 space-y-4">
                        <div class="rounded-2xl bg-emerald-50 p-4">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-emerald-700">ลงทะเบียนแล้ว</p>
                            <p class="mt-2 text-3xl font-black text-emerald-900"><?php echo (int)($club['student_count'] ?? 0); ?></p>
                        </div>
                        <div class="rounded-2xl bg-orange-50 p-4">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-orange-700">ที่นั่งคงเหลือ</p>
                            <p class="mt-2 text-3xl font-black text-orange-900"><?php echo (int)($club['available_seats'] ?? 0); ?></p>
                        </div>
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-slate-500">จำนวนที่นั่งทั้งหมด</p>
                            <p class="mt-2 text-3xl font-black text-slate-900"><?php echo (int)($club['max_seats'] ?? 0); ?></p>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-col gap-3">
                        <a href="index.php" class="rounded-full bg-gradient-to-r from-red-500 to-orange-500 px-5 py-3 text-center text-sm font-bold text-white shadow-sm transition hover:from-red-600 hover:to-orange-600">ไปหน้าหลักระบบลงทะเบียน</a>
                        <a href="clubs.php" class="rounded-full border border-slate-200 bg-white px-5 py-3 text-center text-sm font-bold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50">ดูชุมนุมอื่นทั้งหมด</a>
                    </div>
                </aside>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
