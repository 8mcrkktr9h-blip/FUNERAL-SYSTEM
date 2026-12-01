<?php
// Run: C:\xampp\php\php.exe tests/deceased_service_scope.php
// Exercises the registry POST handler with in-memory persistence.
require_once __DIR__ . '/../classes/DeceasedRegistry.php';
require_once __DIR__ . '/../classes/ChapelPricing.php';

class RegistryTestStore {
    public $rows = [];
    public function insert($table, $row) { $this->rows[1] = $row; return 1; }
    public function update($table, $id, $row) { $this->rows[$id] = $row; return true; }
    public function findOne($table, $where) { return $this->rows[$where['id']] ?? null; }
}

class RegistryTestStatement {
    private $sql;
    public function __construct($sql) { $this->sql = $sql; }
    public function execute($params = []) {
        if (strpos($this->sql, 'DELETE FROM deceased_custom_items') === 0) {
            RegistryTestConnection::$customItems = array_values(array_filter(
                RegistryTestConnection::$customItems,
                function ($item) use ($params) { return (int)$item['deceased_registry_id'] !== (int)$params[0]; }
            ));
        } elseif (strpos($this->sql, 'INSERT INTO deceased_custom_items') === 0) {
            RegistryTestConnection::$customItems[] = [
                'deceased_registry_id' => $params[0],
                'item_name' => $params[1],
                'description' => $params[2],
                'quantity' => $params[3],
                'unit' => $params[4],
                'price' => $params[5],
            ];
        }
        return true;
    }
    public function fetch($mode = null) {
        if (strpos($this->sql, 'SELECT base_price,') === 0) {
            return ['base_price' => 1000, 'casket_type' => ''];
        }
        if (strpos($this->sql, 'SHOW COLUMNS FROM service_packages') === 0) {
            return ['Field' => 'casket_type'];
        }
        if (strpos($this->sql, 'SELECT discounted_rate, regular_rate, senior_rate, discount_enabled, discount_duration_days, room_status FROM chapels') === 0) {
            return [
                'discounted_rate' => 1500,
                'regular_rate' => 8000,
                'senior_rate' => 5715,
                'discount_enabled' => 1,
                'discount_duration_days' => 4,
                'room_status' => RegistryTestConnection::$roomStatus,
            ];
        }
        if (strpos($this->sql, 'FROM service_packages') !== false) {
            return ['id' => 3, 'includes_room_service' => false];
        }
        return ['id' => 3, 'includes_room_service' => false];
    }
    public function fetchColumn() {
        if (strpos($this->sql, 'FROM schedules s') !== false
            || strpos($this->sql, "registration_type = 'chapel_only'") !== false) {
            return RegistryTestConnection::$chapelConflict ? 7 : false;
        }
        if (strpos($this->sql, 'FROM service_packages') !== false) return RegistryTestConnection::$packageExists;
        if (strpos($this->sql, 'SELECT chapel_id FROM deceased_registry') === 0) return 3;
        return 100;
    }
}

class RegistryTestConnection {
    public static $packageExists = 4;
    public static $roomStatus = 'Active';
    public static $chapelConflict = false;
    public static $packageEquipment = [];
    public static $savedEquipment = [];
    public static $releasedRecords = [];
    public static $customItems = [];
    public function prepare($sql) { return new RegistryTestStatement($sql); }
    public function query($sql) { return new RegistryTestStatement($sql); }
    public function beginTransaction() {}
    public function commit() {}
    public function inTransaction() { return false; }
    public function rollBack() {}
}

