<?php
/**
 * Fleet Management schema (pick-up & burial vehicles).
 *
 *   vehicles             → the fleet (hearses, pick-up vans, service vehicles, family cars)
 *   fleet_trips          → one trip per run; linked to reservations / deceased_registry / pickup_contracts
 *   fleet_trip_crew      → helpers, embalmer, pallbearers riding along (the driver lives on the trip row)
 *   fleet_trip_stops     → multi-stop burial routes (chapel → church → cemetery)
 *   vehicle_maintenance  → service history + next due date / odometer
 *   vehicle_fuel_logs    → fuel purchases
 *   vehicle_inspections  → pre-trip / post-trip checklist
 *
 * Settings (durations, buffer, working hours, night lane, hearse fee) live in fleet_settings.
 * Same self-migrating pattern as pickup_contract_schema.php: every step is skipped once
 * applied, so after the first run this issues no DDL. Call it before beginTransaction().
 * sql/migrate_fleet_management.sql is the same schema for a manual install.
 */

require_once __DIR__ . '/pickup_contract_schema.php';

if (!defined('FLEET_TIMEZONE')) {
    define('FLEET_TIMEZONE', 'Asia/Manila');
}
// Asia/Manila and the app's Asia/Singapore are both UTC+8 with no DST, so this changes no existing times.
date_default_timezone_set(FLEET_TIMEZONE);

