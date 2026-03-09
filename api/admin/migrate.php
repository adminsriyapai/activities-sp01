<?php
/**
 * API: Run database migrations
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

startSession();
requireAdmin();
requireCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method Not Allowed'], 405);
}

try {
    $pdo = getDB();

    ensureConfigTable($pdo);
    ensureCoreSchema($pdo);
    ensureAttendanceSchema($pdo);
    ensureTableLocksTable($pdo);
    ensureStudentLocksTable($pdo);

    ensureClubsTable($pdo);
    ensurePlacesTable($pdo);
    ensureClubOwnershipSchema($pdo);

    ensureStudentSchemaUpdated($pdo);
    ensureTeacherSchemaUpdated($pdo);
    ensureAcademicTermSystem($pdo);

    recalculateAllClubCapacities($pdo);

    jsonResponse([
        'success' => true,
        'message' => 'Database schema updated successfully.'
    ]);
} catch (Throwable $e) {
    error_log('Migration Error: ' . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'Migration failed: ' . $e->getMessage()
    ], 500);
}
