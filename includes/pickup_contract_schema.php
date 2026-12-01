<?php

const PICKUP_DEFAULT_FEE = '5000.00';
const PICKUP_DEFAULT_TERMS = "PICK-UP AND RETRIEVAL AGREEMENT\n\n"
    . "1. San Guillermo Funeral Services (\"the Company\") will retrieve the remains of the deceased from the location stated in this contract.\n\n"
    . "2. RETRIEVAL FEE. A retrieval fee of {fee} covers the vehicle, personnel and handling required for the pick-up.\n\n"
    . "3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\n\n"
    . "4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\n\n"
    . "5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\n\n"
    . "6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.";

const PICKUP_SIGNATURE_MAX_BYTES = 512000;

function ensurePickupContractSchema(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pickup_contracts (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            reservation_id INT NOT NULL,
            pickup_datetime DATETIME NOT NULL,
            pickup_location VARCHAR(255) NOT NULL,
            retrieval_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            terms_snapshot TEXT NOT NULL,
            signature_path VARCHAR(255) NOT NULL,
            agreed_at DATETIME NOT NULL,
            witness_staff_id INT DEFAULT NULL,
            fee_status ENUM('pending','charged','waived','none') NOT NULL DEFAULT 'pending',
            fee_resolved_at DATETIME DEFAULT NULL,
            fee_resolved_by INT DEFAULT NULL,
            fee_note VARCHAR(255) DEFAULT NULL,
            cancel_reason TEXT NULL,
            picked_up TINYINT(1) NOT NULL DEFAULT 0,
            billing_id INT DEFAULT NULL,
            registry_id INT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_pickup_contract_reservation (reservation_id),
            KEY idx_pickup_contract_fee (fee_status, fee_resolved_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    foreach ([
        'fee_note' => 'VARCHAR(255) DEFAULT NULL',
        'cancel_reason' => 'TEXT NULL',
        'picked_up' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'billing_id' => 'INT DEFAULT NULL',
        'registry_id' => 'INT DEFAULT NULL',
        // Mileage fee breakdown as computed at signing; retrieval_fee stays the amount actually charged.
        'distance_km' => 'DECIMAL(8,2) NULL',
        'round_trip' => 'TINYINT(1) NULL',
        'base_fee' => 'DECIMAL(10,2) NULL',
        'included_km' => 'DECIMAL(6,2) NULL',
        'rate_per_km' => 'DECIMAL(10,2) NULL', // excess rate per km beyond included_km
        'min_charge' => 'DECIMAL(10,2) NULL',
        'computed_fee' => 'DECIMAL(10,2) NULL',
        'fee_overridden' => 'TINYINT(1) NOT NULL DEFAULT 0',
        // Pinned pick-up point (address search / map pin) and the staff-typed local address.
        'pickup_lat' => 'DECIMAL(10,7) NULL',
        'pickup_lng' => 'DECIMAL(10,7) NULL',
        'address_details' => 'VARCHAR(255) NULL',
    ] as $column => $definition) {
        $exists = $pdo->query("SHOW COLUMNS FROM pickup_contracts LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC);
        if (!$exists) {
            $pdo->exec("ALTER TABLE pickup_contracts ADD COLUMN `{$column}` {$definition}");
        }
    }

    // The FK is added separately so a legacy MyISAM reservations table does not block the table itself.
    $hasFk = $pdo->query("
        SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pickup_contracts'
          AND CONSTRAINT_NAME = 'fk_pickup_contract_reservation'
    ")->fetchColumn();
    if (!$hasFk) {
        try {
            $pdo->exec("ALTER TABLE pickup_contracts ADD CONSTRAINT fk_pickup_contract_reservation
                        FOREIGN KEY (reservation_id) REFERENCES reservations(id)");
        } catch (Throwable $e) {
            error_log('pickup_contracts FK skipped: ' . $e->getMessage());
        }
    }

    // Registry columns used by "Continue to Services". The registry table itself is owned by
    // DeceasedRegistry::ensureTableExists(), so only touch it once it exists.
    if ($pdo->query("SHOW TABLES LIKE 'deceased_registry'")->fetchColumn()) {
        foreach ([
            // Existing rows were entered through the full form, so they default to complete.
            'registry_status' => "VARCHAR(20) NOT NULL DEFAULT 'complete'",
            'pickup_datetime' => 'DATETIME NULL',
            'pickup_location' => 'VARCHAR(255) NULL',
        ] as $column => $definition) {
            $exists = $pdo->query("SHOW COLUMNS FROM deceased_registry LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC);
            if (!$exists) {
                $pdo->exec("ALTER TABLE deceased_registry ADD COLUMN `{$column}` {$definition}");
            }
        }
        // A transferred record has no date of death until staff complete it in the registry form
        // (which still requires it on save).
        $deathColumn = $pdo->query("SHOW COLUMNS FROM deceased_registry LIKE 'date_of_death'")->fetch(PDO::FETCH_ASSOC);
        if ($deathColumn && strtoupper((string)$deathColumn['Null']) === 'NO') {
            $pdo->exec("ALTER TABLE deceased_registry MODIFY date_of_death DATE NULL");
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_by INT DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $seed = $pdo->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
    $seed->execute(['pickup_retrieval_fee', PICKUP_DEFAULT_FEE]);
    $seed->execute(['pickup_contract_terms', PICKUP_DEFAULT_TERMS]);
    // Tiered mileage pricing. pickup_retrieval_fee is the flat fee covering the first pickup_included_km;
    // pickup_rate_per_km is the excess rate per km beyond that. A ₱0 excess rate keeps the old flat fee.
    $seed->execute(['pickup_included_km', '25.00']);
    $seed->execute(['pickup_rate_per_km', '0.00']);
    $seed->execute(['pickup_min_charge', '0.00']);
    $seed->execute(['pickup_round_trip_default', '0']);
    // Server-computed on every settings save; seeded from the current flat fee.
    $pdo->exec("INSERT IGNORE INTO app_settings (setting_key, setting_value)
                SELECT 'pickup_retrieval_fee_amount', setting_value FROM app_settings WHERE setting_key = 'pickup_retrieval_fee'");

    ensurePickupContractVersions($pdo);

    // Pick-up actions post to billing inside their transactions; make sure the schema exists first.
    require_once __DIR__ . '/billing_schema.php';
    ensureBillingSchema($pdo);
}

/**
 * Versioned pricing + terms. Saving never updates an old row: it inserts version_no + 1 and makes it active.
 * Mirrors sql/migrate_pickup_contract_versions.sql. Seeds version 1 from the legacy app_settings keys.
 */
function ensurePickupContractVersions(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pickup_contract_versions (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            version_no INT NOT NULL,
            flat_fee DECIMAL(10,2) NOT NULL,
            included_km DECIMAL(6,2) NOT NULL,
            excess_rate DECIMAL(10,2) NOT NULL,
            minimum_charge DECIMAL(10,2) NULL,
            round_trip_default TINYINT(1) NOT NULL DEFAULT 0,
            retrieval_fee DECIMAL(10,2) NOT NULL,
            terms TEXT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_pcv_version (version_no),
            KEY idx_pcv_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $exists = $pdo->query("SHOW COLUMNS FROM pickup_contracts LIKE 'contract_version_id'")->fetch(PDO::FETCH_ASSOC);
    if (!$exists) {
        $pdo->exec("ALTER TABLE pickup_contracts ADD COLUMN contract_version_id INT NULL, ADD KEY idx_pc_version (contract_version_id)");
    }
    if ((int)$pdo->query("SELECT COUNT(*) FROM pickup_contract_versions")->fetchColumn() === 0) {
        $rows = $pdo->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key LIKE 'pickup\\_%'")
                    ->fetchAll(PDO::FETCH_KEY_PAIR);
        $flat = round((float)($rows['pickup_retrieval_fee'] ?? PICKUP_DEFAULT_FEE), 2);
        $min = round((float)($rows['pickup_min_charge'] ?? 0), 2);
        $pdo->prepare("
            INSERT INTO pickup_contract_versions
                (version_no, flat_fee, included_km, excess_rate, minimum_charge, round_trip_default, retrieval_fee, terms, is_active)
            VALUES (1, ?, ?, ?, ?, ?, ?, ?, 1)
        ")->execute([
            $flat,
            round((float)($rows['pickup_included_km'] ?? 25), 2) ?: 25,
            round((float)($rows['pickup_rate_per_km'] ?? 0), 2),
            $min > 0 ? $min : null,
            (string)($rows['pickup_round_trip_default'] ?? '0') === '1' ? 1 : 0,
            max($flat, $min),
            (string)($rows['pickup_contract_terms'] ?? PICKUP_DEFAULT_TERMS),
        ]);
    }
}

/** Active version as a settings array (keys used throughout the app). */
function getPickupContractSettings(PDO $pdo) {
    $v = $pdo->query("SELECT v.*, s.full_name AS created_by_name FROM pickup_contract_versions v
                      LEFT JOIN staff s ON s.id = v.created_by
                      WHERE v.is_active = 1 ORDER BY v.version_no DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($v) {
        return [
            'version_id' => (int)$v['id'],
            'version_no' => (int)$v['version_no'],
            'fee' => round((float)$v['flat_fee'], 2),
            'terms' => (string)$v['terms'],
            'included_km' => round((float)$v['included_km'], 2),
            'rate_per_km' => round((float)$v['excess_rate'], 2),
            'min_charge' => round((float)($v['minimum_charge'] ?? 0), 2),
            'round_trip_default' => (int)$v['round_trip_default'] === 1,
            'retrieval_fee_amount' => round((float)$v['retrieval_fee'], 2),
            'created_at' => $v['created_at'],
            'created_by_name' => $v['created_by_name'],
        ];
    }
    return getLegacyPickupContractSettings($pdo);
}

/**
 * Validate the settings form. Returns [clean values, errors keyed by field name].
 * Rules: numbers ≥ 0 (2 decimals max), included_km > 0, terms required.
 */
function validatePickupContractInput(array $in) {
    $errors = [];
    $fee = parsePickupAmount($in['flat_fee'] ?? '');
    if ($fee === null) $errors['flat_fee'] = 'Enter an amount of ₱0 or more (up to 2 decimals).';
    $km = parsePickupAmount($in['included_km'] ?? '', 2000);
    if ($km === null || $km <= 0) $errors['included_km'] = 'Enter a distance greater than 0 km (max 2,000).';
    $rate = parsePickupAmount($in['excess_rate'] ?? '', 100000);
    if ($rate === null) $errors['excess_rate'] = 'Enter a rate of ₱0 or more (up to 2 decimals).';
    $minRaw = trim((string)($in['minimum_charge'] ?? ''));
    $min = $minRaw === '' ? null : parsePickupAmount($minRaw);
    if ($minRaw !== '' && $min === null) $errors['minimum_charge'] = 'Enter an amount of ₱0 or more, or leave it blank.';
    $terms = trim(str_replace("\r\n", "\n", (string)($in['terms'] ?? '')));
    if ($terms === '') $errors['terms'] = 'Contract terms are required.';
    elseif (mb_strlen($terms) > 20000) $errors['terms'] = 'Keep the terms under 20,000 characters.';
    return [[
        'flat_fee' => $fee, 'included_km' => $km, 'excess_rate' => $rate,
        'minimum_charge' => $min ?: null, // 0 is stored as "no minimum"
        'round_trip_default' => !empty($in['round_trip_default']) ? 1 : 0,
        'terms' => $terms,
    ], $errors];
}

/** Insert version_no + 1 and make it the only active one, in one transaction. Returns the new version_no. */
function savePickupContractVersion(PDO $pdo, array $v, $staffId) {
    // retrieval_fee is always recomputed here; nothing from the browser is trusted.
    $retrievalFee = round(max((float)$v['flat_fee'], (float)($v['minimum_charge'] ?? 0)), 2);
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    try {
        // Lock the rows so two admins saving at once can't both create the same version number.
        $next = (int)$pdo->query("SELECT COALESCE(MAX(version_no), 0) + 1 FROM pickup_contract_versions FOR UPDATE")->fetchColumn();
        $pdo->exec("UPDATE pickup_contract_versions SET is_active = 0 WHERE is_active = 1");
        $pdo->prepare("
            INSERT INTO pickup_contract_versions
                (version_no, flat_fee, included_km, excess_rate, minimum_charge, round_trip_default, retrieval_fee, terms, is_active, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
        ")->execute([$next, $v['flat_fee'], $v['included_km'], $v['excess_rate'], $v['minimum_charge'],
                     $v['round_trip_default'], $retrievalFee, $v['terms'], $staffId ?: null]);
        if ($ownTx) $pdo->commit();
        return $next;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Settings for a contract: the version it was signed with (falls back to the active one for old contracts). */
function getPickupContractVersion(PDO $pdo, $versionId) {
    $stmt = $pdo->prepare("SELECT * FROM pickup_contract_versions WHERE id = ?");
    $stmt->execute([(int)$versionId]);
    $v = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$v) return getPickupContractSettings($pdo);
    return [
        'version_id' => (int)$v['id'], 'version_no' => (int)$v['version_no'],
        'fee' => (float)$v['flat_fee'], 'terms' => (string)$v['terms'],
        'included_km' => (float)$v['included_km'], 'rate_per_km' => (float)$v['excess_rate'],
        'min_charge' => (float)($v['minimum_charge'] ?? 0), 'round_trip_default' => (int)$v['round_trip_default'] === 1,
        'retrieval_fee_amount' => (float)$v['retrieval_fee'],
    ];
}

function getLegacyPickupContractSettings(PDO $pdo) {
    $rows = $pdo->query("
        SELECT setting_key, setting_value FROM app_settings
        WHERE setting_key IN ('pickup_retrieval_fee', 'pickup_contract_terms', 'pickup_included_km', 'pickup_rate_per_km',
                              'pickup_min_charge', 'pickup_round_trip_default', 'pickup_retrieval_fee_amount')
    ")->fetchAll(PDO::FETCH_KEY_PAIR);
    $settings = [
        'fee' => round((float)($rows['pickup_retrieval_fee'] ?? PICKUP_DEFAULT_FEE), 2), // flat fee
        'terms' => (string)($rows['pickup_contract_terms'] ?? PICKUP_DEFAULT_TERMS),
        'included_km' => round((float)($rows['pickup_included_km'] ?? 25), 2),
        'rate_per_km' => round((float)($rows['pickup_rate_per_km'] ?? 0), 2), // excess rate
        'min_charge' => round((float)($rows['pickup_min_charge'] ?? 0), 2),
        'round_trip_default' => (string)($rows['pickup_round_trip_default'] ?? '0') === '1',
    ];
    // Standard retrieval fee within the included distance, as computed by the server when settings were saved.
    $settings['retrieval_fee_amount'] = isset($rows['pickup_retrieval_fee_amount'])
        ? round((float)$rows['pickup_retrieval_fee_amount'], 2)
        : calculate_retrieval_fee(0, $settings);
    return $settings;
}

/**
 * Retrieval fee total for a distance — the one formula used by settings, reservations and contracts.
 * $roundTrip null = the "round trip by default" setting. See computePickupFee() for the full breakdown.
 */
function calculate_retrieval_fee($distance, array $settings, $roundTrip = null) {
    return computePickupFee($settings, $distance, $roundTrip === null ? $settings['round_trip_default'] : $roundTrip)['total'];
}

/**
 * A peso amount or distance typed by staff: digits with at most 2 decimals, not negative.
 * Returns the float, or null when the value is not valid (empty counts as invalid).
 */
function parsePickupAmount($value, $max = 1000000) {
    $value = trim((string)$value);
    if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/', $value)) return null;
    $n = round((float)$value, 2);
    return $n <= $max ? $n : null;
}

/**
 * Tiered mileage-based pick-up fee:
 *   base         = max(flat fee, minimum charge)
 *   billable km  = distance × 2 when round trip
 *   excess km    = max(0, ceil(billable km − included km))
 *   total        = base + excess km × excess rate
 * e.g. ₱3,500 for the first 25 km, ₱200/km after: 25 km → ₱3,500, 31.4 km → 7 km → ₱4,900.
 * Mirrored in pages/reservations.php and assets/js/pickup_contract_settings.js (preview only).
 */
function computePickupFee(array $settings, $distanceKm, $roundTrip) {
    $distance = max(0, round((float)$distanceKm, 2));
    $effectiveKm = round($distance * ($roundTrip ? 2 : 1), 2);
    // round() first so float noise (25.000000001) never adds a whole km.
    $excessKm = (int)max(0, ceil(round($effectiveKm - $settings['included_km'], 2)));
    $excessCharge = round($excessKm * $settings['rate_per_km'], 2);
    $base = max($settings['fee'], $settings['min_charge']);
    $total = round($base + $excessCharge, 2);
    return [
        'distance_km' => $distance,
        'round_trip' => (bool)$roundTrip,
        'effective_km' => $effectiveKm,
        'included_km' => $settings['included_km'],
        'excess_km' => $excessKm,
        'base_fee' => $settings['fee'],
        'rate_per_km' => $settings['rate_per_km'],
        'excess_charge' => $excessCharge,
        'min_charge' => $settings['min_charge'],
        'total' => $total,
        'min_applied' => $settings['min_charge'] > $settings['fee'],
    ];
}

function formatPeso($amount) {
    return '₱ ' . number_format((float)$amount, 2);
}

/** Terms with the {fee} placeholder filled in — this exact text is what gets snapshotted at signing. */
function renderPickupContractTerms($terms, $fee) {
    return str_replace('{fee}', formatPeso($fee), (string)$terms);
}

/**
 * SELECT list + JOINs shared by every reservation card (list, Transaction Record, contract page).
 * reservations.created_at is NULL for rows filed through Reservation::create(), so it falls back to the
 * contract creation time, then to reservation_date/time (which the server stamps at filing).
 */
function reservationCardSelect($extraColumns = '', $extraJoins = '') {
    return "
    SELECT r.id,
           COALESCE(r.created_at, pc.created_at, TIMESTAMP(r.reservation_date, COALESCE(r.reservation_time, '00:00:00'))) AS created_at,
           r.status, r.family_name, r.phone_number, r.informant_relationship,
           r.deceased_name, r.deceased_first_name, r.deceased_middle_name, r.deceased_family_name,
           r.pickup_location AS r_pickup_location, r.pickup_address, r.additional_notes,
           dr.suffix,
           pc.id AS contract_id, pc.pickup_datetime, pc.pickup_location, pc.retrieval_fee, pc.fee_status,
           pc.picked_up, pc.agreed_at, pc.cancel_reason, pc.fee_resolved_at, pc.billing_id,
           pc.terms_snapshot, pc.signature_path, pc.fee_note,
           pc.distance_km, pc.round_trip, pc.base_fee, pc.included_km, pc.rate_per_km, pc.min_charge, pc.computed_fee, pc.fee_overridden,
           st.name AS service_name,
           w.full_name AS witness_name, rb.full_name AS resolved_by_name
           {$extraColumns}
    FROM reservations r
    LEFT JOIN pickup_contracts pc ON pc.reservation_id = r.id
    LEFT JOIN service_types st ON st.id = r.service_type_id
    LEFT JOIN staff w ON w.id = pc.witness_staff_id
    LEFT JOIN staff rb ON rb.id = pc.fee_resolved_by
    LEFT JOIN deceased_registry dr ON dr.id = COALESCE(pc.registry_id, (
        SELECT MAX(d2.id) FROM deceased_registry d2 WHERE d2.reservation_id = r.id
    ))
    {$extraJoins}
";
}

function reservationCardName(array $row) {
    $name = trim(implode(' ', array_filter(array_map('trim', [
        (string)($row['deceased_first_name'] ?? ''),
        (string)($row['deceased_middle_name'] ?? ''),
        (string)($row['deceased_family_name'] ?? ''),
        (string)($row['suffix'] ?? ''),
    ]), 'strlen')));
    return $name !== '' ? $name : trim((string)($row['deceased_name'] ?? ''));
}

function reservationCardInitials(array $row) {
    $first = trim((string)($row['deceased_first_name'] ?? ''));
    $last  = trim((string)($row['deceased_family_name'] ?? ''));
    if ($first === '' && $last === '') {
        $parts = preg_split('/\s+/', reservationCardName($row), -1, PREG_SPLIT_NO_EMPTY);
        $first = $parts[0] ?? '';
        $last  = count($parts) > 1 ? end($parts) : '';
    }
    $initials = mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
    return $initials !== '' ? $initials : '?';
}

/**
 * The 12 labeled card fields, in display order. Each value is plain text (escape on output);
 * null means empty, and 'empty' gives the placeholder to show instead.
 */
function reservationCardFields(array $row) {
    $date = static function ($value, $format) {
        return $value ? date($format, strtotime($value)) : null;
    };
    $blank = static function ($value) {
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    };
    $location = $blank($row['pickup_location'] ?? '')
        ?? $blank(trim(($row['r_pickup_location'] ?? '') . ' — ' . ($row['pickup_address'] ?? ''), " —"));
    $feeStatus = (string)($row['fee_status'] ?? '');

    return [
        ['label' => 'Name of deceased', 'value' => $blank(reservationCardName($row))],
        ['label' => 'Informant',        'value' => $blank($row['family_name'] ?? '')],
        ['label' => 'Relationship',     'value' => $blank($row['informant_relationship'] ?? '')],
        ['label' => 'Contact no.',      'value' => $blank($row['phone_number'] ?? ''), 'nowrap' => true],
        ['label' => 'Pick-up date',     'value' => $date($row['pickup_datetime'] ?? null, 'l, F j, Y')],
        ['label' => 'Pick-up time',     'value' => $date($row['pickup_datetime'] ?? null, 'g:i A'), 'nowrap' => true],
        // Non-breaking spaces keep "Home — Iponan" together; long addresses still wrap at their own spaces.
        ['label' => 'Pick-up location', 'value' => $location === null ? null : str_replace(' — ', "\u{00A0}—\u{00A0}", $location)],
        ['label' => 'Service package',  'value' => $blank($row['service_name'] ?? ''), 'empty' => 'None yet'],
        ['label' => 'Retrieval fee',    'value' => $row['contract_id'] ? formatPeso($row['retrieval_fee']) : null,
         'fee_status' => $feeStatus, 'type' => 'fee', 'nowrap' => true],
        ['label' => 'Staff in charge',  'value' => $blank($row['witness_name'] ?? '')],
        ['label' => 'Contract signed',  'value' => $date($row['agreed_at'] ?? null, 'M j, Y · g:i A'), 'nowrap' => true],
        ['label' => 'Remarks',          'value' => $blank($row['cancel_reason'] ?? '') ?? $blank($row['additional_notes'] ?? '')],
    ];
}

/**
 * Echo the labeled details grid used by every card.
 * $replace: label => field array that swaps out a standard field; $append: extra fields added at the end.
 * Extra field keys: 'href' renders the value as a link, 'strike' prints a struck-through amount before it.
 */
function renderReservationCardGrid(array $row, array $replace = [], array $append = []) {
    $feeWords = ['pending' => 'Pending', 'charged' => 'Charged', 'waived' => 'Waived', 'none' => 'No fee'];
    $fields = array_map(static function ($field) use ($replace) {
        // Replacements inherit the original field's keys (e.g. nowrap) unless they override them.
        return isset($replace[$field['label']]) ? $replace[$field['label']] + $field : $field;
    }, reservationCardFields($row));
    echo '<dl class="res-card-grid">';
    foreach (array_merge($fields, $append) as $field) {
        $cls = 'res-card-value' . (!empty($field['nowrap']) ? ' res-card-nowrap' : '');
        echo '<div class="res-card-field"><dt class="res-card-label">' . htmlspecialchars($field['label']) . '</dt>';
        if ($field['value'] === null) {
            echo '<dd class="res-card-value res-card-empty">' . htmlspecialchars($field['empty'] ?? '—') . '</dd></div>';
            continue;
        }
        if (isset($field['href'])) {
            $target = !empty($field['new_tab']) ? ' target="_blank" rel="noopener"' : '';
            echo '<dd class="' . $cls . '"><a class="res-card-link" href="' . htmlspecialchars($field['href']) . '"' . $target . '>'
                . htmlspecialchars($field['value']) . '</a></dd></div>';
            continue;
        }
        if (isset($field['strike']) || !empty($field['bold'])) {
            echo '<dd class="' . $cls . ' res-card-fee">'
                . (isset($field['strike']) ? '<s>' . htmlspecialchars($field['strike']) . '</s> · ' : '')
                . htmlspecialchars($field['value']) . '</dd></div>';
            continue;
        }
        if (($field['type'] ?? '') === 'fee') {
            $status = $field['fee_status'];
            $amount = htmlspecialchars($field['value']);
            $word = htmlspecialchars($feeWords[$status] ?? ucfirst($status));
            echo $status === 'waived'
                ? '<dd class="' . $cls . ' res-card-fee"><s>' . $amount . '</s> · ' . $word . '</dd></div>'
                : '<dd class="' . $cls . ' res-card-fee">' . $amount . ' · ' . $word . '</dd></div>';
            continue;
        }
        echo '<dd class="' . $cls . '">' . htmlspecialchars($field['value']) . '</dd></div>';
    }
    echo '</dl>';
}

/**
 * Decode and verify a canvas data URL, then write it under /uploads/signatures/.
 * Returns the web-relative path, or null if the image is not a valid PNG within the size limit.
 */
function savePickupSignature($dataUrl, $reservationId) {
    $dataUrl = trim((string)$dataUrl);
    if (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
        return null;
    }
    $bytes = base64_decode($matches[1], true);
    if ($bytes === false || strlen($bytes) > PICKUP_SIGNATURE_MAX_BYTES
        || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n" || @getimagesizefromstring($bytes) === false) {
        return null;
    }

    $dir = __DIR__ . '/../uploads/signatures';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        return null;
    }
    $name = 'pickup_' . (int)$reservationId . '_' . bin2hex(random_bytes(8)) . '.png';
    if (file_put_contents($dir . '/' . $name, $bytes) === false) {
        return null;
    }
    return 'uploads/signatures/' . $name;
}
