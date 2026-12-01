<?php
/** Safe to call repeatedly; package equipment is linked to inventory items. */
function ensurePackageEquipmentTables(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS package_equipment (
        id INT AUTO_INCREMENT PRIMARY KEY,
        package_id INT NOT NULL,
        inventory_id INT NOT NULL,
        quantity INT UNSIGNED NOT NULL DEFAULT 1,
        price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY package_equipment_item (package_id, inventory_id),
        CONSTRAINT fk_package_equipment_package FOREIGN KEY (package_id) REFERENCES service_packages(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $legacyColumn = $pdo->query("SHOW COLUMNS FROM package_equipment LIKE 'equipment_id'")->fetch(PDO::FETCH_ASSOC);
    $inventoryColumn = $pdo->query("SHOW COLUMNS FROM package_equipment LIKE 'inventory_id'")->fetch(PDO::FETCH_ASSOC);
    if ($legacyColumn && !$inventoryColumn) {
        $constraints = $pdo->query("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'package_equipment'
              AND COLUMN_NAME = 'equipment_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL
        ")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($constraints as $constraint) {
            $quotedConstraint = '`' . str_replace('`', '``', $constraint) . '`';
            $pdo->exec("ALTER TABLE package_equipment DROP FOREIGN KEY $quotedConstraint");
        }
        $pdo->exec('ALTER TABLE package_equipment CHANGE COLUMN equipment_id inventory_id INT NOT NULL');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../config/database.php';
    ensurePackageEquipmentTables(Database::getInstance()->getConnection());
    echo "Package equipment table is ready.\n";
}
