<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Equipment.php';
require_once __DIR__ . '/../classes/Inventory.php';
require_once __DIR__ . '/../classes/Activity.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$equipment = new Equipment();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['package_for'])) {
        echo json_encode(['success' => true, 'package_id' => $equipment->getActivePackageIdForItem((int)$_GET['package_for'])]);
        exit;
    }
    if (isset($_GET['history_for'])) {
        echo json_encode(['success' => true, 'data' => $equipment->getHistory((int)$_GET['history_for'])]);
        exit;
    }
    if (isset($_GET['packages'])) {
        echo json_encode(['success' => true, 'data' => $equipment->getMovementPackages()]);
        exit;
    }
    // All equipment currently checked out (Equipment In-and-Out History Monitoring)
    echo json_encode(['success' => true, 'data' => $equipment->getAllCheckedOut()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$token = $_POST['csrf_token'] ?? '';
if (!$user->validateCSRFToken($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

// Equipment check-out/check-in moves equipment.
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('equipment_movements', 'edit');

$staffId = $_SESSION['user_id'];
$action  = $_POST['action'] ?? '';
$id      = (int)($_POST['id'] ?? 0);
$qty     = max(1, (int)($_POST['quantity'] ?? 1));
$notes   = trim($_POST['notes'] ?? '');

if ($action === 'package_event') {
    $result = $equipment->recordPackageEvent(
        (int)($_POST['package_id'] ?? 0),
        $_POST['event_type'] ?? '',
        $staffId,
        $_POST['location'] ?? ''
    );
    if (!$result['success']) http_response_code(400);
    if ($result['success']) {
        Activity::log('inventory', 'Equipment package #' . (int)($_POST['package_id'] ?? 0) . ' ' . ($result['message'] ?? 'updated'));
    }
    echo json_encode($result);
    exit;
}

if (!$id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Item ID is required']);
    exit;
}

try {
    $inventory = new Inventory();
    $item = $inventory->getById($id);
    if (!$item) throw new Exception('Item not found');

    if (in_array($action, ['checkout', 'checkin'], true)) {
        $packageId = $equipment->getActivePackageIdForItem($id);
        if ($packageId > 0) {
            throw new Exception('This item belongs to active equipment package #' . $packageId . '. Update it through Equipment Movement Packages.');
        }
    }

    if ($action === 'checkout') {
        if ($equipment->isCheckedOut($id)) {
            throw new Exception('This equipment is already checked out. Check it in first.');
        }
        $reservationId = !empty($_POST['reservation_id']) ? (int)$_POST['reservation_id'] : null;
        $ok = $equipment->checkOut($id, $qty, $staffId, $reservationId, $notes ?: null);
        if ($ok) Activity::log('inventory', "Checked out {$qty} unit(s) of {$item['item_name']}");
        echo json_encode(['success' => $ok, 'message' => $ok ? 'Equipment checked out' : 'Failed to check out equipment']);
        exit;
    }

    if ($action === 'checkin') {
        $ok = $equipment->checkIn($id, $qty, $staffId, $notes ?: null);
        if ($ok) Activity::log('inventory', "Checked in {$qty} unit(s) of {$item['item_name']}");
        echo json_encode(['success' => $ok, 'message' => $ok ? 'Equipment checked in' : 'Failed to check in equipment']);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action']);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