function replaceDeceasedCustomItems($pdo, $registryId, $items) {
    $pdo->prepare('DELETE FROM deceased_custom_items WHERE deceased_registry_id = ?')->execute([$registryId]);
    $insert = $pdo->prepare('INSERT INTO deceased_custom_items (deceased_registry_id, item_name, description, quantity, unit, price) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($items as $item) {
        $insert->execute([$registryId, $item['item_name'], $item['description'], $item['quantity'], $item['unit'], $item['price']]);
    }
}
function getServicePackageEquipment($pdo, $packageId) {
    return (int)$packageId === 4 ? RegistryTestConnection::$packageEquipment : [];
}
function resolveDynamicChapelBenefit($pdo, $packageId, $chapelId, $days, $rateType = 'standard') {
    return null;
}
function saveDeceasedServiceEquipment($pdo, $registryId, $packageId, $items, $staffId = null, $serviceScope = 'chapel', $manualSelection = false) {
    RegistryTestConnection::$savedEquipment[] = [
        'registry_id' => $registryId,
        'package_id' => $packageId,
        'items' => $items,
        'service_scope' => $serviceScope,
        'manual' => $manualSelection,
    ];
}
function releaseDeceasedServiceEquipment($pdo, $registryId, $staffId = null) {
    RegistryTestConnection::$releasedRecords[] = (int)$registryId;
}
class RegistryTestUser { public function validateCSRFToken($token) { return true; } }
class Activity { public static function log(...$args) {} }

$dbReflection = new ReflectionClass(Database::class);
$db = $dbReflection->newInstanceWithoutConstructor();
$dbReflection->getProperty('conn')->setValue($db, new RegistryTestConnection());
$dbReflection->getProperty('instance')->setValue(null, $db);

$source = file_get_contents(__DIR__ . '/../pages/deceased_registry.php');
$start = strpos($source, 'function normalizeLocalDateTime(');
$handlerStart = strpos($source, "if (\$_SERVER['REQUEST_METHOD'] === 'POST')");
eval(substr($source, $start, $handlerStart - $start));
$handler = substr($source, $handlerStart, strpos($source, '$search            =') - $handlerStart);
$failures = [];
$checks = 0;
function check($condition, $message) {
    global $failures, $checks;
    $checks++;
    if (!$condition) $failures[] = $message;
}
function submitRegistry($scope, $action = 'create', $overrides = []) {
    global $handler, $dbConn;
    $store = new RegistryTestStore();
    $reflection = new ReflectionClass(DeceasedRegistry::class);
    $registry = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('db')->setValue($registry, $store);
    $user = new RegistryTestUser();
    $canManageRegistry = $canDeleteRegistry = $canApproveRegistry = true;
    $changeWasSubmitted = false;
    $error = $success = '';
    RegistryTestConnection::$packageExists = 4;
    RegistryTestConnection::$packageEquipment = [
        ['inventory_id' => 5, 'price' => 25.00, 'item_name' => 'PA System', 'stock' => 20],
    ];
    RegistryTestConnection::$savedEquipment = [];
    RegistryTestConnection::$customItems = [['deceased_registry_id' => 1, 'item_name' => 'Old item']];
    $dbConn = Database::getInstance()->getConnection();
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = array_replace([
        'action' => $action, 'id' => 1, 'service_scope' => $scope,
        'room_rate_type' => 'standard',
        'first_name' => 'Test', 'last_name' => 'Record', 'date_of_death' => '2026-10-01',
        'date_of_birth' => '1990-01-01',
        'chapel_id' => 3, 'chapel_days' => 2, 'chapel_other_name' => '',
        'travel_location' => '123 Memorial Road, Sample City',
        'interment_location' => 'Sample Memorial Cemetery',
        'interment_date' => '2026-10-15', 'interment_time' => '10:30',
        'service_package_id' => 4,
        'equipment_items' => [
            5 => ['selected' => '1', 'inventory_id' => 5, 'quantity' => 3],
        ],
        'custom_item_name' => [], 'custom_item_desc' => [], 'custom_item_qty' => [],
        'custom_item_unit' => [], 'custom_item_price' => [],
    ], $overrides);
    eval($handler);
    return [$store->rows[1] ?? [], RegistryTestConnection::$savedEquipment, $error, $success];
}

