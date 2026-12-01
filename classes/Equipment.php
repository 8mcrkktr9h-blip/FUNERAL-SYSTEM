<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Equipment.php
 * Equipment In-and-Out History Monitoring for non-consumable equipment
 * (chapel equipment, etc.) — tracks release, return, date, time, and
 * the responsible staff member for each movement.
 *
 * Extended with Funeral Equipment Movement Management:
 *   - Grouped equipment packages assigned to a funeral service
 *   - Reusable Equipment Groups/Packages (e.g. "Wake Setup Package A")
 *   - Delivery → pickup → return lifecycle with full movement history
 *   - Delivery Driver/Helper assignment
 *   - Pickup Driver/Helper assignment (separate from delivery personnel)
 *
 * Group/Package tracking:
 *   - Each equipment group has a registered COUNT OF COMPLETE SETS
 *   - Availability is tracked at the PACKAGE level
 *
 * Automatic workflow:
 *   - Delivery Driver + Helper entered (validated)  →  auto-mark Delivered
 *   - After interment completes                     →  For Pickup notification
 *   - Pickup Driver entered (validated)             →  Picked Up
 *   - After pickup grace period                     →  Pickup Overdue
 *
 * STRICT VALIDATION:
 *   - A movement can ONLY become Delivered when both a valid Delivery Driver
 *     and Delivery Helper are provided.
 *   - A movement can ONLY become Picked Up when a valid Pickup Driver is
 *     provided. Pickup Helper is optional.
 *   - Both enforced server-side (assignPersonnelAndDeliver,
 *     assignPickupAndComplete) and mirrored client-side in the page.
 *
 * PICKUP DRIVER RULES:
 *   - Delivery Driver and Pickup Driver are SEPARATE fields
 *     (driver_name vs pickup_driver_name).
 *   - The Pickup Driver is NEVER auto-copied from the Delivery Driver;
 *     the user must enter it manually.
 *   - A movement cannot become Picked Up unless a valid Pickup Driver
 *     has been entered (non-empty, not whitespace-only).
 *
 * MOVEMENT HISTORY RULE:
 *   A movement only leaves Active Movements and enters Movement History
 *   when ALL of the following are true:
 *     1. Funeral/burial/interment is completed
 *     2. Equipment has been picked up
 *     3. A Pickup Driver has been assigned
 *     4. Equipment has been returned / confirmed accounted for
 *        (status = 'returned')
 *   If any condition is false, the movement stays under Active Movements.
 */
class Equipment {
    private $pdo;
    private $lastError = '';

    public function __construct($ensureSchema = true) {
        try {
            $this->pdo = Database::getInstance()->getConnection();
            if ($ensureSchema) {
                $this->ensurePackageTables();
                $this->ensureGroupTables();
            }
        } catch (Throwable $e) {
            $this->pdo = null;
        }
    }

    public function getLastError() {
        return $this->lastError;
    }

