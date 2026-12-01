<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';
require_once __DIR__ . '/../classes/Notification.php';
require_once __DIR__ . '/../classes/Activity.php';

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

$id = $_POST['id'] ?? null;
if (!$id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Reservation ID is required']);
    exit;
}

// Validate CSRF token
$token = $_POST['csrf_token'] ?? '';
if (!$user->validateCSRFToken($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

$isAdmin = $user->isAdmin();
$isHeadManager = $user->isHeadManager();
$staffId = $_SESSION['user_id'];

// Admin-Controlled access: does this staff member have edit rights at all?
$canManage = $isAdmin || $isHeadManager;
if (!$canManage) {
    try {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT can_manage_reservations FROM staff WHERE id = ?");
        $stmt->execute([$staffId]);
        $canManage = (bool)(int)($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        error_log('Reservation permission lookup failed: ' . $e->getMessage());
        $canManage = false;
    }
}
if (!$canManage) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'You do not have permission to edit reservations. Ask an Admin to enable this for your account.']);
    exit;
}

$reservation = new Reservation();
$existing = $reservation->getById($id);
if (!$existing) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Reservation not found']);
    exit;
}

// Reservations with a pick-up contract must be cancelled/continued through
// api/pickup_contract.php so the retrieval fee is charged or waived exactly once.
$requestedStatusLower = strtolower(trim((string)($_POST['status'] ?? '')));
if (in_array($requestedStatusLower, ['cancelled', 'completed'], true)
    && $requestedStatusLower !== strtolower((string)$existing['status'])) {
    $contractStmt = Database::getInstance()->getConnection()->prepare("SELECT fee_status FROM pickup_contracts WHERE reservation_id = ?");
    try {
        $contractStmt->execute([(int)$id]);
        $hasContract = $contractStmt->fetchColumn() !== false;
    } catch (Throwable $e) {
        $hasContract = false; // table not created yet
    }
    if ($hasContract) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'This reservation has a pick-up contract. Use "Cancel" or "Continue to Services" so the retrieval fee is handled correctly.'
        ]);
        exit;
    }
}

if ($requestedStatusLower === 'completed'
    && !$reservation->isBillingPaidForReservation($id)) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'This reservation can only be marked completed after all linked billing accounts are fully paid.'
    ]);
    exit;
}

// ── 30-Minute Schedule Lockout Policy ───────────────────────────────────
// Within 30 minutes of the scheduled service (or after it has started),
// edits/cancellations must be approved by an Admin instead of applying
// immediately. Admins may still make direct changes (with a logged note).
$locked = $reservation->isLocked($id);

$isStatusOnly = isset($_POST['status_only']) && $_POST['status_only'] === 'true';
$requestedStatus = $_POST['status'] ?? null;
$isCancelAttempt = $isStatusOnly && $requestedStatus === 'cancelled';

// Per-user permissions: cancelling a reservation is its "delete"; everything else is an edit.
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('reservations', 'edit');
if ($isCancelAttempt || $requestedStatusLower === 'cancelled') {
    requirePermission('reservations', 'delete');
}

/** Build the full reservation field set from POST, falling back to existing values.
 *  reservation_date/reservation_time are the moment the slot was originally
 *  reserved — fixed at creation, never changeable via edit (client input for
 *  these two fields is ignored on purpose). */
