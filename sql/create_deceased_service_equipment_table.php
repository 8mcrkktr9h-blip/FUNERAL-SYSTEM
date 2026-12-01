<?php
function ensureDeceasedServiceEquipmentTable(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS deceased_service_equipment (
        id INT AUTO_INCREMENT PRIMARY KEY,
        deceased_registry_id INT NOT NULL,
        service_package_id INT NULL,
        inventory_id INT NOT NULL,
        quantity INT UNSIGNED NOT NULL,
        price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY deceased_service_equipment_item (deceased_registry_id, inventory_id),
        KEY deceased_service_equipment_package (service_package_id),
        KEY deceased_service_equipment_inventory (inventory_id),
        CONSTRAINT fk_deceased_service_equipment_registry
            FOREIGN KEY (deceased_registry_id) REFERENCES deceased_registry(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Chapel Only records assign equipment without a service package.
    $packageColumn = $pdo->query("SHOW COLUMNS FROM deceased_service_equipment LIKE 'service_package_id'")
        ->fetch(PDO::FETCH_ASSOC);
    if ($packageColumn && $packageColumn['Null'] === 'NO') {
        $pdo->exec('ALTER TABLE deceased_service_equipment MODIFY COLUMN service_package_id INT NULL');
    }
    ensureEquipmentMovementTable($pdo);
}

function ensureEquipmentMovementTable(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_movements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        deceased_registry_id INT NOT NULL,
        service_package_id INT NULL,
        inventory_id INT NOT NULL,
        quantity INT UNSIGNED NOT NULL,
        service_scope VARCHAR(20) NULL,
        destination TEXT NULL,
        status ENUM('reserved','released','in_use','for_return','returned') NOT NULL DEFAULT 'reserved',
        borrowed_by INT NULL,
        returned_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        returned_at DATETIME NULL,
        KEY equipment_movement_registry (deceased_registry_id),
        KEY equipment_movement_package (service_package_id),
        KEY equipment_movement_inventory_status (inventory_id, status),
        CONSTRAINT fk_equipment_movement_registry
            FOREIGN KEY (deceased_registry_id) REFERENCES deceased_registry(id) ON DELETE RESTRICT,
        CONSTRAINT fk_equipment_movement_package
            FOREIGN KEY (service_package_id) REFERENCES service_packages(id) ON DELETE SET NULL,
        CONSTRAINT fk_equipment_movement_inventory
            FOREIGN KEY (inventory_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_return_inspections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        movement_id INT NOT NULL,
        returned_quantity INT UNSIGNED NOT NULL,
        condition_status ENUM('good','damaged','not_working','missing') NOT NULL,
        remarks TEXT NULL,
        inspected_by INT NULL,
        inspected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        batch_token CHAR(32) NULL,
        UNIQUE KEY equipment_return_inspection_batch (movement_id, batch_token, condition_status),
        KEY equipment_return_inspection_staff (inspected_by),
        KEY equipment_return_inspection_time (inspected_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $inspectionColumns = $pdo->query("SHOW COLUMNS FROM equipment_return_inspections")
        ->fetchAll(PDO::FETCH_ASSOC);
    $inspectionColumnNames = array_column($inspectionColumns, 'Field');
    if (!in_array('batch_token', $inspectionColumnNames, true)) {
        $pdo->exec("ALTER TABLE equipment_return_inspections ADD COLUMN batch_token CHAR(32) NULL");
    }
    $inspectionIndexes = $pdo->query("SHOW INDEX FROM equipment_return_inspections")
        ->fetchAll(PDO::FETCH_ASSOC);
    $hasBatchUniqueIndex = false;
    foreach ($inspectionIndexes as $inspectionIndex) {
        if ($inspectionIndex['Key_name'] === 'equipment_return_inspection_batch') {
            $hasBatchUniqueIndex = true;
            break;
        }
    }
    if (!$hasBatchUniqueIndex) {
        $pdo->exec("ALTER TABLE equipment_return_inspections
            ADD UNIQUE KEY equipment_return_inspection_batch
            (movement_id, batch_token, condition_status)");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_pickup_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        deceased_registry_id INT NOT NULL,
        driver_id INT NOT NULL,
        helper_id INT NOT NULL,
        assigned_by INT NULL,
        assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY equipment_pickup_assignment_registry (deceased_registry_id),
        KEY equipment_pickup_assignment_driver (driver_id),
        KEY equipment_pickup_assignment_helper (helper_id),
        KEY equipment_pickup_assignment_staff (assigned_by)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_return_pickup_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        deceased_registry_id INT NOT NULL,
        driver_id INT NOT NULL,
        helper_id INT NOT NULL,
        return_due_at DATETIME NULL,
        assigned_by INT NULL,
        assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY equipment_return_pickup_assignment_registry (deceased_registry_id),
        KEY equipment_return_pickup_assignment_driver (driver_id),
        KEY equipment_return_pickup_assignment_helper (helper_id),
        KEY equipment_return_pickup_assignment_staff (assigned_by),
        KEY equipment_return_pickup_assignment_due (return_due_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_condition_recoveries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        inspection_id INT NOT NULL,
        recovered_quantity INT UNSIGNED NOT NULL,
        recovery_condition ENUM('good','damaged','not_working') NOT NULL,
        remarks TEXT NULL,
        resolved_by INT NULL,
        resolved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY equipment_condition_recovery_inspection (inspection_id),
        KEY equipment_condition_recovery_staff (resolved_by),
        KEY equipment_condition_recovery_time (resolved_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $columnRows = $pdo->query("SHOW COLUMNS FROM equipment_movements")->fetchAll(PDO::FETCH_ASSOC);
    $columns = array_column($columnRows, 'Field');
    $legacyMovementTable = !in_array('deceased_registry_id', $columns, true);
    $needsStatusBackfill = !in_array('status', $columns, true);
    $createdAtColumn = null;
    $statusColumn = null;
    foreach ($columnRows as $columnRow) {
        if ($columnRow['Field'] === 'created_at') {
            $createdAtColumn = $columnRow;
        } elseif ($columnRow['Field'] === 'status') {
            $statusColumn = $columnRow;
        }
    }
    $columnMigrations = [
        'deceased_registry_id' => 'INT NULL',
        'service_package_id' => 'INT NULL',
        'service_scope' => 'VARCHAR(20) NULL',
        'destination' => 'TEXT NULL',
        'status' => "ENUM('reserved','released','in_use','for_return','returned') NOT NULL DEFAULT 'reserved'",
        'borrowed_by' => 'INT NULL',
        'returned_by' => 'INT NULL',
        'created_at' => 'DATETIME NULL',
        'returned_at' => 'DATETIME NULL',
    ];
    foreach ($columnMigrations as $column => $definition) {
        if (!in_array($column, $columns, true)) {
            $pdo->exec("ALTER TABLE equipment_movements ADD COLUMN `$column` $definition");
        }
    }

    if ($legacyMovementTable && in_array('reservation_id', $columns, true)) {
        $pdo->exec("
            UPDATE equipment_movements em
            JOIN deceased_registry dr ON dr.reservation_id = em.reservation_id
            SET em.deceased_registry_id = dr.id
            WHERE em.deceased_registry_id IS NULL
        ");
    }
    if ($legacyMovementTable && in_array('package_id', $columns, true)) {
        $pdo->exec("
            UPDATE equipment_movements
            SET service_package_id = package_id
            WHERE service_package_id IS NULL AND package_id IS NOT NULL
        ");
    }
    if ($legacyMovementTable && in_array('staff_id', $columns, true)) {
        $pdo->exec("
            UPDATE equipment_movements
            SET borrowed_by = staff_id
            WHERE borrowed_by IS NULL AND staff_id IS NOT NULL
        ");
    }
    if ($needsStatusBackfill && in_array('direction', $columns, true)) {
        $movementDate = in_array('moved_at', $columns, true) ? 'moved_at' : 'created_at';
        $pdo->exec("
            UPDATE equipment_movements
            SET status = CASE
                    WHEN LOWER(direction) IN ('in', 'stock_in', 'return', 'returned', 'checkin', 'check_in')
                        THEN 'returned'
                    ELSE 'in_use'
                END,
                returned_at = CASE
                    WHEN LOWER(direction) IN ('in', 'stock_in', 'return', 'returned', 'checkin', 'check_in')
                        THEN COALESCE(returned_at, `$movementDate`)
                    ELSE returned_at
                END
        ");
    }

    $expectedStatusType = "enum('reserved','released','in_use','for_return','returned')";
    if (!$needsStatusBackfill && $statusColumn && strtolower($statusColumn['Type']) !== $expectedStatusType) {
        $pdo->exec("
            ALTER TABLE equipment_movements
            MODIFY COLUMN status ENUM('borrowed','reserved','released','in_use','for_return','returned') NOT NULL DEFAULT 'reserved'
        ");
        if (in_array('direction', $columns, true)) {
            $returnDateColumn = in_array('moved_at', $columns, true) ? 'moved_at' : 'created_at';
            $pdo->exec("
                UPDATE equipment_movements
                SET status = 'returned',
                    returned_at = COALESCE(returned_at, `$returnDateColumn`)
                WHERE LOWER(direction) IN ('in', 'stock_in', 'return', 'returned', 'checkin', 'check_in')
            ");
        }
        $pdo->exec("UPDATE equipment_movements SET status = 'in_use' WHERE status = 'borrowed'");
        $pdo->exec("
            ALTER TABLE equipment_movements
            MODIFY COLUMN status ENUM('reserved','released','in_use','for_return','returned') NOT NULL DEFAULT 'reserved'
        ");
    }

    if (in_array('moved_at', $columns, true)) {
        $pdo->exec("
            UPDATE equipment_movements
            SET created_at = COALESCE(created_at, moved_at, CURRENT_TIMESTAMP)
            WHERE created_at IS NULL
        ");
    } else {
        $pdo->exec("
            UPDATE equipment_movements
            SET created_at = CURRENT_TIMESTAMP
            WHERE created_at IS NULL
        ");
    }
    if ($createdAtColumn === null || $createdAtColumn['Null'] === 'YES') {
        $pdo->exec('ALTER TABLE equipment_movements MODIFY COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    $pdo->exec("
        UPDATE equipment_movements em
        JOIN deceased_registry dr ON dr.id = em.deceased_registry_id
        LEFT JOIN chapels ch ON ch.id = dr.chapel_id
        SET em.service_scope = COALESCE(
                NULLIF(em.service_scope, ''),
                NULLIF(dr.service_scope, ''),
                IF(dr.chapel_id IS NOT NULL, 'chapel', 'home')
            ),
            em.destination = COALESCE(
                NULLIF(em.destination, ''),
                CASE
                    WHEN COALESCE(NULLIF(dr.service_scope, ''), IF(dr.chapel_id IS NOT NULL, 'chapel', 'home')) = 'chapel'
                        THEN COALESCE(NULLIF(dr.chapel_other_name, ''), ch.name, '')
                    WHEN COALESCE(NULLIF(dr.service_scope, ''), IF(dr.chapel_id IS NOT NULL, 'chapel', 'home')) = 'home'
                        THEN COALESCE(dr.interment_location, '')
                    ELSE ''
                END
            )
        WHERE em.deceased_registry_id IS NOT NULL
          AND (em.service_scope IS NULL OR em.destination IS NULL)
    ");

    require_once __DIR__ . '/../includes/equipment_tracking.php';
    ensureEquipmentTrackingSchema($pdo);
}

/**
 * Chapel Only equipment works like a service package choice: staff pick one of the packages offered for
 * Chapel Only (Service Packages → "Offer this package's equipment for Chapel Only registrations"), or
 * explicitly choose "No equipment". The choice is stored on the registry record.
 *
 *   service_packages.chapel_only_equipment   1 = offered in the Chapel Only equipment dropdown
 *   service_packages.is_chapel_only_default  1 = picked automatically for new Chapel Only records (only one)
 *   deceased_registry.equipment_package_id   package whose equipment was assigned (Chapel Only)
 *   deceased_registry.equipment_opt_out      1 = staff chose to continue with no equipment
 *
 * Self-migrating; call before any transaction (DDL would commit it).
 */
function ensureChapelOnlyEquipmentSchema(PDO $pdo) {
    static $ready = false;
    if ($ready) return;
    $columns = [
        'service_packages' => ['chapel_only_equipment' => 'TINYINT(1) NOT NULL DEFAULT 0', 'is_chapel_only_default' => 'TINYINT(1) NOT NULL DEFAULT 0'],
        'deceased_registry' => ['equipment_package_id' => 'INT NULL', 'equipment_opt_out' => 'TINYINT(1) NOT NULL DEFAULT 0'],
    ];
    foreach ($columns as $table => $definitions) {
        if (!$pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetchColumn()) continue;
        foreach ($definitions as $column => $definition) {
            if (!$pdo->query("SHOW COLUMNS FROM {$table} LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec("ALTER TABLE {$table} ADD COLUMN `{$column}` {$definition}");
            }
        }
    }
    // The earlier single "Chapel Only equipment package" setting becomes the first offered package.
    try {
        $legacy = (int)$pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'chapel_only_equipment_package_id'")->fetchColumn();
        if ($legacy > 0) {
            $pdo->prepare('UPDATE service_packages SET chapel_only_equipment = 1 WHERE id = ?')->execute([$legacy]);
            $pdo->exec("DELETE FROM app_settings WHERE setting_key = 'chapel_only_equipment_package_id'");
        }
    } catch (Throwable $e) {
        // app_settings not created yet: nothing to migrate
    }
    $ready = true;
}

/** Active packages offered for Chapel Only, each with its equipment items and current stock. */
function getChapelOnlyEquipmentPackages(PDO $pdo) {
    $packages = [];
    $stmt = $pdo->query('SELECT id, name, code, is_chapel_only_default FROM service_packages WHERE chapel_only_equipment = 1 AND is_active = 1 ORDER BY name');
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $package) {
        $items = array_map(static function ($row) {
            return [
                'inventory_id' => (int)$row['inventory_id'],
                'item_name' => $row['item_name'],
                'package_quantity' => max(1, (int)$row['package_quantity']),
                'stock' => max(0, (int)$row['stock']),
                'unit_price' => (float)$row['unit_price'],
            ];
        }, getServicePackageEquipment($pdo, (int)$package['id']));
        $packages[(int)$package['id']] = ['id' => (int)$package['id'], 'name' => $package['name'], 'code' => (string)$package['code'],
            'is_default' => (int)$package['is_chapel_only_default'] === 1, 'items' => $items];
    }
    return $packages;
}

/** The package picked automatically for Chapel Only: the marked default, or the only offered package; else null. */
function defaultChapelOnlyEquipmentPackageId(array $packages) {
    foreach ($packages as $package) {
        if (!empty($package['is_default'])) return (int)$package['id'];
    }
    return count($packages) === 1 ? (int)array_key_first($packages) : null;
}

/**
 * Resolve the Chapel Only equipment for a save. $choice is the posted equipment_package_id:
 * a package id, 'none' (continue with no equipment) or '' (nothing chosen). With $useDefault (new records),
 * '' falls back to the default / only offered package, so equipment stays automatic even without JS.
 * When no package is offered at all, '' saves with no equipment.
 *   - A record that already has equipment keeps it as is, so borrowed or returned items are never disturbed.
 *   - A package must be offered for Chapel Only, active, and have equipment; each item is assigned at its
 *     package quantity, capped at the stock on hand. Short items are still saved and listed in warnings.
 * Returns ['items' => [id => [inventory_id, quantity, unit_price]], 'warnings' => [], 'error' => ?string,
 *          'package_id' => ?int, 'opt_out' => bool, 'kept' => bool].
 */
function resolveChapelOnlyEquipment(PDO $pdo, $registryId, $choice, $useDefault = false) {
    $result = ['items' => [], 'warnings' => [], 'error' => null, 'package_id' => null, 'opt_out' => false, 'kept' => false];
    if ((int)$registryId > 0) {
        $existing = $pdo->prepare("
            SELECT dse.inventory_id, dse.quantity, i.unit_price
            FROM deceased_service_equipment dse
            JOIN inventory_items i ON i.id = dse.inventory_id AND i.item_type = 'equipment'
            WHERE dse.deceased_registry_id = ?
        ");
        $existing->execute([(int)$registryId]);
        foreach ($existing->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result['items'][(int)$row['inventory_id']] = [
                'inventory_id' => (int)$row['inventory_id'],
                'quantity' => (int)$row['quantity'],
                'unit_price' => (float)$row['unit_price'],
            ];
        }
        if ($result['items']) {
            $saved = $pdo->prepare('SELECT equipment_package_id FROM deceased_registry WHERE id = ?');
            $saved->execute([(int)$registryId]);
            $result['package_id'] = ((int)$saved->fetchColumn()) ?: null;
            $result['kept'] = true;
            return $result;
        }
    }

    $choice = is_scalar($choice) ? trim((string)$choice) : '';
    if ($choice === 'none') {
        $result['opt_out'] = true;
        return $result;
    }
    $packages = getChapelOnlyEquipmentPackages($pdo);
    if ($choice === '' && !$packages) {
        $result['opt_out'] = true; // nothing is offered for Chapel Only: save without equipment
        return $result;
    }
    if ($choice === '' && $useDefault) {
        $choice = (string)(defaultChapelOnlyEquipmentPackageId($packages) ?? '');
    }
    $packageId = filter_var($choice, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$packageId) {
        $result['error'] = 'Choose an equipment package for this Chapel Only registration, or choose "Don\'t include equipment".';
        return $result;
    }
    if (!isset($packages[$packageId])) {
        $result['error'] = 'The selected equipment package is not available for Chapel Only. Choose another package.';
        return $result;
    }
    if (!$packages[$packageId]['items']) {
        $result['error'] = 'The package "' . $packages[$packageId]['name'] . '" has no equipment items. Add equipment to it in Service Packages, or choose another package.';
        return $result;
    }
    $result['package_id'] = $packageId;
    foreach ($packages[$packageId]['items'] as $item) {
        $quantity = min($item['package_quantity'], $item['stock']);
        if ($quantity < $item['package_quantity']) {
            $result['warnings'][] = $quantity > 0
                ? "{$item['item_name']}: only {$quantity} of {$item['package_quantity']} available"
                : "{$item['item_name']}: none available";
        }
        if ($quantity < 1) continue;
        $result['items'][$item['inventory_id']] = [
            'inventory_id' => $item['inventory_id'],
            'quantity' => $quantity,
            'unit_price' => $item['unit_price'],
        ];
    }
    return $result;
}

/** Store the Chapel Only equipment choice on the registry record (inside the save transaction). */
function recordChapelOnlyEquipmentChoice(PDO $pdo, $registryId, $packageId, $optOut) {
    $pdo->prepare('UPDATE deceased_registry SET equipment_package_id = ?, equipment_opt_out = ? WHERE id = ?')
        ->execute([$packageId ?: null, $optOut ? 1 : 0, (int)$registryId]);
}

function getDeceasedServiceEquipment(PDO $pdo, $registryId) {
    $stmt = $pdo->prepare('
        SELECT inventory_id, quantity, price
        FROM deceased_service_equipment
        WHERE deceased_registry_id = ?
        ORDER BY id
    ');
    $stmt->execute([(int)$registryId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getServicePackageEquipment(PDO $pdo, $packageId) {
    $stmt = $pdo->prepare("
        SELECT pe.inventory_id, pe.quantity AS package_quantity, pe.price,
               i.item_name, i.category, i.unit_price, i.quantity AS stock
        FROM package_equipment pe
        JOIN inventory_items i ON i.id = pe.inventory_id
        WHERE pe.package_id = ? AND i.item_type = 'equipment'
        ORDER BY i.item_name
    ");
    $stmt->execute([(int)$packageId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function saveDeceasedServiceEquipment(PDO $pdo, $registryId, $packageId, $items, $staffId = null, $serviceScope = 'chapel', $manualSelection = false) {
    $registryId = (int)$registryId;
    $packageId = (int)$packageId;
    $previousItems = getDeceasedServiceEquipment($pdo, $registryId);
    $previousQuantities = [];
    foreach ($previousItems as $item) {
        $previousQuantities[(int)$item['inventory_id']] = (int)$item['quantity'];
    }

    if ($serviceScope === 'travel') {
        $borrowed = $pdo->prepare("
            SELECT id FROM equipment_movements
            WHERE deceased_registry_id = ? AND status <> 'returned'
            FOR UPDATE
        ");
        $borrowed->execute([$registryId]);
        if ($borrowed->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('Mark borrowed equipment as returned before changing this record to Travel.');
        }
        $pdo->prepare('DELETE FROM deceased_service_equipment WHERE deceased_registry_id = ?')->execute([$registryId]);
        return;
    }

    $packageItems = [];
    if ($manualSelection) {
        // Chapel Only: any equipment item may be chosen, priced from the inventory.
        $packageId = 0;
        $manualStmt = $pdo->prepare("
            SELECT id AS inventory_id, unit_price AS price, item_name, quantity AS stock
            FROM inventory_items
            WHERE id = ? AND item_type = 'equipment'
        ");
        foreach ($items as $item) {
            $manualStmt->execute([(int)($item['inventory_id'] ?? 0)]);
            $inventoryItem = $manualStmt->fetch(PDO::FETCH_ASSOC);
            if ($inventoryItem) $packageItems[(int)$inventoryItem['inventory_id']] = $inventoryItem;
        }
    } else {
        $packageStmt = $pdo->prepare("
            SELECT pe.inventory_id, pe.price, i.item_name, i.quantity AS stock
            FROM package_equipment pe
            JOIN inventory_items i ON i.id = pe.inventory_id
            WHERE pe.package_id = ? AND i.item_type = 'equipment'
            ORDER BY pe.inventory_id
            FOR UPDATE
        ");
        $packageStmt->execute([$packageId]);
        foreach ($packageStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $packageItems[(int)$item['inventory_id']] = $item;
        }
    }

    $movementStmt = $pdo->prepare("
        SELECT id, inventory_id, quantity, status
        FROM equipment_movements
        WHERE deceased_registry_id = ?
        ORDER BY id
        FOR UPDATE
    ");
    $movementStmt->execute([$registryId]);
    $movementsByInventory = [];
    foreach ($movementStmt->fetchAll(PDO::FETCH_ASSOC) as $movement) {
        $movementsByInventory[(int)$movement['inventory_id']][] = $movement;
    }

    $requestedQuantities = [];
    foreach ($items as $item) {
        $inventoryId = (int)($item['inventory_id'] ?? 0);
        $quantity = (int)($item['quantity'] ?? 0);
        if ($inventoryId < 1 || $quantity < 1 || isset($requestedQuantities[$inventoryId])) {
            throw new RuntimeException('Invalid equipment selection.');
        }
        if (!isset($packageItems[$inventoryId])) {
            throw new RuntimeException($manualSelection
                ? 'Selected equipment is no longer available.'
                : 'Selected equipment is not assigned to this service package.');
        }
        $requestedQuantities[$inventoryId] = $quantity;
    }

    if (!$manualSelection && $packageItems && !$requestedQuantities) {
        throw new RuntimeException('Select equipment assigned to the selected service package.');
    }
    if (!$manualSelection && !$packageItems && $requestedQuantities) {
        throw new RuntimeException('The selected service package has no assigned equipment.');
    }

    $allInventoryIds = array_unique(array_merge(array_keys($previousQuantities), array_keys($requestedQuantities)));
    sort($allInventoryIds, SORT_NUMERIC);
    $inventoryLock = $pdo->prepare("SELECT id, item_name, item_type, quantity FROM inventory_items WHERE id = ? FOR UPDATE");
    $inventoryUpdate = $pdo->prepare('UPDATE inventory_items SET quantity = ? WHERE id = ?');
    $inventoryLog = $pdo->prepare("
        INSERT INTO inventory_log (inventory_id, action, quantity_change, staff_id, notes, reference_type, reference_id, balance_after, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    // Where the equipment goes, read from the saved interment record (never from the form).
    require_once __DIR__ . '/../includes/equipment_tracking.php';
    ensureEquipmentTrackingSchema($pdo);
    $movementContextStmt = $pdo->prepare("SELECT service_scope FROM deceased_registry WHERE id = ?");
    $movementContextStmt->execute([$registryId]);
    $movementScope = $movementContextStmt->fetchColumn() ?: $serviceScope;
    $movementLocation = resolveEquipmentLocation($pdo, $registryId);
    $movementDestination = $movementLocation && $movementLocation['is_set'] ? equipmentLocationLabel($movementLocation) : '';

    foreach ($allInventoryIds as $inventoryId) {
        $inventoryLock->execute([$inventoryId]);
        $inventory = $inventoryLock->fetch(PDO::FETCH_ASSOC);
        if (!$inventory || $inventory['item_type'] !== 'equipment') {
            throw new RuntimeException('Selected equipment is no longer available.');
        }
        $currentStock = (int)$inventory['quantity'];
        $previousQuantity = $previousQuantities[$inventoryId] ?? 0;
        $requestedQuantity = $requestedQuantities[$inventoryId] ?? 0;
        $inventoryMovements = $movementsByInventory[$inventoryId] ?? [];
        $activeMovement = null;
        $hasReturnedMovement = false;
        foreach ($inventoryMovements as $movement) {
            if ($movement['status'] !== 'returned') $activeMovement = $movement;
            if ($movement['status'] === 'returned') $hasReturnedMovement = true;
        }
        $previousBorrowed = $activeMovement
            ? (int)$activeMovement['quantity']
            : (!$inventoryMovements ? $previousQuantity : 0);
        $preserveReturnedMovement = !$activeMovement && $hasReturnedMovement
            && $previousQuantity === $requestedQuantity;
        $requestedBorrowed = $preserveReturnedMovement ? 0 : $requestedQuantity;

        if ($requestedBorrowed < $previousBorrowed) {
            throw new RuntimeException('Mark borrowed equipment as returned before changing its assigned quantity.');
        }
        $availableToThisRecord = $currentStock + $previousBorrowed;
        if ($requestedBorrowed > $availableToThisRecord) {
            throw new RuntimeException('There is not enough available stock for ' . $inventory['item_name'] . '.');
        }
        $newStock = $currentStock + $previousBorrowed - $requestedBorrowed;
        if ($newStock !== $currentStock) {
            $quantityChange = $newStock - $currentStock;
            $inventoryUpdate->execute([$newStock, $inventoryId]);
            $inventoryLog->execute([
                $inventoryId,
                $quantityChange > 0 ? 'stock_in' : 'release',
                $quantityChange,
                $staffId ?: null,
                ($manualSelection ? 'Chapel Only' : 'Service package') . ' equipment assignment for deceased record #' . $registryId,
                'deceased_service',
                $registryId,
                $newStock,
            ]);
        }

        if ($requestedBorrowed > 0) {
            if ($activeMovement) {
                $pdo->prepare("
                    UPDATE equipment_movements
                    SET quantity = ?, service_package_id = ?, service_scope = ?, destination = ?
                    WHERE id = ? AND status <> 'returned'
                ")->execute([$requestedBorrowed, $packageId ?: null, $movementScope, $movementDestination, (int)$activeMovement['id']]);
            } else {
                $pdo->prepare("
                    INSERT INTO equipment_movements
                        (deceased_registry_id, service_package_id, inventory_id, quantity, service_scope, destination, status, borrowed_by)
                    VALUES (?, ?, ?, ?, ?, ?, 'reserved', ?)
                ")->execute([$registryId, $packageId ?: null, $inventoryId, $requestedBorrowed, $movementScope, $movementDestination, $staffId ?: null]);
                $reservedNewItems = true;
            }
        }
    }

    // First reservation for this transaction → "Reserved" entry in the equipment activity log.
    if (!empty($reservedNewItems)) {
        require_once __DIR__ . '/../includes/equipment_tracking.php';
        ensureEquipmentTrackingSchema($pdo);
        $hasLog = $pdo->prepare("SELECT 1 FROM equipment_status_log WHERE transaction_id = ? AND status = 'Reserved' LIMIT 1");
        $hasLog->execute([$registryId]);
        if (!$hasLog->fetchColumn()) {
            logEquipmentStatus($pdo, $registryId, 'reserved', $staffId);
        }
    }

    $pdo->prepare('DELETE FROM deceased_service_equipment WHERE deceased_registry_id = ?')->execute([$registryId]);
    $insert = $pdo->prepare("
        INSERT INTO deceased_service_equipment
            (deceased_registry_id, service_package_id, inventory_id, quantity, price)
        VALUES (?, ?, ?, ?, ?)
    ");
    foreach ($requestedQuantities as $inventoryId => $quantity) {
        $insert->execute([
            $registryId,
            $packageId ?: null,
            $inventoryId,
            $quantity,
            $packageItems[$inventoryId]['price'],
        ]);
    }
}

function releaseDeceasedServiceEquipment(PDO $pdo, $registryId, $staffId = null) {
    // Once movements exist they hold the borrowed stock: return the open ones and stop there.
    $movementCheck = $pdo->prepare('SELECT id, status FROM equipment_movements WHERE deceased_registry_id = ? FOR UPDATE');
    $movementCheck->execute([(int)$registryId]);
    $movements = $movementCheck->fetchAll(PDO::FETCH_ASSOC);
    if ($movements) {
        foreach ($movements as $movement) {
            if ($movement['status'] !== 'returned') returnEquipmentMovement($pdo, (int)$movement['id'], $staffId);
        }
        return;
    }

    $items = getDeceasedServiceEquipment($pdo, $registryId);
    if (!$items) return;

    $inventoryLock = $pdo->prepare('SELECT quantity FROM inventory_items WHERE id = ? FOR UPDATE');
    $inventoryUpdate = $pdo->prepare('UPDATE inventory_items SET quantity = ? WHERE id = ?');
    $inventoryLog = $pdo->prepare("
        INSERT INTO inventory_log (inventory_id, action, quantity_change, staff_id, notes, reference_type, reference_id, balance_after, created_at)
        VALUES (?, 'stock_in', ?, ?, ?, ?, ?, ?, NOW())
    ");
    foreach ($items as $item) {
        $inventoryId = (int)$item['inventory_id'];
        $quantity = (int)$item['quantity'];
        $inventoryLock->execute([$inventoryId]);
        $currentStock = $inventoryLock->fetchColumn();
        if ($currentStock === false) continue;
        $newStock = (int)$currentStock + $quantity;
        $inventoryUpdate->execute([$newStock, $inventoryId]);
        $inventoryLog->execute([
            $inventoryId,
            $quantity,
            $staffId ?: null,
            'Released equipment assignment for deleted deceased record #' . (int)$registryId,
            'deceased_service',
            (int)$registryId,
            $newStock,
        ]);
    }
}

function returnEquipmentMovement(PDO $pdo, $movementId, $staffId = null) {
    $movementStmt = $pdo->prepare("
        SELECT em.id, em.inventory_id, em.quantity, em.status, i.item_name, i.item_type, i.quantity AS stock
        FROM equipment_movements em
        JOIN inventory_items i ON i.id = em.inventory_id
        WHERE em.id = ?
        FOR UPDATE
    ");
    $movementStmt->execute([(int)$movementId]);
    $movement = $movementStmt->fetch(PDO::FETCH_ASSOC);
    if (!$movement || $movement['item_type'] !== 'equipment') {
        throw new RuntimeException('Equipment movement was not found.');
    }
    if ($movement['status'] === 'returned') {
        throw new RuntimeException('This equipment has already been returned.');
    }

    $newStock = (int)$movement['stock'] + (int)$movement['quantity'];
    $pdo->prepare('UPDATE inventory_items SET quantity = ? WHERE id = ?')
        ->execute([$newStock, (int)$movement['inventory_id']]);
    $pdo->prepare("
        UPDATE equipment_movements
        SET status = 'returned', returned_at = NOW(), returned_by = ?
        WHERE id = ? AND status <> 'returned'
    ")->execute([$staffId ?: null, (int)$movementId]);
    $pdo->prepare("
        INSERT INTO inventory_log
            (inventory_id, action, quantity_change, staff_id, notes, reference_type, reference_id, balance_after, created_at)
        VALUES (?, 'stock_in', ?, ?, ?, 'equipment_movement', ?, ?, NOW())
    ")->execute([
        (int)$movement['inventory_id'],
        (int)$movement['quantity'],
        $staffId ?: null,
        'Equipment returned from movement #' . (int)$movementId,
        (int)$movementId,
        $newStock,
    ]);
}
