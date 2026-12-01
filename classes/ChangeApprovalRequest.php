<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Activity.php';
require_once __DIR__ . '/ChapelPricing.php';

class ChangeApprovalRequest
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->ensureTable();
    }

    private function ensureTable(): void
    {
        $this->db->exec("CREATE TABLE IF NOT EXISTS change_approval_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            module VARCHAR(50) NOT NULL,
            action VARCHAR(20) NOT NULL,
            record_id INT NOT NULL,
            request_data LONGTEXT NOT NULL,
            requested_by INT NOT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            reviewed_by INT NULL,
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reviewed_at DATETIME NULL,
            KEY change_approval_status (status, requested_at),
            KEY change_approval_requester (requested_by),
            KEY change_approval_record (module, record_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function create(string $module, string $action, int $recordId, array $data, int $requestedBy): int
    {
        $allowedActions = ['update', 'delete'];
        $allowedModules = ['deceased_registry', 'inventory', 'services', 'service_packages', 'equipment_groups', 'fleet_trips'];
        if (!in_array($module, $allowedModules, true)
            || !in_array($action, $allowedActions, true)
            || $recordId < 1
            || $requestedBy < 1) {
            throw new InvalidArgumentException('Invalid change approval request.');
        }

        $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($encoded) > 1000000) {
            throw new InvalidArgumentException('The requested change is too large.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO change_approval_requests (module, action, record_id, request_data, requested_by)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$module, $action, $recordId, $encoded, $requestedBy]);
        return (int)$this->db->lastInsertId();
    }

    public function getPending(): array
    {
        $stmt = $this->db->query("
            SELECT r.id, r.module, r.action, r.record_id, r.request_data, r.requested_by,
                   r.requested_at, s.full_name AS requester_name
            FROM change_approval_requests r
            LEFT JOIN staff s ON s.id = r.requested_by
            WHERE r.status = 'pending'
            ORDER BY r.requested_at ASC, r.id ASC
        ");
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($requests as &$request) {
            $data = json_decode($request['request_data'], true);
            $request['request_data'] = is_array($data) ? $data : [];
        }
        unset($request);
        return $requests;
    }

    public function getById(int $requestId): ?array
    {
        $stmt = $this->db->prepare('SELECT id, module, action, record_id, requested_by FROM change_approval_requests WHERE id = ?');
        $stmt->execute([$requestId]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        return $request ?: null;
    }

    public function review(int $requestId, string $decision, int $reviewerId): bool
    {
        if ($requestId < 1 || $reviewerId < 1 || !in_array($decision, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException('Invalid approval decision.');
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM change_approval_requests
                WHERE id = ? AND status = 'pending'
                FOR UPDATE
            ");
            $stmt->execute([$requestId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$request) {
                throw new RuntimeException('This request has already been reviewed or does not exist.');
            }

            if ($decision === 'approve') {
                $data = json_decode($request['request_data'], true);
                if (!is_array($data)) {
                    throw new RuntimeException('The saved change request is invalid.');
                }
                $this->apply($request['module'], $request['action'], (int)$request['record_id'], $data, $reviewerId);
            }

            $stmt = $this->db->prepare("
                UPDATE change_approval_requests
                SET status = ?, reviewed_by = ?, reviewed_at = NOW()
                WHERE id = ? AND status = 'pending'
            ");
            $stmt->execute([$decision === 'approve' ? 'approved' : 'rejected', $reviewerId, $requestId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('The request could not be reviewed.');
            }
            $this->db->commit();
            $resultLabel = $decision === 'approve' ? 'approved' : 'rejected';
            Activity::log('approval', ucfirst($resultLabel) . ' ' . $request['module'] . ' ' . $request['action'] . ' request #' . $requestId, $reviewerId);
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function apply(string $module, string $action, int $recordId, array $data, int $reviewerId): void
    {
        if ($action === 'delete') {
            $this->applyDelete($module, $recordId, $reviewerId);
            return;
        }
        if ($action !== 'update') {
            throw new RuntimeException('Unsupported requested action.');
        }

        switch ($module) {
            case 'inventory':
                require_once __DIR__ . '/Inventory.php';
                $inventory = new Inventory();
                $existing = $inventory->getById($recordId);
                if (!empty($data['reorder_level_only'])) {
                    if (!$existing || (int)($data['minimum_stock'] ?? -1) < 0) {
                        throw new RuntimeException('The inventory item no longer exists or its reorder level is invalid.');
                    }
                    $result = $inventory->setReorderLevel($recordId, (int)$data['minimum_stock'], $reviewerId);
                    if (empty($result['success'])) {
                        throw new RuntimeException('Failed to apply the inventory reorder-level change.');
                    }
                    return;
                }
                if (!$existing || empty($data['item_name']) || empty($data['category'])) {
                    throw new RuntimeException('The inventory item no longer exists or its request data is incomplete.');
                }
                if ($inventory->findDuplicate($data['item_name'], $data['category'], $recordId)) {
                    throw new RuntimeException('Another inventory item already uses that name and category.');
                }
                if (!$inventory->update($recordId, $data, $reviewerId)) {
                    throw new RuntimeException('Failed to apply the inventory change.');
                }
                return;

            case 'deceased_registry':
                require_once __DIR__ . '/DeceasedRegistry.php';
                require_once __DIR__ . '/../sql/create_deceased_custom_items_table.php';
                require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';
                $registry = new DeceasedRegistry(false);
                if (!$registry->getById($recordId) || !$registry->update($recordId, $data['record'] ?? [])) {
                    throw new RuntimeException('The deceased record no longer exists or could not be updated.');
                }
                replaceDeceasedCustomItems($this->db, $recordId, $data['custom_items'] ?? []);
                saveDeceasedServiceEquipment(
                    $this->db,
                    $recordId,
                    (int)($data['record']['service_package_id'] ?? 0),
                    $data['equipment'] ?? [],
                    $reviewerId,
                    $data['record']['service_scope'] ?? 'travel',
                    ($data['record']['registration_type'] ?? '') === 'chapel_only'
                );
                // Approved edits re-post the record's billing lines, same as a direct save.
                require_once __DIR__ . '/BillingService.php';
                (new BillingService($this->db, $reviewerId))->syncRegistryCharges($recordId);
                return;

            case 'services':
                if (!$this->recordExists('services', $recordId)) {
                    throw new RuntimeException('The service no longer exists.');
                }
                $columns = $this->db->query('SHOW COLUMNS FROM services')->fetchAll(PDO::FETCH_COLUMN);
                $hasRoomId = in_array('default_room_id', $columns, true);
                $hasRoomDays = in_array('default_room_days', $columns, true);
                $fields = "name=?, code=?, description=?, category=?, price=?, unit=?, duration_hours=?, display_order=?";
                $values = [
                    $data['name'] ?? '', $data['code'] ?? '', $data['description'] ?? '',
                    $data['category'] ?? 'other', (float)($data['price'] ?? 0), $data['unit'] ?? 'service',
                    (int)($data['duration_hours'] ?? 0), (int)($data['display_order'] ?? 0),
                ];
                if ($hasRoomId && $hasRoomDays) {
                    $fields .= ', default_room_id=?, default_room_days=?';
                    $values[] = $data['default_room_id'] ?? null;
                    $values[] = $data['default_room_days'] ?? null;
                }
                $fields .= ', is_active=?, is_customizable=? WHERE id=?';
                $values[] = !empty($data['is_active']) ? 1 : 0;
                $values[] = !empty($data['is_customizable']) ? 1 : 0;
                $values[] = $recordId;
                $stmt = $this->db->prepare('UPDATE services SET ' . $fields);
                $stmt->execute($values);
                if (($data['category'] ?? '') === 'chapel' && !empty($data['default_room_id'])
                    && isset($data['regular_rate'], $data['discount_value'], $data['discount_duration_days'], $data['senior_rate'])) {
                    $discountEnabled = !empty($data['discount_enabled']);
                    $discountedRate = ChapelPricing::calculateDiscountedRate(
                        $data['regular_rate'],
                        $discountEnabled,
                        $data['discount_type'] ?? '',
                        $data['discount_value']
                    );
                    $duration = filter_var($data['discount_duration_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
                    $seniorRate = filter_var($data['senior_rate'], FILTER_VALIDATE_FLOAT);
                    if (!$duration || $seniorRate === false || !is_finite((float)$seniorRate) || $seniorRate < 0
                        || !in_array(($data['senior_rate_mode'] ?? ''), ['automatic', 'manual'], true)) {
                        throw new RuntimeException('The requested room pricing configuration is invalid.');
                    }
                    $roomStmt = $this->db->prepare("
                        UPDATE chapels
                        SET capacity = ?, aircon_type = ?, features = ?, regular_rate = ?, discounted_rate = ?,
                            daily_rate = ?, discount_enabled = ?, discount_type = ?, discount_value = ?,
                            discount_duration_days = ?, senior_rate_mode = ?, senior_rate = ?
                        WHERE id = ?
                    ");
                    $roomStmt->execute([
                        $data['room_capacity'] ?? null,
                        $data['room_aircon_type'] ?? null,
                        ($data['room_features'] ?? '') !== '' ? $data['room_features'] : null,
                        (float)$data['regular_rate'],
                        $discountedRate,
                        (float)$data['regular_rate'],
                        $discountEnabled ? 1 : 0,
                        $data['discount_type'],
                        (float)$data['discount_value'],
                        $duration,
                        $data['senior_rate_mode'],
                        (float)$seniorRate,
                        (int)$data['default_room_id'],
                    ]);
                    if ($roomStmt->rowCount() === 0) {
                        $roomCheck = $this->db->prepare('SELECT id FROM chapels WHERE id = ?');
                        $roomCheck->execute([(int)$data['default_room_id']]);
                        if (!$roomCheck->fetchColumn()) {
                            throw new RuntimeException('The requested chapel room no longer exists.');
                        }
                    }
                }
                return;

            case 'service_packages':
                if (!empty($data['toggle_active'])) {
                    $stmt = $this->db->prepare('UPDATE service_packages SET is_active = 1 - is_active WHERE id = ?');
                    $stmt->execute([$recordId]);
                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException('The service package no longer exists or its status did not change.');
                    }
                    return;
                }
                $this->applyPackageUpdate($recordId, $data);
                return;

            case 'equipment_groups':
                require_once __DIR__ . '/Equipment.php';
                $result = (new Equipment(false))->saveEquipmentGroup(
                    $data['name'] ?? '',
                    $data['description'] ?? '',
                    $data['items'] ?? [],
                    $recordId,
                    $reviewerId,
                    (int)($data['total_sets'] ?? 1)
                );
                if (empty($result['success'])) {
                    throw new RuntimeException($result['message'] ?? 'Failed to apply the equipment group change.');
                }
                return;

            case 'fleet_trips':
                // Re-runs the double-booking check; a slot taken since the request was made rejects the approval.
                require_once __DIR__ . '/FleetTrip.php';
                (new FleetTrip($this->db, $reviewerId))->applyApprovedChange($recordId, 'update', $data);
                return;

            default:
                throw new RuntimeException('Unsupported approval request module.');
        }
    }

    private function applyDelete(string $module, int $recordId, int $reviewerId): void
    {
        switch ($module) {
            case 'inventory':
                require_once __DIR__ . '/Inventory.php';
                if (!(new Inventory())->delete($recordId, $reviewerId)) {
                    throw new RuntimeException('Failed to delete the inventory item.');
                }
                return;
            case 'deceased_registry':
                require_once __DIR__ . '/DeceasedRegistry.php';
                require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';
                releaseDeceasedServiceEquipment($this->db, $recordId, $reviewerId);
                require_once __DIR__ . '/BillingService.php';
                (new BillingService($this->db, $reviewerId))->voidItemsBySource('registry', $recordId, [], 'Registry record deleted');
                if (!(new DeceasedRegistry(false))->delete($recordId)) {
                    throw new RuntimeException('Failed to delete the deceased record.');
                }
                return;
            case 'services':
                $stmt = $this->db->prepare('DELETE FROM services WHERE id = ?');
                $stmt->execute([$recordId]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('The service no longer exists.');
                }
                return;
            case 'service_packages':
                $stmt = $this->db->prepare('DELETE FROM service_packages WHERE id = ?');
                $stmt->execute([$recordId]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('The service package no longer exists.');
                }
                return;
            case 'equipment_groups':
                require_once __DIR__ . '/Equipment.php';
                if (!(new Equipment(false))->deleteEquipmentGroup($recordId)) {
                    throw new RuntimeException('The equipment group no longer exists or could not be deleted.');
                }
                return;
            case 'fleet_trips':
                require_once __DIR__ . '/FleetTrip.php';
                (new FleetTrip($this->db, $reviewerId))->applyApprovedChange($recordId, 'delete', []);
                return;
            default:
                throw new RuntimeException('Unsupported approval request module.');
        }
    }

    private function applyPackageUpdate(int $packageId, array $data): void
    {
        if (!$this->recordExists('service_packages', $packageId)
            || empty($data['name']) || empty($data['code'])) {
            throw new RuntimeException('The package no longer exists or its request data is incomplete.');
        }

        $this->db->prepare("UPDATE service_packages SET name=?, code=?, description=?, category=?, base_price=?, is_active=?, is_customizable=? WHERE id=?")
            ->execute([
                $data['name'], $data['code'], $data['description'] ?? '', $data['category'] ?? 'standard',
                (float)($data['base_price'] ?? 0), !empty($data['is_active']) ? 1 : 0,
                !empty($data['is_customizable']) ? 1 : 0, $packageId
            ]);
        // Chapel Only equipment flags (sent by newer requests only): one default at most, and only when offered.
        if (array_key_exists('chapel_only_equipment', $data)) {
            $offered = !empty($data['chapel_only_equipment']) ? 1 : 0;
            $default = $offered && !empty($data['is_chapel_only_default']) ? 1 : 0;
            if ($default) {
                $this->db->prepare('UPDATE service_packages SET is_chapel_only_default = 0 WHERE id <> ?')->execute([$packageId]);
            }
            $this->db->prepare('UPDATE service_packages SET chapel_only_equipment = ?, is_chapel_only_default = ? WHERE id = ?')
                ->execute([$offered, $default, $packageId]);
        }
        foreach (['package_services', 'package_addons', 'package_equipment'] as $table) {
            $this->db->prepare("DELETE FROM {$table} WHERE package_id = ?")->execute([$packageId]);
        }

        $serviceInsert = $this->db->prepare('INSERT INTO package_services (package_id, service_id) VALUES (?, ?)');
        foreach (($data['service_ids'] ?? []) as $serviceId) {
            $serviceInsert->execute([$packageId, (int)$serviceId]);
        }
        $equipmentInsert = $this->db->prepare('INSERT INTO package_equipment (package_id, inventory_id, quantity, price) VALUES (?, ?, ?, ?)');
        foreach (($data['equipment'] ?? []) as $item) {
            $lookup = $this->db->prepare("SELECT unit_price, quantity FROM inventory_items WHERE id = ? AND item_type = 'equipment'");
            $lookup->execute([(int)($item['inventory_id'] ?? 0)]);
            $inventoryItem = $lookup->fetch(PDO::FETCH_ASSOC);
            $quantity = (int)($item['quantity'] ?? 0);
            if (!$inventoryItem || $quantity < 1 || $quantity > (int)$inventoryItem['quantity']) {
                throw new RuntimeException('Requested package equipment is no longer available.');
            }
            $equipmentInsert->execute([(int)$packageId, (int)$item['inventory_id'], $quantity, $inventoryItem['unit_price']]);
        }
        $addonInsert = $this->db->prepare('INSERT INTO package_addons (package_id, addon_name, description, price, display_order) VALUES (?, ?, ?, ?, ?)');
        foreach (($data['addons'] ?? []) as $order => $addon) {
            if (trim((string)($addon['name'] ?? '')) === '') {
                continue;
            }
            $addonInsert->execute([
                $packageId, trim($addon['name']), trim($addon['description'] ?? ''),
                (float)($addon['price'] ?? 0), (int)$order
            ]);
        }
    }

    private function recordExists(string $table, int $recordId): bool
    {
        $allowedTables = ['services', 'service_packages'];
        if (!in_array($table, $allowedTables, true)) {
            throw new InvalidArgumentException('Invalid record table.');
        }
        $stmt = $this->db->prepare("SELECT 1 FROM {$table} WHERE id = ? LIMIT 1");
        $stmt->execute([$recordId]);
        return (bool)$stmt->fetchColumn();
    }
}
