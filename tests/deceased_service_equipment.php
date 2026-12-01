<?php
require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';

class ServiceEquipmentTestPDO extends PDO {
    public $stock = [10 => 5];
    public $packages = [4 => [10 => ['price' => 40.00, 'item_name' => 'PA System']]];
    public $assignments = [];
    public $movements = [];
    public $logs = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false {
        return new ServiceEquipmentTestStatement($this, $query);
    }
}

class ServiceEquipmentTestStatement extends PDOStatement {
    private $pdo;
    private $sql;
    private $rows = [];

    public function __construct(ServiceEquipmentTestPDO $pdo, string $sql) {
        $this->pdo = $pdo;
        $this->sql = ltrim($sql);
    }

    public function execute(?array $params = null): bool {
        $params = $params ?? [];
        $this->rows = [];
        if (strpos($this->sql, 'SELECT inventory_id, quantity, price') === 0) {
            foreach ($this->pdo->assignments as $item) {
                if ((int)$item['deceased_registry_id'] === (int)$params[0]) {
                    $this->rows[] = [
                        'inventory_id' => $item['inventory_id'],
                        'quantity' => $item['quantity'],
                        'price' => $item['price'],
                    ];
                }
            }
        } elseif (strpos($this->sql, 'SELECT pe.inventory_id, pe.price, i.item_name, i.quantity AS stock') === 0) {
            foreach ($this->pdo->packages[(int)$params[0]] ?? [] as $inventoryId => $item) {
                $this->rows[] = [
                    'inventory_id' => $inventoryId,
                    'price' => $item['price'],
                    'item_name' => $item['item_name'],
                    'stock' => $this->pdo->stock[$inventoryId],
                ];
            }
        } elseif (strpos($this->sql, 'SELECT id AS inventory_id, unit_price AS price') === 0) {
            $inventoryId = (int)$params[0];
            if (array_key_exists($inventoryId, $this->pdo->stock)) {
                $this->rows[] = [
                    'inventory_id' => $inventoryId,
                    'price' => 15.00,
                    'item_name' => 'PA System',
                    'stock' => $this->pdo->stock[$inventoryId],
                ];
            }
        } elseif (strpos($this->sql, 'SELECT id, item_name, item_type, quantity FROM inventory_items') === 0) {
            $inventoryId = (int)$params[0];
            if (array_key_exists($inventoryId, $this->pdo->stock)) {
                $this->rows[] = [
                    'id' => $inventoryId,
                    'item_name' => 'PA System',
                    'item_type' => 'equipment',
                    'quantity' => $this->pdo->stock[$inventoryId],
                ];
            }
        } elseif (strpos($this->sql, 'SELECT quantity FROM inventory_items') === 0) {
            $inventoryId = (int)$params[0];
            if (array_key_exists($inventoryId, $this->pdo->stock)) {
                $this->rows[] = ['quantity' => $this->pdo->stock[$inventoryId]];
            }
        } elseif (strpos($this->sql, 'SELECT id FROM equipment_movements') === 0) {
            foreach ($this->pdo->movements as $movement) {
                $statusMatches = strpos($this->sql, "status <> 'returned'") !== false
                    ? $movement['status'] !== 'returned'
                    : (strpos($this->sql, "status = 'borrowed'") === false || $movement['status'] === 'borrowed');
                if ((int)$movement['deceased_registry_id'] === (int)$params[0] && $statusMatches) {
                    $this->rows[] = ['id' => $movement['id']];
                }
            }
        } elseif (strpos($this->sql, 'SELECT id, inventory_id, quantity, status') === 0) {
            foreach ($this->pdo->movements as $movement) {
                if ((int)$movement['deceased_registry_id'] === (int)$params[0]) $this->rows[] = $movement;
            }
        } elseif (strpos($this->sql, 'SELECT dr.service_scope,') === 0) {
            $this->rows[] = ['service_scope' => 'chapel', 'destination' => 'Test Chapel'];
        } elseif (strpos($this->sql, 'SELECT em.id, em.inventory_id, em.quantity, em.status') === 0) {
            foreach ($this->pdo->movements as $movement) {
                if ((int)$movement['id'] === (int)$params[0]) {
                    $inventoryId = (int)$movement['inventory_id'];
                    $this->rows[] = $movement + [
                        'item_name' => 'PA System',
                        'item_type' => 'equipment',
                        'stock' => $this->pdo->stock[$inventoryId],
                    ];
                }
            }
        } elseif (strpos($this->sql, 'UPDATE inventory_items SET quantity = ? WHERE id = ?') === 0) {
            $this->pdo->stock[(int)$params[1]] = (int)$params[0];
        } elseif (strpos($this->sql, 'INSERT INTO inventory_log') === 0) {
            $this->pdo->logs[] = $params;
        } elseif (strpos($this->sql, 'INSERT INTO equipment_movements') === 0) {
            $this->pdo->movements[] = [
                'id' => count($this->pdo->movements) + 1,
                'deceased_registry_id' => (int)$params[0],
                'service_package_id' => $params[1],
                'inventory_id' => (int)$params[2],
                'quantity' => (int)$params[3],
                'service_scope' => $params[4],
                'destination' => $params[5],
                'status' => 'reserved',
            ];
        } elseif (strpos($this->sql, 'UPDATE equipment_movements') === 0) {
            if (strpos($this->sql, "SET status = 'returned'") !== false) {
                foreach ($this->pdo->movements as &$movement) {
                    if ((int)$movement['id'] === (int)$params[1] && $movement['status'] !== 'returned') {
                        $movement['status'] = 'returned';
                    }
                }
                unset($movement);
            } else {
                foreach ($this->pdo->movements as &$movement) {
                    if ((int)$movement['id'] === (int)$params[4] && $movement['status'] !== 'returned') {
                        $movement['quantity'] = (int)$params[0];
                        $movement['service_package_id'] = $params[1];
                        $movement['service_scope'] = $params[2];
                        $movement['destination'] = $params[3];
                    }
                }
                unset($movement);
            }
        } elseif (strpos($this->sql, 'DELETE FROM deceased_service_equipment') === 0) {
            $this->pdo->assignments = array_values(array_filter(
                $this->pdo->assignments,
                function ($item) use ($params) {
                    return (int)$item['deceased_registry_id'] !== (int)$params[0];
                }
            ));
        } elseif (strpos($this->sql, 'INSERT INTO deceased_service_equipment') === 0) {
            $this->pdo->assignments[] = [
                'deceased_registry_id' => (int)$params[0],
                'service_package_id' => $params[1],
                'inventory_id' => (int)$params[2],
                'quantity' => (int)$params[3],
                'price' => (float)$params[4],
            ];
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
        return array_shift($this->rows) ?: false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        return $this->rows;
    }
}

$pdo = new ServiceEquipmentTestPDO();
saveDeceasedServiceEquipment($pdo, 1, 4, [['inventory_id' => 10, 'quantity' => 3]], 7, 'chapel');
if ($pdo->stock[10] !== 2 || $pdo->assignments[0]['quantity'] !== 3 || $pdo->assignments[0]['price'] !== 40.0
    || count($pdo->movements) !== 1 || $pdo->movements[0]['status'] !== 'reserved'
    || $pdo->movements[0]['service_scope'] !== 'chapel' || $pdo->movements[0]['destination'] !== 'Test Chapel') {
    throw new RuntimeException('New service equipment assignment did not deduct stock and create a borrowed movement.');
}

try {
    saveDeceasedServiceEquipment($pdo, 2, 4, [['inventory_id' => 10, 'quantity' => 3]], 7);
    throw new RuntimeException('Insufficient equipment stock was accepted.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'not enough available stock') === false) throw $e;
}
if ($pdo->stock[10] !== 2) throw new RuntimeException('Rejected assignment changed inventory stock.');

saveDeceasedServiceEquipment($pdo, 1, 4, [['inventory_id' => 10, 'quantity' => 4]], 7, 'chapel');
if ($pdo->stock[10] !== 1 || $pdo->assignments[0]['quantity'] !== 4) {
    throw new RuntimeException('Editing an assignment did not apply the stock delta.');
}
if ($pdo->movements[0]['quantity'] !== 4) {
    throw new RuntimeException('Editing an active movement did not update its borrowed quantity.');
}

returnEquipmentMovement($pdo, 1, 7);
if ($pdo->stock[10] !== 5 || $pdo->movements[0]['status'] !== 'returned') {
    throw new RuntimeException('Returning equipment did not restore stock and update movement status.');
}
try {
    returnEquipmentMovement($pdo, 1, 7);
    throw new RuntimeException('A returned movement was processed more than once.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'already been returned') === false) throw $e;
}
if ($pdo->stock[10] !== 5) throw new RuntimeException('Duplicate return changed inventory stock.');

saveDeceasedServiceEquipment($pdo, 1, 0, [], 7, 'chapel');
if ($pdo->stock[10] !== 5 || $pdo->assignments) {
    throw new RuntimeException('Removing a returned package assignment changed stock or retained the assignment.');
}

try {
    saveDeceasedServiceEquipment($pdo, 3, 4, [['inventory_id' => 99, 'quantity' => 1]], 7, 'chapel');
    throw new RuntimeException('Equipment outside the service package was accepted.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'not assigned to this service package') === false) throw $e;
}
if ($pdo->stock[10] !== 5) throw new RuntimeException('Invalid package equipment changed inventory stock.');

saveDeceasedServiceEquipment($pdo, 4, 4, [['inventory_id' => 10, 'quantity' => 2]], 7, 'travel');
if ($pdo->stock[10] !== 5 || count($pdo->movements) !== 1) {
    throw new RuntimeException('Travel service borrowed equipment or created a movement.');
}

// Chapel Only: equipment chosen without a package, priced from inventory.
saveDeceasedServiceEquipment($pdo, 5, 0, [['inventory_id' => 10, 'quantity' => 2]], 7, 'chapel', true);
$manualAssignment = end($pdo->assignments);
if ($pdo->stock[10] !== 3 || $manualAssignment['service_package_id'] !== null
    || $manualAssignment['quantity'] !== 2 || $manualAssignment['price'] !== 15.0
    || end($pdo->movements)['status'] !== 'reserved') {
    throw new RuntimeException('Chapel Only equipment was not reserved without a package.');
}
try {
    saveDeceasedServiceEquipment($pdo, 6, 0, [['inventory_id' => 99, 'quantity' => 1]], 7, 'chapel', true);
    throw new RuntimeException('Unknown Chapel Only equipment was accepted.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'no longer available') === false) throw $e;
}
try {
    saveDeceasedServiceEquipment($pdo, 7, 0, [['inventory_id' => 10, 'quantity' => 4]], 7, 'chapel', true);
    throw new RuntimeException('Chapel Only equipment beyond stock was accepted.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'not enough available stock') === false) throw $e;
}

try {
    releaseDeceasedServiceEquipment($pdo, 1, 7);
    throw new RuntimeException('A record with movement history was deleted.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'movement history exists') === false) throw $e;
}

echo "PASS: service equipment stock, movement, return, travel exclusion, package-membership, and Chapel Only checks\n";
