<?php
/**
 * API: System Config
 * GET /api/config.php
 * — คืนค่า System Config (JSON)
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDB();
// Ensure config table exists (calls ensureConfigTable implicitly usually via getSystemConfig? No, separated)
// But getSystemConfig relies on table existing.
ensureConfigTable($pdo);

$config = getSystemConfig($pdo);
$branding = getBrandingConfig($config);
$themeColors = getThemeColorConfig($config);

// Add is_open boolean
$config['is_open'] = (bool)($config['is_open'] ?? true);

// Add teacher_mode boolean?
// ...

jsonResponse([
    'success' => true,
    'config' => $config,
    'branding' => $branding,
    'theme_colors' => $themeColors
]);
