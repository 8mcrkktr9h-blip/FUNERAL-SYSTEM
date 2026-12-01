<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';

header('Content-Type: application/json');

$user = new User();
$user->checkRememberMe();

if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$id = $_GET['id'] ?? null;
if (!$id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Reservation ID is required']);
    exit;
}

try {
    $reservation = new Reservation();
    $res = $reservation->getById((int)$id);

    if (!$res) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Reservation not found']);
        exit;
    }

    // Field-level change history (Reservation activity log / change history feature)
    $res['history'] = $reservation->getHistory((int)$id);
    $res['is_locked'] = $reservation->isLocked((int)$id);

    echo json_encode(['success' => true, 'data' => $res]);
} catch (Exception $e) {
    http_response_code(500);
    error_log('get_reservation error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error while loading reservation', 'error' => $e->getMessage()]);
}
