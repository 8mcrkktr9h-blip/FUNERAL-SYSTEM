<?php
/**
 * Holding finalizer — run every 15–30 minutes (see README_HOLDING_ROOM.md):
 *   php C:\xampp\htdocs\FIS_main\tools\finalize_wake_ends.php
 *
 * 1. Locks the wake end (schedules.end_finalized) of bookings a family in holding waits on, once they end
 *    within WAKE_END_LOCK_HOURS. Bookings nobody waits on are left alone.
 * 2. Confirms those families: books their chapel from the locked end + cleaning buffer and notifies staff.
 * Safe to run repeatedly. The chapel monitor (api/chapel_monitor.php) also runs it on every refresh.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run from the command line.\n");
}
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';
require_once __DIR__ . '/../classes/HoldingAssignment.php';
date_default_timezone_set('Asia/Manila');

$pdo = Database::getInstance()->getConnection();
ensureChapelScheduleSchema($pdo);
$result = (new HoldingAssignment($pdo))->runFinalizer();
echo date('Y-m-d H:i:s') . " finalized {$result['finalized']} wake end(s), confirmed {$result['confirmed']} hold(s).\n";
