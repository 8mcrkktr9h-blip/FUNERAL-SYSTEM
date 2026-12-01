<?php
/**
 * Equipment tracking: who handles a transaction's equipment, where it is, and a log of every step.
 *
 * A "transaction" is a deceased_registry row; its items are equipment_movements rows.
 *
 *   deceased_registry.handled_by                       staff.id handling the equipment
 *   deceased_registry.location_name / location_address OVERRIDE only. NULL = use the interment record:
 *        service_scope 'chapel' or registration_type 'chapel_only' → chapels.name (chapel_id) or chapel_other_name,
 *                                                                    address = app_settings 'branch_address'
 *        service_scope 'home'                                      → deceased_registry.interment_location
 *   equipment_status_log                               one row per step, handler change or location change
 *
 * Mirrors sql/migrate_equipment_tracking.sql. Safe to call on every request.
 */

const EQUIPMENT_STATUS_LABELS = [
    'reserved'   => 'Reserved',
    'released'   => 'Released',
    'in_use'     => 'In Use',
    'for_return' => 'For Return',
    'returned'   => 'Returned',
];

function ensureEquipmentTrackingSchema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;

    foreach ([
        'handled_by'       => 'INT NULL',
        'location_name'    => 'VARCHAR(150) NULL',
        'location_address' => 'VARCHAR(255) NULL',
    ] as $column => $definition) {
        $exists = $pdo->query("SHOW COLUMNS FROM deceased_registry LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC);
        if (!$exists) {
            $pdo->exec("ALTER TABLE deceased_registry ADD COLUMN `{$column}` {$definition}");
        }
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_status_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        transaction_id INT NOT NULL,
        status ENUM('Reserved','Released','In Use','For Return','Returned') NOT NULL,
        handled_by INT NULL,
        location_name VARCHAR(150) NULL,
        note VARCHAR(255) NULL,
        changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY equipment_status_log_tx (transaction_id, changed_at),
        KEY equipment_status_log_staff (handled_by)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
        setting_value TEXT NULL,
        updated_by INT DEFAULT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** The chapel's street address (one per branch), from app_settings 'branch_address'. '' when not set. */
function getBranchAddress(PDO $pdo) {
    $stmt = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'branch_address'");
    $stmt->execute();
    return trim((string)$stmt->fetchColumn());
}

function saveBranchAddress(PDO $pdo, $address, $staffId) {
    $pdo->prepare("
        INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES ('branch_address', ?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
    ")->execute([mb_substr(trim((string)$address), 0, 255), $staffId ?: null]);
}

/**
 * Venue from a registry row (needs service_scope, registration_type, chapel_id, chapel_other_name,
 * interment_location and chapel_name = chapels.name). Returns
 *   ['type' => 'chapel'|'residence'|null, 'room_id' => ?int, 'name' => string, 'address' => string]
 * type null = no venue on the record.
 */
function equipmentVenueFromRecord(array $row, $branchAddress) {
    $scope = (string)($row['service_scope'] ?? '');
    if (($row['registration_type'] ?? '') === 'chapel_only') $scope = 'chapel';
    if ($scope === 'chapel') {
        $name = trim((string)($row['chapel_name'] ?? '')) ?: trim((string)($row['chapel_other_name'] ?? ''));
        if ($name === '') return ['type' => null, 'room_id' => null, 'name' => '', 'address' => ''];
        return [
            'type' => 'chapel',
            'room_id' => !empty($row['chapel_name']) ? (int)$row['chapel_id'] : null,
            'name' => $name,
            // A room listed in chapels is at the branch; an outside chapel has no stored address.
            'address' => !empty($row['chapel_name']) ? $branchAddress : '',
        ];
    }
    if ($scope === 'home') {
        $address = trim((string)($row['interment_location'] ?? ''));
        if ($address === '') return ['type' => null, 'room_id' => null, 'name' => '', 'address' => ''];
        return ['type' => 'residence', 'room_id' => null, 'name' => '', 'address' => $address];
    }
    return ['type' => null, 'room_id' => null, 'name' => '', 'address' => ''];
}

/** SELECT list used wherever a transaction's location is needed (alias dr = deceased_registry, ch = chapels). */
const EQUIPMENT_LOCATION_COLUMNS = "dr.id, dr.service_scope, dr.registration_type, dr.chapel_id, dr.chapel_other_name,
    dr.interment_location, dr.location_name, dr.location_address, ch.name AS chapel_name";

/**
 * Full location of a transaction:
 *   ['source' => venue from record, 'override' => ['name','address']|null, 'name', 'address',
 *    'from_record' => bool, 'is_set' => bool]
 * Returns null when the registry record does not exist.
 */
function resolveEquipmentLocation(PDO $pdo, $registryId, $branchAddress = null) {
    $stmt = $pdo->prepare("SELECT " . EQUIPMENT_LOCATION_COLUMNS . "
        FROM deceased_registry dr LEFT JOIN chapels ch ON ch.id = dr.chapel_id WHERE dr.id = ?");
    $stmt->execute([(int)$registryId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    return equipmentLocationFromRow($row, $branchAddress ?? getBranchAddress($pdo));
}

function equipmentLocationFromRow(array $row, $branchAddress) {
    $source = equipmentVenueFromRecord($row, $branchAddress);
    $overrideName = trim((string)($row['location_name'] ?? ''));
    $overrideAddress = trim((string)($row['location_address'] ?? ''));
    $hasOverride = $overrideName !== '' || $overrideAddress !== '';
    $name = $hasOverride ? $overrideName : $source['name'];
    $address = $hasOverride ? $overrideAddress : $source['address'];
    return [
        'source' => $source,
        'override' => $hasOverride ? ['name' => $overrideName, 'address' => $overrideAddress] : null,
        'name' => $name,
        'address' => $address,
        'from_record' => !$hasOverride,
        'is_set' => $name !== '' || $address !== '',
    ];
}

/** One-line label of a location, for logs: "Room F", "Room F, 123 Street" or the address. */
function equipmentLocationLabel(array $location) {
    $parts = array_filter([trim((string)$location['name']), trim((string)$location['address'])], 'strlen');
    return $parts ? implode(', ', $parts) : 'Not set';
}

/** Insert one log row. The current location is copied so the history keeps where it was at the time. */
function logEquipmentStatus(PDO $pdo, $registryId, $statusKey, $staffId, $note = null) {
    $label = EQUIPMENT_STATUS_LABELS[$statusKey] ?? null;
    if ($label === null) {
        throw new InvalidArgumentException('Unknown equipment status: ' . $statusKey);
    }
    $location = resolveEquipmentLocation($pdo, $registryId);
    $locationName = $location && $location['is_set']
        ? mb_substr($location['name'] !== '' ? $location['name'] : $location['address'], 0, 150)
        : null;
    $pdo->prepare("
        INSERT INTO equipment_status_log (transaction_id, status, handled_by, location_name, note, changed_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ")->execute([(int)$registryId, $label, $staffId ? (int)$staffId : null, $locationName,
                 $note !== null ? mb_substr($note, 0, 255) : null]);
}

/** Current tracking status of a transaction: the earliest step any of its items is still at. */
function currentEquipmentStatus(PDO $pdo, $registryId) {
    $stmt = $pdo->prepare("SELECT status FROM equipment_movements WHERE deceased_registry_id = ?");
    $stmt->execute([(int)$registryId]);
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$statuses) return null;
    foreach (array_keys(EQUIPMENT_STATUS_LABELS) as $key) {
        if ($key !== 'returned' && in_array($key, $statuses, true)) return $key;
    }
    return 'returned';
}

/**
 * Log a handler change (only for transactions that have equipment). The row keeps the current status,
 * handled_by = the staff who made the change, and the note names the new handler.
 */
function logEquipmentHandlerChange(PDO $pdo, $registryId, $newHandlerId, $changedBy) {
    $status = currentEquipmentStatus($pdo, $registryId);
    if ($status === null) return;
    $name = null;
    if ($newHandlerId) {
        $stmt = $pdo->prepare('SELECT full_name FROM staff WHERE id = ?');
        $stmt->execute([(int)$newHandlerId]);
        $name = $stmt->fetchColumn() ?: null;
    }
    $note = $newHandlerId ? 'changed the handler to ' . ($name ?? 'Unknown staff') : 'removed the handler';
    logEquipmentStatus($pdo, $registryId, $status, $changedBy, $note);
}

/** Active staff for the "Handled by" dropdowns, sorted by name. */
function getActiveEquipmentStaff(PDO $pdo) {
    return $pdo->query("
        SELECT id, full_name, role
        FROM staff
        WHERE status = 'active' OR status IS NULL
        ORDER BY full_name
    ")->fetchAll(PDO::FETCH_ASSOC);
}

/** Active rooms (chapels table) for the location override dropdown. Holding rooms are excluded. */
function getEquipmentLocations(PDO $pdo) {
    return $pdo->query("
        SELECT id, name
        FROM chapels
        WHERE LOWER(room_status) = 'active' AND room_type <> 'holding'
        ORDER BY name
    ")->fetchAll(PDO::FETCH_ASSOC);
}

/** "Juan Dela Cruz" → "JC" (first + last word of full_name; staff has no separate name columns). */
function staffInitials($fullName) {
    $parts = preg_split('/\s+/u', trim((string)$fullName), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) return '?';
    $first = mb_substr($parts[0], 0, 1);
    $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

/** "Juan Dela Cruz" → "J. Dela Cruz" (surname particles such as de/dela/delos stay with the surname). */
function staffShortName($fullName) {
    $parts = preg_split('/\s+/u', trim((string)$fullName), -1, PREG_SPLIT_NO_EMPTY);
    if (count($parts) < 2) return $parts[0] ?? '';
    $particles = ['de', 'del', 'dela', 'delos', 'san', 'sta', 'sta.', 'santa', 'van', 'von'];
    $surnameStart = count($parts) - 1;
    while ($surnameStart > 1 && in_array(mb_strtolower($parts[$surnameStart - 1]), $particles, true)) {
        $surnameStart--;
    }
    return mb_substr($parts[0], 0, 1) . '. ' . implode(' ', array_slice($parts, $surnameStart));
}

function staffRoleLabel($role) {
    $role = trim((string)$role);
    return $role === '' ? '' : ucwords(str_replace('_', ' ', $role));
}
