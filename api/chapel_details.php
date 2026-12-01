<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';

header('Content-Type: application/json');
date_default_timezone_set('Asia/Manila');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$chapelId = (int)($_GET['chapel_id'] ?? 0);
if ($chapelId < 1) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'A valid chapel is required.']);
    exit;
}

try {
    ensureChapelScheduleSchema(Database::getInstance()->getConnection());
    $chapel = null;
    foreach ((new Chapel())->getAll() as $room) {
        if ((int)$room['id'] === $chapelId) {
            $chapel = $room;
            break;
        }
    }
    if (!$chapel) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Chapel not found.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'server_now' => date(DATE_ATOM),
        'timezone' => 'Asia/Manila',
        'data' => [
            'id' => (int)$chapel['id'],
            'name' => $chapel['name'],
            'status' => $chapel['status'],
            'card_status' => $chapel['card']['status'] ?? 'available',
            'card_label' => $chapel['card']['label'] ?? 'Available',
            'card_note' => $chapel['card']['note'] ?? null,
            // The booking the card shows (occupied / reserved-now / starting within 24h).
            'card_schedule' => $chapel['card']['schedule'] ?? null,
            'room_status' => $chapel['room_status'] ?? 'Active',
            'active_schedule' => $chapel['active_schedule'] ?? null,
            'next_schedule' => $chapel['next_schedule'] ?? null,
            'last_schedule' => $chapel['last_schedule'] ?? null,
            'next_available' => $chapel['next_available'] ?? null,
        ],
    ]);
} catch (Throwable $e) {
    error_log('Chapel detail lookup failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load chapel details right now.']);
}