function buildFullReservationData($existing) {
    $checklist = $_POST['requirements_checklist'] ?? null;
    if ($checklist !== null) {
        $requirementsChecklist = !empty($checklist) ? json_encode(array_values($checklist)) : null;
    } else {
        $requirementsChecklist = $existing['requirements_checklist'] ?? null;
    }

    $contractPrice = $existing['contract_price'] ?? null;
    if (isset($_POST['contract_price'])) {
        $contractPrice = $_POST['contract_price'] !== '' ? (float)$_POST['contract_price'] : null;
    }

    return [
        'family_name' => $_POST['family_name'] ?? $existing['family_name'],
        'phone_number' => $_POST['phone_number'] ?? $existing['phone_number'],
        'email' => $_POST['email'] ?? $existing['email'],
        'deceased_name' => trim(implode(' ', array_filter([
            trim($_POST['deceased_first_name'] ?? $existing['deceased_first_name'] ?? ''),
            trim($_POST['deceased_middle_name'] ?? $existing['deceased_middle_name'] ?? ''),
            trim($_POST['deceased_family_name'] ?? $existing['deceased_family_name'] ?? '')
        ]))),
        'deceased_first_name' => $_POST['deceased_first_name'] ?? ($existing['deceased_first_name'] ?? ''),
        'deceased_middle_name' => $_POST['deceased_middle_name'] ?? ($existing['deceased_middle_name'] ?? ''),
        'deceased_family_name' => $_POST['deceased_family_name'] ?? ($existing['deceased_family_name'] ?? ''),
        'reservation_date' => $existing['reservation_date'],
        'reservation_time' => $existing['reservation_time'],
        'service_type_id' => $existing['service_type_id'] ?? null,
        'additional_notes' => $_POST['additional_notes'] ?? $existing['additional_notes'],
        'status' => $_POST['status'] ?? $existing['status'],

        'reservation_method' => $_POST['reservation_method'] ?? $existing['reservation_method'] ?? null,
        'informant_relationship' => $_POST['informant_relationship'] ?? $existing['informant_relationship'] ?? null,
        'informant_address' => $_POST['informant_address'] ?? $existing['informant_address'] ?? null,
        'contact_number_2' => $_POST['contact_number_2'] ?? $existing['contact_number_2'] ?? null,
        'pickup_location' => $_POST['pickup_location'] ?? $existing['pickup_location'] ?? null,
        'pickup_address' => $_POST['pickup_address'] ?? $existing['pickup_address'] ?? null,
        'arrangement_type' => $existing['arrangement_type'] ?? null,
        'casket_type' => $_POST['casket_type'] ?? $existing['casket_type'] ?? null,
        'contract_number' => $_POST['contract_number'] ?? $existing['contract_number'] ?? null,
        'contract_price' => $contractPrice,
        'lgu_type' => $_POST['lgu_type'] ?? $existing['lgu_type'] ?? null,
        'upgrade_to' => $_POST['upgrade_to'] ?? $existing['upgrade_to'] ?? null,
        'requirements_checklist' => $requirementsChecklist,
        'splpi_lpa_number' => $_POST['splpi_lpa_number'] ?? $existing['splpi_lpa_number'] ?? null,
        'plan_holder_name' => $_POST['plan_holder_name'] ?? $existing['plan_holder_name'] ?? null,
        'plan_holder_dob' => $_POST['plan_holder_dob'] ?? $existing['plan_holder_dob'] ?? null,
        'plan_type' => $_POST['plan_type'] ?? $existing['plan_type'] ?? null,
        'driver_id' => array_key_exists('driver_id', $_POST) ? (!empty($_POST['driver_id']) ? (int)$_POST['driver_id'] : null) : ($existing['driver_id'] ?? null),
        'helper_id' => array_key_exists('helper_id', $_POST) ? (!empty($_POST['helper_id']) ? (int)$_POST['helper_id'] : null) : ($existing['helper_id'] ?? null),
    ];
}

if ($user->isOfficeStaff() || ($locked && !$isAdmin)) {
    // Queue the change instead of applying it directly
    if ($isStatusOnly) {
        $changes = ['status' => $requestedStatus];
        $type = $isCancelAttempt ? 'cancel' : 'update';
    } else {
        $changes = buildFullReservationData($existing);
        $type = 'update';
    }

    $approvalReason = $user->isOfficeStaff()
        ? ($user->isStaff() ? 'Staff' : 'Administrative staff') . ' changes require Admin or Head Manager approval'
        : 'Requested within the 30-minute schedule lockout window';
    $requestId = $reservation->createChangeRequest(
        $id,
        $staffId,
        $type,
        $changes,
        $approvalReason
    );

    if ($requestId) {
        Activity::log('reservation', "Requested a {$type} on reservation #{$id} — pending Admin or Head Manager approval");

        // Alert admins about the pending approval
        try {
            $notification = new Notification();
            $notification->notifyOptedInStaff(
                'approval',
                'Reservation change needs approval',
                "A {$type} request for {$existing['family_name']}'s reservation needs approval.",
                $id
            );
        } catch (Throwable $e) { /* skip */ }

        echo json_encode([
            'success' => true,
            'pending_approval' => true,
            'message' => 'Your reservation change was submitted for Admin or Head Manager approval instead of applying immediately.'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to submit change request']);
    }
    exit;
}

// ── Not locked, or an Admin override — apply directly ───────────────────
$note = ($locked && $isAdmin) ? 'Admin override within 30-minute lockout window' : null;

if ($isStatusOnly) {
    if (!$requestedStatus) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Status is required']);
        exit;
    }

    if ($reservation->updateStatus($id, $requestedStatus, $staffId, $note)) {
        Activity::log('reservation', "Updated reservation #{$id} status to {$requestedStatus}" . ($note ? " ({$note})" : ''));
        echo json_encode(['success' => true, 'message' => 'Status updated successfully']);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to update status']);
    }
    exit;
}

// Full update
$data = buildFullReservationData($existing);

// Required-field validation before reservation confirmation
foreach (['family_name', 'phone_number', 'deceased_first_name', 'deceased_family_name', 'pickup_location', 'pickup_address', 'reservation_date', 'reservation_time', 'status'] as $field) {
    if ($data[$field] === null || $data[$field] === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "Field $field is required"]);
        exit;
    }
}
// Email is optional, but must be valid when given.
$data['email'] = trim((string)($data['email'] ?? '')) ?: null;
if ($data['email'] !== null && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid email address is required']);
    exit;
}
if ($reservation->update($id, $data, $staffId, $note)) {
    Activity::log('reservation', "Updated reservation #{$id} for {$data['family_name']}" . ($note ? " ({$note})" : ''));

    try {
        $notification = new Notification();
        $notification->notifyOptedInStaff(
            'reservation',
            'Reservation updated: ' . $data['family_name'],
            "Reservation details for {$data['family_name']} were updated.",
            $id
        );
    } catch (Throwable $e) { /* skip */ }

    echo json_encode(['success' => true, 'message' => 'Reservation updated successfully']);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update reservation']);
}
