<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';
require_once __DIR__ . '/../includes/equipment_tracking.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$canManageMovements = $user->isAdmin() || $user->isHeadManager() || $user->isOfficeStaff();
$db = Database::getInstance()->getConnection();
ensureEquipmentMovementTable($db);
$drivers = $db->query("
    SELECT id, full_name
    FROM staff
    WHERE role = 'driver' AND (status = 'active' OR status IS NULL)
    ORDER BY full_name
")->fetchAll(PDO::FETCH_ASSOC);
$helpers = $db->query("
    SELECT id, full_name
    FROM staff
    WHERE role = 'helper' AND (status = 'active' OR status IS NULL)
    ORDER BY full_name
")->fetchAll(PDO::FETCH_ASSOC);
$activeStaff = getActiveEquipmentStaff($db);
$branchAddress = getBranchAddress($db);
$canEditBranchAddress = $user->isAdmin() || $user->isHeadManager();
$currentStaffName = 'Logged-in staff member';
$currentStaffId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($currentStaffId) {
    $currentStaffStmt = $db->prepare('SELECT full_name FROM staff WHERE id = ?');
    $currentStaffStmt->execute([$currentStaffId]);
    $currentStaffName = (string)($currentStaffStmt->fetchColumn() ?: $currentStaffName);
}
$inspectionBatchToken = bin2hex(random_bytes(16));
$error = '';
$success = '';
$postTab = (string)($_POST['tab'] ?? '');
$postTab = in_array($postTab, ['active', 'history'], true) ? $postTab : 'active';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $registryId = filter_var($_POST['registry_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = (string)($_POST['action'] ?? '');
    // Release, return, pick-up assignment and condition recovery all change existing movements.
    requirePermission('equipment_movements', 'edit');
    $transitions = [
        'in_use' => ['from' => 'released', 'to' => 'in_use'],
    ];

    if (!$user->validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid CSRF token.';
    } elseif ($action === 'save_branch_address') {
        // Chapel street address used for chapel-room locations (app_settings 'branch_address').
        if (!$canEditBranchAddress) {
            $error = 'Only an Admin or Head Manager can change the chapel address.';
        } else {
            $addressInput = $_POST['branch_address'] ?? '';
            saveBranchAddress($db, is_scalar($addressInput) ? (string)$addressInput : '', (int)($_SESSION['user_id'] ?? 0));
            $branchAddress = getBranchAddress($db);
            $success = 'Chapel address saved.';
        }
    } elseif (!$canManageMovements) {
        $error = 'You do not have permission to update equipment movements.';
    } elseif (!$registryId || (!isset($transitions[$action]) && !in_array($action, ['return', 'release', 'for_return', 'assign_return_pickup', 'recover_condition', 'change_handler', 'change_location'], true))) {
        $error = 'Invalid equipment movement action.';
    } else {
        try {
            $db->beginTransaction();
            $movementStmt = $db->prepare("
                SELECT em.id, em.status, em.quantity, em.inventory_id,
                       i.item_name, i.item_type
                FROM equipment_movements em
                JOIN inventory_items i ON i.id = em.inventory_id AND i.item_type = 'equipment'
                JOIN deceased_service_equipment dse
                  ON dse.deceased_registry_id = em.deceased_registry_id
                 AND dse.inventory_id = em.inventory_id
                WHERE em.deceased_registry_id = ?
                  AND em.service_scope IN ('chapel', 'home')
                ORDER BY em.inventory_id, em.id
                FOR UPDATE
            ");
            $movementStmt->execute([$registryId]);
            $transactionMovements = $movementStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$transactionMovements) {
                throw new RuntimeException('No package-assigned equipment movements were found for this transaction.');
            }

            $loggedInStaffId = (int)($_SESSION['user_id'] ?? 0) ?: null;

            if ($action === 'change_handler') {
                $handlerInput = $_POST['handled_by'] ?? '';
                $newHandlerId = null;
                if (is_scalar($handlerInput) && $handlerInput !== '') {
                    $newHandlerId = filter_var($handlerInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    $activeCheck = $db->prepare("SELECT id FROM staff WHERE id = ? AND (status = 'active' OR status IS NULL)");
                    $activeCheck->execute([$newHandlerId ?: 0]);
                    if (!$newHandlerId || !$activeCheck->fetchColumn()) {
                        throw new RuntimeException('Select an active staff member.');
                    }
                }
                $oldHandlerStmt = $db->prepare('SELECT handled_by FROM deceased_registry WHERE id = ? FOR UPDATE');
                $oldHandlerStmt->execute([$registryId]);
                if ((int)$oldHandlerStmt->fetchColumn() === (int)$newHandlerId) {
                    throw new RuntimeException('That staff member is already the handler.');
                }
                $db->prepare('UPDATE deceased_registry SET handled_by = ? WHERE id = ?')->execute([$newHandlerId ?: null, $registryId]);
                logEquipmentHandlerChange($db, $registryId, (int)$newHandlerId, $loggedInStaffId);
                $success = 'Handler updated.';
            } elseif ($action === 'change_location') {
                // Override the location from the interment record, or go back to it ("record").
                // The server re-reads the record; only the override values come from the form.
                $db->prepare('SELECT id FROM deceased_registry WHERE id = ? FOR UPDATE')->execute([$registryId]);
                $before = resolveEquipmentLocation($db, $registryId);
                $mode = (string)($_POST['location_mode'] ?? '');
                $str = static function ($key, $max) {
                    $v = $_POST[$key] ?? '';
                    return is_scalar($v) ? mb_substr(trim((string)$v), 0, $max) : '';
                };
                if ($mode === 'record') {
                    if (!$before['source']['type']) {
                        throw new RuntimeException('The interment record has no wake/interment location. Set it in the Deceased Registry first.');
                    }
                    $newName = null;
                    $newAddress = null;
                } elseif ($mode === 'room') {
                    $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    $roomStmt = $db->prepare("SELECT name FROM chapels WHERE id = ? AND LOWER(room_status) = 'active' AND room_type <> 'holding'");
                    $roomStmt->execute([$roomId ?: 0]);
                    $roomName = $roomStmt->fetchColumn();
                    if ($roomName === false) {
                        throw new RuntimeException('Select an active room.');
                    }
                    $newName = mb_substr((string)$roomName, 0, 150);
                    $newAddress = $branchAddress !== '' ? $branchAddress : null;
                } elseif ($mode === 'other') {
                    $newName = $str('place_name', 150);
                    $newAddress = $str('address', 255);
                    if ($newAddress === '') {
                        throw new RuntimeException('Enter the address of the venue.');
                    }
                    $newName = $newName !== '' ? $newName : null;
                } else {
                    throw new RuntimeException('Choose where the equipment is.');
                }
                $db->prepare('UPDATE deceased_registry SET location_name = ?, location_address = ? WHERE id = ?')
                    ->execute([$newName, $newAddress, $registryId]);
                $after = resolveEquipmentLocation($db, $registryId);
                $fromLabel = equipmentLocationLabel($before);
                $toLabel = equipmentLocationLabel($after);
                if ($fromLabel === $toLabel && $before['from_record'] === $after['from_record']) {
                    throw new RuntimeException('The location is unchanged.');
                }
                $status = currentEquipmentStatus($db, $registryId);
                if ($status !== null) {
                    logEquipmentStatus($db, $registryId, $status, $loggedInStaffId,
                        'Location changed from ' . $fromLabel . ' to ' . $toLabel);
                }
                $success = $mode === 'record' ? 'Location reset to the interment record.' : 'Location updated.';
            } elseif ($action === 'recover_condition') {
                $inspectionInput = $_POST['inspection_id'] ?? null;
                $quantityInput = $_POST['quantity'] ?? null;
                $conditionInput = $_POST['recovery_condition'] ?? '';
                $remarksInput = $_POST['remarks'] ?? '';
                $inspectionId = is_scalar($inspectionInput)
                    ? filter_var($inspectionInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                $recoverQuantity = is_scalar($quantityInput)
                    ? filter_var($quantityInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                if (!$inspectionId || !$recoverQuantity || !is_string($conditionInput) || !is_string($remarksInput)) {
                    throw new RuntimeException('Enter a valid equipment recovery quantity and condition.');
                }
                if (!in_array($conditionInput, ['good', 'damaged', 'not_working'], true)) {
                    throw new RuntimeException('Select the inspected condition of the recovered equipment.');
                }
                $recoveryRemarks = trim($remarksInput);
                if (in_array($conditionInput, ['damaged', 'not_working'], true) && $recoveryRemarks === '') {
                    throw new RuntimeException('Remarks are required when recovered equipment is damaged or not working.');
                }
                if (strlen($recoveryRemarks) > 4000) {
                    throw new RuntimeException('Recovery remarks cannot exceed 4000 characters.');
                }

                $inspectionStmt = $db->prepare("
                    SELECT eri.id, eri.returned_quantity, eri.condition_status,
                           em.deceased_registry_id, em.inventory_id, i.item_name, i.quantity AS available_quantity
                    FROM equipment_return_inspections eri
                    JOIN equipment_movements em ON em.id = eri.movement_id
                    JOIN inventory_items i ON i.id = em.inventory_id AND i.item_type = 'equipment'
                    WHERE eri.id = ? AND em.deceased_registry_id = ?
                    FOR UPDATE
                ");
                $inspectionStmt->execute([$inspectionId, $registryId]);
                $inspection = $inspectionStmt->fetch(PDO::FETCH_ASSOC);
                if (!$inspection || !in_array($inspection['condition_status'], ['damaged', 'not_working', 'missing'], true)) {
                    throw new RuntimeException('Only previously damaged, defective, or missing equipment can be recorded as recovered.');
                }

                $recoveredStmt = $db->prepare("
                    SELECT COALESCE(SUM(recovered_quantity), 0)
                    FROM equipment_condition_recoveries
                    WHERE inspection_id = ?
                ");
                $recoveredStmt->execute([$inspectionId]);
                $alreadyRecovered = (int)$recoveredStmt->fetchColumn();
                $remainingRecoverable = (int)$inspection['returned_quantity'] - $alreadyRecovered;
                if ($recoverQuantity > $remainingRecoverable) {
                    throw new RuntimeException('Recovery quantity exceeds the unresolved quantity for this inspection.');
                }

                $recoveryInsert = $db->prepare("
                    INSERT INTO equipment_condition_recoveries
                        (inspection_id, recovered_quantity, recovery_condition, remarks, resolved_by, resolved_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $recoveryInsert->execute([
                    $inspectionId,
                    $recoverQuantity,
                    $conditionInput,
                    $recoveryRemarks !== '' ? $recoveryRemarks : null,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                ]);
                $recoveryId = (int)$db->lastInsertId();
                $availableQuantity = (int)$inspection['available_quantity'];
                $quantityChange = 0;
                $logAction = [
                    'good' => 'stock_in',
                    'damaged' => 'damaged',
                    'not_working' => 'defective',
                ][$conditionInput];
                if ($conditionInput === 'good') {
                    $availableQuantity += $recoverQuantity;
                    $db->prepare('UPDATE inventory_items SET quantity = ? WHERE id = ?')
                        ->execute([$availableQuantity, (int)$inspection['inventory_id']]);
                    $quantityChange = $recoverQuantity;
                    $message = 'Recovered equipment passed inspection and was restored to available inventory.';
                } else {
                    $message = 'Recovered equipment was recorded but remains excluded from available inventory.';
                }
                $inventoryLog = $db->prepare("
                    INSERT INTO inventory_log
                        (inventory_id, action, quantity_change, staff_id, notes, reference_type, reference_id, balance_after, created_at)
                    VALUES (?, ?, ?, ?, ?, 'equipment_recovery', ?, ?, NOW())
                ");
                $inventoryLog->execute([
                    (int)$inspection['inventory_id'],
                    $logAction,
                    $quantityChange,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                    'Recovered ' . $recoverQuantity . ' unit(s) from equipment inspection #' . $inspectionId
                        . ' as ' . str_replace('_', ' ', $conditionInput)
                        . ($recoveryRemarks !== '' ? ': ' . $recoveryRemarks : ''),
                    $recoveryId,
                    $availableQuantity,
                ]);
                $success = $message;
            } elseif ($action === 'for_return' && (function () use ($db, $registryId) {
                $s = $db->prepare('SELECT id FROM equipment_return_pickup_assignments WHERE deceased_registry_id = ? FOR UPDATE');
                $s->execute([$registryId]);
                return (bool)$s->fetchColumn();
            })()) {
                // Return pickup staff were already assigned (overdue path), so just move to For Return.
                $outstanding = count(array_filter($transactionMovements, static function ($m) {
                    return $m['status'] !== 'returned';
                }));
                $update = $db->prepare("
                    UPDATE equipment_movements SET status = 'for_return'
                    WHERE deceased_registry_id = ? AND status = 'in_use'
                ");
                $update->execute([$registryId]);
                if ($update->rowCount() === 0 || $update->rowCount() !== $outstanding) {
                    throw new RuntimeException('This transaction must be entirely in use before it can be marked For Return.');
                }
                logEquipmentStatus($db, $registryId, 'for_return', $loggedInStaffId);
                $success = 'Equipment tracking status updated to for return.';
            } elseif ($action === 'for_return' || $action === 'assign_return_pickup') {
                $hasExpectedStatus = false;
                foreach ($transactionMovements as $movement) {
                    $eligibleReturnStatus = $action === 'for_return'
                        ? $movement['status'] === 'in_use'
                        : in_array($movement['status'], ['released', 'in_use', 'for_return'], true);
                    if ($eligibleReturnStatus) {
                        $hasExpectedStatus = true;
                    } elseif (!($action === 'assign_return_pickup' && $movement['status'] === 'returned')) {
                        throw new RuntimeException(
                            $action === 'for_return'
                                ? 'This transaction must be entirely in use before return pickup personnel can be assigned.'
                                : 'Return pickup personnel can only be assigned for equipment that has been released.'
                        );
                    }
                }
                if (!$hasExpectedStatus) {
                    throw new RuntimeException('Return pickup personnel can only be assigned while equipment is outstanding.');
                }
                $registryScheduleStmt = $db->prepare("
                    SELECT interment_date, interment_time
                    FROM deceased_registry
                    WHERE id = ?
                    FOR UPDATE
                ");
                $registryScheduleStmt->execute([$registryId]);
                $registrySchedule = $registryScheduleStmt->fetch(PDO::FETCH_ASSOC);
                if (!$registrySchedule) {
                    throw new RuntimeException('The deceased registry record for this transaction could not be found.');
                }
                $intermentEndAt = null;
                if (!empty($registrySchedule['interment_date']) && $registrySchedule['interment_date'] !== '0000-00-00'
                    && !empty($registrySchedule['interment_time'])) {
                    $scheduleValue = $registrySchedule['interment_date'] . ' ' . $registrySchedule['interment_time'];
                    $scheduleDate = DateTime::createFromFormat(
                        '!Y-m-d H:i:s',
                        $scheduleValue,
                        new DateTimeZone(APP_TIMEZONE)
                    );
                    if (!$scheduleDate || $scheduleDate->format('Y-m-d H:i:s') !== $scheduleValue) {
                        throw new RuntimeException('The Interment End date and time in the Deceased Registry is invalid.');
                    }
                    $intermentEndAt = $scheduleDate->format('Y-m-d H:i:s');
                }
                if ($action === 'assign_return_pickup'
                    && (!$intermentEndAt || strtotime($intermentEndAt) > time())) {
                    throw new RuntimeException('Return pickup personnel can be assigned here once the Interment End date and time is reached.');
                }
                $driverInput = $_POST['return_driver_id'] ?? null;
                $helperInput = $_POST['return_helper_id'] ?? null;
                $driverId = is_scalar($driverInput)
                    ? filter_var($driverInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                $helperId = is_scalar($helperInput)
                    ? filter_var($helperInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                if (!$driverId || !$helperId) {
                    throw new RuntimeException('Select both a return pickup driver and helper.');
                }
                if ($driverId === $helperId) {
                    throw new RuntimeException('The same staff member cannot be assigned as both return driver and helper.');
                }
                $staffStmt = $db->prepare("
                    SELECT id, role, status
                    FROM staff
                    WHERE id IN (?, ?)
                    FOR UPDATE
                ");
                $staffStmt->execute([$driverId, $helperId]);
                $assignedStaff = [];
                foreach ($staffStmt->fetchAll(PDO::FETCH_ASSOC) as $staffMember) {
                    $assignedStaff[(int)$staffMember['id']] = $staffMember;
                }
                if (!isset($assignedStaff[$driverId]) || strtolower((string)$assignedStaff[$driverId]['role']) !== 'driver'
                    || !($assignedStaff[$driverId]['status'] === null
                        || strtolower((string)$assignedStaff[$driverId]['status']) === 'active')) {
                    throw new RuntimeException('Select an active registered driver for the return pickup.');
                }
                if (!isset($assignedStaff[$helperId]) || strtolower((string)$assignedStaff[$helperId]['role']) !== 'helper'
                    || !($assignedStaff[$helperId]['status'] === null
                        || strtolower((string)$assignedStaff[$helperId]['status']) === 'active')) {
                    throw new RuntimeException('Select an active registered helper for the return pickup.');
                }
                $existingReturnAssignment = $db->prepare("
                    SELECT id FROM equipment_return_pickup_assignments
                    WHERE deceased_registry_id = ?
                    FOR UPDATE
                ");
                $existingReturnAssignment->execute([$registryId]);
                if ($existingReturnAssignment->fetchColumn()) {
                    throw new RuntimeException('Return pickup personnel have already been assigned to this transaction.');
                }
                $returnAssignmentInsert = $db->prepare("
                    INSERT INTO equipment_return_pickup_assignments
                        (deceased_registry_id, driver_id, helper_id, return_due_at, assigned_by, assigned_at)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $returnAssignmentInsert->execute([
                    $registryId,
                    $driverId,
                    $helperId,
                    $intermentEndAt,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                    (new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE)))->format('Y-m-d H:i:s'),
                ]);
                if ($action === 'for_return') {
                    $update = $db->prepare("
                        UPDATE equipment_movements
                        SET status = 'for_return'
                        WHERE deceased_registry_id = ? AND status = 'in_use'
                    ");
                    $update->execute([$registryId]);
                    if ($update->rowCount() !== count($transactionMovements)) {
                        throw new RuntimeException('Could not consistently move this transaction to For Return. Please retry.');
                    }
                    logEquipmentStatus($db, $registryId, 'for_return', $loggedInStaffId);
                }
                $success = 'Return pickup personnel assigned and scheduled.';
            } elseif ($action === 'release') {
                foreach ($transactionMovements as $movement) {
                    if ($movement['status'] !== 'reserved') {
                        throw new RuntimeException('This transaction must be entirely reserved before personnel can be assigned for pickup.');
                    }
                }
                $releaseLocation = resolveEquipmentLocation($db, $registryId, $branchAddress);
                if (!$releaseLocation || !$releaseLocation['is_set']) {
                    throw new RuntimeException('Set the wake/interment location in the Deceased Registry first.');
                }
                $driverInput = $_POST['driver_id'] ?? null;
                $helperInput = $_POST['helper_id'] ?? null;
                $driverId = is_scalar($driverInput)
                    ? filter_var($driverInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                $helperId = is_scalar($helperInput)
                    ? filter_var($helperInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    : false;
                if (!$driverId || !$helperId) {
                    throw new RuntimeException('Select both an assigned driver and helper before confirming equipment release.');
                }
                if ($driverId === $helperId) {
                    throw new RuntimeException('The same staff member cannot be assigned as both driver and helper.');
                }

                $staffStmt = $db->prepare("
                    SELECT id, full_name, role, status
                    FROM staff
                    WHERE id IN (?, ?)
                    FOR UPDATE
                ");
                $staffStmt->execute([$driverId, $helperId]);
                $assignedStaff = [];
                foreach ($staffStmt->fetchAll(PDO::FETCH_ASSOC) as $staffMember) {
                    $assignedStaff[(int)$staffMember['id']] = $staffMember;
                }
                if (!isset($assignedStaff[$driverId]) || strtolower((string)$assignedStaff[$driverId]['role']) !== 'driver'
                    || !in_array(strtolower((string)$assignedStaff[$driverId]['status']), ['active', ''], true)) {
                    throw new RuntimeException('Select an active registered driver.');
                }
                if (!isset($assignedStaff[$helperId]) || strtolower((string)$assignedStaff[$helperId]['role']) !== 'helper'
                    || !in_array(strtolower((string)$assignedStaff[$helperId]['status']), ['active', ''], true)) {
                    throw new RuntimeException('Select an active registered helper.');
                }

                $existingAssignment = $db->prepare("
                    SELECT id FROM equipment_pickup_assignments
                    WHERE deceased_registry_id = ?
                    FOR UPDATE
                ");
                $existingAssignment->execute([$registryId]);
                if ($existingAssignment->fetchColumn()) {
                    throw new RuntimeException('Pickup personnel have already been assigned to this transaction.');
                }

                $assignmentInsert = $db->prepare("
                    INSERT INTO equipment_pickup_assignments
                        (deceased_registry_id, driver_id, helper_id, assigned_by, assigned_at)
                    VALUES (?, ?, ?, ?, NOW())
                ");
                $assignmentInsert->execute([
                    $registryId,
                    $driverId,
                    $helperId,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                ]);
                $update = $db->prepare("
                    UPDATE equipment_movements
                    SET status = 'released'
                    WHERE deceased_registry_id = ? AND status = 'reserved'
                ");
                $update->execute([$registryId]);
                if ($update->rowCount() !== count($transactionMovements)) {
                    throw new RuntimeException('Equipment could not be released consistently. Please retry.');
                }
                logEquipmentStatus($db, $registryId, 'released', $loggedInStaffId);
                $success = 'Pickup personnel assigned and equipment tracking status updated to released.';
            } elseif ($action === 'return') {
                $activeMovements = array_filter($transactionMovements, static function ($movement) {
                    return $movement['status'] !== 'returned';
                });
                if (!$activeMovements) {
                    throw new RuntimeException('All equipment in this transaction has already been returned.');
                }
                // No skipping: equipment is returned only after the transaction reaches For Return.
                foreach ($activeMovements as $movement) {
                    if ($movement['status'] !== 'for_return') {
                        throw new RuntimeException('Mark this transaction For Return before recording the return.');
                    }
                }
                $batchToken = $_POST['inspection_batch_token'] ?? '';
                if (!is_string($batchToken) || !preg_match('/\A[a-f0-9]{32}\z/i', $batchToken)) {
                    throw new RuntimeException('Invalid return inspection request. Please reopen the inspection form.');
                }
                $duplicateBatchStmt = $db->prepare("
                    SELECT id
                    FROM equipment_return_inspections
                    WHERE batch_token = ?
                    LIMIT 1
                ");
                $duplicateBatchStmt->execute([$batchToken]);
                if ($duplicateBatchStmt->fetchColumn()) {
                    throw new RuntimeException('This return inspection has already been processed.');
                }
                $inspectionInput = $_POST['inspection'] ?? null;
                if (!is_array($inspectionInput) || !$inspectionInput) {
                    throw new RuntimeException('Inspect at least one equipment item before confirming the return.');
                }
                $activeById = [];
                foreach ($activeMovements as $movement) {
                    $activeById[(int)$movement['id']] = $movement;
                }

                $inspectionTotal = 0;
                $inventoryLock = $db->prepare("
                    SELECT quantity
                    FROM inventory_items
                    WHERE id = ? AND item_type = 'equipment'
                    FOR UPDATE
                ");
                $inventoryUpdate = $db->prepare('UPDATE inventory_items SET quantity = ? WHERE id = ?');
                $inspectionInsert = $db->prepare("
                    INSERT INTO equipment_return_inspections
                        (movement_id, returned_quantity, condition_status, remarks, inspected_by, inspected_at, batch_token)
                    VALUES (?, ?, ?, ?, ?, NOW(), ?)
                ");
                $inventoryLog = $db->prepare("
                    INSERT INTO inventory_log
                        (inventory_id, action, quantity_change, staff_id, notes, reference_type, reference_id, balance_after, created_at)
                    VALUES (?, ?, ?, ?, ?, 'equipment_movement', ?, ?, NOW())
                ");

                foreach ($inspectionInput as $movementIdRaw => $conditionInputs) {
                    if (!ctype_digit((string)$movementIdRaw) || !is_array($conditionInputs)) {
                        throw new RuntimeException('Invalid equipment inspection data.');
                    }
                    $movementId = (int)$movementIdRaw;
                    if (!isset($activeById[$movementId])) {
                        throw new RuntimeException('An equipment item in this transaction has already been returned or is invalid.');
                    }

                    $movement = $activeById[$movementId];
                    $inspectedStmt = $db->prepare("
                        SELECT COALESCE(SUM(returned_quantity), 0)
                        FROM equipment_return_inspections
                        WHERE movement_id = ?
                    ");
                    $inspectedStmt->execute([$movementId]);
                    $alreadyInspected = (int)$inspectedStmt->fetchColumn();
                    $newInspectedQuantity = $alreadyInspected;
                    foreach ($conditionInputs as $condition => $conditionInput) {
                        if (!in_array($condition, ['good', 'damaged', 'not_working', 'missing'], true)
                            || !is_array($conditionInput)) {
                            throw new RuntimeException('Invalid equipment condition data.');
                        }
                        $quantityValue = $conditionInput['quantity'] ?? '';
                        $remarksValue = $conditionInput['remarks'] ?? '';
                        if (!is_scalar($quantityValue) || !is_scalar($remarksValue)) {
                            throw new RuntimeException('Invalid equipment quantity or remarks.');
                        }
                        $quantityRaw = trim((string)$quantityValue);
                        $remarks = trim((string)$remarksValue);
                        if ($quantityRaw === '0') {
                            $quantityRaw = '';
                        }
                        if ($quantityRaw === '' && $remarks === '') {
                            continue;
                        }
                        $returnQuantity = filter_var($quantityRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($returnQuantity === false) {
                            throw new RuntimeException('Enter a valid quantity for each equipment condition being inspected.');
                        }
                        if (in_array($condition, ['damaged', 'not_working'], true) && $remarks === '') {
                            throw new RuntimeException('Damage remarks are required for damaged or non-working equipment.');
                        }
                        if (strlen($remarks) > 4000) {
                            throw new RuntimeException('Inspection remarks cannot exceed 4000 characters.');
                        }
                        if ($newInspectedQuantity + $returnQuantity > (int)$movement['quantity']) {
                            throw new RuntimeException('The inspected quantity for ' . $movement['item_name'] . ' exceeds its outstanding assigned quantity.');
                        }

                        $inventoryLock->execute([(int)$movement['inventory_id']]);
                        $availableQuantity = $inventoryLock->fetchColumn();
                        if ($availableQuantity === false) {
                            throw new RuntimeException('The inventory record for ' . $movement['item_name'] . ' could not be found.');
                        }

                        $inspectionInsert->execute([
                            $movementId,
                            $returnQuantity,
                            $condition,
                            $remarks !== '' ? $remarks : null,
                            (int)($_SESSION['user_id'] ?? 0) ?: null,
                            $batchToken,
                        ]);

                        $newAvailableQuantity = (int)$availableQuantity;
                        if ($condition === 'good') {
                            $newAvailableQuantity += $returnQuantity;
                            $inventoryUpdate->execute([$newAvailableQuantity, (int)$movement['inventory_id']]);
                            $logAction = 'stock_in';
                            $quantityChange = $returnQuantity;
                            $logDescription = 'Good-condition equipment returned from movement #' . $movementId;
                        } else {
                            $logAction = [
                                'damaged' => 'damaged',
                                'not_working' => 'defective',
                                'missing' => 'lost',
                            ][$condition];
                            $quantityChange = 0;
                            $logDescription = ucfirst(str_replace('_', ' ', $condition))
                                . ' equipment accounted for from movement #' . $movementId
                                . ' (' . $returnQuantity . ' unit(s))'
                                . ($remarks !== '' ? ': ' . $remarks : '');
                        }
                        $inventoryLog->execute([
                            (int)$movement['inventory_id'],
                            $logAction,
                            $quantityChange,
                            (int)($_SESSION['user_id'] ?? 0) ?: null,
                            $logDescription,
                            $movementId,
                            $newAvailableQuantity,
                        ]);
                        $newInspectedQuantity += $returnQuantity;
                        $inspectionTotal++;
                    }

                    if ($newInspectedQuantity === $alreadyInspected) continue;
                    if ($newInspectedQuantity === (int)$movement['quantity']) {
                        $completeStmt = $db->prepare("
                            UPDATE equipment_movements
                            SET status = 'returned', returned_at = NOW(), returned_by = ?
                            WHERE id = ? AND status <> 'returned'
                        ");
                        $completeStmt->execute([
                            (int)($_SESSION['user_id'] ?? 0) ?: null,
                            $movementId,
                        ]);
                        if ($completeStmt->rowCount() !== 1) {
                            throw new RuntimeException('This equipment has already been returned.');
                        }
                    }
                }
                if ($inspectionTotal === 0) {
                    throw new RuntimeException('Inspect at least one equipment item before confirming the return.');
                }

                $remainingStmt = $db->prepare("
                    SELECT COUNT(*)
                    FROM equipment_movements em
                    JOIN inventory_items i ON i.id = em.inventory_id AND i.item_type = 'equipment'
                    JOIN deceased_service_equipment dse
                      ON dse.deceased_registry_id = em.deceased_registry_id
                     AND dse.inventory_id = em.inventory_id
                    WHERE em.deceased_registry_id = ?
                      AND em.service_scope IN ('chapel', 'home')
                      AND em.status <> 'returned'
                ");
                $remainingStmt->execute([$registryId]);
                $allReturned = (int)$remainingStmt->fetchColumn() === 0;
                if ($allReturned) {
                    logEquipmentStatus($db, $registryId, 'returned', $loggedInStaffId);
                }
                $success = $allReturned
                    ? 'Inspection saved. All equipment in this transaction has been accounted for and marked returned.'
                    : 'Equipment inspection saved. The transaction remains active until all assigned quantities are accounted for.';
            } else {
                $transition = $transitions[$action];
                foreach ($transactionMovements as $movement) {
                    if ($movement['status'] !== $transition['from']) {
                        throw new RuntimeException('This transaction must be entirely ' . str_replace('_', ' ', $transition['from']) . ' before that action can be applied.');
                    }
                }
                $update = $db->prepare("
                    UPDATE equipment_movements
                    SET status = ?
                    WHERE deceased_registry_id = ? AND status = ?
                ");
                $update->execute([$transition['to'], $registryId, $transition['from']]);
                logEquipmentStatus($db, $registryId, $transition['to'], $loggedInStaffId);
                $success = 'Equipment tracking status updated to ' . str_replace('_', ' ', $transition['to']) . '.';
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = $e->getMessage();
        }
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$activeTab = (string)($_GET['tab'] ?? ($_SERVER['REQUEST_METHOD'] === 'POST' ? $postTab : 'active'));
if (!in_array($activeTab, ['active', 'history'], true)) $activeTab = 'active';
$statusFilter = (string)($_GET['status'] ?? 'all');
$scopeFilter = (string)($_GET['service'] ?? 'all');
$dateFilter = trim((string)($_GET['date'] ?? ''));
$destinationFilter = trim((string)($_GET['destination'] ?? ''));
$allowedStatuses = ['all', 'reserved', 'released', 'in_use', 'for_return', 'returned'];
$allowedScopes = ['all', 'chapel', 'home', 'travel'];
if (!in_array($statusFilter, $allowedStatuses, true)) $statusFilter = 'all';
if ($activeTab === 'active' && $statusFilter === 'returned') $statusFilter = 'all';
if ($activeTab === 'history' && $statusFilter !== 'all' && $statusFilter !== 'returned') $statusFilter = 'all';
if (!in_array($scopeFilter, $allowedScopes, true)) $scopeFilter = 'all';
if ($dateFilter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) $dateFilter = '';

$query = "
    SELECT em.id, em.deceased_registry_id, em.inventory_id, em.quantity,
           em.service_scope, em.destination, em.status, em.created_at, em.returned_at,
           i.item_name,
           dr.id AS deceased_id,
           TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name, NULLIF(dr.suffix, ''))) AS deceased_name,
           dr.interment_date, dr.interment_time,
           sp.name AS package_name
    FROM equipment_movements em
    JOIN inventory_items i ON i.id = em.inventory_id
    JOIN deceased_registry dr ON dr.id = em.deceased_registry_id
    JOIN deceased_service_equipment dse
      ON dse.deceased_registry_id = em.deceased_registry_id
     AND dse.inventory_id = em.inventory_id
    LEFT JOIN service_packages sp ON sp.id = em.service_package_id
    WHERE i.item_type = 'equipment'
      AND em.service_scope IN ('chapel', 'home')
    ORDER BY em.created_at DESC, em.id DESC
";
$stmt = $db->prepare($query);
$stmt->execute();
$groups = [];
$statusOrder = ['reserved', 'released', 'in_use', 'for_return', 'returned'];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $movement) {
    $registryId = (int)$movement['deceased_registry_id'];
    if (!isset($groups[$registryId])) {
        $groups[$registryId] = [
            'registry_id' => $registryId,
            'deceased_name' => $movement['deceased_name'],
            'service_scope' => $movement['service_scope'],
            'destination' => $movement['destination'],
            'interment_date' => $movement['interment_date'],
            'interment_time' => $movement['interment_time'],
            'created_at' => $movement['created_at'],
            'package_name' => $movement['package_name'],
            'movements' => [],
        ];
    }
    $groups[$registryId]['movements'][] = $movement;
}

$movementIds = [];
$registryIds = [];
foreach ($groups as $group) {
    $registryIds[] = (int)$group['registry_id'];
    foreach ($group['movements'] as $movement) {
        $movementIds[] = (int)$movement['id'];
    }
}
$pickupAssignments = [];
$returnPickupAssignments = [];
if ($registryIds) {
    $placeholders = implode(',', array_fill(0, count($registryIds), '?'));
    $assignmentStmt = $db->prepare("
        SELECT a.deceased_registry_id,
               COALESCE(driver.full_name, CONCAT('Staff #', a.driver_id)) AS driver_name,
               COALESCE(helper.full_name, CONCAT('Staff #', a.helper_id)) AS helper_name, a.assigned_at,
               COALESCE(assigner.full_name, 'Unknown staff') AS assigned_by
        FROM equipment_pickup_assignments a
        LEFT JOIN staff driver ON driver.id = a.driver_id
        LEFT JOIN staff helper ON helper.id = a.helper_id
        LEFT JOIN staff assigner ON assigner.id = a.assigned_by
        WHERE a.deceased_registry_id IN ($placeholders)
    ");
    $assignmentStmt->execute($registryIds);
    foreach ($assignmentStmt->fetchAll(PDO::FETCH_ASSOC) as $assignment) {
        $pickupAssignments[(int)$assignment['deceased_registry_id']] = $assignment;
    }
    $returnAssignmentStmt = $db->prepare("
        SELECT a.deceased_registry_id, a.assigned_at,
               COALESCE(driver.full_name, CONCAT('Staff #', a.driver_id)) AS driver_name,
               COALESCE(helper.full_name, CONCAT('Staff #', a.helper_id)) AS helper_name,
               COALESCE(assigner.full_name, 'Unknown staff') AS assigned_by
        FROM equipment_return_pickup_assignments a
        LEFT JOIN staff driver ON driver.id = a.driver_id
        LEFT JOIN staff helper ON helper.id = a.helper_id
        LEFT JOIN staff assigner ON assigner.id = a.assigned_by
        WHERE a.deceased_registry_id IN ($placeholders)
    ");
    $returnAssignmentStmt->execute($registryIds);
    foreach ($returnAssignmentStmt->fetchAll(PDO::FETCH_ASSOC) as $assignment) {
        $returnPickupAssignments[(int)$assignment['deceased_registry_id']] = $assignment;
    }
}
$inspectionHistory = [];
if ($movementIds) {
    $placeholders = implode(',', array_fill(0, count($movementIds), '?'));
    $historyStmt = $db->prepare("
        SELECT eri.id, eri.movement_id, eri.returned_quantity, eri.condition_status, eri.remarks,
               eri.inspected_at, COALESCE(s.full_name, 'Unknown staff') AS inspected_by
        FROM equipment_return_inspections eri
        JOIN equipment_movements em ON em.id = eri.movement_id
        LEFT JOIN staff s ON s.id = eri.inspected_by
        WHERE eri.movement_id IN ($placeholders)
        ORDER BY eri.inspected_at, eri.id
    ");
    $historyStmt->execute($movementIds);
    foreach ($historyStmt->fetchAll(PDO::FETCH_ASSOC) as $inspection) {
        $inspection['returned_quantity'] = (int)$inspection['returned_quantity'];
        $inspectionHistory[(int)$inspection['movement_id']][] = $inspection;
    }
}
$inspectionIds = [];
foreach ($inspectionHistory as $movementInspections) {
    foreach ($movementInspections as $inspection) {
        $inspectionIds[] = (int)$inspection['id'];
    }
}
$recoveryHistory = [];
if ($inspectionIds) {
    $placeholders = implode(',', array_fill(0, count($inspectionIds), '?'));
    $recoveryStmt = $db->prepare("
        SELECT ecr.id, ecr.inspection_id, ecr.recovered_quantity, ecr.recovery_condition,
               ecr.remarks, ecr.resolved_at, COALESCE(s.full_name, 'Unknown staff') AS resolved_by
        FROM equipment_condition_recoveries ecr
        LEFT JOIN staff s ON s.id = ecr.resolved_by
        WHERE ecr.inspection_id IN ($placeholders)
        ORDER BY ecr.resolved_at, ecr.id
    ");
    $recoveryStmt->execute($inspectionIds);
    foreach ($recoveryStmt->fetchAll(PDO::FETCH_ASSOC) as $recovery) {
        $recovery['recovered_quantity'] = (int)$recovery['recovered_quantity'];
        $recoveryHistory[(int)$recovery['inspection_id']][] = $recovery;
    }
}
foreach ($groups as &$group) {
    $group['pickup_assignment'] = $pickupAssignments[(int)$group['registry_id']] ?? null;
    $group['return_pickup_assignment'] = $returnPickupAssignments[(int)$group['registry_id']] ?? null;
    foreach ($group['movements'] as &$movement) {
        $movementId = (int)$movement['id'];
        $movement['inspection_history'] = $inspectionHistory[$movementId] ?? [];
        foreach ($movement['inspection_history'] as &$inspection) {
            $inspection['recovery_history'] = $recoveryHistory[(int)$inspection['id']] ?? [];
            $inspection['recovered_quantity'] = array_sum(array_column($inspection['recovery_history'], 'recovered_quantity'));
            $inspection['recoverable_quantity'] = max(0, (int)$inspection['returned_quantity'] - $inspection['recovered_quantity']);
        }
        unset($inspection);
        $movement['inspected_quantity'] = array_sum(array_column($movement['inspection_history'], 'returned_quantity'));
        $movement['remaining_quantity'] = max(0, (int)$movement['quantity'] - $movement['inspected_quantity']);
    }
    unset($movement);
}
unset($group);

foreach ($groups as &$group) {
    $statuses = array_column($group['movements'], 'status');
    $activeStatuses = array_values(array_filter($statuses, static function ($status) {
        return $status !== 'returned';
    }));
    if (!$activeStatuses) {
        $group['status'] = 'returned';
    } else {
        usort($activeStatuses, static function ($left, $right) use ($statusOrder) {
            return array_search($left, $statusOrder, true) <=> array_search($right, $statusOrder, true);
        });
        $group['status'] = $activeStatuses[0];
    }
}
unset($group);

foreach ($groups as &$group) {
    $returnedDates = array_filter(array_column($group['movements'], 'returned_at'));
    $group['returned_at'] = $returnedDates ? max($returnedDates) : null;
    $group['released_at'] = $group['pickup_assignment']['assigned_at']
        ?? ($group['status'] !== 'reserved' ? $group['created_at'] : null);
    $dueAt = null;
    $intermentDate = (string)($group['interment_date'] ?? '');
    $intermentTime = (string)($group['interment_time'] ?? '');
    if ($intermentDate !== '' && $intermentDate !== '0000-00-00' && $intermentTime !== '') {
        $scheduleValue = $intermentDate . ' ' . $intermentTime;
        $scheduleDate = DateTime::createFromFormat(
            '!Y-m-d H:i:s',
            $scheduleValue,
            new DateTimeZone(APP_TIMEZONE)
        );
        if ($scheduleDate && $scheduleDate->format('Y-m-d H:i:s') === $scheduleValue) {
            $dueAt = $scheduleDate->format('Y-m-d H:i:s');
        }
    }
    $group['interment_end_at'] = $dueAt;
    $group['interment_end_timestamp'] = $dueAt ? strtotime($dueAt) : null;
    $hasOutstandingReleasedEquipment = false;
    foreach ($group['movements'] as $movement) {
        if (in_array($movement['status'], ['released', 'in_use', 'for_return'], true)
            && (int)$movement['remaining_quantity'] > 0) {
            $hasOutstandingReleasedEquipment = true;
            break;
        }
    }
    $group['return_due'] = $hasOutstandingReleasedEquipment
        && $group['interment_end_timestamp'] !== null
        && $group['interment_end_timestamp'] <= time();
    $group['return_overdue'] = $group['return_due']
        && $group['interment_end_timestamp'] < time();
    $group['has_outstanding_released_equipment'] = $hasOutstandingReleasedEquipment;
}
unset($group);

// ── Handler, location and activity log per transaction (one query each, not per card) ──
$trackingByRegistry = [];
$logsByRegistry = [];
if ($groups) {
    $trackingIds = array_keys($groups);
    $placeholders = implode(',', array_fill(0, count($trackingIds), '?'));
    $trackingStmt = $db->prepare("
        SELECT " . EQUIPMENT_LOCATION_COLUMNS . ",
               dr.handled_by, hs.id AS handler_id, hs.full_name AS handler_name, hs.role AS handler_role
        FROM deceased_registry dr
        LEFT JOIN chapels ch ON ch.id = dr.chapel_id
        LEFT JOIN staff hs ON hs.id = dr.handled_by
        WHERE dr.id IN ($placeholders)
    ");
    $trackingStmt->execute($trackingIds);
    foreach ($trackingStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $trackingByRegistry[(int)$row['id']] = $row;
    }
    $logStmt = $db->prepare("
        SELECT l.id, l.transaction_id, l.status, l.handled_by, l.location_name, l.note, l.changed_at,
               s.full_name AS staff_name
        FROM equipment_status_log l
        LEFT JOIN staff s ON s.id = l.handled_by
        WHERE l.transaction_id IN ($placeholders)
        ORDER BY l.changed_at DESC, l.id DESC
    ");
    $logStmt->execute($trackingIds);
    foreach ($logStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $logsByRegistry[(int)$row['transaction_id']][] = $row;
    }
}
$statusKeyByLabel = array_flip(EQUIPMENT_STATUS_LABELS);
foreach ($groups as $registryId => &$group) {
    $row = $trackingByRegistry[$registryId] ?? [];
    $group['location'] = $row ? equipmentLocationFromRow($row, $branchAddress) : equipmentLocationFromRow([], $branchAddress);
    // handled_by set but no staff row → "Unknown staff"; not set → "Unassigned".
    $group['handler'] = empty($row['handled_by']) ? null : [
        'name' => $row['handler_id'] ? $row['handler_name'] : 'Unknown staff',
        'role' => $row['handler_id'] ? staffRoleLabel($row['handler_role']) : '',
        'known' => (bool)$row['handler_id'],
    ];
    $group['logs'] = $logsByRegistry[$registryId] ?? [];
    // When/who for each tracker step = the earliest log row of that status (later rows with the same
    // status are handler/location changes made while at that step).
    $group['steps'] = [];
    foreach (array_reverse($group['logs']) as $log) {
        $key = $statusKeyByLabel[$log['status']] ?? null;
        if ($key !== null && !isset($group['steps'][$key]) && $log['note'] === null) {
            $group['steps'][$key] = $log;
        }
    }
    $group['item_count'] = array_sum(array_map(static function ($m) { return (int)$m['quantity']; }, $group['movements']));
}
unset($group);

$returnAttentionCount = count(array_filter($groups, static function ($group) {
    return $group['return_due'];
}));
$nextReturnDue = null;
foreach ($groups as $group) {
    if ($group['has_outstanding_released_equipment']
        && $group['interment_end_timestamp'] !== null
        && $group['interment_end_timestamp'] > time()
        && ($nextReturnDue === null || $group['interment_end_timestamp'] < $nextReturnDue)) {
        $nextReturnDue = $group['interment_end_timestamp'];
    }
}
$activeCount = count(array_filter($groups, static function ($group) {
    return $group['status'] !== 'returned';
}));
$historyCount = count($groups) - $activeCount;
$groupMatchesFilters = static function ($group) use (
    $activeTab,
    $statusFilter,
    $scopeFilter,
    $dateFilter,
    $destinationFilter,
    $search
) {
    if ($activeTab === 'active' && $group['status'] === 'returned') return false;
    if ($activeTab === 'history' && $group['status'] !== 'returned') return false;
    if ($statusFilter !== 'all' && $group['status'] !== $statusFilter) return false;
    if ($scopeFilter !== 'all' && $group['service_scope'] !== $scopeFilter) return false;
    $filterDate = $activeTab === 'history' ? $group['returned_at'] : $group['created_at'];
    if ($dateFilter !== '' && substr((string)$filterDate, 0, 10) !== $dateFilter) return false;
    $locationText = equipmentLocationLabel($group['location']);
    if ($destinationFilter !== '' && stripos((string)$group['destination'], $destinationFilter) === false
        && stripos($locationText, $destinationFilter) === false) return false;
    if ($search !== '') {
        $searchMatches = stripos((string)$group['deceased_name'], $search) !== false
            || stripos((string)$group['destination'], $search) !== false
            || stripos($locationText, $search) !== false
            || stripos((string)($group['handler']['name'] ?? ''), $search) !== false
            || stripos((string)$group['package_name'], $search) !== false
            || stripos((string)($group['pickup_assignment']['driver_name'] ?? ''), $search) !== false
            || stripos((string)($group['pickup_assignment']['helper_name'] ?? ''), $search) !== false
            || stripos((string)($group['return_pickup_assignment']['driver_name'] ?? ''), $search) !== false
            || stripos((string)($group['return_pickup_assignment']['helper_name'] ?? ''), $search) !== false;
        foreach ($group['movements'] as $movement) {
            if (stripos((string)$movement['item_name'], $search) !== false) {
                $searchMatches = true;
                break;
            }
        }
        if (!$searchMatches) return false;
    }
    return true;
};
$groups = array_filter($groups, $groupMatchesFilters);
$tabFilters = [
    'search' => $search,
    'service' => $scopeFilter,
    'status' => $statusFilter,
    'date' => $dateFilter,
    'destination' => $destinationFilter,
];
$activeTabUrl = '?' . http_build_query(array_merge($tabFilters, ['tab' => 'active']));
$historyTabUrl = '?' . http_build_query(array_merge($tabFilters, ['tab' => 'history']));
$visibleStatusOptions = $activeTab === 'history'
    ? ['returned']
    : ['reserved', 'released', 'in_use', 'for_return'];

$currentPage = 'equipment_movements';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container">
    <div class="page-header">
        <div>
            <h2>Equipment Movements</h2>
            <p class="text-light">Track package-assigned equipment by deceased service transaction.</p>
        </div>
    </div>

    <nav class="em-tabs" aria-label="Equipment movement lists">
        <a class="em-tab <?php echo $activeTab === 'active' ? 'active' : ''; ?>"
           href="<?php echo htmlspecialchars($activeTabUrl); ?>"
           <?php echo $activeTab === 'active' ? 'aria-current="page"' : ''; ?>>
            Active Movements <span><?php echo $activeCount; ?></span>
            <?php if ($returnAttentionCount > 0): ?><span class="em-tab-alert" aria-label="<?php echo $returnAttentionCount; ?> returns need attention"><?php echo $returnAttentionCount; ?></span><?php endif; ?>
        </a>
        <a class="em-tab <?php echo $activeTab === 'history' ? 'active' : ''; ?>"
           href="<?php echo htmlspecialchars($historyTabUrl); ?>"
           <?php echo $activeTab === 'history' ? 'aria-current="page"' : ''; ?>>
            Movement History <span><?php echo $historyCount; ?></span>
        </a>
    </nav>

    <?php if ($error !== ''): ?>
        <div class="em-alert error"><?php echo htmlspecialchars($error); ?></div>
    <?php elseif ($success !== ''): ?>
        <div class="em-alert success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    <?php if ($activeTab === 'active' && $returnAttentionCount > 0): ?>
        <div class="em-return-alert" role="status">
            <strong>Equipment Return Alert!</strong>
            <span><?php echo $returnAttentionCount; ?> transaction<?php echo $returnAttentionCount === 1 ? '' : 's'; ?> require return pickup attention.</span>
        </div>
    <?php endif; ?>

    <?php if ($canEditBranchAddress): ?>
        <details class="em-branch" <?php echo $branchAddress === '' ? 'open' : ''; ?>>
            <summary>Chapel address <span><?php echo $branchAddress !== '' ? htmlspecialchars($branchAddress) : 'Not set: chapel rooms show no address'; ?></span></summary>
            <form method="POST" class="em-branch-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
                <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
                <input type="hidden" name="action" value="save_branch_address">
                <label for="em-branch-address">Street address of the chapel (shown under every chapel-room location)</label>
                <input type="text" id="em-branch-address" name="branch_address" maxlength="255" value="<?php echo htmlspecialchars($branchAddress); ?>">
                <button type="submit" class="em-button">Save</button>
            </form>
        </details>
    <?php endif; ?>

    <section class="em-panel" aria-label="Equipment movement filters and transactions">
        <form method="GET" class="em-filters">
            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
            <input type="search" name="search" value="<?php echo htmlspecialchars($search); ?>"
                   placeholder="Search equipment, deceased, or destination" aria-label="Search movements">
            <select name="service" aria-label="Filter by service type">
                <option value="all" <?php echo $scopeFilter === 'all' ? 'selected' : ''; ?>>All Service Types</option>
                <option value="chapel" <?php echo $scopeFilter === 'chapel' ? 'selected' : ''; ?>>Chapel</option>
                <option value="home" <?php echo $scopeFilter === 'home' ? 'selected' : ''; ?>>Home</option>
                <option value="travel" <?php echo $scopeFilter === 'travel' ? 'selected' : ''; ?>>Travel</option>
            </select>
            <select name="status" aria-label="Filter by movement status">
                <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                <?php foreach ($visibleStatusOptions as $optionStatus): ?>
                    <option value="<?php echo htmlspecialchars($optionStatus); ?>" <?php echo $statusFilter === $optionStatus ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $optionStatus))); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date" value="<?php echo htmlspecialchars($dateFilter); ?>"
                   aria-label="<?php echo $activeTab === 'history' ? 'Filter by return date' : 'Filter by assigned date'; ?>">
            <input type="search" name="destination" value="<?php echo htmlspecialchars($destinationFilter); ?>"
                   placeholder="Destination" aria-label="Filter by destination">
            <button class="em-button" type="submit">Search / Filter</button>
        </form>

        <div class="em-groups">
            <?php if (!$groups): ?>
                <div class="em-empty"><?php echo $activeTab === 'history' ? 'No completed equipment movements match these filters.' : 'No active equipment movements match these filters.'; ?></div>
            <?php else: ?>
                <?php foreach ($groups as $group): ?>
                    <?php
                    $currentStep = array_search($group['status'], $statusOrder, true);
                    $isActive = $group['status'] !== 'returned';
                    ?>
                    <?php
                    $loc = $group['location'];
                    $serviceLine = trim(($group['package_name'] ?: '') . ($group['package_name'] ? ' · ' : '')
                        . ucfirst((string)$group['service_scope']) . ' Service');
                    $assignedAt = strtotime($group['steps']['reserved']['changed_at'] ?? $group['created_at']);
                    ?>
                    <article class="em-card status-<?php echo htmlspecialchars($group['status']); ?> <?php echo $group['return_due'] ? 'return-due' : ''; ?>">
                        <header class="em-tx-head">
                            <div class="em-card-lead">
                                <span class="em-transaction">Transaction #<?php echo (int)$group['registry_id']; ?></span>
                                <h3><?php echo htmlspecialchars($group['deceased_name']); ?></h3>
                                <span class="em-service"><?php echo htmlspecialchars($serviceLine); ?></span>
                            </div>
                            <div class="em-tx-badges">
                                <?php if ($group['return_due']): ?>
                                    <span class="em-return-badge <?php echo $group['return_overdue'] ? 'overdue' : ''; ?>">
                                        <?php echo $group['return_overdue'] ? 'Overdue Return' : 'Due for Return'; ?>
                                    </span>
                                <?php endif; ?>
                                <span class="em-status <?php echo htmlspecialchars($group['status']); ?>">
                                    <?php echo htmlspecialchars(EQUIPMENT_STATUS_LABELS[$group['status']] ?? $group['status']); ?>
                                </span>
                            </div>
                        </header>

                        <div class="em-info-grid">
                            <div class="em-info-box">
                                <span class="em-info-label">
                                    Location
                                    <small><?php echo $loc['from_record'] ? 'From interment record' : 'Changed by staff'; ?></small>
                                </span>
                                <?php if ($loc['is_set']): ?>
                                    <strong><?php echo htmlspecialchars($loc['name'] !== '' ? $loc['name'] : $loc['address']); ?></strong>
                                    <?php if ($loc['name'] !== '' && $loc['address'] !== ''): ?>
                                        <span class="em-info-sub"><?php echo htmlspecialchars($loc['address']); ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <strong class="em-muted">Not set</strong>
                                    <span class="em-info-warn">
                                        Set the wake/interment location in the Deceased Registry first.
                                        <a href="deceased_registry.php?id=<?php echo (int)$group['registry_id']; ?>">Open record</a>
                                    </span>
                                <?php endif; ?>
                                <?php if ($canManageMovements && $isActive): ?>
                                    <button type="button" class="em-link-btn em-open-location"
                                            data-registry-id="<?php echo (int)$group['registry_id']; ?>"
                                            data-transaction-name="<?php echo htmlspecialchars($group['deceased_name'], ENT_QUOTES, 'UTF-8'); ?>">Edit</button>
                                <?php endif; ?>
                            </div>
                            <div class="em-info-box">
                                <span class="em-info-label">Handled by</span>
                                <?php if ($group['handler']): ?>
                                    <div class="em-person">
                                        <span class="em-avatar" aria-hidden="true"><?php echo htmlspecialchars($group['handler']['known'] ? staffInitials($group['handler']['name']) : '?'); ?></span>
                                        <span>
                                            <strong><?php echo htmlspecialchars($group['handler']['name']); ?></strong>
                                            <?php if ($group['handler']['role'] !== ''): ?>
                                                <span class="em-info-sub"><?php echo htmlspecialchars($group['handler']['role']); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                <?php else: ?>
                                    <strong class="em-muted">Unassigned</strong>
                                <?php endif; ?>
                            </div>
                            <div class="em-info-box">
                                <span class="em-info-label"><?php echo $activeTab === 'history' && $group['returned_at'] ? 'Returned' : 'Assigned'; ?></span>
                                <?php $infoTime = $activeTab === 'history' && $group['returned_at'] ? strtotime($group['returned_at']) : $assignedAt; ?>
                                <strong><?php echo htmlspecialchars(date('M j, Y', $infoTime)); ?></strong>
                                <span class="em-info-sub"><?php echo htmlspecialchars(date('g:i A', $infoTime)); ?></span>
                            </div>
                        </div>

                        <div class="em-card-body">
                            <div class="em-equipment-heading">
                                <h4>Assigned equipment</h4>
                                <span><?php echo (int)$group['item_count']; ?> item<?php echo (int)$group['item_count'] === 1 ? '' : 's'; ?></span>
                            </div>
                            <ul class="em-chips">
                                <?php foreach ($group['movements'] as $movement): ?>
                                    <li class="em-chip">
                                        <?php echo htmlspecialchars($movement['item_name']); ?> × <?php echo (int)$movement['quantity']; ?>
                                        <?php if ((int)$movement['inspected_quantity'] > 0 && (int)$movement['remaining_quantity'] > 0): ?>
                                            <small>· <?php echo (int)$movement['remaining_quantity']; ?> outstanding</small>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="em-interment-schedule">
                                <strong>Interment End</strong>
                                <span><?php echo $group['interment_end_at']
                                    ? htmlspecialchars(date('F j, Y \a\t g:i A', strtotime($group['interment_end_at'])))
                                    : 'Interment End Not Set'; ?></span>
                            </div>
                            <?php if ($group['return_due']): ?>
                                <div class="em-return-detail-alert" role="alert">
                                    <strong><?php echo $group['return_overdue'] ? 'OVERDUE RETURN' : 'RED ALERT: EQUIPMENT DUE FOR RETURN'; ?></strong>
                                    <span><?php echo $group['return_pickup_assignment']
                                        ? 'The interment has ended. The assigned return pickup team should collect the equipment; complete its individual return inspection when received.'
                                        : 'The interment has ended. Please assign a driver and helper to collect the equipment.'; ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($group['pickup_assignment']): ?>
                                <div class="em-pickup-personnel">
                                    <h4>Equipment Release Personnel</h4>
                                    <dl>
                                        <div><dt>Driver</dt><dd><?php echo htmlspecialchars($group['pickup_assignment']['driver_name']); ?></dd></div>
                                        <div><dt>Helper</dt><dd><?php echo htmlspecialchars($group['pickup_assignment']['helper_name']); ?></dd></div>
                                        <div><dt>Assignment date and time</dt><dd><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($group['pickup_assignment']['assigned_at']))); ?></dd></div>
                                        <div><dt>Assigned by</dt><dd><?php echo htmlspecialchars($group['pickup_assignment']['assigned_by']); ?></dd></div>
                                    </dl>
                                </div>
                            <?php endif; ?>
                            <?php if ($group['return_pickup_assignment']): ?>
                                <div class="em-pickup-personnel">
                                    <h4>Equipment Return Personnel</h4>
                                    <dl>
                                        <div><dt>Return pickup driver</dt><dd><?php echo htmlspecialchars($group['return_pickup_assignment']['driver_name']); ?></dd></div>
                                        <div><dt>Return pickup helper</dt><dd><?php echo htmlspecialchars($group['return_pickup_assignment']['helper_name']); ?></dd></div>
                                        <div><dt>Interment End Date and Time</dt><dd><?php echo $group['interment_end_at'] ? htmlspecialchars(date('M j, Y g:i A', strtotime($group['interment_end_at']))) : 'Interment End Not Set'; ?></dd></div>
                                        <div><dt>Assigned on</dt><dd><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($group['return_pickup_assignment']['assigned_at']))); ?></dd></div>
                                        <div><dt>Assigned by</dt><dd><?php echo htmlspecialchars($group['return_pickup_assignment']['assigned_by']); ?></dd></div>
                                    </dl>
                                </div>
                            <?php endif; ?>

                            <?php
                            $groupInspections = [];
                            foreach ($group['movements'] as $movement) {
                                foreach ($movement['inspection_history'] as $inspection) {
                                    $inspection['item_name'] = $movement['item_name'];
                                    $groupInspections[] = $inspection;
                                }
                            }
                            ?>
                            <?php if ($groupInspections): ?>
                                <div class="em-history">
                                    <h4>Return Inspection History</h4>
                                    <div class="em-history-scroll">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Equipment</th>
                                                    <th>Returned quantity</th>
                                                    <th>Damaged / defective quantity</th>
                                                    <th>Missing quantity</th>
                                                    <th>Condition</th>
                                                    <th>Remarks</th>
                                                    <th>Inventory adjustment / recovery</th>
                                                    <th>Inspected on</th>
                                                    <th>Inspected by</th>
                                                    <?php if ($canManageMovements): ?>
                                                        <th>Recovery action</th>
                                                    <?php endif; ?>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($groupInspections as $inspection): ?>
                                                    <?php
                                                    $conditionLabels = [
                                                        'good' => 'Good Condition',
                                                        'damaged' => 'Damaged',
                                                        'not_working' => 'Not Working',
                                                        'missing' => 'Missing',
                                                    ];
                                                    ?>
                                                    <tr>
                                                        <td><?php echo htmlspecialchars($inspection['item_name']); ?></td>
                                                        <td><?php echo (int)$inspection['returned_quantity']; ?></td>
                                                        <td><?php echo in_array($inspection['condition_status'], ['damaged', 'not_working'], true) ? (int)$inspection['returned_quantity'] : 0; ?></td>
                                                        <td><?php echo $inspection['condition_status'] === 'missing' ? (int)$inspection['returned_quantity'] : 0; ?></td>
                                                        <td><span class="em-condition <?php echo htmlspecialchars($inspection['condition_status']); ?>">
                                                            <?php echo htmlspecialchars($conditionLabels[$inspection['condition_status']] ?? $inspection['condition_status']); ?>
                                                        </span></td>
                                                        <td><?php echo htmlspecialchars($inspection['remarks'] ?: '—'); ?></td>
                                                        <td>
                                                            <?php
                                                            $adjustmentLabels = [
                                                                'good' => 'Added ' . (int)$inspection['returned_quantity'] . ' to available stock',
                                                                'damaged' => 'Not added; recorded as damaged',
                                                                'not_working' => 'Not added; recorded as defective',
                                                                'missing' => 'Not added; recorded as missing',
                                                            ];
                                                            echo htmlspecialchars($adjustmentLabels[$inspection['condition_status']] ?? 'No adjustment');
                                                            ?>
                                                            <?php if ($inspection['recovery_history']): ?>
                                                                <ul class="em-recovery-list">
                                                                    <?php foreach ($inspection['recovery_history'] as $recovery): ?>
                                                                        <?php
                                                                        $recoveryLabels = [
                                                                            'good' => 'Restored to available stock',
                                                                            'damaged' => 'Recovered; still damaged',
                                                                            'not_working' => 'Recovered; still defective',
                                                                        ];
                                                                        ?>
                                                                        <li>
                                                                            <?php echo (int)$recovery['recovered_quantity']; ?> recovered —
                                                                            <?php echo htmlspecialchars($recoveryLabels[$recovery['recovery_condition']] ?? $recovery['recovery_condition']); ?>
                                                                            <?php if (!empty($recovery['remarks'])): ?>
                                                                                · <?php echo htmlspecialchars($recovery['remarks']); ?>
                                                                            <?php endif; ?>
                                                                            <small><?php echo htmlspecialchars($recovery['resolved_by']); ?> · <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($recovery['resolved_at']))); ?></small>
                                                                        </li>
                                                                    <?php endforeach; ?>
                                                                </ul>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($inspection['inspected_at']))); ?></td>
                                                        <td><?php echo htmlspecialchars($inspection['inspected_by']); ?></td>
                                                        <?php if ($canManageMovements): ?>
                                                            <td>
                                                                <?php if ($inspection['recoverable_quantity'] > 0 && in_array($inspection['condition_status'], ['damaged', 'not_working', 'missing'], true)): ?>
                                                                    <form method="POST" class="em-recovery-form">
                                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
                                                                        <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
                                                                        <input type="hidden" name="registry_id" value="<?php echo (int)$group['registry_id']; ?>">
                                                                        <input type="hidden" name="action" value="recover_condition">
                                                                        <input type="hidden" name="inspection_id" value="<?php echo (int)$inspection['id']; ?>">
                                                                        <label>Qty <input type="number" name="quantity" min="1" max="<?php echo (int)$inspection['recoverable_quantity']; ?>" required></label>
                                                                        <label>Reinspected condition
                                                                            <select name="recovery_condition" required>
                                                                                <option value="">Select</option>
                                                                                <option value="good">Good</option>
                                                                                <option value="damaged">Damaged</option>
                                                                                <option value="not_working">Not Working</option>
                                                                            </select>
                                                                        </label>
                                                                        <label>Remarks
                                                                            <textarea name="remarks" maxlength="4000" placeholder="Required if not good"></textarea>
                                                                        </label>
                                                                        <button type="submit" class="em-button" onclick="return confirm('Record this recovery and update available inventory only if the equipment is in good condition?');">Record Recovery</button>
                                                                    </form>
                                                                <?php else: ?>
                                                                    <span><?php echo $inspection['condition_status'] === 'good' ? 'No recovery needed' : 'Fully recovered'; ?></span>
                                                                <?php endif; ?>
                                                            </td>
                                                        <?php endif; ?>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="em-track-wrap">
                                <h4>Equipment tracking</h4>
                                <ol class="em-track">
                                    <?php foreach ($statusOrder as $stepIndex => $step): ?>
                                        <?php
                                        // Returned is the last step, so once reached it counts as complete.
                                        $isDone = $stepIndex < $currentStep || ($step === 'returned' && $group['status'] === 'returned');
                                        $isCurrent = !$isDone && $stepIndex === $currentStep;
                                        $stepLog = $group['steps'][$step] ?? null;
                                        ?>
                                        <li class="<?php echo $isDone ? 'done' : ($isCurrent ? 'current' : 'todo'); ?>">
                                            <span class="em-track-dot" aria-hidden="true"><?php echo $isDone ? '&#10003;' : (int)($stepIndex + 1); ?></span>
                                            <span class="em-track-name"><?php echo htmlspecialchars(EQUIPMENT_STATUS_LABELS[$step]); ?></span>
                                            <?php if (($isDone || $isCurrent) && $stepLog): ?>
                                                <span class="em-track-meta"><?php echo htmlspecialchars(date('M j, g:i A', strtotime($stepLog['changed_at']))); ?></span>
                                                <span class="em-track-meta"><?php echo htmlspecialchars($stepLog['handled_by'] ? ($stepLog['staff_name'] ?? 'Unknown staff') : 'Unknown staff'); ?></span>
                                            <?php else: ?>
                                                <span class="em-track-meta">—</span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>

                            <?php if ($group['logs']): ?>
                                <div class="em-activity">
                                    <h4>Activity</h4>
                                    <ul>
                                        <?php foreach ($group['logs'] as $log): ?>
                                            <?php
                                            $who = $log['handled_by'] ? ($log['staff_name'] !== null ? staffShortName($log['staff_name']) : 'Unknown staff') : 'Unknown staff';
                                            $items = (int)$group['item_count'] . ' item' . ((int)$group['item_count'] === 1 ? '' : 's');
                                            $where = trim((string)$log['location_name']);
                                            if ($log['note'] !== null) {
                                                $what = $log['note'];
                                            } else {
                                                $what = [
                                                    'Reserved'   => 'reserved ' . $items . ($where !== '' ? ' for ' . $where : ''),
                                                    'Released'   => 'released ' . $items . ($where !== '' ? ' to ' . $where : ''),
                                                    'In Use'     => 'marked ' . $items . ' in use' . ($where !== '' ? ' at ' . $where : ''),
                                                    'For Return' => 'marked ' . $items . ' for return' . ($where !== '' ? ' from ' . $where : ''),
                                                    'Returned'   => 'returned ' . $items . ($where !== '' ? ' from ' . $where : ''),
                                                ][$log['status']] ?? strtolower($log['status']);
                                            }
                                            ?>
                                            <li>
                                                <time datetime="<?php echo htmlspecialchars(date('c', strtotime($log['changed_at']))); ?>"><?php echo htmlspecialchars(date('M j, g:i A', strtotime($log['changed_at']))); ?></time>
                                                · <strong><?php echo htmlspecialchars($who); ?></strong> <?php echo htmlspecialchars($what); ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <div class="em-card-actions">
                                <?php if ($canManageMovements && $isActive): ?>
                                    <?php
                                    $equipmentForModal = array_map(static function ($movement) {
                                        return ['name' => $movement['item_name'], 'quantity' => (int)$movement['quantity']];
                                    }, $group['movements']);
                                    $locationText = $loc['is_set'] ? equipmentLocationLabel($loc) : 'Not set';
                                    $noStaffAttr = !$drivers || !$helpers ? 'disabled title="An active driver and helper are required"' : '';
                                    ?>
                                    <button type="button" class="em-button em-button-secondary em-open-handler"
                                            data-registry-id="<?php echo (int)$group['registry_id']; ?>"
                                            data-transaction-name="<?php echo htmlspecialchars($group['deceased_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-handler-id="<?php echo (int)($trackingByRegistry[$group['registry_id']]['handler_id'] ?? 0); ?>">
                                        Change handler
                                    </button>
                                    <?php // Overdue path (unchanged): return pickup staff can be assigned before the In Use step. ?>
                                    <?php if ($group['return_due'] && !$group['return_pickup_assignment'] && $group['status'] === 'released'): ?>
                                        <button type="button" class="em-button em-button-secondary em-return-pickup-open"
                                                data-action="assign_return_pickup"
                                                data-registry-id="<?php echo (int)$group['registry_id']; ?>"
                                                data-deceased-name="<?php echo htmlspecialchars($group['deceased_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-service-name="<?php echo htmlspecialchars($serviceLine, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-destination="<?php echo htmlspecialchars($locationText, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-interment-end="<?php echo htmlspecialchars($group['interment_end_at'] ? date('F j, Y \a\t g:i A', strtotime($group['interment_end_at'])) : 'Interment End Not Set', ENT_QUOTES, 'UTF-8'); ?>"
                                                data-equipment="<?php echo htmlspecialchars(json_encode($equipmentForModal), ENT_QUOTES, 'UTF-8'); ?>"
                                                <?php echo $noStaffAttr; ?>>
                                            Assign return pickup
                                        </button>
                                    <?php endif; ?>

                                    <?php // ONE main button: the next step only. ?>
                                    <?php if ($group['status'] === 'reserved'): ?>
                                        <button type="button" class="em-button em-open-pickup"
                                                data-registry-id="<?php echo (int)$group['registry_id']; ?>"
                                                data-service-name="<?php echo htmlspecialchars($serviceLine, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-destination="<?php echo htmlspecialchars($locationText, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-equipment="<?php echo htmlspecialchars(json_encode($equipmentForModal), ENT_QUOTES, 'UTF-8'); ?>"
                                                <?php echo !$loc['is_set'] ? 'disabled title="Set the wake/interment location in the Deceased Registry first"' : $noStaffAttr; ?>>
                                            Mark as released
                                        </button>
                                    <?php elseif ($group['status'] === 'released'): ?>
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
                                            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
                                            <input type="hidden" name="registry_id" value="<?php echo (int)$group['registry_id']; ?>">
                                            <input type="hidden" name="action" value="in_use">
                                            <button type="submit" class="em-button">Mark as in use</button>
                                        </form>
                                    <?php elseif ($group['status'] === 'in_use' && $group['return_pickup_assignment']): ?>
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
                                            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
                                            <input type="hidden" name="registry_id" value="<?php echo (int)$group['registry_id']; ?>">
                                            <input type="hidden" name="action" value="for_return">
                                            <button type="submit" class="em-button">Mark as for return</button>
                                        </form>
                                    <?php elseif ($group['status'] === 'in_use'): ?>
                                        <button type="button" class="em-button em-return-pickup-open"
                                                data-action="for_return"
                                                data-registry-id="<?php echo (int)$group['registry_id']; ?>"
                                                data-deceased-name="<?php echo htmlspecialchars($group['deceased_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-service-name="<?php echo htmlspecialchars($serviceLine, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-destination="<?php echo htmlspecialchars($locationText, ENT_QUOTES, 'UTF-8'); ?>"
                                                data-interment-end="<?php echo htmlspecialchars($group['interment_end_at'] ? date('F j, Y \a\t g:i A', strtotime($group['interment_end_at'])) : 'Interment End Not Set', ENT_QUOTES, 'UTF-8'); ?>"
                                                data-equipment="<?php echo htmlspecialchars(json_encode($equipmentForModal), ENT_QUOTES, 'UTF-8'); ?>"
                                                <?php echo $noStaffAttr; ?>>
                                            Mark as for return
                                        </button>
                                    <?php elseif ($group['status'] === 'for_return'): ?>
                                        <?php
                                        $inspectionItems = [];
                                        foreach ($group['movements'] as $movement) {
                                            if ((int)$movement['remaining_quantity'] > 0 && $movement['status'] !== 'returned') {
                                                $inspectionItems[] = [
                                                    'id' => (int)$movement['id'],
                                                    'name' => $movement['item_name'],
                                                    'assigned' => (int)$movement['quantity'],
                                                    'remaining' => (int)$movement['remaining_quantity'],
                                                ];
                                            }
                                        }
                                        ?>
                                        <?php if ($inspectionItems): ?>
                                            <button type="button" class="em-button return em-open-inspection"
                                                    data-registry-id="<?php echo (int)$group['registry_id']; ?>"
                                                    data-transaction-name="<?php echo htmlspecialchars($group['deceased_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-inspection-items="<?php echo htmlspecialchars(json_encode($inspectionItems), ENT_QUOTES, 'UTF-8'); ?>">
                                                Mark as returned
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
    <dialog class="em-inspection-modal" id="em-inspection-modal" aria-labelledby="em-inspection-title">
        <div class="em-modal-header">
            <div>
                <span class="em-transaction" id="em-inspection-transaction"></span>
                <h3 id="em-inspection-title">Equipment Return Inspection</h3>
                <p>Enter quantities only for items being returned.</p>
            </div>
            <button type="button" class="em-modal-close" id="em-inspection-close" aria-label="Close inspection">&times;</button>
        </div>
        <form method="POST" id="em-inspection-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
            <input type="hidden" name="registry_id" id="em-inspection-registry">
            <input type="hidden" name="inspection_batch_token" value="<?php echo htmlspecialchars($inspectionBatchToken); ?>">
            <input type="hidden" name="action" value="return">
            <div class="em-inspection-items" id="em-inspection-items"></div>
            <div class="em-modal-actions">
                <button type="button" class="em-button em-button-secondary" id="em-inspection-cancel">Cancel</button>
                <button type="submit" class="em-button return" id="em-inspection-save">Save Inspection</button>
            </div>
        </form>
    </dialog>
    <dialog class="em-inspection-modal em-pickup-modal" id="em-pickup-modal" aria-labelledby="em-pickup-title">
        <div class="em-modal-header">
            <div>
                <span class="em-transaction" id="em-pickup-transaction"></span>
                <h3 id="em-pickup-title">Equipment Pickup Assignment</h3>
                <p>Assign a registered driver and helper before releasing equipment.</p>
            </div>
            <button type="button" class="em-modal-close" id="em-pickup-close" aria-label="Close assignment">&times;</button>
        </div>
        <form method="POST" id="em-pickup-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
            <input type="hidden" name="registry_id" id="em-pickup-registry">
            <input type="hidden" name="action" value="release">
            <div class="em-pickup-content">
                <dl class="em-pickup-summary">
                    <div><dt>Service Name</dt><dd id="em-pickup-service"></dd></div>
                    <div><dt>Destination</dt><dd id="em-pickup-destination"></dd></div>
                </dl>
                <div class="em-pickup-equipment">
                    <h4>Assigned Equipment</h4>
                    <ul id="em-pickup-equipment"></ul>
                </div>
                <div class="em-pickup-fields">
                    <label for="em-pickup-driver">Assigned Driver</label>
                    <select name="driver_id" id="em-pickup-driver" required>
                        <option value="">Select a driver</option>
                        <?php foreach ($drivers as $driver): ?>
                            <option value="<?php echo (int)$driver['id']; ?>"><?php echo htmlspecialchars($driver['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="em-pickup-helper">Assigned Helper</label>
                    <select name="helper_id" id="em-pickup-helper" required>
                        <option value="">Select a helper</option>
                        <?php foreach ($helpers as $helper): ?>
                            <option value="<?php echo (int)$helper['id']; ?>"><?php echo htmlspecialchars($helper['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (!$drivers || !$helpers): ?>
                    <p class="em-pickup-warning">An active registered <?php echo !$drivers && !$helpers ? 'driver and helper are' : (!$drivers ? 'driver is' : 'helper is'); ?> required before equipment can be released.</p>
                <?php endif; ?>
            </div>
            <div class="em-modal-actions">
                <button type="button" class="em-button em-button-secondary" id="em-pickup-cancel">Cancel</button>
                <button type="submit" class="em-button">Confirm Equipment Release</button>
            </div>
        </form>
    </dialog>
    <dialog class="em-inspection-modal em-pickup-modal" id="em-return-pickup-modal" aria-labelledby="em-return-pickup-title">
        <div class="em-modal-header">
            <div>
                <span class="em-transaction" id="em-return-pickup-transaction"></span>
                <h3 id="em-return-pickup-title">Equipment Return Pickup Assignment</h3>
                <p>Assign return pickup personnel. The return alert follows the current Interment End schedule in the Deceased Registry.</p>
            </div>
            <button type="button" class="em-modal-close" id="em-return-pickup-close" aria-label="Close return pickup assignment">&times;</button>
        </div>
        <form method="POST" id="em-return-pickup-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
            <input type="hidden" name="registry_id" id="em-return-pickup-registry">
            <input type="hidden" name="action" id="em-return-pickup-action">
            <div class="em-pickup-content">
                <dl class="em-pickup-summary">
                    <div><dt>Deceased Name</dt><dd id="em-return-pickup-deceased"></dd></div>
                    <div><dt>Service Name</dt><dd id="em-return-pickup-service"></dd></div>
                    <div><dt>Destination</dt><dd id="em-return-pickup-destination"></dd></div>
                    <div><dt>Interment End Date and Time</dt><dd id="em-return-pickup-interment"></dd></div>
                </dl>
                <div class="em-pickup-equipment">
                    <h4>Assigned Equipment</h4>
                    <ul id="em-return-pickup-equipment"></ul>
                </div>
                <div class="em-pickup-fields">
                    <label for="em-return-pickup-driver">Return Pickup Driver</label>
                    <select name="return_driver_id" id="em-return-pickup-driver" required>
                        <option value="">Select a driver</option>
                        <?php foreach ($drivers as $driver): ?>
                            <option value="<?php echo (int)$driver['id']; ?>"><?php echo htmlspecialchars($driver['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="em-return-pickup-helper">Return Pickup Helper</label>
                    <select name="return_helper_id" id="em-return-pickup-helper" required>
                        <option value="">Select a helper</option>
                        <?php foreach ($helpers as $helper): ?>
                            <option value="<?php echo (int)$helper['id']; ?>"><?php echo htmlspecialchars($helper['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="em-pickup-assigned-by">
                    <div><strong>Assigned By</strong> <?php echo htmlspecialchars($currentStaffName); ?></div>
                    <div><strong>Assignment Date and Time</strong> Automatically recorded when confirmed (<?php echo htmlspecialchars(date('M j, Y g:i A')); ?> local time)</div>
                </div>
                <?php if (!$drivers || !$helpers): ?>
                    <p class="em-pickup-warning">An active registered driver and helper are required before return pickup can be assigned.</p>
                <?php endif; ?>
            </div>
            <div class="em-modal-actions">
                <button type="button" class="em-button em-button-secondary" id="em-return-pickup-cancel">Cancel</button>
                <button type="submit" class="em-button">Confirm Return Pickup Assignment</button>
            </div>
        </form>
    </dialog>

    <dialog class="em-inspection-modal em-small-modal" id="em-handler-modal" aria-labelledby="em-handler-title">
        <div class="em-modal-header">
            <div>
                <span class="em-transaction" id="em-handler-transaction"></span>
                <h3 id="em-handler-title">Change handler</h3>
            </div>
            <button type="button" class="em-modal-close" data-close aria-label="Close">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
            <input type="hidden" name="registry_id" id="em-handler-registry">
            <input type="hidden" name="action" value="change_handler">
            <div class="em-pickup-fields">
                <label for="em-handler-select">Handled by</label>
                <select name="handled_by" id="em-handler-select">
                    <option value="">Unassigned</option>
                    <?php foreach ($activeStaff as $staffOption): ?>
                        <option value="<?php echo (int)$staffOption['id']; ?>"><?php echo htmlspecialchars($staffOption['full_name']); ?><?php
                            $roleLabel = staffRoleLabel($staffOption['role']);
                            echo $roleLabel !== '' ? ' · ' . htmlspecialchars($roleLabel) : ''; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="em-modal-actions">
                <button type="button" class="em-button em-button-secondary" data-close>Cancel</button>
                <button type="submit" class="em-button">Save handler</button>
            </div>
        </form>
    </dialog>

    <dialog class="em-inspection-modal em-small-modal" id="em-location-modal" aria-labelledby="em-location-title">
        <div class="em-modal-header">
            <div>
                <span class="em-transaction" id="em-location-transaction"></span>
                <h3 id="em-location-title">Equipment location</h3>
            </div>
            <button type="button" class="em-modal-close" data-close aria-label="Close">&times;</button>
        </div>
        <form method="POST" id="em-location-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($user->generateCSRFToken()); ?>">
            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($activeTab); ?>">
            <input type="hidden" name="registry_id" id="em-location-registry">
            <input type="hidden" name="action" value="change_location">
            <input type="hidden" name="location_mode" id="em-location-mode" value="record">
            <p class="em-location-status" id="em-location-status" aria-live="polite">Loading…</p>
            <div class="em-location-warning" id="em-location-warning" role="alert" hidden>
                Set the wake/interment location in the Deceased Registry first.
                <a id="em-location-registry-link" href="deceased_registry.php">Open record</a>
            </div>
            <fieldset class="em-location-fields" id="em-location-fields" disabled>
                <div class="em-location-head">
                    <span class="em-location-source" id="em-location-source">From interment record</span>
                    <button type="button" class="em-link-btn" id="em-location-unlock">Edit</button>
                </div>
                <div data-row="room">
                    <label for="em-location-room">Equipment location</label>
                    <select name="room_id" id="em-location-room"></select>
                </div>
                <div data-row="place">
                    <label for="em-location-place">Place name</label>
                    <input type="text" name="place_name" id="em-location-place" maxlength="150">
                </div>
                <div data-row="address">
                    <label for="em-location-address">Address</label>
                    <input type="text" name="address" id="em-location-address" maxlength="255">
                </div>
                <div class="em-location-switch" id="em-location-switch" hidden>
                    <button type="button" class="em-link-btn" data-switch="room">Use a chapel room</button>
                    <button type="button" class="em-link-btn" data-switch="other">Use a residence / other venue</button>
                </div>
            </fieldset>
            <div class="em-modal-actions">
                <button type="submit" class="em-button em-button-secondary" id="em-location-reset" name="location_mode" value="record" hidden>Use interment record</button>
                <button type="button" class="em-button em-button-secondary" data-close>Cancel</button>
                <button type="submit" class="em-button" id="em-location-save" disabled>Save location</button>
            </div>
        </form>
    </dialog>
</div>
<script src="../assets/js/equipment_movements.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/equipment_movements.js') ?: time(); ?>" defer></script>

<link rel="stylesheet" href="../assets/css/equipment_movements.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/equipment_movements.css') ?: time(); ?>">

<script>
(() => {
    const nextReturnDue = <?php echo $nextReturnDue !== null ? (int)$nextReturnDue : 'null'; ?>;
    const activeMovementsView = <?php echo $activeTab === 'active' ? 'true' : 'false'; ?>;
    if (activeMovementsView && nextReturnDue !== null) {
        const reloadDelay = Math.max(1000, nextReturnDue * 1000 - Date.now() + 1000);
        window.setTimeout(() => window.location.reload(), Math.min(reloadDelay, 2147483000));
    }
    if (activeMovementsView) {
        window.setInterval(() => window.location.reload(), 60000);
    }

    const returnPickupModal = document.getElementById('em-return-pickup-modal');
    const returnPickupForm = document.getElementById('em-return-pickup-form');
    const returnPickupDriver = document.getElementById('em-return-pickup-driver');
    const returnPickupHelper = document.getElementById('em-return-pickup-helper');
    document.querySelectorAll('.em-return-pickup-open').forEach((button) => {
        button.addEventListener('click', () => {
            const equipment = JSON.parse(button.dataset.equipment || '[]');
            const equipmentList = document.getElementById('em-return-pickup-equipment');
            equipmentList.replaceChildren();
            document.getElementById('em-return-pickup-transaction').textContent = `Transaction #${button.dataset.registryId}`;
            document.getElementById('em-return-pickup-deceased').textContent = button.dataset.deceasedName;
            document.getElementById('em-return-pickup-service').textContent = button.dataset.serviceName;
            document.getElementById('em-return-pickup-destination').textContent = button.dataset.destination;
            document.getElementById('em-return-pickup-interment').textContent = button.dataset.intermentEnd;
            equipment.forEach((item) => {
                const row = document.createElement('li');
                const name = document.createElement('span');
                name.textContent = item.name;
                const quantity = document.createElement('strong');
                quantity.textContent = `Qty: ${item.quantity}`;
                row.append(name, quantity);
                equipmentList.append(row);
            });
            returnPickupForm.reset();
            document.getElementById('em-return-pickup-registry').value = button.dataset.registryId;
            document.getElementById('em-return-pickup-action').value = button.dataset.action;
            returnPickupModal.showModal();
        });
    });
    document.getElementById('em-return-pickup-close').addEventListener('click', () => returnPickupModal.close());
    document.getElementById('em-return-pickup-cancel').addEventListener('click', () => returnPickupModal.close());
    returnPickupForm.addEventListener('submit', (event) => {
        if (!returnPickupForm.reportValidity()) {
            event.preventDefault();
            return;
        }
        if (returnPickupDriver.value === returnPickupHelper.value) {
            event.preventDefault();
            window.alert('The same staff member cannot be assigned as both return driver and helper.');
            return;
        }
        const confirmation = document.getElementById('em-return-pickup-action').value === 'for_return'
            ? 'Save return pickup personnel, then mark this transaction For Return?'
            : 'Save the return pickup personnel for this transaction?';
        if (!window.confirm(confirmation)) {
            event.preventDefault();
        }
    });

    const pickupModal = document.getElementById('em-pickup-modal');
    const pickupForm = document.getElementById('em-pickup-form');
    const pickupDriver = document.getElementById('em-pickup-driver');
    const pickupHelper = document.getElementById('em-pickup-helper');
    document.querySelectorAll('.em-open-pickup').forEach((button) => {
        button.addEventListener('click', () => {
            const equipment = JSON.parse(button.dataset.equipment || '[]');
            const equipmentList = document.getElementById('em-pickup-equipment');
            equipmentList.replaceChildren();
            document.getElementById('em-pickup-transaction').textContent = `Transaction #${button.dataset.registryId}`;
            document.getElementById('em-pickup-service').textContent = button.dataset.serviceName;
            document.getElementById('em-pickup-destination').textContent = button.dataset.destination;
            equipment.forEach((item) => {
                const row = document.createElement('li');
                const name = document.createElement('span');
                name.textContent = item.name;
                const quantity = document.createElement('strong');
                quantity.textContent = `Qty: ${item.quantity}`;
                row.append(name, quantity);
                equipmentList.append(row);
            });
            pickupForm.reset();
            document.getElementById('em-pickup-registry').value = button.dataset.registryId;
            pickupModal.showModal();
        });
    });
    document.getElementById('em-pickup-close').addEventListener('click', () => pickupModal.close());
    document.getElementById('em-pickup-cancel').addEventListener('click', () => pickupModal.close());
    pickupForm.addEventListener('submit', (event) => {
        if (!pickupForm.reportValidity()) {
            event.preventDefault();
            return;
        }
        if (pickupDriver.value === pickupHelper.value) {
            event.preventDefault();
            window.alert('The same staff member cannot be assigned as both driver and helper.');
            return;
        }
        if (!window.confirm('Assign the selected driver and helper, then mark this equipment as released?')) {
            event.preventDefault();
        }
    });

    const modal = document.getElementById('em-inspection-modal');
    const form = document.getElementById('em-inspection-form');
    const itemsContainer = document.getElementById('em-inspection-items');
    const saveInspection = document.getElementById('em-inspection-save');
    const conditionOptions = [
        ['good', 'Good'],
        ['damaged', 'Damaged'],
        ['not_working', 'Not Working'],
    ];

    const createQuantityBox = (item, value, label) => {
        const box = document.createElement('label');
        box.className = `em-qty-box ${value}`;
        const title = document.createElement('span');
        title.textContent = label;
        const quantity = document.createElement('input');
        quantity.type = 'number';
        quantity.name = `inspection[${item.id}][${value}][quantity]`;
        quantity.min = '0';
        quantity.step = '1';
        quantity.placeholder = '0';
        quantity.dataset.condition = value;
        box.append(title, quantity);
        return box;
    };

    const updateInspectionCard = (card) => {
        const quantityOf = (condition) =>
            Number(card.querySelector(`input[data-condition="${condition}"]`).value) || 0;
        const quantities = card.querySelectorAll('input[type="number"]');
        const total = [...quantities].reduce((sum, input) => sum + (Number(input.value) || 0), 0);
        const remaining = Number(card.dataset.remaining);
        const needsRemarks = quantityOf('damaged') > 0 || quantityOf('not_working') > 0;
        const remarks = card.querySelector('.em-inspection-remarks');
        const error = card.querySelector('.em-inspection-error');

        remarks.hidden = !needsRemarks;
        remarks.required = needsRemarks;
        error.hidden = total <= remaining;
        error.textContent = `Total cannot exceed the outstanding quantity of ${remaining}.`;
        card.classList.toggle('invalid', total > remaining);
        // The backend rejects remarks without a quantity, so only fill the conditions in use.
        ['damaged', 'not_working'].forEach((condition) => {
            card.querySelector(`input[data-remarks-for="${condition}"]`).value =
                quantityOf(condition) > 0 ? remarks.value : '';
        });
        saveInspection.disabled = itemsContainer.querySelector('.em-inspection-item.invalid') !== null;
    };

    itemsContainer.addEventListener('input', (event) => {
        const card = event.target.closest('.em-inspection-item');
        if (card) updateInspectionCard(card);
    });

    document.querySelectorAll('.em-open-inspection').forEach((button) => {
        button.addEventListener('click', () => {
            const items = JSON.parse(button.dataset.inspectionItems || '[]');
            itemsContainer.replaceChildren();
            document.getElementById('em-inspection-registry').value = button.dataset.registryId;
            document.getElementById('em-inspection-transaction').textContent =
                `Transaction #${button.dataset.registryId} — ${button.dataset.transactionName}`;

            items.forEach((item) => {
                const card = document.createElement('section');
                card.className = 'em-inspection-item';
                card.dataset.remaining = String(item.remaining);
                const top = document.createElement('div');
                top.className = 'em-inspection-top';
                const heading = document.createElement('h4');
                heading.textContent = item.name;
                const outstanding = document.createElement('span');
                outstanding.className = 'em-outstanding-pill';
                outstanding.textContent = `Outstanding: ${item.remaining}`;
                top.append(heading, outstanding);

                const fields = document.createElement('div');
                fields.className = 'em-qty-row';
                conditionOptions.forEach(([value, label]) => {
                    fields.append(createQuantityBox(item, value, label));
                });

                // Missing stays available so lost units can still close a transaction.
                const missingBox = createQuantityBox(item, 'missing', 'Missing');
                missingBox.hidden = true;
                const missingToggle = document.createElement('button');
                missingToggle.type = 'button';
                missingToggle.className = 'em-missing-toggle';
                missingToggle.textContent = '+ Record missing units';
                missingToggle.addEventListener('click', () => {
                    missingBox.hidden = false;
                    missingToggle.hidden = true;
                    missingBox.querySelector('input').focus();
                });

                const remarks = document.createElement('textarea');
                remarks.className = 'em-inspection-remarks';
                remarks.maxLength = 4000;
                remarks.rows = 2;
                remarks.placeholder = 'Describe the damage or defect (required)';
                remarks.setAttribute('aria-label', `Damage remarks for ${item.name}`);
                remarks.hidden = true;

                const error = document.createElement('p');
                error.className = 'em-inspection-error';
                error.setAttribute('role', 'alert');
                error.hidden = true;

                card.append(top, fields, missingToggle, missingBox, remarks, error);
                ['damaged', 'not_working'].forEach((condition) => {
                    const hiddenRemarks = document.createElement('input');
                    hiddenRemarks.type = 'hidden';
                    hiddenRemarks.name = `inspection[${item.id}][${condition}][remarks]`;
                    hiddenRemarks.dataset.remarksFor = condition;
                    card.append(hiddenRemarks);
                });
                itemsContainer.append(card);
            });
            saveInspection.disabled = false;
            modal.showModal();
        });
    });

    document.getElementById('em-inspection-close').addEventListener('click', () => modal.close());
    document.getElementById('em-inspection-cancel').addEventListener('click', () => modal.close());
    form.addEventListener('submit', (event) => {
        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }
        const quantityInputs = [...itemsContainer.querySelectorAll('input[type="number"]')];
        const selected = quantityInputs.filter((quantity) => Number(quantity.value) > 0);
        if (selected.length === 0) {
            event.preventDefault();
            window.alert('Inspect at least one equipment item before confirming the return.');
            return;
        }
        for (const card of itemsContainer.querySelectorAll('.em-inspection-item')) {
            const quantities = [...card.querySelectorAll('input[type="number"]')];
            const total = quantities.reduce((sum, input) => sum + (Number(input.value) || 0), 0);
            if (total > Number(card.dataset.remaining)) {
                event.preventDefault();
                window.alert('The combined inspected quantities cannot exceed the outstanding assigned quantity.');
                return;
            }
            const remarks = card.querySelector('.em-inspection-remarks');
            if (remarks.required && !remarks.value.trim()) {
                event.preventDefault();
                window.alert('Damage remarks are required for damaged or non-working equipment.');
                remarks.focus();
                return;
            }
        }
        if (!window.confirm('Save these equipment condition inspections and update inventory? This cannot be undone.')) {
            event.preventDefault();
            return;
        }
        // Zero means skipped; the backend expects those quantities blank.
        quantityInputs.forEach((quantity) => {
            if (Number(quantity.value) === 0) quantity.value = '';
        });
    });
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
