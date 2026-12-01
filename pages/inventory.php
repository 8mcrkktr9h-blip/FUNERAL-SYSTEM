<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';
require_once __DIR__ . '/../classes/Inventory.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$inventory  = new Inventory();
$isAdmin = $user->isAdmin();
$canEditInventory = $isAdmin || $user->isHeadManager() || $user->isOfficeStaff();
$reservation = new Reservation();

$inventoryItems = $inventory->getAll();
if (!is_array($inventoryItems)) $inventoryItems = [];
$lowStockItems  = $inventory->getLowStockItems();
if (!is_array($lowStockItems)) $lowStockItems = [];

$totalInventory = count($inventoryItems);
$lowStockCount  = count($lowStockItems);
$activeReservations = $reservation->getActiveCount();

// UI has two inventory types; preserve legacy database casket type for downstream stock workflows.
function fisInventoryIsNonConsumable($item) {
    $type = strtolower(trim((string)($item['item_type'] ?? 'consumable')));
    return in_array($type, ['equipment', 'casket', 'non_consumable'], true);
}

// Non-consumable inventory = items where item_type = 'equipment'
$nonConsumableItems = array_values(array_filter($inventoryItems, function ($item) {
    return fisInventoryIsNonConsumable($item);
}));
$nonConsumableCount = count($nonConsumableItems);
$borrowedEquipmentQuantities = [];
try {
    $tableExists = Database::getInstance()->getConnection()
        ->query("SHOW TABLES LIKE 'equipment_movements'")
        ->fetchColumn();
    if ($tableExists) {
        $borrowedStmt = Database::getInstance()->getConnection()->query("
            SELECT inventory_id, SUM(quantity) AS borrowed_quantity
            FROM equipment_movements
            WHERE status <> 'returned'
            GROUP BY inventory_id
        ");
        foreach ($borrowedStmt->fetchAll(PDO::FETCH_ASSOC) as $borrowedItem) {
            $borrowedEquipmentQuantities[(int)$borrowedItem['inventory_id']] = (int)$borrowedItem['borrowed_quantity'];
        }
    }
} catch (Throwable $e) {
    error_log('Inventory borrowed equipment summary failed: ' . $e->getMessage());
}

// Optional unit registry: display individual control numbers without altering stock.
$equipmentUnitMap = [];
try {
    $pdoUnits = Database::getInstance()->getConnection();
    if ($pdoUnits->query("SHOW TABLES LIKE 'inventory_equipment_units'")->fetchColumn()) {
        $stmtUnits = $pdoUnits->query("SELECT inventory_item_id, control_number, unit_status FROM inventory_equipment_units ORDER BY control_number");
        foreach ($stmtUnits->fetchAll(PDO::FETCH_ASSOC) as $unit) {
            $equipmentUnitMap[(int)$unit['inventory_item_id']][] = [
                'control_number' => $unit['control_number'], 'status' => $unit['unit_status']
            ];
        }
    }
} catch (Throwable $e) {
    error_log('Equipment unit registry unavailable: ' . $e->getMessage());
}

// Categories
$categories = ['Casket' => ['count' => 0]];
foreach ($inventoryItems as $it) {
    $cat = $it['category'] ?? 'Uncategorized';
    if (!isset($categories[$cat])) $categories[$cat] = ['count' => 0];
    $categories[$cat]['count']++;
}
$categoryCount = count($categories);

// Filters
// Separate inventory views without changing existing inventory records.
$inventorySection = $_GET['section'] ?? 'consumable';
if (!in_array($inventorySection, ['all', 'consumable', 'non_consumable'], true)) $inventorySection = 'all';
$consumableCount = count(array_filter($inventoryItems, function ($item) {
    return !fisInventoryIsNonConsumable($item);
}));
$filterCat      = $_GET['category']    ?? 'all';
$filterStock    = $_GET['stock_level'] ?? 'all';
$filterType     = $_GET['item_type']   ?? 'all';
$sortBy         = $_GET['sort']        ?? 'name';
$searchQ        = trim($_GET['search'] ?? '');

$filtered = $inventoryItems;
if ($inventorySection === 'consumable') {
    $filtered = array_filter($filtered, function($i) { return !fisInventoryIsNonConsumable($i); });
} elseif ($inventorySection === 'non_consumable') {
    $filtered = array_filter($filtered, function($i) { return fisInventoryIsNonConsumable($i); });
}
if ($filterCat !== 'all') {
    $filtered = array_filter($filtered, function($i) use ($filterCat) { return ($i['category'] ?? '') === $filterCat; });
}
if ($filterType !== 'all') {
    $filtered = array_filter($filtered, function($i) use ($filterType) { return $filterType === 'non_consumable' ? fisInventoryIsNonConsumable($i) : !fisInventoryIsNonConsumable($i); });
}
if ($filterStock === 'low') {
    $filtered = array_filter($filtered, function($i) { return (int)($i['available_quantity'] ?? $i['quantity'] ?? 0) <= (int)($i['minimum_stock'] ?? 0); });
} elseif ($filterStock === 'out') {
    $filtered = array_filter($filtered, function($i) { return (int)($i['available_quantity'] ?? $i['quantity'] ?? 0) === 0; });
}
if ($searchQ !== '') {
    $filtered = array_filter($filtered, function($i) use ($searchQ) {
        return stripos($i['item_name'] ?? '', $searchQ) !== false || stripos($i['category'] ?? '', $searchQ) !== false;
    });
}
$filtered = array_values($filtered);
usort($filtered, function($a, $b) use ($sortBy) {
    if ($sortBy === 'quantity') return (int)($a['available_quantity'] ?? $a['quantity'] ?? 0) - (int)($b['available_quantity'] ?? $b['quantity'] ?? 0);
    return strcmp($a['item_name'] ?? '', $b['item_name'] ?? '');
});

// Pagination
$inventoryPerPage   = 10;
$inventoryTotal     = count($filtered);
$inventoryPageCount = max(1, (int)ceil($inventoryTotal / $inventoryPerPage));
$inventoryPage      = min($inventoryPageCount, max(1, (int)($_GET['page'] ?? 1)));
$inventoryOffset    = ($inventoryPage - 1) * $inventoryPerPage;
$filtered = array_slice($filtered, $inventoryOffset, $inventoryPerPage);
$inventoryPageUrl = function ($page) {
    return '?' . http_build_query(array_merge($_GET, ['page' => $page]));
};

// Category dot colors
$catColors = ['#3b82f6','#22c55e','#a855f7','#f59e0b','#ef4444','#06b6d4','#ec4899'];

$currentPage = 'inventory';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container">
    <div class="page-header">
        <div style="display:flex;align-items:center;justify-content:space-between;width:100%;gap:16px;">
            <div>
                <div class="page-eyebrow"><?php echo date('l, F j'); ?></div>
                <h2>Inventory Management</h2>
            </div>
            <div style="display:flex;gap:10px;align-items:center;">
                <button class="inv-btn inv-btn-green<?php echo permHide('inventory', 'create'); ?>" onclick="openInventoryAddModal()">
                    + Register Product
                </button>
                <button class="inv-btn inv-btn-outline" onclick="openModal('categoryModal')">
                    + Add Category
                </button>
            </div>
        </div>
    </div>

    <!-- Inventory section tabs: separate consumable and non-consumable stock -->
    <nav class="inventory-section-tabs" aria-label="Inventory sections">
        <a class="inventory-section-tab <?php echo $inventorySection === 'consumable' ? 'selected' : ''; ?>" href="?section=consumable">Consumable <span><?php echo $consumableCount; ?></span></a>
        <a class="inventory-section-tab <?php echo $inventorySection === 'non_consumable' ? 'selected' : ''; ?>" href="?section=non_consumable">Non-Consumable <span><?php echo $nonConsumableCount; ?></span></a>
    </nav>
    <?php if ($inventorySection === 'non_consumable'): ?>
        <div style="margin:10px 0 14px;"><a class="inv-btn-sm inv-btn-outline-sm" href="equipment_movements.php">Equipment Movements / Check In / Check Out</a></div>
    <?php endif; ?>

    <!-- View toggle + Filters -->
    <div class="inv-toolbar">
        <div class="inv-view-toggle">
            <button class="inv-view-btn active" id="btnTable" onclick="setView('table')">Table View</button>
            <button class="inv-view-btn" id="btnCard" onclick="setView('card')">Card View</button>
        </div>
    </div>

    <div class="inv-filter-bar">
        <div class="inv-filter-group">
            <label>Category</label>
            <select class="inv-select" onchange="applyFilters()" id="fCat">
                <option value="all">All Categories</option>
                <?php foreach (array_keys($categories) as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $filterCat === $cat ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="inv-filter-group">
            <label>Stock Level</label>
            <select class="inv-select" onchange="applyFilters()" id="fStock">
                <option value="all" <?php echo $filterStock === 'all' ? 'selected' : ''; ?>>All Stock Levels</option>
                <option value="low" <?php echo $filterStock === 'low' ? 'selected' : ''; ?>>Low Stock</option>
                <option value="out" <?php echo $filterStock === 'out' ? 'selected' : ''; ?>>Out of Stock</option>
            </select>
        </div>
        <div class="inv-filter-group">
            <label>Item Type</label>
            <select class="inv-select" onchange="applyFilters()" id="fType">
                <option value="all" <?php echo ($_GET['item_type'] ?? 'all') === 'all' ? 'selected' : ''; ?>>All Types</option>
                <option value="consumable" <?php echo ($_GET['item_type'] ?? '') === 'consumable' ? 'selected' : ''; ?>>Consumable</option>
                <option value="non_consumable" <?php echo ($_GET['item_type'] ?? '') === 'non_consumable' ? 'selected' : ''; ?>>Non-Consumable</option>
            </select>
        </div>
        <div class="inv-filter-group">
            <label>Sort By</label>
            <select class="inv-select" onchange="applyFilters()" id="fSort">
                <option value="name"     <?php echo $sortBy === 'name'     ? 'selected' : ''; ?>>Name (A-Z)</option>
                <option value="quantity" <?php echo $sortBy === 'quantity' ? 'selected' : ''; ?>>Stock Level</option>
            </select>
        </div>
    </div>

    <!-- Main content: table left, sidebar right -->
    <div class="inv-main-layout">

        <!-- LEFT: Inventory Items -->
        <div class="inv-left">
            <div class="inv-card">
                <div class="inv-card-header">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span class="inv-card-title"><?php echo $inventorySection === 'consumable' ? 'Consumable Items' : ($inventorySection === 'non_consumable' ? 'Non-Consumable Items' : 'Inventory Items'); ?></span>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <button class="inv-btn-sm inv-btn-outline-sm" onclick="location.reload()">
                            🔄 Refresh
                        </button>
                    </div>
                </div>

                <!-- TABLE VIEW -->
                <div id="viewTable">
                    <div class="inv-table-wrap">
                        <table class="inv-table">
                            <thead>
                                <tr>
                                    <th>Item Name</th>
                                    <th>Category</th>
                                    <th>Stock Level</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($filtered)): ?>
                                    <tr><td colspan="4" style="text-align:center;color:#888;padding:24px;">No items found</td></tr>
                                <?php else: ?>
                                <?php foreach ($filtered as $item):
                                    $qty    = (int)($item['available_quantity'] ?? $item['quantity'] ?? 0);
                                    $borrowedQty = ($item['item_type'] ?? '') === 'equipment'
                                        ? ($borrowedEquipmentQuantities[(int)$item['id']] ?? 0)
                                        : 0;
                                    $totalQty = $qty + $borrowedQty;
                                    $minStk = (int)($item['minimum_stock'] ?? 0);
                                    $price  = (float)($item['unit_price'] ?? $item['price'] ?? 0);
                                    $sku    = $item['sku'] ?? '';
                                    $jsItemName = json_encode($item['item_name'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                                    $jsItemNameAttr = htmlspecialchars($jsItemName, ENT_QUOTES, 'UTF-8');
                                    $isLow  = $qty <= $minStk && $qty > 0;
                                    $isOut  = $qty === 0;
                                    $stkCls = $isOut ? 'stk-out' : ($isLow ? 'stk-low' : ($qty > $minStk * 3 ? 'stk-ok' : 'stk-warn'));
                                ?>
                                <tr>
                                    <td>
                                        <div class="inv-item-name"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                        <?php if ($sku): ?><div class="inv-item-sku">SKU: <?php echo htmlspecialchars($sku); ?></div><?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($item['category'] ?? '—'); ?></td>
                                    <td><span class="stk-badge <?php echo $stkCls; ?>" title="Total: <?php echo $totalQty; ?> units; currently borrowed: <?php echo $borrowedQty; ?>"><?php echo ($item['item_type'] ?? '') === 'equipment' ? $qty . ' available' : $qty . ' units'; ?></span></td>
                                    <td>
                                        <div class="inv-actions">
                                            <?php $itype = $item['item_type'] ?? 'consumable'; ?>
                                            <?php if ($itype === 'equipment'): ?>
                                                <button type="button" class="inv-action-btn inv-action-text" title="Stock Entry" onclick="openStockModal('stock_in', <?php echo (int)$item['id']; ?>)">Stock Entry</button>
                                            <?php else: ?>
                                                <button type="button" class="inv-action-btn inv-action-text" title="Stock Entry" onclick="openStockModal('stock_in', <?php echo (int)$item['id']; ?>)">Stock Entry</button>
                                                <button type="button" class="inv-action-btn inv-action-text alt" title="Report Damaged/Lost" onclick="openStockModal('adjust', <?php echo (int)$item['id']; ?>)">Adjust</button>
                                            <?php endif; ?>
                                            <button type="button" class="inv-action-btn inv-action-text neutral" title="Reorder Stock" onclick="openReorderModal(<?php echo (int)$item['id']; ?>)">Reorder</button>
                                            <button type="button" class="inv-action-btn inv-action-text neutral" title="History" onclick="openHistoryModal(<?php echo (int)$item['id']; ?>, '')">History</button>
                                            <?php if ($canEditInventory): ?><?php if (canBtn('inventory', 'edit')): ?><button type="button" class="inv-action-btn inv-action-text record-action-btn edit" title="Edit" onclick="editItem(<?php echo (int)$item['id']; ?>)">Edit</button><?php endif; ?>
                                            <?php if (canBtn('inventory', 'delete')): ?><button type="button" class="inv-action-btn inv-action-text record-action-btn delete" title="Delete" onclick="deleteItem(<?php echo (int)$item['id']; ?>)">Delete</button><?php endif; ?><?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- CARD VIEW -->
                <div id="viewCard" style="display:none;">
                    <div class="inv-card-grid">
                        <?php foreach ($filtered as $item):
                            $qty    = (int)($item['available_quantity'] ?? $item['quantity'] ?? 0);
                    $borrowedQty = ($item['item_type'] ?? '') === 'equipment'
                        ? ($borrowedEquipmentQuantities[(int)$item['id']] ?? 0)
                        : 0;
                    $totalQty = $qty + $borrowedQty;
                            $minStk = (int)($item['minimum_stock'] ?? 0);
                            $price  = (float)($item['unit_price'] ?? $item['price'] ?? 0);
                            $jsItemName = json_encode($item['item_name'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                            $jsItemNameAttr = htmlspecialchars($jsItemName, ENT_QUOTES, 'UTF-8');
                            $isLow  = $qty <= $minStk && $qty > 0;
                            $isOut  = $qty === 0;
                            $stkCls = $isOut ? 'stk-out' : ($isLow ? 'stk-low' : ($qty > $minStk * 3 ? 'stk-ok' : 'stk-warn'));
                        ?>
                        <div class="inv-item-card">
                            <div style="display:flex;justify-content:space-between;align-items:start;">
                                <div class="inv-item-name" style="font-size:0.92rem;"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                <span class="stk-badge <?php echo $stkCls; ?>" title="Total: <?php echo $totalQty; ?> units; currently borrowed: <?php echo $borrowedQty; ?>"><?php echo ($item['item_type'] ?? '') === 'equipment' ? $qty . ' available' : $qty; ?></span>
                            </div>
                            <?php if ($borrowedQty > 0): ?><div style="font-size:.76rem;color:#8a6d1a;margin-top:4px;"><?php echo $borrowedQty; ?> borrowed</div><?php endif; ?>
                            <div style="font-size:0.78rem;color:#666;margin-top:4px;"><?php echo htmlspecialchars($item['category'] ?? ''); ?></div>
                            <div class="inv-actions" style="margin-top:10px; flex-wrap: wrap;">
                                <?php if (($item['item_type'] ?? 'consumable') === 'equipment'): ?>
                                    <button type="button" class="inv-action-btn inv-action-text" title="Stock Entry" onclick="openStockModal('stock_in', <?php echo (int)$item['id']; ?>)">Stock Entry</button>
                                <?php else: ?>
                                    <button type="button" class="inv-action-btn inv-action-text" title="Stock Entry" onclick="openStockModal('stock_in', <?php echo (int)$item['id']; ?>)">Stock Entry</button>
                                <?php endif; ?>
                                <button type="button" class="inv-action-btn inv-action-text neutral" onclick="openReorderModal(<?php echo (int)$item['id']; ?>)">Reorder</button>
                                <button type="button" class="inv-action-btn inv-action-text neutral" onclick="openHistoryModal(<?php echo (int)$item['id']; ?>, '')">History</button>
                                <?php if ($canEditInventory): ?><?php if (canBtn('inventory', 'edit')): ?><button type="button" class="inv-action-btn inv-action-text record-action-btn edit" onclick="editItem(<?php echo (int)$item['id']; ?>)">Edit</button><?php endif; ?>
                                <?php if (canBtn('inventory', 'delete')): ?><button type="button" class="inv-action-btn inv-action-text record-action-btn delete" onclick="deleteItem(<?php echo (int)$item['id']; ?>)">Delete</button><?php endif; ?><?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if ($inventoryTotal > 0): ?>
                <nav class="ui-pagination" aria-label="Inventory pages">
                    <span><?php echo $inventoryOffset + 1; ?>-<?php echo $inventoryOffset + count($filtered); ?> of <?php echo $inventoryTotal; ?></span>
                    <div class="ui-page-controls">
                        <?php if ($inventoryPage > 1): ?>
                            <a class="inv-btn-sm inv-btn-outline-sm" style="text-decoration:none;" rel="prev" href="<?php echo htmlspecialchars($inventoryPageUrl($inventoryPage - 1), ENT_QUOTES, 'UTF-8'); ?>">Previous</a>
                        <?php else: ?>
                            <button type="button" class="inv-btn-sm inv-btn-outline-sm" disabled>Previous</button>
                        <?php endif; ?>
                        <span class="ui-page-number">Page <?php echo $inventoryPage; ?> of <?php echo $inventoryPageCount; ?></span>
                        <?php if ($inventoryPage < $inventoryPageCount): ?>
                            <a class="inv-btn-sm inv-btn-outline-sm" style="text-decoration:none;" rel="next" href="<?php echo htmlspecialchars($inventoryPageUrl($inventoryPage + 1), ENT_QUOTES, 'UTF-8'); ?>">Next</a>
                        <?php else: ?>
                            <button type="button" class="inv-btn-sm inv-btn-outline-sm" disabled>Next</button>
                        <?php endif; ?>
                    </div>
                </nav>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT SIDEBAR -->
        <div class="inv-sidebar">

            <!-- Category Distribution -->
            <div class="inv-card">
                <div class="inv-card-header">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span class="inv-card-title">Category Distribution</span>
                    </div>
                </div>
                <?php $ci = 0; foreach ($categories as $cat => $data): $clr = $catColors[$ci % count($catColors)]; $ci++; ?>
                <div class="cat-dist-row">
                    <div style="display:flex;align-items:center;gap:8px;flex:1;min-width:0;">
                        <span class="cat-dot" style="background:<?php echo $clr; ?>;"></span>
                        <div>
                            <div class="cat-name"><?php echo htmlspecialchars($cat); ?></div>
                            <div class="cat-sub"><?php echo $data['count']; ?> items</div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Reorder Alerts -->
            <div class="inv-card" style="margin-top:16px;">
                <div class="inv-card-header">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span>⚠️</span>
                        <span class="inv-card-title">Reorder Alerts</span>
                    </div>
                    <a href="#" class="inv-view-all">View All</a>
                </div>
                <?php if (empty($lowStockItems)): ?>
                    <p style="color:#888;font-size:0.85rem;padding:8px 0;">No reorder alerts</p>
                <?php else: ?>
                <?php foreach (array_slice($lowStockItems, 0, 4) as $li):
                    $qty    = (int)($li['quantity'] ?? 0);
                    $minStk = (int)($li['minimum_stock'] ?? 0);
                    $urgency = $qty === 0 ? 'URGENT' : ($qty < $minStk / 2 ? 'PENDING' : 'ORDERED');
                    $urgCls  = $urgency === 'URGENT' ? 'urg-urgent' : ($urgency === 'PENDING' ? 'urg-pending' : 'urg-ordered');
                ?>
                <div class="reorder-row">
                    <div style="flex:1;min-width:0;">
                        <div class="reorder-name"><?php echo htmlspecialchars($li['item_name']); ?></div>
                        <div class="reorder-sub">Stock: <?php echo $qty; ?> units • Min: <?php echo $minStk; ?> units</div>
                    </div>
                    <span class="urg-badge <?php echo $urgCls; ?>"><?php echo $urgency; ?></span>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>

        </div>
    </div>


</div>


<script>
// Item Type and Category are independently selectable.
function syncInventoryItemType(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    const category = form.querySelector('select[name="category"]');
    const row = document.getElementById(formId + 'CasketRow');
    const casketType = form.querySelector('select[name="casket_type"]');
    if (!category || !row || !casketType) return;
    const show = category.value.trim().toLowerCase() === 'casket';
    row.style.display = show ? '' : 'none';
    casketType.disabled = !show;
    casketType.required = show;
    if (!show) casketType.value = '';
}
function inventoryTypeChanged(formId) {
    // Keep the user's selection; do not reset category or item type.
}
function openInventoryAddModal() {
    openModal('addItemModal');
    const field = document.querySelector('#addItemForm select[name="item_type"]');
    if (field) field.value = <?php echo json_encode($inventorySection === 'non_consumable' ? 'non_consumable' : 'consumable'); ?>;
    syncInventoryItemType('addItemForm');
}
</script>
<!-- Equipment control numbers: uses existing FIS modal styling -->
<div id="unitControlsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Equipment Control Numbers</h3>
            <button class="modal-close" type="button" onclick="closeModal('unitControlsModal')">&times;</button>
        </div>
        <div class="modal-body">
            <p id="unitControlsDescription"></p>
            <div class="inv-table-wrap" style="max-height:350px;overflow:auto">
                <table class="inv-table"><thead><tr><th>Control Number</th><th>Status</th></tr></thead><tbody id="unitControlsBody"></tbody></table>
            </div>
        </div>
    </div>
</div>
<script>
const inventoryUnitMap = <?php echo json_encode($equipmentUnitMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
function viewUnitControls(id) {
    const units = inventoryUnitMap[id] || [];
    const body = document.getElementById('unitControlsBody');
    body.replaceChildren();
    document.getElementById('unitControlsDescription').textContent = units.length
        ? units.length + ' registered physical units'
        : 'No individual control numbers registered for this equipment yet. Import the control-number SQL migration first.';
    for (const unit of units) {
        const tr = document.createElement('tr');
        for (const value of [unit.control_number, unit.status.replaceAll('_', ' ')]) {
            const td = document.createElement('td'); td.textContent = value; tr.appendChild(td);
        }
        body.appendChild(tr);
    }
    openModal('unitControlsModal');
}
</script>

<!-- Add Item Modal -->
<div id="addItemModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Register Product</h3>
            <button class="modal-close" onclick="closeModal('addItemModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form id="addItemForm" onsubmit="event.preventDefault(); submitAddItem();">
                <div class="form-row">
                    <div class="form-group">
                        <label>Item Name <span style="color:red">*</span></label>
                        <input type="text" name="item_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Category <span style="color:red">*</span></label>
                        <select name="category" class="form-control" required onchange="syncInventoryItemType('addItemForm')">
                            <option value="">Select category</option>
                            <?php foreach (array_keys($categories) as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Item Type</label>
                        <select name="item_type" class="form-control" onchange="inventoryTypeChanged('addItemForm')">
                            <option value="consumable">Consumable</option>
                            <option value="non_consumable">Non-Consumable</option>
                        </select>
                    </div>
                </div>
                <div class="form-row" id="addItemFormCasketRow" style="display:none;">
                    <div class="form-group">
                        <label>Casket Type <span style="color:red">*</span></label>
                        <select name="casket_type" class="form-control" disabled>
                            <option value="">Select casket type</option>
                            <option value="Wood">Wood</option>
                            <option value="Metal">Metal</option>
                        </select>
                    </div>
                </div>
                <div style="text-align:right;margin-top:12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addItemModal')">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="if (document.getElementById('addItemForm').reportValidity()) submitAddItem()">Register Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Category Modal -->
<div id="categoryModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Add Category</h3>
            <button class="modal-close" onclick="closeModal('categoryModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form id="categoryForm" onsubmit="event.preventDefault(); submitCategory();">
                <div class="form-group">
                    <label>Category Name <span style="color:red">*</span></label>
                    <input type="text" id="new_category_name" class="form-control" required>
                </div>
                <div style="text-align:right;margin-top:12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('categoryModal')">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="submitCategory()">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Item Modal -->
<div id="editItemModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Edit Item</h3>
            <button class="modal-close" onclick="closeModal('editItemModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form id="editItemForm" onsubmit="event.preventDefault(); submitEditItem();">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-row">
                    <div class="form-group">
                        <label>Item Name <span style="color:red">*</span></label>
                        <input type="text" name="item_name" id="edit_item_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Category <span style="color:red">*</span></label>
                        <select name="category" id="edit_category" class="form-control" required onchange="syncInventoryItemType('editItemForm')">
                            <option value="">Select category</option>
                            <?php foreach (array_keys($categories) as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Item Type</label>
                        <select name="item_type" id="edit_item_type" class="form-control" onchange="inventoryTypeChanged('editItemForm')">
                            <option value="consumable">Consumable</option>
                            <option value="non_consumable">Non-Consumable</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>SKU</label>
                        <input type="text" name="sku" id="edit_sku" class="form-control">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Current Stock</label>
                        <input type="text" id="edit_quantity_display" class="form-control" disabled>
                    </div>
                    <div class="form-group">
                        <label>Reorder Stock</label>
                        <input type="text" id="edit_reorder_display" class="form-control" disabled>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Supplier</label>
                        <input type="text" name="supplier" id="edit_supplier" class="form-control">
                    </div>
                </div>
                <div class="form-row" id="editItemFormCasketRow" style="display:none;">
                    <div class="form-group">
                        <label>Casket Type <span style="color:red">*</span></label>
                        <select name="casket_type" class="form-control" disabled>
                            <option value="">Select casket type</option>
                            <option value="Wood">Wood</option>
                            <option value="Metal">Metal</option>
                        </select>
                    </div>
                </div>
                <div style="text-align:right;margin-top:12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editItemModal')">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="if (document.getElementById('editItemForm').reportValidity()) submitEditItem()">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reorder Stock Modal -->
<div id="reorderModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Add Stock</h3>
            <button class="modal-close" onclick="closeModal('reorderModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form id="reorderForm" onsubmit="event.preventDefault(); submitReorderStock();">
                <input type="hidden" id="reorder_item_id" value="">
                <div class="form-group">
                    <label id="reorderItemLabel" style="font-weight:700;"></label>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Current Stock</label>
                        <input type="text" id="reorder_current_stock" class="form-control" disabled>
                    </div>
                    <div class="form-group">
                        <label>Quantity to Add <span style="color:red">*</span></label>
                        <input type="number" id="reorder_quantity" class="form-control" min="0" value="0" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Supplier <span style="color:red">*</span></label>
                        <input type="text" id="reorder_supplier" class="form-control" placeholder="Supplier name" required>
                    </div>
                    <div class="form-group">
                        <label>Notes</label>
                        <input type="text" id="reorder_notes" class="form-control" placeholder="Optional notes">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Notify at Stock Level</label>
                        <input type="number" id="reorder_threshold" class="form-control" min="0" value="6" required>
                    </div>
                </div>
                <div id="reorderFeedback" role="alert" aria-live="polite" style="display:none;margin-top:12px;padding:10px 12px;border:1px solid #fecaca;border-radius:6px;background:#fef2f2;color:#991b1b;font-size:0.85rem;"></div>
                <div style="text-align:right;margin-top:12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('reorderModal')">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="if (document.getElementById('reorderForm').reportValidity()) submitReorderStock()">Add Stock</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Stock Action Modal (Release / Restock / Damaged-Lost-Found Adjustment) -->
<div id="stockModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="stockModalTitle">Stock Entry</h3>
            <button class="modal-close" onclick="closeModal('stockModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form id="stockForm" onsubmit="event.preventDefault(); submitStockAction();">
                <input type="hidden" id="stock_action" value="release">
                <input type="hidden" id="stock_item_id" value="">
                <div class="form-group">
                    <label id="stockItemLabel" style="font-weight:700;"></label>
                </div>
                <div id="stockReasonRow" class="form-row" style="display:none;">
                    <div class="form-group">
                        <label>Reason</label>
                        <select id="stock_reason" class="form-control">
                            <option value="damaged">Damaged</option>
                            <option value="lost">Lost</option>
                            <option value="found">Found (add back)</option>
                            <option value="correction">Count Correction</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label id="stockQtyLabel">Quantity <span style="color:red">*</span></label>
                        <input type="number" id="stock_quantity" class="form-control" min="1" value="0" required>
                    </div>
                    <div class="form-group" id="stockReservationRow">
                        <label>Reservation ID (optional)</label>
                        <input type="number" id="stock_reservation_id" class="form-control" placeholder="Link to a service">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group" id="stockSupplierGroup">
                        <label id="stockSupplierLabel">Supplier</label>
                        <input type="text" id="stock_supplier" class="form-control" placeholder="Supplier name">
                    </div>
                    <div class="form-group">
                        <label>Reorder Stock</label>
                        <input type="number" id="stock_reorder_level" class="form-control" min="0" value="0">
                    </div>
                </div>
                <div class="form-group">
                    <label>Notes</label>
                    <textarea id="stock_notes" class="form-control" rows="2" placeholder="Optional notes"></textarea>
                </div>
                <div style="text-align:right;margin-top:12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('stockModal')">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="submitStockAction()">Record Stock Entry</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Item History / Audit Trail Modal -->
<div id="historyModal" class="modal">
    <div class="modal-content" style="max-width:900px;width:95%;">
        <div class="modal-header">
            <h3 id="historyModalTitle">Item History</h3>
            <button class="modal-close" onclick="closeModal('historyModal')">&times;</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="historyItemId" value="">
            <div class="form-row" style="align-items:end;">
                <div class="form-group">
                    <label>From</label>
                    <input type="date" id="history_start" class="form-control">
                </div>
                <div class="form-group">
                    <label>To</label>
                    <input type="date" id="history_end" class="form-control">
                </div>
                <div class="form-group">
                        <label>Type of Transaction</label>
                    <select id="history_type" class="form-control">
                        <option value="all">All</option>
                        <option value="reorder">Reorder</option>
                        <option value="stock_in">Stock In</option>
                        <option value="stock_out">Stock Out</option>
                    </select>
                </div>
                <div class="form-group">
                    <button type="button" class="btn btn-primary" onclick="loadItemHistory()">Filter</button>
                </div>
            </div>
            <div id="historyList" style="max-height:360px;overflow:auto;font-size:0.82rem;"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('historyModal')">Close</button>
        </div>
    </div>
</div>

<div id="invTransactionResultModal" class="modal" role="alertdialog" aria-modal="true" aria-labelledby="invTransactionResultTitle" aria-describedby="invTransactionResultMessage">
    <div class="modal-content inv-result-dialog">
        <div class="modal-header inv-result-header">
            <div class="inv-result-heading">
                <span id="invTransactionResultIcon" class="inv-result-icon" aria-hidden="true">!</span>
                <h3 id="invTransactionResultTitle">Transaction Result</h3>
            </div>
            <button type="button" class="modal-close" aria-label="Close" onclick="closeInventoryTransactionResult()">&times;</button>
        </div>
        <div class="modal-body inv-result-body">
            <p id="invTransactionResultMessage"></p>
        </div>
        <div class="modal-footer inv-result-footer">
            <button type="button" class="btn btn-primary" onclick="closeInventoryTransactionResult()">OK</button>
        </div>
    </div>
</div>

<script>
let reloadAfterInventoryResult = false;

function showInventoryTransactionResult(success, message, reloadPage = false) {
    const modal = document.getElementById('invTransactionResultModal');
    modal.classList.toggle('is-success', success);
    modal.classList.toggle('is-error', !success);
    document.getElementById('invTransactionResultIcon').textContent = success ? 'OK' : '!';
    document.getElementById('invTransactionResultTitle').textContent = success ? 'Transaction Successful' : 'Transaction Failed';
    document.getElementById('invTransactionResultMessage').textContent = message;
    reloadAfterInventoryResult = success && reloadPage;
    openModal('invTransactionResultModal');
}

function closeInventoryTransactionResult() {
    const underlyingModal = document.querySelector('.modal.show:not(#invTransactionResultModal)');
    closeModal('invTransactionResultModal');
    if (underlyingModal) document.body.style.overflow = 'hidden';
    if (reloadAfterInventoryResult) {
        reloadAfterInventoryResult = false;
        location.reload();
    }
}

document.getElementById('invTransactionResultModal').addEventListener('click', function(event) {
    event.stopPropagation();
    if (event.target === this) closeInventoryTransactionResult();
});

document.addEventListener('keydown', function(event) {
    const resultModal = document.getElementById('invTransactionResultModal');
    if (event.key === 'Escape' && resultModal.classList.contains('show')) {
        event.preventDefault();
        event.stopImmediatePropagation();
        closeInventoryTransactionResult();
    }
}, true);

function applyFilters() {
    const cat   = document.getElementById('fCat').value;
    const stock = document.getElementById('fStock').value;
    const type  = document.getElementById('fType').value;
    const sort  = document.getElementById('fSort').value;
    window.location.href = `?section=<?php echo rawurlencode($inventorySection); ?>&category=${encodeURIComponent(cat)}&stock_level=${encodeURIComponent(stock)}&item_type=${encodeURIComponent(type)}&sort=${encodeURIComponent(sort)}`;
}

function submitCategory() {
    const input = document.getElementById('new_category_name');
    const raw = (input.value || '').trim();
    if (!raw) {
        showToast('Category name is required.', 'error');
        return;
    }
    const clean = raw.replace(/\s+/g, ' ');
    const addSelect = document.querySelector('#addItemForm select[name="category"]');
    if (addSelect) {
        const existingOption = Array.from(addSelect.options).find(opt => opt.value.toLowerCase() === clean.toLowerCase());
        if (existingOption) {
            addSelect.value = existingOption.value;
        } else {
            const option = document.createElement('option');
            option.value = clean;
            option.textContent = clean;
            addSelect.add(option);
            addSelect.value = clean;
        }
    }
    const filterSelect = document.getElementById('fCat');
    if (filterSelect && !Array.from(filterSelect.options).some(opt => opt.value.toLowerCase() === clean.toLowerCase())) {
        const option = document.createElement('option');
        option.value = clean;
        option.textContent = clean;
        filterSelect.add(option);
    }
    closeModal('categoryModal');
    input.value = '';
    showToast('Category added to product form. Register the product to save it.', 'success');
}

function setView(type) {
    document.getElementById('viewTable').style.display = type === 'table' ? '' : 'none';
    document.getElementById('viewCard').style.display  = type === 'card'  ? '' : 'none';
    document.getElementById('btnTable').classList.toggle('active', type === 'table');
    document.getElementById('btnCard').classList.toggle('active',  type === 'card');
}

// ── Add Item ──────────────────────────────────────────────────────────────
async function submitAddItem() {
    const form = document.getElementById('addItemForm');
    const data = Object.fromEntries(new FormData(form));
    if (!data.category) {
        showInventoryTransactionResult(false, 'Category name is required.');
        return;
    }
    syncInventoryItemType('addItemForm');
    data.item_type = form.querySelector('select[name="item_type"]').value;
    data.action = 'create';

    try {
        const r = await fetch('../api/inventory.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        const text = await r.text();
        let d;
        try { d = JSON.parse(text); } catch(e) {
            console.error('Non-JSON response:', text);
            showInventoryTransactionResult(false, 'The server returned an unreadable response. The product was not confirmed as saved.');
            return;
        }
        if (d.success) {
            closeModal('addItemModal');
            form.reset();
            showInventoryTransactionResult(true, 'Product registered successfully.', true);
        } else {
            showInventoryTransactionResult(false, d.message || 'Failed to add item.');
        }
    } catch (err) {
        console.error(err);
        showInventoryTransactionResult(false, 'Network error. The product could not be registered.');
    }
}

// ── Edit Item ─────────────────────────────────────────────────────────────
async function editItem(id) {
    try {
        const r = await fetch('../api/inventory.php?id=' + id);
        const d = await r.json();
        if (!d.success) { showToast('Could not load item.', 'error'); return; }
        const item = d.data;
        document.getElementById('edit_id').value              = item.id;
        document.getElementById('edit_item_name').value       = item.item_name     || '';
        document.getElementById('edit_category').value        = item.category      || '';
        document.querySelector('#editItemForm select[name="casket_type"]').value = item.casket_type || '';
        document.getElementById('edit_item_type').value       = ['equipment', 'casket', 'non_consumable'].includes(item.item_type) ? 'non_consumable' : 'consumable';
        syncInventoryItemType('editItemForm');
        document.getElementById('edit_sku').value              = item.sku          || '';
        document.getElementById('edit_quantity_display').value = (item.quantity || 0) + ' units (locked; use Stock In/Out to change)';
        document.getElementById('edit_reorder_display').value  = (item.minimum_stock || 0) + ' units';
        document.getElementById('edit_supplier').value        = item.supplier      || '';
        openModal('editItemModal');
    } catch (err) {
        showToast('Error loading item.', 'error');
    }
}

async function submitEditItem() {
    const form = document.getElementById('editItemForm');
    const data = Object.fromEntries(new FormData(form));
    syncInventoryItemType('editItemForm');
    data.item_type = form.querySelector('select[name="item_type"]').value;
    data.action = 'update';
    data.csrf_token = invCsrfToken();

    try {
        const r = await fetch('../api/inventory.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        const d = await r.json();
        if (d.success) {
            closeModal('editItemModal');
            showInventoryTransactionResult(true, d.message || 'Inventory item updated successfully.', true);
        } else {
            showInventoryTransactionResult(false, d.message || 'Failed to update inventory item.');
        }
    } catch (err) {
        showInventoryTransactionResult(false, 'Network error. The inventory item was not updated.');
    }
}

// ── Delete Item ───────────────────────────────────────────────────────────
async function deleteItem(id) {
    if (!confirm('Delete this inventory item?')) return;
    try {
        const r = await fetch('../api/inventory.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id, csrf_token: invCsrfToken() })
        });
        const d = await r.json();
        if (d.success) {
            showInventoryTransactionResult(true, d.message || 'Inventory item deleted successfully.', true);
        } else {
            showInventoryTransactionResult(false, d.message || 'Failed to delete inventory item.');
        }
    } catch (err) {
        showInventoryTransactionResult(false, 'Network error. The inventory item was not deleted.');
    }
}

function viewItem(id) {
    editItem(id); // reuse edit modal in read mode — or open separate view
}

// ── CSRF helper ──────────────────────────────────────────────────────────
function invCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

async function inventoryRequest(path, method = 'GET', data = {}) {
    const basePath = window.BASE_PATH || '../';
    const url = basePath + path;
    const options = { method, headers: {} };

    if (method === 'GET') {
        const query = new URLSearchParams(data).toString();
        return (await fetch(query ? `${url}?${query}` : url, options)).json();
    }

    options.headers['Content-Type'] = 'application/x-www-form-urlencoded';
    options.body = new URLSearchParams(data);
    return (await fetch(url, options)).json();
}

async function openReorderModal(id) {
    document.getElementById('reorder_item_id').value = id;
    document.getElementById('reorderItemLabel').textContent = 'Inventory item';
    document.getElementById('reorder_quantity').value = 0;
    document.getElementById('reorder_supplier').value = '';
    document.getElementById('reorder_notes').value = '';
    document.getElementById('reorder_threshold').value = 6;
    document.getElementById('reorder_current_stock').value = 'Loading...';
    clearReorderFeedback();
    openModal('reorderModal');

    try {
        const itemResponse = await inventoryRequest('api/inventory.php', 'GET', { id });
        if (itemResponse && itemResponse.success && itemResponse.data) {
            document.getElementById('reorderItemLabel').textContent = itemResponse.data.item_name || 'Inventory item';
            document.getElementById('reorder_current_stock').value = (itemResponse.data.quantity || 0) + ' units';
            document.getElementById('reorder_threshold').value = itemResponse.data.minimum_stock ?? 6;
        } else {
            document.getElementById('reorder_current_stock').value = 'Unavailable';
            showToast((itemResponse && itemResponse.message) || 'Could not load item stock.', 'error');
        }
    } catch (err) {
        document.getElementById('reorder_current_stock').value = 'Unavailable';
        showToast('Could not load item stock.', 'error');
    }
}

async function submitReorderStock() {
    clearReorderFeedback();
    const id = document.getElementById('reorder_item_id').value;
    const quantity = parseInt(document.getElementById('reorder_quantity').value || '0', 10);
    const threshold = parseInt(document.getElementById('reorder_threshold').value || '0', 10);
    if (!id) {
        showReorderFeedback('Select an inventory item first.');
        return;
    }
    if (!Number.isInteger(quantity) || quantity < 1) {
        showReorderFeedback('Quantity to add must be at least 1.');
        return;
    }
    if (!Number.isInteger(threshold) || threshold < 0) {
        showReorderFeedback('Low-stock alert threshold must be zero or greater.');
        return;
    }
    const supplier = document.getElementById('reorder_supplier').value.trim();
    if (!supplier) {
        showReorderFeedback('Supplier name is required before adding stock.');
        document.getElementById('reorder_supplier').focus();
        return;
    }

    try {
        const res = await inventoryRequest('api/inventory_stock.php', 'POST', {
            action: 'restock_supplier',
            id,
            quantity,
            supplier,
            notes: document.getElementById('reorder_notes').value.trim(),
            minimum_stock: threshold,
            csrf_token: invCsrfToken()
        });
        if (res && res.success) {
            closeModal('reorderModal');
            showInventoryTransactionResult(true, `Stock added successfully from ${supplier}. Added ${res.quantity_added} unit(s). New stock: ${res.new_quantity} units.`, true);
        } else {
            showReorderFeedback((res && res.message) || 'Failed to add stock.');
        }
    } catch (err) {
        console.error('Stock addition failed:', err);
        showReorderFeedback('Unable to add stock because of a network error. Please try again.');
    }
}

function showReorderFeedback(message) {
    showInventoryTransactionResult(false, message);
}

function clearReorderFeedback() {
    const feedback = document.getElementById('reorderFeedback');
    feedback.textContent = '';
    feedback.style.display = 'none';
}

// ── Stock Actions: Release / Restock / Damaged-Lost-Found Adjustment ───────
async function openStockModal(action, id, name = '') {
    document.getElementById('stock_action').value = action;
    document.getElementById('stock_item_id').value = id;
    document.getElementById('stockItemLabel').textContent = name || 'Inventory item';
    document.getElementById('stock_quantity').value = 0;
    document.getElementById('stock_notes').value = '';
    document.getElementById('stock_reservation_id').value = '';
    document.getElementById('stock_supplier').value = '';
    document.getElementById('stock_reorder_level').value = 0;

    const titles = { stock_out: 'Stock Out (Service Use)', release: 'Stock Out (Service Use)', stock_in: 'Stock Entry', restock: 'Stock Entry', adjust: 'Report Damaged / Lost / Found' };
    document.getElementById('stockModalTitle').textContent = titles[action] || 'Update Stock';
    document.getElementById('stockReasonRow').style.display = action === 'adjust' ? 'block' : 'none';
    const supplierRequired = ['stock_in', 'restock'].includes(action);
    document.getElementById('stockSupplierGroup').style.display = '';
    document.getElementById('stockSupplierLabel').innerHTML = supplierRequired ? 'Supplier <span style="color:red">*</span>' : 'Supplier';
    document.getElementById('stock_supplier').required = supplierRequired;
    document.getElementById('stockReservationRow').style.display = ['release', 'stock_out'].includes(action) ? 'block' : 'none';
    document.getElementById('stockQtyLabel').textContent = action === 'adjust' ? 'Quantity Affected *' : (['stock_in', 'restock'].includes(action) ? 'Quantity Received *' : 'Quantity Released *');
    document.getElementById('stockReservationRow').style.display = ['release', 'stock_out'].includes(action) ? 'block' : 'none';
    if (action === 'stock_in' || action === 'restock') {
        document.getElementById('stockReservationRow').style.display = 'none';
    }
    openModal('stockModal');

    try {
        const itemResponse = await inventoryRequest('api/inventory.php', 'GET', { id });
        if (itemResponse && itemResponse.success && itemResponse.data) {
            name = itemResponse.data.item_name || name || 'Inventory item';
            document.getElementById('stockItemLabel').textContent = name;
            if (['stock_in', 'restock'].includes(action)) {
                document.getElementById('stock_supplier').value = itemResponse.data.supplier || '';
                document.getElementById('stock_reorder_level').value = itemResponse.data.minimum_stock || 0;
            }
        }
    } catch (err) {
        // ignore and keep defaults
    }
}

async function submitStockAction() {
    const action = document.getElementById('stock_action').value;
    const id = document.getElementById('stock_item_id').value;
    const qty = parseInt(document.getElementById('stock_quantity').value || '0', 10);
    const notes = document.getElementById('stock_notes').value;

    if (!id || !['stock_in', 'stock_out', 'release', 'restock', 'adjust'].includes(action)) {
        showInventoryTransactionResult(false, 'Select a valid inventory item first.');
        return;
    }
    if (!Number.isInteger(qty) || qty < 1) {
        showInventoryTransactionResult(false, ['stock_in', 'restock'].includes(action) ? 'Quantity received must be at least 1.' : 'Quantity must be at least 1.');
        return;
    }

    const supplier = document.getElementById('stock_supplier').value.trim();
    if (['stock_in', 'restock'].includes(action) && !supplier) {
        showInventoryTransactionResult(false, 'Supplier name is required before recording stock entry.');
        return;
    }

    const payload = { action, id, quantity: qty, notes, csrf_token: invCsrfToken() };

    if (['release', 'stock_out'].includes(action)) {
        const resId = document.getElementById('stock_reservation_id').value;
        if (resId) payload.reservation_id = resId;
    }
    if (['stock_in', 'restock'].includes(action)) {
        const newThreshold = parseInt(document.getElementById('stock_reorder_level').value || '0', 10);
        payload.supplier = supplier;
        payload.minimum_stock = Number.isNaN(newThreshold) ? 0 : newThreshold;
    }
    if (action === 'adjust') {
        const reason = document.getElementById('stock_reason').value;
        payload.reason = reason;
        payload.delta = reason === 'found' ? qty : -qty;
    }

    try {
        const res = await inventoryRequest('api/inventory_stock.php', 'POST', payload);
        if (res && res.success) {
            const lowStockAlert = res.low_stock_alert;
            const successMessage = ['stock_in', 'restock'].includes(action)
                ? `Stock entry recorded. Added ${qty} unit(s).`
                : (res.message || 'Stock updated successfully.');
            closeModal('stockModal');
            showInventoryTransactionResult(true, lowStockAlert ? `${successMessage} ${lowStockAlert.message}` : successMessage, true);
        } else {
            showInventoryTransactionResult(false, (res && (res.message || res.error)) || 'Failed to update stock.');
        }
    } catch (err) {
        console.error('Stock update failed:', err);
        showInventoryTransactionResult(false, 'Unable to update stock because of a network error. Please try again.');
    }
}

// ── Item History / Audit Trail ──────────────────────────────────────────────
async function openHistoryModal(id, name) {
    if (!name) {
        try {
            const itemResponse = await inventoryRequest('api/inventory.php', 'GET', { id });
            name = itemResponse && itemResponse.success && itemResponse.data ? itemResponse.data.item_name : 'Inventory item';
        } catch (err) {
            name = 'Inventory item';
        }
    }
    document.getElementById('historyModalTitle').textContent = 'History: ' + name;
    document.getElementById('historyItemId').value = id;
    const end = new Date();
    const start = new Date();
    start.setDate(start.getDate() - 30);
    document.getElementById('history_start').value = start.toISOString().slice(0, 10);
    document.getElementById('history_end').value = end.toISOString().slice(0, 10);
    document.getElementById('history_type').value = 'all';
    openModal('historyModal');
    await loadItemHistory();
}

async function loadItemHistory() {
    const id = document.getElementById('historyItemId').value;
    const list = document.getElementById('historyList');
    list.innerHTML = '<div style="color:#9aa4ad;padding:8px 0;">Loading history…</div>';
    const start = document.getElementById('history_start').value;
    const end = document.getElementById('history_end').value;
    const type = document.getElementById('history_type').value || 'all';
    const res = await inventoryRequest('api/inventory.php', 'GET', { history_for: id, start, end, type });
    if (!res || !res.success) {
        list.innerHTML = '<div style="color:#991b1b;padding:8px 0;">Failed to load history.</div>';
        return;
    }
    if (!Array.isArray(res.data) || res.data.length === 0) {
        list.innerHTML = '<div style="color:#9aa4ad;padding:8px 0;">No transactions found for this filter.</div>';
        return;
    }

    const rows = res.data.map(h => {
        const change = Number(h.quantity_change || 0);
        const ending = h.balance_after === null ? Math.max(0, change) : Number(h.balance_after);
        const beginning = h.balance_after === null ? 0 : (change >= 0 ? ending - change : ending + Math.abs(change));
        const action = String(h.action || '').toLowerCase();
        let transaction = action.replaceAll('_', ' ');
        if (['stock_in', 'restock'].includes(action)) transaction = 'Stock In';
        else if (action === 'reorder_level_update') transaction = 'Reorder';
        else if (['stock_out', 'release', 'usage', 'damaged', 'defective', 'lost'].includes(action)) transaction = 'Stock Out';
        else transaction = transaction.replace(/\b\w/g, letter => letter.toUpperCase());
        const timestamp = String(h.created_at || '').split(' ');
        const details = ['reorder_stock', 'stock_in', 'restock', 'damaged', 'defective', 'lost'].includes(action) ? escapeHtml(h.notes || '') : '';
        return { transaction, details, beginning, added: Math.max(0, change), ending, date: timestamp[0] || '', time: timestamp[1] || '' };
    });

    list.innerHTML = `
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse; font-size:0.8rem;">
                <thead>
                    <tr style="background:#f8fafc;">
                        <th style="text-align:left;padding:8px;border-bottom:1px solid #e2e8f0;">Type</th>
                        <th style="text-align:right;padding:8px;border-bottom:1px solid #e2e8f0;">Beginning Inventory</th>
                        <th style="text-align:right;padding:8px;border-bottom:1px solid #e2e8f0;">Inventory Added</th>
                        <th style="text-align:right;padding:8px;border-bottom:1px solid #e2e8f0;">Ending Inventory</th>
                        <th style="text-align:left;padding:8px;border-bottom:1px solid #e2e8f0;">Date</th>
                        <th style="text-align:left;padding:8px;border-bottom:1px solid #e2e8f0;">Time</th>
                    </tr>
                </thead>
                <tbody>
                    ${rows.map(row => `
                        <tr>
                            <td style="padding:8px;border-bottom:1px solid #edf2f7;">${row.transaction}${row.details ? `<div style="color:#64748b;font-size:0.72rem;margin-top:3px;">${row.details}</div>` : ''}</td>
                            <td style="padding:8px;border-bottom:1px solid #edf2f7;text-align:right;">${row.beginning}</td>
                            <td style="padding:8px;border-bottom:1px solid #edf2f7;text-align:right;">${row.added}</td>
                            <td style="padding:8px;border-bottom:1px solid #edf2f7;text-align:right;">${row.ending}</td>
                            <td style="padding:8px;border-bottom:1px solid #edf2f7;">${row.date}</td>
                            <td style="padding:8px;border-bottom:1px solid #edf2f7;">${row.time}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
}

// Small HTML escaper for the history renderer
function escapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}
</script>

<style>
/* Keep visible inventory controls clickable even when modal markup exists on the page. */
.inv-actions,
.inv-action-btn,
.inv-btn,
.inv-btn-sm,
.inv-view-btn,
.inv-select {
    position: relative;
    z-index: 3;
    pointer-events: auto !important;
}
.modal:not(.show) {
    pointer-events: none;
}
.modal.show {
    pointer-events: auto;
}
.modal-content {
    position: relative;
    z-index: 1;
}

/* ── Stats row ── */
.inv-stats-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 20px;
}
.inv-stat-card {
    background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
    border: 1px solid rgba(148, 163, 184, 0.18);
    border-radius: 14px;
    padding: 18px 18px 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 8px 22px rgba(15, 23, 42, 0.04);
}
.inv-stat-label { font-size: 0.78rem; color: #64748b; margin-bottom: 4px; letter-spacing: 0.01em; }
.inv-stat-value { font-size: 2rem; font-weight: 800; color: #0f172a; line-height: 1.05; }
.inv-stat-sub   { font-size: 0.75rem; margin-top: 4px; font-weight: 600; }
.inv-stat-sub.positive { color: #16a34a; }
.inv-stat-sub.negative { color: var(--color-danger); }
.inv-stat-sub.neutral  { color: #2563eb; }
.inv-stat-icon {
    width: 48px; height: 48px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.5);
}

/* ── Toolbar ── */
.inv-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}
.inv-view-toggle {
    display: inline-flex;
    gap: 6px;
    background: rgba(255,255,255,0.7);
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 5px;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.7);
}
.inv-view-btn {
    padding: 8px 16px; border-radius: 8px; border: 1px solid transparent;
    background: transparent; color: #475569; font-size: 0.82rem; cursor: pointer;
    font-weight: 600; transition: all 0.18s ease;
}
.inv-view-btn.active { background: #ffffff; border-color: #dfe7f5; color: #0f172a; box-shadow: 0 4px 10px rgba(15, 23, 42, 0.05); }

/* ── Filter bar ── */
.inv-filter-bar {
    display: flex;
    gap: 14px;
    align-items: center;
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    border: 1px solid #e7edf5;
    border-radius: 12px;
    padding: 12px 16px;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.03);
    margin-bottom: 20px;
    flex-wrap: wrap;
}
.inv-filter-group {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.82rem;
    color: #475569;
}
.inv-filter-group label { font-weight: 700; white-space: nowrap; color: #475569; }
.inv-filter-icon { font-size: 0.85rem; }
.inv-select {
    padding: 8px 34px 8px 10px;
    border-radius: 9px;
    border: 1px solid #dfe7f2;
    background: #f8fafc;
    font-size: 0.82rem;
    color: #334155;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg width='10' height='6' viewBox='0 0 10 6' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M1 1L5 5L9 1' stroke='%23666' stroke-width='1.5' stroke-linecap='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 9px center;
    cursor: pointer;
    transition: border-color 0.18s ease, box-shadow 0.18s ease;
}
.inv-select:focus { outline: none; border-color: #93c5fd; box-shadow: 0 0 0 3px rgba(147, 197, 253, 0.2); }

/* ── Main layout ── */
.inv-main-layout {
    display: grid;
    grid-template-columns: 1fr 300px;
    gap: 16px;
    align-items: start;
}

/* ── Cards ── */
.inv-card {
    background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%);
    border: 1px solid #e7edf5;
    border-radius: 14px;
    padding: 16px 18px;
    box-shadow: 0 10px 26px rgba(15, 23, 42, 0.04);
}
.inv-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 14px;
    padding-bottom: 10px;
    border-bottom: 1px solid #edf2f7;
}
.inv-card-title { font-weight: 800; font-size: 1rem; color: #0f172a; }
.inv-view-all   { font-size: 0.8rem; color: #2563eb; text-decoration: none; font-weight: 700; }

/* ── Table ── */
.inv-table-wrap { overflow-x: auto; }
.inv-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.85rem;
}
.inv-table th {
    text-align: left;
    padding: 11px 12px;
    font-size: 0.75rem;
    font-weight: 800;
    color: #64748b;
    border-bottom: 1px solid #edf2f7;
    background: #f8fafc;
    letter-spacing: 0.02em;
}
.inv-table td {
    padding: 13px 12px;
    border-bottom: 1px solid #edf2f7;
    color: #334155;
    vertical-align: middle;
    background: rgba(255,255,255,0.75);
}
.inv-table tr:hover td { background: #f8fbff; }
.inv-table td:last-child { min-width: 520px; }
.inv-table .inv-actions { flex-wrap: nowrap; min-width: max-content; }
.inv-item-name { font-weight: 700; color: #0f172a; font-size: 0.9rem; }
.inv-item-sku  { font-size: 0.72rem; color: #64748b; margin-top: 2px; }

/* Stock badges */
.stk-badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 800;
    letter-spacing: 0.01em;
    border: 1px solid transparent;
}
.stk-ok   { background: #dcfce7; border-color: rgba(22, 163, 74, 0.1); color: #166534; }
.stk-warn { background: #fef3c7; border-color: rgba(202, 138, 4, 0.1); color: #92400e; }
.stk-low  { background: #fee2e2; border-color: rgba(220, 38, 38, 0.06); color: var(--color-danger-ink); }
.stk-out  { background: #e2e8f0; border-color: rgba(71, 85, 105, 0.08); color: #334155; }

/* Action buttons */
.inv-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.inv-action-btn {
    min-height: 30px;
    padding: 6px 10px;
    border-radius: 8px;
    border: 1px solid rgba(148, 163, 184, 0.22);
    display: inline-flex; align-items: center; justify-content: center;
    cursor: pointer; transition: all 0.18s ease;
    font-size: 0.7rem; font-weight: 700; line-height: 1;
    white-space: nowrap; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    text-decoration: none;
}
.inv-action-btn:hover { transform: translateY(-1px); box-shadow: 0 5px 12px rgba(15, 23, 42, 0.08); }
.inv-action-btn.inv-action-text { background: linear-gradient(180deg, #e0f2fe, #dbeafe); color: #0f172a; }
.inv-action-btn.inv-action-text.alt { background: linear-gradient(180deg, #f8fafc, #e2e8f0); color: #334155; }
.inv-action-btn.inv-action-text.warn { background: linear-gradient(180deg, #fff7ed, #ffedd5); color: #9a4d00; }
.inv-action-btn.inv-action-text.neutral { background: linear-gradient(180deg, #f8fafc, #eef2f7); color: #475569; }
/* Card grid view */
.inv-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 12px;
    padding-top: 4px;
}
.inv-item-card {
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 12px;
}

/* ── Category distribution ── */
.cat-dist-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #f3f4f6;
}
.cat-dist-row:last-child { border-bottom: none; }
.cat-dot  { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.cat-name { font-size: 0.85rem; font-weight: 700; color: #0f172a; }
.cat-sub  { font-size: 0.74rem; color: #64748b; }

/* ── Reorder alerts ── */
.reorder-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid #f3f4f6;
}
.reorder-row:last-child { border-bottom: none; }
.reorder-name { font-size: 0.85rem; font-weight: 700; color: #0f172a; }
.reorder-sub  { font-size: 0.74rem; color: #64748b; margin-top: 2px; }
.urg-badge {
    font-size: 0.68rem; font-weight: 800;
    padding: 4px 9px; border-radius: 999px;
    white-space: nowrap; flex-shrink: 0;
    letter-spacing: 0.02em;
}
.urg-urgent  { background: #fee2e2; color: #b91c1c; }
.urg-pending { background: #fef3c7; color: #a16207; }
.urg-ordered { background: #dbeafe; color: #1d4ed8; }

/* ── Header buttons ── */
.inv-btn {
    padding: 9px 16px; border-radius: 10px;
    font-size: 0.83rem; font-weight: 700;
    border: none; cursor: pointer;
    display: flex; align-items: center; gap: 6px;
    transition: all 0.18s ease;
    box-shadow: 0 6px 14px rgba(34, 197, 94, 0.18);
}
.inv-btn:hover { filter: brightness(0.96); transform: translateY(-1px); }
.inv-btn-outline { background: #f3f4f6; color: #333; border: 1px solid #ddd; box-shadow: none; }
.inv-btn-green   { background: var(--color-primary); color: #fff; }
.inv-btn-blue    { background: linear-gradient(180deg, #60a5fa, #2563eb); color: #fff; }
.inv-btn-sm { padding: 7px 12px; border-radius: 8px; font-size: 0.78rem; border: 1px solid #dfe7f2; cursor: pointer; display: flex; align-items: center; gap: 6px; background: #fff; color: #334155; box-shadow: 0 4px 10px rgba(15, 23, 42, 0.03); }
.inv-btn-outline-sm { background: linear-gradient(180deg, #ffffff, #f8fafc); }
.inventory-section-tabs {display:flex;gap:10px;flex-wrap:wrap;margin:0 0 18px;}
.inventory-section-tab {display:inline-flex;align-items:center;gap:9px;border:1px solid #dbe3e1;border-radius:10px;padding:10px 16px;background:#fff;color:#254238;text-decoration:none;font-weight:700;font-size:.88rem;}
.inventory-section-tab.selected {background:#1d4d3c;color:white;border-color:#1d4d3c;}
.inventory-section-tab span {font-size:.78rem;opacity:.85;}

/* Pick-up Registration look (values mirror pages/reservations.php) */
.page-header { align-items: flex-end; margin-bottom: 28px; }
.page-eyebrow { font-size: 13px; font-weight: 600; color: var(--color-accent-ink); margin-bottom: 4px; }
.page-header h2 { margin: 0; font-size: 34px; font-weight: 700; letter-spacing: -0.025em; line-height: 1.1; color: #1D1D1F; text-transform: none; }
.inv-btn { height: 44px; padding: 0 20px; border-radius: 999px; font-size: 15px; font-weight: 600; box-shadow: none; }
.inv-btn:hover { filter: none; transform: none; }
.inv-btn-green { background: var(--color-primary); }
.inv-btn-green:hover { background: var(--color-primary-hover); }
.inv-btn-outline { background: #FFFFFF; color: #1D1D1F; border: 1px solid var(--color-border); }
.inv-btn-outline:hover { background: rgba(118,118,128,0.08); }

.inventory-section-tabs,
.inv-view-toggle { display: inline-flex; gap: 2px; padding: 2px; margin: 0 12px 24px 0; background: rgba(118,118,128,0.12); border: 0; border-radius: 12px; box-shadow: none; }
.inv-toolbar { display: inline-flex; margin: 0; padding: 0; background: none; border: 0; box-shadow: none; }
.inventory-section-tab,
.inv-view-btn { min-height: 40px; padding: 0 20px; border: 0; border-radius: 10px; background: transparent; color: #3A3A3C; font-size: 14px; font-weight: 500; box-shadow: none; }
.inventory-section-tab:hover:not(.selected),
.inv-view-btn:hover:not(.active) { color: #1D1D1F; }
.inventory-section-tab.selected,
.inv-view-btn.active { background: #FFFFFF; color: #1D1D1F; font-weight: 600; border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.12), 0 1px 1px rgba(0,0,0,.04); }
.inventory-section-tab span { color: var(--color-text-muted); opacity: 1; font-variant-numeric: tabular-nums; }

.inv-filter-bar,
.inv-card { background: #FFFFFF; border: 0; border-radius: 20px; box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04); color: #1D1D1F; }
.inv-card { padding: 20px 24px 24px; }
.inv-card-header { margin-bottom: 16px; padding-bottom: 0; border-bottom: 0; }
.inv-card-title { font-size: 20px; font-weight: 600; letter-spacing: -0.015em; color: #1D1D1F; }
.inv-filter-group label { font-size: 13px; font-weight: 500; color: var(--color-text-muted); }
.inv-select { border-radius: 12px; border-color: var(--color-border); color: #1D1D1F; box-shadow: none; }
.inv-select:focus { border-color: var(--color-primary); box-shadow: 0 0 0 3px rgba(31, 51, 46, 0.3); }

.inv-table th { background: transparent; color: var(--color-text-muted); font-size: 12px; font-weight: 600; }
.inv-table tr:hover td { background: rgba(118,118,128,0.05); }
.inv-item-name { font-size: 15px; font-weight: 600; color: #1D1D1F; }
.inv-item-card { border: 1px solid var(--color-border); border-radius: 16px; box-shadow: none; }

.inv-action-btn.inv-action-text,
.inv-action-btn.inv-action-text.alt,
.inv-action-btn.inv-action-text.neutral { padding: 6px 10px; border: 0; border-radius: 10px; background: transparent; color: #1D1D1F; font-size: 14px; font-weight: 600; box-shadow: none; }
.inv-action-btn.inv-action-text:hover { background: rgba(118,118,128,0.08); box-shadow: none; transform: none; }
.inv-action-btn.inv-action-text.record-action-btn.edit { background: transparent; color: #1C6B45; }
.inv-action-btn.inv-action-text.record-action-btn.delete { background: transparent; color: #C62D33; }
.inv-btn-sm { border-radius: 999px; border-color: var(--color-border); color: #1D1D1F; font-weight: 600; box-shadow: none; background: #FFFFFF; }

@media (max-width: 720px) {
    .page-header h2 { font-size: 30px; }
    .inventory-section-tabs, .inv-view-toggle { display: flex; margin-right: 0; }
    .inv-toolbar { display: block; }
    .inventory-section-tab, .inv-view-btn { flex: 1; justify-content: center; padding: 0 12px; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>