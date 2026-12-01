<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Schedule.php';
require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    $db = Database::getInstance()->getConnection();
    ensureChapelScheduleSchema($db);
    $chapelId = (int)($_GET['chapel_id'] ?? 0);
    $start = parseChapelScheduleDateTime($_GET['scheduled_start'] ?? '');
    $end = parseChapelScheduleDateTime($_GET['scheduled_end'] ?? '');
    $excludeId = (int)($_GET['exclude_id'] ?? 0);
    if (!$chapelId || !$start || !$end || $end <= $start) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Select a chapel and valid start/end times.']);
        exit;
    }

    $startSql = $start->format('Y-m-d H:i:s');
    $endSql = $end->format('Y-m-d H:i:s');
    $roomStmt = $db->prepare('SELECT room_status, room_type FROM chapels WHERE id = ?');
    $roomStmt->execute([$chapelId]);
    $room = $roomStmt->fetch(PDO::FETCH_ASSOC);
    $roomAvailable = $room && Chapel::isRoomBookable($room);
    // Same overlap rules as every other chapel picker (Chapel::findConflicts).
    $schedule = new Schedule();
    $own = $excludeId ? $schedule->getById($excludeId) : null;
    // The Chapel Only form passes its own record/reservation so it doesn't collide with itself.
    $conflicts = (new Chapel())->findConflicts($chapelId, $startSql, $endSql, [
        'exclude_schedule_id' => $excludeId,
        'exclude_reservation_id' => (int)($own['reservation_id'] ?? 0) ?: (int)($_GET['exclude_reservation_id'] ?? 0),
        'exclude_registry_id' => (int)($own['registry_id'] ?? 0) ?: (int)($_GET['exclude_registry_id'] ?? 0),
    ]);
    $rows = array_map(static function ($c) {
        return [
            'client_name' => $c['family_name'] ?: 'Family',
            'scheduled_start' => $c['start_at'],
            'scheduled_end' => $c['end_at'],
            'status' => $c['source'] === 'wake' ? 'chapel only' : 'booked',
        ];
    }, $conflicts);
    $available = $roomAvailable && !$rows;

    echo json_encode([
        'success' => true,
        'available' => $available && !$rows,
        'message' => $roomAvailable ? null : 'This chapel is inactive.',
        'conflicts' => $rows,
    ]);
} catch (Throwable $e) {
    error_log('Schedule availability check failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to check chapel availability right now.']);
}
