<?php
/**
 * API: Get Admin Dashboard Stats
 * GET /api/admin/dashboard_stats.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied']);
    exit;
}

try {
    $pdo = getDB();

    // 1. Top 5 Popular Clubs (by % fill rate)
    // Avoid division by zero with NULLIF
    $stmtPop = $pdo->prepare("
        SELECT 
            c.id, 
            c.name, 
            COUNT(b.id) as student_count, 
            c.max_seats
        FROM clubs c
        LEFT JOIN bookings b ON c.id = b.club_id
        GROUP BY c.id
        HAVING max_seats > 0
        ORDER BY (COUNT(b.id) / c.max_seats) DESC, student_count DESC
        LIMIT 5
    ");
    $stmtPop->execute();
    $popularClubs = $stmtPop->fetchAll(PDO::FETCH_ASSOC);

    // 2. Unregistered Students Count
    // Total Students
    $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'student'");
    $stmtTotal->execute();
    $totalStudents = $stmtTotal->fetchColumn();

    // Registered Students (Unique users in bookings)
    $stmtReg = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM bookings");
    $stmtReg->execute();
    $registeredCount = $stmtReg->fetchColumn();

    $unregisteredCount = $totalStudents - $registeredCount;

    // 3. Unregistered by Level (Optional, good for heatmap)
    // This is more complex, skipping for now unless specifically requested to keep query fast.
    // Instead, let's get "Club Category" stats if available, or just simple stats.
    
    // Let's get "Seats by Level" if possible, or just send these.
    
    echo json_encode([
        'success' => true,
        'stats' => [
            'popular_clubs' => $popularClubs,
            'students' => [
                'total' => $totalStudents,
                'registered' => $registeredCount,
                'unregistered' => $unregisteredCount
            ]
        ]
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
