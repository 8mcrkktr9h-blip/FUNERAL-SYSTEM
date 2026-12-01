CREATE TABLE IF NOT EXISTS equipment_return_inspections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    movement_id INT NOT NULL,
    returned_quantity INT UNSIGNED NOT NULL,
    condition_status ENUM('good','damaged','not_working','missing') NOT NULL,
    remarks TEXT NULL,
    inspected_by INT NULL,
    inspected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    batch_token CHAR(32) NULL,
    UNIQUE KEY equipment_return_inspection_batch (movement_id, batch_token, condition_status),
    KEY equipment_return_inspection_staff (inspected_by),
    KEY equipment_return_inspection_time (inspected_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
