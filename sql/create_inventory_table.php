<?php
require_once __DIR__ . '/../config/database.php';

$db = Database::getInstance()->getConnection();

$tables = [
    "CREATE TABLE IF NOT EXISTS `inventory_items` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `item_name` varchar(255) NOT NULL,
        `sku` varchar(50) DEFAULT '',
        `category` varchar(100) NOT NULL,
        `item_type` enum('consumable','equipment','casket','other') NOT NULL DEFAULT 'consumable',
        `quantity` int(11) DEFAULT 0,
        `minimum_stock` int(11) DEFAULT 0,
        `unit_price` decimal(10,2) DEFAULT 0.00,
        `supplier` varchar(255) DEFAULT '',
        `last_restocked` date DEFAULT NULL,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `category` (`category`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

    "CREATE TABLE IF NOT EXISTS `inventory_log` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `inventory_id` int(11) NOT NULL,
        `action` varchar(30) NOT NULL DEFAULT 'adjustment',
        `quantity_change` int(11) NOT NULL,
        `staff_id` int(11) DEFAULT NULL,
        `notes` text,
        `reference_type` varchar(30) DEFAULT NULL,
        `reference_id` int(11) DEFAULT NULL,
        `balance_after` int(11) DEFAULT NULL,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `inventory_id` (`inventory_id`),
        KEY `staff_id` (`staff_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"
];

// Existing installations may have been created by the older inventory script.
// Add the fields used by Inventory.php without failing when a field already exists.
$migrations = [
    "ALTER TABLE `inventory_items` ADD COLUMN `item_type` enum('consumable','equipment','casket','other') NOT NULL DEFAULT 'consumable' AFTER `category`",
    "ALTER TABLE `inventory_items` ADD COLUMN `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
    "ALTER TABLE `inventory_log` MODIFY COLUMN `action` varchar(30) NOT NULL DEFAULT 'adjustment'",
    "ALTER TABLE `inventory_log` ADD COLUMN `reference_type` varchar(30) DEFAULT NULL AFTER `notes`",
    "ALTER TABLE `inventory_log` ADD COLUMN `reference_id` int(11) DEFAULT NULL AFTER `reference_type`",
    "ALTER TABLE `inventory_log` ADD COLUMN `balance_after` int(11) DEFAULT NULL AFTER `reference_id`"
];

foreach ($tables as $sql) {
    try {
        $db->exec($sql);
        echo "✅ " . trim(explode("\n", $sql)[0]) . "\n";
    } catch (Exception $e) {
        echo "❌ " . $e->getMessage() . "\n";
    }
}

foreach ($migrations as $sql) {
    try {
        $db->exec($sql);
        echo "✅ Inventory schema updated\n";
    } catch (PDOException $e) {
        // MySQL reports duplicate columns when this script is run again.
        if (strpos(strtolower($e->getMessage()), 'duplicate') === false) {
            echo "❌ " . $e->getMessage() . "\n";
        }
    }
}

echo "\nInventory tables created/verified ✅\nRun `php sql/run_missing_tables.php` for all missing tables.\n";
?>
