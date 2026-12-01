<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Inventory.php';
require_once __DIR__ . '/../classes/Activity.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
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

// Stock in/out, reorder and adjustments change existing items.
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('inventory', 'edit');

$inventory = new Inventory();
$staffId   = $_SESSION['user_id'];
$action    = $_POST['action'] ?? '';
$id        = (int)($_POST['id'] ?? 0);
$qty       = (int)($_POST['quantity'] ?? 0);
$notes     = trim($_POST['notes'] ?? '');

if (!$id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Item ID is required']);
    exit;
}

try {
    switch ($action) {
        case 'reorder':
            $supplier = trim($_POST['supplier'] ?? '');
            $minimumStock = isset($_POST['minimum_stock']) ? (int)$_POST['minimum_stock'] : null;
            $result = $inventory->recordReorder($id, $qty, $supplier, $notes, $minimumStock, $staffId);
            if ($result['success']) {
                Activity::log('inventory', "Ordered {$qty} unit(s) of item #{$id}" . ($supplier !== '' ? " from {$supplier}" : ''));
            }
            echo json_encode($result);
            break;

        case 'release':
        case 'stock_out':
            // Automatic Stock Deduction: deduct on item release/usage, optionally tied to a reservation
            $reservationId = !empty($_POST['reservation_id']) ? (int)$_POST['reservation_id'] : null;
            $result = $inventory->release($id, $qty, $staffId, $reservationId, $notes ?: null);
            if ($result['success']) {
                Activity::log('inventory', "Released {$qty} unit(s) of item #{$id}" . ($reservationId ? " for reservation #{$reservationId}" : ''));
            }
            echo json_encode($result);
            break;

        case 'restock':
        case 'stock_in':
        case 'restock_supplier':
            $supplier = trim($_POST['supplier'] ?? '');
            $reorderLevel = isset($_POST['minimum_stock']) ? (int)$_POST['minimum_stock'] : null;
            if ($qty < 1) {
                throw new Exception('Quantity to add must be at least 1.');
            }
            if (in_array($action, ['stock_in', 'restock', 'restock_supplier'], true) && $supplier === '') {
                throw new Exception('Supplier name is required before adding stock.');
            }
            $ok = $inventory->restock($id, $qty, $staffId, $notes ?: null, $supplier);
            if ($ok) {
                $metadataUpdated = $inventory->updateStockMetadata($id, $supplier !== '' ? $supplier : null, $reorderLevel, $staffId);
                if ($metadataUpdated || $supplier === '' && $reorderLevel === null) {
                    Activity::log('inventory', "Restocked {$qty} unit(s) of item #{$id}" . ($supplier !== '' ? " from {$supplier}" : ''));
                }
            }
            $updatedItem = $ok ? $inventory->getById($id) : null;
            echo json_encode([
                'success' => $ok,
                'message' => $ok ? 'Stock restocked' : 'Failed to restock',
                'quantity_added' => $ok ? $qty : 0,
                'new_quantity' => $updatedItem['quantity'] ?? null
            ]);
            break;

        case 'adjust':
            // Damaged Item Reporting and Adjustment Management
            $reason = $_POST['reason'] ?? 'correction'; // damaged | lost | found | correction
            $delta  = (int)($_POST['delta'] ?? 0);
            if (!in_array($reason, ['damaged', 'lost', 'found', 'correction'], true)) {
                throw new Exception('Invalid adjustment reason');
            }
            if ($delta === 0) {
                throw new Exception('Adjustment amount cannot be zero');
            }
            $result = $inventory->adjust($id, $delta, $reason, $staffId, $notes ?: null);
            if ($result['success']) {
                Activity::log('inventory', ucfirst($reason) . " adjustment of {$delta} on item #{$id}" . ($notes ? " — {$notes}" : ''));
            }
            echo json_encode($result);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action']);
    }
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
