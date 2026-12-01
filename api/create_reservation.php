<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';
require_once __DIR__ . '/../classes/Notification.php';
require_once __DIR__ . '/../includes/pickup_contract_schema.php';
require_once __DIR__ . '/../classes/BillingService.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Validate CSRF token
$token = $_POST['csrf_token'] ?? '';
if (!$user->validateCSRFToken($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

require_once __DIR__ . '/../includes/rbac.php';
requirePermission('reservations', 'create');

// Admin-Controlled access: only staff flagged by the Admin may create reservations
if (!$user->isAdmin()) {
    try {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT can_manage_reservations FROM staff WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        if (!(int)($stmt->fetchColumn() ?: 0)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to create reservations. Ask an Admin to enable this for your account.']);
            exit;
        }
    } catch (Throwable $e) { /* fail open if the column/table is missing */ }
}

// Required-field validation before reservation confirmation
$requiredFields = ['family_name', 'phone_number', 'deceased_first_name', 'deceased_family_name', 'pickup_location', 'pickup_address'];
foreach ($requiredFields as $field) {
    if (empty($_POST[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "Field $field is required"]);
        exit;
    }
}

// Extra format validation (email is optional, but must be valid when given)
$_POST['email'] = trim((string)($_POST['email'] ?? ''));
if ($_POST['email'] !== '' && !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid email address is required']);
    exit;
}
$phoneDigits = preg_replace('/\D/', '', $_POST['phone_number']);
if (strlen($phoneDigits) < 7) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid phone number is required']);
    exit;
}
// ── Pick-up contract validation (mirrors the client-side checks) ──
$pdo = Database::getInstance()->getConnection();
ensurePickupContractSchema($pdo);
ensureBillingSchema($pdo); // before the transaction: schema DDL would commit it
$contractSettings = getPickupContractSettings($pdo);

$pickupDateTime = DateTime::createFromFormat('!Y-m-d\TH:i', (string)($_POST['pickup_datetime'] ?? ''), new DateTimeZone('Asia/Manila'));
if (!$pickupDateTime || $pickupDateTime->format('Y-m-d\TH:i') !== ($_POST['pickup_datetime'] ?? '')) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid pick-up date and time is required']);
    exit;
}
if (!in_array($_POST['pickup_location'], ['Home', 'Hospital'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Choose a valid pick-up location']);
    exit;
}
if (($_POST['contract_agreed'] ?? '') !== '1') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'The informant must agree to the pick-up contract terms']);
    exit;
}
// ── Mileage-based retrieval fee: always recomputed here from the distance; the browser's fee is ignored ──
$distanceKm = 0.0;
if (($_POST['distance_km'] ?? '') !== '') {
    $distanceKm = parsePickupAmount($_POST['distance_km'], 2000);
    if ($distanceKm === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Enter a distance between 0 and 2,000 km (up to 2 decimals)']);
        exit;
    }
}
$pickupFee = computePickupFee($contractSettings, $distanceKm, ($_POST['round_trip'] ?? '') === '1');
$retrievalFee = $pickupFee['total'];

// Pinned pick-up point (Places search or map pin) — optional; both or neither, inside the Philippines' range.
$pickupLat = $pickupLng = null;
if (($_POST['pickup_lat'] ?? '') !== '' || ($_POST['pickup_lng'] ?? '') !== '') {
    $pickupLat = filter_var($_POST['pickup_lat'] ?? '', FILTER_VALIDATE_FLOAT);
    $pickupLng = filter_var($_POST['pickup_lng'] ?? '', FILTER_VALIDATE_FLOAT);
    if ($pickupLat === false || $pickupLng === false || $pickupLat < -90 || $pickupLat > 90 || $pickupLng < -180 || $pickupLng > 180) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'The pinned pick-up location is invalid. Pin it on the map again.']);
        exit;
    }
    $pickupLat = round($pickupLat, 7);
    $pickupLng = round($pickupLng, 7);
}
$addressDetails = trim((string)($_POST['address_details'] ?? ''));
if (mb_strlen($addressDetails) > 255) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Address details / landmark must be 255 characters or fewer.']);
    exit;
}

$witnessId = (int)($_POST['witness_staff_id'] ?? $_SESSION['user_id']);
$witnessStmt = $pdo->prepare("SELECT id FROM staff WHERE id = ? AND LOWER(status) = 'active'");
$witnessStmt->execute([$witnessId]);
if (!$witnessStmt->fetchColumn()) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Choose a valid staff member in charge']);
    exit;
}
$signatureData = (string)($_POST['signature_data'] ?? '');
if (!preg_match('/^data:image\/png;base64,/', $signatureData)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'The informant signature is required']);
    exit;
}

$reservation = new Reservation();

$deceasedNameParts = [
    trim($_POST['deceased_first_name']),
    trim($_POST['deceased_middle_name'] ?? ''),
    trim($_POST['deceased_family_name'])
];
$deceasedName = trim(implode(' ', array_filter($deceasedNameParts)));

