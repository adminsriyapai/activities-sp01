<?php
/**
 * Queue worker for persisting booking events from Redis to DB.
 *
 * Usage:
 *   php worker/booking_worker.php
 *   php worker/booking_worker.php --once
 *   php worker/booking_worker.php --max=500 --sleep=200
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/seat_authority.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This worker must run from CLI.\n");
    exit(1);
}

$options = getopt('', ['once', 'max::', 'sleep::']);
$once = array_key_exists('once', $options);
$max = isset($options['max']) ? max(0, (int)$options['max']) : 0;
$sleepMs = isset($options['sleep']) ? max(50, (int)$options['sleep']) : 250;

$pdo = getDB();
$redis = getSeatRedis();
if (!$redis || !ensureSeatAuthorityReady($pdo, $redis)) {
    fwrite(STDERR, "Redis seat authority is not available.\n");
    exit(1);
}

$processed = 0;
$idleRounds = 0;

while (true) {
    $event = seatAuthorityPopEvent($redis);
    if ($event === null) {
        $idleRounds++;
        if ($once || ($max > 0 && $processed >= $max)) {
            break;
        }
        if ($idleRounds >= 4 && $processed > 0) {
            break;
        }
        usleep($sleepMs * 1000);
        continue;
    }

    $idleRounds = 0;

    try {
        persistSeatEventToDatabase($pdo, $event);
        $processed++;
    } catch (Throwable $e) {
        // Put back to queue head for retry and avoid event loss.
        $raw = json_encode($event, JSON_UNESCAPED_UNICODE);
        if ($raw !== false) {
            $redis->lPush(seatKey('booking:events'), $raw);
        }
        fwrite(STDERR, '[worker] DB write failed: ' . $e->getMessage() . "\n");

        if ($once) {
            exit(1);
        }
        usleep($sleepMs * 1000);
    }

    if ($once || ($max > 0 && $processed >= $max)) {
        break;
    }
}

fwrite(STDOUT, "[worker] done. processed={$processed}\n");
exit(0);
