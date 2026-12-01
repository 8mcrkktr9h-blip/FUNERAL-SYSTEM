<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Inventory.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../includes/rbac.php';
requirePermission('inventory', 'print');

$inventory = new Inventory();
$start = $_GET['start'] ?? null;
$end   = $_GET['end'] ?? null;
$type  = $_GET['type'] ?? 'all';

echo json_encode(['success' => true, 'report' => $inventory->generateReport($start, $end, $type)]);
