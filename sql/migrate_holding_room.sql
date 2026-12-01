-- Holding room + conditional wake-end lock (README_HOLDING_ROOM.md).
-- Safe and additive: no existing rows are changed or removed. Back up the database first.
-- The same steps also run automatically on first page load (includes/holding_schema.php).

ALTER TABLE chapels
    ADD COLUMN IF NOT EXISTS room_type ENUM('chapel','holding') NOT NULL DEFAULT 'chapel';

ALTER TABLE schedules
    ADD COLUMN IF NOT EXISTS end_finalized TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS end_finalized_at DATETIME NULL;

ALTER TABLE chapel_schedule_extensions
    ADD COLUMN IF NOT EXISTS is_override TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS holding_assignments (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    registry_id INT NOT NULL,
    reservation_id INT NULL,
    holding_room_id INT NOT NULL,                 -- chapels.id with room_type = 'holding'
    preferred_chapel_id INT NULL,                 -- NULL = any chapel (all chapels were full)
    target_chapel_id INT NULL,                    -- the chapel the family will move to
    reason ENUM('all_full','preferred_occupied') NOT NULL,
    blocking_schedule_id INT NULL,                -- schedules row occupying the target chapel
    hold_start DATETIME NOT NULL,
    expected_transfer_at DATETIME NULL,           -- blocking scheduled_end + cleaning buffer
    duration_minutes INT NOT NULL,                -- length of the family's own wake
    status ENUM('holding','confirmed','transferred','cancelled') NOT NULL DEFAULT 'holding',
    target_schedule_id INT NULL,                  -- schedules row created when confirmed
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE billing_transaction_items
    MODIFY source ENUM('pickup','registry','schedule','manual','holding') NULL,
    MODIFY item_type ENUM('retrieval_fee','service_package','chapel_days','chapel_excess','chapel_extension',
                          'equipment','custom_item','discount','adjustment','holding_room') NULL;
