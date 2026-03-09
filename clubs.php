<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

startSession();
header('Content-Type: text/html; charset=UTF-8');

$pdo = getDB();
$rawBrandingConfig = getSystemConfig($pdo);
$branding = getBrandingConfig($rawBrandingConfig);
$systemName = (string)($branding['system_name'] ?? 'ระบบลงทะเบียนชุมนุม');
$schoolName = (string)($branding['school_name'] ?? 'โรงเรียนศรียาภัย');
$siteLogo = (string)($branding['site_logo'] ?? 'SP_LOGO-1536x1536-1.png');
$siteFavicon = (string)($branding['site_favicon'] ?? 'SP_LOGO-1536x1536-1.png');
$themeColors = getThemeColorConfig($rawBrandingConfig);
$themeCssVariables = buildThemeCssVariableString($themeColors);
$clubs = getPublicActiveClubs($pdo);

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
$requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/clubs.php');
$requestPath = (string)(parse_url($requestUri, PHP_URL_PATH) ?? '/clubs.php');
if ($requestPath === '') {
    $requestPath = '/clubs.php';
}

$canonicalUrl = $baseUrl . $requestPath;
$pageTitle = 'รวมชุมนุมทั้งหมด | ' . $systemName;
$metaDescription = 'รวมรายชื่อชุมนุมทั้งหมดของ ' . $schoolName
    . ' พร้อมคำอธิบาย ครูที่ปรึกษา สถานที่ และจำนวนที่นั่งคงเหลือ สำหรับ ' . $activeTermLabel;
$seoImageUrl = preg_match('/^https?:\/\//i', $siteLogo)
    ? $siteLogo
    : $baseUrl . '/' . ltrim($siteLogo, '/');

