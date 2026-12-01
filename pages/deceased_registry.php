<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';
require_once __DIR__ . '/../classes/DeceasedRegistry.php';
require_once __DIR__ . '/../classes/Activity.php';
require_once __DIR__ . '/../classes/ChangeApprovalRequest.php';
require_once __DIR__ . '/../classes/ChapelPricing.php';
require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../classes/Schedule.php';
require_once __DIR__ . '/../classes/BillingService.php';
require_once __DIR__ . '/../classes/ChapelTime.php';
require_once __DIR__ . '/../classes/HoldingAssignment.php';
require_once __DIR__ . '/../includes/chapel_room_schema.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';
require_once __DIR__ . '/../includes/dynamic_chapel_benefits.php';
require_once __DIR__ . '/../sql/create_deceased_custom_items_table.php';
require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$isAdmin           = $user->isAdmin();
$canApproveRegistry = $isAdmin || $user->isHeadManager();
$canManageRegistry = $isAdmin || $user->isHeadManager() || $user->isOfficeStaff();
// Delete also needs the per-user Delete permission (Staff have it off by default).
$canDeleteRegistry = ($canApproveRegistry || $user->isOfficeStaff()) && currentUserCan('deceased_registry', 'delete');
$csrfToken         = $user->generateCSRFToken();

$registry    = new DeceasedRegistry();
$reservation = new Reservation();
$dbConn = Database::getInstance()->getConnection();
ensureChapelRoomSchema($dbConn);
ensureChapelScheduleSchema($dbConn);
ensureBillingSchema($dbConn);
ensureDeceasedCustomItemsTable($dbConn);
ensureDeceasedServiceEquipmentTable($dbConn);
ensureChapelOnlyEquipmentSchema($dbConn);

$error   = '';
$success = '';
$changeWasSubmitted = false;
// Result of the automatic chapel booking for the toast: action, chapel name, start/end, schedule link.
$chapelBooking = null;
$chapelBookingConflict = false;
$holdNeedsConfirm = false; // holding would lock the current family's wake end: staff must confirm first
$registryBilling = null; // ['account_id', 'total', 'contract_price'] after a save

/**
 * Create/move/cancel the reservation's chapel booking to match the saved registry record.
 * Runs inside the registry save transaction; throws ChapelBookingException to roll it back.
 */
function syncRegistryChapelBooking(PDO $pdo, array $payload, $isChapelBooking, $chapelStart, $chapelEnd, $staffId, $canBypassLock, $registryId = 0, $hold = null) {
    // Linked records book under their reservation; walk-in Chapel Only records under the registry id.
    $reservationId = (int)($payload['reservation_id'] ?? 0);
    $recordId = (int)$registryId;
    $registryId = $reservationId ? 0 : (int)$registryId;
    if ($reservationId < 1 && $registryId < 1) return null;
    $schedule = new Schedule();

    // Holding room: the family waits for an occupied chapel ($hold = ['any' => bool, 'confirm_lock' => bool]).
    $holding = new HoldingAssignment($pdo, $staffId);
    $activeHold = $recordId ? $holding->activeForRegistry($recordId, true) : null;
    if ($activeHold && $isChapelBooking && !$hold
        && (int)$payload['chapel_id'] === (int)$activeHold['target_chapel_id'] && $chapelStart === $activeHold['expected_transfer_at']) {
        $hold = ['any' => !$activeHold['preferred_chapel_id'], 'confirm_lock' => true]; // re-saved unchanged: keep waiting
    }
    if ($isChapelBooking && $hold) {
        $preferredId = !empty($hold['any']) ? 0 : (int)$payload['chapel_id'];
        $minutes = (int)ceil((strtotime($chapelEnd) - strtotime($chapelStart)) / 60);
        if ($activeHold && ((int)$activeHold['preferred_chapel_id'] !== $preferredId || (int)$activeHold['duration_minutes'] !== $minutes)) {
            $holding->cancel((int)$activeHold['id'], 'Hold changed from the Deceased Registry'); // a different wait replaces it
        }
        $assignment = $holding->create([
            'registry_id' => $recordId,
            'reservation_id' => $reservationId,
            'preferred_chapel_id' => $preferredId,
            'start' => $chapelStart,
            'seconds' => strtotime($chapelEnd) - strtotime($chapelStart),
            'confirm_lock' => !empty($hold['confirm_lock']),
        ]);
        $names = $pdo->prepare('SELECT (SELECT name FROM chapels WHERE id = ?), (SELECT name FROM chapels WHERE id = ?)');
        $names->execute([(int)$assignment['target_chapel_id'], (int)$assignment['holding_room_id']]);
        [$targetName, $holdingName] = $names->fetch(PDO::FETCH_NUM);
        return ['action' => 'held', 'schedule_id' => (int)$assignment['target_schedule_id'], 'chapel_name' => (string)$targetName,
                'holding_room' => (string)$holdingName, 'status' => $assignment['status'],
                'start' => $assignment['expected_transfer_at'], 'end' => $chapelEnd, 'days' => (int)$payload['chapel_days']];
    }
    // Booking directly (or no chapel any more): the family no longer waits in holding.
    if ($activeHold) $holding->cancel((int)$activeHold['id'], 'Booked directly from the Deceased Registry');

    if (!$isChapelBooking) {
        $cancelledId = $schedule->cancelChapelBooking($reservationId, $staffId, $registryId);
        return $cancelledId ? ['action' => 'cancelled', 'schedule_id' => $cancelledId] : null;
    }

    $clientName = '';
    if ($reservationId) {
        $nameStmt = $pdo->prepare('SELECT family_name FROM reservations WHERE id = ?');
        $nameStmt->execute([$reservationId]);
        $clientName = trim((string)$nameStmt->fetchColumn());
    }
    $clientName = $clientName ?: trim((string)($payload['informant_name'] ?? '')) ?: trim($payload['first_name'] . ' ' . $payload['last_name']);

    $result = $schedule->syncChapelBooking($reservationId, (int)$payload['chapel_id'], $chapelStart, $chapelEnd, $clientName, $staffId, $canBypassLock, $registryId);
    $roomStmt = $pdo->prepare('SELECT name FROM chapels WHERE id = ?');
    $roomStmt->execute([(int)$payload['chapel_id']]);
    return $result + [
        'chapel_name' => (string)$roomStmt->fetchColumn(),
        'start' => $chapelStart,
        'end' => $chapelEnd,
        'days' => (int)$payload['chapel_days'],
    ];
}

function normalizeLocalDateTime($value) {
    if (!is_string($value)) return '';
    $value = trim($value);
    if ($value === '') return '';
    $value = str_replace('T', ' ', $value);
    if (strlen($value) === 16) $value .= ':00';
    return $value;
}

// True when the chapel is already booked (schedules or another Chapel Only wake) within the range.
function registryChapelWakeConflict($pdo, $chapelId, $start, $end, $excludeRecordId = 0, $reservationId = 0) {
    // Shared overlap rules (schedules + Chapel Only wakes) live in Chapel::findConflicts.
    return (new Chapel())->getConflict((int)$chapelId, $start, $end, (int)$reservationId, false, (int)$excludeRecordId) !== null;
}

function registryCauseRequiresAutopsy($cause) {
    return is_scalar($cause) && preg_match('/\b(accident(?:al)?|vehicular|crash)\b/i', (string)$cause) === 1;
}

function registryChecklistHasDocument($checklist, $document) {
    if (!is_array($checklist)) return false;
    foreach ($checklist as $item) {
        $value = is_array($item) ? ($item['value'] ?? '') : $item;
        if (is_string($value) && strcasecmp(trim($value), $document) === 0) return true;
    }
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!$user->validateCSRFToken($token)) {
        $error = 'Invalid CSRF token.';
    } elseif (!$canManageRegistry) {
        $error = 'You do not have permission to manage deceased records.';
    } else {
        $action = $_POST['action'] ?? '';
        $id     = (int)($_POST['id'] ?? 0);
        requirePermission('deceased_registry', ['create' => 'create', 'delete' => 'delete'][$action] ?? 'edit');
        $customItems = [];
        $customItemsError = '';
        if ($action === 'create' || $action === 'update') {
            $customItemFields = [
                'custom_item_name' => $_POST['custom_item_name'] ?? [],
                'custom_item_desc' => $_POST['custom_item_desc'] ?? [],
                'custom_item_qty' => $_POST['custom_item_qty'] ?? [],
                'custom_item_unit' => $_POST['custom_item_unit'] ?? [],
                'custom_item_price' => $_POST['custom_item_price'] ?? [],
            ];
            foreach ($customItemFields as $values) {
                if (!is_array($values)) {
                    $customItemsError = 'Invalid custom item details.';
                    break;
                }
            }
            if ($customItemsError === '') {
                foreach ($customItemFields['custom_item_name'] as $index => $rawName) {
                    if (!is_scalar($rawName)) {
                        $customItemsError = 'Invalid custom item name.';
                        break;
                    }
                    $itemName = trim((string)$rawName);
                    if ($itemName === '') continue;
                    $rawQuantity = $customItemFields['custom_item_qty'][$index] ?? '1';
                    $rawPrice = $customItemFields['custom_item_price'][$index] ?? '0';
                    if (!is_scalar($rawQuantity) || !is_scalar($rawPrice)) {
                        $customItemsError = 'Invalid custom item details.';
                        break;
                    }
                    $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
                    $price = is_numeric($rawPrice) ? (float)$rawPrice : false;
                    if (!$quantity || $price === false || !is_finite($price) || $price < 0) {
                        $customItemsError = 'Custom item quantities must be positive whole numbers and prices cannot be negative.';
                        break;
                    }
                    $description = $customItemFields['custom_item_desc'][$index] ?? '';
                    $unit = $customItemFields['custom_item_unit'][$index] ?? 'pcs';
                    if (!is_scalar($description) || !is_scalar($unit)) {
                        $customItemsError = 'Invalid custom item details.';
                        break;
                    }
                    $customItems[] = [
                        'item_name' => substr($itemName, 0, 255),
                        'description' => trim((string)$description),
                        'quantity' => $quantity,
                        'unit' => substr(trim((string)$unit) ?: 'pcs', 0, 50),
                        'price' => $price,
                    ];
                }
            }
        }

        $registrationType = DeceasedRegistry::normalizeRegistrationType($_POST['registration_type'] ?? 'full_service');
        $isChapelOnly = $registrationType === 'chapel_only';
        $serviceScope = $isChapelOnly
            ? 'chapel'
            : DeceasedRegistry::normalizeServiceScope($_POST['service_scope'] ?? 'travel');
        $requiresChapel = ($serviceScope === 'chapel');
        $rawChapelId = $_POST['chapel_id'] ?? '';
        $otherChapelSelected = !$isChapelOnly && is_string($rawChapelId) && $rawChapelId === 'other';
        $chapelId = !$otherChapelSelected && $rawChapelId !== ''
            ? filter_var($rawChapelId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : null;
        $roomRateTypeInput = $_POST['room_rate_type'] ?? 'standard';

        $arrangementKey      = strtolower(str_replace('-', '', $_POST['arrangement_type'] ?? ''));
        $contractNumberInput = ''; // Generated on the server after successful insertion.

        $payload = [
            'service_scope'          => $serviceScope,
            'reservation_id'         => $_POST['reservation_id'] ?? null,
            'service_package_id'     => ($_POST['service_package_id'] ?? '') !== '' ? (int)$_POST['service_package_id'] : null,
            'room_id'                => null,
            'room_days'              => null,
            'room_rate'              => null,
            'room_subtotal'          => null,
            'chapel_id'              => $chapelId ?: null,
            'chapel_other_name'      => $serviceScope === 'chapel' && $otherChapelSelected && is_scalar($_POST['chapel_other_name'] ?? '')
                ? trim((string)($_POST['chapel_other_name'] ?? ''))
                : '',
            'chapel_days'            => ($_POST['chapel_days'] ?? '') !== '' ? (int)$_POST['chapel_days'] : null,
            'chapel_rate'            => null,
            'room_rate_type'         => in_array($roomRateTypeInput, ['standard', 'senior'], true)
                ? $roomRateTypeInput
                : 'standard',
            'chapel_subtotal'        => null,
            'travel_location'        => $serviceScope === 'travel' && is_scalar($_POST['travel_location'] ?? '')
                ? trim((string)($_POST['travel_location'] ?? ''))
                : '',
            'interment_location'     => $serviceScope === 'home' && is_scalar($_POST['interment_location'] ?? '')
                ? trim((string)($_POST['interment_location'] ?? ''))
                : '',
            'interment_date'         => $serviceScope === 'home' && is_scalar($_POST['interment_date'] ?? '')
                ? trim((string)($_POST['interment_date'] ?? ''))
                : null,
            'interment_time'         => $serviceScope === 'home' && is_scalar($_POST['interment_time'] ?? '')
                ? trim((string)($_POST['interment_time'] ?? ''))
                : null,
            'arrangement_type'       => $_POST['arrangement_type'] ?? '',
            'casket_type'            => '', // Always resolved from selected package server-side.
            'contract_number'        => $contractNumberInput,
            'contract_price'         => null,
            'lgu_type'               => is_string($_POST['lgu_type'] ?? null) ? trim($_POST['lgu_type']) : '',
            'upgrade_to'             => $_POST['upgrade_to_lgu'] ?? ($_POST['upgrade_to_preneed'] ?? ''),
            'requirements_checklist' => !empty($_POST['requirements_checklist'])
                                            ? json_encode(array_values($_POST['requirements_checklist']))
                                            : null,
            'splpi_lpa_number'       => $_POST['splpi_lpa_number'] ?? '',
            'plan_holder_name'       => $_POST['plan_holder_name'] ?? '',
            'plan_holder_dob'        => $_POST['plan_holder_dob'] ?? null,
            'plan_type'              => $_POST['plan_type'] ?? '',
            'first_name'             => $_POST['first_name'] ?? '',
            'middle_name'            => $_POST['middle_name'] ?? '',
            'last_name'              => $_POST['last_name'] ?? '',
            'suffix'                 => $_POST['suffix'] ?? '',
            'age'                    => null,
            'gender'                 => $_POST['gender'] ?? '',
            'civil_status'           => $_POST['civil_status'] ?? '',
            'nationality'            => $_POST['nationality'] ?? '',
            'religion'               => $_POST['religion'] ?? '',
            'occupation'             => $_POST['occupation'] ?? '',
            'address'                => $_POST['address'] ?? '',
            'date_of_birth'          => $_POST['date_of_birth'] ?? null,
            'date_of_death'          => $_POST['date_of_death'] ?? null,
            'time_of_death'          => ($_POST['time_of_death'] ?? '') !== '' ? $_POST['time_of_death'] : null,
            'place_of_death'         => $_POST['place_of_death'] ?? '',
            'cause_of_death'         => $_POST['cause_of_death'] ?? '',
            'spouse_name'            => $_POST['spouse_name'] ?? '',
            'father_name'            => $_POST['father_name'] ?? '',
            'mother_maiden_name'     => $_POST['mother_maiden_name'] ?? '',
            'notes'                  => $_POST['notes'] ?? '',
            'registration_type'      => $registrationType,
            'wake_start'             => $isChapelOnly ? normalizeLocalDateTime($_POST['wake_start'] ?? '') : '',
            'wake_end'               => $isChapelOnly ? normalizeLocalDateTime($_POST['wake_end'] ?? '') : '',
            'informant_name'         => '',
            'informant_relationship' => '',
            'informant_contact'      => '',
            'informant_address'      => '',
            'burial_place'           => '',
            'burial_datetime'        => $isChapelOnly ? normalizeLocalDateTime($_POST['burial_datetime'] ?? '') : '',
        ];

        // Automatic chapel booking (full-service Chapel with a real room); set during validation below.
        $isChapelBooking = false;
        $chapelStart = $chapelEnd = null;
        $payload['chapel_start'] = null;
        // "Wait in holding" chosen in the chapel picker (HoldingAssignment): the room may be occupied.
        $holdRequest = ($_POST['placement_mode'] ?? '') === 'hold'
            ? ['any' => ($_POST['hold_any'] ?? '') === '1', 'confirm_lock' => ($_POST['hold_confirm_lock'] ?? '') === '1']
            : null;

        // Chapel Only: no package, arrangement details or requirements; chapel days follow the wake dates.
        $wakeStartAt = $wakeEndAt = false;
        $validWake = false;
        $chapelOnlyInfoError = '';
        if ($isChapelOnly) {
            foreach (['informant_name', 'informant_relationship', 'informant_contact', 'informant_address', 'burial_place'] as $field) {
                $payload[$field] = is_scalar($_POST[$field] ?? '') ? trim((string)($_POST[$field] ?? '')) : '';
            }
            foreach (['lgu_type', 'upgrade_to', 'splpi_lpa_number', 'plan_holder_name', 'plan_type'] as $field) {
                $payload[$field] = '';
            }
            $payload['service_package_id'] = null;
            $payload['plan_holder_dob'] = null;
            $payload['arrangement_type'] = 'Chapel Only';
            $payload['room_rate_type'] = 'standard';
            $payload['chapel_other_name'] = '';

            $wakeStartAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $payload['wake_start']);
            $wakeEndAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $payload['wake_end']);
            $validWake = $wakeStartAt && $wakeEndAt
                && $wakeStartAt->format('Y-m-d H:i:s') === $payload['wake_start']
                && $wakeEndAt->format('Y-m-d H:i:s') === $payload['wake_end']
                && $wakeEndAt > $wakeStartAt;
            // 24-hour blocks from wake start (not calendar days).
            $payload['chapel_days'] = $validWake
                ? ChapelTime::blocksBetween($payload['wake_start'], $payload['wake_end'])
                : null;

            $burialAt = $payload['burial_datetime'] !== ''
                ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $payload['burial_datetime'])
                : null;
            if (!in_array($payload['gender'], ['Male', 'Female'], true)) {
                $chapelOnlyInfoError = 'Select the sex of the deceased.';
            } elseif ($payload['informant_name'] === '' || $payload['informant_contact'] === ''
                || !in_array($payload['informant_relationship'], ['Spouse', 'Child', 'Sibling', 'Parent', 'Other'], true)) {
                $chapelOnlyInfoError = 'Enter the informant full name, relationship, and contact number.';
            } elseif ($burialAt === false || ($burialAt && $burialAt->format('Y-m-d H:i:s') !== $payload['burial_datetime'])) {
                $chapelOnlyInfoError = 'Enter a valid burial date and time.';
            }
        }

        $birthDateInput = is_string($payload['date_of_birth']) ? $payload['date_of_birth'] : '';
        $deathDateInput = is_string($payload['date_of_death']) ? $payload['date_of_death'] : '';
        $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDateInput);
        $deathDate = DateTimeImmutable::createFromFormat('!Y-m-d', $deathDateInput);
        $validBirthDate = $birthDate && $birthDate->format('Y-m-d') === $birthDateInput;
        $validDeathDate = $deathDate && $deathDate->format('Y-m-d') === $deathDateInput;
        $payload['age'] = $validBirthDate && $validDeathDate && $birthDate <= $deathDate
            ? $birthDate->diff($deathDate)->y
            : null;

        $registryDefaultRequirements = [
            'BHERT',
            'Valid ID',
            'Endo Letter',
            'Indigency Certificate',
            'Death Cert',
            'Cash Deposit',
            'Cash Refund',
            'Guarantee Letter',
        ];
        $registryPreNeedRequirements = [
            'LPA',
            'COFP',
            'Call Slip',
            'Ass. Fee',
            'Interment and Guest Book',
            'Affidavit',
            'Valid ID',
            'Photo for Tarp (max 60 pics)',
            'Flower',
            'Tribute',
        ];
        $lguRequirements = [
            'LGU Opol Service' => [
                "Mayor's Office (2 copies)",
                'MSWD Guarantee Letter (2 copies)',
                'Registered Death Certificate (photocopy, 2 copies)',
                'Brgy. Certificate of Indigency / Burial Assistance (2 copies)',
                'Valid ID (of processor) (2 copies)',
                'Eligibility Intake (2 copies)',
            ],
            'CSWD Service (Mayor Klarex Uy)' => [
                'Funeral Service Contract (2 copies)',
                'Barangay Certificate of Indigency for Burial Assistance (2 copies)',
                'Photocopy of Valid ID (Family Representative) (2 copies)',
                'Death Certificate, Registered (Photocopy) (2 copies)',
                "Guaranteed Letter from Mayor's Office (2 copies)",
            ],
            'LGU Service (Capitan Kikang Uy)' => [
                'Barangay Certificate of Indigency (2 copies)',
                'Photocopy of Valid ID (Family Representative) (2 copies)',
                'Death Certificate, Registered (Photocopy) (2 copies)',
                'Acknowledgment from Brgy. Carmen (2 copies)',
            ],
        ];
        $lguTypeIsValid = isset($lguRequirements[$payload['lgu_type']]);
        $causeRequiresAutopsy = registryCauseRequiresAutopsy($payload['cause_of_death']);
        $allowedChecklist = $registryDefaultRequirements;
        if ($causeRequiresAutopsy) {
            $allowedChecklist[] = 'Autopsy Report';
        }
        if ($payload['arrangement_type'] === 'LGU' && $lguTypeIsValid) {
            $allowedChecklist = array_merge($allowedChecklist, $lguRequirements[$payload['lgu_type']]);
        } elseif ($payload['arrangement_type'] === 'Pre-Need') {
            $allowedChecklist = array_merge($allowedChecklist, $registryPreNeedRequirements);
        }
        $deathCertificateSubmitted = registryChecklistHasDocument($_POST['requirements_checklist'] ?? [], 'Death Cert')
            || registryChecklistHasDocument($_POST['requirements_checklist'] ?? [], 'Death Certificate');
        $autopsyReportSubmitted = registryChecklistHasDocument($_POST['requirements_checklist'] ?? [], 'Autopsy Report');
        if ($deathCertificateSubmitted && (!$causeRequiresAutopsy || $autopsyReportSubmitted)) {
            $allowedChecklist[] = 'Embalming Consent';
        }
        $allowedChecklist = array_values(array_unique($allowedChecklist));
        $submittedChecklist = $_POST['requirements_checklist'] ?? [];
        $submittedChecklist = is_array($submittedChecklist)
            ? array_values(array_filter($submittedChecklist, 'is_string'))
            : [];
        $selectedRequirements = array_values(array_intersect($allowedChecklist, $submittedChecklist));
        if (!$deathCertificateSubmitted || ($causeRequiresAutopsy && !$autopsyReportSubmitted)) {
            $selectedRequirements = array_values(array_diff($selectedRequirements, ['Embalming Consent']));
        }
        $payload['requirements_checklist'] = $selectedRequirements && !$isChapelOnly
            ? json_encode($selectedRequirements)
            : null;

        // Conditional room services activate only when chapel is selected.
        $packageIncludesRoomService = false;
        $dynamicChapelBenefit = null;
        if ($requiresChapel && $chapelId && !empty($payload['service_package_id'])) {
            try {
                $dynamicChapelBenefit = resolveDynamicChapelBenefit(
                    Database::getInstance()->getConnection(),
                    (int)$payload['service_package_id'],
                    (int)$chapelId,
                    max(1, (int)($payload['chapel_days'] ?? 1)),
                    ($payload['room_rate_type'] ?? 'standard') === 'senior' ? 'senior' : 'standard'
                );
                $packageIncludesRoomService = $dynamicChapelBenefit !== null;
            } catch (Throwable $e) {
                error_log('Conditional chapel lookup failed: ' . $e->getMessage());
            }
        }
        $wantsRoomSchedule = $requiresChapel && $packageIncludesRoomService;

        $serviceDetailsError = !$isChapelOnly && empty($payload['service_package_id']) ? 'Select a service package.' : '';
        if ($payload['arrangement_type'] === 'LGU' && !$lguTypeIsValid) {
            $serviceDetailsError = 'Select a valid LGU service.';
        }
        $packagePrice = 0.0;
        if (!empty($payload['service_package_id'])) {
            try {
                $casketColumnStmt = $dbConn->query("SHOW COLUMNS FROM service_packages LIKE 'casket_type'");
                $hasCasketColumn = (bool)$casketColumnStmt->fetch(PDO::FETCH_ASSOC);
                $casketProjection = $hasCasketColumn ? 'casket_type' : "'' AS casket_type";
                $packagePriceStmt = $dbConn->prepare(
                    "SELECT base_price, {$casketProjection} FROM service_packages WHERE id = ? LIMIT 1"
                );
                $packagePriceStmt->execute([(int)$payload['service_package_id']]);
                $packageDetails = $packagePriceStmt->fetch(PDO::FETCH_ASSOC);
                $packagePrice = $packageDetails === false ? false : $packageDetails['base_price'];
                if ($packagePrice === false) {
                    $serviceDetailsError = 'Select a valid service package.';
                    $packagePrice = 0.0;
                } else {
                    $packagePrice = (float)$packagePrice;
                    $payload['casket_type'] = trim((string)($packageDetails['casket_type'] ?? ''));
                    if ($payload['arrangement_type'] === 'At-Need' && $payload['casket_type'] === '') {
                        $serviceDetailsError = 'Configure the Casket Type for this package in Package Management first.';
                    }
                }
            } catch (Throwable $e) {
                error_log('Contract package price lookup failed: ' . $e->getMessage());
                $serviceDetailsError = 'Unable to calculate the service package price.';
            }
        }

        $roomRate = 0.0;
        $roomSubtotal = 0.0;
        if ($requiresChapel && $chapelId) {
            try {
                $roomPriceStmt = $dbConn->prepare('SELECT discounted_rate, regular_rate, senior_rate, discount_enabled, discount_duration_days, room_status FROM chapels WHERE id = ? LIMIT 1');
                $roomPriceStmt->execute([(int)$chapelId]);
                $roomPrice = $roomPriceStmt->fetch(PDO::FETCH_ASSOC);
                if (!$roomPrice) {
                    $serviceDetailsError = 'Select a valid chapel.';
                } else {
                    $currentRoomId = 0;
                    if ($action === 'update' && $id > 0) {
                        $currentRoomStmt = $dbConn->prepare('SELECT chapel_id FROM deceased_registry WHERE id = ?');
                        $currentRoomStmt->execute([$id]);
                        $currentRoomId = (int)$currentRoomStmt->fetchColumn();
                    }
                    if (strtolower((string)$roomPrice['room_status']) !== 'active' && $currentRoomId !== (int)$chapelId) {
                        $serviceDetailsError = 'Select an active chapel room.';
                    }
                    $roomRates = [
                        'discounted_rate' => (float)$roomPrice['discounted_rate'],
                        'regular_rate' => (float)$roomPrice['regular_rate'],
                        'senior_rate' => (float)$roomPrice['senior_rate'],
                        'discount_enabled' => (int)$roomPrice['discount_enabled'],
                        'discount_duration_days' => (int)$roomPrice['discount_duration_days'],
                    ];
                    $days = max(1, (int)($payload['chapel_days'] ?? 1));
                    $roomSubtotal = $dynamicChapelBenefit !== null
                        ? (float)$dynamicChapelBenefit['additional_charge']
                        : ChapelPricing::calculateTotal($roomRates, $days, $payload['room_rate_type']);
                    if ($dynamicChapelBenefit !== null) {
                        $payload['room_id'] = (int)$chapelId;
                        $payload['room_days'] = $days;
                        $payload['room_rate'] = (float)$dynamicChapelBenefit['benefit_daily_rate'];
                        $payload['room_subtotal'] = 0.0; // Do not charge the same chapel twice.
                    }
                    $payload['chapel_rate'] = $roomSubtotal / $days;
                    $payload['chapel_subtotal'] = $roomSubtotal;
                }
            } catch (Throwable $e) {
                error_log('Contract room price lookup failed: ' . $e->getMessage());
                $serviceDetailsError = 'Unable to calculate the room price.';
            }
        }

        $customItemsSubtotal = array_reduce($customItems, static function ($total, $item) {
            return $total + ((float)$item['price'] * (int)$item['quantity']);
        }, 0.0);
        $payload['contract_price'] = round($packagePrice + $roomSubtotal + $customItemsSubtotal, 2);
        if ($action === 'update' && $id > 0) {
            $existingContractStmt = $dbConn->prepare(
                'SELECT contract_number FROM deceased_registry WHERE id = ? LIMIT 1'
            );
            $existingContractStmt->execute([$id]);
            $payload['contract_number'] = (string)$existingContractStmt->fetchColumn();
        }


        if ($isChapelOnly) {
            if (empty($payload['chapel_id'])) {
                $serviceDetailsError = 'Select a chapel for the Chapel Only registration.';
            } elseif (!$validWake) {
                $serviceDetailsError = 'Enter a valid Wake Start and a Wake End after it.';
            } elseif ($serviceDetailsError === '' && in_array($action, ['create', 'update'], true) && !$holdRequest
                && registryChapelWakeConflict(
                    $dbConn,
                    (int)$payload['chapel_id'],
                    $payload['wake_start'],
                    $payload['wake_end'],
                    $action === 'update' ? $id : 0,
                    (int)($payload['reservation_id'] ?? 0)
                )) {
                $serviceDetailsError = 'The selected chapel is already booked within the chosen wake dates.';
            }
        } elseif ($serviceScope === 'travel' && $payload['travel_location'] === '') {
            $serviceDetailsError = 'Enter the complete travel location or destination.';
        } elseif ($serviceScope === 'home') {
            $intermentDate = $payload['interment_date'];
            $intermentTime = $payload['interment_time'];
            $parsedDate = $intermentDate ? DateTime::createFromFormat('!Y-m-d', $intermentDate) : false;
            $validDate = $parsedDate && $parsedDate->format('Y-m-d') === $intermentDate;
            $validTime = is_string($intermentTime) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $intermentTime);
            if ($payload['interment_location'] === '' || !$validDate || !$validTime) {
                $serviceDetailsError = 'Enter the interment location and a valid possible date and time.';
            }
        } elseif ($serviceScope === 'chapel') {
            $validChapel = $otherChapelSelected && $payload['chapel_other_name'] !== '';
            if (!$otherChapelSelected && $payload['chapel_id']) {
                $chapelCheck = $dbConn->prepare('SELECT id FROM chapels WHERE id = ?');
                $chapelCheck->execute([$payload['chapel_id']]);
                $validChapel = (bool)$chapelCheck->fetchColumn();
            }
            if (!$validChapel || empty($payload['chapel_days']) || $payload['chapel_days'] < 1) {
                $serviceDetailsError = 'Select a chapel and enter the number of days for Chapel service.';
            } elseif (filter_var($_POST['chapel_days'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 30]]) === false) {
                $serviceDetailsError = 'Days must be a whole number from 1 to 30.';
            } elseif (!$otherChapelSelected) {
                // A real room is booked automatically, so it needs a start and a linked reservation.
                $chapelStartAt = parseChapelScheduleDateTime((string)($_POST['chapel_start'] ?? ''));
                $savedChapelStart = '';
                if ($action === 'update' && $id > 0) {
                    $savedStartStmt = $dbConn->prepare('SELECT chapel_start FROM deceased_registry WHERE id = ?');
                    $savedStartStmt->execute([$id]);
                    $savedChapelStart = (string)$savedStartStmt->fetchColumn();
                }
                if (!$chapelStartAt) {
                    $serviceDetailsError = 'Enter a valid chapel start date and time.';
                } elseif (empty($payload['reservation_id'])) {
                    $serviceDetailsError = 'Link a reservation before booking a chapel room.';
                } elseif ($chapelStartAt->getTimestamp() < time()
                    && $chapelStartAt->format('Y-m-d H:i:s') !== $savedChapelStart
                    && !($isAdmin && ($_POST['chapel_past_override'] ?? '') === '1')) {
                    $serviceDetailsError = 'The chapel start cannot be in the past.';
                } else {
                    $isChapelBooking = true;
                    $chapelStart = $chapelStartAt->format('Y-m-d H:i:s');
                    $chapelEnd = ChapelTime::endFromBlocks($chapelStart, (int)$payload['chapel_days'])->format('Y-m-d H:i:s');
                    $payload['chapel_start'] = $chapelStart;
                }
            }
        }

        // Chapel Only books its room in Scheduling for exactly the wake window.
        if ($isChapelOnly && $validWake && !empty($payload['chapel_id']) && $serviceDetailsError === '') {
            $isChapelBooking = true;
            $chapelStart = $payload['wake_start'];
            $chapelEnd = $payload['wake_end'];
            $payload['chapel_start'] = $chapelStart;
        }

        // Equipment "Handled by" is never taken from the browser: a new record is handled by the
        // logged-in staff; an edit keeps the current handler (changed via "Change handler" on Equipment Movements).
        require_once __DIR__ . '/../includes/equipment_tracking.php';
        unset($payload['handled_by']);
        if ($action === 'create') {
            $payload['handled_by'] = (int)($_SESSION['user_id'] ?? 0) ?: null;
        }

        if (!$requiresChapel) {
            $payload['chapel_id']          = null;
            $payload['chapel_other_name']  = '';
            $payload['chapel_days']        = null;
            $payload['room_id']            = null;
            $payload['room_days']          = null;
            $payload['room_rate']          = null;
            $payload['room_subtotal']      = null;
            $payload['room_rate_type']    = 'standard';
        }

        if ($action === 'delete') {
            if (!$canDeleteRegistry) {
                $error = 'You do not have permission to delete deceased records.';
            } elseif (!$canApproveRegistry && $id > 0) {
                try {
                    (new ChangeApprovalRequest())->create('deceased_registry', 'delete', $id, [], (int)$_SESSION['user_id']);
                    $success = 'Deceased record deletion submitted for Admin or Head Manager approval.';
                    $changeWasSubmitted = true;
                } catch (Throwable $e) {
                    error_log('Deceased record deletion approval request failed: ' . $e->getMessage());
                    $error = 'Unable to submit the deceased record deletion request.';
                }
            } elseif ($id > 0) {
                try {
                    $dbConn->beginTransaction();
                    releaseDeceasedServiceEquipment($dbConn, $id, $_SESSION['user_id'] ?? null);
                    (new BillingService($dbConn, (int)$_SESSION['user_id']))->voidItemsBySource('registry', $id, [], 'Registry record deleted');
                    if (!$registry->delete($id)) throw new RuntimeException('Failed to delete deceased record.');
                    $dbConn->commit();
                    $success = 'Deceased record deleted successfully.';
                } catch (Throwable $e) {
                    if ($dbConn->inTransaction()) $dbConn->rollBack();
                    $error = $e->getMessage();
                }
            } else $error = 'Invalid action.';
        } elseif ($action === 'create' || $action === 'update') {
            $selectedEquipment = [];
            $equipmentError = '';
            $equipmentSelections = $_POST['equipment_items'] ?? [];
            $equipmentWarnings = [];
            $chapelOnlyEquipment = null;
            if ($isChapelOnly) {
                // Chapel Only equipment comes from the equipment package chosen in the form (or an explicit
                // "No equipment"); the server validates the package and takes its items, never posted items.
                $equipmentSubtotal = 0.0;
                // New records fall back to the default package when nothing was posted (unless "none" = opted out).
                $chapelOnlyEquipment = resolveChapelOnlyEquipment($dbConn, $action === 'update' ? $id : 0, $_POST['equipment_package_id'] ?? '', $action === 'create');
                if ($chapelOnlyEquipment['error'] !== null) {
                    $equipmentError = $chapelOnlyEquipment['error'];
                }
                $equipmentWarnings = $chapelOnlyEquipment['warnings'];
                foreach ($chapelOnlyEquipment['items'] as $equipmentId => $autoItem) {
                    $selectedEquipment[$equipmentId] = ['inventory_id' => $equipmentId, 'quantity' => $autoItem['quantity']];
                    $equipmentSubtotal += $autoItem['unit_price'] * $autoItem['quantity'];
                }
                if ($equipmentError === '') {
                    $payload['contract_price'] = round($payload['contract_price'] + $equipmentSubtotal, 2);
                }
            } elseif ($serviceScope === 'travel') {
                if (!empty($payload['service_package_id'])) {
                    $packageCheck = $dbConn->prepare('SELECT id FROM service_packages WHERE id = ? AND is_active = 1');
                    $packageCheck->execute([(int)$payload['service_package_id']]);
                    if (!$packageCheck->fetchColumn()) $equipmentError = 'Select an active service package.';
                }
            } elseif (!is_array($equipmentSelections)) {
                $equipmentError = 'Invalid equipment selection.';
            } elseif (!empty($payload['service_package_id'])) {
                $packageCheck = $dbConn->prepare('SELECT id FROM service_packages WHERE id = ? AND is_active = 1');
                $packageCheck->execute([(int)$payload['service_package_id']]);
                if (!$packageCheck->fetchColumn()) {
                    $equipmentError = 'Select an active service package.';
                } else {
                    $packageEquipment = getServicePackageEquipment($dbConn, $payload['service_package_id']);
                    $packageEquipmentIds = array_fill_keys(array_map(
                        static function ($item) { return (int)$item['inventory_id']; },
                        $packageEquipment
                    ), true);
                    foreach ($equipmentSelections as $rawEquipmentId => $selection) {
                        $equipmentId = filter_var($rawEquipmentId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if (!$equipmentId || !is_array($selection)) {
                            $equipmentError = 'Equipment selection must match the selected service package.';
                            break;
                        }
                        if (empty($selection['selected'])) continue;
                        $submittedInventoryId = filter_var($selection['inventory_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        $quantity = filter_var($selection['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
                        if (!$submittedInventoryId || $submittedInventoryId !== $equipmentId || !$quantity || !isset($packageEquipmentIds[$equipmentId])) {
                            $equipmentError = 'Equipment selection must match the selected service package.';
                            break;
                        }
                        if (isset($selectedEquipment[$equipmentId])) {
                            $equipmentError = 'Equipment cannot be selected more than once.';
                            break;
                        }
                        $selectedEquipment[$equipmentId] = ['inventory_id' => $equipmentId, 'quantity' => $quantity];
                    }
                    if ($equipmentError === '' && $packageEquipment && !$selectedEquipment) {
                        $equipmentError = 'Select equipment assigned to the selected service package.';
                    }
                }
            } else {
                foreach ($equipmentSelections as $selection) {
                    if (!is_array($selection)) {
                        $equipmentError = 'Invalid equipment selection.';
                        break;
                    }
                    if (!empty($selection['selected'])) {
                        $equipmentError = 'Select a service package before assigning equipment.';
                        break;
                    }
                }
            }

            if ($customItemsError !== '') {
                $error = $customItemsError;
            } elseif ($equipmentError !== '') {
                $error = $equipmentError;
            } elseif ($action === 'create' && $wantsRoomSchedule && empty($payload['reservation_id'])) {
                $error = 'Link a reservation before scheduling a room.';
            } elseif (trim($payload['first_name']) === '' || trim($payload['last_name']) === '' || !$validDeathDate) {
                $error = 'First name, last name, and a valid date of death are required.';
            } elseif ((!$isChapelOnly || $birthDateInput !== '') && (!$validBirthDate || $birthDate > $deathDate)) {
                $error = 'Enter a valid date of birth on or before the date of death.';
            } elseif ($chapelOnlyInfoError !== '') {
                $error = $chapelOnlyInfoError;
            } elseif ($serviceDetailsError !== '') {
                $error = $serviceDetailsError;
            } elseif ($action === 'create') {
                $dbConn = Database::getInstance()->getConnection();
                $newId  = false;
                try {
                    $dbConn->beginTransaction();
                    $selectedReservationId = (int)($payload['reservation_id'] ?? 0);
                    if ($selectedReservationId > 0) {
                        $reservationLock = $dbConn->prepare(
                            'SELECT id, status FROM reservations WHERE id = ? FOR UPDATE'
                        );
                        $reservationLock->execute([$selectedReservationId]);
                        $selectedReservation = $reservationLock->fetch(PDO::FETCH_ASSOC);
                        if (!$selectedReservation ||
                            in_array(strtolower((string)$selectedReservation['status']),
                                ['cancelled', 'canceled', 'deleted'], true)) {
                            throw new RuntimeException('This reservation is no longer available for linking.');
                        }
                        $linkedCheck = $dbConn->prepare(
                            'SELECT id FROM deceased_registry WHERE reservation_id = ? LIMIT 1'
                        );
                        $linkedCheck->execute([$selectedReservationId]);
                        if ($linkedCheck->fetchColumn()) {
                            throw new RuntimeException('This reservation is already linked to another record.');
                        }
                    }
                    $newId = $registry->create($payload);
                    if (!$newId) throw new RuntimeException('Failed to create deceased record.');
                    // The database-assigned record ID makes this unique under concurrent registrations.
                    // Do not use MAX(id)+1 or a client-provided contract number.
                    $contractNumber = 'CNT-' . date('Y') . '-' . str_pad((string)$newId, 6, '0', STR_PAD_LEFT);
                    $contractUpdate = $dbConn->prepare(
                        'UPDATE deceased_registry SET contract_number = ? WHERE id = ?'
                    );
                    if (!$contractUpdate->execute([$contractNumber, (int)$newId])) {
                        throw new RuntimeException('Unable to assign contract number.');
                    }
                    replaceDeceasedCustomItems($dbConn, $newId, $customItems);
                    saveDeceasedServiceEquipment(
                        $dbConn,
                        $newId,
                        $payload['service_package_id'] ?? 0,
                        $selectedEquipment,
                        $_SESSION['user_id'] ?? null,
                        $serviceScope,
                        $isChapelOnly
                    );
                    if ($chapelOnlyEquipment) {
                        recordChapelOnlyEquipmentChoice($dbConn, $newId, $chapelOnlyEquipment['package_id'], $chapelOnlyEquipment['opt_out']);
                    }
                    if ($isChapelBooking) {
                        $chapelBooking = syncRegistryChapelBooking($dbConn, $payload, true, $chapelStart, $chapelEnd,
                            (int)$_SESSION['user_id'], $isAdmin, (int)$newId, $holdRequest);
                    }
                    // Post package / chapel / equipment / custom-item lines to the case's billing account.
                    $registryBilling = (new BillingService($dbConn, (int)$_SESSION['user_id']))->syncRegistryCharges((int)$newId);
                    $dbConn->commit();
                } catch (ChapelBookingException $e) {
                    if ($dbConn->inTransaction()) $dbConn->rollBack();
                    $newId = false;
                    $chapelBooking = null;
                    $chapelBookingConflict = true;
                    $holdNeedsConfirm = $e->getCode() === 428;
                    $error = $e->getMessage();
                } catch (Throwable $e) {
                    if ($dbConn->inTransaction()) $dbConn->rollBack();
                    $newId = false;
                    $chapelBooking = null;
                    $error = $e->getMessage();
                }

                if ($newId !== false) {
                    // The chapel is booked automatically above, so no hand-off to Scheduling → New Schedule.
                    $success = 'Deceased record created successfully. The linked reservation was moved to Transaction Record and removed from All Reservations.';
                }
            } elseif ($action === 'update' && $id > 0) {
                if (!$canApproveRegistry) {
                    try {
                        (new ChangeApprovalRequest())->create('deceased_registry', 'update', $id, [
                            'record' => $payload,
                            'custom_items' => $customItems,
                            'equipment' => array_values($selectedEquipment),
                        ], (int)$_SESSION['user_id']);
                        $success = 'Deceased record edit submitted for Admin or Head Manager approval.';
                        $changeWasSubmitted = true;
                    } catch (Throwable $e) {
                        error_log('Deceased record edit approval request failed: ' . $e->getMessage());
                        $error = 'Unable to submit the deceased record edit request.';
                    }
                } else {
                    $dbConn = Database::getInstance()->getConnection();
                    try {
                        $dbConn->beginTransaction();
                        if (!$registry->update($id, $payload)) throw new RuntimeException('Failed to update deceased record.');
                        // A record transferred from Pick-up Registration is complete once the full form
                        // (which requires date of death etc.) has been saved.
                        $dbConn->prepare("UPDATE deceased_registry SET registry_status = 'complete' WHERE id = ? AND registry_status = 'incomplete'")
                            ->execute([(int)$id]);
                        replaceDeceasedCustomItems($dbConn, $id, $customItems);
                        saveDeceasedServiceEquipment(
                            $dbConn,
                            $id,
                            $payload['service_package_id'] ?? 0,
                            $selectedEquipment,
                            $_SESSION['user_id'] ?? null,
                            $serviceScope,
                            $isChapelOnly
                        );
                        if ($chapelOnlyEquipment && !$chapelOnlyEquipment['kept']) {
                            recordChapelOnlyEquipmentChoice($dbConn, $id, $chapelOnlyEquipment['package_id'], $chapelOnlyEquipment['opt_out']);
                        }
                        // Chapel / Chapel Only → book or move the room in Scheduling; Travel/Home → free a previous booking.
                        $chapelBooking = syncRegistryChapelBooking($dbConn, $payload, $isChapelBooking, $chapelStart, $chapelEnd,
                            (int)$_SESSION['user_id'], $isAdmin, (int)$id, $holdRequest);
                        // Re-post this record's billing lines (changed services void the old lines).
                        $registryBilling = (new BillingService($dbConn, (int)$_SESSION['user_id']))->syncRegistryCharges((int)$id);
                        $dbConn->commit();
                        $success = 'Deceased record updated successfully. Its linked reservation remains in Transaction Record.';
                    } catch (ChapelBookingException $e) {
                        if ($dbConn->inTransaction()) $dbConn->rollBack();
                        $chapelBooking = null;
                        $chapelBookingConflict = true;
                        $holdNeedsConfirm = $e->getCode() === 428;
                        $error = $e->getMessage();
                    } catch (Throwable $e) {
                        if ($dbConn->inTransaction()) $dbConn->rollBack();
                        $chapelBooking = null;
                        $error = $e->getMessage();
                    }
                }
            } else {
                $error = 'Invalid action.';
            }
        } else {
            $error = 'Invalid action.';
        }

        // Chapel Only: the record is saved even when equipment stock is short; say what is missing.
        if ($success !== '' && !empty($equipmentWarnings)) {
            $success .= ' Equipment — ' . implode('; ', $equipmentWarnings) . '.';
        }
        if ($success !== '') {
            try {
                $actor = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff';
                $actionLabel = $action === 'create' ? 'created' : ($action === 'delete' ? 'deleted' : 'updated');
                if ($changeWasSubmitted) $actionLabel = 'requested approval to ' . ($action === 'delete' ? 'delete' : 'update');
                Activity::log('registry', $actor . ' ' . $actionLabel . ' a deceased registry record', $_SESSION['user_id'] ?? null);
            } catch (Throwable $e) {}
        }
    }
}

// Add/Edit modals submit with fetch so a chapel conflict can keep the modal open and reload rooms.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
    header('Content-Type: application/json');
    $bookingInfo = null;
    if ($chapelBooking && $error === '') {
        $action = $chapelBooking['action'];
        if (in_array($action, ['created', 'updated', 'unchanged'], true)) {
            $bookingInfo = [
                'action' => $action,
                'text' => sprintf('%s booked %s (%d × 24h)', $chapelBooking['chapel_name'],
                    ChapelTime::rangeLabel($chapelBooking['start'], $chapelBooking['end']), $chapelBooking['days']),
                'link' => 'scheduling.php?month=' . (int)date('n', strtotime($chapelBooking['start'])) . '&year=' . (int)date('Y', strtotime($chapelBooking['start'])),
            ];
            // Chapel Only registrations go straight to their booking in Scheduling.
            if (!empty($isChapelOnly)) $bookingInfo['redirect'] = $bookingInfo['link'];
        } elseif ($action === 'held') {
            $bookingInfo = ['action' => $action, 'link' => 'scheduling.php',
                'text' => sprintf('Waiting in %s for %s — %s transfer %s', $chapelBooking['holding_room'], $chapelBooking['chapel_name'],
                    $chapelBooking['status'] === 'confirmed' ? 'confirmed' : 'expected', date('M j, g:i A', strtotime($chapelBooking['start'])))];
        } elseif ($action === 'requested') {
            $bookingInfo = ['action' => $action, 'text' => 'Chapel change sent for Admin approval (30-minute window passed)', 'link' => 'scheduling.php'];
        } elseif ($action === 'cancelled') {
            $bookingInfo = ['action' => $action, 'text' => 'Chapel booking cancelled — the room is free again', 'link' => 'scheduling.php'];
        }
    }
    echo json_encode([
        'success' => $error === '',
        'message' => $error !== '' ? $error : $success,
        'chapel_conflict' => $chapelBookingConflict,
        'hold_needs_confirmation' => $holdNeedsConfirm,
        'booking' => $bookingInfo,
    ]);
    exit;
}

