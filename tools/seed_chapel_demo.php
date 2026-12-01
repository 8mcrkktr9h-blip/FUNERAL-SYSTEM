<?php
/**
 * Demo data for "Chapel Status Today" (dashboard) and the Scheduling chapel board.
 *
 * Fills the 10 chapel rooms with every status, using the same tables/columns the app writes:
 *   reservations → deceased_registry (chapel_id/room_id, chapel_days, chapel_start)
 *   → schedules (date, time_in, scheduled_start/end, is_extended, registry_id) → chapel_time_records.
 *
 * Every demo row is tagged: reservations/registry contract_number 'DEMO-…' and notes '[DEMO] …';
 * schedules are found through those demo reservations. Re-running deletes the old demo rows first.
 * Real records are never changed.
 *
 * Browser (Admin only):  tools/seed_chapel_demo.php          seed / re-seed
 *                        tools/seed_chapel_demo.php?remove=1 remove demo data only
 * CLI:                   php tools/seed_chapel_demo.php [--remove]
 */

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    session_start();
}
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';

if (!$isCli) {
    $user = new User();
    if (!$user->isLoggedIn() || !$user->isAdmin()) {
        http_response_code(403);
        exit('Admin only.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

const DEMO_TAG = '[DEMO]';
const DEMO_CONTRACT_PREFIX = 'DEMO-';
const DEMO_BACKUP_KEY = 'chapel_demo_room_backup';

$removeOnly = $isCli ? in_array('--remove', $argv ?? [], true) : !empty($_GET['remove']);
$pdo = Database::getInstance()->getConnection();

function demoOut($line) {
    echo $line, PHP_EOL;
}

function demoTableExists(PDO $pdo, $table) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function demoColumnExists(PDO $pdo, $table, $column) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

// DELETE FROM $table WHERE $column IN (ids) — table/column names are fixed strings from this file.
function demoDeleteIn(PDO $pdo, $table, $column, array $ids, $extraWhere = '', array $extraParams = []) {
    if (!$ids || !demoTableExists($pdo, $table) || !demoColumnExists($pdo, $table, $column)) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("DELETE FROM `$table` WHERE `$column` IN ($in)" . ($extraWhere !== '' ? " AND $extraWhere" : ''));
    $stmt->execute(array_merge(array_values($ids), $extraParams));
    return $stmt->rowCount();
}

function demoIdsWhereIn(PDO $pdo, $table, $select, $column, array $ids) {
    if (!$ids || !demoTableExists($pdo, $table) || !demoColumnExists($pdo, $table, $column)) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT `$select` FROM `$table` WHERE `$column` IN ($in)");
    $stmt->execute(array_values($ids));
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Removes every demo row (and anything the app attached to them). Returns a summary. */
function demoRemove(PDO $pdo) {
    $stmt = $pdo->prepare("SELECT id FROM reservations WHERE contract_number LIKE ? AND additional_notes LIKE ?");
    $stmt->execute([DEMO_CONTRACT_PREFIX . '%', DEMO_TAG . '%']);
    $reservationIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    $registryIds = [];
    if ($reservationIds) {
        $in = implode(',', array_fill(0, count($reservationIds), '?'));
        $stmt = $pdo->prepare("SELECT id FROM deceased_registry WHERE reservation_id IN ($in) AND contract_number LIKE ?");
        $stmt->execute(array_merge($reservationIds, [DEMO_CONTRACT_PREFIX . '%']));
        $registryIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    $summary = ['reservations' => count($reservationIds), 'registry' => count($registryIds)];

    // Billing accounts the app may have opened for demo cases (only those linked to demo rows).
    $billingIds = array_unique(array_merge(
        demoIdsWhereIn($pdo, 'billing_transactions', 'id', 'reservation_id', $reservationIds),
        demoIdsWhereIn($pdo, 'billing_transactions', 'id', 'deceased_registry_id', $registryIds)
    ));
    $paymentIds = demoIdsWhereIn($pdo, 'billing_payments', 'id', 'billing_transaction_id', $billingIds);
    demoDeleteIn($pdo, 'billing_payment_signatures', 'billing_payment_id', $paymentIds);
    demoDeleteIn($pdo, 'billing_payments', 'billing_transaction_id', $billingIds);
    demoDeleteIn($pdo, 'billing_transaction_items', 'billing_transaction_id', $billingIds);
    $summary['billing'] = demoDeleteIn($pdo, 'billing_transactions', 'id', $billingIds);

    // Other app records that point at demo cases with RESTRICT foreign keys.
    demoDeleteIn($pdo, 'equipment_movements', 'deceased_registry_id', $registryIds);
    demoDeleteIn($pdo, 'pickup_contracts', 'reservation_id', $reservationIds);

    $summary['time_records'] = demoDeleteIn($pdo, 'chapel_time_records', 'reservation_id', $reservationIds);
    $summary['schedules'] = demoDeleteIn($pdo, 'schedules', 'reservation_id', $reservationIds);
    demoDeleteIn($pdo, 'deceased_registry', 'id', $registryIds);
    demoDeleteIn($pdo, 'reservations', 'id', $reservationIds);

    // Older demo runs saved Room G's maintenance backup here; room maintenance no longer exists.
    if (demoTableExists($pdo, 'app_settings')) {
        $pdo->prepare("DELETE FROM app_settings WHERE setting_key = ?")->execute([DEMO_BACKUP_KEY]);
    }
    return $summary;
}

/** The 9 demo cases + Room G. Offsets are days from today; times are local (APP_TIMEZONE). */
function demoCases() {
    return [
        ['room' => 'Room A', 'start' => -2, 'time' => '08:00', 'days' => 5, 'in' => true,
         'first' => 'Remedios', 'middle' => 'Santos', 'last' => 'Dela Cruz', 'gender' => 'Female', 'age' => 84, 'died' => -3,
         'place' => "Cebu Doctors' University Hospital", 'cause' => 'Cardiopulmonary arrest', 'civil' => 'Widowed',
         'informant' => 'Marites Dela Cruz Uy', 'relationship' => 'daughter', 'phone' => '09171234501',
         'address' => '45 P. del Rosario St., Cebu City', 'pickup' => 'Hospital', 'cemetery' => 'Cebu Memorial Park, Banilad'],
        ['room' => 'Room B', 'start' => -1, 'time' => '09:30', 'days' => 5, 'in' => true,
         'first' => 'Eduardo', 'middle' => 'Villanueva', 'last' => 'Ramos', 'gender' => 'Male', 'age' => 76, 'died' => -2,
         'place' => 'Vicente Sotto Memorial Medical Center', 'cause' => 'Acute myocardial infarction', 'civil' => 'Married',
         'informant' => 'Corazon Ramos', 'relationship' => 'spouse', 'phone' => '09181234502',
         'address' => '12 Gorordo Ave., Lahug, Cebu City', 'pickup' => 'Hospital', 'cemetery' => 'Carreta Cemetery, Cebu City'],
        ['room' => 'Room C', 'start' => 0, 'time' => '15:00', 'days' => 3, 'in' => false,
         'first' => 'Lourdes', 'middle' => 'Garcia', 'last' => 'Mendoza', 'gender' => 'Female', 'age' => 69, 'died' => -1,
         'place' => 'Chong Hua Hospital', 'cause' => 'Stage IV breast cancer', 'civil' => 'Married',
         'informant' => 'Antonio Mendoza', 'relationship' => 'spouse', 'phone' => '09191234503',
         'address' => '88 Juana Osmeña St., Cebu City', 'pickup' => 'Hospital', 'cemetery' => 'Calamba Cemetery, Cebu City'],
        // Ends today: 3 days from midnight 2 days ago → scheduled_end at midnight tonight, and the
        // dashboard's last stay day (start date + 3 - 1) is today, so both engines show "last day".
        ['room' => 'Room D', 'start' => -2, 'time' => '00:00', 'days' => 3, 'in' => true,
         'first' => 'Teodoro', 'middle' => 'Bautista', 'last' => 'Aquino', 'gender' => 'Male', 'age' => 88, 'died' => -3,
         'place' => 'Residence, Guadalupe, Cebu City', 'cause' => 'Natural causes (old age)', 'civil' => 'Widowed',
         'informant' => 'Rosalinda Aquino Tan', 'relationship' => 'daughter', 'phone' => '09201234504',
         'address' => '230 V. Rama Ave., Guadalupe, Cebu City', 'pickup' => 'Home', 'cemetery' => 'Guadalupe Public Cemetery'],
        // Overdue: 2 days from 2 days ago → ended yesterday; still checked in (not released).
        ['room' => 'Room E', 'start' => -2, 'time' => '00:30', 'days' => 2, 'in' => true,
         'first' => 'Purificacion', 'middle' => 'Reyes', 'last' => 'Navarro', 'gender' => 'Female', 'age' => 92, 'died' => -3,
         'place' => 'Perpetual Succour Hospital', 'cause' => 'Pneumonia', 'civil' => 'Widowed',
         'informant' => 'Gilbert Navarro', 'relationship' => 'son', 'phone' => '09211234505',
         'address' => '17 Katipunan St., Labangon, Cebu City', 'pickup' => 'Hospital', 'cemetery' => 'Cebu Memorial Park, Banilad'],
        // Extended: originally 3 days (ended yesterday), extended by 2 → 5 days, is_extended = 1.
        ['room' => 'Room F', 'start' => -3, 'time' => '08:00', 'days' => 5, 'in' => true, 'extended' => true,
         'first' => 'Florencio', 'middle' => 'Castillo', 'last' => 'Torres', 'gender' => 'Male', 'age' => 63, 'died' => -3,
         'place' => 'Southwestern University Medical Center', 'cause' => 'Complications of diabetes', 'civil' => 'Married',
         'informant' => 'Evangeline Torres', 'relationship' => 'spouse', 'phone' => '09221234506',
         'address' => '5 Urgello St., Sambag II, Cebu City', 'pickup' => 'Hospital', 'cemetery' => 'Carreta Cemetery, Cebu City'],
        ['room' => 'Extension Left', 'start' => 0, 'time' => '07:00', 'days' => 5, 'in' => true,
         'first' => 'Natividad', 'middle' => 'Flores', 'last' => 'Gonzales', 'gender' => 'Female', 'age' => 58, 'died' => -1,
         'place' => 'Cebu City Medical Center', 'cause' => 'Cerebrovascular accident (stroke)', 'civil' => 'Married',
         'informant' => 'Ramil Gonzales', 'relationship' => 'son', 'phone' => '09231234507',
         'address' => '61 M.J. Cuenco Ave., Cebu City', 'pickup' => 'Hospital', 'cemetery' => 'Calamba Cemetery, Cebu City'],
        ['room' => 'Extension Right', 'start' => 0, 'time' => '18:00', 'days' => 2, 'in' => false,
         'first' => 'Rogelio', 'middle' => 'Mercado', 'last' => 'Pascual', 'gender' => 'Male', 'age' => 71, 'died' => -1,
         'place' => 'Residence, Mabolo, Cebu City', 'cause' => 'Chronic kidney disease', 'civil' => 'Married',
         'informant' => 'Lilia Pascual', 'relationship' => 'spouse', 'phone' => '09241234508',
         'address' => '9 Pope John Paul II Ave., Mabolo, Cebu City', 'pickup' => 'Home', 'cemetery' => 'Mabolo Cemetery'],
        // Public viewing, today only.
        ['room' => 'Common Viewing Area', 'start' => 0, 'time' => '06:00', 'days' => 1, 'in' => true,
         'first' => 'Ignacio', 'middle' => 'Domingo', 'last' => 'Salazar', 'gender' => 'Male', 'age' => 79, 'died' => -2,
         'place' => 'St. Vincent General Hospital', 'cause' => 'Congestive heart failure', 'civil' => 'Widowed',
         'informant' => 'Brgy. Kapitan Josefina Salazar', 'relationship' => 'daughter', 'phone' => '09251234509',
         'address' => '33 Sanciangko St., Cebu City', 'pickup' => 'Hospital', 'cemetery' => 'Cebu Memorial Park, Banilad'],
    ];
}

function demoSeed(PDO $pdo, $staffId) {
    $today = new DateTimeImmutable('today');
    $now = new DateTimeImmutable('now');

    $rooms = [];
    foreach ($pdo->query("SELECT id, name FROM chapels") as $row) $rooms[$row['name']] = $row;

    // Rooms that already have a real (non-demo) active stay are left alone.
    $busy = array_flip(array_map('intval', $pdo->query("
        SELECT DISTINCT s.chapel_id FROM schedules s
        WHERE s.chapel_id IS NOT NULL AND s.status IN ('pending', 'confirmed')
          AND COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) > NOW()
    ")->fetchAll(PDO::FETCH_COLUMN)));

    $packageId = $pdo->query("SELECT id FROM service_packages WHERE is_active = 1 ORDER BY base_price DESC LIMIT 1")->fetchColumn() ?: null;

    $insReservation = $pdo->prepare("
        INSERT INTO reservations (reservation_method, family_name, informant_relationship, informant_address, pickup_location, pickup_address,
            phone_number, deceased_name, deceased_first_name, deceased_middle_name, deceased_family_name, reservation_date, reservation_time,
            arrangement_type, contract_number, additional_notes, status, created_by, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'At-Need', ?, ?, 'confirmed', ?, NOW(), NOW())
    ");
    $insRegistry = $pdo->prepare("
        INSERT INTO deceased_registry (reservation_id, service_package_id, service_scope, registration_type, arrangement_type, contract_number,
            first_name, middle_name, last_name, age, gender, date_of_birth, date_of_death, time_of_death, place_of_death, cause_of_death,
            civil_status, nationality, religion, address, notes, created_by, created_at, updated_at,
            room_id, room_days, chapel_id, chapel_days, chapel_start, wake_start, wake_end,
            interment_location, interment_date, interment_time, informant_name, informant_relationship, informant_contact, informant_address,
            registry_status, pickup_datetime, pickup_location)
        VALUES (?, ?, 'chapel', 'full_service', 'At-Need', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Filipino', 'Roman Catholic', ?, ?, ?, NOW(), NOW(),
            ?, ?, ?, ?, ?, ?, ?, ?, ?, '09:00:00', ?, ?, ?, ?, 'complete', ?, ?)
    ");
    $insSchedule = $pdo->prepare("
        INSERT INTO schedules (user_id, reservation_id, chapel_id, role, date, client_name, status, time_in, is_extended,
            scheduled_start, scheduled_end, registry_id, created_at, updated_at)
        VALUES (?, ?, ?, '', ?, ?, 'confirmed', ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $insTime = $pdo->prepare("
        INSERT INTO chapel_time_records (reservation_id, user_type, user_name, time_in, purpose, notes, recorded_by, created_at, updated_at)
        VALUES (?, 'family', ?, ?, 'Wake / viewing check-in', ?, ?, NOW(), NOW())
    ");

    $report = [];
    foreach (demoCases() as $i => $c) {
        $room = $rooms[$c['room']] ?? null;
        if (!$room) { $report[] = "skip {$c['room']}: room not found"; continue; }
        if (isset($busy[(int)$room['id']])) { $report[] = "skip {$c['room']}: has a real active stay"; continue; }

        $start = $today->modify("{$c['start']} days")->setTime(...array_map('intval', explode(':', $c['time'])));
        $end = $start->modify('+' . (24 * $c['days']) . ' hours');               // 24-hour blocks, like the app
        // A check-in can't be in the future: rooms that "started today" were checked in by now.
        $timeIn = $c['in'] ? min($start, $now->modify('-5 minutes')) : null;
        $died = $today->modify("{$c['died']} days")->setTime(4 + $i, 15);
        $lastStayDay = $start->modify('+' . ($c['days'] - 1) . ' days');           // dashboard: start date + chapel_days - 1
        $interment = $lastStayDay->modify('+1 day');
        $code = DEMO_CONTRACT_PREFIX . $today->format('Ymd') . '-' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT);
        $fullName = "{$c['first']} {$c['middle']} {$c['last']}";

        $insReservation->execute([
            $i % 3 === 0 ? 'Call' : 'Walk-in', $c['informant'], $c['relationship'], $c['address'], $c['pickup'],
            $c['pickup'] === 'Home' ? $c['address'] : $c['place'], $c['phone'],
            $fullName, $c['first'], $c['middle'], $c['last'],
            $died->format('Y-m-d'), $died->modify('+2 hours')->format('H:i:s'),
            $code, DEMO_TAG . ' Demo data for the Chapel Status dashboard. Safe to delete.', $staffId,
        ]);
        $reservationId = (int)$pdo->lastInsertId();

        $insRegistry->execute([
            $reservationId, $packageId, $code,
            $c['first'], $c['middle'], $c['last'], $c['age'], $c['gender'],
            $died->modify("-{$c['age']} years")->modify('-' . (37 * ($i + 1)) . ' days')->format('Y-m-d'),
            $died->format('Y-m-d'), $died->format('H:i:s'), $c['place'], $c['cause'], $c['civil'],
            $c['address'], DEMO_TAG . ' Demo record — remove with tools/seed_chapel_demo.php?remove=1', $staffId,
            (int)$room['id'], $c['days'], (int)$room['id'], $c['days'],
            $start->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'),
            $c['cemetery'], $interment->format('Y-m-d'),
            $c['informant'], $c['relationship'], $c['phone'], $c['address'],
            $died->modify('+2 hours')->format('Y-m-d H:i:s'), $c['pickup'] === 'Home' ? $c['address'] : $c['place'],
        ]);
        $registryId = (int)$pdo->lastInsertId();

        $insSchedule->execute([
            $staffId, $reservationId, (int)$room['id'], $start->format('Y-m-d'), $c['informant'],
            $timeIn ? $timeIn->format('Y-m-d H:i:s') : null, !empty($c['extended']) ? 1 : 0,
            $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $registryId,
        ]);

        if ($timeIn) {
            $insTime->execute([$reservationId, $c['informant'], $timeIn->format('Y-m-d H:i:s'), DEMO_TAG . ' Family arrival for the wake', $staffId]);
        }
        $report[] = sprintf('%-20s %-8s %s → %s  %s', $c['room'], $timeIn ? 'in' : 'reserved',
            $start->format('M j g:i A'), $end->format('M j g:i A'), $fullName);
    }

    return $report;
}

// Who the demo rows are "created by".
$staffId = (int)($_SESSION['user_id'] ?? 0);
if (!$staffId) {
    $staffId = (int)$pdo->query("SELECT id FROM staff WHERE LOWER(role) = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
}

try {
    $pdo->beginTransaction();
    $removed = demoRemove($pdo);
    $report = $removeOnly ? [] : demoSeed($pdo, $staffId);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Chapel demo seed failed: ' . $e->getMessage());
    demoOut('FAILED — nothing was changed: ' . $e->getMessage());
    exit(1);
}

demoOut(sprintf('Removed old demo data: %d reservations, %d registry records, %d schedules, %d time records.',
    $removed['reservations'], $removed['registry'], $removed['schedules'], $removed['time_records']));
if ($removeOnly) {
    demoOut('Demo data removed.');
} else {
    demoOut('Seeded chapel demo (' . date('M j, Y g:i A') . '):');
    foreach ($report as $line) demoOut('  ' . $line);
    demoOut('Open the dashboard to see it. Remove with ' . ($isCli ? 'php tools/seed_chapel_demo.php --remove' : 'tools/seed_chapel_demo.php?remove=1'));
}
