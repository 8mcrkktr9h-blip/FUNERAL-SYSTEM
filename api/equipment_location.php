<?php
/**
 * GET api/equipment_location.php?registry_id=123
 * The equipment location of a transaction (deceased_registry row): the venue from its interment record,
 * any override, and the active rooms for the override form. Read-only; changes are POSTed to
 * pages/equipment_movements.php (action=change_location) with a CSRF token.
 */
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';
require_once __DIR__ . '/../includes/equipment_tracking.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function equipmentLocationJson($status, array $payload) {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

$user = new User();
if (!$user->isLoggedIn()) {
    equipmentLocationJson(401, ['success' => false, 'message' => 'Unauthorized']);
}
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('equipment_movements', 'view');

$registryId = filter_var($_GET['registry_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$registryId) {
    equipmentLocationJson(400, ['success' => false, 'message' => 'A valid registry_id is required.']);
}

try {
    $pdo = Database::getInstance()->getConnection();
    ensureEquipmentMovementTable($pdo); // also ensures the tracking columns/table
    $location = resolveEquipmentLocation($pdo, $registryId);
    if ($location === null) {
        equipmentLocationJson(404, ['success' => false, 'message' => 'Deceased record not found.']);
    }
    equipmentLocationJson(200, [
        'success' => true,
        'registry_id' => $registryId,
        'location' => $location,
        'label' => equipmentLocationLabel($location),
        'rooms' => getEquipmentLocations($pdo),
        'branch_address' => getBranchAddress($pdo),
        'registry_url' => 'deceased_registry.php?id=' . $registryId,
    ]);
} catch (Throwable $e) {
    error_log('equipment_location API: ' . $e->getMessage());
    equipmentLocationJson(500, ['success' => false, 'message' => 'Could not load the equipment location.']);
}
