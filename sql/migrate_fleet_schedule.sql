-- Fleet Schedule (pick-up & burial trip scheduling) for FIS_main.
-- Safe to run more than once: every statement is CREATE TABLE IF NOT EXISTS / INSERT IGNORE.
-- The application also creates these tables on first use (includes/fleet_schema.php).
-- Needs the existing staff, reservations, deceased_registry, pickup_contracts tables (and app_settings
-- from the pick-up contract module for the settings copy below). Back up your database before importing.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS vehicles (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    plate_number VARCHAR(20) NOT NULL,
    vehicle_name VARCHAR(100) NOT NULL,
    type ENUM('hearse','pickup_van','service_vehicle','family_car') NOT NULL DEFAULT 'pickup_van',
    brand VARCHAR(60) NULL,
    model VARCHAR(60) NULL,
    year SMALLINT NULL,
    color VARCHAR(40) NULL,
    seating_capacity TINYINT UNSIGNED NULL,
    status ENUM('available','in_use','maintenance','out_of_service') NOT NULL DEFAULT 'available',
    current_odometer INT UNSIGNED NOT NULL DEFAULT 0,
    fuel_type VARCHAR(20) NULL,
    or_cr_number VARCHAR(60) NULL,
    registration_expiry DATE NULL,
    insurance_expiry DATE NULL,
    photo_path VARCHAR(255) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vehicle_plate (plate_number),
    KEY idx_vehicle_status (status, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fleet_trips (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    trip_code VARCHAR(20) NOT NULL,
    trip_type ENUM('pickup','burial','transfer','cremation','other') NOT NULL,
    reservation_id INT NULL,
    deceased_id INT NULL,
    pickup_contract_id INT NULL,
    vehicle_id INT NULL,
    driver_id INT NULL,
    chapel_id INT NULL,
    origin VARCHAR(255) NULL,
    destination VARCHAR(255) NULL,
    cemetery_name VARCHAR(150) NULL,
    scheduled_start DATETIME NOT NULL,
    scheduled_end DATETIME NOT NULL,
    actual_departure DATETIME NULL,
    actual_arrival DATETIME NULL,
    actual_return DATETIME NULL,
    odometer_start INT UNSIGNED NULL,
    odometer_end INT UNSIGNED NULL,
    status ENUM('scheduled','dispatched','en_route','arrived','completed','cancelled') NOT NULL DEFAULT 'scheduled',
    cancel_reason TEXT NULL,
    notes TEXT NULL,
    source_datetime DATETIME NULL COMMENT 'pickup_datetime / interment time the trip was planned from',
    needs_reschedule TINYINT(1) NOT NULL DEFAULT 0,
    reschedule_reason VARCHAR(255) NULL,
    hearse_included TINYINT(1) NULL COMMENT '1 = package includes hearse, 0 = hearse fee billed, NULL = not a burial',
    hearse_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    reminder_sent_at DATETIME NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fleet_trip_code (trip_code),
    KEY idx_fleet_trip_vehicle_start (vehicle_id, scheduled_start),
    KEY idx_fleet_trip_driver_start (driver_id, scheduled_start),
    KEY idx_fleet_trip_status (status),
    KEY idx_fleet_trip_reservation (reservation_id),
    KEY idx_fleet_trip_deceased (deceased_id),
    KEY idx_fleet_trip_contract (pickup_contract_id),
    CONSTRAINT fk_fleet_trip_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL,
    CONSTRAINT fk_fleet_trip_driver FOREIGN KEY (driver_id) REFERENCES staff(id) ON DELETE SET NULL,
    CONSTRAINT fk_fleet_trip_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
    CONSTRAINT fk_fleet_trip_deceased FOREIGN KEY (deceased_id) REFERENCES deceased_registry(id) ON DELETE SET NULL,
    CONSTRAINT fk_fleet_trip_contract FOREIGN KEY (pickup_contract_id) REFERENCES pickup_contracts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fleet_trip_crew (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    staff_id INT NOT NULL,
    crew_role ENUM('driver','helper','embalmer','pallbearer') NOT NULL DEFAULT 'helper',
    UNIQUE KEY uq_fleet_crew (trip_id, staff_id),
    KEY idx_fleet_crew_staff (staff_id),
    CONSTRAINT fk_fleet_crew_trip FOREIGN KEY (trip_id) REFERENCES fleet_trips(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fleet_trip_stops (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    stop_order TINYINT UNSIGNED NOT NULL,
    stop_type ENUM('chapel','church','cemetery','residence','hospital','crematory') NOT NULL,
    location VARCHAR(255) NOT NULL,
    planned_time DATETIME NULL,
    actual_time DATETIME NULL,
    KEY idx_fleet_stop_trip (trip_id, stop_order),
    CONSTRAINT fk_fleet_stop_trip FOREIGN KEY (trip_id) REFERENCES fleet_trips(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_maintenance (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    maintenance_type ENUM('change_oil','tire','repair','inspection','cleaning','registration') NOT NULL,
    description TEXT NULL,
    service_date DATE NOT NULL,
    next_due_date DATE NULL,
    next_due_odometer INT UNSIGNED NULL,
    cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    shop_name VARCHAR(120) NULL,
    status ENUM('scheduled','in_progress','completed','cancelled') NOT NULL DEFAULT 'completed',
    receipt_path VARCHAR(255) NULL,
    recorded_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_vmaint_vehicle (vehicle_id, service_date),
    KEY idx_vmaint_due (next_due_date),
    CONSTRAINT fk_vmaint_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_fuel_logs (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    trip_id INT NULL,
    date DATE NOT NULL,
    liters DECIMAL(8,2) NOT NULL,
    cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    odometer INT UNSIGNED NULL,
    station VARCHAR(120) NULL,
    receipt_path VARCHAR(255) NULL,
    recorded_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_vfuel_vehicle (vehicle_id, date),
    KEY idx_vfuel_trip (trip_id),
    CONSTRAINT fk_vfuel_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
    CONSTRAINT fk_vfuel_trip FOREIGN KEY (trip_id) REFERENCES fleet_trips(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicle_inspections (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    vehicle_id INT NOT NULL,
    inspection_type ENUM('pre_trip','post_trip') NOT NULL DEFAULT 'pre_trip',
    fuel_level ENUM('empty','quarter','half','three_quarter','full') NOT NULL,
    is_clean TINYINT(1) NOT NULL DEFAULT 0,
    stretcher_present TINYINT(1) NOT NULL DEFAULT 0,
    body_bag_supply TINYINT UNSIGNED NOT NULL DEFAULT 0,
    lights_ok TINYINT(1) NOT NULL DEFAULT 0,
    tires_ok TINYINT(1) NOT NULL DEFAULT 0,
    damage_notes TEXT NULL,
    inspected_by INT NULL,
    inspected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_vinsp_trip (trip_id, inspection_type),
    CONSTRAINT fk_vinsp_trip FOREIGN KEY (trip_id) REFERENCES fleet_trips(id) ON DELETE CASCADE,
    CONSTRAINT fk_vinsp_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS fleet_settings (
    setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value VARCHAR(255) NULL,
    updated_by INT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Keep values an earlier install stored in app_settings (owned by the pick-up contract module).
CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value TEXT NULL,
    updated_by INT DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO fleet_settings (setting_key, setting_value)
SELECT setting_key, setting_value FROM app_settings WHERE setting_key LIKE 'fleet\_%';

-- Defaults: pick-up 2 h, burial 4 h, transfer 1.5 h, 30-min buffer, 05:00–22:00, night lane on.
INSERT IGNORE INTO fleet_settings (setting_key, setting_value) VALUES
    ('fleet_duration_pickup', '120'),
    ('fleet_duration_burial', '240'),
    ('fleet_duration_transfer', '90'),
    ('fleet_duration_cremation', '180'),
    ('fleet_duration_other', '90'),
    ('fleet_buffer_minutes', '30'),
    ('fleet_day_start', '05:00'),
    ('fleet_day_end', '22:00'),
    ('fleet_night_lane', '1'),
    ('fleet_hearse_fee', '3500.00'),
    ('fleet_auto_pickup_trip', '1');
-- Seed fleet: 2 hearses, 2 pick-up vans, 1 service vehicle (skipped if the plates already exist).
INSERT IGNORE INTO vehicles
    (plate_number, vehicle_name, type, brand, model, year, color, seating_capacity, status,
     current_odometer, fuel_type, registration_expiry, insurance_expiry, notes)
VALUES
    ('SGF 1001', 'Hearse 1 (Main)',   'hearse',          'Toyota',     'Hiace Commuter', 2021, 'Black', 3,  48250, 'Diesel', '2027-03-31', '2027-03-31', 'Primary hearse for burial processions.'),
    ('SGF 1002', 'Hearse 2',          'hearse',          'Nissan',     'Urvan NV350',    2019, 'White', 3,  91310, 'Diesel', '2026-12-15', '2026-12-15', 'Back-up hearse.'),
    ('SGF 2001', 'Pick-up Van 1',     'pickup_van',      'Toyota',     'Hiace',          2020, 'Gray',  4,  65400, 'Diesel', '2027-06-30', '2027-06-30', 'Retrieval van with stretcher.'),
    ('SGF 2002', 'Pick-up Van 2',     'pickup_van',      'Hyundai',    'Starex',         2018, 'White', 4, 120780, 'Diesel', '2027-01-31', '2027-01-31', 'Retrieval van with stretcher.'),
    ('SGF 3001', 'Service Vehicle 1', 'service_vehicle', 'Mitsubishi', 'L300',           2017, 'White', 3, 143900, 'Diesel', '2027-09-30', '2027-09-30', 'Equipment and flower delivery.');