$summarize = static function (string $text, int $max = 180): string {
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

$itemList = [];
foreach ($clubs as $index => $club) {
    $itemList[] = [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'url' => $baseUrl . '/club.php?id=' . (int)($club['id'] ?? 0),
        'name' => (string)($club['name'] ?? ''),
    ];
}

$collectionSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'CollectionPage',
    'name' => $pageTitle,
    'url' => $canonicalUrl,
    'description' => $metaDescription,
    'inLanguage' => 'th-TH',
    'isPartOf' => [
        '@type' => 'WebSite',
        'name' => $systemName,
        'url' => $baseUrl . '/',
    ],
    'mainEntity' => [
        '@type' => 'ItemList',
        'itemListElement' => $itemList,
    ],
];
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
    <meta property="og:type" content="website">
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
                radial-gradient(circle at top left, rgba(255, 138, 0, 0.10), transparent 28%),
                radial-gradient(circle at top right, rgba(255, 95, 109, 0.10), transparent 26%),
                #f8fafc;
        }
    </style>
    <script type="application/ld+json"><?php echo json_encode($collectionSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
</head>
<body class="text-slate-800">
    <header class="border-b border-white/70 bg-white/80 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <a href="index.php" class="flex items-center gap-3">
                <img src="<?php echo e($siteLogo); ?>" alt="<?php echo e($schoolName); ?>" class="h-11 w-11 rounded-xl bg-white object-contain p-1 shadow-sm">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.24em] text-orange-600">SEO Directory</p>
                    <h1 class="text-lg font-extrabold text-slate-900 sm:text-xl"><?php echo e($systemName); ?></h1>
                </div>
            </a>
            <div class="flex items-center gap-3">
                <a href="index.php" class="rounded-full border border-orange-200 bg-white px-4 py-2 text-sm font-semibold text-orange-700 shadow-sm transition hover:border-orange-300 hover:bg-orange-50">กลับหน้าแรก</a>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-10">
        <section class="overflow-hidden rounded-[28px] border border-white/70 bg-white/85 p-6 shadow-lg shadow-slate-200/60 sm:p-8">
            <p class="text-xs font-bold uppercase tracking-[0.28em] text-orange-600">Club Directory</p>
            <h2 class="mt-3 text-3xl font-black tracking-tight text-slate-900 sm:text-4xl">รวมชุมนุมทั้งหมด</h2>
            <p class="mt-4 max-w-3xl text-sm leading-7 text-slate-600 sm:text-base">
                หน้านี้รวบรวมชุมนุมทั้งหมดของ <?php echo e($schoolName); ?> แบบอ่านง่ายสำหรับผู้ปกครอง นักเรียน และ Google
                เพื่อให้เข้าถึงรายละเอียดของแต่ละชุมนุมได้โดยตรง
            </p>
            <div class="mt-5 flex flex-wrap gap-3 text-sm text-slate-600">
                <span class="rounded-full bg-orange-50 px-4 py-2 font-semibold text-orange-700"><?php echo e($activeTermLabel); ?></span>
                <span class="rounded-full bg-slate-100 px-4 py-2 font-semibold text-slate-700"><?php echo count($clubs); ?> ชุมนุม</span>
            </div>
        </section>

        <section class="mt-8">
            <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                <?php foreach ($clubs as $club): ?>
                    <?php
                    $clubUrl = 'club.php?id=' . (int)$club['id'];
                    $description = $summarize((string)($club['description'] ?? ''));
                    $teacherNames = $club['teacher_names'] ?? [];
                    ?>
                    <article class="flex h-full flex-col rounded-[24px] border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-1 hover:shadow-lg">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <p class="text-xs font-bold uppercase tracking-[0.22em] text-orange-500">ชุมนุม #<?php echo (int)$club['id']; ?></p>
                                <h3 class="mt-2 text-xl font-black leading-tight text-slate-900">
                                    <a href="<?php echo e($clubUrl); ?>" class="transition hover:text-orange-600"><?php echo e((string)($club['name'] ?? '-')); ?></a>
                                </h3>
                            </div>
                            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold <?php echo !empty($club['is_full']) ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'; ?>">
                                <?php echo !empty($club['is_full']) ? 'เต็มแล้ว' : 'ยังรับสมัคร'; ?>
                            </span>
                        </div>

                        <dl class="mt-5 space-y-2 text-sm text-slate-600">
                            <div class="flex items-start justify-between gap-4">
                                <dt class="font-semibold text-slate-500">ระดับชั้น</dt>
                                <dd class="text-right font-semibold text-slate-700"><?php echo e((string)($club['level_label'] ?? 'ทุกระดับชั้น')); ?></dd>
                            </div>
                            <div class="flex items-start justify-between gap-4">
                                <dt class="font-semibold text-slate-500">สถานที่</dt>
                                <dd class="text-right font-semibold text-slate-700"><?php echo e((string)($club['place'] ?? '-')); ?></dd>
                            </div>
                            <div class="flex items-start justify-between gap-4">
                                <dt class="font-semibold text-slate-500">ครูที่ปรึกษา</dt>
                                <dd class="text-right font-semibold text-slate-700"><?php echo e(!empty($teacherNames) ? implode(', ', $teacherNames) : '-'); ?></dd>
                            </div>
                            <div class="flex items-start justify-between gap-4">
                                <dt class="font-semibold text-slate-500">ที่นั่ง</dt>
                                <dd class="text-right font-semibold text-slate-700"><?php echo (int)($club['student_count'] ?? 0); ?>/<?php echo (int)($club['max_seats'] ?? 0); ?></dd>
                            </div>
                        </dl>

                        <?php if ($description !== ''): ?>
                            <p class="mt-5 line-clamp-4 text-sm leading-7 text-slate-600"><?php echo e($description); ?></p>
                        <?php else: ?>
                            <p class="mt-5 text-sm leading-7 text-slate-500">หน้ารายละเอียดจะแสดงข้อมูลชุมนุม สถานที่ ครูที่ปรึกษา และสถานะที่นั่งแบบครบถ้วน</p>
                        <?php endif; ?>

                        <div class="mt-6 flex items-center justify-between gap-4 border-t border-dashed border-slate-200 pt-4">
                            <span class="text-sm font-semibold text-slate-500">ว่าง <?php echo (int)($club['available_seats'] ?? 0); ?> ที่</span>
                            <a href="<?php echo e($clubUrl); ?>" class="rounded-full bg-gradient-to-r from-red-500 to-orange-500 px-4 py-2 text-sm font-bold text-white shadow-sm transition hover:from-red-600 hover:to-orange-600">ดูรายละเอียดชุมนุม</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
</body>
</html>
