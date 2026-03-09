<?php
/**
 * API: Admin - system config and academic term management
 * GET  /api/admin/config.php
 * POST /api/admin/config.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();

function getProjectRootPath(): string
{
    return dirname(__DIR__, 2);
}

function normalizePathForStorage(string $path): string
{
    return ltrim(str_replace('\\', '/', trim($path)), '/');
}

function getBrandingDirectoryCandidates(): array
{
    return [
        'assets/uploads/branding',
        'assets/uploads',
        'assets',
    ];
}

function canWriteDirectory(string $absolutePath): bool
{
    if (!is_dir($absolutePath)) {
        return false;
    }

    $testFile = rtrim($absolutePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.branding_write_test_' . str_replace('.', '', uniqid('', true));
    $written = @file_put_contents($testFile, 'ok');
    if ($written === false) {
        return false;
    }

    @unlink($testFile);
    return true;
}

function ensureBrandingUploadDirectory(): array
{
    $projectRoot = getProjectRootPath();
    $candidates = getBrandingDirectoryCandidates();

    foreach ($candidates as $relative) {
        $absolute = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (!is_dir($absolute)) {
            @mkdir($absolute, 0755, true);
        }
        if (canWriteDirectory($absolute)) {
            return [$absolute, $relative];
        }
    }

    throw new RuntimeException('ไม่สามารถจัดเก็บรูปภาพได้ (โฟลเดอร์ปลายทางไม่อนุญาตให้เขียนไฟล์)');
}

function isManagedBrandingAssetPath(string $path): bool
{
    $clean = normalizePathForStorage($path);
    $filename = basename($clean);
    if (!preg_match('/^(logo|favicon)_\d{8}_\d{6}_[a-f0-9]{8}\.png$/', $filename)) {
        return false;
    }

    foreach (getBrandingDirectoryCandidates() as $dir) {
        $prefix = rtrim(normalizePathForStorage($dir), '/') . '/';
        if (strpos($clean, $prefix) === 0) {
            return true;
        }
    }

    return false;
}

function deleteManagedBrandingAsset(string $path): void
{
    if (!isManagedBrandingAssetPath($path)) {
        return;
    }

    $cleanPath = normalizePathForStorage($path);
    $projectRoot = getProjectRootPath();
    $absolute = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanPath);
    $projectRootReal = realpath($projectRoot);
    $assetReal = realpath($absolute);

    if ($projectRootReal === false || $assetReal === false) {
        return;
    }

    $normalizedRoot = str_replace('\\', '/', rtrim($projectRootReal, DIRECTORY_SEPARATOR)) . '/';
    $normalizedAsset = str_replace('\\', '/', $assetReal);
    if (strpos($normalizedAsset, $normalizedRoot) !== 0) {
        return;
    }

    if (is_file($assetReal)) {
        @unlink($assetReal);
    }
}

function ensureBrandingAssetsTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `branding_assets` (
            `asset_key` VARCHAR(20) NOT NULL PRIMARY KEY,
            `mime_type` VARCHAR(50) NOT NULL DEFAULT 'image/png',
            `image_data` LONGBLOB NOT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function buildBrandingAssetApiPath(string $assetType): string
{
    return 'api/branding_asset.php?type=' . rawurlencode($assetType) . '&v=' . time();
}

function saveBrandingAssetToDatabase(PDO $pdo, string $assetType, string $pngBinary): string
{
    ensureBrandingAssetsTable($pdo);

    $stmt = $pdo->prepare("
        INSERT INTO branding_assets (asset_key, mime_type, image_data, updated_at)
        VALUES (?, 'image/png', ?, NOW())
        ON DUPLICATE KEY UPDATE
            mime_type = VALUES(mime_type),
            image_data = VALUES(image_data),
            updated_at = NOW()
    ");
    $stmt->bindValue(1, $assetType, PDO::PARAM_STR);
    $stmt->bindValue(2, $pngBinary, PDO::PARAM_LOB);
    $stmt->execute();

    return buildBrandingAssetApiPath($assetType);
}

function mapUploadErrorMessage(int $errorCode): string
{
    switch ($errorCode) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'ไฟล์มีขนาดใหญ่เกินที่ระบบกำหนด';
        case UPLOAD_ERR_PARTIAL:
            return 'อัปโหลดไฟล์ไม่สมบูรณ์ กรุณาลองใหม่';
        case UPLOAD_ERR_NO_FILE:
            return 'ไม่พบไฟล์ที่อัปโหลด';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'ไม่พบโฟลเดอร์ชั่วคราวบนเซิร์ฟเวอร์';
        case UPLOAD_ERR_CANT_WRITE:
            return 'ไม่สามารถบันทึกไฟล์ลงเซิร์ฟเวอร์ได้';
        case UPLOAD_ERR_EXTENSION:
            return 'การอัปโหลดถูกระงับโดยส่วนขยายของเซิร์ฟเวอร์';
        default:
            return 'เกิดข้อผิดพลาดระหว่างอัปโหลดไฟล์';
    }
}

function createImageResourceFromUploadedFile(string $tmpFile): array
{
    $imageInfo = @getimagesize($tmpFile);
    if ($imageInfo === false || empty($imageInfo['mime'])) {
        throw new RuntimeException('รองรับเฉพาะไฟล์ PNG, JPG, WEBP หรือ GIF');
    }

    $mime = strtolower((string)$imageInfo['mime']);
    $resource = null;
    if ($mime === 'image/png') {
        $resource = @imagecreatefrompng($tmpFile);
    } elseif ($mime === 'image/jpeg') {
        $resource = @imagecreatefromjpeg($tmpFile);
    } elseif ($mime === 'image/webp') {
        if (!function_exists('imagecreatefromwebp')) {
            throw new RuntimeException('เซิร์ฟเวอร์ยังไม่รองรับไฟล์ WEBP');
        }
        $resource = @imagecreatefromwebp($tmpFile);
    } elseif ($mime === 'image/gif') {
        $resource = @imagecreatefromgif($tmpFile);
    }

    if ($resource === null || $resource === false) {
        throw new RuntimeException('ไม่สามารถอ่านข้อมูลรูปภาพที่อัปโหลดได้');
    }

    return [$resource, (int)$imageInfo[0], (int)$imageInfo[1]];
}

function resizeAndSaveBrandingImage(string $tmpFile, string $destinationFile, int $canvasWidth, int $canvasHeight): void
{
    if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('เซิร์ฟเวอร์ไม่รองรับการย่อรูปอัตโนมัติ (GD)');
    }

    [$source, $sourceWidth, $sourceHeight] = createImageResourceFromUploadedFile($tmpFile);

    $ratio = min(
        1.0,
        $canvasWidth / max(1, $sourceWidth),
        $canvasHeight / max(1, $sourceHeight)
    );
    $targetWidth = max(1, (int)floor($sourceWidth * $ratio));
    $targetHeight = max(1, (int)floor($sourceHeight * $ratio));
    $offsetX = (int)floor(($canvasWidth - $targetWidth) / 2);
    $offsetY = (int)floor(($canvasHeight - $targetHeight) / 2);

    $canvas = imagecreatetruecolor($canvasWidth, $canvasHeight);
    if ($canvas === false) {
        imagedestroy($source);
        throw new RuntimeException('ไม่สามารถเตรียมพื้นที่สำหรับย่อรูปได้');
    }

    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
    imagefilledrectangle($canvas, 0, 0, $canvasWidth, $canvasHeight, $transparent);

    imagecopyresampled(
        $canvas,
        $source,
        $offsetX,
        $offsetY,
        0,
        0,
        $targetWidth,
        $targetHeight,
        $sourceWidth,
        $sourceHeight
    );

    if (!@imagepng($canvas, $destinationFile, 6)) {
        imagedestroy($canvas);
        imagedestroy($source);
        throw new RuntimeException('ไม่สามารถบันทึกรูปที่ย่อขนาดแล้วได้');
    }

    imagedestroy($canvas);
    imagedestroy($source);
}

function storeUploadedBrandingAsset(PDO $pdo, array $uploadedFile, string $assetType): string
{
    $uploadError = (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError !== UPLOAD_ERR_OK) {
        throw new RuntimeException(mapUploadErrorMessage($uploadError));
    }

    $fileSize = (int)($uploadedFile['size'] ?? 0);
    if ($fileSize <= 0) {
        throw new RuntimeException('ไม่พบข้อมูลไฟล์ที่อัปโหลด');
    }
    if ($fileSize > 5 * 1024 * 1024) {
        throw new RuntimeException('ไฟล์มีขนาดใหญ่เกิน 5MB');
    }

    $tmpFile = (string)($uploadedFile['tmp_name'] ?? '');
    if ($tmpFile === '' || !is_uploaded_file($tmpFile)) {
        throw new RuntimeException('ไม่พบไฟล์อัปโหลดชั่วคราว');
    }

    $isFavicon = $assetType === 'favicon';
    $size = $isFavicon ? 256 : 512;
    $resizedTemp = tempnam(sys_get_temp_dir(), 'brand_');
    if ($resizedTemp === false) {
        throw new RuntimeException('ไม่สามารถเตรียมไฟล์ชั่วคราวสำหรับย่อรูปได้');
    }

    $binary = '';
    try {
        resizeAndSaveBrandingImage($tmpFile, $resizedTemp, $size, $size);
        $binary = (string)@file_get_contents($resizedTemp);
        if ($binary === '') {
            throw new RuntimeException('ไม่สามารถอ่านไฟล์รูปที่ย่อขนาดแล้วได้');
        }
    } finally {
        @unlink($resizedTemp);
    }

    try {
        [$uploadDir, $relativeDir] = ensureBrandingUploadDirectory();
        $prefix = $isFavicon ? 'favicon' : 'logo';
        $filename = sprintf('%s_%s_%s.png', $prefix, date('Ymd_His'), bin2hex(random_bytes(4)));
        $destination = $uploadDir . DIRECTORY_SEPARATOR . $filename;
        $written = @file_put_contents($destination, $binary);
        if ($written === false) {
            throw new RuntimeException('ไม่สามารถเขียนไฟล์รูปภาพลงเซิร์ฟเวอร์ได้');
        }
        return $relativeDir . '/' . $filename;
    } catch (Throwable $fsError) {
        return saveBrandingAssetToDatabase($pdo, $assetType, $binary);
    }
}

try {
    $pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rawConfig = getSystemConfig($pdo);
    $config = getTableConfig($rawConfig);
    $branding = getBrandingConfig($rawConfig);
    $themeColors = getThemeColorConfig($rawConfig);
    $terms = [];
    $activeTerm = null;
    $termError = null;
    try {
        ensureAcademicTermSystem($pdo);
        $terms = getAcademicTerms($pdo);
        $activeTerm = getActiveAcademicTerm($pdo);
    } catch (Throwable $e) {
        // Fallback: keep admin page usable even if academic term schema is not ready.
        $termError = $e->getMessage();
    }

    jsonResponse([
        'success' => true,
        'config' => $config,
        'raw' => $rawConfig,
        'branding' => $branding,
        'theme_colors' => $themeColors,
        'terms' => $terms,
        'active_term' => $activeTerm,
        'term_error' => $termError,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strpos($contentType, 'multipart/form-data') !== false) {
        $action = strtolower(trim((string)($_POST['action'] ?? '')));
        if ($action === 'upload_branding_asset') {
            $assetType = strtolower(trim((string)($_POST['asset_type'] ?? '')));
            if (!in_array($assetType, ['logo', 'favicon'], true)) {
                jsonResponse(['success' => false, 'message' => 'ประเภทรูปภาพไม่ถูกต้อง'], 400);
            }
            if (!isset($_FILES['asset']) || !is_array($_FILES['asset'])) {
                jsonResponse(['success' => false, 'message' => 'ไม่พบไฟล์รูปภาพที่อัปโหลด'], 400);
            }
            try {
                $path = storeUploadedBrandingAsset($pdo, $_FILES['asset'], $assetType);
                jsonResponse([
                    'success' => true,
                    'message' => 'อัปโหลดรูปเรียบร้อย',
                    'path' => $path,
                    'asset_type' => $assetType
                ]);
            } catch (Throwable $e) {
                jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
            }
        }
        jsonResponse(['success' => false, 'message' => 'ไม่รองรับคำสั่งอัปโหลดนี้'], 400);
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = strtolower(trim((string)($input['action'] ?? 'update')));

    if ($action === 'create_term') {
        $termNo = (int)($input['term_no'] ?? 0);
        $academicYear = (int)($input['academic_year'] ?? 0);
        $setActive = !empty($input['set_active']);

        try {
            $term = createAcademicTerm($pdo, $termNo, $academicYear);
            $switchResult = null;
            if ($setActive) {
                $switchResult = switchActiveAcademicTerm($pdo, (int)$term['id']);
                $term = $switchResult['active_term'];
            }

            jsonResponse([
                'success' => true,
                'message' => $setActive
                    ? 'สร้างและสลับภาคเรียนเรียบร้อย พร้อมคัดลอกข้อมูลครูและใช้ข้อมูลสถานที่เดิมอัตโนมัติ'
                    : 'สร้างภาคเรียนเรียบร้อย พร้อมคัดลอกข้อมูลครูและใช้ข้อมูลสถานที่เดิมอัตโนมัติ',
                'term' => $term,
                'switch' => $switchResult,
                'terms' => getAcademicTerms($pdo),
                'active_term' => getActiveAcademicTerm($pdo),
            ]);
        } catch (Throwable $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    if ($action === 'delete_term') {
        $termId = (int)($input['term_id'] ?? 0);
        try {
            $result = deleteAcademicTerm($pdo, $termId);
            jsonResponse([
                'success' => true,
                'message' => !empty($result['deleted_active_term'])
                    ? 'ลบภาคเรียนเรียบร้อย และสลับไปยังภาคเรียนอื่นให้แล้ว'
                    : 'ลบภาคเรียนเรียบร้อย',
                'result' => $result,
                'terms' => getAcademicTerms($pdo),
                'active_term' => getActiveAcademicTerm($pdo),
            ]);
        } catch (Throwable $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    if ($action === 'switch_term') {
        $termId = (int)($input['term_id'] ?? 0);
        try {
            $result = switchActiveAcademicTerm($pdo, $termId);
            jsonResponse([
                'success' => true,
                'message' => $result['switched'] ? 'สลับภาคเรียนเรียบร้อย' : 'ภาคเรียนนี้ถูกใช้งานอยู่แล้ว',
                'switch' => $result,
                'terms' => getAcademicTerms($pdo),
                'active_term' => getActiveAcademicTerm($pdo),
            ]);
        } catch (Throwable $e) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    $data = $input['config'] ?? $input; // Support both nested and flat

    $stmt = $pdo->prepare("
        INSERT INTO system_config (config_key, config_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)
    ");
    $currentBranding = getBrandingConfig(getSystemConfig($pdo));
    $currentThemeColors = getThemeColorConfig(getSystemConfig($pdo));

    $keys = [
        'start_datetime', 'end_datetime',
        'm3_tables', 'm6_tables',
        'm3_quota', 'm6_quota',
        'is_open',
        'allow_student_cancel',
        'system_name', 'school_name', 'site_logo', 'site_favicon',
        'theme_primary_color', 'theme_secondary_color', 'theme_button_color', 'theme_badge_color', 'theme_progress_color',
    ];

    foreach ($keys as $key) {
        if (!array_key_exists($key, $data)) {
            continue;
        }

        $val = trim((string)$data[$key]);
        if (($key === 'is_open' || $key === 'allow_student_cancel') && is_bool($data[$key])) {
            $val = $data[$key] ? '1' : '0';
        }

        if (in_array($key, ['system_name', 'school_name'], true)) {
            if ($val === '') {
                $defaults = getBrandingDefaults();
                $val = $defaults[$key] ?? $val;
            }
            if (function_exists('mb_substr')) {
                $val = mb_substr($val, 0, 120);
            } else {
                $val = substr($val, 0, 120);
            }
        }

        if (in_array($key, ['site_logo', 'site_favicon'], true)) {
            $defaults = getBrandingDefaults();
            $fallback = (string)($defaults[$key] ?? '');
            $val = normalizeBrandingAsset($val, $fallback);
            $oldValue = (string)($currentBranding[$key] ?? '');
            if ($oldValue !== '' && $oldValue !== $val) {
                deleteManagedBrandingAsset($oldValue);
            }
            $currentBranding[$key] = $val;
        }

        if (in_array($key, ['theme_primary_color', 'theme_secondary_color', 'theme_button_color', 'theme_badge_color', 'theme_progress_color'], true)) {
            $defaults = getThemeColorDefaults();
            $fallback = (string)($defaults[$key] ?? '#ff8a00');
            $val = normalizeHexColor($val, $fallback);
            $currentThemeColors[$key] = $val;
        }
        $stmt->execute([$key, $val]);
    }

    if (($input['action'] ?? '') === 'toggle' && isset($input['isOpen'])) {
        $stmt->execute(['is_open', $input['isOpen'] ? '1' : '0']);
    }

    if (isset($data['m3Count'])) {
        $stmt->execute(['m3_tables', (string)$data['m3Count']]);
    }
    if (isset($data['m6Count'])) {
        $stmt->execute(['m6_tables', (string)$data['m6Count']]);
    }

    jsonResponse(['success' => true, 'message' => 'บันทึกการตั้งค่าเรียบร้อย']);
}

    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาดในการโหลดค่าระบบ',
        'error' => $e->getMessage(),
    ], 500);
}
