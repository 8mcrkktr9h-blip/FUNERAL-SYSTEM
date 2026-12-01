<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

try {
    $db = Database::getInstance()->getConnection();
    // Quick test query
    $stmt = $db->prepare('SELECT COUNT(*) AS cnt FROM `reservations`');
    $stmt->execute();
    $count = $stmt->fetch(PDO::FETCH_ASSOC);

    // Fetch one reservation sample
    $stmt2 = $db->prepare('SELECT * FROM `reservations` LIMIT 1');
    $stmt2->execute();
    $sample = $stmt2->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'reservations_count' => $count['cnt'], 'sample' => $sample]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'DB connection/query failed', 'error' => $e->getMessage()]);
}
