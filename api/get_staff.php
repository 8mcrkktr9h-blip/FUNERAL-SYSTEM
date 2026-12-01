<?php
session_start();
require_once __DIR__ . '/../config/datastore.php';

header('Content-Type: application/json');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id || !isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false]);
    exit;
}

$ds = DataStore::getInstance();
$staff = $ds->findOne('staff', ['id' => $id]);

if ($staff) {
    echo json_encode(['success' => true, 'role' => $staff['role'], 'full_name' => $staff['full_name'] ?? $staff['username']]);
} else {
    echo json_encode(['success' => false]);
}