$search            = trim($_GET['search'] ?? '');
$reservationFilter = (int)($_GET['reservation_id'] ?? 0);

$records = $registry->getAll([
    'search'         => $search,
    'reservation_id' => $reservationFilter > 0 ? $reservationFilter : null,
]);
// Billing chips: by registry id, falling back to the reservation's account.
$billingService = new BillingService($dbConn);
$billingByRegistry = $billingService->chipsByRegistry();
$billingByReservation = $billingService->chipsByReservation();

// Active chapel booking per reservation for the list chip ("Room A · Oct 27–31") — one query.
$chapelBookingByReservation = [];
foreach ($dbConn->query("
    SELECT s.reservation_id, s.scheduled_start, s.scheduled_end, c.name AS chapel_name
    FROM schedules s
    INNER JOIN chapels c ON c.id = s.chapel_id
    WHERE s.reservation_id IS NOT NULL AND s.status IN ('pending', 'confirmed')
      AND COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) > NOW()
    ORDER BY s.id ASC
")->fetchAll(PDO::FETCH_ASSOC) as $bookingRow) {
    $chapelBookingByReservation[(int)$bookingRow['reservation_id']] = $bookingRow;
}

$customItemsByRegistry = [];
$customItemStmt = $dbConn->query('
    SELECT deceased_registry_id, item_name, description, quantity, unit, price
    FROM deceased_custom_items
    ORDER BY id
');
foreach ($customItemStmt->fetchAll(PDO::FETCH_ASSOC) as $customItem) {
    $customItemsByRegistry[(int)$customItem['deceased_registry_id']][] = $customItem;
}
$serviceEquipmentByRegistry = [];
$serviceEquipmentStmt = $dbConn->query('
    SELECT deceased_registry_id, inventory_id, quantity, price
    FROM deceased_service_equipment
    ORDER BY id
');
foreach ($serviceEquipmentStmt->fetchAll(PDO::FETCH_ASSOC) as $serviceEquipment) {
    $serviceEquipmentByRegistry[(int)$serviceEquipment['deceased_registry_id']][(int)$serviceEquipment['inventory_id']] = (int)$serviceEquipment['quantity'];
}
foreach ($records as &$record) {
    $record['custom_items'] = $customItemsByRegistry[(int)$record['id']] ?? [];
    $record['service_equipment'] = $serviceEquipmentByRegistry[(int)$record['id']] ?? [];
}
unset($record);
$serviceEquipmentForClient = [];
foreach ($records as $record) {
    $recordId = (int)$record['id'];
    if (!empty($serviceEquipmentByRegistry[$recordId])) {
        $serviceEquipmentForClient[$recordId] = [
            'package_id' => (int)($record['service_package_id'] ?? 0),
            'items' => $serviceEquipmentByRegistry[$recordId],
        ];
    }
}

$allReservations = $reservation->getAll([]);
if (!is_array($allReservations)) $allReservations = [];

// Include all unlinked reservations, not only today's bookings.
// Cancelled reservations cannot be linked.
$allReservations = array_values(array_filter($allReservations, static function ($res) {
    return !in_array(strtolower(trim((string)($res['status'] ?? ''))),
        ['cancelled', 'canceled', 'deleted'], true);
}));

// Query the COMPLETE registry table, not the currently filtered/paginated $records.
// This guarantees previously registered reservations never reappear in Add.
$dbConn = Database::getInstance()->getConnection();
$linkedReservationIds = $dbConn->query(
    'SELECT DISTINCT reservation_id FROM deceased_registry WHERE reservation_id IS NOT NULL'
)->fetchAll(PDO::FETCH_COLUMN);
$usedReservationIds = array_fill_keys(array_map('intval', $linkedReservationIds), true);
$allReservationsForEdit = $allReservations;
$allReservations = array_values(array_filter($allReservations, static function ($res) use ($usedReservationIds) {
    return !isset($usedReservationIds[(int)$res['id']]);
}));

// Keep the package picker functional even before the optional casket_type migration.
$packageCasketColumnExists = false;
try {
    $columnCheck = $dbConn->query("SHOW COLUMNS FROM service_packages LIKE 'casket_type'");
    $packageCasketColumnExists = (bool)$columnCheck->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('FIS package schema check failed: ' . $e->getMessage());
}
try {
    $casketProjection = $packageCasketColumnExists
        ? 'casket_type'
        : "'' AS casket_type";
    $servicePackages = $dbConn->query(
        "SELECT id, name, code, category, base_price, {$casketProjection}
         FROM service_packages WHERE is_active = 1 ORDER BY name"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('FIS package loading failed: ' . $e->getMessage());
    $servicePackages = [];
}

try {
    $servicePackageEquipment = [];
    $packageEquipmentStmt = $dbConn->query("
        SELECT pe.package_id, pe.inventory_id, pe.quantity AS package_quantity, pe.price,
               i.item_name, i.category, i.unit_price, i.quantity AS stock
        FROM package_equipment pe
        JOIN inventory_items i ON i.id = pe.inventory_id
        JOIN service_packages sp ON sp.id = pe.package_id AND sp.is_active = 1
        WHERE i.item_type = 'equipment'
        ORDER BY pe.package_id, i.item_name
    ");
    foreach ($packageEquipmentStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $servicePackageEquipment[(int)$item['package_id']]['items'][] = $item;
    }
} catch (Throwable $e) {
    error_log('Deceased registry package equipment lookup failed: ' . $e->getMessage());
    $servicePackageEquipment = [];
}

try {
    $dbConn = Database::getInstance()->getConnection();
    $rooms = $dbConn->query("
        SELECT id, room_code, name, capacity, daily_rate, discounted_rate, regular_rate, senior_rate,
               discount_enabled, discount_duration_days,
               room_status,
               (LOWER(room_status) = 'active') AS is_bookable
        FROM chapels
        WHERE room_type <> 'holding' -- holding rooms are offered through the hold option, never picked directly
        ORDER BY name
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Deceased registry room lookup failed: ' . $e->getMessage());
    $rooms = [];
}


// Chapel Only: manual equipment picker and live chapel wake-conflict hints.
try {
    $equipmentInventory = $dbConn->query("
        SELECT id, item_name, category, unit_price, quantity
        FROM inventory_items
        WHERE item_type = 'equipment'
        ORDER BY item_name
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Deceased registry equipment inventory lookup failed: ' . $e->getMessage());
    $equipmentInventory = [];
}
// Chapel Only form: the equipment packages offered in its dropdown (with items and stock for the preview).
try {
    $chapelOnlyEquipmentPackages = getChapelOnlyEquipmentPackages($dbConn);
} catch (Throwable $e) {
    error_log('Chapel Only equipment packages lookup failed: ' . $e->getMessage());
    $chapelOnlyEquipmentPackages = [];
}
try {
    $chapelOnlyBookings = $dbConn->query("
        SELECT id, chapel_id, wake_start, wake_end
        FROM deceased_registry
        WHERE registration_type = 'chapel_only' AND chapel_id IS NOT NULL AND wake_end > NOW()
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Deceased registry chapel wake lookup failed: ' . $e->getMessage());
    $chapelOnlyBookings = [];
}

$packageChapelRules = [];
try {
    $ruleStmt = $dbConn->query("
        SELECT package_id, chapel_id, benefit_type, benefit_days, charge_mode
        FROM package_chapel_rules
        WHERE activation_condition = 'chapel_selected'
        ORDER BY id
    ");
    foreach ($ruleStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
        $packageId = (int)$rule['package_id'];
        $chapelId = (int)$rule['chapel_id'];
        if (isset($packageChapelRules[$packageId][$chapelId])) continue;
        $packageChapelRules[$packageId][$chapelId] = [
            'benefit_type' => (string)$rule['benefit_type'],
            'benefit_days' => (int)$rule['benefit_days'],
            'charge_mode' => (string)$rule['charge_mode'],
        ];
    }
} catch (Throwable $e) {
    error_log('Deceased registry chapel pricing rules lookup failed: ' . $e->getMessage());
}

$linkedCount = count(array_filter($records, fn($r) => !empty($r['reservation_id'])));
$unlinkedCount = count($records) - $linkedCount;
$currentMonthCount = count(array_filter($records, fn($r) => !empty($r['date_of_death']) && strpos($r['date_of_death'], date('Y-m')) === 0));

$currentPage = 'deceased_registry';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container">

    <div class="ui-page-header">
        <div>
            <h2 class="ui-page-title">Deceased Registry</h2>
            <p class="ui-page-subtitle">All registered deceased and their linked services.</p>
        </div>
        <?php if ($canManageRegistry && canBtn('deceased_registry', 'create')): ?>
        <button type="button" class="ui-btn ui-btn-primary" onclick="resetAddForm(); openModal('addDeceasedModal')">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg>
            Add Record
        </button>
        <?php endif; ?>
    </div>

    <div class="ui-card">
        <div class="ui-toolbar">
            <div class="ui-segmented" role="radiogroup" aria-label="Filter by registration type" id="drLinkFilter">
                <button type="button" class="ui-segment" role="radio" data-link-filter="all" aria-checked="true">All</button>
                <button type="button" class="ui-segment" role="radio" data-link-filter="full_service" aria-checked="false">Full Package</button>
                <button type="button" class="ui-segment" role="radio" data-link-filter="chapel_only" aria-checked="false">Chapel Only</button>
            </div>
            <div class="dr-status-chips" role="group" aria-label="Filter by progress" id="drStatusFilter">
                <button type="button" class="dr-chip" data-status-filter="needs_action" aria-pressed="false">Needs action</button>
                <button type="button" class="dr-chip" data-status-filter="with_balance" aria-pressed="false">With balance</button>
                <button type="button" class="dr-chip" data-status-filter="fully_paid" aria-pressed="false">Fully paid</button>
                <button type="button" class="dr-chip" data-status-filter="equipment_out" aria-pressed="false">Equipment out</button>
            </div>
            <input type="hidden" id="reservationFilter" value="<?php echo (int)$reservationFilter; ?>">
            <label class="ui-search">
                <svg class="ui-search-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="M13.5 13.5L17 17"/></svg>
                <span class="ui-visually-hidden">Search records</span>
                <input type="search" id="searchInput" class="ui-search-input" placeholder="Search name, cause, or place" value="<?php echo htmlspecialchars($search); ?>" autocomplete="off">
            </label>
        </div>

        <?php if (empty($records)): ?>
            <p class="ui-empty">No deceased records found.</p>
        <?php else: ?>
            <div class="ui-table-wrap">
                <table class="ui-table dr-table">
                    <thead>
                        <tr>
                            <th scope="col">Name</th><th scope="col">Date of death</th><th scope="col">Cause</th><th scope="col">Progress</th><th scope="col">Linked reservation</th><th scope="col">Family / service</th>
                            <?php if ($canManageRegistry): ?><th scope="col"><span class="ui-visually-hidden">Actions</span></th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($records as $row): ?>
                        <?php
                        $rowIsChapelOnly = ($row['registration_type'] ?? '') === 'chapel_only';
                        $rowIsLinked = !empty($row['reservation_id']);
                        $progress = $row['progress'];
                        $pay = $progress['payment'];
                        $nextStep = $progress['next_step'];
                        // Same rule as the "Deceased details" progress step (plus pick-up transfers awaiting completion).
                        $needsDetails = ($row['registry_status'] ?? '') === 'incomplete' || !$progress['steps'][0]['done'];
                        ?>
                        <tr class="dr-row-clickable" data-id="<?php echo (int)$row['id']; ?>" data-registration-type="<?php echo $rowIsChapelOnly ? 'chapel_only' : 'full_service'; ?>" data-needs-action="<?php echo $nextStep ? '1' : '0'; ?>" data-payment-status="<?php echo htmlspecialchars($pay['status']); ?>" data-equipment-out="<?php echo !empty($progress['equipment']['out']) ? '1' : '0'; ?>" tabindex="0" aria-label="Open overview for <?php echo htmlspecialchars($row['full_name']); ?>">
                            <td>
                                <div class="ui-cell-title"><?php echo htmlspecialchars($row['full_name']); ?><?php if ($rowIsChapelOnly): ?> <span class="dr-badge-chapel-only">Chapel Only</span><?php endif; ?><?php if ($needsDetails): ?> <span class="dr-badge-needs-details">Needs details</span><?php endif; ?></div>
                                <?php $rowBooking = $chapelBookingByReservation[(int)($row['reservation_id'] ?? 0)] ?? null; ?>
                                <?php if ($rowBooking && $rowBooking['scheduled_start']): ?>
                                <a class="dr-chip-chapel" href="scheduling.php?month=<?php echo (int)date('n', strtotime($rowBooking['scheduled_start'])); ?>&amp;year=<?php echo (int)date('Y', strtotime($rowBooking['scheduled_start'])); ?>"><?php echo htmlspecialchars($rowBooking['chapel_name'] . ' · ' . Schedule::formatRange($rowBooking['scheduled_start'], $rowBooking['scheduled_end'])); ?></a>
                                <?php endif; ?>
                                <?php
                                $payHref = !empty($pay['account_id']) ? 'billing.php?soa=' . (int)$pay['account_id'] : '';
                                if ($pay['status'] === 'paid') { $payClass = 'dr-pay-paid'; $payText = 'Fully paid'; }
                                elseif ($pay['status'] === 'partial') { $payClass = 'dr-pay-partial'; $payText = 'Balance ₱' . number_format($pay['balance'], 2) . ' of ₱' . number_format($pay['total'], 2); }
                                elseif ($pay['status'] === 'unpaid') { $payClass = 'dr-pay-unpaid'; $payText = 'Unpaid ₱' . number_format($pay['total'], 2); }
                                else { $payClass = 'dr-pay-none'; $payText = 'No charges'; }
                                ?>
                                <?php if ($payHref !== ''): ?>
                                <a class="dr-pay-badge <?php echo $payClass; ?>" href="<?php echo htmlspecialchars($payHref); ?>"><?php echo htmlspecialchars($payText); ?></a>
                                <?php else: ?>
                                <span class="dr-pay-badge <?php echo $payClass; ?>"><?php echo htmlspecialchars($payText); ?></span>
                                <?php endif; ?>
                                <div class="ui-cell-muted"><?php echo htmlspecialchars($row['gender'] ?: 'Not set'); ?></div>
                            </td>
                            <td class="ui-nowrap"><?php echo !empty($row['date_of_death']) ? htmlspecialchars(date('M j, Y', strtotime($row['date_of_death']))) : 'Not set'; ?></td>
                            <td><?php echo htmlspecialchars($row['cause_of_death'] ?: 'Not specified'); ?></td>
                            <td class="dr-progress-cell">
                                <div class="dr-progress" title="<?php echo htmlspecialchars(implode(' · ', array_map(static function ($s) { return ($s['done'] ? '✓ ' : '○ ') . $s['label']; }, $progress['steps']))); ?>">
                                    <span class="dr-dots" aria-hidden="true"><?php foreach ($progress['steps'] as $step): ?><span class="dr-dot<?php echo $step['done'] ? ' is-done' : ''; ?>"></span><?php endforeach; ?></span>
                                    <span class="dr-progress-count"><?php echo (int)$progress['done_count']; ?>/<?php echo (int)$progress['total']; ?></span>
                                </div>
                                <?php if ($nextStep): ?>
                                <div class="dr-next<?php echo !empty($nextStep['overdue']) ? ' dr-next-overdue' : ''; ?>">Next: <?php echo htmlspecialchars($nextStep['action_label']); ?><?php if (!empty($nextStep['overdue'])): ?> · Overdue<?php endif; ?></div>
                                <?php else: ?>
                                <div class="dr-next dr-next-done">✓ All done</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($rowIsLinked): ?>
                                <a class="ui-link" href="?reservation_id=<?php echo (int)$row['reservation_id']; ?>">#<?php echo (int)$row['reservation_id']; ?></a>
                                <?php else: ?>
                                <span class="ui-cell-muted">Unlinked</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="ui-cell-title"><?php echo htmlspecialchars($row['reservation_family_name'] ?? ($rowIsChapelOnly && !empty($row['informant_name']) ? $row['informant_name'] : 'N/A')); ?></div>
                                <?php if ($rowIsChapelOnly): ?>
                                <div class="ui-cell-muted"><?php echo htmlspecialchars('Chapel Only · ' . ($row['chapel_name'] ?? 'Chapel')); ?></div>
                                <?php if (!empty($row['wake_start']) && !empty($row['wake_end'])): ?>
                                <div class="ui-cell-muted">Wake <?php echo htmlspecialchars(date('M j, g:i A', strtotime($row['wake_start'])) . ' – ' . date('M j, g:i A', strtotime($row['wake_end']))); ?></div>
                                <?php endif; ?>
                                <?php else: ?>
                                <?php
                                $roomDisplayName = $row['chapel_name'] ?? $row['room_name'] ?? '';
                                $serviceLine = implode(' · ', array_filter([
                                    $row['service_package_name'] ?? $row['reservation_service_name'] ?? 'No service',
                                    $roomDisplayName,
                                ], 'strlen'));
                                ?>
                                <div class="ui-cell-muted"><?php echo htmlspecialchars($serviceLine); ?></div>
                                <?php if ($roomDisplayName !== ''): ?>
                                <div class="ui-cell-muted"><?php echo ($row['room_rate_type'] ?? 'standard') === 'senior' ? 'Senior rate' : 'Standard rate'; ?> · ₱<?php echo number_format((float)($row['chapel_subtotal'] ?? $row['room_subtotal'] ?? 0), 2); ?> · <?php echo (int)($row['chapel_days'] ?? $row['room_days'] ?? 1); ?> days</div>
                                <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManageRegistry): ?>
                            <td>
                                <div class="ui-row-actions">
                                    <?php if (canBtn('deceased_registry', 'edit')): ?><button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" onclick="openEditModal(<?php echo (int)$row['id']; ?>)">Edit</button><?php endif; ?>
                                    <div class="ui-menu-wrap">
                                        <button type="button" class="ui-icon-btn" data-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="More actions for <?php echo htmlspecialchars($row['full_name']); ?>">
                                            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><circle cx="4.5" cy="10" r="1.5"/><circle cx="10" cy="10" r="1.5"/><circle cx="15.5" cy="10" r="1.5"/></svg>
                                        </button>
                                        <div class="ui-menu" role="menu" hidden>
                                            <?php if (canBtn('deceased_registry', 'print')): ?><button type="button" class="ui-menu-item" role="menuitem" onclick="printContract(<?php echo (int)$row['id']; ?>)">Print Contract</button><?php endif; ?>
                                            <?php if ($canDeleteRegistry && canBtn('deceased_registry', 'delete')): ?><button type="button" class="ui-menu-item ui-menu-item-danger" role="menuitem" onclick="deleteRecord(<?php echo (int)$row['id']; ?>)">Delete</button><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="ui-empty" id="drFilterEmpty" hidden>No records match this filter.</p>
            <div id="deceasedPagination" class="ui-pagination" aria-label="Registry pages"></div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManageRegistry): ?>
<!-- ADD DECEASED MODAL -->
<div id="addDeceasedModal" class="modal dr-modal">
    <div class="modal-content dr-modal-content">
        <form method="POST" id="addDeceasedForm">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="create">

            <div class="dr-modal-hero">
                <div class="dr-modal-hero-inner">
                    <div class="dr-modal-hero-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2v20"/><path d="M5 8h14"/>
                        </svg>
                    </div>
                    <div class="dr-modal-hero-text">
                        <h3 class="dr-modal-title">Add Deceased Record</h3>
                        <p class="dr-modal-subtitle">Create a deceased profile and assign services.</p>
                    </div>
                    <button type="button" class="dr-modal-close" onclick="closeModal('addDeceasedModal')" aria-label="Close">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                </div>
                <div class="dr-modal-hero-accent" aria-hidden="true"></div>
            </div>

            <div class="dr-modal-body">
                <?php $editMode = false; ?>
                <?php include __DIR__ . '/../tools/_deceased_form_fields.php'; ?>
            </div>

            <div class="dr-modal-footer">
                <button type="button" class="dr-footer-btn dr-footer-btn-ghost" onclick="closeModal('addDeceasedModal')">Cancel</button>
                <button type="submit" class="dr-footer-btn dr-footer-btn-primary">
                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M4 3h9l3 3v11a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1zm2 3v3h6V6H6zm0 6v4h8v-4H6z"/></svg>
                    <span class="dr-full-label">Save Record</span><span class="dr-co-label">Save Chapel Registration</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- EDIT DECEASED MODAL -->
<div id="editDeceasedModal" class="modal dr-modal">
    <div class="modal-content dr-modal-content">
        <form method="POST" id="editDeceasedForm">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">

            <div class="dr-modal-hero">
                <div class="dr-modal-hero-inner">
                    <div class="dr-modal-hero-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 013 3L7 19l-4 1 1-4L16.5 3.5z"/>
                        </svg>
                    </div>
                    <div class="dr-modal-hero-text">
                        <h3 class="dr-modal-title">Edit Deceased Record</h3>
                        <p class="dr-modal-subtitle">Update profile, services, and equipment.</p>
                    </div>
                    <button type="button" class="dr-modal-close" onclick="closeModal('editDeceasedModal')" aria-label="Close">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                </div>
                <div class="dr-modal-hero-accent" aria-hidden="true"></div>
            </div>

            <div class="dr-modal-body">
                <div class="dr-transfer-banner" id="drTransferBanner" role="status" hidden>
                    <strong>Transferred from Pick-up Registration · Retrieval fee waived.</strong>
                    Please complete the remaining details (service package, chapel, dates).
                </div>
                <?php $editMode = true; ?>
                <?php include __DIR__ . '/../tools/_deceased_form_fields.php'; ?>
            </div>

            <div class="dr-modal-footer">
                <span class="dr-billing-footer" id="editBillingFooter" hidden></span>
                <button type="button" class="dr-footer-btn dr-footer-btn-ghost" onclick="closeModal('editDeceasedModal')">Cancel</button>
                <button type="submit" class="dr-footer-btn dr-footer-btn-primary">
                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M4 3h9l3 3v11a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1zm2 3v3h6V6H6zm0 6v4h8v-4H6z"/></svg>
                    <span class="dr-full-label">Update Record</span><span class="dr-co-label">Update Chapel Registration</span>
                </button>
            </div>
        </form>
    </div>
</div>

<form method="POST" id="deleteDeceasedForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" id="delete_id">
</form>
<?php endif; ?>

<!-- CONTRACT PREVIEW MODAL -->
<div id="contractPreviewOverlay" class="cm-overlay" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="contractModalTitle">
    <div class="cm-panel">
        <div class="cm-head">
            <h3 id="contractModalTitle">Memorial Service Contract</h3>
            <button type="button" class="cm-close" onclick="closeContractModal()" aria-label="Close contract">&times;</button>
        </div>
        <div class="cm-preview" id="contractPreviewWrap">
            <iframe id="contractPreviewFrame" title="Memorial service contract preview"></iframe>
        </div>
        <div class="cm-sig" id="contractSigEditor" style="display:none;">
            <div class="cm-sig-head">
                <div><strong id="contractSigTitle">Add signature</strong><span id="contractSigHint">Sign inside the box below.</span></div>
                <button type="button" class="cm-close" onclick="closeContractSignatureEditor()" aria-label="Back to contract">&times;</button>
            </div>
            <label class="cm-label" id="contractSignerLabel" for="contractSignerName">Signer name</label>
            <input type="text" class="cm-input" id="contractSignerName" maxlength="150" autocomplete="name">
            <div class="cm-pad"><canvas id="contractSignatureCanvas" width="900" height="280" aria-label="Draw signature here"></canvas></div>
            <div class="cm-sig-actions">
                <button type="button" class="cm-btn" onclick="clearContractSignaturePad()">Clear</button>
                <label class="cm-btn">Upload Signature<input type="file" accept="image/*" style="display:none;" onchange="uploadContractSignature(this)"></label>
                <button type="button" class="cm-btn" onclick="closeContractSignatureEditor()">Cancel</button>
                <button type="button" class="cm-btn cm-btn-gold" id="saveContractSignatureBtn" onclick="saveContractSignature()" disabled>Save Signature</button>
            </div>
        </div>
        <div class="cm-actions" id="contractActions">
            <button type="button" class="cm-btn" id="addPartySignatureBtn" onclick="openContractSignatureEditor('party')">Add Contracting Party Signature</button>
            <button type="button" class="cm-btn" id="addCareSignatureBtn" onclick="openContractSignatureEditor('care')">Add Family Care Rep. Signature</button>
            <button type="button" class="cm-btn cm-btn-gold<?php echo permHide('deceased_registry', 'print'); ?>" onclick="printContractPreview()">Print Contract</button>
        </div>
    </div>
</div>

<!-- PROGRESS OVERVIEW DRAWER -->
<div id="drOverviewModal" class="modal dr-modal" role="dialog" aria-modal="true" aria-labelledby="drOverviewTitle">
    <div class="modal-content dr-modal-content dr-ov-content">
        <div class="dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                </div>
                <div class="dr-modal-hero-text">
                    <h3 class="dr-modal-title" id="drOverviewTitle">Overview</h3>
                    <p class="dr-modal-subtitle" id="drOverviewMeta"></p>
                </div>
                <button type="button" class="dr-modal-close" id="drOverviewClose" aria-label="Close">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>
        <div class="dr-modal-body" id="drOverviewBody"><p class="ui-empty">Loading…</p></div>
        <div class="dr-modal-footer">
            <button type="button" class="dr-footer-btn dr-footer-btn-ghost" id="drOverviewCloseFooter">Close</button>
            <?php if ($canManageRegistry): ?>
            <button type="button" class="dr-footer-btn dr-footer-btn-primary<?php echo permHide('deceased_registry', 'edit'); ?>" id="drOverviewEdit">Edit Record</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Data bootstrap -->
<script>
    window.__deceasedServicePackageEquipment = <?php echo json_encode($servicePackageEquipment, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__deceasedServiceEquipmentByRecord = <?php echo json_encode($serviceEquipmentForClient, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__chapelOnlyEquipmentPackages = <?php echo json_encode((object)$chapelOnlyEquipmentPackages, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__deceasedReservations     = <?php echo json_encode(array_values($allReservations), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__deceasedReservationsForEdit = <?php echo json_encode(array_values($allReservationsForEdit), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__deceasedRooms            = <?php echo json_encode(array_values($rooms), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__deceasedEquipmentInventory = <?php echo json_encode(array_values($equipmentInventory), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__chapelOnlyBookings       = <?php echo json_encode(array_values($chapelOnlyBookings), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    const deceasedRecords = <?php echo json_encode(array_values($records), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__chapelBookingStarts = <?php echo json_encode((object)array_map(static function ($b) { return $b['scheduled_start']; }, $chapelBookingByReservation), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.IS_REGISTRY_ADMIN = <?php echo $isAdmin ? 'true' : 'false'; ?>;
    window.__billingByRegistry = <?php echo json_encode((object)array_map(static function ($c) {
        return ['id' => (int)$c['id'], 'balance' => (float)$c['balance'], 'total' => (float)$c['total']];
    }, $billingByRegistry), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.__billingByReservation = <?php echo json_encode((object)array_map(static function ($c) {
        return ['id' => (int)$c['id'], 'balance' => (float)$c['balance'], 'total' => (float)$c['total']];
    }, $billingByReservation), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="../assets/js/deceased_equipment.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/deceased_equipment.js') ?: time(); ?>"></script>

<script>
/* ============================================================
   Reservation picker
   ============================================================ */
function getLinkableReservationOptions() {
    return window.__deceasedReservations || [];
}
function reservationLabel(r) {
    return r.deceased_name || ('#' + r.id);
}
function renderReservationSummary(prefix, r) {
    const box = document.getElementById((prefix || '') + 'reservation_summary');
    if (!box) return;
    box.replaceChildren();
    if (!r) { box.hidden = true; return; }
    const group = (title, rows) => {
        const col = document.createElement('div');
        col.className = 'dr-linked-group';
        const head = document.createElement('div');
        head.className = 'dr-linked-title';
        head.textContent = title;
        col.appendChild(head);
        rows.forEach(([label, value]) => {
            const row = document.createElement('div');
            row.className = 'dr-linked-row';
            const k = document.createElement('span');
            k.textContent = label;
            const v = document.createElement('strong');
            v.textContent = value || '—';
            row.append(k, v);
            col.appendChild(row);
        });
        return col;
    };
    box.append(
        group('Informant', [['Name', r.family_name], ['Relationship', r.informant_relationship],
            ['Contact', r.phone_number], ['Address', r.informant_address]])
    );
    box.hidden = false;
}
function renderReservationDropdown(dropdown, items, prefix, emptyMessage) {
    dropdown.replaceChildren();
    if (!items.length) {
        const empty = document.createElement('div');
        empty.className = 'dr-combo-empty';
        empty.textContent = emptyMessage;
        dropdown.appendChild(empty);
    }
    items.forEach(r => {
        const label = reservationLabel(r);
        const option = document.createElement('div');
        option.className = 'dr-combo-item';
        option.textContent = label;
        option.addEventListener('mousedown', event => {
            event.preventDefault();
            selectReservation(prefix, r.id, label);
        });
        dropdown.appendChild(option);
    });
    dropdown.style.display = 'block';
}
function splitDeceasedName(value) {
    const raw = (value || '').trim();
    if (!raw) return { first: '', middle: '', last: '' };
    const parts = raw.split(/\s+/);
    if (parts.length === 1) return { first: parts[0], middle: '', last: '' };
    if (parts.length === 2) return { first: parts[0], middle: '', last: parts[1] };
    return {
        first: parts[0],
        middle: parts.slice(1, -1).join(' '),
        last: parts[parts.length - 1]
    };
}
function populateDeceasedFieldsFromReservation(prefix, reservation) {
    prefix = prefix || '';
    if (!reservation) return;

    const firstField = document.getElementById(prefix + 'first_name');
    const middleField = document.getElementById(prefix + 'middle_name');
    const lastField = document.getElementById(prefix + 'last_name');
    const dateField = document.getElementById(prefix + 'date_of_death');

    const parsed = splitDeceasedName(reservation.deceased_name || '');
    const firstName = reservation.deceased_first_name || parsed.first || '';
    const middleName = reservation.deceased_middle_name || parsed.middle || '';
    const lastName = reservation.deceased_family_name || parsed.last || '';

    if (firstField) firstField.value = firstName;
    if (middleField) middleField.value = middleName;
    if (lastField) lastField.value = lastName;
    if (dateField && !dateField.value) dateField.value = (reservation.reservation_date || '').slice(0, 10) || '';

    // Chapel Only informant details come from the reservation contact when still empty.
    const fillIfEmpty = (id, value) => {
        const field = document.getElementById(prefix + id);
        if (field && !field.value && value) field.value = value;
    };
    fillIfEmpty('informant_name', reservation.family_name || '');
    fillIfEmpty('informant_contact', reservation.phone_number || '');
    fillIfEmpty('informant_address', reservation.informant_address || '');
    const relationship = document.getElementById(prefix + 'informant_relationship');
    if (relationship && !relationship.value && reservation.informant_relationship) {
        const match = Array.from(relationship.options).find(option =>
            option.value && option.value.toLowerCase() === String(reservation.informant_relationship).trim().toLowerCase());
        if (match) relationship.value = match.value;
    }
}
function showReservationOptions(prefix) {
    prefix = prefix || '';
    const dropdown = document.getElementById(prefix + 'reservation_dropdown');
    if (!dropdown) return;
    renderReservationDropdown(dropdown, getLinkableReservationOptions(), prefix,
        'No eligible unlinked reservations available.');
}
function hideReservationOptions(prefix) {
    prefix = prefix || '';
    const dropdown = document.getElementById(prefix + 'reservation_dropdown');
    if (dropdown) dropdown.style.display = 'none';
}
function filterReservationOptions(prefix) {
    prefix = prefix || '';
    const input = document.getElementById(prefix + 'reservation_picker');
    const dropdown = document.getElementById(prefix + 'reservation_dropdown');
    if (!input || !dropdown) return;
    const q = (input.value || '').trim().toLowerCase();
    const items = getLinkableReservationOptions().filter(r => {
        const haystack = [r.family_name, r.deceased_name, String(r.id),
            r.reservation_date].filter(Boolean).join(' ').toLowerCase();
        return !q || haystack.includes(q);
    });
    renderReservationDropdown(dropdown, items, prefix, 'No matching reservations.');
}
function selectReservation(prefix, id, label) {
    prefix = prefix || '';
    const hidden = document.getElementById(prefix + 'reservation_id');
    const input  = document.getElementById(prefix + 'reservation_picker');
    if (hidden) hidden.value = id;
    if (input)  input.value  = label;
    const match = (window.__deceasedReservations || []).find(r => String(r.id) === String(id));
    populateDeceasedFieldsFromReservation(prefix, match);
    renderReservationSummary(prefix, match);
    hideReservationOptions(prefix);
}
function setReservationSearchValue(prefix, id) {
    prefix = prefix || '';
    const hidden = document.getElementById(prefix + 'reservation_id');
    const input  = document.getElementById(prefix + 'reservation_picker');
    if (hidden) hidden.value = id || '';
    if (!input) return;
    if (!id) { input.value = ''; renderReservationSummary(prefix, null); return; }
    const match = (window.__deceasedReservationsForEdit || []).find(r => String(r.id) === String(id));
    if (match) {
        input.value = reservationLabel(match);
        if (prefix !== 'edit_') populateDeceasedFieldsFromReservation(prefix, match);
    } else {
        input.value = '#' + id;
    }
    renderReservationSummary(prefix, match);
}

/* ============================================================
   Arrangement toggle
   ============================================================ */
const registryLguServices = {
    'LGU Opol Service': {
        deposit: '₱6,000',
        freeViewingDays: 5,
        note: 'Submit all listed documents to San Guillermo Funeral Parlor.',
        requirements: [
            "Mayor's Office (2 copies)",
            'MSWD Guarantee Letter (2 copies)',
            'Registered Death Certificate (photocopy, 2 copies)',
            'Brgy. Certificate of Indigency / Burial Assistance (2 copies)',
            'Valid ID (of processor) (2 copies)',
            'Eligibility Intake (2 copies)'
        ]
    },
    'CSWD Service (Mayor Klarex Uy)': {
        deposit: '₱8,000',
        freeViewingDays: 5,
        note: 'If the required documents are not submitted, a deposit of ₱8,000 is required.',
        requirements: [
            'Funeral Service Contract (2 copies)',
            'Barangay Certificate of Indigency for Burial Assistance (2 copies)',
            'Photocopy of Valid ID (Family Representative) (2 copies)',
            'Death Certificate, Registered (Photocopy) (2 copies)',
            "Guaranteed Letter from Mayor's Office (2 copies)"
        ]
    },
    'LGU Service (Capitan Kikang Uy)': {
        deposit: '₱5,000',
        freeViewingDays: 3,
        note: 'Submit documents to San Guillermo Funeral Parlor. If required documents are not submitted, a deposit of ₱5,000 is required.',
        requirements: [
            'Barangay Certificate of Indigency (2 copies)',
            'Photocopy of Valid ID (Family Representative) (2 copies)',
            'Death Certificate, Registered (Photocopy) (2 copies)',
            'Acknowledgment from Brgy. Carmen (2 copies)'
        ]
    }
};
const registryDefaultRequirements = [
    'BHERT',
    'Valid ID',
    'Endo Letter',
    'Indigency Certificate',
    'Death Cert',
    'Cash Deposit',
    'Cash Refund',
    'Guarantee Letter'
];
const registryPreNeedRequirements = [
    'LPA',
    'COFP',
    'Call Slip',
    'Ass. Fee',
    'Interment and Guest Book',
    'Affidavit',
    'Valid ID',
    'Photo for Tarp (max 60 pics)',
    'Flower',
    'Tribute'
];

function renderRegistryChecklist(prefix, arrangement, selectedValues) {
    const grid = document.getElementById(prefix + 'requirementsChecklistGrid');
    const title = document.getElementById(prefix + 'requirementsChecklistTitle');
    const gateMessage = document.getElementById(prefix + 'embalmingGateMessage');
    if (!grid) return;

    const lguType = document.getElementById(prefix + 'lgu_type');
    const causeOfDeath = document.getElementById(prefix + 'cause_of_death');
    const service = arrangement === 'LGU' && lguType ? registryLguServices[lguType.value] : null;
    const causeRequiresAutopsy = Boolean(causeOfDeath && /\b(accident(?:al)?|vehicular|crash)\b/i.test(causeOfDeath.value));
    if (selectedValues.includes('Death Certificate') && !selectedValues.includes('Death Cert')) {
        selectedValues = [...selectedValues, 'Death Cert'];
    }
    const hasDeathCertificate = selectedValues.includes('Death Cert');
    const hasAutopsyReport = selectedValues.includes('Autopsy Report');
    if (!hasDeathCertificate) {
        selectedValues = selectedValues.filter(item => item !== 'Autopsy Report' && item !== 'Embalming Consent');
    } else if (causeRequiresAutopsy && !hasAutopsyReport) {
        selectedValues = selectedValues.filter(item => item !== 'Embalming Consent');
    }
    const additionalRequirements = arrangement === 'LGU'
        ? (service ? service.requirements : [])
        : arrangement === 'Pre-Need'
            ? registryPreNeedRequirements
            : [];
    const requirements = [...new Set([
        ...registryDefaultRequirements,
        ...(causeRequiresAutopsy ? ['Autopsy Report'] : []),
        ...additionalRequirements,
        'Embalming Consent'
    ])];
    if (title) title.textContent = service ? 'Required documents (select submitted items)' : 'Requirements Checklist';
    grid.replaceChildren();

    requirements.forEach((item) => {
        const label = document.createElement('label');
        label.className = item === 'Embalming Consent' ? 'chk embalming-consent-checklist-item' : 'chk';
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.name = 'requirements_checklist[]';
        checkbox.value = item;
        checkbox.checked = selectedValues.includes(item);
        checkbox.disabled = item !== 'Death Cert' && !hasDeathCertificate;
        if (item === 'Embalming Consent' && causeRequiresAutopsy && !hasAutopsyReport) {
            checkbox.disabled = true;
        }
        const text = document.createElement('span');
        text.textContent = item;
        label.append(checkbox, text);
        grid.appendChild(label);
    });

    if (gateMessage) {
        if (!hasDeathCertificate) {
            gateMessage.textContent = 'Cannot proceed to embalming due to lacking death certificate.';
            gateMessage.hidden = false;
        } else if (causeRequiresAutopsy && !hasAutopsyReport) {
            gateMessage.textContent = 'Autopsy Report is required before embalming can proceed.';
            gateMessage.hidden = false;
        } else {
            gateMessage.hidden = true;
            gateMessage.textContent = '';
        }
    }

    if (arrangement === 'LGU' && !service) {
        const prompt = document.createElement('p');
        prompt.className = 'lgu-checklist-prompt';
        prompt.textContent = 'Select an LGU service above to view its required documents.';
        grid.appendChild(prompt);
    }
}

function updateRegistryLguDetails(prefix) {
    const type = document.getElementById(prefix + 'lgu_type');
    const card = document.getElementById(prefix + 'lguPolicyCard');
    const deposit = document.getElementById(prefix + 'lguDeposit');
    const freeViewing = document.getElementById(prefix + 'lguFreeViewing');
    const note = document.getElementById(prefix + 'lguPolicyNote');
    if (!card || !type) return;

    const service = registryLguServices[type.value];
    card.hidden = !service;
    if (deposit) deposit.textContent = service ? service.deposit : '—';
    if (freeViewing) freeViewing.textContent = service ? service.freeViewingDays + ' days' : '—';
    if (note) {
        note.textContent = service
            ? service.note + ' Excess viewing is ₱1,500 per day after the free viewing period.'
            : '';
    }
}

function toggleRegistryArrangement(prefix) {
    prefix = prefix || '';
    const type = document.getElementById(prefix + 'arrangement_type');
    const lguType = document.getElementById(prefix + 'lgu_type');
    ['atneed', 'lgu', 'preneed'].forEach(section => {
        const el = document.getElementById(prefix + 'registry-' + section);
        if (el) el.style.display = 'none';
    });
    const value = type ? type.value : '';
    if (lguType) lguType.required = value === 'LGU';
    const map = { 'At-Need': 'atneed', 'LGU': 'lgu', 'Pre-Need': 'preneed' };
    if (map[value]) {
        const el = document.getElementById(prefix + 'registry-' + map[value]);
        if (el) el.style.display = 'block';
    }
    updateRegistryLguDetails(prefix);
    renderRegistryChecklist(prefix, value, getRegistryChecklistValues(prefix));
}

function getRegistryChecklistValues(prefix) {
    const modalId = prefix === 'edit_' ? 'editDeceasedModal' : 'addDeceasedModal';
    return Array.from(document.querySelectorAll('#' + modalId + ' input[name="requirements_checklist[]"]:checked'))
        .map(checkbox => checkbox.value);
}

function attachRegistryChecklistHandlers(prefix) {
    const modalId = prefix === 'edit_' ? 'editDeceasedModal' : 'addDeceasedModal';
    const modal = document.getElementById(modalId);
    if (!modal) return;

    modal.addEventListener('change', event => {
        if (!event.target || event.target.name !== 'requirements_checklist[]') return;
        const arrangement = document.getElementById(prefix + 'arrangement_type');
        renderRegistryChecklist(prefix, arrangement ? arrangement.value : '', getRegistryChecklistValues(prefix));
    });
    modal.addEventListener('input', event => {
        if (!event.target || event.target.id !== prefix + 'cause_of_death') return;
        const arrangement = document.getElementById(prefix + 'arrangement_type');
        renderRegistryChecklist(prefix, arrangement ? arrangement.value : '', getRegistryChecklistValues(prefix));
    });
    modal.addEventListener('submit', () => {
        modal.querySelectorAll('[data-disabled-checklist-value]').forEach(input => input.remove());
        modal.querySelectorAll('input[name="requirements_checklist[]"]:checked:disabled').forEach(checkbox => {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'requirements_checklist[]';
            hidden.value = checkbox.value;
            hidden.dataset.disabledChecklistValue = '';
            modal.querySelector('form').appendChild(hidden);
        });
    });
}

function toggleServiceScope(prefix) {
    prefix = prefix || '';
    const modal = document.getElementById(prefix ? 'editDeceasedModal' : 'addDeceasedModal');
    const chapelSection = document.getElementById(prefix + 'chapelDetails');
    const travelSection = document.getElementById(prefix + 'travelDetails');
    const homeSection = document.getElementById(prefix + 'homeDetails');
    const chapelSelect = document.getElementById(prefix + 'chapel_id');
    const chapelDays = document.getElementById(prefix + 'chapel_days');
    const roomRateType = document.getElementById(prefix + 'room_rate_type');
    const travelLocation = document.getElementById(prefix + 'travel_location');
    const intermentLocation = document.getElementById(prefix + 'interment_location');
    const intermentDate = document.getElementById(prefix + 'interment_date');
    const intermentTime = document.getElementById(prefix + 'interment_time');
    if (!modal || !chapelSection || !travelSection || !homeSection || !chapelSelect || !chapelDays) return;
    // Chapel Only keeps these Full Service fields disabled.
    if (getRegistrationType(prefix) === 'chapel_only') {
        updateChapelGate(prefix);
        return;
    }

    const selectedScope = modal.querySelector('input[name="service_scope"]:checked');
    const scope = selectedScope ? selectedScope.value : '';
    const needsTravel = scope === 'travel';
    const needsHome = scope === 'home';
    const needsChapel = scope === 'chapel';

    travelSection.style.display = needsTravel ? 'block' : 'none';
    homeSection.style.display = needsHome ? 'block' : 'none';
    chapelSection.style.display = needsChapel ? 'block' : 'none';
    if (travelLocation) {
        travelLocation.disabled = !needsTravel;
        travelLocation.required = needsTravel;
    }
    [intermentLocation, intermentDate, intermentTime].forEach((field) => {
        if (field) {
            field.disabled = !needsHome;
            field.required = needsHome;
        }
    });
    chapelSelect.disabled = !needsChapel;
    chapelDays.disabled = !needsChapel;
    if (roomRateType) roomRateType.disabled = !needsChapel;
    chapelSelect.required = Boolean(needsChapel);
    chapelDays.required = Boolean(needsChapel);
    const chapelStart = document.getElementById(prefix + 'chapel_start');
    if (chapelStart) {
        chapelStart.disabled = !needsChapel;
        chapelStart.required = needsChapel;
        if (needsChapel && !chapelStart.value) chapelStart.value = defaultChapelStart(null);
    }
    toggleOtherChapel(prefix);
    if (needsChapel) {
        updateChapelPricing(prefix);
        scheduleChapelRefresh(prefix);
    }
    updateChapelGate(prefix);
    updateContractPrice(prefix);
}

/* ============================================================
   Chapel availability: start + days → only free rooms are selectable
   ============================================================ */
const chapelRefreshTimers = {};
const chapelRequestSeq = {};
const chapelPreselect = {};
const chapelAvailableIds = {};
const chapelServerEnd = {};

function chapelEls(prefix) {
    return {
        modal: getRegistryModal(prefix),
        form: document.getElementById(prefix ? 'editDeceasedForm' : 'addDeceasedForm'),
        start: document.getElementById(prefix + 'chapel_start'),
        days: document.getElementById(prefix + 'chapel_days'),
        select: document.getElementById(prefix + 'chapel_id'),
        otherName: document.getElementById(prefix + 'chapel_other_name'),
        status: document.getElementById(prefix + 'chapelRoomStatus'),
        summary: document.getElementById(prefix + 'chapelBookingSummary'),
    };
}

function isChapelBookingMode(prefix) {
    const modal = getRegistryModal(prefix);
    const scope = modal && modal.querySelector('input[name="service_scope"]:checked');
    return getRegistrationType(prefix) !== 'chapel_only' && scope && scope.value === 'chapel';
}

/** Whole number 1–30, or null. */
function chapelDaysValue(prefix) {
    const raw = String(chapelEls(prefix).days?.value || '').trim();
    if (!/^\d+$/.test(raw)) return null;
    const days = parseInt(raw, 10);
    return days >= 1 && days <= 30 ? days : null;
}

function pad2(n) { return String(n).padStart(2, '0'); }
function toLocalInput(date) {
    return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}T${pad2(date.getHours())}:${pad2(date.getMinutes())}`;
}

/** Tomorrow 8:00 AM, or pick-up + 1 hour for a record transferred from Pick-up Registration (if still ahead). */
function defaultChapelStart(row) {
    if (row && row.pickup_datetime) {
        const pickup = new Date(String(row.pickup_datetime).replace(' ', 'T'));
        pickup.setHours(pickup.getHours() + 1);
        if (!Number.isNaN(pickup.getTime()) && pickup > new Date()) return toLocalInput(pickup);
    }
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    tomorrow.setHours(8, 0, 0, 0);
    return toLocalInput(tomorrow);
}

function formatChapelDateTime(date) {
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const h = date.getHours() % 12 || 12;
    return `${months[date.getMonth()]} ${date.getDate()}, ${date.getFullYear()} ${h}:${pad2(date.getMinutes())} ${date.getHours() < 12 ? 'AM' : 'PM'}`;
}

function setChapelStatus(prefix, text, kind, suggestion) {
    const { status, start } = chapelEls(prefix);
    if (!status) return;
    status.replaceChildren();
    status.hidden = !text;
    status.className = 'dr-chapel-status' + (kind ? ' is-' + kind : '');
    if (!text) return;
    status.append(document.createTextNode(text));
    if (suggestion) {
        status.append(document.createTextNode(' '));
        const use = document.createElement('button');
        use.type = 'button';
        use.textContent = 'use this date';
        use.addEventListener('click', () => {
            start.value = suggestion;
            loadChapelRooms(prefix);
        });
        status.append(use);
    }
}

/* ── Holding room option (api/holding.php → Chapel::decidePlacement) ──────────────────────────────
   When the wanted chapel is occupied (others free → "choose") or every chapel is (→ "hold_required"),
   staff can let the family wait in a holding room for it. The choice travels as hidden fields:
   placement_mode=hold, hold_any (no specific chapel), hold_confirm_lock (lock warning accepted). */
const chapelHold = {}; // prefix → { chapelId, any } while "wait in holding" is selected

function setHoldFields(form, hold) {
    if (!form) return;
    form.querySelectorAll('input[data-hold-field]').forEach(input => input.remove());
    if (!hold) return;
    const add = (name, value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        input.dataset.holdField = '1';
        form.appendChild(input);
    };
    add('placement_mode', 'hold');
    add('hold_any', hold.any ? '1' : '0');
    if (hold.confirmLock) add('hold_confirm_lock', '1');
}

function holdBoxAfter(anchor) {
    if (!anchor) return null;
    let box = anchor.nextElementSibling;
    if (!box || !box.classList.contains('dr-hold-box')) {
        box = document.createElement('div');
        box.className = 'dr-hold-box';
        box.setAttribute('role', 'status');
        anchor.after(box);
    }
    return box;
}

function clearHold(prefix, anchor) {
    delete chapelHold[prefix];
    setHoldFields(document.getElementById(prefix ? 'editDeceasedForm' : 'addDeceasedForm'), null);
    const box = anchor && anchor.nextElementSibling;
    if (box && box.classList.contains('dr-hold-box')) box.remove();
}

/** Ask the server where this family can go; render the hold option under `anchor`. */
async function showHoldOptions(prefix, anchor, select, params, onChosen, isCurrent) {
    const form = document.getElementById(prefix ? 'editDeceasedForm' : 'addDeceasedForm');
    const reservationId = form?.querySelector('[name="reservation_id"]')?.value;
    if (reservationId) params.set('exclude_reservation_id', reservationId);
    if (form?.dataset.editRecordId) params.set('exclude_registry_id', form.dataset.editRecordId);
    params.set('action', 'decide');
    let result;
    try {
        const response = await fetch('../api/holding.php?' + params, { cache: 'no-store', credentials: 'same-origin' });
        result = await response.json();
        if (!response.ok || !result.success) return;
    } catch (e) { return; }
    if (isCurrent && !isCurrent()) return; // a newer date/room change is already loading
    if (result.decision === 'book') return;
    const hold = result.hold || {};
    const box = holdBoxAfter(anchor);
    box.replaceChildren();
    const optionName = id => select?.querySelector(`option[value="${CSS.escape(String(id))}"]`)?.dataset.name
        || select?.querySelector(`option[value="${CSS.escape(String(id))}"]`)?.textContent.trim() || 'the chapel';
    const line = (text, cls) => {
        const p = document.createElement('p');
        if (cls) p.className = cls;
        p.textContent = text;
        box.appendChild(p);
        return p;
    };
    const target = hold.target_chapel_name || optionName(result.preferred_chapel_id);
    if (result.decision === 'choose') {
        line(`${target} is occupied${hold.blocking ? ' until ' + hold.blocking.end_label : ''}. Pick a free chapel above, or let the family wait in holding for ${target}.`);
    } else {
        line(`All chapels are full for these dates.${hold.feasible ? ` ${target} frees up first.` : ''}`);
    }
    if (!hold.feasible) {
        line(hold.message || 'Holding is not possible right now.', 'dr-hold-problem');
        return;
    }
    const final = hold.blocking && hold.blocking.final;
    const detail = line(`Holding room: ${hold.holding_room.name} · expected transfer ${hold.transfer_label} (about ${hold.wait_hours} h wait) `);
    const badge = document.createElement('span');
    badge.className = 'dr-hold-badge ' + (final ? 'is-final' : 'is-tentative');
    badge.textContent = final ? 'FINAL' : 'TENTATIVE';
    badge.title = final ? 'The current wake end is locked.' : 'The current family can still extend; the transfer time may move.';
    detail.appendChild(badge);
    let lockBox = null;
    if (hold.lock_needed) {
        const warn = line(hold.lock_warning, 'dr-hold-warning');
        const label = document.createElement('label');
        lockBox = document.createElement('input');
        lockBox.type = 'checkbox';
        label.append(lockBox, document.createTextNode(' I understand — lock their wake end.'));
        warn.after(label);
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'dr-hold-btn';
    button.textContent = `Wait in holding for ${target}`;
    button.addEventListener('click', () => {
        if (lockBox && !lockBox.checked) {
            lockBox.focus();
            alert(hold.lock_warning);
            return;
        }
        const chosen = { chapelId: hold.target_chapel_id, any: !result.preferred_chapel_id, confirmLock: Boolean(lockBox && lockBox.checked) };
        chapelHold[prefix] = chosen;
        setHoldFields(form, chosen);
        const option = select?.querySelector(`option[value="${CSS.escape(String(hold.target_chapel_id))}"]`);
        if (option) { option.hidden = false; option.disabled = false; }
        if (select) { select.disabled = false; select.value = String(hold.target_chapel_id); select.setCustomValidity(''); }
        button.textContent = `✓ Waiting in holding for ${target}`;
        button.disabled = true;
        if (onChosen) onChosen();
    });
    box.appendChild(button);
}

function scheduleChapelRefresh(prefix) {
    clearTimeout(chapelRefreshTimers[prefix]);
    updateChapelSummary(prefix);
    updateChapelGate(prefix);
    chapelRefreshTimers[prefix] = setTimeout(() => loadChapelRooms(prefix), 300);
}

function setChapelPlaceholder(select, text) {
    const placeholder = select.querySelector('option[value=""]');
    if (placeholder) placeholder.textContent = text;
}

async function loadChapelRooms(prefix) {
    const els = chapelEls(prefix);
    if (!els.select || !els.start || !isChapelBookingMode(prefix)) return;
    const days = chapelDaysValue(prefix);
    const wanted = chapelPreselect[prefix] != null ? String(chapelPreselect[prefix]) : els.select.value;

    if (!els.start.value || !days) {
        els.select.disabled = true;
        setChapelPlaceholder(els.select, 'Select start date and days first');
        setChapelStatus(prefix, els.days.value && !days ? 'Days must be a whole number from 1 to 30.' : '', 'error');
        updateChapelSummary(prefix);
        updateChapelGate(prefix);
        return;
    }

    const seq = (chapelRequestSeq[prefix] || 0) + 1;
    chapelRequestSeq[prefix] = seq;
    els.select.disabled = true;
    setChapelPlaceholder(els.select, 'Checking availability…');
    clearHold(prefix, els.status); // dates changed: the hold choice is re-offered below if still needed
    updateChapelGate(prefix);

    const params = new URLSearchParams({ start: els.start.value, days: String(days) });
    const reservationId = els.form?.querySelector('[name="reservation_id"]')?.value;
    if (reservationId) params.set('exclude_reservation_id', reservationId);
    if (els.form?.dataset.editRecordId) params.set('exclude_registry_id', els.form.dataset.editRecordId);

    let result;
    try {
        const response = await fetch('../api/available_chapels.php?' + params, { cache: 'no-store', credentials: 'same-origin' });
        result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Unable to check availability.');
    } catch (error) {
        if (seq !== chapelRequestSeq[prefix]) return;
        setChapelPlaceholder(els.select, 'Select chapel');
        els.select.disabled = false;
        setChapelStatus(prefix, error.message || 'Unable to check availability.', 'error');
        updateChapelGate(prefix);
        return;
    }
    if (seq !== chapelRequestSeq[prefix]) return; // a newer date change is already loading
    delete chapelPreselect[prefix];
    // End time computed on the server (ChapelTime::endFromBlocks), tied to the start/days it was computed for.
    chapelServerEnd[prefix] = { key: `${els.start.value}|${days}`, end: result.end };

    const available = new Map(result.rooms.map(room => [String(room.id), room]));
    chapelAvailableIds[prefix] = new Set(available.keys());
    Array.from(els.select.options).forEach(option => {
        if (option.value === '' || option.value === 'other') return;
        const name = option.dataset.name || option.textContent.trim();
        option.dataset.name = name;
        const room = available.get(option.value);
        option.hidden = !room;
        option.disabled = !room;
        // chapels.capacity is seating for mourners (there is no occupant-slot column).
        option.textContent = room && room.capacity > 0 ? `${name} · ${room.capacity} seats` : name;
    });

    let message = '';
    let kind = 'ok';
    let suggestion = null;
    if (wanted && wanted !== 'other' && !available.has(wanted)) {
        const lost = els.select.querySelector(`option[value="${CSS.escape(wanted)}"]`);
        els.select.value = '';
        message = `${lost?.dataset.name || 'That room'} is not available for these dates. Pick another room.`;
        kind = 'error';
    } else {
        els.select.value = wanted || '';
    }

    if (!result.rooms.length) {
        els.select.value = '';
        els.select.disabled = true;
        setChapelPlaceholder(els.select, 'No chapel rooms available for these dates');
        if (result.next_available) {
            const next = new Date(result.next_available);
            message = `Next available: ${formatChapelDateTime(next).replace(/, \d{4}/, ',')} —`;
            suggestion = result.next_available;
        } else {
            message = 'No chapel room frees up in the next 60 days.';
        }
        kind = 'error';
    } else {
        els.select.disabled = false;
        setChapelPlaceholder(els.select, 'Select chapel');
        if (kind !== 'error') message = `${result.rooms.length} of ${result.total_bookable} rooms available`;
    }
    setChapelStatus(prefix, message, kind, suggestion);

    toggleOtherChapel(prefix);
    updateChapelPricing(prefix);
    updateContractPrice(prefix);
    updateChapelSummary(prefix);
    updateChapelGate(prefix);

    // Wanted chapel taken, or every chapel taken: offer the holding room.
    const wantedTaken = wanted && wanted !== 'other' && !available.has(wanted);
    if (wantedTaken || !result.rooms.length) {
        const params = new URLSearchParams({ start: els.start.value, days: String(days) });
        if (wantedTaken) params.set('preferred_chapel_id', wanted);
        await showHoldOptions(prefix, els.status, els.select, params, () => {
            setChapelStatus(prefix, '', '');
            toggleOtherChapel(prefix);
            updateChapelPricing(prefix);
            updateContractPrice(prefix);
            updateChapelSummary(prefix);
            updateChapelGate(prefix);
        }, () => seq === chapelRequestSeq[prefix]);
    }
}

/* Month view of chapel availability.
   All rooms: free-room counts per day (read-only). This room: one room's booked/free days; clicking two
   free days fills the form's dates (Chapel Only: Wake Start/End; Full Service: chapel start + days). */
const chapelCal = { prefix: '', kind: 'full', mode: 'all', month: null, seq: 0, pick: null, days: {} };

/** The form fields the calendar reads and fills: Chapel Only (kind 'co') or Full Service. */
function chapelCalTarget() {
    const p = chapelCal.prefix;
    if (chapelCal.kind === 'co') {
        return {
            select: document.getElementById(p + 'co_chapel_id'),
            start: document.getElementById(p + 'wake_start')?.value || '',
            end: document.getElementById(p + 'wake_end')?.value || '',
        };
    }
    const els = chapelEls(p);
    const days = chapelDaysValue(p);
    const start = els.start?.value || '';
    return { select: els.select, start, end: start && days ? toLocalInput(new Date(new Date(start).getTime() + days * 86400000)) : '' };
}
function chapelCalRoomId() {
    const value = chapelCalTarget().select?.value || '';
    return value && value !== 'other' ? value : '';
}
function chapelCalMessage(text, isError) {
    const msg = document.getElementById('drChapelCalMsg');
    if (!msg) return;
    msg.textContent = text || '';
    msg.classList.toggle('is-error', Boolean(isError));
}

function openChapelCalendar(prefix, kind) {
    chapelCal.prefix = prefix || '';
    chapelCal.kind = kind === 'co' ? 'co' : 'full';
    chapelCal.pick = null;
    chapelCal.days = {};
    chapelCal.mode = chapelCalRoomId() ? 'room' : 'all';
    const startValue = chapelCalTarget().start;
    const base = startValue ? new Date(startValue) : new Date();
    chapelCal.month = new Date(base.getFullYear(), base.getMonth(), 1);
    let pop = document.getElementById('drChapelCal');
    if (!pop) {
        pop = document.createElement('div');
        pop.id = 'drChapelCal';
        pop.className = 'dr-cal-overlay';
        pop.innerHTML = `
            <div class="dr-cal" role="dialog" aria-modal="true" aria-labelledby="drChapelCalTitle">
                <div class="dr-cal-mode" role="group" aria-label="Calendar view">
                    <button type="button" data-mode="all">All rooms</button>
                    <button type="button" data-mode="room">This room</button>
                </div>
                <div class="dr-cal-head">
                    <button type="button" class="dr-cal-nav" data-step="-1" aria-label="Previous month">‹</button>
                    <h3 id="drChapelCalTitle"></h3>
                    <button type="button" class="dr-cal-nav" data-step="1" aria-label="Next month">›</button>
                </div>
                <div class="dr-cal-grid" id="drChapelCalGrid"></div>
                <div class="dr-cal-legend dr-cal-legend-all">
                    <span><i class="is-free"></i>Available</span>
                    <span><i class="is-some"></i>Limited</span>
                    <span><i class="is-full"></i>Fully booked</span>
                </div>
                <div class="dr-cal-legend dr-cal-legend-room">
                    <span><i class="is-open"></i>Free</span>
                    <span><i class="is-booked"></i>Booked</span>
                    <span><i class="is-range"></i>Your dates</span>
                </div>
                <p class="dr-cal-msg" id="drChapelCalMsg" role="status" aria-live="polite"></p>
                <div class="dr-cal-foot">
                    <span id="drChapelCalNote">Numbers show rooms free for the whole day.</span>
                    <button type="button" class="dr-cal-close">Close</button>
                </div>
            </div>`;
        document.body.appendChild(pop);
        pop.addEventListener('click', event => {
            if (event.target === pop || event.target.closest('.dr-cal-close')) { closeChapelCalendar(); return; }
            const nav = event.target.closest('.dr-cal-nav');
            if (nav) {
                chapelCal.month.setMonth(chapelCal.month.getMonth() + Number(nav.dataset.step));
                renderChapelCalendar();
                return;
            }
            const mode = event.target.closest('[data-mode]');
            if (mode && !mode.disabled) {
                chapelCal.mode = mode.dataset.mode;
                chapelCal.pick = null;
                chapelCalMessage('');
                renderChapelCalendar();
                return;
            }
            const day = event.target.closest('.dr-cal-day.is-pickable');
            if (day) chapelCalPick(day.dataset.date);
        });
        pop.addEventListener('keydown', event => {
            const day = event.target.closest && event.target.closest('.dr-cal-day.is-pickable');
            if (day && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); chapelCalPick(day.dataset.date); }
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && pop.classList.contains('is-open')) closeChapelCalendar();
        });
    }
    chapelCalMessage('');
    pop.classList.add('is-open');
    renderChapelCalendar();
    pop.querySelector('.dr-cal-close').focus();
}

/** First click = first day, second click = last day; a range across a booked day is refused. */
function chapelCalPick(date) {
    if (!chapelCal.pick || date < chapelCal.pick) {
        chapelCal.pick = date;
        chapelCalMessage('Now click the last day of the stay.');
        renderChapelCalendar();
        return;
    }
    const first = chapelCal.pick;
    for (let d = new Date(first + 'T00:00:00'); toLocalInput(d).slice(0, 10) <= date; d.setDate(d.getDate() + 1)) {
        const info = chapelCal.days[toLocalInput(d).slice(0, 10)];
        if (!info || info.state !== 'free' || info.past) {
            chapelCal.pick = null;
            chapelCalMessage('That range crosses a booking. Pick a shorter range.', true);
            renderChapelCalendar();
            return;
        }
    }
    // Keep the form's time of day (default 8:00 AM); N × 24-hour blocks from the start.
    const target = chapelCalTarget();
    const time = target.start ? target.start.slice(11, 16) : '08:00';
    const startValue = `${first}T${time}`;
    const blocks = Math.max(1, Math.round((new Date(date + 'T00:00:00') - new Date(first + 'T00:00:00')) / 86400000));
    const p = chapelCal.prefix;
    if (chapelCal.kind === 'co') {
        document.getElementById(p + 'wake_start').value = startValue;
        document.getElementById(p + 'wake_end').value = toLocalInput(new Date(new Date(startValue).getTime() + blocks * 86400000));
        closeChapelCalendar();
        checkChapelOnlyAvailability(p);
    } else {
        const els = chapelEls(p);
        els.start.value = startValue;
        els.days.value = String(Math.min(30, blocks));
        closeChapelCalendar();
        // Same handlers as typing: pricing, contract price and the room list refresh.
        els.days.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

function closeChapelCalendar() {
    document.getElementById('drChapelCal')?.classList.remove('is-open');
}

async function renderChapelCalendar() {
    const month = chapelCal.month;
    const grid = document.getElementById('drChapelCalGrid');
    const note = document.getElementById('drChapelCalNote');
    const roomId = chapelCalRoomId();
    if (chapelCal.mode === 'room' && !roomId) chapelCal.mode = 'all';
    const roomMode = chapelCal.mode === 'room';
    const roomName = roomId ? (chapelCalTarget().select.selectedOptions[0]?.dataset.name || 'This room') : '';
    const pop = document.getElementById('drChapelCal');
    pop.querySelector('.dr-cal').classList.toggle('is-room-mode', roomMode);
    pop.querySelectorAll('[data-mode]').forEach(button => {
        button.setAttribute('aria-pressed', button.dataset.mode === chapelCal.mode ? 'true' : 'false');
        if (button.dataset.mode === 'room') {
            button.disabled = !roomId;
            button.title = roomId ? '' : 'Select a chapel first';
        }
    });
    document.getElementById('drChapelCalTitle').textContent =
        month.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }) + (roomMode ? ` · ${roomName}` : '');
    if (roomMode) return renderChapelRoomMonth(roomId);
    const pad = n => String(n).padStart(2, '0');
    const key = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

    grid.replaceChildren();
    ['S', 'M', 'T', 'W', 'T', 'F', 'S'].forEach(label => {
        const cell = document.createElement('div');
        cell.className = 'dr-cal-dow';
        cell.textContent = label;
        grid.appendChild(cell);
    });
    for (let i = 0; i < month.getDay(); i++) grid.appendChild(document.createElement('div'));
    const cells = {};
    const daysInMonth = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
    const todayKey = key(new Date());
    const startValue = chapelCalTarget().start.slice(0, 10);
    for (let d = 1; d <= daysInMonth; d++) {
        const k = key(new Date(month.getFullYear(), month.getMonth(), d));
        const cell = document.createElement('div');
        cell.className = 'dr-cal-day is-loading';
        if (k === todayKey) cell.classList.add('is-today');
        if (k === startValue) cell.classList.add('is-selected');
        if (k < todayKey) cell.classList.add('is-past');
        cell.innerHTML = `<span class="dr-cal-num">${d}</span><span class="dr-cal-count"></span>`;
        grid.appendChild(cell);
        cells[k] = cell;
    }

    const seq = ++chapelCal.seq;
    note.textContent = 'Loading availability…';
    const params = new URLSearchParams({ month: `${month.getFullYear()}-${pad(month.getMonth() + 1)}` });
    const form = chapelEls(chapelCal.prefix).form;
    const reservationId = form?.querySelector('[name="reservation_id"]')?.value;
    if (reservationId) params.set('exclude_reservation_id', reservationId);
    if (form?.dataset.editRecordId) params.set('exclude_registry_id', form.dataset.editRecordId);
    try {
        const response = await fetch('../api/available_chapels.php?' + params, { cache: 'no-store', credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message);
        if (seq !== chapelCal.seq) return;
        Object.entries(result.days).forEach(([k, free]) => {
            const cell = cells[k];
            if (!cell) return;
            cell.classList.remove('is-loading');
            // Limited = 30% of rooms or fewer left, so a single long-term booking doesn't paint every day amber.
            cell.classList.add(free === 0 ? 'is-full' : free <= result.total_bookable * 0.3 ? 'is-some' : 'is-free');
            cell.querySelector('.dr-cal-count').textContent = `${free}/${result.total_bookable}`;
            cell.title = free === 0 ? 'Fully booked' : `${free} of ${result.total_bookable} rooms free all day`;
        });
        note.textContent = 'Numbers show rooms free for the whole day.';
    } catch (error) {
        if (seq !== chapelCal.seq) return;
        Object.values(cells).forEach(cell => cell.classList.remove('is-loading'));
        note.textContent = 'Unable to load availability right now.';
    }
}

/** "This room": booked days (light blue, family name), free days clickable, the form's dates in dark green. */
async function renderChapelRoomMonth(roomId) {
    const month = chapelCal.month;
    const grid = document.getElementById('drChapelCalGrid');
    const note = document.getElementById('drChapelCalNote');
    const monthKey = `${month.getFullYear()}-${pad2(month.getMonth() + 1)}`;
    const target = chapelCalTarget();
    const rangeStart = target.start.slice(0, 10);
    const rangeEnd = target.end ? target.end.slice(0, 10) : rangeStart;
    const todayKey = toLocalInput(new Date()).slice(0, 10);

    grid.replaceChildren();
    ['S', 'M', 'T', 'W', 'T', 'F', 'S'].forEach(label => {
        const cell = document.createElement('div');
        cell.className = 'dr-cal-dow';
        cell.textContent = label;
        grid.appendChild(cell);
    });
    for (let i = 0; i < month.getDay(); i++) grid.appendChild(document.createElement('div'));
    const cells = {};
    const daysInMonth = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
    for (let d = 1; d <= daysInMonth; d++) {
        const k = `${monthKey}-${pad2(d)}`;
        const cell = document.createElement('div');
        cell.className = 'dr-cal-day is-loading';
        cell.dataset.date = k;
        if (k === todayKey) cell.classList.add('is-today');
        if (k < todayKey) cell.classList.add('is-past');
        if (rangeStart && k >= rangeStart && k <= rangeEnd) cell.classList.add('is-range');
        if (k === chapelCal.pick) cell.classList.add('is-pick');
        cell.innerHTML = `<span class="dr-cal-num">${d}</span><span class="dr-cal-count"></span><span class="dr-cal-dot" aria-hidden="true"></span>`;
        grid.appendChild(cell);
        cells[k] = cell;
    }

    const seq = ++chapelCal.seq;
    note.textContent = 'Loading this room…';
    const params = coExcludeParams(chapelCal.prefix, new URLSearchParams({ month: monthKey, chapel_id: roomId }));
    try {
        const response = await fetch('../api/available_chapels.php?' + params, { cache: 'no-store', credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message);
        if (seq !== chapelCal.seq) return;
        Object.assign(chapelCal.days, result.days);
        Object.entries(result.days).forEach(([k, info]) => {
            const cell = cells[k];
            if (!cell) return;
            cell.classList.remove('is-loading');
            if (info.state === 'booked') {
                cell.classList.add('is-booked');
                cell.querySelector('.dr-cal-count').textContent = info.family || 'Booked';
                cell.title = `Booked · ${info.family || 'Family'}`;
            } else {
                cell.classList.add('is-open');
                if (!info.past) {
                    cell.classList.add('is-pickable');
                    cell.tabIndex = 0;
                    cell.setAttribute('role', 'button');
                    cell.setAttribute('aria-label', `${Number(k.slice(8))} — free`);
                }
            }
        });
        note.textContent = 'Click a free day to start, then the last day of the stay.';
    } catch (error) {
        if (seq !== chapelCal.seq) return;
        Object.values(cells).forEach(cell => cell.classList.remove('is-loading'));
        note.textContent = 'Unable to load this room right now.';
    }
}

function onChapelRoomChange(prefix) {
    const els = chapelEls(prefix);
    // Picking a different (free) chapel replaces the holding choice.
    if (chapelHold[prefix] && String(chapelHold[prefix].chapelId) !== els.select.value) {
        delete chapelHold[prefix];
        setHoldFields(els.form, null);
        const button = els.status?.nextElementSibling?.querySelector?.('.dr-hold-btn');
        if (button) { button.disabled = false; button.textContent = button.textContent.replace(/^✓ Waiting/, 'Wait'); }
    }
    if (els.status && els.status.classList.contains('is-error') && els.select.value) {
        const free = chapelAvailableIds[prefix]?.size || 0;
        setChapelStatus(prefix, free ? `${free} room${free === 1 ? '' : 's'} available` : '', 'ok');
    }
    updateChapelSummary(prefix);
    updateChapelGate(prefix);
}

/** "Room A · Oct 27, 8:00 AM → Oct 31, 8:00 AM (4 × 24h)" — the end comes from the server, not browser math. */
function updateChapelSummary(prefix) {
    const els = chapelEls(prefix);
    if (!els.summary) return;
    const days = chapelDaysValue(prefix);
    const option = els.select?.selectedOptions[0];
    const room = els.select?.value && els.select.value !== 'other' ? (option?.dataset.name || option?.textContent) : '';
    if (!isChapelBookingMode(prefix) || !els.start?.value || !days || !room) {
        els.summary.hidden = true;
        return;
    }
    const server = chapelServerEnd[prefix];
    const short = value => formatChapelDateTime(new Date(value)).replace(/, \d{4}/, ',');
    els.summary.textContent = server && server.key === `${els.start.value}|${days}`
        ? `${room} · ${short(els.start.value)} → ${short(server.end)} (${days} × 24h)`
        : `${room} · ${short(els.start.value)} → calculating… (${days} × 24h)`;
    els.summary.hidden = false;
}

/** Save stays disabled until start, days and an available room (or a named Other chapel) are set. */
function updateChapelGate(prefix) {
    const els = chapelEls(prefix);
    const submit = els.form?.querySelector('button[type="submit"]');
    if (!submit) return;
    if (!isChapelBookingMode(prefix)) {
        // Chapel Only: blocked while the chosen room conflicts with the wake dates (a hold resolves it).
        submit.disabled = getRegistrationType(prefix) === 'chapel_only' && Boolean(coChapelBlocked[prefix]);
        return;
    }
    const value = els.select?.value || '';
    const holding = chapelHold[prefix] && String(chapelHold[prefix].chapelId) === value;
    const roomOk = value === 'other'
        ? Boolean(els.otherName?.value.trim())
        : Boolean(value) && !els.select.disabled && (holding || (chapelAvailableIds[prefix]?.has(value) ?? false));
    submit.disabled = !(els.start?.value && chapelDaysValue(prefix) && roomOk);
}

function toggleOtherChapel(prefix) {
    prefix = prefix || '';
    const chapelSelect = document.getElementById(prefix + 'chapel_id');
    const field = document.getElementById(prefix + 'otherChapelField');
    const otherName = document.getElementById(prefix + 'chapel_other_name');
    if (!chapelSelect || !field || !otherName) return;
    const isOther = chapelSelect.value === 'other' && !chapelSelect.disabled;
    field.style.display = isOther ? 'block' : 'none';
    otherName.disabled = !isOther;
    otherName.required = isOther;
}

/* ============================================================
   Registration type (Full Service / Chapel Only)
   ============================================================ */
const chapelOnlyRequiredOverrides = { date_of_birth: false, religion: false, gender: true };

function getRegistryModal(prefix) {
    return document.getElementById(prefix ? 'editDeceasedModal' : 'addDeceasedModal');
}
function getRegistrationType(prefix) {
    const modal = getRegistryModal(prefix || '');
    const checked = modal && modal.querySelector('input[name="registration_type"]:checked');
    return checked ? checked.value : 'full_service';
}
// Moves the shared deceased fields into the Chapel Only layout and back, keeping their ids.
function moveSharedRegistryFields(prefix, chapelOnly) {
    const modal = getRegistryModal(prefix);
    modal.querySelectorAll('[data-co-slot]').forEach(slot => {
        const name = slot.dataset.coSlot;
        const input = document.getElementById(prefix + name);
        const field = input && input.closest('.dr-field');
        if (!field) return;
        if (chapelOnly && field.parentNode !== slot) {
            const home = document.createElement('span');
            home.hidden = true;
            home.dataset.coHome = name;
            field.before(home);
            slot.appendChild(field);
        } else if (!chapelOnly) {
            const home = modal.querySelector(`[data-co-home="${name}"]`);
            if (home) home.replaceWith(field);
        }
    });
}
function applyRegistrationType(prefix, clearOtherMode) {
    prefix = prefix || '';
    const modal = getRegistryModal(prefix);
    if (!modal) return;
    const form = modal.querySelector('form');
    const chapelOnly = getRegistrationType(prefix) === 'chapel_only';
    modal.classList.toggle('is-chapel-only', chapelOnly);
    moveSharedRegistryFields(prefix, chapelOnly);
    modal.querySelectorAll('[data-registration-mode]').forEach(section => {
        const active = section.dataset.registrationMode === (chapelOnly ? 'chapel_only' : 'full_service');
        section.querySelectorAll('input, select, textarea, button').forEach(el => { el.disabled = !active; });
    });
    Object.entries(chapelOnlyRequiredOverrides).forEach(([name, chapelRequired]) => {
        const field = document.getElementById(prefix + name);
        if (field) field.required = chapelOnly ? chapelRequired : !chapelRequired;
    });

    if (clearOtherMode && chapelOnly) {
        // Package, equipment and requirements are not saved for Chapel Only.
        setValue(prefix + 'service_package_id', '');
        setValue(prefix + 'arrangement_type', '');
        modal.querySelectorAll('input[name="requirements_checklist[]"]').forEach(cb => { cb.checked = false; });
        if (form && typeof window.renderDeceasedPackageEquipment === 'function') window.renderDeceasedPackageEquipment(form);
    } else if (clearOtherMode && form && typeof window.clearDeceasedManualEquipment === 'function') {
        window.clearDeceasedManualEquipment(form);
    }

    if (chapelOnly) {
        checkChapelOnlyAvailability(prefix);
    } else {
        toggleRegistryArrangement(prefix);
        toggleServiceScope(prefix);
        if (form && clearOtherMode && typeof window.renderDeceasedPackageEquipment === 'function') window.renderDeceasedPackageEquipment(form);
    }
    if (form && typeof window.renderDeceasedManualEquipment === 'function') window.renderDeceasedManualEquipment(form);
}

/* ── Chapel Only: live room status for the wake dates (api/available_chapels.php?statuses=1) ──────
   One request labels every room in the dropdown and drives the result box under it. The server
   re-checks on save (Chapel::getConflict / syncRegistryChapelBooking), so this is guidance only. */
let chapelAvailabilityRequest = 0;
const coChapelBlocked = {}; // prefix → true while the chosen room conflicts (Save stays disabled, like updateChapelGate)
const coStatusCache = {};   // prefix → { key, result } for the last wake range checked
const coTimers = {};

function coShortDate(value, withTime) {
    const date = new Date(value);
    return withTime ? formatChapelDateTime(date).replace(/, \d{4}/, ',') : formatChapelDateTime(date).replace(/, \d{4}.*$/, '');
}
function coPeso(amount) {
    return '₱' + Number(amount || 0).toLocaleString('en-PH', { maximumFractionDigits: 2 });
}
/** 24-hour blocks covered by the wake (ChapelTime: every started 24 h counts). */
function coBlocks(start, end) {
    return Math.max(1, Math.ceil((new Date(end) - new Date(start)) / 86400000));
}
function coExcludeParams(prefix, params) {
    const form = document.getElementById(prefix ? 'editDeceasedForm' : 'addDeceasedForm');
    const reservationId = form?.querySelector('[name="reservation_id"]')?.value;
    if (reservationId) params.set('exclude_reservation_id', reservationId);
    const recordId = prefix ? (form?.dataset.editRecordId || document.getElementById('edit_id')?.value || '') : '';
    if (recordId) params.set('exclude_registry_id', recordId);
    return params;
}

async function fetchChapelOnlyStatuses(prefix, start, end) {
    const params = coExcludeParams(prefix, new URLSearchParams({ start, end, statuses: '1' }));
    const key = params.toString();
    // Reused only briefly (switching rooms on the same dates); other staff may book in the meantime.
    if (coStatusCache[prefix]?.key === key && Date.now() - coStatusCache[prefix].at < 30000) return coStatusCache[prefix].result;
    const response = await fetch('../api/available_chapels.php?' + params, { cache: 'no-store', credentials: 'same-origin' });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.success) throw new Error(result.message || 'Unable to check chapel availability.');
    coStatusCache[prefix] = { key, result, at: Date.now() };
    return result;
}

/** "Room A — Available · 20 seats" / "Room B — Booked until Nov 7"; inactive rooms hidden (except the record's own). */
function labelChapelOnlyRooms(prefix, result) {
    const chapel = document.getElementById(prefix + 'co_chapel_id');
    const helper = document.getElementById(prefix + 'coChapelHelper');
    if (!chapel) return;
    const statuses = result ? new Map(result.room_statuses.map(room => [String(room.id), room])) : null;
    const savedId = chapel.dataset.savedId || '';
    if (helper) helper.hidden = !statuses;
    const placeholder = chapel.querySelector('option[value=""]');
    if (placeholder) placeholder.textContent = statuses ? 'Select chapel' : 'Set wake dates to see which chapels are free';
    Array.from(chapel.options).forEach(option => {
        if (!option.value) return;
        const name = option.dataset.name || option.textContent.trim();
        option.dataset.name = name;
        const own = option.value === savedId;
        if (!statuses) {
            option.textContent = name;
            option.hidden = option.disabled = option.dataset.bookable === '0' && !own;
            return;
        }
        const room = statuses.get(option.value);
        if (!room) {
            option.hidden = option.disabled = !own;
            option.textContent = own ? `${name} — Inactive` : name;
            return;
        }
        option.hidden = false;
        if (room.available) {
            option.disabled = false;
            option.textContent = `${name} — Available${room.capacity > 0 ? ` · ${room.capacity} seats` : ''}`;
        } else if (room.next_free_start) {
            option.disabled = false; // still selectable: the result box offers the next free date
            option.textContent = `${name} — Booked until ${coShortDate(room.booked_until)}`;
        } else {
            option.disabled = option.value !== chapel.value;
            option.textContent = `${name} — Booked`;
        }
    });
}

/** Result box under the dropdown: { kind: ok|conflict|info|error, text, nodes[] } or null to hide. */
function showChapelOnlyResult(prefix, view) {
    const box = document.getElementById(prefix + 'chapelAvailability');
    if (!box) return;
    box.replaceChildren();
    box.hidden = !view;
    if (!view) return;
    box.className = 'dr-availability dr-co-result is-' + view.kind;
    const line = document.createElement('p');
    line.textContent = view.text;
    box.append(line, ...(view.nodes || []));
}

function renderChapelOnlyResult(prefix, result, heldHere, requestId) {
    const chapel = document.getElementById(prefix + 'co_chapel_id');
    const start = document.getElementById(prefix + 'wake_start');
    const end = document.getElementById(prefix + 'wake_end');
    const box = document.getElementById(prefix + 'chapelAvailability');
    const free = result.room_statuses.filter(room => room.available);
    const option = chapel.selectedOptions[0];
    const name = option?.dataset.name || 'This chapel';
    const done = () => updateChapelGate(prefix);

    if (!chapel.value) {
        coChapelBlocked[prefix] = false;
        showChapelOnlyResult(prefix, free.length
            ? { kind: 'info', text: `${free.length} of ${result.room_statuses.length} chapels are free for these dates.` }
            : { kind: 'conflict', text: 'No chapel is free for these dates. Use “View calendar” to find a free range.' });
        return done();
    }
    if (heldHere) {
        coChapelBlocked[prefix] = false;
        showChapelOnlyResult(prefix, { kind: 'ok', text: 'The family will wait in a holding room for this chapel.' });
        return done();
    }

    const room = result.room_statuses.find(r => String(r.id) === chapel.value);
    if (room && room.available) {
        const blocks = coBlocks(start.value, end.value);
        const rate = Number(option?.dataset.regularRate || 0);
        coChapelBlocked[prefix] = false;
        chapel.setCustomValidity('');
        showChapelOnlyResult(prefix, {
            kind: 'ok',
            text: `✓ ${name} is available ${coShortDate(start.value, true)} → ${coShortDate(end.value, true)} · ${blocks} × 24h${rate > 0 ? ` · Estimated ${coPeso(blocks * rate)}` : ''}`,
        });
        return done();
    }

    const message = !room ? `${name} is inactive and can’t be booked.`
        : room.booked_until ? `${name} is booked until ${coShortDate(room.booked_until)}.` : `${name} is booked for these dates.`;
    coChapelBlocked[prefix] = true;
    chapel.setCustomValidity(message);
    const nodes = [];
    if (room && room.next_free_start) {
        // Same pattern as setChapelStatus's "use this date": move both dates, keep the duration.
        const duration = new Date(end.value) - new Date(start.value);
        const nextStart = room.next_free_start;
        const nextEnd = toLocalInput(new Date(new Date(nextStart).getTime() + duration));
        const use = document.createElement('button');
        use.type = 'button';
        use.className = 'dr-co-next';
        use.textContent = `Use next free date: ${coShortDate(nextStart)} – ${coShortDate(nextEnd)}`;
        use.addEventListener('click', () => {
            start.value = nextStart;
            end.value = nextEnd;
            checkChapelOnlyAvailability(prefix);
        });
        nodes.push(use);
    }
    if (free.length) {
        const chips = document.createElement('div');
        chips.className = 'dr-co-chips';
        const label = document.createElement('span');
        label.textContent = 'Free on these dates:';
        chips.appendChild(label);
        free.forEach(other => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'dr-co-chip';
            chip.textContent = other.name;
            chip.addEventListener('click', () => {
                chapel.value = String(other.id);
                checkChapelOnlyAvailability(prefix);
            });
            chips.appendChild(chip);
        });
        nodes.push(chips);
    }
    showChapelOnlyResult(prefix, { kind: 'conflict', text: message, nodes });
    done();
    // Booked (not inactive): the family may wait in holding for it (the save then waits instead of booking).
    if (room) {
        showHoldOptions(prefix, box, chapel,
            new URLSearchParams({ start: start.value, end: end.value, preferred_chapel_id: chapel.value }),
            () => {
                chapelHold[prefix].wake = `${start.value}|${end.value}`;
                coChapelBlocked[prefix] = false;
                chapel.setCustomValidity('');
                showChapelOnlyResult(prefix, { kind: 'ok', text: 'The family will wait in a holding room for this chapel.' });
                updateChapelGate(prefix);
            },
            () => requestId === chapelAvailabilityRequest);
    }
}

/* ── Chapel Only equipment: automatic set (window.__chapelOnlyEquipmentPackages) ─────────────────
   Picks the default package (or the only offered one) once a chapel is chosen and shows it as a card.
   The choice posts through the hidden equipment_package_id: id | "none" (opted out) | "" (server default). */
const coEquipState = {}; // prefix → { packageId, optedOut, previous, listOpen, kept: [] | null, auto }

function coEquipPackages() { return Object.values(window.__chapelOnlyEquipmentPackages || {}); }
function coEquipDefaultId() {
    const packages = coEquipPackages();
    const marked = packages.find(p => p.is_default);
    return marked ? String(marked.id) : (packages.length === 1 ? String(packages[0].id) : '');
}
function coEquipEsc(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);
}
function coEquipFor(prefix) {
    return coEquipState[prefix] || (coEquipState[prefix] = { packageId: '', optedOut: false, previous: '', listOpen: false, kept: null, auto: true });
}

/** Edit: keep the record's saved choice (assigned items, opt-out or package); Add: automatic. */
function initChapelOnlyEquipment(prefix, row) {
    const state = coEquipState[prefix] = { packageId: '', optedOut: false, previous: '', listOpen: false, kept: null, auto: !row };
    if (row) {
        const items = Array.isArray(row.service_equipment) ? row.service_equipment : [];
        if (row.registration_type === 'chapel_only' && items.length) state.kept = items;
        state.optedOut = Number(row.equipment_opt_out) === 1 && !items.length;
        state.packageId = row.equipment_package_id ? String(row.equipment_package_id) : '';
    }
    renderChapelOnlyEquipment(prefix);
}

function renderChapelOnlyEquipment(prefix) {
    prefix = prefix || '';
    const select = document.getElementById(prefix + 'equipment_package_id');
    if (!select) return;
    const state = coEquipFor(prefix);
    const chapel = document.getElementById(prefix + 'co_chapel_id');
    const packages = coEquipPackages();
    if (state.auto && !state.kept && !state.optedOut && !state.packageId && chapel?.value) state.packageId = coEquipDefaultId();
    select.value = state.kept ? '' : (state.optedOut ? 'none' : state.packageId);
    const box = document.getElementById(prefix + 'coEquipBox');
    if (!box) return;

    const roomName = chapel?.value ? (chapel.selectedOptions[0]?.dataset.name || 'the chapel') : 'the chapel';
    const wakeStart = document.getElementById(prefix + 'wake_start')?.value;
    const wakeEnd = document.getElementById(prefix + 'wake_end')?.value;
    const day = value => value ? formatChapelDateTime(new Date(value)).replace(/, \d{4}.*$/, '') : '…';
    const flow = `<p class="dr-co-eq-flow">On save: reserved now → delivered to ${coEquipEsc(roomName)} ${coEquipEsc(day(wakeStart))} → pick-up ${coEquipEsc(day(wakeEnd))} (Equipment Movements)</p>`;
    const act = (name, label, cls, extra) => `<button type="button" class="${cls}" data-co-eq-act="${name}" data-prefix="${prefix}"${extra || ''}>${label}</button>`;

    if (state.kept) {
        const names = new Map((window.__deceasedEquipmentInventory || []).map(i => [String(i.id), i.item_name]));
        box.innerHTML = `<div class="dr-co-eq-card">
                <div class="dr-co-eq-head"><strong>Equipment already assigned</strong></div>
                <ul class="dr-co-eq-items">${state.kept.map(i => `<li><span class="dr-co-eq-check" aria-hidden="true">✓</span><span>${coEquipEsc(names.get(String(i.inventory_id)) || 'Item #' + i.inventory_id)} × ${Number(i.quantity)}</span></li>`).join('')}</ul>
            </div>
            <p class="dr-co-eq-meta">Kept as is. Change it from Equipment Movements, not here.</p>${flow}`;
        return;
    }
    if (state.optedOut) {
        box.innerHTML = `<p class="dr-co-eq-optout">No equipment will be tracked for this record. ${act('undo', 'Undo', 'dr-co-eq-link')}</p>`;
        return;
    }

    const pkg = packages.find(p => String(p.id) === state.packageId);
    const list = `<ul class="dr-co-eq-list" ${state.listOpen || !pkg ? '' : 'hidden'}>${packages.map(p =>
        `<li>${act('pick', `${coEquipEsc(p.name)}${p.is_default ? ' <span>(default)</span>' : ''}`, 'dr-co-eq-option' + (String(p.id) === state.packageId ? ' is-current' : ''), ` data-package="${p.id}"`)}</li>`).join('')}</ul>`;
    if (!pkg) {
        box.innerHTML = chapel?.value
            ? `<p class="dr-co-eq-meta">Choose the equipment set for this chapel booking:</p>${list}
               <div class="dr-co-eq-foot"><span></span>${act('optout', 'Don’t include equipment', 'dr-co-eq-link is-danger')}</div>`
            : '<p class="dr-note-muted dr-co-eq-hint">Select a chapel and its equipment set is added automatically.</p>';
        return;
    }
    const short = pkg.items.filter(i => i.stock < i.package_quantity).length;
    box.innerHTML = `<div class="dr-co-eq-card">
            <div class="dr-co-eq-head">
                <span><strong>${coEquipEsc(pkg.name)}</strong> <span class="dr-co-eq-code">${coEquipEsc(pkg.code || '')}</span></span>
                ${packages.length > 1 ? act('change', state.listOpen ? 'Close' : 'Change', 'dr-co-eq-link', ` aria-expanded="${state.listOpen}"`) : ''}
            </div>
            ${list}
            <ul class="dr-co-eq-items">${pkg.items.length ? pkg.items.map(i => {
                const ok = i.stock >= i.package_quantity;
                return `<li><span class="dr-co-eq-check" aria-hidden="true">✓</span><span>${coEquipEsc(i.item_name)} × ${i.package_quantity}</span>
                    <span class="dr-co-eq-stock ${ok ? 'is-ok' : 'is-short'}">${ok ? `${i.stock} available` : `short by ${i.package_quantity - i.stock}`}</span></li>`;
            }).join('') : '<li class="dr-co-eq-empty">This set has no equipment items yet.</li>'}</ul>
        </div>
        <div class="dr-co-eq-foot">
            <span class="dr-co-eq-meta">${pkg.items.length} item${pkg.items.length === 1 ? '' : 's'}${short ? ` · ${short} short (record still saves)` : ''}</span>
            ${act('optout', 'Don’t include equipment', 'dr-co-eq-link is-danger')}
        </div>${flow}`;
}

document.addEventListener('click', event => {
    const button = event.target.closest('[data-co-eq-act]');
    if (!button) return;
    const prefix = button.dataset.prefix || '';
    const state = coEquipFor(prefix);
    const action = button.dataset.coEqAct;
    if (action === 'change') state.listOpen = !state.listOpen;
    else if (action === 'pick') { state.packageId = button.dataset.package; state.listOpen = false; }
    else if (action === 'optout') { state.previous = state.packageId; state.optedOut = true; state.listOpen = false; }
    else if (action === 'undo') { state.optedOut = false; state.packageId = state.previous || coEquipDefaultId(); }
    renderChapelOnlyEquipment(prefix);
});

function checkChapelOnlyAvailability(prefix) {
    prefix = prefix || '';
    renderChapelOnlyEquipment(prefix); // equipment card + delivery line follow the room and wake dates
    const chapel = document.getElementById(prefix + 'co_chapel_id');
    const start = document.getElementById(prefix + 'wake_start');
    const end = document.getElementById(prefix + 'wake_end');
    const status = document.getElementById(prefix + 'chapelAvailability');
    if (!chapel || !start || !end || !status) return;

    end.min = start.value || '';
    end.setCustomValidity(start.value && end.value && end.value <= start.value ? 'Wake End must be after Wake Start.' : '');
    chapel.setCustomValidity('');
    const requestId = ++chapelAvailabilityRequest;
    // A held chapel stays selected while the family waits; any other change re-checks from scratch.
    const heldHere = chapelHold[prefix] && String(chapelHold[prefix].chapelId) === chapel.value && chapelHold[prefix].wake === `${start.value}|${end.value}`;
    if (!heldHere && getRegistrationType(prefix) === 'chapel_only') clearHold(prefix, status);
    clearTimeout(coTimers[prefix]);

    const validRange = start.value && end.value && end.value > start.value;
    if (getRegistrationType(prefix) !== 'chapel_only' || !validRange) {
        coChapelBlocked[prefix] = false;
        labelChapelOnlyRooms(prefix, null);
        showChapelOnlyResult(prefix, null);
        updateChapelGate(prefix);
        return;
    }
    // Until the check answers, a chosen room isn't confirmed yet.
    coChapelBlocked[prefix] = Boolean(chapel.value) && !heldHere;
    updateChapelGate(prefix);
    if (!coStatusCache[prefix]) showChapelOnlyResult(prefix, { kind: 'info', text: 'Checking chapel availability…' });
    coTimers[prefix] = setTimeout(async () => {
        try {
            const result = await fetchChapelOnlyStatuses(prefix, start.value, end.value);
            if (requestId !== chapelAvailabilityRequest) return;
            labelChapelOnlyRooms(prefix, result);
            renderChapelOnlyResult(prefix, result, heldHere, requestId);
        } catch (error) {
            if (requestId !== chapelAvailabilityRequest) return;
            // The server re-checks on save, so a failed check doesn't lock the form.
            coChapelBlocked[prefix] = false;
            showChapelOnlyResult(prefix, { kind: 'error', text: error.message || 'Unable to check chapel availability.' });
            updateChapelGate(prefix);
        }
    }, 250);
}

/* ============================================================
   Service Options + Chapel pricing
   ============================================================ */
document.addEventListener('change', function (e) {
    if (e.target && e.target.name === 'service_scope') {
        const modal = e.target.closest('.modal');
        const prefix = modal && modal.id === 'editDeceasedModal' ? 'edit_' : '';
        toggleServiceScope(prefix);
    }
    if (e.target && e.target.name === 'registration_type') {
        const modal = e.target.closest('.modal');
        applyRegistrationType(modal && modal.id === 'editDeceasedModal' ? 'edit_' : '', true);
    }
});

function updateChapelPricing(prefix) {
    prefix = prefix || '';

    const packageSelect = document.getElementById(prefix + 'service_package_id');
    const chapelSelect  = document.getElementById(prefix + 'chapel_id');
    const daysInput     = document.getElementById(prefix + 'chapel_days');
    const summaryBox    = document.getElementById(prefix + 'chapelSummary');
    const allowanceEl   = document.getElementById(prefix + 'chapelAllowance');
    const discountedEl  = document.getElementById(prefix + 'chapelDiscountedSubtotal');
    const excessEl      = document.getElementById(prefix + 'chapelExcessSubtotal');
    const totalEl       = document.getElementById(prefix + 'chapelTotal');

    if (!chapelSelect || !daysInput) return;
    const breakdown = calculateChapelPriceBreakdown(prefix);
    const fmt = value => '₱' + value.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (allowanceEl) {
        allowanceEl.textContent = `Package discounted allowance: ${breakdown.discountedDays} of ${breakdown.allowance} eligible day(s) · ${breakdown.days} booked`;
    }
    if (discountedEl) {
        discountedEl.textContent = `Discounted subtotal: ${breakdown.discountedDays} × ${fmt(breakdown.discountedRate)} = ${fmt(breakdown.discountedSubtotal)}`;
    }
    if (excessEl) {
        const excessLabel = breakdown.rateType === 'senior' ? 'Senior Citizen excess' : 'Regular excess';
        excessEl.textContent = `${excessLabel}: ${breakdown.excessDays} × ${fmt(breakdown.excessRate)} = ${fmt(breakdown.excessSubtotal)}`;
    }
    if (totalEl) totalEl.textContent = breakdown.included ? 'Included in package' : fmt(breakdown.total);

    if (summaryBox) {
        summaryBox.style.display = (chapelSelect.value && breakdown.days > 0) ? 'block' : 'none';
    }
}

function calculateChapelPriceBreakdown(prefix) {
    const packageSelect = document.getElementById(prefix + 'service_package_id');
    const chapelSelect = document.getElementById(prefix + 'chapel_id');
    const daysInput = document.getElementById(prefix + 'chapel_days');
    const rateType = document.getElementById(prefix + 'room_rate_type')?.value || 'standard';
    const room = chapelSelect?.options[chapelSelect.selectedIndex];
    const packageOption = packageSelect?.options[packageSelect.selectedIndex];
    const days = Math.max(1, parseInt(daysInput?.value || '1', 10) || 1);
    const regularRate = Math.max(0, Number(room?.dataset.regularRate || 0));
    const discountedRate = Math.max(0, Number(room?.dataset.discountedRate || regularRate));
    const seniorRate = Math.max(0, Number(room?.dataset.seniorRate || regularRate));
    const discountEnabled = room?.dataset.discountEnabled !== '0';
    const roomAllowance = discountEnabled ? Math.max(0, parseInt(room?.dataset.discountDuration || '4', 10) || 4) : 0;

    let packageRules = {};
    try {
        packageRules = JSON.parse(packageOption?.dataset.chapelRules || '{}');
    } catch (error) {
        console.error('Invalid package chapel pricing configuration.', error);
    }
    const packageRule = packageRules[String(chapelSelect?.value || '')] || null;
    const benefitType = packageRule?.benefit_type || '';
    const allowance = packageRule
        ? (benefitType === 'regular' ? 0 : Math.max(0, Number(packageRule.benefit_days || 0)))
        : roomAllowance;
    const discountedDays = packageRule
        ? (benefitType === 'discounted' ? Math.min(days, allowance) : 0)
        : Math.min(days, allowance);
    const freeDays = packageRule?.benefit_type === 'free' ? Math.min(days, allowance) : 0;
    const seniorBenefitDays = packageRule?.benefit_type === 'senior' ? Math.min(days, allowance) : 0;
    const excessDays = Math.max(0, days - discountedDays - freeDays - seniorBenefitDays);
    const benefitSubtotal = discountedDays * discountedRate + seniorBenefitDays * seniorRate;
    const excessRate = rateType === 'senior' ? seniorRate : regularRate;
    const excessSubtotal = excessDays * excessRate;
    const included = packageRule?.charge_mode === 'included';
    const total = included ? 0 : benefitSubtotal + excessSubtotal;
    return {
        days, allowance: packageRule ? allowance : roomAllowance,
        discountedDays, discountedRate, discountedSubtotal: discountedDays * discountedRate,
        freeDays, seniorBenefitDays, excessDays, excessRate, excessSubtotal,
        rateType, included, total,
    };
}

function updateContractPrice(prefix) {
    prefix = prefix || '';
    const packageSelect = document.getElementById(prefix + 'service_package_id');
    const scope = document.querySelector(`#${prefix ? 'editDeceasedModal' : 'addDeceasedModal'} input[name="service_scope"]:checked`)?.value || 'travel';
    const packageOption = packageSelect && packageSelect.options[packageSelect.selectedIndex];
    const packagePrice = Math.max(0, Number(packageOption?.dataset.price || 0));
    const casketInput = document.getElementById(prefix + 'casket_type');
    if (casketInput) casketInput.value = packageOption?.dataset.casketType || '';
    const roomTotal = scope === 'chapel' ? calculateChapelPriceBreakdown(prefix).total : 0;
    const customItemsContainer = document.getElementById(prefix + 'customItemsContainer');
    let customItemsTotal = 0;
    if (customItemsContainer) {
        customItemsContainer.querySelectorAll('.dr-custom-item-row').forEach(row => {
            const quantity = Math.max(0, Number(row.querySelector('[name="custom_item_qty[]"]')?.value || 0));
            const price = Math.max(0, Number(row.querySelector('[name="custom_item_price[]"]')?.value || 0));
            customItemsTotal += quantity * price;
        });
    }

    const total = packagePrice + roomTotal + customItemsTotal;
    ['atneed', 'lgu', 'preneed'].forEach(arrangement => {
        const field = document.getElementById(prefix + 'contract_price_' + arrangement);
        if (field) field.value = formatMoney(total);
    });
}

document.addEventListener('input', function (event) {
    if (!event.target) return;
    const modal = event.target.closest('.modal');
    const prefix = modal && modal.id === 'editDeceasedModal' ? 'edit_' : '';
    if (event.target.name === 'date_of_birth' || event.target.name === 'date_of_death') {
        updateRegistryAge(prefix);
    }
    if (['custom_item_qty[]', 'custom_item_price[]'].includes(event.target.name)) {
        updateContractPrice(prefix);
    }
});

/* ============================================================
   Requirements checklist restore
   ============================================================ */
function restoreRegistryChecklist(prefix, raw) {
    let values = [];
    try { values = raw ? JSON.parse(raw) : []; } catch (e) { values = []; }
    const modalId = prefix === 'edit_' ? 'editDeceasedModal' : 'addDeceasedModal';
    const arrangement = document.getElementById(prefix + 'arrangement_type');
    renderRegistryChecklist(prefix, arrangement ? arrangement.value : '', Array.isArray(values) ? values : []);
    document.querySelectorAll('#' + modalId + ' input[name="requirements_checklist[]"]').forEach(cb => {
        cb.checked = Array.isArray(values) && values.includes(cb.value);
    });
}

/* ============================================================
   Add / Edit modal helpers
   ============================================================ */
function resetAddForm() {
    const modal = document.getElementById('addDeceasedModal');
    if (!modal) return;
    modal.querySelectorAll('input[type=text], input[type=date], input[type=time], input[type=datetime-local], input[type=number], input[type=email], input[type=tel], textarea').forEach(el => { el.value = ''; });
    const coArrangement = document.getElementById('co_arrangement_type');
    if (coArrangement) coArrangement.value = 'Chapel Only';
    const fullServiceType = modal.querySelector('input[name="registration_type"][value="full_service"]');
    if (fullServiceType) fullServiceType.checked = true;
    modal.querySelectorAll('select').forEach(el => { el.value = ''; });
    modal.querySelectorAll('input[type=checkbox]').forEach(cb => { cb.checked = false; });
    const customItemsContainer = document.getElementById('customItemsContainer');
    if (customItemsContainer) customItemsContainer.replaceChildren();
    const addForm = document.getElementById('addDeceasedForm');
    if (addForm) {
        delete addForm.dataset.editRecordId;
        if (typeof window.renderDeceasedPackageEquipment === 'function') {
            window.renderDeceasedPackageEquipment(addForm);
        }
        if (typeof window.clearDeceasedManualEquipment === 'function') {
            window.clearDeceasedManualEquipment(addForm);
        }
    }
    const defaultScope = modal.querySelector('input[name="service_scope"][value="travel"]');
    if (defaultScope) defaultScope.checked = true;
    const daysInput = document.getElementById('chapel_days');
    if (daysInput) daysInput.value = 1;

    setReservationSearchValue('', '');
    delete coEquipState['']; // new record: equipment is automatic again
    applyRegistrationType('', false);
}
function setValue(id, value) {
    const el = document.getElementById(id);
    if (el) el.value = value == null ? '' : value;
}
function setRegistrySelectValue(id, value) {
    const select = document.getElementById(id);
    if (!select) return;
    const selectedValue = value == null ? '' : String(value);
    if (selectedValue && !Array.from(select.options).some(option => option.value === selectedValue)) {
        select.add(new Option('Existing: ' + selectedValue, selectedValue));
    }
    select.value = selectedValue;
}
function updateRegistryAge(prefix) {
    const birthInput = document.getElementById(prefix + 'date_of_birth');
    const deathInput = document.getElementById(prefix + 'date_of_death');
    const ageInput = document.getElementById(prefix + 'age');
    if (!birthInput || !deathInput || !ageInput) return;

    const birth = birthInput.value;
    const death = deathInput.value;
    const validDate = value => {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
        const parsed = new Date(value + 'T00:00:00Z');
        return !Number.isNaN(parsed.getTime()) && parsed.toISOString().slice(0, 10) === value;
    };
    if (!validDate(birth) || !validDate(death) || birth > death) {
        ageInput.value = '';
        return;
    }

    const [birthYear, birthMonth, birthDay] = birth.split('-').map(Number);
    const [deathYear, deathMonth, deathDay] = death.split('-').map(Number);
    let age = deathYear - birthYear;
    if (deathMonth < birthMonth || (deathMonth === birthMonth && deathDay < birthDay)) age--;
    ageInput.value = String(age);
}
function addDeceasedCustomItemRow(prefix, prefill) {
    prefix = prefix || '';
    prefill = prefill || {};
    const container = document.getElementById(prefix + 'customItemsContainer');
    if (!container) return;

    const row = document.createElement('div');
    row.className = 'dr-custom-item-row';
    const fields = [
        ['text', 'custom_item_name[]', 'Item name', prefill.item_name || ''],
        ['text', 'custom_item_desc[]', 'Description', prefill.description || ''],
        ['number', 'custom_item_qty[]', 'Qty', prefill.quantity || 1],
        ['text', 'custom_item_unit[]', 'Unit', prefill.unit || 'pcs'],
        ['number', 'custom_item_price[]', 'Price', prefill.price ?? '']
    ];
    fields.forEach(([type, name, placeholder, value]) => {
        const input = document.createElement('input');
        input.type = type;
        input.name = name;
        input.className = 'dr-input';
        input.placeholder = placeholder;
        input.value = value;
        if (name === 'custom_item_qty[]') {
            input.min = '1';
            input.step = '1';
        } else if (name === 'custom_item_price[]') {
            input.min = '0';
            input.step = '0.01';
        }
        row.appendChild(input);
    });
    const removeButton = document.createElement('button');
    removeButton.type = 'button';
    removeButton.className = 'dr-action-btn delete';
    removeButton.textContent = '×';
    removeButton.setAttribute('aria-label', 'Remove custom item');
    removeButton.addEventListener('click', () => {
        row.remove();
        updateContractPrice(prefix);
    });
    row.appendChild(removeButton);
    container.appendChild(row);
    updateContractPrice(prefix);
}

/* ============================================================
   Registry result notification
   ============================================================ */
function showRegistryResultModal(message, type) {
    closeModal('addDeceasedModal');
    closeModal('editDeceasedModal');
    showToast(message || 'Unable to update the deceased record.', type === 'success' ? 'success' : 'error');
}

/* ============================================================
   Table pagination
   ============================================================ */
let deceasedPage = 1;
const deceasedPageSize = 5;
function renderDeceasedPage(resetPage = false) {
    const allRows = Array.from(document.querySelectorAll('.dr-table tbody tr'));
    // Rows hidden by the All / Full Package / Chapel Only segment are left out of paging.
    const rows = allRows.filter(row => !row.hasAttribute('data-filtered-out'));
    const totalPages = Math.max(1, Math.ceil(rows.length / deceasedPageSize));
    if (resetPage) deceasedPage = 1;
    deceasedPage = Math.min(deceasedPage, totalPages);
    const firstRow = (deceasedPage - 1) * deceasedPageSize;
    const visibleRows = new Set(rows.slice(firstRow, firstRow + deceasedPageSize));
    allRows.forEach(row => { row.style.display = visibleRows.has(row) ? '' : 'none'; });
    const filterEmpty = document.getElementById('drFilterEmpty');
    if (filterEmpty) filterEmpty.hidden = rows.length > 0 || allRows.length === 0;
    const pagination = document.getElementById('deceasedPagination');
    if (!pagination) return;
    pagination.innerHTML = `
        <span class="ui-page-info">${rows.length ? firstRow + 1 : 0}–${Math.min(firstRow + deceasedPageSize, rows.length)} of ${rows.length}</span>
        <div class="ui-page-controls">
            <button type="button" class="ui-icon-btn ui-icon-btn-sm" aria-label="Previous page" ${deceasedPage <= 1 ? 'disabled' : ''} onclick="changeDeceasedPage(-1)">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5l-5 5 5 5"/></svg>
            </button>
            <span class="ui-page-number">Page ${deceasedPage} of ${totalPages}</span>
            <button type="button" class="ui-icon-btn ui-icon-btn-sm" aria-label="Next page" ${deceasedPage >= totalPages ? 'disabled' : ''} onclick="changeDeceasedPage(1)">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 5l5 5-5 5"/></svg>
            </button>
        </div>`;
}
function changeDeceasedPage(direction) { deceasedPage += direction; renderDeceasedPage(); }

/* ============================================================
   Filters + delete
   ============================================================ */
function applyFilters() {
    const q = document.getElementById('searchInput').value || '';
    const reservationId = document.getElementById('reservationFilter').value || '0';
    const params = new URLSearchParams({ search: q, reservation_id: reservationId });
    // "link" is read only by the page script to restore the segment after reload.
    const link = getLinkFilter();
    if (link !== 'all') params.set('link', link);
    window.location.href = '?' + params.toString();
}
function getLinkFilter() {
    const active = document.querySelector('#drLinkFilter [aria-checked="true"]');
    return active ? active.dataset.linkFilter : 'all';
}
function setLinkFilter(value) {
    document.querySelectorAll('#drLinkFilter [data-link-filter]').forEach(segment => {
        const selected = segment.dataset.linkFilter === value;
        segment.setAttribute('aria-checked', selected ? 'true' : 'false');
        segment.tabIndex = selected ? 0 : -1;
    });
    applyRowFilters();
}
function getStatusFilter() {
    const active = document.querySelector('#drStatusFilter [aria-pressed="true"]');
    return active ? active.dataset.statusFilter : '';
}
function setStatusFilter(value) {
    document.querySelectorAll('#drStatusFilter [data-status-filter]').forEach(chip => {
        chip.setAttribute('aria-pressed', chip.dataset.statusFilter === value ? 'true' : 'false');
    });
    applyRowFilters();
}
// Combines the registration-type segment with the progress/payment chip.
function applyRowFilters() {
    const link = getLinkFilter();
    const status = getStatusFilter();
    document.querySelectorAll('.dr-table tbody tr').forEach(row => {
        const pay = row.dataset.paymentStatus;
        const statusMatch = !status
            || (status === 'needs_action' && row.dataset.needsAction === '1')
            || (status === 'with_balance' && (pay === 'partial' || pay === 'unpaid'))
            || (status === 'fully_paid' && pay === 'paid')
            || (status === 'equipment_out' && row.dataset.equipmentOut === '1');
        row.toggleAttribute('data-filtered-out', (link !== 'all' && row.dataset.registrationType !== link) || !statusMatch);
    });
    renderDeceasedPage(true);
}

/* ============================================================
   Progress overview drawer
   ============================================================ */
function drEscape(value) {
    const div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
}
function drPeso(n) {
    return '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
let drOverviewTrigger = null;
let drOverviewId = null;
function openOverviewDrawer(id, trigger) {
    drOverviewTrigger = trigger || null;
    drOverviewId = Number(id);
    const body = document.getElementById('drOverviewBody');
    document.getElementById('drOverviewTitle').textContent = 'Overview';
    document.getElementById('drOverviewMeta').textContent = '';
    body.innerHTML = '<p class="ui-empty">Loading…</p>';
    openModal('drOverviewModal');
    document.getElementById('drOverviewClose').focus();

    fetch('../api/deceased_overview.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' })
        .then(r => r.json())
        .then(data => {
            if (!data.success) throw new Error(data.message || 'Unable to load overview');
            renderOverview(data);
        })
        .catch(err => { body.innerHTML = '<p class="ui-empty">' + drEscape(err.message) + '</p>'; });
}
function renderOverview(data) {
    const rec = data.record, prog = data.progress, pay = prog.payment;
    document.getElementById('drOverviewTitle').textContent = rec.full_name || 'Unnamed record';
    document.getElementById('drOverviewMeta').textContent = [
        rec.registration_type === 'chapel_only' ? 'Chapel Only' : 'Full Package',
        rec.reservation_id ? 'Reservation #' + rec.reservation_id : 'No reservation',
        prog.done_count + ' of ' + prog.total + ' steps done',
    ].join(' · ');

    const canManage = <?php echo $canManageRegistry ? 'true' : 'false'; ?>;
    const steps = prog.steps.map(step => {
        let action = '';
        if (!step.done && step.action_url && (canManage || !step.action_url.startsWith('#edit:'))) {
            action = `<div class="dr-step-action"><button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" data-overview-action="${drEscape(step.action_url)}">${drEscape(step.action_label)}</button></div>`;
        }
        return `<li class="dr-step${step.done ? ' is-done' : ''}">
            <span class="dr-step-icon" aria-hidden="true">${step.done ? '✓' : '○'}</span>
            <div><div class="dr-step-label">${drEscape(step.label)}<span class="ui-visually-hidden">${step.done ? ' (done)' : ' (not done)'}</span></div>
            <div class="dr-step-detail${step.overdue ? ' dr-next-overdue' : ''}">${drEscape(step.detail)}</div>${action}</div></li>`;
    }).join('');

    // Equipment: read from the Equipment Movements workflow, which owns release/pick-up/return inspection.
    let equipment = '';
    if (prog.equipment) {
        const eq = prog.equipment;
        const pillText = { reserved: 'Reserved', delivered: 'Delivered', retrieved: 'Retrieved', missing: 'Missing' };
        const fmt = v => v ? new Date(v.replace(' ', 'T')).toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—';
        const rows = eq.items.length
            ? '<ul class="dr-equip-list">' + eq.items.map(item => `<li>
                <div class="dr-equip-top"><span>${drEscape(item.name)} × ${drEscape(item.quantity)}</span>
                <span class="dr-equip-pill dr-equip-${drEscape(item.status)}">${drEscape(pillText[item.status] || item.status)}</span></div>
                <div class="dr-step-detail">Delivered: ${drEscape(fmt(item.delivered_at))} · Pick-up: ${drEscape(fmt(item.pickup_scheduled_at))}</div>
                ${item.condition_notes ? `<div class="dr-step-detail">Condition: ${drEscape(item.condition_notes)}</div>` : ''}
              </li>`).join('') + '</ul>'
            : '<p class="dr-step-detail">No equipment assigned.</p>';
        const buttons = [];
        if (canManage) buttons.push(`<button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" data-overview-action="#edit:${drEscape(rec.id)}:${rec.registration_type === 'chapel_only' ? 'Equipment' : 'Package Equipment'}">Add equipment</button>`);
        if (eq.items.some(i => i.status === 'reserved')) buttons.push(`<a class="ui-btn ui-btn-secondary ui-btn-sm" href="${drEscape(eq.movements_url)}">Mark delivered</a>`);
        if (eq.out > 0) {
            if (!eq.items.some(i => i.pickup_scheduled_at)) buttons.push(`<a class="ui-btn ui-btn-secondary ui-btn-sm" href="${drEscape(eq.movements_url)}">Schedule pick-up</a>`);
            buttons.push(`<a class="ui-btn ui-btn-primary ui-btn-sm" href="${drEscape(eq.movements_url)}">Mark retrieved</a>`);
        }
        equipment = `<div class="dr-section-head"><span class="dr-section-eyebrow">Equipment</span></div>${rows}<div class="dr-equip-actions">${buttons.join('')}</div>
            <p class="dr-step-detail">Delivery, pick-up and return inspection (condition, damaged or missing items) are recorded in Equipment Movements.</p>`;
    }

    const statusText = { paid: 'Fully paid', partial: 'Partially paid', unpaid: 'Unpaid', none: 'No charges yet' }[pay.status] || '';
    const history = data.payments.length
        ? '<ul class="dr-drawer-list">' + data.payments.map(p =>
            `<li>${drEscape(drPeso(p.amount))} · ${drEscape(p.payment_method)} · ${drEscape((p.paid_at || '').slice(0, 10))}${p.or_number ? ' · OR ' + drEscape(p.or_number) : ''}</li>`).join('') + '</ul>'
        : '<p class="dr-step-detail">No payments recorded.</p>';
    const addPayment = pay.account_id && pay.balance > 0
        ? `<div class="dr-step-action"><a class="ui-btn ui-btn-primary ui-btn-sm" href="billing.php?soa=${encodeURIComponent(pay.account_id)}">Add Payment</a></div>` : '';
    const missing = rec.registration_type === 'chapel_only'
        ? ''
        : '<div class="dr-section-head"><span class="dr-section-eyebrow">Missing documents</span></div>' + (data.missing_documents.length
            ? '<ul class="dr-drawer-list">' + data.missing_documents.map(d => `<li>${drEscape(d)}</li>`).join('') + '</ul>'
            : '<p class="dr-step-detail">All required documents submitted.</p>');

    const pct = prog.total ? Math.round(prog.done_count / prog.total * 100) : 0;
    const next = prog.next_step;
    const nextBox = next
        ? `<div class="dr-ov-next${next.overdue ? ' is-overdue' : ''}"><span class="dr-ov-next-label">Next step</span>
            <strong>${drEscape(next.action_label)}</strong><span class="dr-step-detail">${drEscape(next.detail)}</span></div>`
        : '<div class="dr-ov-next is-done"><span class="dr-ov-next-label">Status</span><strong>✓ All steps done</strong></div>';

    document.getElementById('drOverviewBody').innerHTML = `
        <div class="dr-ov-progress">
            <div class="dr-ov-progress-head"><span>Progress</span><strong>${prog.done_count} / ${prog.total}</strong></div>
            <div class="dr-ov-bar" role="progressbar" aria-valuemin="0" aria-valuemax="${prog.total}" aria-valuenow="${prog.done_count}"><span style="width:${pct}%"></span></div>
        </div>
        ${nextBox}
        <div class="dr-ov-grid">
            <section class="dr-form-section dr-ov-card">
                <div class="dr-section-head"><span class="dr-section-eyebrow">Checklist</span></div>
                <ol class="dr-steps">${steps}</ol>
            </section>
            <div class="dr-ov-side">
                <section class="dr-form-section dr-ov-card">
                    <div class="dr-section-head"><span class="dr-section-eyebrow">Payment · ${drEscape(statusText)}</span></div>
                    <div class="dr-pay-grid">
                        <div>Total<strong>${drEscape(drPeso(pay.total))}</strong></div>
                        <div>Paid<strong>${drEscape(drPeso(pay.paid))}</strong></div>
                        <div>Balance<strong>${drEscape(drPeso(pay.balance))}</strong></div>
                    </div>${addPayment}
                    <h4>Payment history</h4>${history}
                </section>
                ${equipment ? `<section class="dr-form-section dr-ov-card">${equipment}</section>` : ''}
                ${missing ? `<section class="dr-form-section dr-ov-card">${missing}</section>` : ''}
            </div>
        </div>`;
}
function closeOverviewDrawer() {
    const modal = document.getElementById('drOverviewModal');
    if (!modal || !modal.classList.contains('show')) return;
    closeModal('drOverviewModal');
    if (drOverviewTrigger) drOverviewTrigger.focus();
}
// "#edit:<id>:<Section eyebrow>" opens the edit modal scrolled to that section; anything else is a link.
function runOverviewAction(url) {
    const match = /^#edit:(\d+):(.+)$/.exec(url);
    if (!match) { window.location.href = url; return; }
    closeOverviewDrawer();
    openEditModal(Number(match[1]));
    setTimeout(() => {
        const heads = Array.from(document.querySelectorAll('#editDeceasedModal .dr-section-eyebrow'));
        // innerText skips the hidden Full/Chapel Only label variant inside an eyebrow.
        const target = heads.find(el => el.offsetParent !== null && el.innerText.trim() === match[2]);
        if (target) target.closest('.dr-form-section, .dr-section-head').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 250);
}
function initOverviewDrawer() {
    const tbody = document.querySelector('.dr-table tbody');
    if (!tbody) return;
    const shouldIgnore = target => target.closest('a, button, input, select, textarea, .ui-row-actions, .ui-menu-wrap');
    tbody.addEventListener('click', event => {
        const row = event.target.closest('tr[data-id]');
        if (!row || shouldIgnore(event.target)) return;
        openOverviewDrawer(row.dataset.id, row);
    });
    tbody.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || shouldIgnore(event.target)) return;
        const row = event.target.closest('tr[data-id]');
        if (row) { event.preventDefault(); openOverviewDrawer(row.dataset.id, row); }
    });
    document.getElementById('drOverviewClose').addEventListener('click', closeOverviewDrawer);
    document.getElementById('drOverviewCloseFooter').addEventListener('click', closeOverviewDrawer);
    const editBtn = document.getElementById('drOverviewEdit');
    if (editBtn) editBtn.addEventListener('click', () => { closeOverviewDrawer(); openEditModal(drOverviewId); });
    // Clicking the dimmed area outside the panel closes it.
    document.getElementById('drOverviewModal').addEventListener('click', event => {
        if (event.target.id === 'drOverviewModal') closeOverviewDrawer();
    });
    document.getElementById('drOverviewBody').addEventListener('click', event => {
        const btn = event.target.closest('[data-overview-action]');
        if (btn) runOverviewAction(btn.dataset.overviewAction);
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeOverviewDrawer(); });
}
function initRegistryToolbar() {
    const segments = Array.from(document.querySelectorAll('#drLinkFilter [data-link-filter]'));
    segments.forEach((segment, index) => {
        segment.addEventListener('click', () => setLinkFilter(segment.dataset.linkFilter));
        segment.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            const next = segments[(index + (event.key === 'ArrowRight' ? 1 : segments.length - 1)) % segments.length];
            setLinkFilter(next.dataset.linkFilter);
            next.focus();
        });
    });
    document.querySelectorAll('#drStatusFilter [data-status-filter]').forEach(chip => {
        chip.addEventListener('click', () => setStatusFilter(chip.getAttribute('aria-pressed') === 'true' ? '' : chip.dataset.statusFilter));
    });
    initOverviewDrawer();
    const initialLink = new URLSearchParams(window.location.search).get('link');
    setLinkFilter(['full_service', 'chapel_only'].includes(initialLink) ? initialLink : 'all');

    const searchInput = document.getElementById('searchInput');
    if (!searchInput) return;
    let searchTimer = null;
    const submitSearch = () => {
        try { sessionStorage.setItem('drSearchFocus', '1'); } catch (e) {}
        applyFilters();
    };
    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(submitSearch, 300);
    });
    searchInput.addEventListener('keydown', event => {
        if (event.key === 'Enter') { clearTimeout(searchTimer); submitSearch(); }
    });
    // Search is server-side; keep typing focus across the reload.
    let restoreFocus = false;
    try {
        restoreFocus = sessionStorage.getItem('drSearchFocus') === '1';
        sessionStorage.removeItem('drSearchFocus');
    } catch (e) {}
    if (restoreFocus) {
        searchInput.focus();
        const end = searchInput.value.length;
        searchInput.setSelectionRange(end, end);
    }
}

/* ============================================================
   Row actions menu (⋯)
   ============================================================ */
function closeRowMenus(except) {
    document.querySelectorAll('[data-menu-toggle][aria-expanded="true"]').forEach(toggle => {
        if (toggle === except) return;
        toggle.setAttribute('aria-expanded', 'false');
        toggle.nextElementSibling.hidden = true;
    });
}
function openRowMenu(toggle, focusLast) {
    const menu = toggle.nextElementSibling;
    closeRowMenus(toggle);
    toggle.setAttribute('aria-expanded', 'true');
    menu.hidden = false;
    // Fixed positioning keeps the menu clear of the scrolling table wrapper.
    const rect = toggle.getBoundingClientRect();
    const menuHeight = menu.offsetHeight;
    const openUp = rect.bottom + 6 + menuHeight > window.innerHeight && rect.top - 6 - menuHeight > 0;
    menu.style.top = (openUp ? rect.top - 6 - menuHeight : rect.bottom + 6) + 'px';
    menu.style.left = Math.max(8, rect.right - menu.offsetWidth) + 'px';
    const items = menu.querySelectorAll('[role="menuitem"]');
    if (items.length) items[focusLast ? items.length - 1 : 0].focus();
}
function initRowMenus() {
    document.addEventListener('click', event => {
        const toggle = event.target.closest('[data-menu-toggle]');
        if (toggle) {
            if (toggle.getAttribute('aria-expanded') === 'true') closeRowMenus();
            else openRowMenu(toggle, false);
            return;
        }
        if (event.target.closest('.ui-menu-item')) { closeRowMenus(); return; }
        if (!event.target.closest('.ui-menu')) closeRowMenus();
    });
    document.addEventListener('keydown', event => {
        const toggle = event.target.closest && event.target.closest('[data-menu-toggle]');
        if (toggle && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            openRowMenu(toggle, event.key === 'ArrowUp');
            return;
        }
        const menu = event.target.closest && event.target.closest('.ui-menu');
        if (event.key === 'Escape') {
            const open = document.querySelector('[data-menu-toggle][aria-expanded="true"]');
            if (open) { closeRowMenus(); open.focus(); }
            return;
        }
        if (!menu) return;
        const items = Array.from(menu.querySelectorAll('[role="menuitem"]'));
        const index = items.indexOf(document.activeElement);
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : items.length - 1;
            items[(index + step) % items.length].focus();
        } else if (event.key === 'Tab') {
            closeRowMenus();
        }
    });
    window.addEventListener('resize', () => closeRowMenus());
    document.addEventListener('scroll', () => closeRowMenus(), true);
}
function deleteRecord(id) {
    if (!confirm('Delete this deceased record?')) return;
    document.getElementById('delete_id').value = id;
    document.getElementById('deleteDeceasedForm').submit();
}

/* ============================================================
   Contract printing
   ============================================================ */
function formatMoney(value) {
    const n = Number(value || 0);
    return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function getRegistryContractData(id) {
    const record = deceasedRecords.find(r => parseInt(r.id, 10) === parseInt(id, 10));
    if (!record) return null;
    const fullName = [record.first_name, record.middle_name, record.last_name].filter(Boolean).join(' ');
    const requirements = (() => { try { return JSON.parse(record.requirements_checklist || '[]'); } catch (e) { return []; } })();
    const packagePrice = Number(record.service_package_price || 0);
    const roomSubtotal = (record.service_scope === 'chapel' || Number(record.chapel_id || 0) > 0)
        ? Number(record.chapel_rate || 0) * Number(record.chapel_days || 0)
        : 0;
    const customItemsTotal = (record.custom_items || []).reduce((total, item) => {
        return total + (Number(item.quantity || 0) * Number(item.price || 0));
    }, 0);
    const isChapelOnly = record.registration_type === 'chapel_only';
    // Chapel Only has no package; its saved contract price covers chapel rental and equipment.
    const price = isChapelOnly
        ? Number(record.contract_price || 0)
        : packagePrice + roomSubtotal + customItemsTotal;
    return {
        id: record.id, fullName,
        address: record.reservation_address || record.address || '',
        casketType: record.casket_type || '',
        contractNumber: record.contract_number || '',
        contractPrice: price > 0 ? formatMoney(price) : '',
        splpiLpaNumber: record.splpi_lpa_number || '',
        planHolderName: record.plan_holder_name || '',
        planType: record.plan_type || '',
        servicePackage: isChapelOnly ? 'Chapel Only' : (record.service_package_name || ''),
        requirements: isChapelOnly ? '' : requirements.join(', '),
        familyName: record.reservation_family_name || '',
        phone: record.reservation_phone || '',
        relationship: record.reservation_relationship || '',
        chapelName: record.chapel_name || record.travel_location || '',
        chapelDays: record.chapel_days || '',
        createdAt: record.created_at || '',
    };
}

const contractCareRepName = <?php echo json_encode($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''); ?>;
window.contractSignatures = window.contractSignatures || {};
window.contractState = { id: null, role: null, hasInk: false };

function buildContractDocument(data, sigs) {
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const logoUrl = new URL('../assets/images/sanlogo.png', window.location.href).href;
    const d = data.createdAt ? new Date(String(data.createdAt).replace(' ', 'T')) : new Date();
    const contractDate = Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
    const casket = (data.casketType || '').toLowerCase();
    const partyName = sigs.party?.name || data.familyName || data.planHolderName || '';
    const services = [data.servicePackage, data.requirements].filter(Boolean).map(esc).join('<br>');
    const sig = (s) => s && s.data ? `<img src="${s.data}" alt="Signature">` : '';

    return `<!doctype html><html><head><meta charset="utf-8"><title>Memorial Service Contract</title><style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        :root { --g: #1f6b5a; --t: #c8a27a; --ink: #2a2a2a; }
        html, body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: var(--ink); background: #e8e8e8; }
        .page { position: relative; width: 794px; min-height: 1123px; margin: 0 auto; background: #fff; padding: 30px 44px 24px; overflow: hidden; }
        .corner { position: absolute; top: 0; right: 0; width: 150px; height: 200px; }
        .logo { display: flex; align-items: center; gap: 8px; }
        .logo img { height: 84px; width: auto; }
        .brand { font-family: Georgia, 'Times New Roman', serif; color: var(--g); font-size: 44px; letter-spacing: 3px; line-height: 1; }
        .sub { display: flex; align-items: center; gap: 8px; color: var(--t); font-size: 13px; letter-spacing: 6px; }
        .sub i { flex: 1; height: 1px; background: var(--t); display: block; }
        .addr { font-size: 11.5px; line-height: 1.45; margin: 6px 0 0 100px; letter-spacing: .3px; }
        .rule { border: 0; border-top: 1px solid #c9a99a; margin: 8px 0 14px; }
        .title { text-align: center; color: #2e8a4f; font-weight: 700; font-size: 19px; text-decoration: underline; margin: 0 0 4px; }
        .top { display: flex; align-items: flex-end; margin-top: 8px; }
        .late { display: flex; align-items: flex-end; gap: 6px; font-size: 12px; flex: 1; margin-right: 30px; padding-bottom: 2px; }
        .line { border-bottom: 1px solid #444; flex: 1; min-height: 16px; padding: 0 4px 1px; font-size: 12px; font-weight: 600; }
        .cno { width: 230px; border: 1px solid #444; font-size: 12px; font-weight: 700; }
        .cno div { display: flex; gap: 6px; padding: 3px 6px; align-items: flex-end; }
        .cno div + div { border-top: 1px solid #444; }
        .cno .line { border-bottom: 0; }
        .row2 { display: flex; border: 1px solid #444; margin-top: 8px; }
        .row2 > div { padding: 6px 8px; font-size: 12px; }
        .row2 .l { width: 56%; border-right: 1px solid #444; }
        .row2 .r { width: 44%; }
        .hdr { font-size: 11.5px; margin-bottom: 2px; }
        .f { display: flex; align-items: flex-end; gap: 5px; margin: 8px 0 2px; }
        .cas { font-size: 12px; margin-top: 10px; }
        .cas .f { margin: 7px 0; }
        .cb { display: inline-block; width: 12px; height: 12px; border: 1px solid #333; vertical-align: -2px; margin: 0 2px 0 4px; text-align: center; font-size: 11px; line-height: 11px; font-weight: 700; }
        .main { display: flex; border: 1px solid #444; margin-top: 8px; }
        .main .pr { width: 40%; border-right: 1px solid #444; }
        .main .sv { width: 60%; padding: 6px 10px; font-size: 12px; min-height: 150px; }
        .sv b { display: block; margin-bottom: 6px; }
        .sv div { font-weight: 400; line-height: 1.5; }
        .pr div { display: flex; justify-content: space-between; gap: 6px; padding: 5px 8px 3px; font-size: 12.5px; border-bottom: 2px solid #444; height: 22px; }
        .pr div:last-child { border-bottom: 0; }
        .pr b { font-weight: 600; }
        .stip { border: 1px solid #444; border-top: 0; padding: 0 10px 6px; }
        .stip h4 { text-align: center; font-size: 9.5px; letter-spacing: 4px; font-style: italic; margin: 8px 0 5px; }
        .stip p { font-size: 9px; line-height: 1.4; margin: 0 0 5px; text-align: justify; }
        .stip strong.h { display: block; font-size: 9px; }
        .sign { display: flex; border: 1px solid #444; border-top: 0; height: 84px; }
        .sign > div { width: 50%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; padding: 0 20px 6px; }
        .sign > div + div { border-left: 1px solid #444; }
        .sign .img { height: 40px; width: 100%; display: flex; align-items: flex-end; justify-content: center; }
        .sign .img img { max-width: 92%; max-height: 40px; object-fit: contain; }
        .sign .nm { font-size: 9px; min-height: 11px; }
        .sign span.cap { border-top: 1px solid #444; width: 100%; text-align: center; font-style: italic; font-weight: 700; font-size: 11px; padding-top: 3px; }
        .target { cursor: pointer; }
        .target:hover { background: #f4f7f5; }
        @media print { html, body { background: #fff; } .page { margin: 0; height: 296mm; min-height: 0; } .target:hover { background: transparent; } }
    </style></head><body><div class="page">
        <svg class="corner" viewBox="0 0 150 200" aria-hidden="true"><path d="M10 0 L150 0 L150 125 C120 60 80 25 10 0Z" fill="#1f6b5a"/><path d="M10 0 L45 0 C95 30 130 80 150 150 L150 125 C120 60 80 25 10 0Z" fill="#c8a27a"/><path d="M45 0 L62 0 C108 28 140 72 150 112 L150 125 C120 60 90 25 45 0Z" fill="#fff"/></svg>
        <div class="logo"><img src="${logoUrl}" alt=""><div style="flex:1"><div class="brand">SAN GUILLERMO</div><div class="sub"><i></i>FUNERAL PARLOR<i></i></div></div></div>
        <div class="addr">186 Zone 1C Kinasanghan Rd, Iponan, Cagayan de Oro City<br>Chapel: Iponan Highway, Cagayan de Oro City<br>(088) 880 9053 / (0997) 622-8147 | sgfpcdobpineda@gmail.com</div>
        <hr class="rule">
        <h3 class="title">MEMORIAL SERVICE CONTRACT</h3>
        <div class="top"><div class="late">FOR SERVICES RENDERED TO THE LATE: <span class="line">${esc(data.fullName)}</span></div>
            <div class="cno"><div>Contract No: <span class="line">${esc(data.contractNumber)}</span></div><div>Contract Date: <span class="line">${esc(contractDate)}</span></div></div></div>
        <div class="row2">
            <div class="l"><div class="hdr">CONTRACTING PARTY / AUTHORIZED FAMILY REPRESENTATIVE</div>
                <div class="f">Name: <span class="line">${esc(partyName)}</span></div>
                <div class="f">Address: <span class="line">${esc(data.address)}</span></div>
                <div class="f"><span class="line"></span></div>
                <div class="f">Contact Number: <span class="line">${esc(data.phone)}</span></div>
                <div class="f">Relation to the Deceased: <span class="line">${esc(data.relationship)}</span></div></div>
            <div class="r"><div class="hdr">LIFE PLAN</div>
                <div class="f">Plan Type: <span class="line">${esc(data.planType)}</span> Branch: <span class="line" style="max-width:60px"></span></div>
                <div class="f">Policy No: <span class="line">${esc(data.splpiLpaNumber)}</span></div>
                <div class="f">Planholder Name: <span class="line">${esc(data.planHolderName)}</span></div>
                <div class="f">Service Balance: <span class="line"></span></div>
                <div class="f">COFP Number: <span class="line"></span></div></div>
        </div>
        <div class="cas">
            <div class="f">Casket: <span class="line" style="max-width:200px">${esc(data.casketType)}</span> TYPE:<span class="cb">${casket.includes('wood') ? '&#10003;' : ''}</span>WOOD <span class="cb">${casket.includes('metal') ? '&#10003;' : ''}</span> METAL Remarks: <span class="line"></span></div>
            <div class="f">Viewing Place: <span class="line" style="max-width:400px">${esc(data.chapelName)}</span><span class="line"></span></div>
            <div class="f">No. of Days: <span class="line">${esc(data.chapelDays)}</span></div>
        </div>
        <div class="main">
            <div class="pr">
                <div><span>Contract Price</span><b>${esc(data.contractPrice)}</b></div>
                <div><i>Less: Senior Citizen VAT exemption</i></div>
                <div><span>NET of VAT</span></div>
                <div><i>Less: Other Discount</i></div>
                <div><span>NET Contract Price</span></div>
                <div><span>Downpayment</span></div>
                <div><span>TOTAL DUE</span><b>${esc(data.contractPrice)}</b></div>
            </div>
            <div class="sv"><b>Services Rendered:</b><div>${services}</div></div>
        </div>
        <div class="stip">
            <h4>STIPULATIONS</h4>
            <strong class="h">Acceptance, Payment, and Service Completion</strong>
            <p>By signing this Contract, the Contracting Party or Authorized Family Representative fully accepts all terms stipulated and agrees to pay San Guillermo Funeral Parlor the complete cost of all services and charges stated herein. This Contract is governed by a strict <i>NO PAYMENT – NO INTERMENT / NO TRANSFER / NO CREMATION</i> policy. Upon performance and acceptance of the services, whether express or implied, the Company shall be deemed to have fulfilled its obligations, subject to applicable laws.</p>
            <strong class="h">Complaints, Notice, and Waiver</strong>
            <p>Any complaint regarding the services must be reported before transfer, interment or cremation. Failure to do so constitutes a full and irrevocable waiver of all related claims. In the absence of any timely report, the Company shall be deemed to have fully performed its obligations and shall not be liable for any loss, damage, or delay arising from the acts, omissions, or instructions of the family, the deceased, or any third party, to the extent permitted by law.</p>
            <strong class="h">Limitation Of Liability, Life Plan Contingency, and Data Privacy Consent</strong>
            <p>If any intended or assigned <i>St. Peter Life Plan</i> is inactive, unavailable, invalid, or insufficient at the time of need, the memorial services shall automatically be treated as At-Need services and charged at prevailing rates. This Contract shall be governed by the laws of the Republic of the Philippines. By signing this Contract, the contracting party/authorized family representative certifies the truth and accuracy of all information provided and expressly consents to the collection, processing, and use of personal and sensitive personal data of the customer and/or the deceased, solely for purposes necessary to provide and document the memorial services, in accordance with the <i>Data Privacy Act of 2012</i> and the Company's Data Privacy Policy.</p>
            <p style="margin-top:8px">The Contracting Party acknowledges that all terms, charges, inclusions, exclusions, and limitations of this Contract were fully explained in a language understood by them, that they were given sufficient opportunity to ask questions, and that they voluntarily agreed to the same without force, intimidation, or misrepresentation.</p>
        </div>
        <div class="sign">
            <div class="target" data-signature-role="party"><div class="img">${sig(sigs.party)}</div><div class="nm">${esc(sigs.party?.name || '')}</div><span class="cap">Contracting Party/Authorized Family Representative</span></div>
            <div class="target" data-signature-role="care"><div class="img">${sig(sigs.care)}</div><div class="nm">${esc(sigs.care?.name || '')}</div><span class="cap">Family Care Representative</span></div>
        </div>
    </div></body></html>`;
}

function renderContractPreview() {
    const id = window.contractState.id;
    const data = getRegistryContractData(id);
    if (!data) return;
    const sigs = window.contractSignatures[id] || {};
    const frame = document.getElementById('contractPreviewFrame');
    frame.onload = function () {
        frame.contentDocument.querySelectorAll('[data-signature-role]').forEach(area => {
            area.addEventListener('click', () => openContractSignatureEditor(area.dataset.signatureRole));
        });
    };
    frame.srcdoc = buildContractDocument(data, sigs);
    document.getElementById('addPartySignatureBtn').textContent = sigs.party ? 'Replace Contracting Party Signature' : 'Add Contracting Party Signature';
    document.getElementById('addCareSignatureBtn').textContent = sigs.care ? 'Replace Family Care Rep. Signature' : 'Add Family Care Rep. Signature';
}

function printContract(id) {
    const data = getRegistryContractData(id);
    if (!data) {
        alert('Contract record not found.');
        return;
    }
    window.contractState = { id: id, role: null, hasInk: false };
    renderContractPreview();
    document.getElementById('contractPreviewWrap').style.display = 'block';
    document.getElementById('contractSigEditor').style.display = 'none';
    document.getElementById('contractActions').style.display = 'flex';
    document.getElementById('contractPreviewOverlay').style.display = 'flex';
}

function closeContractModal() {
    document.getElementById('contractPreviewOverlay').style.display = 'none';
    window.contractState = { id: null, role: null, hasInk: false };
}

function printContractPreview() {
    const frame = document.getElementById('contractPreviewFrame');
    if (frame && frame.contentWindow) {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    }
}

function paintContractCanvasBackground() {
    const canvas = document.getElementById('contractSignatureCanvas');
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.strokeStyle = '#172622';
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    window.contractState.hasInk = false;
    document.getElementById('saveContractSignatureBtn').disabled = true;
}

function openContractSignatureEditor(role) {
    const id = window.contractState.id;
    if (!id || !['party', 'care'].includes(role)) return;
    const data = getRegistryContractData(id);
    const sigs = window.contractSignatures[id] || {};
    const isParty = role === 'party';
    window.contractState.role = role;

    document.getElementById('contractSigTitle').textContent = isParty ? 'Contracting Party / Authorized Family Representative' : 'Family Care Representative';
    document.getElementById('contractSigHint').textContent = isParty
        ? 'Ask the contracting party to sign in the box below.'
        : 'Sign in the box below using the family care representative’s signature.';
    document.getElementById('contractSignerLabel').textContent = isParty ? 'Contracting party name' : 'Family care representative';
    const nameInput = document.getElementById('contractSignerName');
    nameInput.value = isParty ? (sigs.party?.name || data.familyName || data.planHolderName || '') : (sigs.care?.name || contractCareRepName);
    nameInput.readOnly = false;

    const canvas = document.getElementById('contractSignatureCanvas');
    const ctx = canvas.getContext('2d');
    paintContractCanvasBackground();
    let drawing = false;
    let last = null;
    const point = e => {
        const r = canvas.getBoundingClientRect();
        return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height };
    };
    canvas.style.touchAction = 'none';
    canvas.onpointerdown = e => {
        e.preventDefault();
        canvas.setPointerCapture(e.pointerId);
        drawing = true;
        last = point(e);
        ctx.beginPath();
        ctx.moveTo(last.x, last.y);
        ctx.lineTo(last.x + 0.1, last.y + 0.1);
        ctx.stroke();
        window.contractState.hasInk = true;
        document.getElementById('saveContractSignatureBtn').disabled = false;
    };
    canvas.onpointermove = e => {
        if (!drawing) return;
        e.preventDefault();
        const p = point(e);
        ctx.beginPath();
        ctx.moveTo(last.x, last.y);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
        last = p;
    };
    canvas.onpointerup = canvas.onpointercancel = canvas.onpointerleave = () => { drawing = false; last = null; };

    document.getElementById('contractPreviewWrap').style.display = 'none';
    document.getElementById('contractActions').style.display = 'none';
    document.getElementById('contractSigEditor').style.display = 'block';
}

function clearContractSignaturePad() {
    paintContractCanvasBackground();
}

function closeContractSignatureEditor() {
    document.getElementById('contractSigEditor').style.display = 'none';
    document.getElementById('contractPreviewWrap').style.display = 'block';
    document.getElementById('contractActions').style.display = 'flex';
    window.contractState.role = null;
}

function uploadContractSignature(input) {
    const file = input.files && input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        const img = new Image();
        img.onload = () => {
            const canvas = document.getElementById('contractSignatureCanvas');
            const ctx = canvas.getContext('2d');
            paintContractCanvasBackground();
            const scale = Math.min(canvas.width / img.width, canvas.height / img.height, 1);
            const w = img.width * scale;
            const h = img.height * scale;
            ctx.drawImage(img, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
            window.contractState.hasInk = true;
            document.getElementById('saveContractSignatureBtn').disabled = false;
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
    input.value = '';
}

function saveContractSignature() {
    const state = window.contractState;
    if (!state.hasInk || !state.role || !state.id) return;
    const name = document.getElementById('contractSignerName').value.trim();
    if (!name) {
        alert('Enter the signer name before saving.');
        return;
    }
    const sigs = window.contractSignatures[state.id] = window.contractSignatures[state.id] || {};
    sigs[state.role] = { data: document.getElementById('contractSignatureCanvas').toDataURL('image/png'), name: name };
    closeContractSignatureEditor();
    renderContractPreview();
}

/* ============================================================
   Edit modal
   ============================================================ */

function openEditModal(id) {
    const row = deceasedRecords.find(r => parseInt(r.id, 10) === parseInt(id, 10));
    if (!row) return;

    // Footer: "Billing: ₱6,000.00 → View account" for this case's account.
    const billingFooter = document.getElementById('editBillingFooter');
    const acct = (window.__billingByRegistry || {})[row.id] || (window.__billingByReservation || {})[row.reservation_id];
    if (billingFooter) {
        billingFooter.replaceChildren();
        billingFooter.hidden = !acct;
        if (acct) {
            const peso = n => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            billingFooter.append(document.createTextNode(acct.balance > 0.009 ? `Billing: ${peso(acct.balance)} due ` : (acct.total > 0 ? 'Billing: Paid ' : `Billing: ${peso(0)} `)));
            const link = document.createElement('a');
            link.href = `billing.php?soa=${acct.id}`;
            link.textContent = '→ View account';
            billingFooter.append(link);
        }
    }

    // The pick-up transfer banner/highlights belong to the deep-linked record only.
    const transferBanner = document.getElementById('drTransferBanner');
    if (transferBanner) transferBanner.hidden = true;
    document.querySelectorAll('#editDeceasedModal .dr-field-missing').forEach(f => f.classList.remove('dr-field-missing'));

    document.getElementById('edit_id').value = row.id || '';
    const customItemsContainer = document.getElementById('edit_customItemsContainer');
    if (customItemsContainer) {
        customItemsContainer.replaceChildren();
        (row.custom_items || []).forEach(item => addDeceasedCustomItemRow('edit_', item));
    }

    if (typeof setReservationSearchValue === 'function') setReservationSearchValue('edit_', row.reservation_id || '');

    setValue('edit_first_name', row.first_name || '');
    setValue('edit_middle_name', row.middle_name || '');
    setValue('edit_last_name', row.last_name || '');
    setValue('edit_suffix', row.suffix || '');
    setValue('edit_gender', row.gender || '');
    setRegistrySelectValue('edit_civil_status', row.civil_status || '');
    setRegistrySelectValue('edit_nationality', row.nationality || '');
    setRegistrySelectValue('edit_religion', row.religion || '');
    setValue('edit_occupation', row.occupation || '');
    setValue('edit_address', row.address || '');
    setValue('edit_date_of_birth', row.date_of_birth || '');
    setValue('edit_date_of_death', row.date_of_death || '');
    updateRegistryAge('edit_');
    setValue('edit_time_of_death', row.time_of_death || '');
    setValue('edit_place_of_death', row.place_of_death || '');
    setValue('edit_cause_of_death', row.cause_of_death || '');
    setValue('edit_spouse_name', row.spouse_name || '');
    setValue('edit_father_name', row.father_name || '');
    setValue('edit_mother_maiden_name', row.mother_maiden_name || '');
    setValue('edit_service_package_id', row.service_package_id || '');
    const chapelSelect = document.getElementById('edit_chapel_id');
    if (chapelSelect) {
        Array.from(chapelSelect.options).forEach(option => {
            const unavailable = option.dataset.bookable === '0' && option.value !== String(row.chapel_id || '');
            option.disabled = unavailable;
            option.hidden = unavailable;
        });
    }
    setValue('edit_chapel_id', row.chapel_other_name ? 'other' : (row.chapel_id || ''));
    setValue('edit_chapel_other_name', row.chapel_other_name || '');
    setValue('edit_chapel_days', row.chapel_days || 1);
    // Saved start → the live booking's start (older records) → default. The record's own room is
    // excluded from the conflict check, so it always comes back as available.
    const bookedStart = (window.__chapelBookingStarts || {})[row.reservation_id] || '';
    setValue('edit_chapel_start', row.chapel_start
        ? String(row.chapel_start).replace(' ', 'T').slice(0, 16)
        : (bookedStart ? String(bookedStart).replace(' ', 'T').slice(0, 16) : defaultChapelStart(row)));
    chapelPreselect['edit_'] = row.chapel_other_name ? 'other' : (row.chapel_id || '');
    setChapelStatus('edit_', '', '');
    setValue('edit_room_rate_type', row.room_rate_type || 'standard');
    setValue('edit_travel_location', row.travel_location || '');
    setValue('edit_interment_location', row.interment_location || '');
    setValue('edit_interment_date', row.interment_date || '');
    setValue('edit_interment_time', (row.interment_time || '').slice(0, 5));
    setValue('edit_arrangement_type', row.arrangement_type || '');
    setValue('edit_casket_type', row.casket_type || '');
    setValue('edit_contract_number_atneed', row.contract_number || '');
    setValue('edit_contract_number_preneed', row.contract_number || '');
    setValue('edit_lgu_type', row.lgu_type || '');
    setValue('edit_upgrade_to_lgu', row.upgrade_to || '');
    setValue('edit_splpi_lpa_number', row.splpi_lpa_number || '');
    setValue('edit_plan_holder_name', row.plan_holder_name || '');
    setValue('edit_plan_holder_dob', row.plan_holder_dob || '');
    setValue('edit_plan_type', row.plan_type || '');
    setValue('edit_upgrade_to_preneed', row.upgrade_to || '');

    const editForm = document.getElementById('editDeceasedForm');
    if (editForm) {
        editForm.dataset.editRecordId = String(row.id);
        if (typeof window.renderDeceasedPackageEquipment === 'function') {
            window.renderDeceasedPackageEquipment(editForm);
        }
    }

    const scope = row.service_scope || (row.chapel_id ? 'chapel' : 'travel');
    const scopeRadio = document.querySelector(`#editDeceasedModal input[name="service_scope"][value="${scope}"]`);
    if (scopeRadio) scopeRadio.checked = true;

    // Chapel Only fields
    const registrationType = row.registration_type === 'chapel_only' ? 'chapel_only' : 'full_service';
    const typeRadio = document.querySelector(`#editDeceasedModal input[name="registration_type"][value="${registrationType}"]`);
    if (typeRadio) typeRadio.checked = true;
    const toLocalDateTime = value => value ? String(value).replace(' ', 'T').slice(0, 16) : '';
    const coChapelSelect = document.getElementById('edit_co_chapel_id');
    if (coChapelSelect) {
        Array.from(coChapelSelect.options).forEach(option => {
            const unavailable = option.dataset.bookable === '0' && option.value !== String(row.chapel_id || '');
            option.disabled = unavailable;
            option.hidden = unavailable;
        });
        // The record's own room stays listed (and is excluded from its own conflict check).
        coChapelSelect.dataset.savedId = registrationType === 'chapel_only' ? String(row.chapel_id || '') : '';
    }
    setValue('edit_co_chapel_id', registrationType === 'chapel_only' ? (row.chapel_id || '') : '');
    setValue('edit_wake_start', toLocalDateTime(row.wake_start));
    setValue('edit_wake_end', toLocalDateTime(row.wake_end));
    initChapelOnlyEquipment('edit_', row); // keeps the saved equipment choice
    setValue('edit_informant_name', row.informant_name || '');
    setValue('edit_informant_relationship', row.informant_relationship || '');
    setValue('edit_informant_contact', row.informant_contact || '');
    setValue('edit_informant_address', row.informant_address || '');
    setValue('edit_burial_place', row.burial_place || '');
    setValue('edit_burial_datetime', toLocalDateTime(row.burial_datetime));
    setValue('edit_remarks', registrationType === 'chapel_only' ? (row.notes || '') : '');

    toggleRegistryArrangement('edit_');
    toggleServiceScope('edit_');
    restoreRegistryChecklist('edit_', row.requirements_checklist || '');
    applyRegistrationType('edit_', false);
    if (registrationType === 'chapel_only' && editForm && typeof window.loadDeceasedManualEquipment === 'function') {
        window.loadDeceasedManualEquipment(editForm);
    } else if (editForm && typeof window.clearDeceasedManualEquipment === 'function') {
        window.clearDeceasedManualEquipment(editForm);
    }

    setTimeout(() => {
        updateChapelPricing('edit_');
        updateContractPrice('edit_');
    }, 50);

    openModal('editDeceasedModal');
}

document.addEventListener('DOMContentLoaded', function () {
    const addArrangement = document.getElementById('arrangement_type');
    if (addArrangement) addArrangement.addEventListener('change', () => toggleRegistryArrangement(''));

    const editArrangement = document.getElementById('edit_arrangement_type');
    if (editArrangement) editArrangement.addEventListener('change', () => toggleRegistryArrangement('edit_'));

    attachRegistryChecklistHandlers('');
    attachRegistryChecklistHandlers('edit_');
    toggleRegistryArrangement('');
    toggleRegistryArrangement('edit_');
    toggleServiceScope('');
    toggleServiceScope('edit_');
    applyRegistrationType('', false);
    applyRegistrationType('edit_', false);

    initRowMenus();
    initRegistryToolbar();

    openRegistryRecordFromUrl();
    openChapelOnlyFromUrl();
    showRegistryBookingToast();
});

// ── Deep link from the room calendar ("Book these dates"):
//    ?new=chapel_only&chapel_id=ID&wake_start=YYYY-MM-DDTHH:MM&wake_end=YYYY-MM-DDTHH:MM
//    Opens Add in Chapel Only with the valid values filled in; anything invalid is left empty. ──
function openChapelOnlyFromUrl() {
    const params = new URLSearchParams(window.location.search);
    if (params.get('new') !== 'chapel_only') return;
    history.replaceState(null, '', window.location.pathname); // a refresh doesn't reopen it
    if (!document.getElementById('addDeceasedModal') || (typeof window.userCan === 'function' && !window.userCan('deceased_registry', 'create'))) {
        if (typeof showToast === 'function') showToast('You don’t have permission to add registry records. Ask an admin to book.', 'error');
        return;
    }
    resetAddForm();
    openModal('addDeceasedModal');
    const type = document.querySelector('#addDeceasedModal input[name="registration_type"][value="chapel_only"]');
    if (type) type.checked = true;
    applyRegistrationType('', true);

    const prefilled = [];
    const chapel = document.getElementById('co_chapel_id');
    const wanted = params.get('chapel_id') || '';
    const option = chapel && /^\d+$/.test(wanted)
        ? Array.from(chapel.options).find(o => o.value === wanted && o.dataset.bookable !== '0') : null;
    if (option) {
        chapel.value = option.value;
        prefilled.push(chapel);
    }
    const isLocalDateTime = value => /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value || '') && !Number.isNaN(new Date(value).getTime());
    const start = document.getElementById('wake_start');
    const end = document.getElementById('wake_end');
    const startValue = params.get('wake_start');
    let endValue = params.get('wake_end');
    if (start && end && isLocalDateTime(startValue)) {
        if (!isLocalDateTime(endValue) || endValue <= startValue) {
            endValue = toLocalInput(new Date(new Date(startValue).getTime() + 86400000)); // one 24h block
        }
        start.value = startValue;
        end.value = endValue;
        prefilled.push(start, end);
    }
    checkChapelOnlyAvailability(''); // live green / red status for the room and dates
    prefilled.forEach(field => {
        field.classList.add('dr-field-prefilled');
        setTimeout(() => field.classList.remove('dr-field-prefilled'), 2500);
    });
}

// ── Add/Edit save via fetch: a chapel conflict keeps the modal open and reloads the free rooms ──
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form || !['addDeceasedForm', 'editDeceasedForm'].includes(form.id) || event.defaultPrevented) return;
    event.preventDefault();
    const prefix = form.id === 'editDeceasedForm' ? 'edit_' : '';
    const submit = form.querySelector('button[type="submit"]');
    if (submit?.dataset.saving === '1') return; // double click guard
    const els = chapelEls(prefix);

    form.querySelector('input[name="chapel_past_override"]')?.remove();
    if (isChapelBookingMode(prefix) && els.start?.value && new Date(els.start.value) < new Date()) {
        if (!window.IS_REGISTRY_ADMIN) {
            setChapelStatus(prefix, 'The chapel start cannot be in the past.', 'error');
            els.start.focus();
            return;
        }
        if (!confirm('The chapel start is in the past. Save it anyway (Admin override)?')) return;
        const override = document.createElement('input');
        override.type = 'hidden';
        override.name = 'chapel_past_override';
        override.value = '1';
        form.appendChild(override);
    }

    submit.dataset.saving = '1';
    submit.disabled = true;
    let result;
    try {
        const response = await fetch(window.location.pathname + window.location.search, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'fetch', Accept: 'application/json' },
            credentials: 'same-origin',
        });
        result = await response.json();
    } catch (e) {
        result = { success: false, message: 'Network error — nothing was saved.' };
    }
    delete submit.dataset.saving;

    if (result.success) {
        if (result.booking && result.booking.redirect) {
            // Chapel Only: open the booking in Scheduling, which shows the same "Saved · …" toast.
            try {
                sessionStorage.setItem('registryBookingToast', JSON.stringify({ message: result.message, booking: result.booking }));
            } catch (e) { /* toast is a convenience */ }
            window.location.href = result.booking.redirect;
            return;
        }
        try {
            sessionStorage.setItem('registryBookingToast', JSON.stringify({ message: result.message, booking: result.booking }));
        } catch (e) { /* toast is a convenience */ }
        // Reload without ?id=/&from= so the record doesn't reopen.
        window.location.href = window.location.pathname;
        return;
    }

    if (result.hold_needs_confirmation) {
        // Holding would lock the current family's wake end: confirm, then save again.
        submit.disabled = false;
        if (confirm(result.message + '\n\nContinue?')) {
            setHoldFields(form, Object.assign({}, chapelHold[prefix], { confirmLock: true }));
            form.requestSubmit();
        }
        return;
    }
    if (result.chapel_conflict) {
        setChapelStatus(prefix, result.message, 'error');
        await loadChapelRooms(prefix);
        setChapelStatus(prefix, result.message, 'error');
    } else if (typeof showToast === 'function') {
        showToast(result.message || 'Unable to save the record.', 'error');
    }
    updateChapelGate(prefix);
    if (!isChapelBookingMode(prefix)) submit.disabled = false;
});

/** After the save reload: "Saved · Room A booked Oct 27–31 (4 days)  View in Scheduling". */
function showRegistryBookingToast() {
    let data = null;
    try {
        data = JSON.parse(sessionStorage.getItem('registryBookingToast') || 'null');
        sessionStorage.removeItem('registryBookingToast');
    } catch (e) { return; }
    if (!data) return;
    const toast = document.createElement('div');
    toast.className = 'dr-booking-toast';
    toast.setAttribute('role', 'status');
    const text = document.createElement('span');
    text.textContent = data.booking ? 'Saved · ' + data.booking.text : (data.message || 'Saved');
    toast.appendChild(text);
    if (data.booking && data.booking.link) {
        const link = document.createElement('a');
        link.href = data.booking.link;
        link.textContent = 'View in Scheduling';
        toast.appendChild(link);
    }
    const close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', 'Dismiss');
    close.textContent = '×';
    close.addEventListener('click', () => toast.remove());
    toast.appendChild(close);
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 9000);
}

// ── Deep link: deceased_registry.php?id=123[&from=pickup] opens that record's edit form ──
function openRegistryRecordFromUrl() {
    const params = new URLSearchParams(window.location.search);
    const id = parseInt(params.get('id'), 10);
    if (!(id > 0)) return;
    if (!deceasedRecords.some(r => parseInt(r.id, 10) === id)) {
        if (typeof showToast === 'function') showToast('That registry record was not found (clear the search filter and try again).', 'error');
        return;
    }

    openEditModal(id);
    document.getElementById('drTransferBanner').hidden = params.get('from') !== 'pickup';

    // After openEditModal's own deferred updates, mark visible required fields that are still empty.
    setTimeout(() => {
        const modal = document.getElementById('editDeceasedModal');
        if (!modal) return;
        let first = null;
        modal.querySelectorAll('input[required], select[required], textarea[required]').forEach(field => {
            const visible = field.offsetParent !== null && !field.disabled;
            const empty = !String(field.value || '').trim();
            field.classList.toggle('dr-field-missing', visible && empty);
            if (visible && empty) {
                if (!first) first = field;
                field.addEventListener('input', () => field.classList.toggle('dr-field-missing', !String(field.value || '').trim()));
                field.addEventListener('change', () => field.classList.toggle('dr-field-missing', !String(field.value || '').trim()));
            }
        });
        if (first) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, 150);
}
</script>

<style>
/* CONTRACT PREVIEW MODAL */
.cm-overlay { position: fixed; inset: 0; z-index: 2200; align-items: center; justify-content: center; padding: 16px; background: rgba(15, 23, 20, 0.5); backdrop-filter: blur(4px); }
.cm-panel { display: flex; flex-direction: column; width: min(900px, 100%); height: min(94vh, 1260px); overflow: hidden; background: #f5f6f3; border-radius: 16px; box-shadow: 0 22px 60px rgba(16, 40, 36, 0.28); }
.cm-head, .cm-sig-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.cm-head { padding: 14px 18px; border-bottom: 1px solid #dfe4df; background: #fff; }
.cm-head h3 { margin: 0; font-size: 1.05rem; color: var(--color-primary); }
.cm-close { width: 34px; height: 34px; border: 1px solid #d5dbd6; background: #fff; border-radius: 50%; font-size: 1.4rem; line-height: 1; cursor: pointer; color: var(--color-primary); }
.cm-preview { flex: 1; min-height: 0; background: #e8e8e8; }
.cm-preview iframe { display: block; width: 100%; height: 100%; border: 0; background: #e8e8e8; }
.cm-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; padding: 12px 18px; border-top: 1px solid #dfe4df; background: #fff; }
.cm-btn { display: inline-flex; align-items: center; border: 1px solid #c9d1ca; background: #fff; color: var(--color-primary); border-radius: 10px; padding: 10px 16px; font-size: .85rem; font-weight: 700; cursor: pointer; }
.cm-btn:hover { background: #f1f4f1; }
.cm-btn-gold { background: var(--color-primary); border-color: var(--color-primary); color: #fff; }
.cm-btn-gold:hover { background: #2a4640; }
.cm-btn:disabled { opacity: .5; cursor: not-allowed; }
.cm-sig { flex: 1; min-height: 0; overflow-y: auto; padding: 18px; background: #fff; }
.cm-sig-head strong { display: block; color: var(--color-primary); font-size: 1rem; }
.cm-sig-head span { display: block; color: #667789; font-size: .8rem; margin-top: 2px; }
.cm-label { display: block; margin: 14px 0 6px; font-size: .75rem; font-weight: 700; color: #526273; text-transform: uppercase; letter-spacing: .05em; }
.cm-input { width: 100%; padding: 10px 12px; border: 1px solid #c9d1ca; border-radius: 10px; font-size: .9rem; box-sizing: border-box; }
.cm-pad { margin-top: 14px; border: 2px dashed #b9c4bb; border-radius: 12px; overflow: hidden; background: #fff; }
.cm-pad canvas { display: block; width: 100%; height: 240px; cursor: crosshair; }
.cm-sig-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; margin-top: 14px; }
</style>

<style>
/* APPLE-INSPIRED DECEASED MODAL */
.dr-modal {
    display: none;
    align-items: center;
    justify-content: center;
    padding: 24px 16px;
    box-sizing: border-box;
    background: rgba(15, 23, 20, 0.42);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
}
.dr-modal-content {
    width: 100%;
    max-width: 860px;
    max-height: 92vh;
    display: flex;
    flex-direction: column;
    background: #ffffff;
    border-radius: 22px;
    box-shadow:
        0 24px 60px -20px rgba(15, 23, 20, 0.35),
        0 8px 24px -12px rgba(15, 23, 20, 0.2);
    overflow: hidden;
    position: relative;
}
.dr-modal-content > form {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    overflow: hidden;
}
.dr-modal-hero {
    position: relative;
    background: linear-gradient(180deg, #f8faf8 0%, #ffffff 100%);
    border-bottom: 1px solid #eef2ee;
    flex-shrink: 0;
}
.dr-modal-hero-accent {
    height: 3px;
    background: linear-gradient(90deg, var(--color-primary) 0%, var(--color-primary) 35%, var(--color-accent) 65%, var(--color-accent) 100%);
}
.dr-modal-hero-inner {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 22px 24px 18px;
}
.dr-modal-hero-icon {
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--color-primary);
    background: #ecfdf5;
    border: 1px solid #c8e6c9;
}
.dr-modal-hero-icon svg { width: 22px; height: 22px; }
.dr-modal-hero-text { flex: 1; min-width: 0; }
.dr-modal-title { margin: 0 0 2px; font-size: 1.15rem; font-weight: 800; color: var(--color-text-primary); letter-spacing: -0.01em; }
.dr-modal-subtitle { margin: 0; font-size: .84rem; color: var(--color-text-muted); line-height: 1.4; }
.dr-modal-close {
    width: 36px; height: 36px; border-radius: 10px; border: 1px solid transparent;
    background: transparent; color: var(--color-text-muted); cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center;
    flex-shrink: 0; transition: background .15s, color .15s, border-color .15s;
}
.dr-modal-close:hover { background: #f3f4f6; color: #111827; border-color: #e5e7eb; }
.dr-modal-close svg { width: 16px; height: 16px; }

.dr-modal-body {
    flex: 1 1 auto; min-height: 0; overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    padding: 22px 24px 8px;
    scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent;
}
.dr-modal-body::-webkit-scrollbar { width: 8px; }
.dr-modal-body::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
.dr-modal-body::-webkit-scrollbar-track { background: transparent; }

.dr-modal-footer {
    flex-shrink: 0; display: flex; justify-content: flex-end; align-items: center;
    gap: 10px; padding: 14px 24px; background: #ffffff;
    border-top: 1px solid #eef2ee;
    box-shadow: 0 -6px 20px -12px rgba(15, 23, 20, 0.12);
}

.dr-form-section { padding: 18px 0; border-bottom: 1px solid #f1f5f4; }
.dr-form-section:last-child { border-bottom: none; padding-bottom: 8px; }
.dr-section-head { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
.dr-section-eyebrow { font-size: .68rem; font-weight: 800; letter-spacing: 0.1em; text-transform: uppercase; color: var(--color-primary); }
.dr-custom-items-head { justify-content: space-between; }
.dr-add-custom-item { padding: 6px 10px; font-size: .76rem; }
.dr-custom-item-row {
    display: grid; grid-template-columns: 2fr 2fr 70px 70px 100px 34px;
    gap: 6px; margin-bottom: 8px; align-items: center;
}
.dr-custom-item-row .dr-input { height: 38px; padding: 4px 10px; font-size: .8rem; border-radius: 10px; }
.dr-custom-item-row .dr-action-btn { height: 34px; font-size: 1rem; }
.dr-section-title-row { margin-bottom: 10px; }
.dr-section-title { margin: 0 0 4px; font-size: .95rem; font-weight: 700; color: var(--color-text-primary); }
.dr-section-desc { margin: 0; font-size: .8rem; color: var(--color-text-muted); line-height: 1.5; max-width: 560px; }

.dr-grid { display: grid; gap: 12px 14px; }
.dr-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.dr-field-full { grid-column: 1 / -1; }
@media (max-width: 640px) { .dr-grid-2 { grid-template-columns: 1fr; } }

.dr-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.dr-field > label { font-size: .78rem; font-weight: 600; color: #374151; letter-spacing: 0.005em; }
.dr-field .req { color: var(--color-danger); font-weight: 700; }
.dr-hint { color: #94a3b8; font-weight: 400; font-size: .72rem; }

.dr-input {
    width: 100%; height: 48px; padding: 0 14px; font-size: .88rem;
    color: #111827; background: #ffffff; border: 1px solid #e5e7eb;
    border-radius: 12px; box-sizing: border-box;
    transition: border-color .15s, box-shadow .15s, background .15s;
    font-family: inherit;
}
.dr-input::placeholder { color: #9ca3af; }
.dr-input:hover { border-color: #d1d5db; }
.dr-input:focus {
    outline: none; border-color: var(--color-primary);
    box-shadow: 0 0 0 4px rgba(27, 94, 32, 0.10);
}
.dr-select {
    appearance: none; padding-right: 38px;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' fill='none' stroke='%236b7280' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'><path d='M3 4.5L6 7.5L9 4.5'/></svg>");
    background-repeat: no-repeat; background-position: right 12px center; background-size: 12px;
}
.dr-textarea { height: auto; min-height: 84px; padding: 12px 14px; resize: vertical; line-height: 1.5; }

.dr-input-icon-wrap { position: relative; }
.dr-input-icon {
    position: absolute; top: 50%; left: 14px; transform: translateY(-50%);
    width: 18px; height: 18px; color: #9ca3af; pointer-events: none;
}
.dr-input-icon-wrap .dr-input,
.dr-input-icon-wrap .dr-combo-input,
.dr-input-icon-wrap .dr-select { padding-left: 42px; }

.dr-combo-wrap { position: relative; }
.dr-combo-dropdown {
    display: none; position: absolute; top: calc(100% + 6px);
    left: 0; right: 0; z-index: 60; max-height: 240px; overflow-y: auto;
    background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px;
    box-shadow: 0 12px 32px -12px rgba(15, 23, 20, 0.2); padding: 6px;
}
.dr-combo-item {
    padding: 9px 12px; font-size: .85rem; color: #1f2937;
    border-radius: 8px; cursor: pointer; transition: background .12s;
}
.dr-combo-item:hover { background: #f0fdf4; color: #166534; }
.dr-combo-empty { padding: 10px 12px; font-size: .82rem; color: #9ca3af; }
.dr-section-head-split { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.dr-cal-link { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid rgba(0,0,0,0.12); border-radius: 999px; background: #fff; font-size: .8rem; font-weight: 600; color: #1f332e; cursor: pointer; }
.dr-cal-link:hover { background: #f3f4f6; }
.dr-cal-overlay { position: fixed; inset: 0; z-index: 4000; display: none; align-items: center; justify-content: center; padding: 16px; background: rgba(15,23,20,0.45); }
.dr-cal-overlay.is-open { display: flex; }
.dr-cal { width: 100%; max-width: 420px; padding: 20px; border-radius: 16px; background: #fff; box-shadow: 0 24px 60px rgba(0,0,0,0.25); }
.dr-cal-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.dr-cal-head h3 { margin: 0; font-size: 1.05rem; font-weight: 700; color: #1f332e; }
.dr-cal-nav { width: 34px; height: 34px; border: 0; border-radius: 50%; background: #f3f4f6; font-size: 1.2rem; cursor: pointer; }
.dr-cal-nav:hover { background: #e5e7eb; }
.dr-cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
.dr-cal-dow { padding: 4px 0; text-align: center; font-size: .7rem; font-weight: 700; color: #9ca3af; }
.dr-cal-day { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 48px; border-radius: 10px; background: #f9fafb; }
.dr-cal-num { font-size: .85rem; font-weight: 600; }
.dr-cal-count { font-size: .65rem; font-variant-numeric: tabular-nums; }
.dr-cal-day.is-loading { opacity: .5; }
.dr-cal-day.is-free { background: #D3F2E1; color: #0E5C38; }
.dr-cal-day.is-some { background: #FFE1A8; color: #7A4600; }
.dr-cal-day.is-full { background: #FBCFD0; color: #9B1C1F; }
.dr-cal-day .dr-cal-count { font-weight: 600; }
.dr-cal-day.is-past { background: #F1F2F4; color: #A1A5AD; }
.dr-cal-day.is-today { box-shadow: inset 0 0 0 2px #b8962e; }
.dr-cal-day.is-selected { box-shadow: inset 0 0 0 3px #1f332e; }
.dr-cal-legend { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 14px; font-size: .75rem; color: #6b7280; }
.dr-cal-legend i { display: inline-block; width: 10px; height: 10px; margin-right: 6px; border-radius: 3px; vertical-align: -1px; }
.dr-cal-legend .is-free { background: #30A46C; }
.dr-cal-legend .is-some { background: #F5A623; }
.dr-cal-legend .is-full { background: #E5484D; }
.dr-cal-foot { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(0,0,0,0.08); font-size: .75rem; color: #6b7280; }
.dr-cal-close { padding: 8px 16px; border: 0; border-radius: 10px; background: #1f332e; color: #fff; font-weight: 600; cursor: pointer; }
/* All rooms | This room */
.dr-cal-mode { display: flex; gap: 2px; margin: 0 0 12px; padding: 3px; border-radius: 999px; background: #f1eee7; }
.dr-cal-mode button { flex: 1; padding: 6px 10px; border: 0; border-radius: 999px; background: transparent; font-size: .8rem; font-weight: 600; color: #6b7280; cursor: pointer; }
.dr-cal-mode button[aria-pressed="true"] { background: #fff; color: #1f332e; box-shadow: 0 1px 2px rgba(0,0,0,0.08); }
.dr-cal-mode button:disabled { opacity: .45; cursor: not-allowed; }
.dr-cal-legend-room, .dr-cal.is-room-mode .dr-cal-legend-all { display: none; }
.dr-cal.is-room-mode .dr-cal-legend-room { display: flex; }
.dr-cal-day { position: relative; min-width: 0; }
.dr-cal-day.is-open { background: #fff; border: 1px solid #e7e2d8; }
.dr-cal-day.is-booked { background: #e6f1fb; color: #0c447c; }
.dr-cal-day.is-booked .dr-cal-count { max-width: 100%; padding: 0 3px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; }
.dr-cal-day.is-range { background: #1b2f2a; color: #fff; border-color: #1b2f2a; }
.dr-cal-day.is-range.is-booked { background: #e6f1fb; color: #0c447c; box-shadow: inset 0 0 0 2px #1b2f2a; } /* a conflict inside your dates stays visible */
.dr-cal-day.is-pick { box-shadow: inset 0 0 0 3px #1b2f2a; }
.dr-cal-day.is-pickable { cursor: pointer; }
.dr-cal-day.is-pickable:hover { border-color: #1b2f2a; }
.dr-cal-day.is-pickable:focus-visible { outline: 2px solid #d6b46d; outline-offset: 1px; }
.dr-cal.is-room-mode .dr-cal-day.is-today { box-shadow: inset 0 0 0 2px #d6b46d; }
.dr-cal-dot { display: none; width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
.dr-cal-legend .is-open { background: #fff; border: 1px solid #d6d1c4; }
.dr-cal-legend .is-booked { background: #b9d5f0; }
.dr-cal-legend .is-range { background: #1b2f2a; }
.dr-cal-msg { min-height: 1em; margin: 10px 0 0; font-size: .78rem; color: #1f332e; }
.dr-cal-msg.is-error { color: #b91c1c; font-weight: 600; }
@media (max-width: 480px) {
    .dr-cal.is-room-mode .dr-cal-day.is-booked .dr-cal-count { display: none; }
    .dr-cal.is-room-mode .dr-cal-day.is-booked .dr-cal-dot { display: block; }
}
.dr-linked-summary { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; margin-top: 12px; }
.dr-linked-summary[hidden] { display: none; }
.dr-linked-group { padding: 12px 14px; border: 1px solid rgba(0,0,0,0.08); border-radius: 12px; background: rgba(0,0,0,0.02); }
.dr-linked-title { margin-bottom: 8px; font-size: .7rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
.dr-linked-row { display: flex; justify-content: space-between; gap: 12px; padding: 3px 0; font-size: .85rem; }
.dr-linked-row span { color: #6b7280; flex-shrink: 0; }
.dr-linked-row strong { font-weight: 600; text-align: right; overflow-wrap: anywhere; }
@media (max-width: 640px) { .dr-linked-summary { grid-template-columns: 1fr; } }

.svc-scope-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 4px; }
.svc-option { display: block; cursor: pointer; margin: 0; }
.svc-option input[type="radio"] { display: none; }
.svc-option-box {
    position: relative; display: flex; flex-direction: column; gap: 4px;
    padding: 16px 14px 14px; border: 1.5px solid #e5e7eb;
    border-radius: 14px; background: #ffffff;
    transition: border-color .15s, background .15s, box-shadow .15s, transform .12s;
    height: 100%; box-sizing: border-box;
}
.svc-option-box:hover { border-color: #d1d5db; background: #fafcfa; }
.svc-option input[type="radio"]:checked + .svc-option-box {
    border-color: var(--color-accent); background: #fffdf5;
    box-shadow: 0 0 0 3px rgba(201, 162, 39, 0.15), 0 4px 16px -6px rgba(201, 162, 39, 0.25);
}
.svc-option-icon {
    width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center;
    border-radius: 10px; color: var(--color-primary); background: #ecfdf5;
    border: 1px solid #c8e6c9; margin-bottom: 4px;
}
.svc-option-icon svg { width: 18px; height: 18px; }
.svc-option input[type="radio"]:checked + .svc-option-box .svc-option-icon {
    color: #8a6d1a; background: #fdf6e3; border-color: #f0e0b8;
}
.svc-option-title { font-size: .86rem; font-weight: 700; color: var(--color-text-primary); }
.svc-option-desc { font-size: .74rem; color: var(--color-text-muted); line-height: 1.4; }
.svc-option-check {
    position: absolute; top: 10px; right: 10px; width: 20px; height: 20px;
    border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
    background: var(--color-accent); color: #ffffff; opacity: 0; transform: scale(0.6);
    transition: opacity .15s, transform .15s;
}
.svc-option-check svg { width: 12px; height: 12px; }
.svc-option input[type="radio"]:checked + .svc-option-box .svc-option-check { opacity: 1; transform: scale(1); }
@media (max-width: 640px) { .svc-scope-grid { grid-template-columns: 1fr; } }

/* Registration type: Full Service / Chapel Only */
.dr-regtype-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.dr-regtype-option { position: relative; display: block; cursor: pointer; margin: 0; }
.dr-regtype-option input[type="radio"] { position: absolute; opacity: 0; pointer-events: none; }
.dr-regtype-box {
    display: flex; align-items: center; gap: 14px; height: 100%; box-sizing: border-box;
    padding: 18px 16px; border: 1.5px solid #e5e7eb; border-radius: 14px; background: #ffffff;
    transition: border-color .15s, background .15s, box-shadow .15s;
}
.dr-regtype-box:hover { border-color: #d1d5db; background: #fafcfa; }
.dr-regtype-icon {
    width: 42px; height: 42px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center;
    border-radius: 12px; color: var(--color-primary); background: #ecfdf5; border: 1px solid #c8e6c9;
}
.dr-regtype-icon svg { width: 20px; height: 20px; }
.dr-regtype-text { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.dr-regtype-title { font-size: .92rem; font-weight: 700; color: var(--color-text-primary); }
.dr-regtype-desc { font-size: .76rem; color: var(--color-text-muted); line-height: 1.4; }
.dr-regtype-option input[type="radio"]:checked + .dr-regtype-box {
    background: #1b2b26; border-color: #1b2b26;
    box-shadow: 0 6px 18px -8px rgba(27, 43, 38, 0.55);
}
.dr-regtype-option input[type="radio"]:checked + .dr-regtype-box .dr-regtype-title,
.dr-regtype-option input[type="radio"]:checked + .dr-regtype-box .dr-regtype-desc { color: #ffffff; }
.dr-regtype-option input[type="radio"]:checked + .dr-regtype-box .dr-regtype-icon {
    color: #ffffff; background: rgba(255, 255, 255, 0.12); border-color: rgba(255, 255, 255, 0.2);
}
.dr-regtype-option input[type="radio"]:focus-visible + .dr-regtype-box { box-shadow: 0 0 0 4px rgba(27, 94, 32, 0.18); }
@media (max-width: 480px) { .dr-regtype-grid { grid-template-columns: 1fr; } }

/* Show only the sections that belong to the selected registration type */
.dr-modal.is-chapel-only [data-registration-mode="full_service"],
.dr-modal:not(.is-chapel-only) [data-registration-mode="chapel_only"],
.dr-modal.is-chapel-only .dr-full-label,
.dr-modal:not(.is-chapel-only) .dr-co-label { display: none !important; }

.dr-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.dr-grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.dr-grid-spaced { margin-top: 12px; }
.dr-co-slot { display: contents; }
@media (max-width: 800px) { .dr-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 640px) { .dr-grid-3, .dr-grid-4 { grid-template-columns: 1fr; } }

.dr-badge-chapel-only {
    display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px;
    font-size: .66rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; vertical-align: middle;
    color: #8a6d1a; background: #fdf6e3; border: 1px solid #f0e0b8;
}
.dr-badge-needs-details {
    display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px;
    font-size: .66rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; vertical-align: middle;
    color: var(--color-accent-ink); background: rgba(201,162,39,.15); border: 1px solid rgba(201,162,39,.35);
}
/* Progress overview */
.dr-row-clickable { cursor: pointer; }
.dr-row-clickable:hover td { background: var(--color-neutral-soft); }
.dr-row-clickable:focus-visible { outline: none; box-shadow: inset 0 0 0 2px var(--color-focus-ring); }
.dr-progress { display: inline-flex; align-items: center; gap: 8px; }
.dr-dots { display: inline-flex; gap: 4px; }
.dr-dot { width: 8px; height: 8px; border-radius: 50%; border: 1.5px solid var(--color-text-muted); }
.dr-dot.is-done { background: var(--color-success); border-color: var(--color-success); }
.dr-progress-count { font-size: .78rem; font-weight: 600; color: var(--color-text-secondary); }
.dr-next { margin-top: 4px; font-size: .74rem; color: var(--color-text-secondary); max-width: 220px; }
.dr-next-done { color: var(--color-success); font-weight: 600; }
.dr-pay-badge {
    display: inline-flex; align-items: center; margin-top: 4px; padding: 2px 9px; border-radius: 999px;
    font-size: .72rem; font-weight: 600; white-space: nowrap; text-decoration: none; border: 1px solid transparent;
}
.dr-pay-paid { color: var(--color-success); background: var(--color-success-soft); border-color: rgba(48,164,108,.28); }
.dr-pay-partial { color: var(--color-accent-ink); background: rgba(201,162,39,.15); border-color: rgba(201,162,39,.35); }
.dr-pay-unpaid { color: var(--color-danger-ink); background: var(--color-danger-soft); border-color: rgba(229,72,77,.28); }
.dr-pay-none { color: var(--color-text-secondary); background: var(--color-neutral-soft); }
.dr-status-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.dr-chip {
    padding: 5px 12px; border-radius: 999px; font-size: .78rem; font-weight: 500; cursor: pointer;
    color: var(--color-text-secondary); background: var(--color-surface); border: 1px solid var(--color-border);
}
.dr-chip[aria-pressed="true"] { color: var(--color-primary); background: var(--color-primary-soft); border-color: var(--color-primary); }
.dr-chip:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--color-focus-ring); }
/* Progress overview modal (same dr-modal shell as the Add/Edit and Pick-up Registry modals) */
.dr-ov-content { max-width: 880px; }
.dr-ov-progress-head { display: flex; justify-content: space-between; font-size: .78rem; color: var(--color-text-secondary); margin-bottom: 6px; }
.dr-ov-progress-head strong { color: var(--color-text-primary); }
.dr-ov-bar { height: 8px; border-radius: 999px; background: var(--color-neutral-soft); overflow: hidden; }
.dr-ov-bar span { display: block; height: 100%; border-radius: inherit; background: var(--color-success); transition: width .3s ease; }
.dr-ov-next {
    display: flex; flex-direction: column; gap: 2px; margin: 14px 0 16px; padding: 10px 14px; border-radius: 12px;
    background: rgba(201,162,39,.12); border: 1px solid rgba(201,162,39,.35); color: var(--color-accent-ink);
}
.dr-ov-next.is-overdue { background: var(--color-danger-soft); border-color: rgba(229,72,77,.28); color: var(--color-danger-ink); }
.dr-ov-next.is-done { background: var(--color-success-soft); border-color: rgba(48,164,108,.28); color: var(--color-success); }
.dr-ov-next-label { font-size: .66rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; opacity: .8; }
.dr-ov-grid { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 14px; align-items: start; }
.dr-ov-side { display: grid; gap: 14px; }
.dr-ov-card { margin: 0; }
.dr-ov-card h4 { margin: 14px 0 6px; font-size: .68rem; letter-spacing: .06em; text-transform: uppercase; color: var(--color-text-muted); }
.dr-steps { list-style: none; margin: 0; padding: 0; display: grid; gap: 2px; }
.dr-step { display: grid; grid-template-columns: 22px 1fr; gap: 8px; padding: 8px 6px; border-radius: 8px; }
.dr-step:not(.is-done) { background: var(--color-neutral-soft); }
.dr-step-icon { font-weight: 700; color: var(--color-text-muted); line-height: 1.4; }
.dr-step.is-done .dr-step-icon { color: var(--color-success); }
.dr-step-label { font-weight: 600; font-size: .86rem; color: var(--color-text-primary); }
.dr-step-detail { font-size: .76rem; color: var(--color-text-secondary); }
.dr-step-action { margin-top: 6px; }
@media (max-width: 760px) {
    .dr-ov-grid { grid-template-columns: 1fr; }
}
.dr-pay-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.dr-pay-grid div { padding: 8px 10px; border-radius: 10px; background: var(--color-neutral-soft); font-size: .72rem; color: var(--color-text-muted); }
.dr-pay-grid strong { display: block; font-size: .9rem; color: var(--color-text-primary); }
.dr-drawer-list { margin: 0; padding-left: 18px; font-size: .82rem; color: var(--color-text-secondary); }
.dr-next-overdue { color: var(--color-danger-ink); font-weight: 600; }
.dr-equip-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.dr-equip-list li { padding: 8px 10px; border: 1px solid var(--color-border); border-radius: 10px; }
.dr-equip-top { display: flex; justify-content: space-between; gap: 8px; font-size: .85rem; font-weight: 600; color: var(--color-text-primary); }
.dr-equip-pill { padding: 1px 8px; border-radius: 999px; font-size: .68rem; font-weight: 600; white-space: nowrap; }
.dr-equip-reserved { color: var(--color-text-secondary); background: var(--color-neutral-soft); }
.dr-equip-delivered { color: var(--color-accent-ink); background: rgba(201,162,39,.15); }
.dr-equip-retrieved { color: var(--color-success); background: var(--color-success-soft); }
.dr-equip-missing { color: var(--color-danger-ink); background: var(--color-danger-soft); }
.dr-equip-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
@media (max-width: 640px) {
    .dr-next { max-width: none; }
}
.dr-chip-chapel {
    display: inline-flex; align-items: center; margin-top: 4px; padding: 2px 9px; border-radius: 999px;
    font-size: .72rem; font-weight: 600; white-space: nowrap; text-decoration: none;
    color: var(--color-primary); background: rgba(31,51,46,.08);
}
.dr-chip-chapel:hover { background: rgba(31,51,46,.14); }
.dr-billing-footer { margin-right: auto; font-size: .82rem; font-weight: 600; color: #3A3A3C; }
.dr-billing-footer a { color: var(--color-accent-ink); font-weight: 700; }
.dr-billing-footer[hidden] { display: none; }
.dr-chapel-status { margin: 6px 0 0; font-size: .78rem; }
.dr-chapel-status.is-ok { color: #1C6B45; }
.dr-chapel-status.is-error { color: #C62D33; }
.dr-chapel-status button { padding: 0; border: none; background: none; font: inherit; font-weight: 700; color: var(--color-accent-ink); text-decoration: underline; cursor: pointer; }
/* Holding room option under the chapel picker. */
.dr-hold-box { margin: 8px 0 0; padding: 10px 12px; border: 1px solid #E8D9A8; border-radius: 10px; background: #FFF8E6; font-size: .8rem; }
.dr-hold-box p { margin: 0 0 6px; }
.dr-hold-box label { display: block; margin: 0 0 8px; font-weight: 600; }
.dr-hold-problem { color: #C62D33; }
.dr-hold-warning { color: #8A4B00; font-weight: 600; }
.dr-hold-badge { display: inline-block; padding: 1px 7px; border-radius: 999px; font-size: .7rem; font-weight: 700; }
.dr-hold-badge.is-final { background: #1C6B45; color: #fff; }
.dr-hold-badge.is-tentative { background: #fff; color: #8A6D0B; border: 1px solid #C9A227; }
.dr-hold-btn { min-height: 32px; padding: 0 12px; border-radius: 8px; border: 1px solid #C9A227; background: #fff; font-weight: 700; cursor: pointer; }
.dr-hold-btn:disabled { background: #1C6B45; border-color: #1C6B45; color: #fff; cursor: default; }
.dr-chapel-summary { margin: 10px 0 0; padding: 10px 12px; border-radius: 10px; font-size: .85rem; font-weight: 600; color: var(--color-primary); background: rgba(31,51,46,.06); }
.dr-chapel-summary[hidden], .dr-chapel-status[hidden] { display: none; }
.dr-booking-toast {
    position: fixed; right: 24px; bottom: 24px; z-index: 5000; max-width: min(92vw, 460px);
    display: flex; align-items: center; gap: 14px; padding: 14px 16px; border-radius: 14px;
    background: var(--color-primary); color: #fff; font-size: .9rem; box-shadow: 0 12px 32px rgba(0,0,0,.22);
}
.dr-booking-toast a { color: var(--color-accent-soft); font-weight: 700; white-space: nowrap; }
.dr-booking-toast button { margin-left: auto; padding: 0 4px; border: none; background: none; color: rgba(255,255,255,.7); font-size: 1.2rem; cursor: pointer; }
.dr-transfer-banner {
    margin: 0 0 16px; padding: 12px 14px; border-radius: 12px; font-size: .85rem; line-height: 1.5;
    color: #6B5208; background: rgba(201,162,39,.14); border: 1px solid rgba(201,162,39,.4);
}
.dr-transfer-banner strong { display: block; color: var(--color-accent-ink); }
.dr-transfer-banner[hidden] { display: none; }
.dr-field-missing { border-color: var(--color-accent) !important; box-shadow: 0 0 0 3px rgba(201,162,39,.22) !important; background: #FFFCF2 !important; }
/* Filled in from the room calendar: a brief soft gold highlight. */
.dr-field-prefilled { border-color: #d6b46d !important; background: #fbf3df !important; box-shadow: 0 0 0 3px rgba(214,180,109,.25) !important; transition: background .6s ease, box-shadow .6s ease; }
.dr-input-readonly, .dr-input-readonly:hover { background: #f3f4f6; color: #4b5563; border-color: #e5e7eb; cursor: default; }
.dr-note-info {
    margin: 14px 0 0; padding: 10px 14px; border-radius: 12px; font-size: .8rem; line-height: 1.5;
    color: var(--color-primary); background: #ecfdf5; border: 1px solid #c8e6c9;
}
.dr-note-muted {
    margin: 10px 0 0; padding: 10px 14px; border-radius: 12px; font-size: .8rem; line-height: 1.5;
    color: #64748b; background: #f8fafc; border: 1px dashed #cbd5e1;
}
/* Chapel Only equipment (automatic set) */
.dr-co-eq-auto { padding: 3px 10px; border-radius: 999px; background: #e3f2e6; color: #1f6b3a; font-size: .72rem; font-weight: 600; letter-spacing: 0; text-transform: none; white-space: nowrap; }
.dr-co-eq-none { font-size: .8rem; }
.dr-co-eq-none a { font-weight: 600; color: var(--color-primary); }
.dr-co-eq-hint { margin-top: 0; }
.dr-co-eq-card { border: 1px solid #e7e2d8; border-radius: 12px; background: #fff; overflow: hidden; }
.dr-co-eq-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; background: #faf9f6; border-bottom: 1px solid #e7e2d8; font-size: .85rem; color: #1b2f2a; }
.dr-co-eq-code { margin-left: 4px; font-size: .75rem; color: #8a9591; }
.dr-co-eq-items { margin: 0; padding: 4px 0; list-style: none; }
.dr-co-eq-items li { display: flex; align-items: center; gap: 8px; padding: 6px 14px; font-size: .82rem; color: #2f3d37; }
.dr-co-eq-check { color: #1f6b3a; font-weight: 700; }
.dr-co-eq-stock { margin-left: auto; padding: 2px 9px; border-radius: 999px; font-size: .72rem; font-weight: 600; white-space: nowrap; }
.dr-co-eq-stock.is-ok { background: #e3f2e6; color: #1f6b3a; }
.dr-co-eq-stock.is-short { background: #fbefd7; color: #854f0b; }
.dr-co-eq-empty { color: #8a9591; }
.dr-co-eq-list { margin: 0; padding: 6px 10px; list-style: none; border-bottom: 1px solid #e7e2d8; background: #fff; }
.dr-co-eq-list[hidden] { display: none; }
.dr-co-eq-option { width: 100%; padding: 6px 8px; border: 0; border-radius: 8px; background: none; text-align: left; font: inherit; font-size: .82rem; color: #1b2f2a; cursor: pointer; }
.dr-co-eq-option:hover, .dr-co-eq-option.is-current { background: #f4f1ea; }
.dr-co-eq-option span { color: #8a9591; }
.dr-co-eq-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 6px; }
.dr-co-eq-meta { margin: 6px 0 0; font-size: .78rem; color: #6e7a74; }
.dr-co-eq-foot .dr-co-eq-meta { margin: 0; }
.dr-co-eq-link { padding: 0; border: 0; background: none; font: inherit; font-size: .8rem; font-weight: 600; color: #8a6a24; text-decoration: underline; cursor: pointer; }
.dr-co-eq-link.is-danger { color: #b42318; }
.dr-co-eq-link:focus-visible, .dr-co-eq-option:focus-visible { outline: 2px solid #d6b46d; outline-offset: 2px; }
.dr-co-eq-optout { margin: 0; padding: 10px 14px; border: 1px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; font-size: .8rem; color: #64748b; }
.dr-co-eq-flow { margin: 10px 0 0; padding: 8px 12px; border-radius: 10px; background: #ecfdf5; border: 1px solid #c8e6c9; font-size: .78rem; color: #1f6b3a; line-height: 1.5; }
.dr-availability { margin: 10px 0 0; font-size: .8rem; font-weight: 600; color: #64748b; }
.dr-availability.is-ok { color: #166534; }
.dr-availability.is-conflict { color: #b91c1c; }
/* Chapel Only live result box */
.dr-availability[hidden] { display: none; }
.dr-co-result { padding: 10px 12px; border: 1px solid #e7e2d8; border-radius: 10px; background: #faf9f6; }
.dr-co-result p { margin: 0; }
.dr-co-result.is-ok { border-color: #bfe3cc; background: #eef8f1; }
.dr-co-result.is-conflict { border-color: #f3c7c7; background: #fdf2f2; }
.dr-co-result.is-info { font-weight: 500; }
.dr-co-result.is-error { color: #b91c1c; }
.dr-co-next { margin-top: 8px; padding: 6px 12px; border: 1px solid #1b2f2a; border-radius: 999px; background: #1b2f2a; color: #fff; font-size: .78rem; font-weight: 600; cursor: pointer; }
.dr-co-next:hover { background: #26413a; }
.dr-co-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 8px; font-weight: 500; color: #475569; }
.dr-co-chip { padding: 4px 10px; border: 1px solid #bfe3cc; border-radius: 999px; background: #fff; color: #166534; font-size: .75rem; font-weight: 600; cursor: pointer; }
.dr-co-chip:hover { background: #eef8f1; }
.dr-co-next:focus-visible, .dr-co-chip:focus-visible { outline: 2px solid #d6b46d; outline-offset: 2px; }
.dr-co-helper { font-weight: 400; color: #8a9591; font-size: .78em; }
.dr-co-helper[hidden] { display: none; }

/* Chapel Only manual equipment */
.dr-manual-equipment-picker { display: grid; grid-template-columns: minmax(0, 1fr) 90px auto; gap: 8px; margin-top: 4px; }
.dr-manual-equipment-row {
    display: grid; grid-template-columns: minmax(0, 1fr) 90px 34px; gap: 8px; align-items: center;
    margin-top: 8px; padding: 8px 8px 8px 14px; border: 1px solid #eef2ee; border-radius: 12px; font-size: .86rem;
}
.dr-manual-equipment-row .dr-input { height: 38px; padding: 4px 10px; border-radius: 10px; }
.dr-manual-equipment-row .dr-action-btn { height: 34px; font-size: 1rem; }
@media (max-width: 640px) { .dr-manual-equipment-picker { grid-template-columns: 1fr 90px; } .dr-manual-equipment-add { grid-column: 1 / -1; } }

/* Chapel cost summary */
.dr-chapel-summary {
    margin-top: 14px; padding: 12px 16px;
    background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px;
    display: flex; flex-direction: column; gap: 6px;
}
.dr-chapel-summary-row {
    display: flex; justify-content: space-between; align-items: center;
    font-size: .84rem; color: #374151;
}
.dr-chapel-summary-row strong { color: var(--color-text-primary); font-weight: 700; }
.dr-chapel-summary-total {
    padding-top: 8px; border-top: 1px dashed #fde68a;
    font-size: .92rem; font-weight: 700; color: #8a6d1a;
}
.dr-chapel-summary-total strong { color: #8a6d1a; font-size: 1rem; }

.dr-package-equipment-grid {
    margin-top: 8px;
}
.dr-package-equipment-list {
    margin: 0;
    padding-left: 22px;
    color: #1f2937;
    font-size: .88rem;
    line-height: 1.6;
}
.dr-package-equipment-item {
    padding: 2px 0;
    overflow-wrap: anywhere;
    word-wrap: break-word;
}
.dr-package-equipment-name {
    font-weight: 600;
}
.dr-equipment-empty {
    margin-top: 12px; padding: 16px 18px; background: #f8fafc;
    border: 1px dashed #cbd5e1; border-radius: 12px;
    font-size: .83rem; color: #64748b; text-align: center; line-height: 1.5;
}

.checklist-grid {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 8px 12px; margin-top: 4px;
}
.chk {
    display: flex; align-items: center; gap: 6px; padding: 6px 8px;
    background: #ffffff; border: 1px solid #e5e7eb; border-radius: 10px;
    font-size: .78rem; color: #374151; cursor: pointer;
    transition: border-color .15s, background .15s, box-shadow .15s; margin: 0;
    min-height: 34px;
}
.chk:hover { border-color: #c8e6c9; background: #f8fdf9; box-shadow: 0 1px 6px -8px rgba(29, 50, 45, 0.18); }
.checklist-grid .chk input[type="checkbox"],
.dr-modal .checklist-grid .chk input[type="checkbox"] {
    appearance: none !important; width: 15px !important; height: 15px !important; min-width: 15px !important; min-height: 15px !important;
    border-radius: 4px; border: 1.5px solid #cbd5e1; background: #fff; cursor: pointer;
    position: relative; flex-shrink: 0; margin: 0 !important; padding: 0 !important; transition: background .15s, border-color .15s, box-shadow .15s;
    box-shadow: inset 0 1px 2px rgba(15, 23, 20, 0.04);
}
.checklist-grid .chk input[type="checkbox"]:checked,
.dr-modal .checklist-grid .chk input[type="checkbox"]:checked {
    background: var(--color-primary); border-color: var(--color-primary); box-shadow: 0 0 0 2px rgba(27, 94, 32, 0.06);
}
.checklist-grid .chk input[type="checkbox"]:checked::after,
.dr-modal .checklist-grid .chk input[type="checkbox"]:checked::after {
    content: ''; position: absolute; left: 4px; top: 0px; width: 4px; height: 8px;
    border: solid #fff; border-width: 0 2px 2px 0; transform: rotate(45deg);
}
.checklist-grid .chk input[type="checkbox"]:disabled { cursor: not-allowed; opacity: .5; }
.checklist-grid .chk:has(input[type="checkbox"]:disabled) { cursor: not-allowed; color: #94a3b8; background: #f8fafc; }
.dr-embalming-gate {
    margin: 10px 0 0; padding: 10px 12px; border: 1px solid #fecaca;
    border-radius: 10px; background: #fef2f2; color: var(--color-danger-ink);
    font-size: .82rem; font-weight: 600;
}
.dr-embalming-gate[hidden] { display: none; }

.dr-footer-btn {
    height: 44px; padding: 0 20px; border-radius: 12px;
    font-size: .86rem; font-weight: 700; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px;
    transition: background .15s, color .15s, border-color .15s, transform .08s;
    font-family: inherit; border: 1px solid transparent;
}
.dr-footer-btn:active { transform: scale(0.985); }
.dr-footer-btn svg { width: 16px; height: 16px; }
.dr-footer-btn-ghost { background: #ffffff; color: #374151; border-color: #e5e7eb; }
.dr-footer-btn-ghost:hover { background: #f9fafb; border-color: #d1d5db; }
.dr-footer-btn-primary { background: var(--color-primary); color: #ffffff; box-shadow: 0 6px 16px -8px rgba(27, 94, 32, 0.6); }
.dr-footer-btn-primary:hover { background: #124416; }

@media (max-width: 720px) {
    .dr-modal-content { max-width: 100%; border-radius: 18px; margin: 8px; max-height: 94vh; }
    .dr-modal-body { padding: 18px 16px 8px; }
    .dr-modal-hero-inner { padding: 18px 16px 14px; }
    .dr-modal-footer { padding: 12px 16px; }
    .dr-modal-title { font-size: 1.05rem; }
}

/* Buttons and helpers still used inside the Add / Edit modals */
.dr-btn { border: none; border-radius: 10px; padding: 10px 18px; font-size: .82rem; font-weight: 700; cursor: pointer; letter-spacing: 0.01em; transition: all 0.15s ease; }
.dr-btn:hover { transform: translateY(-1px); }
.dr-btn-light { background: #f3f4f6; color: #374151; border: 1px solid #d1d5db; }
.dr-sub { color: #64748b; font-size: .74rem; margin-top: 2px; }
.dr-action-btn { border: none; border-radius: 6px; font-size: .76rem; padding: 5px 9px; cursor: pointer; }
.dr-action-btn.delete { background: #fef2f2; color: #b91c1c; }

@media (max-width: 640px) {
    .dr-custom-item-row { grid-template-columns: 1fr; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
