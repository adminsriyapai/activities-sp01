<?php
/**
 * Public branding asset endpoint
 * GET /api/branding_asset.php?type=logo|favicon
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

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

function outputFallbackLogo(): void
{
    $fallback = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'SP_LOGO-1536x1536-1.png';
    if (is_file($fallback)) {
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=3600');
        header('Content-Length: ' . filesize($fallback));
        readfile($fallback);
        exit;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Asset not found';
    exit;
}

try {
    $type = strtolower(trim((string)($_GET['type'] ?? '')));
    if (!in_array($type, ['logo', 'favicon'], true)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Invalid asset type';
        exit;
    }

    $pdo = getDB();
    ensureBrandingAssetsTable($pdo);

    $stmt = $pdo->prepare("
        SELECT mime_type, image_data, UNIX_TIMESTAMP(updated_at) AS updated_ts
        FROM branding_assets
        WHERE asset_key = ?
        LIMIT 1
    ");
    $stmt->execute([$type]);
    $asset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$asset || !isset($asset['image_data'])) {
        outputFallbackLogo();
    }

    $mime = strtolower((string)($asset['mime_type'] ?? 'image/png'));
    if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
        $mime = 'image/png';
    }
    $binary = (string)$asset['image_data'];
    if ($binary === '') {
        outputFallbackLogo();
    }

    $etag = '"' . sha1((string)($asset['updated_ts'] ?? '') . ':' . strlen($binary)) . '"';
    $ifNoneMatch = (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
    if ($ifNoneMatch !== '' && trim($ifNoneMatch) === $etag) {
        http_response_code(304);
        header('ETag: ' . $etag);
        exit;
    }

    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=86400');
    header('ETag: ' . $etag);
    header('Content-Length: ' . strlen($binary));
    echo $binary;
} catch (Throwable $e) {
    outputFallbackLogo();
}

