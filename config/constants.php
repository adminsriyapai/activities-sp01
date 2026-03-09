<?php
/**
 * ค่าคงที่ของระบบจองกิจกรรมชุมนุม
 */

declare(strict_types=1);

// Set default timezone to Thailand
date_default_timezone_set('Asia/Bangkok');

// ความจุกิจกรรมต่อรายการ
define('SEATS_PER_TABLE', 10);

// ชื่อระบบ
define('APP_NAME', 'ระบบจองกิจกรรมชุมนุม');

// Base URL (ปรับตามจริง)
define('BASE_URL', '/');

// Seat authority toggle (Redis-first booking path)
$seatAuthorityEnv = getenv('SEAT_AUTHORITY_ENABLED');
define(
    'SEAT_AUTHORITY_ENABLED',
    $seatAuthorityEnv === false || $seatAuthorityEnv === ''
        ? true
        : (bool)filter_var($seatAuthorityEnv, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
);

// Keep DB write-through enabled by default for backward compatibility.
// Set SEAT_DB_WRITE_THROUGH=false to switch to queue-only async persistence.
$seatWriteThroughEnv = getenv('SEAT_DB_WRITE_THROUGH');
define(
    'SEAT_DB_WRITE_THROUGH',
    $seatWriteThroughEnv === false || $seatWriteThroughEnv === ''
        ? true
        : (bool)filter_var($seatWriteThroughEnv, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
);

// Redis connection
define('REDIS_HOST', getenv('REDIS_HOST') ?: '127.0.0.1');
define('REDIS_PORT', (int)(getenv('REDIS_PORT') ?: 26739));
define('REDIS_PASSWORD', (string)(getenv('REDIS_PASSWORD') ?: 'ZHYDWSph65zzbjbx'));
define('REDIS_DB', (int)(getenv('REDIS_DB') ?: 0));
define('REDIS_TIMEOUT', (float)(getenv('REDIS_TIMEOUT') ?: 1.0));
define('REDIS_PREFIX', (string)(getenv('REDIS_PREFIX') ?: 'activities:'));