const FLEET_VEHICLE_TYPES   = ['hearse' => 'Hearse', 'pickup_van' => 'Pick-up van', 'service_vehicle' => 'Service vehicle', 'family_car' => 'Family car'];
const FLEET_VEHICLE_STATUS  = ['available' => 'Available', 'in_use' => 'In use', 'maintenance' => 'Maintenance', 'out_of_service' => 'Out of service'];
const FLEET_TRIP_TYPES      = ['pickup' => 'Pick-up', 'burial' => 'Burial', 'transfer' => 'Transfer', 'cremation' => 'Cremation', 'other' => 'Other'];
const FLEET_TRIP_STATUS     = ['scheduled' => 'Scheduled', 'dispatched' => 'Dispatched', 'en_route' => 'En route', 'arrived' => 'Arrived', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
const FLEET_CREW_ROLES      = ['driver' => 'Driver', 'helper' => 'Helper', 'embalmer' => 'Embalmer', 'pallbearer' => 'Pallbearer'];
const FLEET_STOP_TYPES      = ['chapel' => 'Chapel', 'church' => 'Church', 'cemetery' => 'Cemetery', 'residence' => 'Residence', 'hospital' => 'Hospital', 'crematory' => 'Crematory'];
const FLEET_MAINT_TYPES     = ['change_oil' => 'Change oil', 'tire' => 'Tire', 'repair' => 'Repair', 'inspection' => 'Inspection', 'cleaning' => 'Cleaning', 'registration' => 'Registration'];
const FLEET_MAINT_STATUS    = ['scheduled' => 'Scheduled', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
const FLEET_FUEL_LEVELS     = ['empty' => 'Empty', 'quarter' => '1/4', 'half' => '1/2', 'three_quarter' => '3/4', 'full' => 'Full'];

const FLEET_UPLOAD_MAX_BYTES = 5242880; // 5 MB
const FLEET_EXPIRY_WARN_DAYS = 30;

const FLEET_DEFAULT_SETTINGS = [
    'fleet_duration_pickup'    => '120',
    'fleet_duration_burial'    => '240',
    'fleet_duration_transfer'  => '90',
    'fleet_duration_cremation' => '180',
    'fleet_duration_other'     => '90',
    'fleet_buffer_minutes'     => '30',
    'fleet_day_start'          => '05:00',
    'fleet_day_end'            => '22:00',
    'fleet_hearse_fee'         => '3500.00',
    'fleet_auto_pickup_trip'   => '1',
    'fleet_night_lane'         => '1',
];

function ensureFleetSchema(PDO $pdo) {
    static $ready = false;
    if ($ready) return;

    // app_settings + billing schema come from the pick-up contract module.
    ensurePickupContractSchema($pdo);

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
            source_datetime DATETIME NULL,
            needs_reschedule TINYINT(1) NOT NULL DEFAULT 0,
            reschedule_reason VARCHAR(255) NULL,
            hearse_included TINYINT(1) NULL,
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
            KEY idx_fleet_trip_contract (pickup_contract_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fleet_trip_crew (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            trip_id INT NOT NULL,
            staff_id INT NOT NULL,
            crew_role ENUM('driver','helper','embalmer','pallbearer') NOT NULL DEFAULT 'helper',
            UNIQUE KEY uq_fleet_crew (trip_id, staff_id),
            KEY idx_fleet_crew_staff (staff_id),
            CONSTRAINT fk_fleet_crew_trip FOREIGN KEY (trip_id) REFERENCES fleet_trips(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // FKs to the older tables are added separately so a legacy MyISAM table (or orphan rows) does not
    // block the fleet tables themselves — same approach as pickup_contracts.
    $fks = [
        'fk_fleet_trip_vehicle'     => 'FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL',
        'fk_fleet_trip_driver'      => 'FOREIGN KEY (driver_id) REFERENCES staff(id) ON DELETE SET NULL',
        'fk_fleet_trip_reservation' => 'FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL',
        'fk_fleet_trip_deceased'    => 'FOREIGN KEY (deceased_id) REFERENCES deceased_registry(id) ON DELETE SET NULL',
        'fk_fleet_trip_contract'    => 'FOREIGN KEY (pickup_contract_id) REFERENCES pickup_contracts(id) ON DELETE SET NULL',
    ];
    $existingFks = $pdo->query("
        SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'fleet_trips' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
    ")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($fks as $name => $definition) {
        if (in_array($name, $existingFks, true)) continue;
        try {
            $pdo->exec("ALTER TABLE fleet_trips ADD CONSTRAINT {$name} {$definition}");
        } catch (Throwable $e) {
            error_log("fleet_trips FK {$name} skipped: " . $e->getMessage());
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fleet_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value VARCHAR(255) NULL,
            updated_by INT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    // Carry over values an earlier install kept in app_settings, then fill in any missing defaults.
    $keys = array_keys(FLEET_DEFAULT_SETTINGS);
    $pdo->prepare('INSERT IGNORE INTO fleet_settings (setting_key, setting_value)
                   SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('
                   . implode(',', array_fill(0, count($keys), '?')) . ')')->execute($keys);
    $seed = $pdo->prepare("INSERT IGNORE INTO fleet_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach (FLEET_DEFAULT_SETTINGS as $key => $value) {
        $seed->execute([$key, $value]);
    }

    // Starter fleet: only when the table is empty, so deleting a vehicle never brings it back.
    if ((int)$pdo->query("SELECT COUNT(*) FROM vehicles")->fetchColumn() === 0) {
        seedFleetVehicles($pdo);
    }

    $ready = true;
}

function seedFleetVehicles(PDO $pdo) {
    $stmt = $pdo->prepare("
        INSERT IGNORE INTO vehicles
            (plate_number, vehicle_name, type, brand, model, year, color, seating_capacity, status,
             current_odometer, fuel_type, registration_expiry, insurance_expiry, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'available', ?, ?, ?, ?, ?)
    ");
    $year = (int)date('Y');
    $rows = [
        ['SGF 1001', 'Hearse 1 (Main)',   'hearse',          'Toyota',     'Hiace Commuter', 2021, 'Black', 3,  48250, 'Diesel', ($year + 1) . '-03-31', ($year + 1) . '-03-31', 'Primary hearse for burial processions.'],
        ['SGF 1002', 'Hearse 2',          'hearse',          'Nissan',     'Urvan NV350',    2019, 'White', 3,  91310, 'Diesel', $year . '-12-15',       $year . '-12-15',       'Back-up hearse.'],
        ['SGF 2001', 'Pick-up Van 1',     'pickup_van',      'Toyota',     'Hiace',          2020, 'Gray',  4,  65400, 'Diesel', ($year + 1) . '-06-30', ($year + 1) . '-06-30', 'Retrieval van with stretcher.'],
        ['SGF 2002', 'Pick-up Van 2',     'pickup_van',      'Hyundai',    'Starex',         2018, 'White', 4, 120780, 'Diesel', ($year + 1) . '-01-31', ($year + 1) . '-01-31', 'Retrieval van with stretcher.'],
        ['SGF 3001', 'Service Vehicle 1', 'service_vehicle', 'Mitsubishi', 'L300',           2017, 'White', 3, 143900, 'Diesel', ($year + 1) . '-09-30', ($year + 1) . '-09-30', 'Equipment and flower delivery.'],
    ];
    foreach ($rows as $row) {
        $stmt->execute($row);
    }
}

/** All fleet settings as typed values. */
function getFleetSettings(PDO $pdo) {
    $keys = array_keys(FLEET_DEFAULT_SETTINGS);
    $stmt = $pdo->prepare('SELECT setting_key, setting_value FROM fleet_settings WHERE setting_key IN ('
        . implode(',', array_fill(0, count($keys), '?')) . ')');
    $stmt->execute($keys);
    $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) + FLEET_DEFAULT_SETTINGS;
    $time = static function ($value, $fallback) {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', (string)$value) ? (string)$value : $fallback;
    };
    return [
        'durations' => [
            'pickup'    => max(15, (int)$rows['fleet_duration_pickup']),
            'burial'    => max(15, (int)$rows['fleet_duration_burial']),
            'transfer'  => max(15, (int)$rows['fleet_duration_transfer']),
            'cremation' => max(15, (int)$rows['fleet_duration_cremation']),
            'other'     => max(15, (int)$rows['fleet_duration_other']),
        ],
        'buffer_minutes'   => max(0, (int)$rows['fleet_buffer_minutes']),
        'day_start'        => $time($rows['fleet_day_start'], '05:00'),
        'day_end'          => $time($rows['fleet_day_end'], '22:00'),
        'hearse_fee'       => round((float)$rows['fleet_hearse_fee'], 2),
        'auto_pickup_trip' => (string)$rows['fleet_auto_pickup_trip'] === '1',
        'night_lane'       => (string)$rows['fleet_night_lane'] === '1',
    ];
}

/** Save fleet settings (durations in minutes, buffer, working hours, night lane). Throws on invalid input. */
function saveFleetSettings(PDO $pdo, array $in, $staffId) {
    $values = [];
    foreach (['pickup', 'burial', 'transfer', 'cremation', 'other'] as $type) {
        $n = filter_var($in['duration_' . $type] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 15, 'max_range' => 1440]]);
        if ($n === false) throw new InvalidArgumentException('Durations must be 15–1,440 minutes.');
        $values['fleet_duration_' . $type] = (string)$n;
    }
    $buffer = filter_var($in['buffer_minutes'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 240]]);
    if ($buffer === false) throw new InvalidArgumentException('The buffer must be 0–240 minutes.');
    $values['fleet_buffer_minutes'] = (string)$buffer;
    foreach (['day_start', 'day_end'] as $key) {
        $t = (string)($in[$key] ?? '');
        if (!preg_match('/^(?:[01]\d|2[0-3]):(?:00|30)$/', $t)) throw new InvalidArgumentException('Working hours must be on the hour or half hour.');
        $values['fleet_' . $key] = $t;
    }
    if ($values['fleet_day_end'] <= $values['fleet_day_start']) throw new InvalidArgumentException('Working hours must end after they start.');
    $values['fleet_night_lane'] = !empty($in['night_lane']) ? '1' : '0';

    $stmt = $pdo->prepare('INSERT INTO fleet_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
    foreach ($values as $key => $value) {
        $stmt->execute([$key, $value, (int)$staffId ?: null]);
    }
}

/**
 * What the signed-in user may do in the fleet module.
 *   manager → admin / head_manager: everything
 *   staff   → administrative_staff: create and assign trips (changes after the edit window need approval)
 *   driver  → own trips only: status, odometer, fuel, inspections
 *   viewer  → staff role (under Administrative Staff): see all trips and reports, change nothing
 */
function fleetRole($user) {
    if (!is_object($user)) return 'none';
    if ($user->isAdmin() || $user->isHeadManager()) return 'manager';
    if ($user->isAdministrativeStaff()) return 'staff';
    if (method_exists($user, 'isStaff') && $user->isStaff()) return 'viewer';
    if ($user->hasRole('driver')) return 'driver';
    return 'none';
}

function fleetCan($user, $permission) {
    $role = fleetRole($user);
    $matrix = [
        'view'             => ['manager', 'staff', 'driver', 'viewer'],
        'view_all'         => ['manager', 'staff', 'viewer'],
        'manage_trips'     => ['manager', 'staff'],
        'manage_vehicles'  => ['manager'],
        'manage_settings'  => ['manager'],
        'delete'           => ['manager'],
        'update_status'    => ['manager', 'staff', 'driver'],
        'log_fuel'         => ['manager', 'staff', 'driver'],
        'manage_maintenance' => ['manager', 'staff'],
        'reports'          => ['manager', 'staff', 'viewer'],
        'edit_confirmed'   => ['manager'],
    ];
    return in_array($role, $matrix[$permission] ?? [], true);
}

/**
 * Validate and store an uploaded receipt / photo under uploads/fleet/.
 * Accepts jpg, png and pdf up to 5 MB, checked by content (finfo), not by the client's name or type.
 * Returns the web-relative path, null when no file was sent, or throws on an invalid file.
 */
function saveFleetUpload(array $file = null, $prefix = 'file', array $allowed = ['jpg', 'png', 'pdf']) {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('The file could not be uploaded. Please try again.');
    }
    if ($file['size'] > FLEET_UPLOAD_MAX_BYTES) {
        throw new InvalidArgumentException('Files must be 5 MB or smaller.');
    }
    $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = $mimeToExt[$mime] ?? null;
    if ($ext === null || !in_array($ext, $allowed, true)) {
        throw new InvalidArgumentException('Only ' . strtoupper(implode(', ', $allowed)) . ' files are accepted.');
    }
    if ($ext !== 'pdf' && @getimagesize($file['tmp_name']) === false) {
        throw new InvalidArgumentException('The image file is not valid.');
    }

    $dir = __DIR__ . '/../uploads/fleet';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('The upload folder could not be created.');
    }
    $name = preg_replace('/[^a-z0-9_]/', '', strtolower($prefix)) . '_' . date('Ymd') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('The file could not be saved.');
    }
    return 'uploads/fleet/' . $name;
}

function fleetDate($value, $format = 'M j, Y') {
    return $value ? date($format, strtotime($value)) : '—';
}

function fleetDateTime($value) {
    return $value ? date('M j, Y · g:i A', strtotime($value)) : '—';
}

function fleetTime($value) {
    return $value ? date('g:i A', strtotime($value)) : '—';
}
