<?php

function chapelRoomDefaultCatalog() {
    return [
        'Room A' => ['description' => 'Room A chapel accommodation', 'discounted_rate' => 1500, 'regular_rate' => 8000, 'senior_rate' => 5715],
        'Room B' => ['description' => 'Room B chapel accommodation', 'discounted_rate' => 1000, 'regular_rate' => 6000, 'senior_rate' => 4286],
        'Room C' => ['description' => 'Room C chapel accommodation', 'discounted_rate' => 1000, 'regular_rate' => 6000, 'senior_rate' => 4286],
        'Extension Left' => ['description' => 'Left extension viewing area', 'discounted_rate' => 2000, 'regular_rate' => 10000, 'senior_rate' => 7143],
        'Extension Right' => ['description' => 'Right extension viewing area', 'discounted_rate' => 2000, 'regular_rate' => 10000, 'senior_rate' => 7143],
        'Common Viewing Area' => ['description' => 'Common viewing area', 'discounted_rate' => 500, 'regular_rate' => 1500, 'senior_rate' => 1071],
    ];
}

function ensureChapelRoomSchema(PDO $pdo) {
    $roomColumns = [
        'room_code' => 'VARCHAR(30) NULL',
        'room_description' => 'TEXT NULL',
        'discounted_rate' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
        'regular_rate' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
        'senior_rate' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
        'discount_enabled' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'discount_type' => "VARCHAR(20) NOT NULL DEFAULT 'fixed'",
        'discount_value' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
        'discount_duration_days' => 'INT UNSIGNED NOT NULL DEFAULT 4',
        'senior_rate_mode' => "VARCHAR(20) NOT NULL DEFAULT 'manual'",
        'room_status' => "VARCHAR(20) NOT NULL DEFAULT 'Active'",
        'daily_rate' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
    ];
    $pricingSchemaWasMissing = false;
    $discountValueColumnWasMissing = false;
    foreach ($roomColumns as $column => $definition) {
        $exists = $pdo->query("SHOW COLUMNS FROM chapels LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC);
        if (!$exists) {
            $pdo->exec("ALTER TABLE chapels ADD COLUMN `{$column}` {$definition}");
            if (in_array($column, ['discounted_rate', 'regular_rate', 'senior_rate'], true)) {
                $pricingSchemaWasMissing = true;
            }
            if ($column === 'discount_value') {
                $discountValueColumnWasMissing = true;
            }
        }
    }

    $registryRateTypeColumn = $pdo->query("SHOW COLUMNS FROM deceased_registry LIKE 'room_rate_type'")->fetch(PDO::FETCH_ASSOC);
    if (!$registryRateTypeColumn) {
        $pdo->exec("ALTER TABLE deceased_registry ADD COLUMN room_rate_type VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER chapel_rate");
    }

    $rooms = $pdo->query('SELECT id, name, room_code, daily_rate, discounted_rate, regular_rate, senior_rate, room_status FROM chapels ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $updateRoom = $pdo->prepare('UPDATE chapels SET name = ?, room_code = ?, discounted_rate = ?, regular_rate = ?, senior_rate = ?, daily_rate = ?, room_status = ? WHERE id = ?');
    $defaults = chapelRoomDefaultCatalog();
    foreach ($rooms as $room) {
        $id = (int)$room['id'];
        $name = trim((string)($room['name'] ?? ''));
        if ($name === '') {
            $name = 'Room ' . $id;
        }
        $code = trim((string)($room['room_code'] ?? ''));
        if ($code === '') {
            $code = 'CHP-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
        }
        $roomStatus = strtolower((string)($room['room_status'] ?? 'active')) === 'inactive' ? 'Inactive' : 'Active';

        $legacyRate = max(0, (float)($room['daily_rate'] ?? 0));
        if ($pricingSchemaWasMissing) {
            $rates = $defaults[$name] ?? [
                'discounted_rate' => $legacyRate,
                'regular_rate' => $legacyRate,
                'senior_rate' => $legacyRate,
            ];
        } else {
            $regularRate = (float)($room['regular_rate'] ?? 0);
            if ($regularRate <= 0 && $legacyRate > 0) {
                $regularRate = $legacyRate;
            }
            $rates = [
                'discounted_rate' => max(0, (float)($room['discounted_rate'] ?? 0)),
                'regular_rate' => $regularRate,
                'senior_rate' => max(0, (float)($room['senior_rate'] ?? 0)),
            ];
        }
        $updateRoom->execute([
            $name,
            $code,
            $rates['discounted_rate'],
            $rates['regular_rate'],
            $rates['senior_rate'],
            $rates['regular_rate'],
            $roomStatus,
            $id,
        ]);
    }

    if ($discountValueColumnWasMissing) {
        $pdo->exec('UPDATE chapels SET discount_value = GREATEST(regular_rate - discounted_rate, 0), discount_enabled = IF(discounted_rate < regular_rate, 1, 0)');
    }

    $insertRoom = $pdo->prepare("
        INSERT INTO chapels
            (name, room_code, room_description, capacity, items_allocated, status, discounted_rate, regular_rate,
             senior_rate, daily_rate, discount_enabled, discount_type, discount_value, discount_duration_days,
             senior_rate_mode, room_status)
        VALUES (?, ?, ?, NULL, 0, 'available', ?, ?, ?, ?, ?, 'fixed', ?, 4, 'manual', 'Active')
    ");
    foreach ($defaults as $name => $rates) {
        $check = $pdo->prepare('SELECT id FROM chapels WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1');
        $check->execute([$name]);
        if ($check->fetchColumn()) continue;
        $id = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM chapels')->fetchColumn();
        $insertRoom->execute([
            $name,
            'CHP-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT),
            $rates['description'],
            $rates['discounted_rate'],
            $rates['regular_rate'],
            $rates['senior_rate'],
            $rates['regular_rate'],
            (float)$rates['discounted_rate'] < (float)$rates['regular_rate'] ? 1 : 0,
            max(0, (float)$rates['regular_rate'] - (float)$rates['discounted_rate']),
        ]);
    }

    $duplicateNames = $pdo->query("
        SELECT LOWER(TRIM(name)) AS normalized_name, COUNT(*) AS duplicates
        FROM chapels
        WHERE name IS NOT NULL AND TRIM(name) <> ''
        GROUP BY LOWER(TRIM(name))
        HAVING COUNT(*) > 1
    ")->fetch(PDO::FETCH_ASSOC);
    if ($duplicateNames) {
        throw new RuntimeException('Duplicate chapel room names exist; resolve them before managing rooms.');
    }
    $duplicateCodes = $pdo->query("
        SELECT LOWER(TRIM(room_code)) AS normalized_code, COUNT(*) AS duplicates
        FROM chapels
        WHERE room_code IS NOT NULL AND TRIM(room_code) <> ''
        GROUP BY LOWER(TRIM(room_code))
        HAVING COUNT(*) > 1
    ")->fetch(PDO::FETCH_ASSOC);
    if ($duplicateCodes) {
        throw new RuntimeException('Duplicate chapel room codes exist; resolve them before managing rooms.');
    }

    $indexes = $pdo->query('SHOW INDEX FROM chapels')->fetchAll(PDO::FETCH_ASSOC);
    $indexNames = array_column($indexes, 'Key_name');
    if (!in_array('uq_chapels_room_code', $indexNames, true)) {
        $pdo->exec('ALTER TABLE chapels ADD UNIQUE KEY uq_chapels_room_code (room_code)');
    }
    if (!in_array('uq_chapels_room_name', $indexNames, true)) {
        $pdo->exec('ALTER TABLE chapels ADD UNIQUE KEY uq_chapels_room_name (name)');
    }
    // chapels.room_type (chapel / holding) is read wherever rooms are listed.
    require_once __DIR__ . '/holding_schema.php';
    ensureHoldingSchema($pdo);
}
