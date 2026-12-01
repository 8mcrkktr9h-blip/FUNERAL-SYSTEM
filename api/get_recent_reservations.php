<?php
session_start();
require_once __DIR__ . '/../config/datastore.php';

header('Content-Type: application/json');

$ds = DataStore::getInstance();

$reservations = $ds->read('reservations');

// All, sort by date desc
usort($reservations, function($a, $b) {
    return strcmp($b['reservation_date'] ?? '0000-00-00', $a['reservation_date'] ?? '0000-00-00');
});


echo json_encode([
    'success' => true,
    'data' => $reservations
]);

