<?php
/**
 * Holding room + conditional wake-end lock schema (see README_HOLDING_ROOM.md).
 *
 *   chapels.room_type              'chapel' (bookable) or 'holding' (temporary wait room, never booked directly)
 *   schedules.end_finalized(_at)   the wake end is locked because a family is waiting for this room
 *   holding_assignments            one family waiting in a holding room for a chapel
 *
 * Self-migrating and idempotent; same steps as sql/migrate_holding_room.sql. DDL commits an open
 * transaction, so call it before beginTransaction() (it is a no-op once applied).
 */
function ensureHoldingSchema(PDO $pdo) {
    static $ready = false;
    if ($ready) return;
    $addColumns = static function ($table, array $columns) use ($pdo) {
        foreach ($columns as $column => $definition) {
            if (!$pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
        }
    };

    $addColumns('chapels', ['room_type' => "ENUM('chapel','holding') NOT NULL DEFAULT 'chapel'"]);
    $addColumns('schedules', [
        'end_finalized' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'end_finalized_at' => 'DATETIME NULL',
    ]);
    if ($pdo->query("SHOW TABLES LIKE 'chapel_schedule_extensions'")->fetchColumn()) {
        // Admin emergency extensions past the lock are flagged in the extension history.
        $addColumns('chapel_schedule_extensions', ['is_override' => 'TINYINT(1) NOT NULL DEFAULT 0']);
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS holding_assignments (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            registry_id INT NOT NULL,
            reservation_id INT NULL,
            holding_room_id INT NOT NULL,
            preferred_chapel_id INT NULL,
            target_chapel_id INT NULL,
            reason ENUM('all_full','preferred_occupied') NOT NULL,
            blocking_schedule_id INT NULL,
            hold_start DATETIME NOT NULL,
            expected_transfer_at DATETIME NULL,
            duration_minutes INT NOT NULL,
            status ENUM('holding','confirmed','transferred','cancelled') NOT NULL DEFAULT 'holding',
            target_schedule_id INT NULL,
            transferred_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            cancel_reason VARCHAR(255) NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_holding_status (status),
            KEY idx_holding_preferred (preferred_chapel_id, status),
            KEY idx_holding_blocking (blocking_schedule_id, status),
            KEY idx_holding_registry (registry_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Holding-room charges post to billing as their own source/type.
    $widenEnum = static function ($column, $value, $definition) use ($pdo) {
        $col = $pdo->query("SHOW COLUMNS FROM billing_transaction_items LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC);
        if ($col && stripos((string)$col['Type'], "'{$value}'") === false) {
            $pdo->exec("ALTER TABLE billing_transaction_items MODIFY `{$column}` {$definition}");
        }
    };
    if ($pdo->query("SHOW TABLES LIKE 'billing_transaction_items'")->fetchColumn()) {
        $widenEnum('source', 'holding', "ENUM('pickup','registry','schedule','manual','holding') NULL");
        $widenEnum('item_type', 'holding_room', "ENUM('retrieval_fee','service_package','chapel_days','chapel_excess','chapel_extension','equipment','custom_item','discount','adjustment','holding_room') NULL");
    }
    $ready = true;
}

/** A family is waiting in this holding room (it must not stop being a holding room). */
function holdingRoomInUse(PDO $pdo, $roomId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM holding_assignments WHERE holding_room_id = ? AND status IN ('holding', 'confirmed')");
    $stmt->execute([(int)$roomId]);
    return (int)$stmt->fetchColumn() > 0;
}

/** This chapel has a current or future booking (it must not become a holding room). */
function chapelRoomHasBookings(PDO $pdo, $roomId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE chapel_id = ? AND status IN ('pending', 'confirmed')
                           AND COALESCE(scheduled_end, DATE_ADD(date, INTERVAL 1 DAY)) > NOW()");
    $stmt->execute([(int)$roomId]);
    return (int)$stmt->fetchColumn() > 0;
}
