<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Inventory.php';
require_once __DIR__ . '/../classes/Activity.php';
require_once __DIR__ . '/../classes/ChangeApprovalRequest.php';

header('Content-Type: application/json');

// Auth check
$user = new User();
if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Catch PHP errors as JSON
set_error_handler(function($errno, $errstr) {
    echo json_encode(['success' => false, 'message' => "PHP Error: $errstr"]);
    exit;
});

try {
    $inventory = new Inventory();
    $method    = $_SERVER['REQUEST_METHOD'];
    $staffId   = $_SESSION['user_id'] ?? null;

    // Parse JSON or FormData
    $input = [];
    $raw   = file_get_contents('php://input');
    if ($raw && ($decoded = json_decode($raw, true)) && is_array($decoded)) {
        $input = $decoded;
    } else {
        $input = $_POST;
    }

    $action = $input['action'] ?? $_GET['action'] ?? '';
    if ($method === 'POST' && in_array($action, ['update', 'delete', 'set_reorder_level'], true)
        && !$user->validateCSRFToken($input['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token. Refresh the page and try again.']);
        exit;
    }
    // Per-user permissions on top of the role checks below. Reads stay open: other pages list inventory too.
    require_once __DIR__ . '/../includes/rbac.php';
    $inventoryPermission = ['create' => 'create', 'update' => 'edit', 'set_reorder_level' => 'edit', 'delete' => 'delete'][$action] ?? null;
    if ($method === 'POST' && $inventoryPermission) requirePermission('inventory', $inventoryPermission);

    $canApproveChanges = $user->isAdmin() || $user->isHeadManager();
    $canRequestChanges = $user->isOfficeStaff();
    if (in_array($action, ['update', 'delete', 'set_reorder_level'], true)
        && !$canApproveChanges && !$canRequestChanges) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You do not have permission to edit inventory records.']);
        exit;
    }

    // ── CREATE ────────────────────────────────────────────────────────────
    if ($method === 'POST' && $action === 'create') {
        $item_name     = trim($input['item_name']     ?? '');
        $category      = trim($input['category']      ?? '');
        $item_type     = $input['item_type'] ?? 'consumable';
        $sku           = trim($input['sku'] ?? '');
        $minimum_stock = (int)($input['minimum_stock'] ?? 0);
        $supplier      = trim($input['supplier']      ?? '');
        $last_restocked = !empty($input['last_restocked']) ? $input['last_restocked'] : null;

        // Required-field / automatic checking (Digital Inventory Entry feature)
        if (!$item_name || !$category) {
            echo json_encode(['success' => false, 'message' => 'Item name and category are required.']);
            exit;
        }
        if ($minimum_stock < 0) {
            echo json_encode(['success' => false, 'message' => 'Reorder level cannot be negative.']);
            exit;
        }
        if (!in_array($item_type, ['consumable', 'non_consumable'], true)) {
            echo json_encode(['success' => false, 'message' => 'Choose Consumable or Non-Consumable.']);
            exit;
        }

        $casket_type = null;
        if (strcasecmp($category, 'Casket') === 0) {
            $casket_type = trim((string)($input['casket_type'] ?? ''));
            if (!in_array($casket_type, ['Wood', 'Metal'], true)) {
                echo json_encode(['success' => false, 'message' => 'Please select Wood or Metal for the casket type.']);
                exit;
            }
        }

        // Item Type UI only has Consumable / Non-Consumable. Casket is a category.
        // Keep the legacy 'casket' DB type to preserve existing casket stock workflows.
        if (strcasecmp($category, 'Casket') === 0 && $item_type === 'non_consumable') {
            $item_type = 'casket';
        } elseif ($item_type === 'non_consumable') {
            $item_type = 'equipment';
        }

        // Duplicate detection to prevent double-encoding the same item
        $dup = $inventory->findDuplicate($item_name, $category);
        if ($dup) {
            echo json_encode(['success' => false, 'message' => "\"$item_name\" already exists in \"$category\" (item #{$dup['id']}). Edit that item or restock it instead of creating a duplicate."]);
            exit;
        }

        $ok = $inventory->create([
            'item_name' => $item_name,
            'category' => $category,
            'casket_type' => $casket_type,
            'item_type' => $item_type,
            'sku' => $sku ?: null,
            'quantity' => 0,
            'minimum_stock' => $minimum_stock,
            'supplier' => $supplier,
            'last_restocked' => $last_restocked
        ], $staffId);

        if ($ok) {
            $actorName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff';
            Activity::log('inventory', $actorName . ' added inventory item: ' . $item_name, $staffId);
            echo json_encode(['success' => true, 'message' => 'Item added successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to add item.']);
        }
        exit;
    }

    // ── UPDATE ────────────────────────────────────────────────────────────
    if ($method === 'POST' && $action === 'update') {
        $id            = (int)($input['id'] ?? 0);
        $item_name     = trim($input['item_name']     ?? '');
        $category      = trim($input['category']      ?? '');
        $item_type     = $input['item_type'] ?? null;
        $sku           = array_key_exists('sku', $input) ? trim($input['sku']) : null;
        $supplier      = trim($input['supplier']      ?? '');
        $existingItem  = $inventory->getById($id);
        $minimum_stock = isset($input['minimum_stock']) ? (int)$input['minimum_stock'] : (int)($existingItem['minimum_stock'] ?? 0);

        if (!$id || !$item_name || !$category) {
            echo json_encode(['success' => false, 'message' => 'ID, item name and category are required.']);
            exit;
        }
        if ($minimum_stock < 0) {
            echo json_encode(['success' => false, 'message' => 'Reorder level cannot be negative.']);
            exit;
        }

        $casket_type = null;
        if (strcasecmp($category, 'Casket') === 0) {
            $casket_type = trim((string)($input['casket_type'] ?? ''));
            if (!in_array($casket_type, ['Wood', 'Metal'], true)) {
                echo json_encode(['success' => false, 'message' => 'Please select Wood or Metal for the casket type.']);
                exit;
            }
        }

        $dup = $inventory->findDuplicate($item_name, $category, $id);
        if ($dup) {
            echo json_encode(['success' => false, 'message' => "Another item (#{$dup['id']}) already uses this name and category."]);
            exit;
        }

        if (!in_array($item_type, ['consumable', 'non_consumable'], true)) {
            echo json_encode(['success' => false, 'message' => 'Choose Consumable or Non-Consumable.']);
            exit;
        }
        // Category controls grouping; retain internal casket type for stock logic.
        if (strcasecmp($category, 'Casket') === 0 && $item_type === 'non_consumable') {
            $item_type = 'casket';
        } elseif ($item_type === 'non_consumable') {
            $item_type = 'equipment';
        } elseif ($item_type === 'consumable') {
            $item_type = 'consumable';
        } else {
            $item_type = $existingItem['item_type'] ?? 'consumable';
        }

        $updateData = [
            'item_name' => $item_name,
            'category' => $category,
            'casket_type' => $casket_type,
            'item_type' => $item_type,
            'sku' => $sku,
            'minimum_stock' => $minimum_stock,
            'supplier' => $supplier,
        ];

        if ($canRequestChanges && !$canApproveChanges) {
            $requestId = (new ChangeApprovalRequest())->create('inventory', 'update', $id, $updateData, (int)$staffId);
            echo json_encode(['success' => true, 'pending_approval' => true, 'request_id' => $requestId, 'message' => 'Inventory edit submitted for Admin or Head Manager approval.']);
            exit;
        }

        $ok = $inventory->update($id, $updateData, $staffId);

        if ($ok) {
            $actorName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff';
            Activity::log('inventory', $actorName . ' updated inventory item: ' . $item_name, $staffId);
            echo json_encode(['success' => true, 'message' => 'Item updated successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update.']);
        }
        exit;
    }

    // ── SET REORDER LEVEL ONLY ─────────────────────────────────────────────
    if ($method === 'POST' && $action === 'set_reorder_level') {
        $id = (int)($input['id'] ?? 0);
        $minimum_stock = (int)($input['minimum_stock'] ?? 0);

        if (!$id) {
            echo json_encode(['success' => false, 'message' => 'Item ID is required.']);
            exit;
        }
        if ($minimum_stock < 0) {
            echo json_encode(['success' => false, 'message' => 'Reorder level cannot be negative.']);
            exit;
        }

        if ($canRequestChanges && !$canApproveChanges) {
            $item = $inventory->getById($id);
            if (!$item) {
                echo json_encode(['success' => false, 'message' => 'Item not found']);
                exit;
            }
            $requestId = (new ChangeApprovalRequest())->create('inventory', 'update', $id, [
                'reorder_level_only' => true,
                'minimum_stock' => $minimum_stock,
            ], (int)$staffId);
            echo json_encode(['success' => true, 'pending_approval' => true, 'request_id' => $requestId, 'message' => 'Inventory reorder-level change submitted for approval.']);
            exit;
        }

        $result = $inventory->setReorderLevel($id, $minimum_stock, $staffId);
        if ($result['success']) {
            $actorName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff';
            Activity::log('inventory', $actorName . ' updated reorder level for item #' . $id . ' to ' . $minimum_stock, $staffId);
        }
        echo json_encode($result);
        exit;
    }

    // ── DELETE ────────────────────────────────────────────────────────────
    if ($method === 'POST' && $action === 'delete') {
        $id = (int)($input['id'] ?? 0);

        if (!$id) {
            echo json_encode(['success' => false, 'message' => 'Invalid item ID.']);
            exit;
        }

        $item = $inventory->getById($id);
        $itemName = $item['item_name'] ?? ('Item #' . $id);

        if ($canRequestChanges && !$canApproveChanges) {
            $requestId = (new ChangeApprovalRequest())->create('inventory', 'delete', $id, [], (int)$staffId);
            echo json_encode(['success' => true, 'pending_approval' => true, 'request_id' => $requestId, 'message' => 'Inventory deletion submitted for Admin or Head Manager approval.']);
            exit;
        }

        $ok = $inventory->delete($id, $staffId);

        if ($ok) {
            $actorName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff';
            Activity::log('inventory', $actorName . ' deleted inventory item: ' . $itemName, $staffId);
            echo json_encode(['success' => true, 'message' => 'Item deleted.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete.']);
        }
        exit;
    }

    // ── GET history for one item (audit trail) ─────────────────────────────
    if ($method === 'GET' && isset($_GET['history_for'])) {
        $id = (int)$_GET['history_for'];
        $start = $_GET['start'] ?? null;
        $end = $_GET['end'] ?? null;
        $type = strtolower((string)($_GET['type'] ?? 'all'));
        if (!in_array($type, ['all', 'reorder', 'stock_in', 'stock_out'], true)) {
            $type = 'all';
        }
        echo json_encode(['success' => true, 'data' => $inventory->getHistory($id, 500, $start, $end, $type)]);
        exit;
    }

    // ── GET single item (for edit modal pre-fill) ─────────────────────────
    if ($method === 'GET' && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $item = $inventory->getById($id);
        if ($item) {
            echo json_encode(['success' => true, 'data' => $item]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Item not found.']);
        }
        exit;
    }

    // ── GET all items ─────────────────────────────────────────────────────
    if ($method === 'GET') {
        echo json_encode(['success' => true, 'data' => $inventory->getAll()]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Invalid request.']);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