foreach (['create', 'update'] as $action) {
    foreach (['travel' => 'travel', 'chapel' => 'chapel', 'home' => 'home',
              'chapel_only' => 'chapel', 'equipment_only' => 'home', 'chapel_equipment' => 'chapel'] as $input => $expected) {
        [$row, $assignments, $error] = submitRegistry($input, $action);
        check($error === '', "$action $input saves: $error");
        check(($row['service_scope'] ?? null) === $expected, "$action $input persists $expected");
        check(($row['chapel_id'] ?? null) === ($expected === 'chapel' ? 3 : null), "$action $input chapel persistence");
        check(($row['travel_location'] ?? '') === ($expected === 'travel' ? '123 Memorial Road, Sample City' : ''), "$action $input travel location persistence");
        check(($row['interment_location'] ?? '') === ($expected === 'home' ? 'Sample Memorial Cemetery' : ''), "$action $input interment location persistence");
        check(($row['interment_date'] ?? null) === ($expected === 'home' ? '2026-10-15' : null), "$action $input interment date persistence");
        check(($row['interment_time'] ?? null) === ($expected === 'home' ? '10:30' : null), "$action $input interment time persistence");
        check(($row['service_package_id'] ?? null) === 4, "$action $input retains selected package");
        check(($assignments[0]['items'][5]['quantity'] ?? null) === ($expected === 'travel' ? null : 3), "$action $input equipment borrowing matches service scope");
        check(($assignments[0]['service_scope'] ?? null) === $expected, "$action $input passes scope to equipment workflow");
    }

    [$row, , $error] = submitRegistry('chapel', 'create', ['chapel_days' => 5]);
    check($error === '' && (float)($row['chapel_subtotal'] ?? 0) === 14000.0, 'Standard room pricing applies discounted rate for 4 days and regular rate after');
    [$row, , $error] = submitRegistry('chapel', 'create', ['room_rate_type' => 'senior', 'chapel_days' => 2]);
    check($error === '' && (float)($row['chapel_subtotal'] ?? 0) === 3000.0
        && ($row['room_rate_type'] ?? '') === 'senior', 'Senior selection preserves discounted benefit days');
    [$row, , $error] = submitRegistry('chapel', 'create', ['room_rate_type' => 'senior', 'chapel_days' => 6]);
    check($error === '' && (float)($row['chapel_subtotal'] ?? 0) === 17430.0,
        'Senior rate applies only beyond the four discounted days');
    RegistryTestConnection::$roomStatus = 'Inactive';
    [$row, , $error] = submitRegistry('chapel', 'create');
    check($error !== '' && !$row, 'Inactive rooms cannot be selected for new registry records');
    [$row, , $error] = submitRegistry('chapel', 'update');
    check($error === '' && $row, 'Existing reservations may continue using their already assigned inactive room');
    RegistryTestConnection::$roomStatus = 'Active';

    [$row, $assignments, $error] = submitRegistry('travel', $action, [
        'equipment_items' => [5 => ['selected' => '', 'inventory_id' => 5, 'quantity' => 0]],
    ]);
    check($error === '' && $row && ($assignments[0]['items'] ?? []) === [], "$action Travel does not require or borrow package equipment");

    [$row, $assignments, $error] = submitRegistry('chapel', $action, ['chapel_id' => '']);
    check($error !== '' && !$row && !$assignments, "$action Chapel requires a chapel selection");
    [$row, $assignments, $error] = submitRegistry('chapel', $action, ['chapel_id' => 'other', 'chapel_other_name' => '']);
    check($error !== '' && !$row && !$assignments, "$action Other Chapel requires a name");
    [$row, $assignments, $error] = submitRegistry('chapel', $action, ['chapel_id' => 'other', 'chapel_other_name' => 'Community Chapel']);
    check($error === '' && ($row['chapel_id'] ?? null) === null
        && ($row['chapel_other_name'] ?? '') === 'Community Chapel', "$action saves Other Chapel name");
    [$row, $assignments, $error] = submitRegistry('travel', $action, ['travel_location' => '']);
    check($error !== '' && !$row, "$action Travel requires destination");
    [$row, $assignments, $error] = submitRegistry('home', $action, ['interment_location' => '']);
    check($error !== '' && !$row, "$action Home requires interment location");
    [$row, $assignments, $error] = submitRegistry('home', $action, ['interment_date' => '']);
    check($error !== '' && !$row, "$action Home requires interment date");
    [$row, $assignments, $error] = submitRegistry('home', $action, ['interment_time' => '']);
    check($error !== '' && !$row, "$action Home requires interment time");
    [$row, $assignments, $error] = submitRegistry('home', $action, ['interment_date' => '2026-02-30']);
    check($error !== '' && !$row, "$action rejects invalid interment date");
    [$row, $assignments, $error] = submitRegistry('home', $action, ['interment_time' => '25:99']);
    check($error !== '' && !$row, "$action rejects invalid interment time");
}

