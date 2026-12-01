CREATE TABLE IF NOT EXISTS equipment_condition_recoveries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    inspection_id INT NOT NULL,
    recovered_quantity INT UNSIGNED NOT NULL,
    recovery_condition ENUM('good','damaged','not_working') NOT NULL,
    remarks TEXT NULL,
    resolved_by INT NULL,
    resolved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY equipment_condition_recovery_inspection (inspection_id),
    KEY equipment_condition_recovery_staff (resolved_by),
    KEY equipment_condition_recovery_time (resolved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
