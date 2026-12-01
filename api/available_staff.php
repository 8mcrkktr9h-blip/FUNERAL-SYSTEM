<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$date = $_GET['date'] ?? '';
$type = $_GET['type'] ?? 'driver'; // 'driver' | 'helper'
$excludeId = !empty($_GET['exclude_id']) ? (int)$_GET['exclude_id'] : null;

if (!$date || !in_array($type, ['driver', 'helper'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid date and type (driver|helper) are required']);
    exit;
}

$reservation = new Reservation();
echo json_encode(['success' => true, 'data' => $reservation->getAvailableStaff($date, $type, $excludeId)]);