    private function ensurePackageTables() {
        if (!$this->pdo) return;
        try {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS equipment_movement_packages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                deceased_registry_id INT NOT NULL,
                reservation_id INT NULL,
                pickup_location VARCHAR(255) NOT NULL,
                delivery_location VARCHAR(255) NOT NULL,
                interment_start DATETIME NULL,
                interment_end DATETIME NULL,
                status ENUM('requested','picked_up','delivered','returned') NOT NULL DEFAULT 'requested',
                created_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                picked_up_at DATETIME NULL,
                delivered_at DATETIME NULL,
                returned_at DATETIME NULL,
                KEY deceased_registry_id (deceased_registry_id),
                KEY reservation_id (reservation_id),
                KEY status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            foreach (['interment_start', 'interment_end'] as $column) {
                $columnLookup = $this->pdo->query('SHOW COLUMNS FROM equipment_movement_packages LIKE ' . $this->pdo->quote($column));
                if (!$columnLookup->fetch(PDO::FETCH_ASSOC)) {
                    $this->pdo->exec("ALTER TABLE equipment_movement_packages ADD COLUMN {$column} DATETIME NULL");
                }
            }

            try {
                $this->pdo->exec("ALTER TABLE equipment_movement_packages
                    MODIFY COLUMN status ENUM(
                        'requested','for_delivery','in_transit','delivered',
                        'in_use','for_pickup','picked_up','returned',
                        'overdue','cancelled'
                    ) NOT NULL DEFAULT 'requested'");
            } catch (Throwable $e) {
                // Older MySQL may not support all enum values — fall back silently.
            }

            // Delivery + Pickup personnel columns (kept SEPARATE on purpose)
            $personnelColumns = [
                'driver_name'         => 'VARCHAR(255) NULL',   // delivery driver
                'helper_name'         => 'VARCHAR(255) NULL',   // delivery helper
                'pickup_driver_name'  => 'VARCHAR(255) NULL',   // pickup driver (SEPARATE)
                'pickup_helper_name'  => 'VARCHAR(255) NULL',   // pickup helper (optional)
            ];
            foreach ($personnelColumns as $col => $def) {
                $lookup = $this->pdo->query('SHOW COLUMNS FROM equipment_movement_packages LIKE ' . $this->pdo->quote($col));
                if (!$lookup->fetch(PDO::FETCH_ASSOC)) {
                    $this->pdo->exec("ALTER TABLE equipment_movement_packages ADD COLUMN {$col} {$def}");
                }
            }

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS equipment_movement_package_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                package_id INT NOT NULL,
                inventory_id INT NOT NULL,
                quantity INT NOT NULL DEFAULT 1,
                UNIQUE KEY package_inventory (package_id, inventory_id),
                KEY inventory_id (inventory_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS equipment_movement_package_events (
                id INT AUTO_INCREMENT PRIMARY KEY,
                package_id INT NOT NULL,
                event_type ENUM('prepared','picked_up','delivered','returned') NOT NULL,
                location VARCHAR(255) NULL,
                staff_id INT NULL,
                notes VARCHAR(255) NULL,
                occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY package_id (package_id),
                KEY event_type (event_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $stmt = $this->pdo->query("SHOW COLUMNS FROM equipment_movements LIKE 'package_id'");
            if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                $this->pdo->exec("ALTER TABLE equipment_movements ADD COLUMN package_id INT NULL AFTER reservation_id");
            }

            foreach (['group_id' => 'INT NULL', 'group_name' => 'VARCHAR(150) NULL'] as $col => $def) {
                $lookup = $this->pdo->query('SHOW COLUMNS FROM equipment_movement_packages LIKE ' . $this->pdo->quote($col));
                if (!$lookup->fetch(PDO::FETCH_ASSOC)) {
                    $this->pdo->exec("ALTER TABLE equipment_movement_packages ADD COLUMN {$col} {$def}");
                }
            }
        } catch (Throwable $e) {
            error_log('Equipment::ensurePackageTables error: ' . $e->getMessage());
        }
    }

    private function ensureGroupTables() {
        if (!$this->pdo) return;
        try {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS equipment_groups (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                description VARCHAR(255) NULL,
                total_sets INT NOT NULL DEFAULT 1,
                created_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $lookup = $this->pdo->query("SHOW COLUMNS FROM equipment_groups LIKE 'total_sets'");
            if (!$lookup->fetch(PDO::FETCH_ASSOC)) {
                $this->pdo->exec("ALTER TABLE equipment_groups ADD COLUMN total_sets INT NOT NULL DEFAULT 1 AFTER description");
            }

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS equipment_group_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                group_id INT NOT NULL,
                inventory_id INT NOT NULL,
                quantity INT NOT NULL DEFAULT 1,
                UNIQUE KEY group_inventory (group_id, inventory_id),
                KEY group_id (group_id),
                KEY inventory_id (inventory_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) {
            error_log('Equipment::ensureGroupTables error: ' . $e->getMessage());
        }
    }

    public static function validateIntermentSchedule($start, $end, $location) {
        if (!is_string($location) || trim($location) === '') {
            return 'Enter the interment location.';
        }
        if (mb_strlen(trim($location), 'UTF-8') > 255) {
            return 'The interment location must be 255 characters or fewer.';
        }

        $dates = [];
        foreach ([$start, $end] as $value) {
            if (!is_string($value) || trim($value) === '') {
                return 'Enter both the interment start and end date and time.';
            }

            $normalized = trim($value);
            $normalized = str_replace('T', ' ', $normalized);
            if (strlen($normalized) === 16) {
                $normalized .= ':00';
            }

            $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized, new DateTimeZone('Asia/Manila'))
                 ?: DateTimeImmutable::createFromFormat('Y-m-d H:i',   $normalized, new DateTimeZone('Asia/Manila'))
                 ?: DateTimeImmutable::createFromFormat('Y-m-d',       $normalized, new DateTimeZone('Asia/Manila'));

            if (!$date || (int)$date->format('Y') < 1000) {
                return 'Enter valid interment dates and times.';
            }

            $dates[] = $date;
        }

        return $dates[1] > $dates[0] ? '' : 'Interment end must be after the start.';
    }

    public function createPackage($deceasedRegistryId, $reservationId, $items, $pickupLocation, $deliveryLocation, $staffId, $intermentStart = null, $intermentEnd = null, $groupId = null, $groupName = null) {
        if (!$this->pdo) {
            $this->lastError = 'Database unavailable.';
            return false;
        }
        $this->lastError = '';

        $deceasedRegistryId = (int)$deceasedRegistryId;
        $pickupLocation = trim((string)$pickupLocation);
        $deliveryLocation = trim((string)$deliveryLocation);
        if ($deceasedRegistryId < 1 || $pickupLocation === '' || $deliveryLocation === '') {
            $this->lastError = 'Missing deceased record, pickup location, or delivery location.';
            return false;
        }

        if ($intermentStart !== null || $intermentEnd !== null) {
            $validation = self::validateIntermentSchedule($intermentStart, $intermentEnd, $deliveryLocation);
            if ($validation !== '') {
                $this->lastError = $validation;
                return false;
            }
            $normalize = static function ($value) {
                $value = str_replace('T', ' ', trim((string)$value));
                if (strlen($value) === 16) $value .= ':00';
                return $value;
            };
            $intermentStart = $normalize($intermentStart);
            $intermentEnd   = $normalize($intermentEnd);
        }

        $normalizedItems = [];
        if (!is_array($items) || !$items) {
            $this->lastError = 'No equipment items were provided.';
            return false;
        }
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $inventoryId = filter_var($item['inventory_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $quantity    = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$inventoryId) continue;
            if (!$quantity) $quantity = 1;
            $normalizedItems[$inventoryId] = ($normalizedItems[$inventoryId] ?? 0) + $quantity;
        }
        if (!$normalizedItems) {
            $this->lastError = 'No valid equipment items were provided.';
            return false;
        }
        ksort($normalizedItems);

        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) $this->pdo->beginTransaction();

            $packageStmt = $this->pdo->prepare("INSERT INTO equipment_movement_packages
                (deceased_registry_id, reservation_id, group_id, group_name,
                 pickup_location, delivery_location, created_by, interment_start, interment_end)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $packageStmt->execute([
                $deceasedRegistryId,
                $reservationId ? (int)$reservationId : null,
                $groupId ? (int)$groupId : null,
                $groupName ? trim((string)$groupName) : null,
                $pickupLocation,
                $deliveryLocation,
                $staffId ? (int)$staffId : null,
                $intermentStart,
                $intermentEnd
            ]);
            $packageId = (int)$this->pdo->lastInsertId();

            $itemLookup = $this->pdo->prepare(
                "SELECT id, item_name, item_type, category, quantity
                 FROM inventory_items
                 WHERE id = ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $itemInsert = $this->pdo->prepare(
                "INSERT INTO equipment_movement_package_items (package_id, inventory_id, quantity)
                 VALUES (?, ?, ?)"
            );

            foreach ($normalizedItems as $inventoryId => $quantity) {
                $itemLookup->execute([$inventoryId]);
                $inventoryItem = $itemLookup->fetch(PDO::FETCH_ASSOC);

                if (!$inventoryItem) {
                    throw new RuntimeException(
                        'Equipment item #' . $inventoryId . ' was not found in inventory.'
                    );
                }

                $itemType = strtolower(trim((string)($inventoryItem['item_type'] ?? '')));
                $category = strtolower(trim((string)($inventoryItem['category'] ?? '')));
                $isEquipment = ($itemType === 'equipment')
                            || (strpos($itemType, 'equipment') !== false)
                            || (strpos($category, 'equipment') !== false)
                            || (strpos($category, 'chapel') !== false);
                if (!$isEquipment) {
                    throw new RuntimeException(
                        '"' . $inventoryItem['item_name'] . '" is not an equipment item.'
                    );
                }

                $stockQty = (int)($inventoryItem['quantity'] ?? 0);
                if ($quantity > $stockQty) {
                    throw new RuntimeException(
                        '"' . $inventoryItem['item_name'] . '" has only ' . $stockQty .
                        ' unit(s) in inventory.'
                    );
                }

                $itemInsert->execute([$packageId, $inventoryId, $quantity]);
            }

            $eventStmt = $this->pdo->prepare(
                "INSERT INTO equipment_movement_package_events
                 (package_id, event_type, location, staff_id, notes)
                 VALUES (?, 'prepared', ?, ?, 'Equipment package created')"
            );
            $eventStmt->execute([$packageId, $pickupLocation, $staffId ? (int)$staffId : null]);

            if ($ownsTransaction) $this->pdo->commit();
            return $packageId;
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::createPackage error: ' . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function getMovementPackages() {
        if (!$this->pdo) return [];
        try {
            $packages = $this->pdo->query("SELECT p.*, d.first_name, d.middle_name, d.last_name, d.reservation_id,
                    r.family_name
                FROM equipment_movement_packages p
                JOIN deceased_registry d ON d.id = p.deceased_registry_id
                LEFT JOIN reservations r ON r.id = p.reservation_id
                ORDER BY p.created_at DESC, p.id DESC")->fetchAll(PDO::FETCH_ASSOC);
            $itemStmt = $this->pdo->prepare("SELECT pi.inventory_id, pi.quantity, i.item_name, i.category
                FROM equipment_movement_package_items pi
                JOIN inventory_items i ON i.id = pi.inventory_id
                WHERE pi.package_id = ? ORDER BY i.item_name");
            $eventStmt = $this->pdo->prepare("SELECT e.*, s.full_name AS staff_name
                FROM equipment_movement_package_events e
                LEFT JOIN staff s ON s.id = e.staff_id
                WHERE e.package_id = ? ORDER BY e.occurred_at DESC, e.id DESC");
            foreach ($packages as &$package) {
                $itemStmt->execute([(int)$package['id']]);
                $package['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
                $eventStmt->execute([(int)$package['id']]);
                $package['events'] = $eventStmt->fetchAll(PDO::FETCH_ASSOC);
                $package['deceased_name'] = trim(implode(' ', array_filter([
                    $package['first_name'], $package['middle_name'], $package['last_name']
                ])));
            }
            unset($package);
            return $packages;
        } catch (Throwable $e) {
            error_log('Equipment::getMovementPackages error: ' . $e->getMessage());
            return [];
        }
    }

    public function recordPackageEvent($packageId, $eventType, $staffId, $location = '') {
        if (!$this->pdo) return ['success' => false, 'message' => 'Equipment tracking is unavailable.'];
        $packageId = (int)$packageId;
        $eventType = strtolower(trim((string)$eventType));
        $allowed = [
            'picked_up' => ['from' => 'requested', 'to' => 'picked_up', 'timestamp' => 'picked_up_at', 'direction' => 'out'],
            'delivered' => ['from' => 'picked_up', 'to' => 'delivered', 'timestamp' => 'delivered_at', 'direction' => null],
            'returned' => ['from' => 'delivered', 'to' => 'returned', 'timestamp' => 'returned_at', 'direction' => 'in']
        ];
        if ($packageId < 1 || !isset($allowed[$eventType])) {
            return ['success' => false, 'message' => 'Invalid package movement.'];
        }

        try {
            $this->pdo->beginTransaction();
            $packageStmt = $this->pdo->prepare("SELECT * FROM equipment_movement_packages WHERE id = ? FOR UPDATE");
            $packageStmt->execute([$packageId]);
            $package = $packageStmt->fetch(PDO::FETCH_ASSOC);
            $transition = $allowed[$eventType];
            if (!$package || $package['status'] !== $transition['from']) {
                throw new RuntimeException('This package cannot be moved to that status. Refresh and try again.');
            }

            $itemsStmt = $this->pdo->prepare("SELECT pi.inventory_id, pi.quantity, i.item_name, i.quantity AS stock_quantity
                FROM equipment_movement_package_items pi JOIN inventory_items i ON i.id = pi.inventory_id
                WHERE pi.package_id = ? FOR UPDATE");
            $itemsStmt->execute([$packageId]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$items) throw new RuntimeException('This package has no equipment items.');

            if ($eventType === 'picked_up') {
                $activeQtyStmt = $this->pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction = 'out' THEN quantity ELSE -quantity END), 0)
                    FROM equipment_movements WHERE inventory_id = ?");
                foreach ($items as $item) {
                    $activeQtyStmt->execute([(int)$item['inventory_id']]);
                    $available = (int)$item['stock_quantity'] - max(0, (int)$activeQtyStmt->fetchColumn());
                    if ($available < (int)$item['quantity']) {
                        throw new RuntimeException($item['item_name'] . ' has only ' . max(0, $available) . ' unit(s) available.');
                    }
                }
            }

            $eventLocation = trim((string)$location);
            if ($eventType === 'picked_up') $eventLocation = $package['pickup_location'];
            if ($eventType === 'delivered' && $eventLocation === '') $eventLocation = $package['delivery_location'];
            if ($eventType === 'returned' && $eventLocation === '') $eventLocation = $package['pickup_location'];
            if ($eventLocation === '') throw new RuntimeException('Location is required for this movement.');

            if ($transition['direction'] !== null) {
                $movementStmt = $this->pdo->prepare("INSERT INTO equipment_movements
                    (inventory_id, direction, quantity, staff_id, reservation_id, package_id, notes, moved_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                foreach ($items as $item) {
                    $movementStmt->execute([
                        (int)$item['inventory_id'],
                        $transition['direction'],
                        (int)$item['quantity'],
                        (int)$staffId,
                        $package['reservation_id'] ? (int)$package['reservation_id'] : null,
                        $packageId,
                        'Package #' . $packageId . ' - ' . $eventType
                    ]);
                }
            }

            if ($eventType === 'delivered') {
                $this->pdo->prepare("UPDATE equipment_movement_packages SET delivery_location = ?, status = ?, {$transition['timestamp']} = NOW() WHERE id = ?")
                    ->execute([$eventLocation, $transition['to'], $packageId]);
            } else {
                $this->pdo->prepare("UPDATE equipment_movement_packages SET status = ?, {$transition['timestamp']} = NOW() WHERE id = ?")
                    ->execute([$transition['to'], $packageId]);
            }
            $eventStmt = $this->pdo->prepare("INSERT INTO equipment_movement_package_events (package_id, event_type, location, staff_id) VALUES (?, ?, ?, ?)");
            $eventStmt->execute([$packageId, $eventType, $eventLocation, (int)$staffId]);
            $this->pdo->commit();
            return ['success' => true, 'message' => 'Package marked ' . str_replace('_', ' ', $eventType) . '.'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::recordPackageEvent error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getActivePackageIdForItem($inventoryId) {
        if (!$this->pdo) return 0;
        try {
            $stmt = $this->pdo->prepare("SELECT p.id
                FROM equipment_movement_package_items pi
                JOIN equipment_movement_packages p ON p.id = pi.package_id
                WHERE pi.inventory_id = ? AND p.status != 'returned'
                ORDER BY p.id DESC LIMIT 1");
            $stmt->execute([(int)$inventoryId]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    public function isCheckedOut($inventoryId) {
        if (!$this->pdo) return false;
        try {
            $stmt = $this->pdo->prepare("
                SELECT direction FROM equipment_movements
                WHERE inventory_id = ?
                ORDER BY moved_at DESC, id DESC
                LIMIT 1
            ");
            $stmt->execute([$inventoryId]);
            $last = $stmt->fetchColumn();
            return $last === 'out';
        } catch (Throwable $e) {
            return false;
        }
    }

    public function checkOut($inventoryId, $qty, $staffId, $reservationId = null, $notes = null) {
        if (!$this->pdo) return false;
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO equipment_movements (inventory_id, direction, quantity, staff_id, reservation_id, notes, moved_at)
                VALUES (?, 'out', ?, ?, ?, ?, NOW())
            ");
            return $stmt->execute([$inventoryId, max(1, (int)$qty), $staffId, $reservationId, $notes]);
        } catch (Throwable $e) {
            error_log('Equipment::checkOut error: ' . $e->getMessage());
            return false;
        }
    }

    public function checkIn($inventoryId, $qty, $staffId, $notes = null) {
        if (!$this->pdo) return false;
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO equipment_movements (inventory_id, direction, quantity, staff_id, notes, moved_at)
                VALUES (?, 'in', ?, ?, ?, NOW())
            ");
            return $stmt->execute([$inventoryId, max(1, (int)$qty), $staffId, $notes]);
        } catch (Throwable $e) {
            error_log('Equipment::checkIn error: ' . $e->getMessage());
            return false;
        }
    }

    public function getHistory($inventoryId, $limit = 50) {
        if (!$this->pdo) return [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT em.*, s.full_name AS staff_name
                FROM equipment_movements em
                LEFT JOIN staff s ON s.id = em.staff_id
                WHERE em.inventory_id = ?
                ORDER BY em.moved_at DESC, em.id DESC
                LIMIT " . (int)$limit
            );
            $stmt->execute([$inventoryId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Equipment::getHistory error: ' . $e->getMessage());
            return [];
        }
    }

    public function getAllCheckedOut() {
        if (!$this->pdo) return [];
        try {
            $stmt = $this->pdo->query("
                SELECT em.*, i.item_name, i.category, s.full_name AS staff_name
                FROM equipment_movements em
                JOIN inventory_items i ON i.id = em.inventory_id
                LEFT JOIN staff s ON s.id = em.staff_id
                WHERE em.direction = 'out'
                  AND NOT EXISTS (
                        SELECT 1 FROM equipment_movements em2
                        WHERE em2.inventory_id = em.inventory_id AND em2.direction = 'in'
                          AND em2.moved_at > em.moved_at
                  )
                ORDER BY em.moved_at DESC
            ");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Equipment::getAllCheckedOut error: ' . $e->getMessage());
            return [];
        }
    }

    public function getCheckedOutQuantities() {
        if (!$this->pdo) return [];
        try {
            $rows = $this->pdo->query("SELECT inventory_id,
                    GREATEST(0, SUM(CASE WHEN direction = 'out' THEN quantity ELSE -quantity END)) AS checked_out_quantity
                FROM equipment_movements
                GROUP BY inventory_id
                HAVING checked_out_quantity > 0")->fetchAll(PDO::FETCH_ASSOC);
            $quantities = [];
            foreach ($rows as $row) {
                $quantities[(int)$row['inventory_id']] = (int)$row['checked_out_quantity'];
            }
            return $quantities;
        } catch (Throwable $e) {
            error_log('Equipment::getCheckedOutQuantities error: ' . $e->getMessage());
            return [];
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // DRIVER + HELPER VALIDATION
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Validates a name field (Driver / Helper / Pickup Driver / Pickup Helper).
     *   - Trims and collapses whitespace
     *   - Rejects empty & whitespace-only
     *   - Requires at least 2 visible (non-space) characters
     *   - Caps at 255 characters
     *
     * @return array{ok: bool, value: string, error: string}
     */
    public static function validatePersonnelName($raw, $fieldLabel = 'Name') {
        if ($raw === null) {
            return ['ok' => false, 'value' => '', 'error' => $fieldLabel . ' is required.'];
        }
        if (!is_string($raw) && !is_numeric($raw)) {
            return ['ok' => false, 'value' => '', 'error' => $fieldLabel . ' must be text.'];
        }

        $value = (string)$raw;
        $value = preg_replace('/\s+/u', ' ', trim($value));

        if ($value === '') {
            return ['ok' => false, 'value' => '', 'error' => $fieldLabel . ' is required.'];
        }

        $visible    = preg_replace('/\s+/u', '', $value);
        $visibleLen = function_exists('mb_strlen') ? mb_strlen($visible, 'UTF-8') : strlen($visible);
        if ($visibleLen < 2) {
            return ['ok' => false, 'value' => '', 'error' => $fieldLabel . ' must be at least 2 characters.'];
        }

        $fullLen = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        if ($fullLen > 255) {
            return ['ok' => false, 'value' => '', 'error' => $fieldLabel . ' must be 255 characters or fewer.'];
        }

        return ['ok' => true, 'value' => $value, 'error' => ''];
    }

    /**
     * Validates a required delivery pair: Driver + Helper.
     */
    public static function validatePersonnelPair($driverRaw, $helperRaw) {
        $driver = self::validatePersonnelName($driverRaw, 'Driver');
        $helper = self::validatePersonnelName($helperRaw, 'Helper');

        $errors = [];
        if (!$driver['ok']) $errors['driver'] = $driver['error'];
        if (!$helper['ok']) $errors['helper'] = $helper['error'];

        return [
            'ok'     => $driver['ok'] && $helper['ok'],
            'driver' => $driver['value'],
            'helper' => $helper['value'],
            'errors' => $errors,
        ];
    }

    // ═══════════════════════════════════════════════════════════════════
    // DELIVERY ASSIGNMENT → AUTO DELIVERED
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Assign Delivery Driver + Helper and immediately mark the movement
     * as Delivered. The ONLY valid path to Delivered.
     */
    public function assignPersonnelAndDeliver($packageId, $driverName, $helperName, $staffId = null) {
        if (!$this->pdo) return ['success' => false, 'message' => 'Database unavailable'];

        $packageId = (int)$packageId;
        if ($packageId < 1) {
            return ['success' => false, 'message' => 'Invalid movement record.'];
        }

        // Strict server-side validation
        $check = self::validatePersonnelPair($driverName, $helperName);
        if (!$check['ok']) {
            return [
                'success' => false,
                'message' => 'Driver and Helper must be assigned before delivery.',
                'errors'  => $check['errors'],
            ];
        }

        $driverName = $check['driver'];
        $helperName = $check['helper'];

        $ownsTxn = !$this->pdo->inTransaction();
        try {
            if ($ownsTxn) $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM equipment_movement_packages WHERE id = ? FOR UPDATE");
            $stmt->execute([$packageId]);
            $pkg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pkg) throw new RuntimeException('Movement record not found.');

            $allowedFrom   = ['requested','for_delivery','in_transit'];
            $current       = strtolower((string)$pkg['status']);
            $shouldDeliver = in_array($current, $allowedFrom, true);

            if ($shouldDeliver) {
                $this->applyEquipmentMovement($packageId, 'out', $staffId);

                $update = $this->pdo->prepare("UPDATE equipment_movement_packages
                    SET driver_name = ?, helper_name = ?, status = 'delivered', delivered_at = NOW()
                    WHERE id = ?");
                $update->execute([$driverName, $helperName, $packageId]);

                $note = "Delivery Driver: {$driverName} | Delivery Helper: {$helperName} | Auto-delivered upon assignment";
                $this->pdo->prepare("INSERT INTO equipment_movement_package_events
                    (package_id, event_type, location, staff_id, notes, occurred_at)
                    VALUES (?, 'delivered', ?, ?, ?, NOW())")
                    ->execute([$packageId, $pkg['delivery_location'] ?: null, $staffId ? (int)$staffId : null, $note]);
            } else {
                $this->pdo->prepare("UPDATE equipment_movement_packages
                    SET driver_name = ?, helper_name = ? WHERE id = ?")
                    ->execute([$driverName, $helperName, $packageId]);
            }

            if ($ownsTxn) $this->pdo->commit();
            return [
                'success'      => true,
                'message'      => $shouldDeliver
                                    ? 'Delivery Driver and Helper assigned — equipment marked as Delivered.'
                                    : 'Delivery Driver and Helper updated.',
                'status'       => $shouldDeliver ? 'delivered' : $current,
                'delivered_at' => $shouldDeliver ? date('Y-m-d H:i:s') : ($pkg['delivered_at'] ?? null),
                'driver_name'  => $driverName,
                'helper_name'  => $helperName,
            ];
        } catch (Throwable $e) {
            if ($ownsTxn && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::assignPersonnelAndDeliver error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Guard used by recordFuneralMovementEvent to block any stray
     * transition to Delivered that bypasses assignPersonnelAndDeliver.
     */
    private function assertDeliveryRequirements($packageId) {
        $stmt = $this->pdo->prepare("SELECT driver_name, helper_name FROM equipment_movement_packages WHERE id = ?");
        $stmt->execute([(int)$packageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $check = self::validatePersonnelPair($row['driver_name'] ?? '', $row['helper_name'] ?? '');
        if (!$check['ok']) {
            throw new RuntimeException('Driver and Helper must be assigned before delivery.');
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // PICKUP ASSIGNMENT → PICKED UP
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Force a delivered movement to "For Pickup" once its interment is complete.
     * This is called automatically so the UI can render the required Pickup Driver field.
     * Idempotent — safe to call multiple times.
     */
    public function ensureForPickupStatus($packageId) {
        if (!$this->pdo) return false;
        $packageId = (int)$packageId;
        if ($packageId < 1) return false;

        try {
            $stmt = $this->pdo->prepare("SELECT p.*
                FROM equipment_movement_packages p
                WHERE p.id = ? FOR UPDATE");
            $stmt->execute([$packageId]);
            $pkg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pkg) return false;

            $status = strtolower((string)$pkg['status']);
            // Only transition delivered → for_pickup (or in_use → for_pickup)
            if (!in_array($status, ['delivered', 'in_use'], true)) return false;

            $info = $this->getIntermentInfoForPackages([(int)$pkg['deceased_registry_id']]);
            $intermentCompleted = !empty($info[(int)$pkg['deceased_registry_id']]['interment_completed']);
            if (!$intermentCompleted) return false;

            $this->pdo->prepare("UPDATE equipment_movement_packages SET status = 'for_pickup' WHERE id = ?")
                ->execute([$packageId]);

            $this->pdo->prepare("INSERT INTO equipment_movement_package_events
                (package_id, event_type, location, staff_id, notes, occurred_at)
                VALUES (?, 'delivered', ?, NULL, 'Status changed to For Pickup — burial completed', NOW())")
                ->execute([$packageId, $pkg['delivery_location'] ?: null]);

            return true;
        } catch (Throwable $e) {
            error_log('Equipment::ensureForPickupStatus error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Save just the Pickup Driver (+ optional Helper) WITHOUT marking picked up.
     * Useful for persisting the assignment before the physical pickup occurs.
     * Strictly does NOT touch the Delivery Driver fields.
     */
    public function savePickupPersonnel($packageId, $pickupDriverRaw, $pickupHelperRaw) {
        if (!$this->pdo) return ['success' => false, 'message' => 'Database unavailable'];

        $packageId = (int)$packageId;
        if ($packageId < 1) return ['success' => false, 'message' => 'Invalid movement record.'];

        $driverCheck = self::validatePersonnelName($pickupDriverRaw, 'Pickup Driver');
        if (!$driverCheck['ok']) {
            return [
                'success' => false,
                'message' => 'Pickup Driver is required before the equipment can be collected.',
                'errors'  => ['pickup_driver' => $driverCheck['error']],
            ];
        }

        $pickupHelper = '';
        if ($pickupHelperRaw !== null && trim((string)$pickupHelperRaw) !== '') {
            $helperCheck = self::validatePersonnelName($pickupHelperRaw, 'Pickup Helper');
            if (!$helperCheck['ok']) {
                return [
                    'success' => false,
                    'message' => 'Pickup Helper is invalid.',
                    'errors'  => ['pickup_helper' => $helperCheck['error']],
                ];
            }
            $pickupHelper = $helperCheck['value'];
        }

        try {
            $stmt = $this->pdo->prepare("SELECT status FROM equipment_movement_packages WHERE id = ?");
            $stmt->execute([$packageId]);
            $current = strtolower((string)$stmt->fetchColumn());
            if ($current === '' || $current === false) {
                return ['success' => false, 'message' => 'Movement record not found.'];
            }
            if (!in_array($current, ['delivered', 'in_use', 'for_pickup'], true)) {
                return ['success' => false, 'message' => 'Pickup personnel can only be assigned for movements ready for pickup.'];
            }

            // Save Pickup Driver SEPARATELY — never touches Delivery Driver fields.
            $this->pdo->prepare("UPDATE equipment_movement_packages
                SET pickup_driver_name = ?, pickup_helper_name = ?
                WHERE id = ?")
                ->execute([$driverCheck['value'], $pickupHelper ?: null, $packageId]);

            return [
                'success'            => true,
                'message'            => 'Pickup personnel saved.',
                'pickup_driver_name' => $driverCheck['value'],
                'pickup_helper_name' => $pickupHelper,
            ];
        } catch (Throwable $e) {
            error_log('Equipment::savePickupPersonnel error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Assign a Pickup Driver (+ optional Pickup Helper) and mark the
     * movement as Picked Up.
     *
     * STRICT VALIDATION:
     *   - Pickup Driver is REQUIRED (must be a valid name, not empty/whitespace).
     *   - Pickup Helper is optional.
     *   - Pickup Driver is saved SEPARATELY from the Delivery Driver.
     *   - The Delivery Driver is NEVER auto-copied to the Pickup Driver.
     */
    public function assignPickupAndComplete($packageId, $pickupDriverRaw, $pickupHelperRaw, $staffId = null, $extra = []) {
        if (!$this->pdo) return ['success' => false, 'message' => 'Database unavailable'];

        $packageId = (int)$packageId;
        if ($packageId < 1) {
            return ['success' => false, 'message' => 'Invalid movement record.'];
        }

        // ── Pickup Driver is REQUIRED ───────────────────────────────
        $driverCheck = self::validatePersonnelName($pickupDriverRaw, 'Pickup Driver');
        if (!$driverCheck['ok']) {
            return [
                'success' => false,
                'message' => 'Pickup Driver is required before the equipment can be collected.',
                'errors'  => ['pickup_driver' => $driverCheck['error']],
            ];
        }

        // ── Pickup Helper is OPTIONAL; validate only when provided ──
        $pickupHelper = '';
        if ($pickupHelperRaw !== null && trim((string)$pickupHelperRaw) !== '') {
            $helperCheck = self::validatePersonnelName($pickupHelperRaw, 'Pickup Helper');
            if (!$helperCheck['ok']) {
                return [
                    'success' => false,
                    'message' => 'Pickup Helper is invalid.',
                    'errors'  => ['pickup_helper' => $helperCheck['error']],
                ];
            }
            $pickupHelper = $helperCheck['value'];
        }

        $pickupDriver = $driverCheck['value'];
        $notes        = trim((string)($extra['notes'] ?? ''));
        $location     = trim((string)($extra['location'] ?? ''));

        $ownsTxn = !$this->pdo->inTransaction();
        try {
            if ($ownsTxn) $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM equipment_movement_packages WHERE id = ? FOR UPDATE");
            $stmt->execute([$packageId]);
            $pkg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pkg) throw new RuntimeException('Movement record not found.');

            $current = strtolower((string)$pkg['status']);
            if (!in_array($current, ['delivered', 'in_use', 'for_pickup'], true)) {
                throw new RuntimeException('This movement is not ready for pickup yet.');
            }

            // Record the physical return of equipment (in)
            $this->applyEquipmentMovement($packageId, 'in', $staffId);

            // ── Save Pickup Driver SEPARATELY from Delivery Driver ──
            $this->pdo->prepare("UPDATE equipment_movement_packages
                SET status = 'picked_up',
                    picked_up_at = NOW(),
                    pickup_driver_name = ?,
                    pickup_helper_name = ?
                WHERE id = ?")
                ->execute([$pickupDriver, $pickupHelper ?: null, $packageId]);

            // Event log
            $noteParts   = [];
            $noteParts[] = "Pickup Driver: {$pickupDriver}";
            if ($pickupHelper) $noteParts[] = "Pickup Helper: {$pickupHelper}";
            if ($notes)        $noteParts[] = $notes;
            $noteStr = implode(' | ', $noteParts);

            $evt = $this->pdo->prepare("INSERT INTO equipment_movement_package_events
                (package_id, event_type, location, staff_id, notes, occurred_at)
                VALUES (?, 'picked_up', ?, ?, ?, NOW())");
            $evt->execute([
                $packageId,
                $location ?: null,
                $staffId ? (int)$staffId : null,
                $noteStr,
            ]);

            if ($ownsTxn) $this->pdo->commit();
            return [
                'success'            => true,
                'message'            => 'Equipment marked as Picked Up.',
                'status'             => 'picked_up',
                'picked_up_at'       => date('Y-m-d H:i:s'),
                'pickup_driver_name' => $pickupDriver,
                'pickup_helper_name' => $pickupHelper,
            ];
        } catch (Throwable $e) {
            if ($ownsTxn && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::assignPickupAndComplete error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Mark a picked-up movement as Returned / Confirmed Complete.
     * This is the FINAL step that makes the movement eligible for History.
     * Requires status = 'picked_up'.
     */
    public function confirmEquipmentReturned($packageId, $staffId = null, $extra = []) {
        if (!$this->pdo) return ['success' => false, 'message' => 'Database unavailable'];

        $packageId = (int)$packageId;
        if ($packageId < 1) {
            return ['success' => false, 'message' => 'Invalid movement record.'];
        }

        $notes     = trim((string)($extra['notes'] ?? ''));
        $location  = trim((string)($extra['location'] ?? ''));
        $condition = trim((string)($extra['condition'] ?? ''));

        $ownsTxn = !$this->pdo->inTransaction();
        try {
            if ($ownsTxn) $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM equipment_movement_packages WHERE id = ? FOR UPDATE");
            $stmt->execute([$packageId]);
            $pkg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pkg) throw new RuntimeException('Movement record not found.');

            $current = strtolower((string)$pkg['status']);
            if ($current === 'returned') {
                if ($ownsTxn) $this->pdo->commit();
                return [
                    'success'      => true,
                    'message'      => 'Equipment already marked as Returned / Completed.',
                    'status'       => 'returned',
                    'returned_at'  => $pkg['returned_at'] ?? date('Y-m-d H:i:s'),
                ];
            }
            if ($current !== 'picked_up') {
                throw new RuntimeException('Only picked-up equipment can be marked as returned/confirmed.');
            }

            $this->pdo->prepare("UPDATE equipment_movement_packages
                SET status = 'returned', returned_at = NOW()
                WHERE id = ?")
                ->execute([$packageId]);

            $noteParts = [];
            $noteParts[] = 'Equipment returned / confirmed accounted for';
            if ($condition) $noteParts[] = "Condition: {$condition}";
            if ($notes)     $noteParts[] = $notes;
            $noteStr = implode(' | ', $noteParts);

            $evt = $this->pdo->prepare("INSERT INTO equipment_movement_package_events
                (package_id, event_type, location, staff_id, notes, occurred_at)
                VALUES (?, 'returned', ?, ?, ?, NOW())");
            $evt->execute([
                $packageId,
                $location ?: ($pkg['pickup_location'] ?: null),
                $staffId ? (int)$staffId : null,
                $noteStr,
            ]);

            if ($ownsTxn) $this->pdo->commit();
            return [
                'success'     => true,
                'message'     => 'Equipment marked as Returned / Completed. Movement moved to History.',
                'status'      => 'returned',
                'returned_at' => date('Y-m-d H:i:s'),
            ];
        } catch (Throwable $e) {
            if ($ownsTxn && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::confirmEquipmentReturned error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Read interment/burial status for a set of deceased record IDs.
     */
    public function getIntermentInfoForPackages(array $deceasedIds) {
        if (!$this->pdo || !$deceasedIds) return [];
        $ids = array_values(array_unique(array_map('intval', $deceasedIds)));
        if (!$ids) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $candidateColumns = ['interment_date', 'burial_date', 'funeral_date', 'interment_completed_at', 'burial_completed_at'];

        $cols = [];
        $statusCol = null;
        try {
            $colRows = $this->pdo->query("SHOW COLUMNS FROM deceased_registry")->fetchAll(PDO::FETCH_ASSOC);
            $existing = array_map(fn($r) => $r['Field'], $colRows);
            foreach ($candidateColumns as $c) {
                if (in_array($c, $existing, true)) $cols[] = $c;
            }
            foreach (['interment_status','burial_status','funeral_status','status'] as $c) {
                if (in_array($c, $existing, true)) { $statusCol = $c; break; }
            }
        } catch (Throwable $e) {
            return [];
        }

        if (!$cols && !$statusCol) return [];

        $select = ['id'];
        foreach ($cols as $c) $select[] = $c;
        if ($statusCol) $select[] = $statusCol;

        try {
            $sql = "SELECT " . implode(', ', $select) . " FROM deceased_registry WHERE id IN ($placeholders)";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($ids);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $out = [];
            foreach ($rows as $r) {
                $completedAt = null;
                foreach ($cols as $c) {
                    if (!empty($r[$c])) { $completedAt = $r[$c]; break; }
                }
                $statusVal = $statusCol ? strtolower(trim((string)($r[$statusCol] ?? ''))) : '';
                $completedByStatus = in_array($statusVal, [
                    'buried','interred','interment_completed','funeral_completed','completed','done'
                ], true);

                $out[(int)$r['id']] = [
                    'interment_completed'    => $completedByStatus || !empty($completedAt),
                    'interment_completed_at' => $completedAt,
                    'raw_status'             => $statusVal,
                ];
            }
            return $out;
        } catch (Throwable $e) {
            error_log('Equipment::getIntermentInfoForPackages error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * INTERNAL: Determine whether a movement is FULLY COMPLETE and therefore
     * eligible to move to Movement History.
     *
     * Completion requires ALL FOUR:
     *   1. Interment / burial completed
     *   2. Equipment picked up (status picked_up OR picked_up_at set)
     *   3. Pickup Driver assigned
     *   4. Equipment returned / confirmed (status returned OR returned_at set)
     */
    private function isMovementFullyComplete(array $row, array $intermentInfo) {
        $status  = strtolower((string)($row['status'] ?? ''));
        $info    = $intermentInfo[(int)($row['deceased_registry_id'] ?? 0)] ?? [
            'interment_completed'    => false,
            'interment_completed_at' => null,
        ];

        $intermentCompleted = !empty($info['interment_completed']);
        $pickupDriver       = trim((string)($row['pickup_driver_name'] ?? ''));
        $hasPickupDriver    = $pickupDriver !== '';
        $isPickedUp         = ($status === 'picked_up' || !empty($row['picked_up_at']));
        $isReturned         = ($status === 'returned'  || !empty($row['returned_at']));

        return $intermentCompleted && $isPickedUp && $hasPickupDriver && $isReturned;
    }

    /**
     * Active movements — any movement that has NOT yet met ALL completion
     * conditions stays here.
     */
    public function getActiveFuneralMovements() {
        $rows = $this->getFuneralMovements(['archived' => false]);
        if (!$rows) return [];

        $deceasedIds = array_map(fn($r) => (int)$r['deceased_registry_id'], $rows);
        $interment   = $this->getIntermentInfoForPackages($deceasedIds);

        $now    = time();
        $active = [];

        foreach ($rows as $r) {
            $status     = strtolower((string)$r['status']);
            $deceasedId = (int)$r['deceased_registry_id'];
            $info       = $interment[$deceasedId] ?? [
                'interment_completed'    => false,
                'interment_completed_at' => null,
            ];

            $r['interment_completed']    = (bool)$info['interment_completed'];
            $r['interment_completed_at'] = $info['interment_completed_at'] ?? null;

            // ── Skip fully completed movements (they belong in History) ──
            if ($this->isMovementFullyComplete($r, $interment)) {
                continue;
            }

            // ── Pickup readiness flags ─────────────────────────────────
            $r['is_for_pickup']     = false;
            $r['is_pickup_overdue'] = false;
            $r['pickup_ready_at']   = null;

            $readyStatuses = ['delivered', 'in_use', 'for_pickup'];
            if (in_array($status, $readyStatuses, true) && $r['interment_completed']) {
                $r['is_for_pickup']   = true;
                $r['pickup_ready_at'] = $r['interment_completed_at'] ?: ($r['delivered_at'] ?? null);

                if ($r['pickup_ready_at']) {
                    $readyTs = strtotime($r['pickup_ready_at']);
                    if ($readyTs !== false && ($now - $readyTs) > 86400) {
                        $r['is_pickup_overdue'] = true;
                    }
                }
            }

            // Do NOT flag pickup overdue before interment is completed.
            if (!$r['interment_completed']) {
                $r['is_overdue'] = false;
            } else {
                $r['is_overdue'] = $r['is_pickup_overdue'];
            }

            // Pickup personnel flags (SEPARATE from delivery personnel)
            $r['pickup_driver']     = trim((string)($r['pickup_driver_name'] ?? ''));
            $r['pickup_helper']     = trim((string)($r['pickup_helper_name'] ?? ''));
            $r['has_pickup_driver'] = $r['pickup_driver'] !== '';

            $active[] = $r;
        }

        return $active;
    }

    /**
     * History movements — ONLY fully completed movements.
     * A movement appears here ONLY when ALL completion conditions are met.
     */
    public function getHistoryFuneralMovements() {
        $rows = $this->getFuneralMovements(['archived' => true]);
        if (!$rows) return [];

        $deceasedIds = array_map(fn($r) => (int)$r['deceased_registry_id'], $rows);
        $interment   = $this->getIntermentInfoForPackages($deceasedIds);

        $history = [];
        foreach ($rows as $r) {
            $deceasedId = (int)$r['deceased_registry_id'];
            $info       = $interment[$deceasedId] ?? [
                'interment_completed'    => false,
                'interment_completed_at' => null,
            ];

            $r['interment_completed']    = (bool)$info['interment_completed'];
            $r['interment_completed_at'] = $info['interment_completed_at'] ?? null;

            if (!$this->isMovementFullyComplete($r, $interment)) {
                continue;
            }

            $r['pickup_driver']     = trim((string)($r['pickup_driver_name'] ?? ''));
            $r['pickup_helper']     = trim((string)($r['pickup_helper_name'] ?? ''));
            $r['has_pickup_driver'] = $r['pickup_driver'] !== '';
            $r['is_for_pickup']     = false;
            $r['is_pickup_overdue'] = false;
            $r['completed_at']      = $r['returned_at'] ?? null;

            $history[] = $r;
        }

        return $history;
    }

    // ═══════════════════════════════════════════════════════════════════
    // EQUIPMENT GROUPS / PACKAGES
    // ═══════════════════════════════════════════════════════════════════

    public function getEquipmentGroups() {
        if (!$this->pdo) return [];
        try {
            $groups = $this->pdo->query("
                SELECT g.*,
                       (SELECT COUNT(*) FROM equipment_group_items gi WHERE gi.group_id = g.id) AS item_count,
                       (SELECT COALESCE(SUM(gi.quantity),0) FROM equipment_group_items gi WHERE gi.group_id = g.id) AS package_size
                FROM equipment_groups g
                ORDER BY g.name ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $itemStmt = $this->pdo->prepare("
                SELECT gi.inventory_id,
                       gi.quantity,
                       i.item_name,
                       i.category
                FROM equipment_group_items gi
                JOIN inventory_items i ON i.id = gi.inventory_id
                WHERE gi.group_id = ?
                ORDER BY i.item_name
            ");

            $borrowedStmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM equipment_movement_packages p
                WHERE p.status NOT IN ('returned','cancelled')
                  AND (
                        (p.group_id = ?)
                     OR (p.group_name = ? AND p.group_name IS NOT NULL AND p.group_name <> '')
                  )
            ");

            foreach ($groups as &$g) {
                $itemStmt->execute([(int)$g['id']]);
                $g['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

                $totalSets = max(0, (int)($g['total_sets'] ?? 0));

                $borrowedStmt->execute([(int)$g['id'], (string)$g['name']]);
                $borrowedSets = (int)$borrowedStmt->fetchColumn();
                $borrowedSets = max(0, min($borrowedSets, $totalSets));

                $availableSets = max(0, $totalSets - $borrowedSets);

                $g['total_sets']     = $totalSets;
                $g['borrowed_sets']  = $borrowedSets;
                $g['available_sets'] = $availableSets;
                $g['none_available'] = ($availableSets <= 0 && $totalSets > 0);
            }
            unset($g);
            return $groups;
        } catch (Throwable $e) {
            error_log('Equipment::getEquipmentGroups error: ' . $e->getMessage());
            return [];
        }
    }

    public function saveEquipmentGroup($name, $description, $items, $groupId = null, $staffId = null, $totalSets = 1) {
        if (!$this->pdo) return ['success' => false, 'message' => 'Database unavailable'];
        $name = trim((string)$name);
        if ($name === '') return ['success' => false, 'message' => 'Group name is required.'];

        $totalSets = max(1, (int)$totalSets);

        $normalized = [];
        foreach ((array)$items as $item) {
            $invId = (int)($item['inventory_id'] ?? 0);
            $qty   = (int)($item['quantity'] ?? 0);
            if ($invId < 1 || $qty < 1) continue;
            $normalized[$invId] = ($normalized[$invId] ?? 0) + $qty;
        }
        if (!$normalized) return ['success' => false, 'message' => 'Add at least one equipment item to the group.'];

        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) $this->pdo->beginTransaction();

            if ($groupId) {
                $borrowedStmt = $this->pdo->prepare("
                    SELECT COUNT(*) FROM equipment_movement_packages p
                    WHERE p.status NOT IN ('returned','cancelled')
                      AND (
                            (p.group_id = ?)
                         OR (p.group_name = ? AND p.group_name IS NOT NULL AND p.group_name <> '')
                      )
                ");
                $borrowedStmt->execute([(int)$groupId, $name]);
                $currentlyBorrowed = (int)$borrowedStmt->fetchColumn();

                if ($totalSets < $currentlyBorrowed) {
                    throw new RuntimeException(
                        'Cannot reduce total sets to ' . $totalSets .
                        ' — ' . $currentlyBorrowed . ' set(s) are currently in use.'
                    );
                }

                $this->pdo->prepare("UPDATE equipment_groups SET name = ?, description = ?, total_sets = ? WHERE id = ?")
                    ->execute([$name, $description ?: null, $totalSets, (int)$groupId]);
                $this->pdo->prepare("DELETE FROM equipment_group_items WHERE group_id = ?")->execute([(int)$groupId]);
                $id = (int)$groupId;
            } else {
                $this->pdo->prepare("INSERT INTO equipment_groups (name, description, total_sets, created_by) VALUES (?, ?, ?, ?)")
                    ->execute([$name, $description ?: null, $totalSets, $staffId ? (int)$staffId : null]);
                $id = (int)$this->pdo->lastInsertId();
            }

            $ins = $this->pdo->prepare("INSERT INTO equipment_group_items (group_id, inventory_id, quantity) VALUES (?, ?, ?)");
            foreach ($normalized as $invId => $qty) {
                $ins->execute([$id, $invId, $qty]);
            }

            if ($ownsTransaction) $this->pdo->commit();
            return ['success' => true, 'message' => 'Equipment group saved.', 'group_id' => $id];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::saveEquipmentGroup error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function deleteEquipmentGroup($groupId) {
        if (!$this->pdo) return false;
        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) $this->pdo->beginTransaction();
            $this->pdo->prepare("DELETE FROM equipment_group_items WHERE group_id = ?")->execute([(int)$groupId]);
            $deleteGroup = $this->pdo->prepare("DELETE FROM equipment_groups WHERE id = ?");
            $deleteGroup->execute([(int)$groupId]);
            if ($deleteGroup->rowCount() !== 1) {
                throw new RuntimeException('Equipment group not found.');
            }
            if ($ownsTransaction) $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::deleteEquipmentGroup error: ' . $e->getMessage());
            return false;
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // FUNERAL EQUIPMENT MOVEMENT MANAGEMENT
    // ═══════════════════════════════════════════════════════════════════

    public function getFuneralMovements($filters = []) {
        if (!$this->pdo) return [];
        try {
            $sql = "SELECT p.*, 
                           d.first_name, d.middle_name, d.last_name,
                           r.family_name, r.reservation_date, r.reservation_time,
                           (SELECT COUNT(*) FROM equipment_movement_package_items pi WHERE pi.package_id = p.id) AS item_count,
                           (SELECT COALESCE(SUM(pi.quantity),0) FROM equipment_movement_package_items pi WHERE pi.package_id = p.id) AS total_qty
                    FROM equipment_movement_packages p
                    JOIN deceased_registry d ON d.id = p.deceased_registry_id
                    LEFT JOIN reservations r ON r.id = p.reservation_id
                    WHERE 1=1";
            $params = [];

            if (!empty($filters['status']) && $filters['status'] !== 'all') {
                $sql .= " AND p.status = ?";
                $params[] = $filters['status'];
            }
            if (!empty($filters['search'])) {
                $sql .= " AND (d.first_name LIKE ? OR d.middle_name LIKE ? OR d.last_name LIKE ?
                            OR r.family_name LIKE ? OR p.delivery_location LIKE ? OR p.pickup_location LIKE ?
                            OR p.group_name LIKE ? OR p.driver_name LIKE ? OR p.helper_name LIKE ?
                            OR p.pickup_driver_name LIKE ? OR p.pickup_helper_name LIKE ?)";
                $like = '%' . $filters['search'] . '%';
                array_push($params, $like, $like, $like, $like, $like, $like, $like, $like, $like, $like, $like);
            }
            if (!empty($filters['package_id'])) {
                $sql .= " AND p.id = ?";
                $params[] = (int)$filters['package_id'];
            }
            if (!empty($filters['deceased_id'])) {
                $sql .= " AND p.deceased_registry_id = ?";
                $params[] = (int)$filters['deceased_id'];
            }

            $sql .= " ORDER BY p.created_at DESC, p.id DESC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $itemStmt  = $this->pdo->prepare("SELECT pi.inventory_id, pi.quantity, i.item_name, i.category
                FROM equipment_movement_package_items pi
                JOIN inventory_items i ON i.id = pi.inventory_id
                WHERE pi.package_id = ? ORDER BY i.item_name");
            $eventStmt = $this->pdo->prepare("SELECT e.*, s.full_name AS staff_name
                FROM equipment_movement_package_events e
                LEFT JOIN staff s ON s.id = e.staff_id
                WHERE e.package_id = ? ORDER BY e.occurred_at ASC, e.id ASC");

            foreach ($rows as &$row) {
                $row['deceased_name'] = trim(implode(' ', array_filter([
                    $row['first_name'], $row['middle_name'], $row['last_name']
                ])));
                $itemStmt->execute([(int)$row['id']]);
                $row['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
                $eventStmt->execute([(int)$row['id']]);
                $row['events'] = $eventStmt->fetchAll(PDO::FETCH_ASSOC);
                $row['is_overdue'] = $this->isMovementOverdue($row);

                $row['driver_name']        = $row['driver_name'] ?? '';
                $row['helper_name']        = $row['helper_name'] ?? '';
                $row['pickup_driver_name'] = $row['pickup_driver_name'] ?? '';
                $row['pickup_helper_name'] = $row['pickup_helper_name'] ?? '';
            }
            unset($row);
            return $rows;
        } catch (Throwable $e) {
            error_log('Equipment::getFuneralMovements error: ' . $e->getMessage());
            return [];
        }
    }

    public function getFuneralMovementById($id) {
        $rows = $this->getFuneralMovements(['package_id' => $id]);
        return $rows[0] ?? null;
    }

    private function isMovementOverdue($row) {
        $status = strtolower($row['status'] ?? '');
        if (in_array($status, ['returned', 'cancelled', 'picked_up'], true)) return false;
        $expected = $row['interment_end'] ?? null;
        if (!$expected) return false;
        return strtotime($expected) < time();
    }

    public function createFuneralMovement($data, $staffId = null) {
        if (!$this->pdo) return ['success' => false, 'message' => 'Database unavailable'];

        $deceasedId      = (int)($data['deceased_registry_id'] ?? 0);
        $reservationId   = !empty($data['reservation_id']) ? (int)$data['reservation_id'] : null;
        $groupId         = !empty($data['group_id'])       ? (int)$data['group_id']       : null;
        $groupName       = !empty($data['group_name'])     ? trim((string)$data['group_name']) : null;
        $items           = $data['items'] ?? [];
        $destination     = trim((string)($data['delivery_location'] ?? ''));
        $pickupLoc       = trim((string)($data['pickup_location'] ?? 'Storage Room'));
        $deliveryAt      = $data['delivery_date'] ?? null;
        $pickupAt        = $data['pickup_date'] ?? null;
        $expectedRet     = $data['expected_return'] ?? null;
        $receiver        = trim((string)($data['receiver_name'] ?? ''));
        $receiverContact = trim((string)($data['receiver_contact'] ?? ''));
        $purpose         = trim((string)($data['purpose'] ?? ''));
        $remarks         = trim((string)($data['remarks'] ?? ''));

        if ($deceasedId < 1)   return ['success' => false, 'message' => 'Select a deceased record.'];
        if ($destination === '') return ['success' => false, 'message' => 'Enter the wake/funeral location.'];
        if (!is_array($items) || !$items) return ['success' => false, 'message' => 'Select at least one equipment item for the group.'];

        $normalizedItems = [];
        foreach ($items as $item) {
            $invId = filter_var($item['inventory_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $qty   = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$invId || !$qty) return ['success' => false, 'message' => 'Each selected equipment must have a valid quantity.'];
            $normalizedItems[$invId] = ($normalizedItems[$invId] ?? 0) + $qty;
        }
        ksort($normalizedItems);

        $normalizeDt = static function ($value) {
            if (!$value) return null;
            $value = str_replace('T', ' ', (string)$value);
            if (strlen($value) === 16) $value .= ':00';
            return $value;
        };
        $deliveryAt  = $normalizeDt($deliveryAt);
        $pickupAt    = $normalizeDt($pickupAt);
        $expectedRet = $normalizeDt($expectedRet);
        $intermentStart = $pickupAt;
        $intermentEnd   = $expectedRet;

        $ownsTxn = !$this->pdo->inTransaction();
        try {
            if ($ownsTxn) $this->pdo->beginTransaction();

            if ($groupId) {
                $groupStmt = $this->pdo->prepare("SELECT id, name, total_sets FROM equipment_groups WHERE id = ? FOR UPDATE");
                $groupStmt->execute([$groupId]);
                $grp = $groupStmt->fetch(PDO::FETCH_ASSOC);
                if (!$grp) {
                    throw new RuntimeException('The selected equipment group was not found.');
                }
                $groupName = $grp['name'];

                $borrowedStmt = $this->pdo->prepare("
                    SELECT COUNT(*) FROM equipment_movement_packages p
                    WHERE p.status NOT IN ('returned','cancelled')
                      AND (
                            (p.group_id = ?)
                         OR (p.group_name = ? AND p.group_name IS NOT NULL AND p.group_name <> '')
                      )
                ");
                $borrowedStmt->execute([(int)$groupId, $groupName]);
                $borrowed = (int)$borrowedStmt->fetchColumn();
                $total    = max(0, (int)$grp['total_sets']);
                if ($borrowed >= $total) {
                    throw new RuntimeException(
                        'No available package for "' . $groupName . '". All ' . $total .
                        ' complete set(s) are currently in use.'
                    );
                }
            }

            $stmt = $this->pdo->prepare("INSERT INTO equipment_movement_packages
                (deceased_registry_id, reservation_id, group_id, group_name,
                 pickup_location, delivery_location,
                 interment_start, interment_end, created_by, status, delivered_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'requested', ?)");
            $stmt->execute([
                $deceasedId, $reservationId, $groupId, $groupName,
                $pickupLoc, $destination,
                $intermentStart, $intermentEnd,
                $staffId ? (int)$staffId : null,
                $deliveryAt ?: null
            ]);
            $packageId = (int)$this->pdo->lastInsertId();

            $lookup = $this->pdo->prepare("SELECT item_type, category, quantity FROM inventory_items WHERE id = ? FOR UPDATE");
            $ins    = $this->pdo->prepare("INSERT INTO equipment_movement_package_items (package_id, inventory_id, quantity) VALUES (?, ?, ?)");
            foreach ($normalizedItems as $invId => $qty) {
                $lookup->execute([$invId]);
                $inv = $lookup->fetch(PDO::FETCH_ASSOC);
                if (!$inv) {
                    throw new RuntimeException('Selected item #' . $invId . ' was not found in inventory.');
                }
                $itemType = strtolower(trim((string)($inv['item_type'] ?? '')));
                $category = strtolower(trim((string)($inv['category'] ?? '')));
                $isEquipment = ($itemType === 'equipment')
                            || (strpos($itemType, 'equipment') !== false)
                            || (strpos($category, 'equipment') !== false)
                            || (strpos($category, 'chapel') !== false);
                if (!$isEquipment) {
                    throw new RuntimeException('Selected item is not a valid equipment item.');
                }
                $ins->execute([$packageId, $invId, $qty]);
            }

            $eventNote = $purpose ? "Purpose: {$purpose}" : 'Funeral equipment movement created';
            if ($groupName) $eventNote = "Group: {$groupName} | " . $eventNote;
            if ($receiver) $eventNote .= " | Receiver: {$receiver}";
            if ($receiverContact) $eventNote .= " ({$receiverContact})";
            if ($remarks) $eventNote .= " | {$remarks}";

            $evt = $this->pdo->prepare("INSERT INTO equipment_movement_package_events
                (package_id, event_type, location, staff_id, notes, occurred_at)
                VALUES (?, 'prepared', ?, ?, ?, NOW())");
            $evt->execute([$packageId, $destination, $staffId ? (int)$staffId : null, $eventNote]);

            if ($ownsTxn) $this->pdo->commit();
            return ['success' => true, 'message' => 'Equipment movement record created.', 'package_id' => $packageId];
        } catch (Throwable $e) {
            if ($ownsTxn && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::createFuneralMovement error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function recordFuneralMovementEvent($packageId, $stage, $staffId, $extra = []) {
        if (!$this->pdo) return ['success' => false, 'message' => 'Database unavailable'];
        $packageId = (int)$packageId;
        $stage     = strtolower(trim((string)$stage));

        $map = [
            'for_delivery' => ['from' => ['requested'],                              'to' => 'for_delivery', 'col' => null],
            'in_transit'   => ['from' => ['for_delivery'],                           'to' => 'in_transit',   'col' => null],
            'delivered'    => ['from' => ['in_transit','for_delivery','requested'],  'to' => 'delivered',    'col' => 'delivered_at'],
            'in_use'       => ['from' => ['delivered'],                              'to' => 'in_use',       'col' => null],
            'for_pickup'   => ['from' => ['in_use','delivered'],                     'to' => 'for_pickup',   'col' => null],
            'picked_up'    => ['from' => ['for_pickup','in_use','delivered'],        'to' => 'picked_up',    'col' => 'picked_up_at'],
            'returned'     => ['from' => ['picked_up'],                              'to' => 'returned',     'col' => 'returned_at'],
            'cancelled'    => ['from' => ['requested','for_delivery','in_transit'],  'to' => 'cancelled',    'col' => null],
        ];
        if (!isset($map[$stage])) return ['success' => false, 'message' => 'Invalid movement stage.'];

        $transition = $map[$stage];
        $location   = trim((string)($extra['location'] ?? ''));
        $notes      = trim((string)($extra['notes'] ?? ''));
        $condition  = trim((string)($extra['condition'] ?? ''));

        $driverName = trim((string)($extra['driver_name'] ?? ''));
        $helperName = trim((string)($extra['helper_name'] ?? ''));

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM equipment_movement_packages WHERE id = ? FOR UPDATE");
            $stmt->execute([$packageId]);
            $pkg = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pkg) throw new RuntimeException('Movement record not found.');
            if (!in_array($pkg['status'], $transition['from'], true)) {
                throw new RuntimeException('This movement cannot advance to that stage from its current status.');
            }

            // STRICT GUARD: delivered requires valid Driver + Helper
            if ($stage === 'delivered') {
                $this->assertDeliveryRequirements($packageId);
            }

            // STRICT GUARD: picked_up requires valid Pickup Driver
            if ($stage === 'picked_up') {
                $pd = self::validatePersonnelName($pkg['pickup_driver_name'] ?? '', 'Pickup Driver');
                if (!$pd['ok']) {
                    throw new RuntimeException('Pickup Driver is required before the equipment can be collected.');
                }
            }

            if ($stage === 'delivered' || $stage === 'picked_up') {
                $this->applyEquipmentMovement($packageId, 'out', $staffId);
            } elseif ($stage === 'returned') {
                $this->applyEquipmentMovement($packageId, 'in', $staffId);
            }

            $updateSql = "UPDATE equipment_movement_packages SET status = ?";
            $params    = [$transition['to']];
            if ($transition['col']) {
                $updateSql .= ", {$transition['col']} = NOW()";
            }
            if ($driverName !== '') {
                $updateSql .= ", driver_name = ?";
                $params[] = $driverName;
            }
            if ($helperName !== '') {
                $updateSql .= ", helper_name = ?";
                $params[] = $helperName;
            }
            $updateSql .= " WHERE id = ?";
            $params[] = $packageId;
            $this->pdo->prepare($updateSql)->execute($params);

            $noteParts = [];
            if ($notes)      $noteParts[] = $notes;
            if ($condition)  $noteParts[] = "Condition: {$condition}";
            if ($driverName) $noteParts[] = "Driver: {$driverName}";
            if ($helperName) $noteParts[] = "Helper: {$helperName}";
            $noteStr = implode(' | ', $noteParts);

            $evt = $this->pdo->prepare("INSERT INTO equipment_movement_package_events
                (package_id, event_type, location, staff_id, notes, occurred_at)
                VALUES (?, ?, ?, ?, ?, NOW())");
            $evt->execute([
                $packageId,
                $this->eventTypeForStage($stage),
                $location ?: null,
                $staffId ? (int)$staffId : null,
                $noteStr ?: null
            ]);

            $this->pdo->commit();
            return ['success' => true, 'message' => 'Movement updated to ' . str_replace('_', ' ', $transition['to']) . '.'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Equipment::recordFuneralMovementEvent error: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function eventTypeForStage($stage) {
        $map = [
            'for_delivery' => 'prepared',
            'in_transit'   => 'picked_up',
            'delivered'    => 'delivered',
            'in_use'       => 'delivered',
            'for_pickup'   => 'delivered',
            'picked_up'    => 'picked_up',
            'returned'     => 'returned',
            'cancelled'    => 'prepared',
        ];
        return $map[$stage] ?? 'prepared';
    }

    private function applyEquipmentMovement($packageId, $direction, $staffId) {
        $items = $this->pdo->prepare("SELECT pi.inventory_id, pi.quantity
            FROM equipment_movement_package_items pi WHERE pi.package_id = ?");
        $items->execute([$packageId]);
        $rows = $items->fetchAll(PDO::FETCH_ASSOC);

        $pkgStmt = $this->pdo->prepare("SELECT reservation_id FROM equipment_movement_packages WHERE id = ?");
        $pkgStmt->execute([$packageId]);
        $reservationId = $pkgStmt->fetchColumn() ?: null;

        $mov = $this->pdo->prepare("INSERT INTO equipment_movements
            (inventory_id, direction, quantity, staff_id, reservation_id, package_id, notes, moved_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");

        foreach ($rows as $item) {
            $mov->execute([
                (int)$item['inventory_id'],
                $direction,
                (int)$item['quantity'],
                $staffId ? (int)$staffId : null,
                $reservationId ? (int)$reservationId : null,
                $packageId,
                'Funeral movement package #' . $packageId
            ]);
        }
    }
}