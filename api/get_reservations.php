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

$reservation = new Reservation();

// Get filters from query parameters
$filters = [];
if (isset($_GET['status']) && $_GET['status'] !== 'all') {
    $filters['status'] = $_GET['status'];
}
if (isset($_GET['service_type_id']) && $_GET['service_type_id'] !== 'all') {
    $filters['service_type_id'] = $_GET['service_type_id'];
}
if (isset($_GET['search'])) {
    $filters['search'] = $_GET['search'];
}
if (isset($_GET['date_from'])) {
    $filters['date_from'] = $_GET['date_from'];
}
if (isset($_GET['date_to'])) {
    $filters['date_to'] = $_GET['date_to'];
}

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : ITEMS_PER_PAGE;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$reservations = $reservation->getAll($filters, $limit, $offset);

echo json_encode([
    'success' => true,
    'data' => $reservations,
    'page' => $page,
    'limit' => $limit
]);
