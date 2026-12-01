<?php
require_once __DIR__ . '/../config/datastore.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Notification.php';

class Inventory {
    private $db;
    private $pdo;

    public function __construct() {
        $this->db = DataStore::getInstance();
        try {
            $this->pdo = Database::getInstance()->getConnection();
        } catch (Throwable $e) {
            $this->pdo = null;
        }
    }

    // ── Digital Inventory Entry with automatic checking ─────────────────────

    /** True if an item with the same name+category already exists (case-insensitive). */
    public function findDuplicate($itemName, $category, $excludeId = null) {
        if (!$this->pdo) return null;
        try {
            $sql = "SELECT * FROM inventory_items WHERE LOWER(item_name) = LOWER(?) AND LOWER(category) = LOWER(?)";
            $params = [$itemName, $category];
            if ($excludeId) { $sql .= " AND id != ?"; $params[] = $excludeId; }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function create($data, $staffId = null) {
        try {
            $itemData = [
                'item_name' => $data['item_name'],
                'category' => $data['category'],
                'casket_type' => $data['casket_type'] ?? null,
                'item_type' => $data['item_type'] ?? 'consumable',
                'sku' => $data['sku'] ?? null,
                'quantity' => 0,
                'minimum_stock' => max(0, (int)($data['minimum_stock'] ?? 0)),
                'unit_price' => $data['unit_price'] ?? 0,
                'supplier' => $data['supplier'] ?? '',
                'last_restocked' => $data['last_restocked'] ?? null
            ];

            $newId = $this->db->insert('inventory_items', $itemData);
            if ($newId !== false) {
                $this->logTransaction($newId, 'create', $itemData['quantity'], $staffId,
                    'Added new item: ' . $itemData['item_name'], null, null, $itemData['quantity']);
                $this->checkLowStockAndNotify($newId);
            }
            return $newId !== false;
        } catch(Exception $e) {
            error_log("Create inventory error: " . $e->getMessage());
            return false;
        }
    }

    public function update($id, $data, $staffId = null) {
        try {
            $before = $this->getById($id);
            if (!$before) {
                return false;
            }

            $updateData = [
                'item_name' => $data['item_name'],
                'category' => $data['category'],
                'casket_type' => $data['casket_type'] ?? null,
                'item_type' => $data['item_type'] ?? ($before['item_type'] ?? 'consumable'),
                'sku' => $data['sku'] ?? ($before['sku'] ?? null),
                'minimum_stock' => max(0, (int)($data['minimum_stock'] ?? ($before['minimum_stock'] ?? 0))),
                'unit_price' => $data['unit_price'] ?? ($before['unit_price'] ?? 0),
                'supplier' => $data['supplier'] ?? ($before['supplier'] ?? ''),
                'last_restocked' => $data['last_restocked'] ?? ($before['last_restocked'] ?? null)
            ];

            $result = $this->db->update('inventory_items', $id, $updateData);
            if ($result && $before) {
                $notes = 'Updated item details';
                $this->logTransaction($id, 'product_update', 0, $staffId, $notes, null, null, $before['quantity']);
            }
            return $result;
        } catch(Exception $e) {
            error_log("Update inventory error: " . $e->getMessage());
            return false;
        }
    }

    /** Update only the reorder threshold for one item; stock quantity remains controlled by stock-in/out actions. */
    public function setReorderLevel($id, $minimumStock, $staffId = null) {
        try {
            $item = $this->getById($id);
            if (!$item) {
                return ['success' => false, 'message' => 'Item not found'];
            }

            $previousQuantity = (int)$item['quantity'];
            $previousMinimum = (int)$item['minimum_stock'];
            $threshold = max(0, (int)$minimumStock);
            $ok = $this->db->update('inventory_items', $id, ['minimum_stock' => $threshold]);
            $lowStockAlert = null;
            if ($ok) {
                $this->logTransaction($id, 'reorder_level_update', 0, $staffId,
                    'Updated reorder level to ' . $threshold . ' for ' . $item['item_name'], null, null, (int)$item['quantity']);
                $lowStockAlert = $this->checkLowStockAndNotify($id, $previousQuantity, $previousMinimum);
            }

            return ['success' => (bool)$ok, 'message' => $ok ? 'Reorder level updated' : 'Failed to update reorder level', 'minimum_stock' => $threshold, 'low_stock_alert' => $lowStockAlert];
        } catch (Exception $e) {
            error_log('Set reorder level error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update reorder level'];
        }
    }

    public function delete($id, $staffId = null) {
        try {
            $item = $this->getById($id);
            $result = $this->db->delete('inventory_items', $id);
            if ($result && $item) {
                $this->logTransaction($id, 'delete', -1 * (int)$item['quantity'], $staffId,
                    'Deleted item: ' . $item['item_name'], null, null, 0);
            }
            return $result;
        } catch(Exception $e) {
            error_log("Delete inventory error: " . $e->getMessage());
            return false;
        }
    }

    /** Update supplier and reorder threshold without changing item identity or stock quantity. */
    public function updateStockMetadata($id, $supplier = null, $minimumStock = null, $staffId = null) {
        try {
            $item = $this->getById($id);
            if (!$item) return false;

            $data = [];
            if ($supplier !== null) {
                $data['supplier'] = trim((string)$supplier);
            }
            if ($minimumStock !== null) {
                $data['minimum_stock'] = max(0, (int)$minimumStock);
            }

            if (empty($data)) return true;

            $ok = $this->db->update('inventory_items', $id, $data);
            if ($ok) {
                $this->logTransaction($id, 'stock_metadata_update', 0, $staffId,
                    'Updated stock metadata for ' . $item['item_name'], null, null, (int)$item['quantity']);
            }
            return $ok;
        } catch (Exception $e) {
            error_log('Update stock metadata error: ' . $e->getMessage());
            return false;
        }
    }

    // ── Automatic Stock Deduction (release for service use / consumable usage) ──

    /** Deduct stock when an item is used/released for a service. Optionally linked to a reservation. */
    public function release($id, $qty, $staffId = null, $reservationId = null, $notes = null) {
        $qty = abs((int)$qty);
        if ($qty <= 0) return ['success' => false, 'message' => 'Quantity must be greater than zero'];

        $item = $this->getById($id);
        if (!$item) return ['success' => false, 'message' => 'Item not found'];
        if ((int)$item['quantity'] < $qty) {
            return ['success' => false, 'message' => 'Not enough stock available (only ' . $item['quantity'] . ' left)'];
        }

        $newQty = (int)$item['quantity'] - $qty;
        $ok = $this->db->update('inventory_items', $id, ['quantity' => $newQty]);
        $lowStockAlert = null;
        if ($ok) {
            $this->logTransaction($id, 'stock_out', -$qty, $staffId,
                $notes ?: ('Released ' . $qty . ' unit(s) for service use'), 'reservation', $reservationId, $newQty);
            $lowStockAlert = $this->checkLowStockAndNotify($id, (int)$item['quantity'], (int)$item['minimum_stock']);
        }
        return ['success' => (bool)$ok, 'message' => $ok ? 'Stock released' : 'Failed to release stock', 'new_quantity' => $newQty, 'low_stock_alert' => $lowStockAlert];
    }

    /** Restock (add units back), e.g. new delivery from supplier. */
    public function restock($id, $quantity, $staffId = null, $notes = null, $supplier = '') {
        try {
            $item = $this->getById($id);
            if (!$item) return false;
            $qty = abs((int)$quantity);
            $newQuantity = (int)$item['quantity'] + $qty;
            $ok = $this->db->update('inventory_items', $id, [
                'quantity' => $newQuantity,
                'last_restocked' => date('Y-m-d')
            ]);
            if ($ok) {
                $details = [];
                if (trim((string)$supplier) !== '') $details[] = 'Supplier: ' . trim((string)$supplier);
                if (trim((string)$notes) !== '') $details[] = trim((string)$notes);
                $logNotes = $details ? implode(' | ', $details) : 'Stocked in ' . $qty . ' unit(s)';
                $this->logTransaction($id, 'stock_in', $qty, $staffId, $logNotes, null, null, $newQuantity);
            }
            return $ok;
        } catch(Exception $e) {
            error_log("Restock error: " . $e->getMessage());
            return false;
        }
    }

    /** Record an order without increasing on-hand inventory. Stock changes only on receipt via Stock In. */
    public function recordReorder($id, $quantity, $supplier = '', $notes = '', $minimumStock = null, $staffId = null) {
        $item = $this->getById($id);
        $quantity = (int)$quantity;
        if (!$item) return ['success' => false, 'message' => 'Item not found'];
        if ($quantity < 1) return ['success' => false, 'message' => 'Order quantity must be at least 1'];
        if ($minimumStock !== null && (int)$minimumStock < 0) {
            return ['success' => false, 'message' => 'Low-stock threshold cannot be negative'];
        }

        $lowStockAlert = null;
        if ($minimumStock !== null && (int)$minimumStock !== (int)$item['minimum_stock']) {
            $ok = $this->db->update('inventory_items', $id, ['minimum_stock' => (int)$minimumStock]);
            if (!$ok) return ['success' => false, 'message' => 'Failed to save low-stock threshold'];
            $this->logTransaction($id, 'reorder_level_update', 0, $staffId,
                'Updated low-stock threshold to ' . (int)$minimumStock, null, null, (int)$item['quantity']);
            $lowStockAlert = $this->checkLowStockAndNotify($id, (int)$item['quantity'], (int)$item['minimum_stock']);
        }

        $details = 'Order placed for ' . $quantity . ' unit(s)';
        if (trim((string)$supplier) !== '') {
            $details .= ' from ' . trim((string)$supplier);
        }
        if (trim((string)$notes) !== '') {
            $details .= '. ' . trim((string)$notes);
        }

        $this->logTransaction($id, 'reorder_stock', 0, $staffId, $details, 'supplier', null, (int)$item['quantity']);
        return [
            'success' => true,
            'message' => 'Order for ' . $quantity . ' unit(s) recorded. On-hand stock remains ' . (int)$item['quantity'] . ' units; use Stock In when the delivery arrives.',
            'quantity_ordered' => $quantity,
            'current_quantity' => (int)$item['quantity'],
            'minimum_stock' => $minimumStock === null ? (int)$item['minimum_stock'] : (int)$minimumStock,
            'low_stock_alert' => $lowStockAlert
        ];
    }

    // ── Damaged Item Reporting and Adjustment Management ────────────────────

    /**
     * Record a stock adjustment with a reason (damaged, lost, found, correction).
     * Positive $delta increases stock, negative reduces it.
     */
    public function adjust($id, $delta, $reason, $staffId = null, $notes = null) {
        $item = $this->getById($id);
        if (!$item) return ['success' => false, 'message' => 'Item not found'];

        $delta = (int)$delta;
        $newQty = max(0, (int)$item['quantity'] + $delta);
        $ok = $this->db->update('inventory_items', $id, ['quantity' => $newQty]);
        $lowStockAlert = null;
        if ($ok) {
            $action = in_array($reason, ['damaged', 'lost', 'found', 'correction']) ? $reason : 'adjustment';
            $label = ucfirst($reason) . ' adjustment';
            $this->logTransaction($id, $action, $newQty - (int)$item['quantity'], $staffId,
                $notes ? "$label: $notes" : $label, null, null, $newQty);
            if ($delta < 0) $lowStockAlert = $this->checkLowStockAndNotify($id, (int)$item['quantity'], (int)$item['minimum_stock']);
        }
        return ['success' => (bool)$ok, 'message' => $ok ? 'Adjustment recorded' : 'Failed to record adjustment', 'new_quantity' => $newQty, 'low_stock_alert' => $lowStockAlert];
    }

    // ── Timestamped Inventory Activity Log / User-Based Audit Trail ─────────

    private function logTransaction($inventoryId, $action, $quantityChange, $staffId, $notes, $referenceType = null, $referenceId = null, $balanceAfter = null) {
        if (!$this->pdo) return;
        try {
            $staffId = $staffId ?? ($_SESSION['user_id'] ?? null);
            $stmt = $this->pdo->prepare("
                INSERT INTO inventory_log (inventory_id, action, quantity_change, staff_id, notes, reference_type, reference_id, balance_after, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$inventoryId, $action, $quantityChange, $staffId, $notes, $referenceType, $referenceId, $balanceAfter]);
        } catch (Throwable $e) {
            error_log('Inventory::logTransaction error: ' . $e->getMessage());
        }
    }

    /** Full timestamped history for one item, most recent first. */
    public function getHistory($id, $limit = 500, $startDate = null, $endDate = null, $transactionType = 'all') {
        if (!$this->pdo) return [];
        try {
            $sql = "
                SELECT l.*, s.full_name AS staff_name
                FROM inventory_log l
                LEFT JOIN staff s ON s.id = l.staff_id
                WHERE l.inventory_id = ?";
            $params = [(int)$id];

            if ($startDate) {
                $sql .= " AND DATE(l.created_at) >= ?";
                $params[] = $startDate;
            }
            if ($endDate) {
                $sql .= " AND DATE(l.created_at) <= ?";
                $params[] = $endDate;
            }

            $actionGroups = [
                'reorder' => ['reorder_level_update', 'reorder_stock'],
                'stock_in' => ['stock_in', 'restock'],
                'stock_out' => ['stock_out', 'release', 'usage', 'damaged', 'defective', 'lost', 'correction'],
            ];
            if (isset($actionGroups[$transactionType])) {
                $actions = $actionGroups[$transactionType];
                $sql .= ' AND l.action IN (' . implode(',', array_fill(0, count($actions), '?')) . ')';
                $params = array_merge($params, $actions);
            }

            $sql .= ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . max(1, (int)$limit);
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Inventory::getHistory error: ' . $e->getMessage());
            return [];
        }
    }

    // ── Inventory Monitoring and Stock Alerts ────────────────────────────────

    private function checkLowStockAndNotify($id, $previousQuantity = null, $previousMinimum = null) {
        $item = $this->getById($id);
        if (!$item) return null;
        $qty = (int)$item['quantity'];
        $min = (int)$item['minimum_stock'];
        $wasLow = $previousQuantity !== null && $previousMinimum !== null
            && (int)$previousQuantity <= (int)$previousMinimum;
        if ($wasLow || $qty > $min) return null;

        try {
            $notification = new Notification();
            if ($qty <= 0) {
                $title = 'Out of stock: ' . $item['item_name'];
                $message = $item['item_name'] . ' (' . $item['category'] . ') is now out of stock.';
            } else {
                $label = ($item['item_type'] ?? '') === 'casket' ? 'Low casket stock' : 'Low stock alert';
                $title = $label . ': ' . $item['item_name'];
                $message = $item['item_name'] . ' has ' . $qty . ' unit(s) left (minimum ' . $min . ').';
            }
            $notification->notifyOptedInStaff('inventory', $title, $message);
            return ['title' => $title, 'message' => $message];
        } catch (Throwable $e) {
            error_log('Inventory low-stock notification error: ' . $e->getMessage());
            return null;
        }
    }

    public function getById($id) {
        return $this->db->findOne('inventory_items', ['id' => $id]);
    }

    public function getAll($filters = [], $limit = null, $offset = 0) {
        $items = $this->db->read('inventory_items');

        // Apply filters
        if (!empty($filters['category'])) {
            $items = array_filter($items, function($item) use ($filters) {
                return $item['category'] == $filters['category'];
            });
        }

        if (!empty($filters['item_type'])) {
            $items = array_filter($items, function($item) use ($filters) {
                return ($item['item_type'] ?? 'consumable') == $filters['item_type'];
            });
        }

        if (!empty($filters['search'])) {
            $search = strtolower($filters['search']);
            $items = array_filter($items, function($item) use ($search) {
                return strpos(strtolower($item['item_name']), $search) !== false ||
                       strpos(strtolower($item['supplier'] ?? ''), $search) !== false ||
                       strpos(strtolower($item['sku'] ?? ''), $search) !== false;
            });
        }

        if (isset($filters['low_stock']) && $filters['low_stock']) {
            $items = array_filter($items, function($item) {
                return $item['quantity'] <= $item['minimum_stock'];
            });
        }

        // Sort by item name
        usort($items, function($a, $b) {
            return strcmp($a['item_name'], $b['item_name']);
        });

        if ($limit) {
            $items = array_slice($items, $offset, $limit);
        }

        return array_values($items);
    }

    public function getTotalCount() {
        $items = $this->db->read('inventory_items');
        return count($items);
    }

    public function getLowStockCount() {
        $items = $this->db->read('inventory_items');
        $count = 0;
        foreach ($items as $item) {
            if ($item['quantity'] <= $item['minimum_stock']) {
                $count++;
            }
        }
        return $count;
    }

    public function getLowStockItems() {
        $items = $this->db->read('inventory_items');
        $lowStock = array_filter($items, function($item) {
            return $item['quantity'] <= $item['minimum_stock'];
        });

        usort($lowStock, function($a, $b) {
            return strcmp($a['item_name'], $b['item_name']);
        });

        return array_values($lowStock);
    }

    public function getCategories() {
        $items = $this->db->read('inventory_items');
        $categories = [];
        foreach ($items as $item) {
            if (!in_array($item['category'], $categories)) {
                $categories[] = $item['category'];
            }
        }
        sort($categories);
        return $categories;
    }

    public function updateQuantity($id, $quantity) {
        try {
            return false;
        } catch(Exception $e) {
            error_log("Update quantity error: " . $e->getMessage());
            return false;
        }
    }

    public function adjustQuantity($id, $adjustment) {
        try {
            $item = $this->db->findOne('inventory_items', ['id' => $id]);
            if ($item) {
                $newQuantity = $item['quantity'] + $adjustment;
                return $this->db->update('inventory_items', $id, ['quantity' => $newQuantity]);
            }
            return false;
        } catch(Exception $e) {
            error_log("Adjust quantity error: " . $e->getMessage());
            return false;
        }
    }

    // ── Automatic Inventory Report Generation ────────────────────────────────

    /**
     * Combines available stock, low-stock items, and inventory usage into one report.
     */
    public function generateReport($startDate = null, $endDate = null, $transactionType = 'all') {
        $startDate = $startDate ?: date('Y-m-d', strtotime('-30 days'));
        $endDate = $endDate ?: date('Y-m-d');
        $transactionType = strtolower((string)$transactionType);

        $validActions = [
            'all' => ['stock_in', 'restock', 'reorder_level_update', 'reorder_stock', 'stock_out', 'release', 'usage', 'damaged', 'defective', 'lost', 'adjustment', 'create', 'product_update', 'delete'],
            'stock_in' => ['stock_in', 'restock', 'reorder_stock'],
            'reorder' => ['reorder_level_update', 'reorder_stock'],
            'stock_out' => ['stock_out', 'release', 'usage', 'damaged', 'defective', 'lost', 'adjustment'],
        ];

        $actions = $validActions[$transactionType] ?? $validActions['all'];

        $report = [
            'range' => ['start' => $startDate, 'end' => $endDate],
            'total_items' => $this->getTotalCount(),
            'low_stock_items' => $this->getLowStockItems(),
            'used_items' => [],
            'rows' => [],
            'transaction_type' => $transactionType,
        ];

        if (!$this->pdo) return $report;

        try {
            $placeholders = implode(',', array_fill(0, count($actions), '?'));
            $sql = "
                SELECT l.*, i.item_name, i.category, i.item_type
                FROM inventory_log l
                JOIN inventory_items i ON i.id = l.inventory_id
                WHERE DATE(l.created_at) BETWEEN ? AND ?
                  AND l.action IN ($placeholders)
                ORDER BY l.created_at DESC, l.id DESC";

            $params = [$startDate, $endDate, ...$actions];
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            $rows = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $log) {
                $quantityChange = (float)($log['quantity_change'] ?? 0);
                $balanceAfter = $log['balance_after'] !== null ? (float)$log['balance_after'] : null;

                if ($balanceAfter !== null) {
                    $beginningInventory = $quantityChange >= 0 ? $balanceAfter - $quantityChange : $balanceAfter + abs($quantityChange);
                } else {
                    $beginningInventory = 0;
                }

                $endingInventory = $balanceAfter !== null ? $balanceAfter : ($beginningInventory + $quantityChange);
                $rows[] = [
                    'id' => $log['id'],
                    'item_name' => $log['item_name'],
                    'category' => $log['category'],
                    'item_type' => $log['item_type'],
                    'transaction_type' => $this->normalizeTransactionType($log['action']),
                    'action' => $log['action'],
                    'beginning_inventory' => (int)$beginningInventory,
                    'inventory_added' => (int)max(0, $quantityChange),
                    'ending_inventory' => (int)$endingInventory,
                    'date' => date('Y-m-d', strtotime($log['created_at'])),
                    'time' => date('H:i:s', strtotime($log['created_at'])),
                    'created_at' => $log['created_at'],
                ];
            }

            $report['rows'] = $rows;
        } catch (Throwable $e) {
            error_log('Inventory::generateReport rows error: ' . $e->getMessage());
        }

        try {
            $sql = "
                SELECT i.item_name, i.category, i.item_type,
                       SUM(CASE WHEN l.quantity_change < 0 THEN -l.quantity_change ELSE 0 END) AS used_qty
                FROM inventory_log l
                JOIN inventory_items i ON i.id = l.inventory_id
                  WHERE DATE(l.created_at) BETWEEN ? AND ?";
            $params = [$startDate, $endDate];

            if ($transactionType === 'stock_in') {
                $sql .= " AND l.action IN ('stock_in', 'restock')";
            } elseif ($transactionType === 'reorder') {
                $sql .= " AND l.action IN ('reorder_level_update', 'reorder_stock')";
            } elseif ($transactionType === 'stock_out') {
                $sql .= " AND l.action IN ('release', 'stock_out', 'usage')";
            } else {
                $sql .= " AND l.action IN ('release','stock_out','usage','stock_in','restock','reorder_level_update','reorder_stock','damaged','defective','lost')";
            }

            $sql .= " GROUP BY l.inventory_id HAVING used_qty > 0 ORDER BY used_qty DESC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $report['used_items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Inventory::generateReport used_items error: ' . $e->getMessage());
        }

        return $report;
    }

    private function normalizeTransactionType($action) {
        $action = strtolower((string)$action);

        if (in_array($action, ['stock_in', 'restock', 'reorder_stock'])) {
            return 'Stock In';
        }

        if (in_array($action, ['reorder_level_update'])) {
            return 'Reorder';
        }

        if (in_array($action, ['stock_out', 'release', 'usage', 'damaged', 'defective', 'lost', 'adjustment'])) {
            return 'Stock Out';
        }

        if ($action === 'create') {
            return 'Create';
        }

        if ($action === 'product_update') {
            return 'Update';
        }

        return ucfirst(str_replace('_', ' ', $action));
    }
}