[$row, $assignments, $error] = submitRegistry('chapel', 'create', [
    'equipment_items' => [99 => ['selected' => '1', 'inventory_id' => 99, 'quantity' => 1]],
]);
check($error !== '' && !$row && !$assignments, 'Rejects equipment not assigned to the selected service package');
[$row, $assignments, $error] = submitRegistry('chapel', 'create', [
    'equipment_items' => [5 => ['selected' => '1', 'inventory_id' => 5, 'quantity' => 0]],
]);
check($error !== '' && !$row && !$assignments, 'Rejects non-positive equipment quantities');
[$row, $assignments, $error] = submitRegistry('travel', 'create', [
    'service_package_id' => '',
    'equipment_items' => [5 => ['selected' => '1', 'inventory_id' => 5, 'quantity' => 1]],
]);
check($error === '' && $row && ($assignments[0]['items'] ?? []) === [], 'Travel ignores equipment and does not require a service package for borrowing');

[$row, $assignments, $error] = submitRegistry('travel', 'create', [
    'custom_item_name' => ['Memorial flowers', 'Printed programs'],
    'custom_item_desc' => ['Family arrangement', ''],
    'custom_item_qty' => ['2', '50'],
    'custom_item_unit' => ['sets', 'copies'],
    'custom_item_price' => ['1250.00', '15'],
]);
check($error === '' && count(RegistryTestConnection::$customItems) === 2, 'Create saves custom items for the deceased record');
check(RegistryTestConnection::$customItems[0]['item_name'] === 'Memorial flowers'
    && RegistryTestConnection::$customItems[0]['quantity'] === 2
    && RegistryTestConnection::$customItems[0]['unit'] === 'sets'
    && RegistryTestConnection::$customItems[0]['price'] === 1250.0, 'Create persists custom item details and price');
[$row, $assignments, $error] = submitRegistry('travel', 'update', [
    'custom_item_name' => ['Updated custom item'],
    'custom_item_desc' => ['Updated'],
    'custom_item_qty' => ['3'],
    'custom_item_unit' => ['pcs'],
    'custom_item_price' => ['45.50'],
]);
check($error === '' && count(RegistryTestConnection::$customItems) === 1
    && RegistryTestConnection::$customItems[0]['item_name'] === 'Updated custom item', 'Update replaces the deceased custom item rows');
[$row, $assignments, $error] = submitRegistry('travel', 'create', [
    'custom_item_name' => ['Invalid item'],
    'custom_item_qty' => ['-1'],
    'custom_item_price' => ['10'],
]);
check($error !== '' && !$row, 'Custom item quantities must be positive whole numbers');
[$row, $assignments, $error] = submitRegistry('travel', 'create', [
    'custom_item_name' => ['Invalid item'],
    'custom_item_qty' => ['1'],
    'custom_item_price' => ['-1'],
]);
check($error !== '' && !$row, 'Custom item prices cannot be negative');

