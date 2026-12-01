<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Activity.php';
require_once __DIR__ . '/../includes/pickup_contract_schema.php';
require_once __DIR__ . '/../classes/BillingService.php';

header('Content-Type: application/json');

function pickupJson($status, $payload) {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

$user = new User();
if (!$user->isLoggedIn()) {
    pickupJson(401, ['success' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pickupJson(405, ['success' => false, 'message' => 'Method not allowed']);
}
if (!$user->validateCSRFToken($_POST['csrf_token'] ?? '')) {
    pickupJson(403, ['success' => false, 'message' => 'Invalid CSRF token']);
}

$pdo = Database::getInstance()->getConnection();
ensurePickupContractSchema($pdo);
ensureBillingSchema($pdo); // before any transaction

$action  = (string)($_POST['action'] ?? '');
$staffId = (int)$_SESSION['user_id'];
$isManager = $user->isAdmin() || $user->isHeadManager();

// Per-user permissions on top of the role checks below.
require_once __DIR__ . '/../includes/rbac.php';
if ($action === 'save_settings') {
    requirePermission('pickup_contract_settings', 'edit');
} elseif ($action === 'cancel') {
    requirePermission('reservations', 'delete');
} else { // mark_picked_up, continue
    requirePermission('reservations', 'edit');
}

// ── Settings (fee + terms) — Admin / Head Manager only ─────────────────
if ($action === 'save_settings') {
    if (!$isManager) {
        pickupJson(403, ['success' => false, 'message' => 'Only an Admin or Head Manager can change contract settings.']);
    }
    // Legacy JSON endpoint; the settings page now posts to itself. Same validation + versioned save.
    [$clean, $errors] = validatePickupContractInput([
        'flat_fee' => $_POST['retrieval_fee'] ?? '', 'included_km' => $_POST['included_km'] ?? '',
        'excess_rate' => $_POST['rate_per_km'] ?? '', 'minimum_charge' => $_POST['min_charge'] ?? '',
        'round_trip_default' => ($_POST['round_trip_default'] ?? '') === '1', 'terms' => $_POST['contract_terms'] ?? '',
    ]);
    if ($errors) {
        pickupJson(400, ['success' => false, 'message' => reset($errors), 'errors' => $errors]);
    }
    $versionNo = savePickupContractVersion($pdo, $clean, $staffId);
    Activity::log('settings', 'Saved pick-up contract v' . $versionNo);
    pickupJson(200, ['success' => true, 'message' => 'Saved as version ' . $versionNo . '.', 'version_no' => $versionNo]);
}

$reservationId = (int)($_POST['reservation_id'] ?? 0);
if ($reservationId < 1) {
    pickupJson(400, ['success' => false, 'message' => 'Reservation ID is required']);
}

if (in_array($action, ['cancel', 'continue'], true) && !$isManager) {
    pickupJson(403, ['success' => false, 'message' => 'Only an Admin or Head Manager can cancel or continue a reservation.']);
}
if ($action === 'mark_picked_up' && !$isManager) {
    $permStmt = $pdo->prepare("SELECT can_manage_reservations FROM staff WHERE id = ?");
    $permStmt->execute([$staffId]);
    if (!(int)($permStmt->fetchColumn() ?: 0)) {
        pickupJson(403, ['success' => false, 'message' => 'You do not have permission to update reservations.']);
    }
}
if (!in_array($action, ['mark_picked_up', 'cancel', 'continue'], true)) {
    pickupJson(400, ['success' => false, 'message' => 'Unknown action']);
}

function logReservationStatus(PDO $pdo, $reservationId, $old, $new, $staffId, $note, $field = 'status') {
    $pdo->prepare("
        INSERT INTO reservation_history (reservation_id, field_name, old_value, new_value, changed_by, change_note, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ")->execute([$reservationId, $field, $old, $new, $staffId, $note]);
}

try {
    $pdo->beginTransaction();

    // Lock the reservation and its contract so two staff can't resolve the same fee at once.
    $resStmt = $pdo->prepare("SELECT * FROM reservations WHERE id = ? FOR UPDATE");
    $resStmt->execute([$reservationId]);
    $res = $resStmt->fetch(PDO::FETCH_ASSOC);
    $conStmt = $pdo->prepare("SELECT * FROM pickup_contracts WHERE reservation_id = ? FOR UPDATE");
    $conStmt->execute([$reservationId]);
    $contract = $conStmt->fetch(PDO::FETCH_ASSOC);

    if (!$res || !$contract) {
        $pdo->rollBack();
        pickupJson(404, ['success' => false, 'message' => 'Reservation or pick-up contract not found']);
    }
    // Idempotent continue: a double click or a refresh after success returns the same registry
    // instead of an error, and never resolves the fee or inserts a registry row a second time.
    if ($action === 'continue' && $contract['fee_status'] === 'waived' && !empty($contract['registry_id'])) {
        $pdo->rollBack();
        pickupJson(200, [
            'success' => true,
            'message' => 'Already moved to Deceased Registry.',
            'registry_id' => (int)$contract['registry_id'],
            'redirect' => 'deceased_registry.php?id=' . (int)$contract['registry_id'] . '&from=pickup',
        ]);
    }

    // Idempotent cancel & charge: a second click (or a retry after success) goes to the bill that was
    // already created instead of failing or creating another one.
    if ($action === 'cancel' && $contract['fee_status'] === 'charged' && !empty($contract['billing_id'])) {
        $pdo->rollBack();
        pickupJson(200, [
            'success' => true,
            'message' => 'Already cancelled. Opening the retrieval fee bill.',
            'billing_id' => (int)$contract['billing_id'],
            'redirect' => 'billing.php?soa=' . (int)$contract['billing_id'],
        ]);
    }

    $currentStatus = strtolower((string)$res['status']);
    if (in_array($currentStatus, ['cancelled', 'completed'], true) || $contract['fee_status'] !== 'pending') {
        $pdo->rollBack();
        pickupJson(409, ['success' => false, 'message' => 'This contract has already been resolved and cannot be changed again.']);
    }

    $deceased = trim((string)($res['deceased_name'] ?? '')) ?: trim((string)$res['family_name']);

    if ($action === 'mark_picked_up') {
        if ((int)$contract['picked_up'] === 1) {
            $pdo->rollBack();
            pickupJson(409, ['success' => false, 'message' => 'This deceased is already marked as picked up.']);
        }
        $pdo->prepare("UPDATE pickup_contracts SET picked_up = 1 WHERE id = ?")->execute([$contract['id']]);
        logReservationStatus($pdo, $reservationId, 'No', 'Yes', $staffId, 'Marked as picked up', 'picked up');
        $pdo->commit();
        Activity::log('reservation', "Marked {$deceased} (reservation #{$reservationId}) as picked up");
        pickupJson(200, ['success' => true, 'message' => 'Marked as picked up.']);
    }

    if ($action === 'cancel') {
        $reason = trim((string)($_POST['cancel_reason'] ?? ''));
        $pickedUp = (int)$contract['picked_up'] === 1;
        if ($pickedUp && ($reason === '' || strlen($reason) > 2000)) {
            $pdo->rollBack();
            pickupJson(400, ['success' => false, 'message' => 'A reason for cancellation is required (max 2,000 characters).']);
        }

        // The case's billing account: after pick-up the pending fee becomes a real charge;
        // before pick-up the fee line is voided and the account is cancelled.
        $billing = new BillingService($pdo, $staffId);
        $billingId = $pickedUp
            ? $billing->onPickupCharged($reservationId, (int)$contract['id'], (float)$contract['retrieval_fee'])
            : $billing->onPickupCancelledNoFee($reservationId, (int)$contract['id']);

        $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?")->execute([$reservationId]);
        $pdo->prepare("
            UPDATE pickup_contracts
            SET fee_status = ?, fee_resolved_at = NOW(), fee_resolved_by = ?, cancel_reason = ?,
                billing_id = ?, fee_note = ?
            WHERE id = ?
        ")->execute([
            $pickedUp ? 'charged' : 'none',
            $staffId,
            $reason !== '' ? $reason : null,
            $pickedUp ? $billingId : null,
            $pickedUp ? 'Charged – cancelled after pick-up' : 'No fee – cancelled before pick-up',
            $contract['id'],
        ]);
        logReservationStatus($pdo, $reservationId, $res['status'], 'cancelled', $staffId,
            $pickedUp ? 'Cancelled after pick-up — retrieval fee charged' : 'Cancelled before pick-up — no fee');
        $pdo->commit();

        Activity::log('reservation', $pickedUp
            ? "Cancelled reservation #{$reservationId} ({$deceased}) after pick-up — retrieval fee " . formatPeso($contract['retrieval_fee']) . " billed (SOA-" . str_pad($billingId, 6, '0', STR_PAD_LEFT) . ")"
            : "Cancelled reservation #{$reservationId} ({$deceased}) before pick-up — no fee");
        // Only reached after commit. Charged → open the new unpaid bill; no fee → stay on reservations.
        pickupJson(200, [
            'success' => true,
            'message' => $pickedUp ? 'Reservation cancelled. Retrieval fee bill created.' : 'Reservation cancelled. No fee charged.',
            'billing_id' => $billingId,
            'redirect' => $pickedUp ? 'billing.php?soa=' . (int)$billingId : null,
        ]);
    }

    // ── continue ──
    if ((int)$contract['picked_up'] !== 1) {
        $pdo->rollBack();
        pickupJson(409, ['success' => false, 'message' => 'Mark the deceased as picked up before continuing to services.']);
    }
    $first = trim((string)($res['deceased_first_name'] ?? ''));
    $last  = trim((string)($res['deceased_family_name'] ?? ''));
    if ($first === '' || $last === '') {
        $pdo->rollBack();
        pickupJson(400, ['success' => false, 'message' => 'The reservation is missing the deceased first or family name.']);
    }

    // Reuse a registry row someone already created for this reservation (locked so a parallel
    // request can't insert one between this check and the INSERT below).
    $existingStmt = $pdo->prepare("SELECT id FROM deceased_registry WHERE reservation_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $existingStmt->execute([$reservationId]);
    $registryId = (int)($existingStmt->fetchColumn() ?: 0);

    if ($registryId === 0) {
        // Copy only what the reservation already holds; service scope, chapel, date of death etc.
        // stay NULL for staff to complete in the registry form.
        $pdo->prepare("
            INSERT INTO deceased_registry
                (reservation_id, first_name, middle_name, last_name, suffix,
                 informant_name, informant_relationship, informant_contact, informant_address,
                 pickup_datetime, pickup_location, registry_status, notes, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'incomplete', ?, ?, NOW())
        ")->execute([
            $reservationId,
            $first,
            trim((string)($res['deceased_middle_name'] ?? '')) ?: null,
            $last,
            null, // reservations have no suffix field
            $res['family_name'],
            mb_substr((string)($res['informant_relationship'] ?? ''), 0, 30) ?: null,
            $res['phone_number'],
            $res['informant_address'] ?? null,
            $contract['pickup_datetime'],
            $contract['pickup_location'],
            'Transferred from pick-up contract #' . (int)$contract['id'] . ' (continued with services).',
            $staffId,
        ]);
        $registryId = (int)$pdo->lastInsertId();
    }

    $pdo->prepare("UPDATE reservations SET status = 'completed' WHERE id = ?")->execute([$reservationId]);
    $pdo->prepare("
        UPDATE pickup_contracts
        SET fee_status = 'waived', fee_resolved_at = NOW(), fee_resolved_by = ?,
            fee_note = 'Waived – continued with services', registry_id = ?
        WHERE id = ?
    ")->execute([$staffId, $registryId, $contract['id']]);
    logReservationStatus($pdo, $reservationId, $res['status'], 'completed', $staffId, 'Continued with services — retrieval fee waived');
    // Billing: the fee line stays on the account as waived (₱0), and the account is linked to the registry record.
    $billingAccountId = (new BillingService($pdo, $staffId))
        ->onPickupWaived($reservationId, (int)$contract['id'], (float)$contract['retrieval_fee'], $registryId);
    $pdo->prepare('UPDATE pickup_contracts SET billing_id = ? WHERE id = ?')->execute([$billingAccountId, $contract['id']]);
    $pdo->commit();

    Activity::log('reservation', "Continued reservation #{$reservationId} ({$deceased}) to services — retrieval fee waived, registry #{$registryId} created");
    pickupJson(200, [
        'success' => true,
        'message' => 'Moved to Deceased Registry',
        'registry_id' => $registryId,
        'redirect' => 'deceased_registry.php?id=' . $registryId . '&from=pickup',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('pickup_contract action error: ' . $e->getMessage());
    pickupJson(500, ['success' => false, 'message' => 'Server error — nothing was changed.']);
}
