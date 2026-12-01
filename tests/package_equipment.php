<?php
// Run after sql/create_package_equipment_tables.php. All writes use connection-local temporary tables.
require_once __DIR__ . '/../config/database.php';
$pdo = Database::getInstance()->getConnection();
foreach (['service_packages', 'package_services', 'package_addons', 'inventory_items', 'package_equipment'] as $table) {
    $ddl = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    $ddl = str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', $ddl);
    $ddl = preg_replace('/^\s*CONSTRAINT .*\n/m', '', $ddl);
    $ddl = preg_replace('/,\n\)/', "\n)", $ddl);
    $pdo->exec($ddl);
}
$pdo->exec("INSERT INTO inventory_items (id,item_name,category,item_type,unit_price,quantity) VALUES (1,'Plastic Chairs','seating','equipment',20,100),(2,'Tables','furniture','equipment',50,100)");
class PackageTestUser { public function validateCSRFToken($token) { return true; } }
$user = new PackageTestUser();
$isAdmin = true; $isHeadManager = false;
$_SESSION = []; $_SERVER['REQUEST_METHOD'] = 'POST';
$source = file_get_contents(__DIR__ . '/../pages/service_packages.php');
$start = strpos($source, "if (\$_SERVER['REQUEST_METHOD'] === 'POST'");
$end = strpos($source, '// Fetch data', $start);
$handler = substr($source, $start, $end - $start);
$checks = 0;
function check($condition, $message) {
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException($message);
}
function submitPackage($overrides) {
    global $pdo, $user, $isAdmin, $isHeadManager, $handler;
    $error = $success = '';
    $_POST = array_replace([
        'action'=>'save_package','id'=>0,'name'=>'Test Package','code'=>'TEST', 'base_price'=>1000,
        'equipment_ids'=>[1], 'equipment_quantities'=>[1=>50], 'service_ids'=>[1],
        'addon_name'=>['Extra'], 'addon_price'=>[10],
    ], $overrides);
    eval($handler);
    return $error;
}
check(submitPackage([]) === '', 'Create failed');
$id = (int)$pdo->query("SELECT id FROM service_packages WHERE code='TEST'")->fetchColumn();
$row = $pdo->query("SELECT * FROM package_equipment WHERE package_id=$id")->fetch(PDO::FETCH_ASSOC);
check($row && (int)$row['quantity'] === 50 && (float)$row['price'] === 20.0, 'Create must store quantity and price snapshot');
$pdo->exec('UPDATE inventory_items SET unit_price=25 WHERE id=1');
check((float)$pdo->query("SELECT price FROM package_equipment WHERE package_id=$id")->fetchColumn() === 20.0, 'Catalog changes must not overwrite snapshots');
check(submitPackage(['action'=>'duplicate','id'=>$id]) === '', 'Duplicate failed');
$duplicateId = (int)$pdo->query("SELECT MAX(id) FROM service_packages")->fetchColumn();
foreach (['package_services','package_addons','package_equipment'] as $table) {
    check((int)$pdo->query("SELECT COUNT(*) FROM $table WHERE package_id=$duplicateId")->fetchColumn() === 1, "Duplicate must retain $table");
}
check((float)$pdo->query("SELECT price FROM package_equipment WHERE package_id=$duplicateId")->fetchColumn() === 20.0, 'Duplicate retains source snapshot');
check(submitPackage(['id'=>$id]) === '', 'Update failed');
check((float)$pdo->query("SELECT price FROM package_equipment WHERE package_id=$id")->fetchColumn() === 25.0, 'Update snapshots current catalog price');
check(submitPackage(['id'=>$id,'equipment_ids'=>[1,1],'equipment_prices'=>[1=>0]]) === '', 'Duplicate equipment IDs are normalized');
check((int)$pdo->query("SELECT COUNT(*) FROM package_equipment WHERE package_id=$id")->fetchColumn() === 1, 'Equipment is included only once');
check((float)$pdo->query("SELECT price FROM package_equipment WHERE package_id=$id")->fetchColumn() === 25.0, 'Browser-supplied price cannot replace catalog price');
foreach ([0, -1, '1.5', 'abc', 2147483648] as $quantity) {
    check(submitPackage(['id'=>$id,'equipment_quantities'=>[1=>$quantity]]) !== '', 'Invalid quantity must be rejected');
    check((int)$pdo->query("SELECT quantity FROM package_equipment WHERE package_id=$id")->fetchColumn() === 50, 'Failed update must preserve previous contents');
}
check(submitPackage(['id'=>$id,'equipment_ids'=>[999]]) !== '', 'Unknown equipment must be rejected');
check(submitPackage(['id'=>$id,'equipment_quantities'=>[1=>101]]) !== '', 'Equipment quantity above available inventory must be rejected');
$pdo->exec('UPDATE inventory_items SET quantity=100 WHERE id=1');
$_GET['edit'] = $id;
$fetchStart = strpos($source, '$servicesCatalog =');
$fetchEnd = strpos($source, "$" . "currentPage = 'service_packages'", $fetchStart);
eval(substr($source, $fetchStart, $fetchEnd - $fetchStart));
check(count($editEquipment) === 1 && (int)$editEquipment[0]['quantity'] === 50, 'Customize restores selected equipment quantities');
check(in_array(1, array_column($equipmentCatalog, 'id')), 'Customize loads in-stock equipment from inventory');
$pdo->exec('UPDATE inventory_items SET quantity=0 WHERE id=1');
check(submitPackage(['id'=>$id]) !== '', 'Selected equipment cannot be saved when inventory stock is depleted');
check(submitPackage(['code'=>'OUT-OF-STOCK']) !== '', 'New packages cannot add out-of-stock equipment');
// Execute the real read/prefill path as well as the POST path.
eval(substr($source, $fetchStart, $fetchEnd - $fetchStart));
check(!in_array(1, array_column($equipmentCatalog, 'id')), 'Customize excludes out-of-stock equipment from the inventory catalog');
check(submitPackage(['id'=>$id,'equipment_ids'=>[]]) === '', 'Removing all equipment failed');
check((int)$pdo->query("SELECT COUNT(*) FROM package_equipment WHERE package_id=$id")->fetchColumn() === 0, 'Update removes deselected equipment');
$constraints = $pdo->query("SELECT REFERENCED_TABLE_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'package_equipment'")->fetchAll(PDO::FETCH_KEY_PAIR);
check(($constraints['service_packages'] ?? '') === 'CASCADE', 'Package foreign key cascades deletes');
echo "PASS: $checks package equipment database checks; temporary tables only.\n";