// Chapel Only registration
$chapelOnly = [
    'registration_type' => 'chapel_only', 'gender' => 'Female', 'date_of_birth' => '',
    'wake_start' => '2026-10-20T08:00', 'wake_end' => '2026-10-22T10:00',
    'informant_name' => 'Ana Record', 'informant_relationship' => 'Child', 'informant_contact' => '09170000000',
    'burial_place' => 'Sample Memorial Cemetery', 'burial_datetime' => '2026-10-23T09:00',
    'arrangement_type' => 'LGU', 'lgu_type' => 'LGU Opol Service',
    'requirements_checklist' => ['Death Cert', 'Valid ID'],
    'equipment_items' => [9 => ['selected' => '1', 'inventory_id' => 9, 'quantity' => 2]],
];
foreach (['create', 'update'] as $action) {
    [$row, $assignments, $error] = submitRegistry('travel', $action, $chapelOnly);
    check($error === '', "$action Chapel Only saves without a package: $error");
    check(($row['registration_type'] ?? '') === 'chapel_only', "$action Chapel Only persists registration type");
    check(array_key_exists('service_package_id', $row) && $row['service_package_id'] === null, "$action Chapel Only saves package as null");
    check(array_key_exists('requirements_checklist', $row) && $row['requirements_checklist'] === null, "$action Chapel Only saves no requirements");
    check(($row['arrangement_type'] ?? '') === 'Chapel Only' && ($row['lgu_type'] ?? 'x') === '', "$action Chapel Only clears arrangement details");
    check(($row['service_scope'] ?? '') === 'chapel' && ($row['chapel_id'] ?? null) === 3, "$action Chapel Only books the chapel");
    check(($row['wake_start'] ?? '') === '2026-10-20 08:00:00' && ($row['wake_end'] ?? '') === '2026-10-22 10:00:00', "$action Chapel Only persists wake dates");
    check(($row['chapel_days'] ?? null) === 3, "$action Chapel Only derives chapel days from the wake dates");
    check(($row['informant_name'] ?? '') === 'Ana Record' && ($row['burial_datetime'] ?? '') === '2026-10-23 09:00:00', "$action Chapel Only persists informant and interment");
    check(array_key_exists('date_of_birth', $row) && $row['date_of_birth'] === null, "$action Chapel Only allows an empty date of birth");
    check(($assignments[0]['manual'] ?? false) === true && ($assignments[0]['items'][9]['quantity'] ?? null) === 2, "$action Chapel Only saves manually selected equipment");
    check((float)($row['contract_price'] ?? 0) === 4700.0, "$action Chapel Only prices chapel days plus equipment");
}
[$row, , $error] = submitRegistry('travel', 'create', ['wake_end' => ''] + $chapelOnly);
check($error !== '' && !$row, 'Chapel Only requires Wake End');
[$row, , $error] = submitRegistry('travel', 'create', ['wake_end' => '2026-10-19T08:00'] + $chapelOnly);
check($error !== '' && !$row, 'Chapel Only requires Wake End after Wake Start');
[$row, , $error] = submitRegistry('travel', 'create', ['chapel_id' => ''] + $chapelOnly);
check($error !== '' && !$row, 'Chapel Only requires a chapel');
[$row, , $error] = submitRegistry('travel', 'create', ['informant_contact' => ''] + $chapelOnly);
check($error !== '' && !$row, 'Chapel Only requires informant contact');
[$row, , $error] = submitRegistry('travel', 'create', ['gender' => ''] + $chapelOnly);
check($error !== '' && !$row, 'Chapel Only requires sex');
RegistryTestConnection::$chapelConflict = true;
[$row, , $error] = submitRegistry('travel', 'create', $chapelOnly);
check($error !== '' && !$row, 'Chapel Only rejects a chapel already booked within the wake dates');
RegistryTestConnection::$chapelConflict = false;
[$row, , $error] = submitRegistry('chapel', 'create', ['service_package_id' => '']);
check($error !== '' && !$row, 'Full Service still requires a service package');
[$row, , $error] = submitRegistry('chapel', 'create', ['date_of_birth' => '']);
check($error !== '' && !$row, 'Full Service still requires a date of birth');

$store = new RegistryTestStore();
$reflection = new ReflectionClass(DeceasedRegistry::class);
$registry = $reflection->newInstanceWithoutConstructor();
$reflection->getProperty('db')->setValue($registry, $store);
$registry->create([]);
check(($store->rows[1]['registration_type'] ?? '') === 'full_service', 'Records default to Full Service');
check(($store->rows[1]['room_rate_type'] ?? '') === 'standard', 'Creating legacy registry data defaults room rate type');
$registry->update(1, []);
check(($store->rows[1]['room_rate_type'] ?? '') === 'standard', 'Updating legacy registry data defaults room rate type');
foreach (['chapel_only' => 'chapel', 'equipment_only' => 'home', 'chapel_equipment' => 'chapel'] as $old => $new) {
    $store->rows[1] = ['id' => 1, 'service_scope' => $old];
    check($registry->getById(1)['service_scope'] === $new, "Loading stored $old maps to $new");
}
$store->rows[1] = ['id' => 1];
check(!isset($registry->getById(1)['service_scope']), 'Unstored legacy scopes remain available for room-based inference');

echo "$checks checks; " . count($failures) . " failures\n";
foreach ($failures as $failure) echo "FAIL: $failure\n";
exit($failures ? 1 : 0);
