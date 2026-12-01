CREATE TABLE IF NOT EXISTS equipment_return_pickup_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    deceased_registry_id INT NOT NULL,
    driver_id INT NOT NULL,
    helper_id INT NOT NULL,
    return_due_at DATETIME NULL,
    assigned_by INT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY equipment_return_pickup_assignment_registry (deceased_registry_id),
    KEY equipment_return_pickup_assignment_driver (driver_id),
    KEY equipment_return_pickup_assignment_helper (helper_id),
    KEY equipment_return_pickup_assignment_staff (assigned_by),
    KEY equipment_return_pickup_assignment_due (return_due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