// The reservation date/time IS the moment the slot is filed — the server sets
// it authoritatively (not the client) so it can't be backdated or edited later.
$serverDate = date('Y-m-d');
$serverTime = date('H:i:s');

// Checklist arrives as requirements_checklist[] (LGU / Pre-Need only) — store as JSON
$checklist = $_POST['requirements_checklist'] ?? [];
$requirementsChecklist = !empty($checklist) ? json_encode(array_values($checklist)) : null;

// Contract price comes in as a string from a number input — normalize to float or null
$contractPrice = null;
if (isset($_POST['contract_price']) && $_POST['contract_price'] !== '') {
    $contractPrice = (float)$_POST['contract_price'];
}

$data = [
    'family_name' => $_POST['family_name'],
    'phone_number' => $_POST['phone_number'],
    'email' => $_POST['email'] !== '' ? $_POST['email'] : null,
    'deceased_name' => $deceasedName,
    'deceased_first_name' => trim($_POST['deceased_first_name']),
    'deceased_middle_name' => trim($_POST['deceased_middle_name'] ?? ''),
    'deceased_family_name' => trim($_POST['deceased_family_name']),
    'reservation_date' => $serverDate,
    'reservation_time' => $serverTime,
    'service_type_id' => null,
    'additional_notes' => $_POST['additional_notes'] ?? '',
    'status' => 'pending',

    'reservation_method' => $_POST['reservation_method'] ?? null,
    'informant_relationship' => $_POST['informant_relationship'] ?? null,
    'informant_address' => $_POST['informant_address'] ?? null,
    'contact_number_2' => $_POST['contact_number_2'] ?? null,
    'pickup_location' => $_POST['pickup_location'],
    'pickup_address' => $_POST['pickup_address'],
    'driver_id' => !empty($_POST['driver_id']) ? (int)$_POST['driver_id'] : null,
    'helper_id' => !empty($_POST['helper_id']) ? (int)$_POST['helper_id'] : null
];

// Reservation + contract are saved in ONE transaction. Reservation::create goes
// through DataStore, which shares this same PDO connection.
$signaturePath = null;
$newId = false;
try {
    $pdo->beginTransaction();
    $newId = $reservation->create($data);
    if ($newId === false) {
        throw new RuntimeException('Reservation insert failed');
    }

    $signaturePath = savePickupSignature($signatureData, $newId);
    if ($signaturePath === null) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'The signature must be a PNG image under 500 KB']);
        exit;
    }

    $pdo->prepare("
        INSERT INTO pickup_contracts
            (reservation_id, pickup_datetime, pickup_location, retrieval_fee, terms_snapshot,
             signature_path, agreed_at, witness_staff_id, fee_status,
             distance_km, round_trip, base_fee, included_km, rate_per_km, min_charge, computed_fee, fee_overridden,
             pickup_lat, pickup_lng, address_details, contract_version_id)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, 'pending', ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
    ")->execute([
        $newId,
        $pickupDateTime->format('Y-m-d H:i:s'),
        $data['pickup_location'] . ' — ' . $data['pickup_address'],
        $retrievalFee,
        renderPickupContractTerms($contractSettings['terms'], $retrievalFee),
        $signaturePath,
        $witnessId,
        $pickupFee['distance_km'],
        $pickupFee['round_trip'] ? 1 : 0,
        $pickupFee['base_fee'],
        $pickupFee['included_km'],
        $pickupFee['rate_per_km'],
        $pickupFee['min_charge'],
        $pickupFee['total'],
        $pickupLat,
        $pickupLng,
        $addressDetails !== '' ? $addressDetails : null,
        $contractSettings['version_id'] ?? null,
    ]);
    // Open the case's billing account; the retrieval fee shows as pending until the contract is resolved.
    (new BillingService($pdo))->onPickupContractCreated($newId, (int)$pdo->lastInsertId(), $retrievalFee);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($signaturePath) @unlink(__DIR__ . '/../' . $signaturePath);
    error_log('Create reservation + contract error: ' . $e->getMessage());
    $newId = false;
}

if ($newId !== false) {
    // ── Log activity ──
    try {
        $db   = Database::getInstance()->getConnection();
        $dateFormatted = date('M j, Y', strtotime($data['reservation_date']));
        $pickupLabel = $data['pickup_location'] . ' — ' . $data['pickup_address'];
        $desc = "Created new reservation for {$data['family_name']} — Pick-up: {$pickupLabel} on {$dateFormatted}";

        $logStmt = $db->prepare("
            INSERT INTO activities (staff_id, activity_type, description, created_at)
            VALUES (?, 'reservation', ?, NOW())
        ");
        $logStmt->execute([$_SESSION['user_id'], $desc]);

        // ── New reservation alert (Admin-Controlled Reservation Notification) ──
        $notification = new Notification();
        $notification->notifyOptedInStaff(
            'reservation',
            'New reservation: ' . $data['family_name'],
            $desc,
            $newId
        );
    } catch (Throwable $e) { /* silently skip logging/notification */ }

    $created = $reservation->getById($newId);
    echo json_encode(['success' => true, 'message' => 'Reservation created successfully', 'reservation' => $created]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to create reservation']);
}