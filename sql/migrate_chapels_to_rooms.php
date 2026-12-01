<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/chapel_room_schema.php';

try {
    $db = Database::getInstance()->getConnection();

    $dailyRateColumn = $db->query("SHOW COLUMNS FROM chapels LIKE 'daily_rate'")->fetch(PDO::FETCH_ASSOC);
    if (!$dailyRateColumn) {
        $db->exec('ALTER TABLE chapels ADD COLUMN daily_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00');
    }

    $registryRoomColumns = [
        'room_id' => 'INT NULL',
        'room_days' => 'INT UNSIGNED NULL',
        'room_rate' => 'DECIMAL(10,2) NULL',
        'room_subtotal' => 'DECIMAL(12,2) NULL',
    ];
    foreach ($registryRoomColumns as $column => $definition) {
        $columnExists = $db->query("SHOW COLUMNS FROM deceased_registry LIKE '{$column}'")->fetch(PDO::FETCH_ASSOC);
        if (!$columnExists) {
            $db->exec("ALTER TABLE deceased_registry ADD COLUMN `{$column}` {$definition}");
        }
    }

    $packageRoomDaysColumn = $db->query("SHOW COLUMNS FROM service_packages LIKE 'default_room_days'")->fetch(PDO::FETCH_ASSOC);
    if (!$packageRoomDaysColumn) {
        $db->exec('ALTER TABLE service_packages ADD COLUMN default_room_days INT UNSIGNED NULL AFTER default_chapel_id');
    }

    ensureChapelRoomSchema($db);
    echo "Chapel room catalog and pricing are ready. Existing rooms were reused by name; missing default rooms were added.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Room migration failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}