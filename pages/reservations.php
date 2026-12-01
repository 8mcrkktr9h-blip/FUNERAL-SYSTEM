<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';
require_once __DIR__ . '/../classes/Service.php';
require_once __DIR__ . '/../classes/DeceasedRegistry.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/pickup_contract_schema.php';
require_once __DIR__ . '/../classes/BillingService.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

ensurePickupContractSchema(Database::getInstance()->getConnection());

$reservation = new Reservation();
$service = new Service();

// Get current month and year
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : date('n');
$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');

// Get reservations for the month
$monthReservations = $reservation->getByMonth($currentYear, $currentMonth);
if (!is_array($monthReservations)) {
    $monthReservations = [];
}

// "Relationship to the Deceased" dropdown (add and edit forms).
$relationshipOptions = '<option value="">Select relationship</option>';
foreach (['Spouse', 'Son', 'Daughter', 'Father', 'Mother', 'Brother', 'Sister', 'Grandchild', 'Grandparent',
          'Nephew', 'Niece', 'Uncle', 'Aunt', 'Cousin', 'In-law', 'Relative', 'Friend', 'Guardian', 'Other'] as $relationship) {
    $relationshipOptions .= '<option value="' . $relationship . '">' . $relationship . '</option>';
}

// Get service types for filter
$serviceTypes = $service->getAll();
if (!is_array($serviceTypes)) {
    $serviceTypes = [];
}

// Fetch ALL reservations from database
$allReservations = $reservation->getAll([]);
if (!is_array($allReservations)) {
    $allReservations = [];
}

require_once __DIR__ . '/../config/database.php';
$transactionRecords = [];
$registeredReservationIds = [];
$db = Database::getInstance()->getConnection();

// ── Pick-up contracts: fee state per reservation + resolved fees for the Transaction Record ──
$pickupSettings = getPickupContractSettings($db);
$pickupContracts = [];
$contractRows = $db->query("
    SELECT pc.reservation_id, pc.fee_status, pc.picked_up, pc.retrieval_fee, pc.fee_resolved_at,
           pc.fee_note, pc.billing_id, r.deceased_name, r.family_name, rb.full_name AS resolved_by_name
    FROM pickup_contracts pc
    INNER JOIN reservations r ON r.id = pc.reservation_id
    LEFT JOIN staff rb ON rb.id = pc.fee_resolved_by
    ORDER BY pc.fee_resolved_at DESC, pc.id DESC
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($contractRows as $contractRow) {
    $pickupContracts[(int)$contractRow['reservation_id']] = [
        'fee_status' => $contractRow['fee_status'],
        'picked_up' => (int)$contractRow['picked_up'] === 1,
        'fee' => (float)$contractRow['retrieval_fee'],
        'deceased' => trim((string)$contractRow['deceased_name']) ?: (string)$contractRow['family_name'],
    ];
}
// Billing chip per reservation ("Balance ₱…" / "Paid"), one query.
$billingChips = (new BillingService($db))->chipsByReservation();

// Every card field for the pending list in ONE query (no per-row lookups).
$reservationCards = [];
foreach ($db->query(reservationCardSelect() . " WHERE LOWER(COALESCE(r.status, '')) = 'pending'")->fetchAll(PDO::FETCH_ASSOC) as $cardRow) {
    $reservationCards[(int)$cardRow['id']] = $cardRow;
}

// ── Pick-up Outcomes (Transaction Record): resolved contracts only, one query ──
$outcomeLabels = [
    'waived'  => 'Proceeded with Package',
    'charged' => 'Retrieval Only',
    'none'    => 'Cancelled – No Fee',
];
$outcomeCards = [];
$outcomeCounts = ['all' => 0, 'waived' => 0, 'charged' => 0, 'none' => 0];
$outcomeTotals = ['charged' => 0.0, 'collected' => 0.0, 'unpaid' => 0.0];
$outcomeRows = $db->query(reservationCardSelect(
    ", pc.registry_id, b.payment_status AS billing_status, b.amount_paid AS billing_paid, b.balance AS billing_balance",
    "LEFT JOIN billing_transactions b ON b.id = pc.billing_id"
) . "
    WHERE pc.fee_status IN ('waived', 'charged', 'none')
    ORDER BY pc.fee_resolved_at DESC, pc.id DESC
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($outcomeRows as $outcomeRow) {
    $key = $outcomeRow['fee_status'];
    $outcomeCounts['all']++;
    $outcomeCounts[$key]++;
    if ($key === 'charged') {
        $fee = (float)$outcomeRow['retrieval_fee'];
        $outcomeTotals['charged'] += $fee;
        // Partial payments count toward Collected; with no linked bill the whole fee is unpaid.
        $outcomeTotals['collected'] += $outcomeRow['billing_id'] ? (float)$outcomeRow['billing_paid'] : 0.0;
        $outcomeTotals['unpaid']    += $outcomeRow['billing_id'] ? max(0.0, (float)$outcomeRow['billing_balance']) : $fee;
    }
    $outcomeCards[] = $outcomeRow;
}

/** Per-category badge, field replacements and extra fields for a Pick-up Outcomes card. */
function pickupOutcomeConfig(array $row, array $labels) {
    $key = $row['fee_status'];
    $resolvedOn = $row['fee_resolved_at'] ? date('M j, Y · g:i A', strtotime($row['fee_resolved_at'])) : null;
    $cancelReason = trim((string)($row['cancel_reason'] ?? '')) ?: null;
    $notes = trim((string)($row['additional_notes'] ?? '')) ?: null;
    $config = [
        'key' => $key,
        'label' => $labels[$key],
        // Cancel reason gets its own field here, so Remarks only carries the reservation notes.
        'replace' => ['Remarks' => ['value' => $notes]],
        'append' => [],
        'fee_badge' => null,
    ];
    // Outcome cards have no action bar, so the signed date links to the contract itself.
    if (!empty($row['contract_id']) && !empty($row['agreed_at'])) {
        $config['replace']['Contract signed'] = [
            'value' => date('M j, Y · g:i A', strtotime($row['agreed_at'])),
            'href' => 'pickup_contract_print.php?reservation_id=' . (int)$row['id'],
            'new_tab' => true,
        ];
    }

    if ($key === 'waived') {
        $config['fee_badge'] = ['class' => 'res-card-fee-waived', 'text' => 'Fee waived'];
        $config['replace']['Retrieval fee'] = ['value' => 'Waived', 'strike' => formatPeso($row['retrieval_fee'])];
        $config['append'][] = $row['registry_id']
            ? ['label' => 'Registry', 'value' => 'View in Registry', 'href' => 'deceased_registry.php?reservation_id=' . (int)$row['id']]
            : ['label' => 'Registry', 'value' => null];
    } elseif ($key === 'charged') {
        $paid = strcasecmp((string)($row['billing_status'] ?? ''), 'Paid') === 0;
        $config['fee_badge'] = ['class' => 'res-card-fee-charged', 'text' => 'Fee charged'];
        $config['replace']['Retrieval fee'] = ['value' => formatPeso($row['retrieval_fee']) . ' · ' . ($paid ? 'Paid' : 'Unpaid'), 'bold' => true];
        $config['append'][] = ['label' => 'Cancel reason', 'value' => $cancelReason];
        $config['append'][] = $row['billing_id']
            ? ['label' => 'Billing', 'value' => 'SOA-' . str_pad((string)(int)$row['billing_id'], 6, '0', STR_PAD_LEFT), 'href' => 'billing.php?soa=' . (int)$row['billing_id']]
            : ['label' => 'Billing', 'value' => null];
    } else {
        $config['replace']['Retrieval fee'] = ['value' => formatPeso(0) . ' · Not picked up', 'bold' => true];
        $config['append'][] = ['label' => 'Cancel reason', 'value' => $cancelReason];
    }

    $config['append'][] = ['label' => 'Resolved on', 'value' => $resolvedOn];
    $config['append'][] = ['label' => 'Resolved by', 'value' => trim((string)($row['resolved_by_name'] ?? '')) ?: null];
    return $config;
}

/**
 * One reservation card. $actions = false renders a read-only card; $outcome (from pickupOutcomeConfig)
 * swaps the badges and fields for the Pick-up Outcomes section.
 */
function renderReservationCard(array $row, $canManage, $canResolve, $actions = true, array $outcome = null) {
    global $billingChips;
    $id = (int)$row['id'];
    $name = reservationCardName($row);
    $status = strtolower((string)($row['status'] ?? 'pending'));
    $feeStatus = (string)($row['fee_status'] ?? '');
    $hasContract = !empty($row['contract_id']);
    $pickedUp = (int)($row['picked_up'] ?? 0) === 1;
    $isFinal = in_array($status, ['cancelled', 'completed'], true);
    $feeBadges = ['pending' => 'Fee pending', 'charged' => 'Fee charged', 'waived' => 'Fee waived'];
    ?>
    <article class="res-card-item"<?php if ($outcome): ?> data-outcome="<?php echo htmlspecialchars($outcome['key']); ?>"<?php endif; ?> <?php if ($actions): ?>onclick="openReservationDetails(<?php echo $id; ?>)"<?php endif; ?>>
        <header class="res-card-head">
            <div class="res-card-who">
                <div class="res-card-avatar" aria-hidden="true"><?php echo htmlspecialchars(reservationCardInitials($row)); ?></div>
                <div class="res-card-titles">
                    <h4 class="res-card-name<?php echo $name === '' ? ' res-card-name-empty' : ''; ?>"><?php echo htmlspecialchars($name !== '' ? $name : 'Unnamed deceased'); ?></h4>
                    <div class="res-card-sub">Reservation #<?php echo $id; ?> · Created <?php echo $row['created_at'] ? htmlspecialchars(date('M j, Y', strtotime($row['created_at']))) : '—'; ?></div>
                </div>
            </div>
            <div class="res-card-badges">
                <?php if ($outcome): ?>
                <span class="res-card-badge res-card-outcome-<?php echo htmlspecialchars($outcome['key']); ?>"><?php echo htmlspecialchars($outcome['label']); ?></span>
                <?php if ($outcome['fee_badge']): ?>
                    <span class="res-card-badge <?php echo $outcome['fee_badge']['class']; ?>"><?php echo htmlspecialchars($outcome['fee_badge']['text']); ?></span>
                <?php endif; ?>
                <?php else: ?>
                <span class="res-card-badge res-card-status-<?php echo htmlspecialchars($status); ?>"><?php echo htmlspecialchars(strtoupper($status)); ?></span>
                <?php if (isset($feeBadges[$feeStatus])): ?>
                    <span class="res-card-badge res-card-fee-<?php echo htmlspecialchars($feeStatus); ?>"><?php echo $feeBadges[$feeStatus]; ?></span>
                <?php endif; ?>
                <?php if ($hasContract): ?>
                    <span class="res-card-badge <?php echo $pickedUp ? 'res-card-picked' : 'res-card-not-picked'; ?>"><?php echo $pickedUp ? 'Picked up' : 'Not yet picked up'; ?></span>
                <?php endif; ?>
                <?php endif; ?>
                <?php echo BillingService::chipHtml($billingChips[$id] ?? null); ?>
            </div>
        </header>

        <?php
        if ($outcome) {
            renderReservationCardGrid($row, $outcome['replace'], $outcome['append']);
        } else {
            renderReservationCardGrid($row);
        }
        ?>

        <?php if ($actions && $hasContract): ?>
        <div class="res-card-actions" onclick="event.stopPropagation()">
            <a class="res-card-action<?php echo permHide('reservations', 'print'); ?>" href="pickup_contract_print.php?reservation_id=<?php echo $id; ?>" target="_blank" rel="noopener">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                View Contract
            </a>
            <?php if (!$isFinal && $feeStatus === 'pending'): ?>
                <?php if ($canResolve && $pickedUp && canBtn('reservations', 'edit')): ?>
                    <button type="button" class="res-card-action res-card-action-green" onclick="openContinueDialog(<?php echo $id; ?>)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                        Continue to Services
                    </button>
                <?php endif; ?>
                <?php if ($canManage && !$pickedUp && canBtn('reservations', 'edit')): ?>
                    <button type="button" class="res-card-action" onclick="markPickedUp(<?php echo $id; ?>)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 6h12v10H2z"/><path d="M14 9h4l3.5 3.5V16H14"/><circle cx="6" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/></svg>
                        Mark as Picked Up
                    </button>
                <?php endif; ?>
                <span class="res-card-spacer"></span>
                <?php if ($canResolve && canBtn('reservations', 'delete')): ?>
                    <button type="button" class="res-card-action res-card-action-red" onclick="openCancelDialog(<?php echo $id; ?>)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/></svg>
                        Cancel
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </article>
    <?php
}

$witnessStaff = $db->query("SELECT id, full_name FROM staff WHERE LOWER(status) = 'active' ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$registryTransactions = $db->query("
    SELECT r.id AS reservation_id, r.created_at, r.family_name, r.deceased_name,
           r.status, r.reservation_date, r.reservation_time,
           dr.first_name, dr.middle_name, dr.last_name, dr.arrangement_type, dr.lgu_type,
           dr.cause_of_death, dr.requirements_checklist
    FROM reservations r
    INNER JOIN (
        SELECT reservation_id, MAX(id) AS registry_id
        FROM deceased_registry
        WHERE reservation_id IS NOT NULL
        GROUP BY reservation_id
    ) latest_registry ON latest_registry.reservation_id = r.id
    INNER JOIN deceased_registry dr ON dr.id = latest_registry.registry_id
    ORDER BY r.reservation_date DESC, r.reservation_time DESC, r.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

foreach ($registryTransactions as $record) {
    $reservationId = (int)$record['reservation_id'];
    $registeredReservationIds[$reservationId] = true;

    $documentsComplete = DeceasedRegistry::hasAllRequiredDocumentChecklistItems(
        $record['requirements_checklist'] ?? null,
        $record['arrangement_type'] ?? '',
        $record['lgu_type'] ?? '',
        $record['cause_of_death'] ?? ''
    );

    $recordName = trim(implode(' ', array_filter([
        trim((string)($record['first_name'] ?? '')),
        trim((string)($record['middle_name'] ?? '')),
        trim((string)($record['last_name'] ?? '')),
    ])));
    $transactionRecords[] = [
        'reservation_id' => $reservationId,
        'created_at' => $record['created_at'] ?? null,
        'family_name' => trim((string)($record['family_name'] ?? '')),
        'deceased_name' => $recordName !== '' ? $recordName : (trim((string)($record['deceased_name'] ?? '')) ?: trim((string)($record['family_name'] ?? ''))),
        'status' => $record['status'] ?? 'pending',
        'document_status' => $documentsComplete ? 'Requirements Complete' : 'Pending – Lacking Requirements',
        'document_status_class' => $documentsComplete ? 'complete' : 'incomplete',
        'reservation_date' => $record['reservation_date'] ?? '',
        'reservation_time' => $record['reservation_time'] ?? '',
    ];
}

// Keep registered bookings in their transaction history, not in the active reservation views.
$allReservations = array_values(array_filter($allReservations, function ($record) use ($registeredReservationIds) {
    return !isset($registeredReservationIds[(int)($record['id'] ?? 0)]);
}));
$monthReservations = array_values(array_filter($monthReservations, function ($record) use ($registeredReservationIds) {
    return !isset($registeredReservationIds[(int)($record['id'] ?? 0)]);
}));

// The All Reservations list is reserved for pending bookings; other statuses
// remain available in the calendar and transaction history.
$serviceFilter = $_GET['service'] ?? 'all';

// Apply filters to pending reservations only.
$filteredReservations = array_filter($allReservations, function ($record) {
    return strtolower((string)($record['status'] ?? '')) === 'pending';
});
if ($serviceFilter !== 'all') {
    $filteredReservations = array_filter($filteredReservations, function($r) use ($serviceFilter) {
        return $r['service_type_id'] == $serviceFilter;
    });
}

$currentPage = 'reservations';
include __DIR__ . '/../includes/header.php';

$isAdmin = $user->isAdmin();
$canUseReservations = $user->canManageReservations();
$csrfToken = $user->generateCSRFToken();

// Admin-Controlled access: does the current staff member have edit rights?
$canManageReservations = $canUseReservations;
if (!$canUseReservations) {
    try {
        require_once __DIR__ . '/../config/database.php';
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT can_manage_reservations FROM staff WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $canManageReservations = (bool)(int)($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $canManageReservations = true; // fail open if the column/table is missing
    }
}

// Reservation totals cover every database reservation, including those now shown
// under Transaction Record and those outside the selected calendar month.
$statCounts = ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0];
$statusCounts = $db->query("
    SELECT LOWER(COALESCE(status, '')) AS status, COUNT(*) AS count
    FROM reservations
    GROUP BY LOWER(COALESCE(status, ''))
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($statusCounts as $statusCount) {
    $count = (int)$statusCount['count'];
    $statCounts['total'] += $count;
    $status = $statusCount['status'];
    if (array_key_exists($status, $statCounts)) {
        $statCounts[$status] = $count;
    }
}

// Pending reservation change requests awaiting Admin approval
$pendingChangeRequests = ($isAdmin || $user->isHeadManager()) ? $reservation->getPendingChangeRequests() : [];
$staffNameById = [];
if (!empty($pendingChangeRequests)) {
    try {
        require_once __DIR__ . '/../config/database.php';
        $staffRows = Database::getInstance()->getConnection()
            ->query("SELECT id, full_name FROM staff")
            ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($staffRows as $staffRow) {
            $staffNameById[(int)$staffRow['id']] = $staffRow['full_name'];
        }
    } catch (Throwable $e) {
        $staffNameById = [];
    }
}
?>

<meta name="csrf-token" content="<?php echo $csrfToken; ?>">
<script>
    window.IS_ADMIN = <?php echo $isAdmin ? 'true' : 'false'; ?>;
    window.CAN_MANAGE_RESERVATIONS = <?php echo $canManageReservations ? 'true' : 'false'; ?>;
    window.CAN_RESOLVE_PICKUP_FEES = <?php echo ($isAdmin || $user->isHeadManager()) ? 'true' : 'false'; ?>;
    window.PICKUP_CONTRACTS = <?php echo json_encode((object)$pickupContracts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    function switchReservationTab(tabName) {
        const tabButtons = document.querySelectorAll('.tab-btn');
        const panels = document.querySelectorAll('.tab-panel');

        tabButtons.forEach(btn => {
            const isActive = btn.dataset.tab === tabName;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });

        panels.forEach(panel => {
            const isActive = panel.id === 'tab-' + tabName;
            panel.classList.toggle('active', isActive);
            panel.setAttribute('aria-hidden', isActive ? 'false' : 'true');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.tab-btn').forEach(button => {
            button.addEventListener('click', function () {
                switchReservationTab(this.dataset.tab);
            });
        });
    });
</script>

<div class="pu-page">
<div class="page-header">
    <div class="page-header-text">
        <div class="page-eyebrow"><?php echo date('l, F j'); ?></div>
        <h2>Pick-up Registration</h2>
    </div>
    <?php if ($canManageReservations && canBtn('reservations', 'create')): ?>
    <button type="button" class="add-btn" onclick="openNewReservationModal()">
        <svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        Add Reservation
    </button>
    <?php endif; ?>
</div>

<?php if (($isAdmin || $user->isHeadManager()) && !empty($pendingChangeRequests)): ?>
<div class="approval-banner">
    <div>
        <strong><?php echo count($pendingChangeRequests); ?> reservation change<?php echo count($pendingChangeRequests) === 1 ? '' : 's'; ?> awaiting your approval</strong>
        <div style="font-size:0.8rem;color:#8a6116;margin-top:2px;">Requested within the 30-minute schedule lockout window.</div>
    </div>
    <button type="button" class="btn btn-primary" onclick="openModal('pendingApprovalsModal')">Review Requests</button>
</div>
<?php endif; ?>


<?php
$totalReservationsCount = count($filteredReservations);
$paginatedReservations = array_values($filteredReservations);
?>

<div class="records-shell">
    <div class="records-tabs" role="tablist" aria-label="Reservation views">
        <button type="button" class="tab-btn active" data-tab="all-reservations" role="tab" aria-selected="true">All Reservations</button>
        <button type="button" class="tab-btn" data-tab="transaction-record" role="tab" aria-selected="false">Transaction Record</button>
    </div>

    <div class="tab-panel active" id="tab-all-reservations" role="tabpanel">
        <!-- Reservations content remains here -->
        <div class="reservation-layout">
            <div class="left-panel">
                <?php echo renderCalendarHtml($monthReservations, $currentMonth, $currentYear); ?>

                <div class="quick-stats-box">
                    <div class="quick-stats-title">Quick stats</div>
                    <div class="qs-row"><span class="qs-label">Total</span><span class="qs-value"><?php echo $statCounts['total']; ?></span></div>
                    <div class="qs-row"><span class="qs-label">Pending</span><span class="qs-value qs-pending"><?php echo $statCounts['pending']; ?></span></div>
                    <div class="qs-row"><span class="qs-label">Confirmed</span><span class="qs-value qs-confirmed"><?php echo $statCounts['confirmed']; ?></span></div>
                    <div class="qs-row"><span class="qs-label">Completed</span><span class="qs-value qs-completed"><?php echo $statCounts['completed']; ?></span></div>
                    <div class="qs-row"><span class="qs-label">Cancelled</span><span class="qs-value qs-cancelled"><?php echo $statCounts['cancelled']; ?></span></div>
                </div>
            </div>

            <div class="right-panel">
                <div class="filter-bar">
                    <div class="filter-search-wrap">
                        <svg class="search-icon" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>
                        </svg>
                        <input type="search" class="filter-input" placeholder="Search by deceased, informant, contact or address" id="searchInput" aria-label="Search reservations" autocomplete="off">
                        <button type="button" class="filter-clear" id="searchClear" aria-label="Clear search" hidden>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                        <kbd class="filter-kbd" id="searchKbd" title="Press / to search">/</kbd>
                    </div>
                </div>

                <div class="res-card">
                    <div class="res-card-header">
                        <h3 class="res-card-title">Pending Reservations</h3>
                        <span class="pu-badge"><?php echo $totalReservationsCount; ?> total</span>
                    </div>

                    <?php if (empty($filteredReservations)): ?>
                        <div class="pu-empty">
                            <div class="pu-empty-icon" aria-hidden="true">
                                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                            </div>
                            <p class="pu-empty-title">No pending reservations</p>
                            <p class="pu-empty-text">New pick-up bookings will appear here until they are registered.</p>
                            <?php if ($canManageReservations && canBtn('reservations', 'create')): ?>
                            <button type="button" class="pu-soft-btn" onclick="openNewReservationModal()">Add Reservation</button>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="reservation-list">
                            <?php foreach ($paginatedReservations as $res): ?>
                                <?php renderReservationCard($reservationCards[(int)$res['id']] ?? $res, $canManageReservations, $isAdmin || $user->isHeadManager()); ?>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($totalReservationsCount > 20): ?>
                            <div class="pagination-note">Use filters above to narrow down large lists.</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-panel" id="tab-transaction-record" role="tabpanel" aria-hidden="true">
        <section class="res-card transaction-panel-card res-card-outcomes" aria-labelledby="outcomesTitle">
            <div class="res-card-header">
                <h3 class="res-card-title" id="outcomesTitle">Pick-up Outcomes</h3>
                <span class="pu-badge"><?php echo $outcomeCounts['all']; ?> record<?php echo $outcomeCounts['all'] === 1 ? '' : 's'; ?></span>
            </div>

            <div class="res-card-segments" role="tablist" aria-label="Filter pick-up outcomes">
                <?php foreach (['all' => 'All'] + $outcomeLabels as $segKey => $segLabel): ?>
                    <button type="button" class="res-card-segment<?php echo $segKey === 'all' ? ' active' : ''; ?>" role="tab"
                            aria-selected="<?php echo $segKey === 'all' ? 'true' : 'false'; ?>"
                            data-outcome-filter="<?php echo htmlspecialchars($segKey); ?>"
                            data-outcome-label="<?php echo htmlspecialchars($segLabel); ?>">
                        <?php echo htmlspecialchars($segLabel); ?> <span class="res-card-segment-count">(<?php echo $outcomeCounts[$segKey]; ?>)</span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="res-card-summary">
                <div class="res-card-tile">
                    <span class="res-card-label">Proceeded with Package</span>
                    <strong class="res-card-tile-value"><?php echo $outcomeCounts['waived']; ?></strong>
                </div>
                <div class="res-card-tile">
                    <span class="res-card-label">Retrieval Only</span>
                    <strong class="res-card-tile-value"><?php echo $outcomeCounts['charged']; ?></strong>
                    <span class="res-card-tile-sub"><?php echo htmlspecialchars(formatPeso($outcomeTotals['charged'])); ?> charged</span>
                </div>
                <div class="res-card-tile">
                    <span class="res-card-label">Collected</span>
                    <strong class="res-card-tile-value"><?php echo htmlspecialchars(formatPeso($outcomeTotals['collected'])); ?></strong>
                </div>
                <div class="res-card-tile">
                    <span class="res-card-label">Unpaid</span>
                    <strong class="res-card-tile-value<?php echo $outcomeTotals['unpaid'] > 0 ? ' res-card-tile-red' : ''; ?>"><?php echo htmlspecialchars(formatPeso($outcomeTotals['unpaid'])); ?></strong>
                </div>
            </div>

            <div class="res-card-list" id="outcomeList">
                <?php foreach ($outcomeCards as $outcomeCard): ?>
                    <?php renderReservationCard($outcomeCard, false, false, false, pickupOutcomeConfig($outcomeCard, $outcomeLabels)); ?>
                <?php endforeach; ?>
            </div>
            <div class="res-card-outcome-empty" id="outcomeEmpty"<?php echo $outcomeCounts['all'] ? ' hidden' : ''; ?>>
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                <p id="outcomeEmptyText">No pick-up outcomes recorded yet.</p>
            </div>
        </section>
    </div>
</div>
</div><!-- .pu-page -->

<!-- top filters moved into the reservations card header to match layout -->

<?php
// Define calendar variables for both admin and employee views
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
$firstDay = date('w', mktime(0, 0, 0, $currentMonth, 1, $currentYear));
$lastDayOfWeek = date('w', mktime(0, 0, 0, $currentMonth, $daysInMonth, $currentYear));
$days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// Helper to render calendar HTML so it can be returned via AJAX
function renderCalendarHtml($monthReservations, $currentMonth, $currentYear) {
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
    $firstDay    = date('w', mktime(0, 0, 0, $currentMonth, 1,           $currentYear));
    $lastDayOfWeek = date('w', mktime(0, 0, 0, $currentMonth, $daysInMonth, $currentYear));
    $days = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];
    $dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    ob_start();
    echo '<div class="calendar-container">';

    // ── Header: Month Year left, prev / next / expand right ──
    echo '<div class="cal-title-row">';
    echo '<div class="cal-month-pill" id="currentMonth">' . date('F', mktime(0,0,0,$currentMonth,1,$currentYear)) . ' <span class="cal-year">' . $currentYear . '</span></div>';
    echo '<div class="cal-actions">';
    echo '<button type="button" class="cal-nav-btn" onclick="changeMonth(-1)" aria-label="Previous month">';
    echo '<svg width="18" height="18" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>';
    echo '</button>';
    echo '<button type="button" class="cal-nav-btn" onclick="changeMonth(1)" aria-label="Next month">';
    echo '<svg width="18" height="18" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"/></svg>';
    echo '</button>';
    echo '<button type="button" class="cal-nav-btn cal-expand-btn" onclick="toggleCalendarExpand(this)" title="Expand calendar" aria-label="Expand calendar">';
    echo '<svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">';
    echo '<path d="M3 3h7v2H5v5H3V3zm11 0h7v7h-2V5h-5V3zM3 14h2v5h5v2H3v-7zm16 5h-5v2h7v-7h-2v5z"/>';
    echo '</svg>';
    echo '</button>';
    echo '</div>';
    echo '</div>';

    // ── Day-of-week headers ──
    echo '<div class="cal-grid">';
    foreach ($days as $i => $d) {
        echo '<div class="cal-dow"><abbr title="' . $dayNames[$i] . '">' . $d . '</abbr></div>';
    }

    // Leading blanks (prev month days greyed)
    $prevMonth     = $currentMonth == 1 ? 12 : $currentMonth - 1;
    $prevYear      = $currentMonth == 1 ? $currentYear - 1 : $currentYear;
    $daysInPrev    = cal_days_in_month(CAL_GREGORIAN, $prevMonth, $prevYear);
    for ($i = 0; $i < $firstDay; $i++) {
        $pDay = $daysInPrev - ($firstDay - 1 - $i);
        echo '<div class="cal-day other-month"><span class="cal-day-num">' . $pDay . '</span></div>';
    }

    // Current month days
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $currentDate    = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
        $isToday        = $currentDate === date('Y-m-d');
        $dayReservations = array_filter($monthReservations, function($r) use ($currentDate) {
            return $r['reservation_date'] === $currentDate;
        });

        $cls = 'cal-day';
        if ($isToday) $cls .= ' today';
        if (!empty($dayReservations)) $cls .= ' has-events';

        echo '<div class="' . $cls . '">';
        echo '<span class="cal-day-num">' . $day . '</span>';

        if (!empty($dayReservations)) {
            echo '<div class="cal-dots">';
            foreach (array_slice(array_values($dayReservations), 0, 3) as $res) {
                $dotClass = in_array($res['status'], ['pending','confirmed','completed','cancelled']) ? $res['status'] : 'pending';
                echo '<span class="cal-dot dot-' . $dotClass . '" title="' . htmlspecialchars($res['family_name']) . '" onclick="openReservationDetails(' . (int)$res['id'] . ')"></span>';
            }
            if (count($dayReservations) > 3) {
                echo '<span class="cal-dot-more">+' . (count($dayReservations) - 3) . '</span>';
            }
            echo '</div>';
        }

        echo '</div>';
    }

    // Trailing blanks (next month days greyed)
    $nextDayNum = 1;
    for ($i = $lastDayOfWeek + 1; $i <= 6; $i++) {
        echo '<div class="cal-day other-month"><span class="cal-day-num">' . $nextDayNum++ . '</span></div>';
    }

    echo '</div>'; // cal-grid

    // ── Legend ──
    echo '<div class="cal-legend">';
    echo '<span class="cal-legend-item"><span class="cal-legend-dot dot-pending"></span><span class="cal-legend-label">Pending</span></span>';
    echo '<span class="cal-legend-item"><span class="cal-legend-dot dot-confirmed"></span><span class="cal-legend-label">Confirmed</span></span>';
    echo '<span class="cal-legend-item"><span class="cal-legend-dot dot-completed"></span><span class="cal-legend-label">Completed</span></span>';
    echo '<span class="cal-legend-item"><span class="cal-legend-dot dot-cancelled"></span><span class="cal-legend-label">Cancelled</span></span>';
    echo '</div>';

    echo '</div>'; // calendar-container

    return ob_get_clean();
}

// If AJAX request for calendar, return only calendar HTML
if (isset($_GET['ajax']) && $_GET['ajax'] === 'calendar') {
    echo renderCalendarHtml($monthReservations, $currentMonth, $currentYear);
    exit;
}

// Show ALL reservations (no pagination)
$totalReservationsCount = count($filteredReservations);
$paginatedReservations = array_values($filteredReservations);
?>

<!-- New Reservation Modal -->
<div id="newReservationModal" class="modal dr-modal">
    <div class="modal-content dr-modal-content reservation-modal-content">
        <div class="dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">+</div>
                <div class="dr-modal-hero-text">
                    <h3 class="dr-modal-title">New Reservation</h3>
                    <p class="dr-modal-subtitle">Create a reservation and assign the service details.</p>
                </div>
                <button type="button" class="dr-modal-close" onclick="closeModal('newReservationModal')" aria-label="Close">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>
        <div class="dr-modal-body reservation-modal-body">
            <form id="newReservationForm" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div class="form-group">
                    <label for="reservation_method">How was this reservation made? <span style="color: red;">*</span></label>
                    <select id="reservation_method" name="reservation_method" class="form-control" required>
                        <option value="">Select</option>
                        <option value="Walk-in">Walk-in</option>
                        <option value="Call">Call</option>
                    </select>
                </div>
               <!-- ===== INFORMATION SHEET: Deceased ===== -->
                <div class="form-section-title">Deceased Information</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="deceased_first_name">First Name <span style="color: red;">*</span></label>
                        <input type="text" id="deceased_first_name" name="deceased_first_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="deceased_middle_name">Middle Name</label>
                        <input type="text" id="deceased_middle_name" name="deceased_middle_name" class="form-control">
                    </div>
                    <div class="form-group">
                        <label for="deceased_family_name">Family Name <span style="color: red;">*</span></label>
                        <input type="text" id="deceased_family_name" name="deceased_family_name" class="form-control" required>
                    </div>
                </div>
                <!-- ===== INFORMATION SHEET: Informant Details ===== -->
                <div class="form-section-title">Informant Information</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="informant_name">Informant's Name <span style="color: red;">*</span></label>
                        <input type="text" id="informant_name" name="family_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="informant_relationship">Relationship to the Deceased</label>
                        <select id="informant_relationship" name="informant_relationship" class="form-control">
                            <?php echo $relationshipOptions; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="informant_address">Address of Informant</label>
                    <input type="text" id="informant_address" name="informant_address" class="form-control">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="contact_number_1">Contact # (1) <span style="color: red;">*</span></label>
                        <input type="tel" id="contact_number_1" name="phone_number" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="contact_number_2">Contact # (2)</label>
                        <input type="tel" id="contact_number_2" name="contact_number_2" class="form-control">
                    </div>
                </div>
                <div class="form-group">
                    <label for="email">E-mail Address <span class="text-muted">(optional)</span></label>
                    <input type="email" id="email" name="email" class="form-control">
                </div>

                <!-- ===== PICK-UP CONTRACT ===== -->
                <div class="form-section-title pc-section-title">Pick-up Contract <span class="pc-new-badge">New</span></div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="pickup_datetime">Pick-up Date &amp; Time <span style="color:red;">*</span></label>
                        <input type="datetime-local" id="pickup_datetime" name="pickup_datetime" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="pickup_location">Pick-Up Location <span style="color:red;">*</span></label>
                        <select id="pickup_location" name="pickup_location" class="form-control" required>
                            <option value="">Select location</option>
                            <option value="Home">Home</option>
                            <option value="Hospital">Hospital</option>
                        </select>
                    </div>
                </div>

                <div class="form-section-title">Deceased Pick-Up Details</div>
                <div class="form-group">
                    <label for="pickup_address">Pick-Up Address <span style="color:red;">*</span></label>
                    <div class="pu-search">
                        <input type="text" id="pickup_address" name="pickup_address" class="form-control" required autocomplete="off"
                               placeholder="Search or type the address where the deceased will be picked up"
                               role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="pickupSuggestions">
                        <ul class="pu-suggestions" id="pickupSuggestions" role="listbox" hidden></ul>
                    </div>
                    <input type="hidden" id="pickup_lat" name="pickup_lat">
                    <input type="hidden" id="pickup_lng" name="pickup_lng">
                    <p class="pu-distance-status" id="pickupDistanceStatus" role="status" aria-live="polite" hidden></p>
                    <div id="pickupMap" class="pu-map" aria-label="Pick-up location map: click or drag the pin to set the exact spot"></div>
                    <p class="pu-map-hint">Not found in the search? Click the map or drag the pin to the exact spot.</p>
                </div>
                <div class="form-group">
                    <label for="address_details">Address Details / Landmark</label>
                    <input type="text" id="address_details" name="address_details" class="form-control" maxlength="255" placeholder="Purok, sitio, house details or nearby landmark">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="driver_id">Driver</label>
                        <select id="driver_id" name="driver_id" class="form-control">
                            <option value="">Select a date first</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="helper_id">Helper</label>
                        <select id="helper_id" name="helper_id" class="form-control">
                            <option value="">Select a date first</option>
                        </select>
                    </div>
                </div>

                <?php // Starts at the server-computed standard amount; the JS below recomputes it once a distance is entered.
                $pickupFeeDefault = ['total' => $pickupSettings['retrieval_fee_amount']]; ?>
                <div class="form-row">
                    <div class="form-group">
                        <label for="distance_km">Distance (km, one way)</label>
                        <input type="number" id="distance_km" name="distance_km" class="form-control" min="0" max="2000" step="0.01" inputmode="decimal" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label for="retrieval_fee">Retrieval Fee Amount (₱)</label>
                        <?php // Read-only: computed from the distance here and recomputed by the server on save. ?>
                        <input type="number" id="retrieval_fee" class="form-control" readonly tabindex="-1"
                               value="<?php echo htmlspecialchars(number_format($pickupFeeDefault['total'], 2, '.', '')); ?>" aria-describedby="pcFeeBreakdown">
                    </div>
                </div>
                <div class="pc-fee-options">
                    <label class="pc-agree pc-roundtrip">
                        <input type="checkbox" id="round_trip" name="round_trip" value="1" <?php echo $pickupSettings['round_trip_default'] ? 'checked' : ''; ?>>
                        <span>Round trip (distance × 2)</span>
                    </label>
                </div>

                <div class="pc-fee-box">
                    <div>
                        <div class="pc-fee-label">Retrieval Fee</div>
                        <div class="pc-fee-sub">Charged only if services are cancelled after pick-up</div>
                        <div class="pc-fee-sub" id="pcFeeBreakdown" aria-live="polite"></div>
                    </div>
                    <output class="pc-fee-amount" id="pcFeeAmount" aria-label="Retrieval fee"><?php echo htmlspecialchars(formatPeso($pickupFeeDefault['total'])); ?></output>
                </div>

                <div class="pc-rule-cards">
                    <div class="pc-rule pc-rule-red">
                        <strong>If cancelled</strong>
                        <span>Pay the retrieval fee only.</span>
                    </div>
                    <div class="pc-rule pc-rule-green">
                        <strong>If continued</strong>
                        <span>No fee. Moves to Deceased Registry.</span>
                    </div>
                </div>

                <div class="pc-terms" tabindex="0" role="document" aria-label="Pick-up contract terms"><?php
                    // {fee} becomes a span so the terms follow the amount as it is computed or overridden.
                    echo implode('<span class="pc-terms-fee">' . htmlspecialchars(formatPeso($pickupFeeDefault['total'])) . '</span>',
                        array_map('htmlspecialchars', explode('{fee}', $pickupSettings['terms'])));
                ?></div>

                <label class="pc-agree">
                    <input type="checkbox" id="contract_agreed" name="contract_agreed" value="1" required>
                    <span>The informant has read and agrees to the pick-up contract terms. <span style="color:red;">*</span></span>
                </label>

                <div class="form-group">
                    <div class="pc-sign-head">
                        <label for="pcSignaturePad">Informant Signature <span style="color:red;">*</span></label>
                        <button type="button" class="pc-clear" onclick="clearSignaturePad()">Clear</button>
                    </div>
                    <canvas id="pcSignaturePad" class="pc-signature" width="640" height="160" role="img" aria-label="Signature pad: sign with mouse or finger"></canvas>
                    <input type="hidden" id="signature_data" name="signature_data">
                </div>

                <div class="form-group">
                    <label for="witness_staff_id">Staff in Charge (Witness) <span style="color:red;">*</span></label>
                    <select id="witness_staff_id" name="witness_staff_id" class="form-control" required>
                        <?php foreach ($witnessStaff as $ws): ?>
                            <option value="<?php echo (int)$ws['id']; ?>" <?php echo (int)$ws['id'] === (int)$_SESSION['user_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($ws['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="pc-signed-at" id="pcSignedAt">Signed: —</div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="reservation_date">Date</label>
                        <input type="date" id="reservation_date" name="reservation_date" class="form-control" readonly required>
                    </div>

                    <div class="form-group">
                        <label for="reservation_time">Time</label>
                        <input type="time" id="reservation_time" name="reservation_time" class="form-control" readonly required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="additional_notes">Additional Notes</label>
                    <textarea id="additional_notes" name="additional_notes" class="form-control" rows="4" placeholder="Any special requests or notes..."></textarea>
                </div>
            </form>
        </div>
        <div class="dr-modal-footer">
            <span class="pc-footer-hint" id="pcFooterHint" aria-live="polite">Agree to the contract to continue.</span>
            <button type="button" class="btn btn-secondary" onclick="closeModal('newReservationModal')">Cancel</button>
            <button type="button" class="btn btn-success" id="newResSubmitBtn" onclick="submitNewReservation()" disabled>Add Reservation</button>
        </div>
    </div>
</div>

<!-- Edit Reservation Modal (Admin: always editable. Employee: editable until the
     30-Minute Schedule Lockout kicks in, after which submitting routes through
     Admin approval automatically — see update_reservation.php) -->
<div id="editReservationModal" class="modal dr-modal">
    <div class="modal-content dr-modal-content reservation-modal-content">
        <div class="dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">✎</div>
                <div class="dr-modal-hero-text">
                    <h3 class="dr-modal-title" id="editReservationTitle">Edit Reservation</h3>
                    <p class="dr-modal-subtitle">Update the reservation details and service assignment.</p>
                </div>
                <button type="button" class="dr-modal-close" onclick="closeModal('editReservationModal')" aria-label="Close">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>
        <div class="dr-modal-body reservation-modal-body">
            <div id="editLockNotice" style="display:none;margin-bottom:12px;padding:10px 12px;background:#fff7e6;border:1px solid #f2d492;border-radius:8px;font-size:0.82rem;color:#8a6116;">
                This reservation now requires Admin approval to edit. Saving will submit your change as a request instead of applying it immediately.
            </div>
            <form id="editReservationForm">
                <input type="hidden" id="edit_res_id" name="id">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                <div class="form-group">
                    <label for="edit_reservation_method">How was this reservation made?</label>
                    <select id="edit_reservation_method" name="reservation_method" class="form-control">
                        <option value="">Select</option>
                        <option value="Walk-in">Walk-in</option>
                        <option value="Call">Call</option>
                    </select>
                </div>

                <div class="form-section-title">Informant Information</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_informant_name">Informant's Name <span style="color: red;">*</span></label>
                        <input type="text" id="edit_informant_name" name="family_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_informant_relationship">Relationship to the Deceased</label>
                        <select id="edit_informant_relationship" name="informant_relationship" class="form-control">
                            <?php echo $relationshipOptions; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="edit_informant_address">Address of Informant</label>
                    <input type="text" id="edit_informant_address" name="informant_address" class="form-control">
                </div>

                <div class="form-section-title">Deceased Information</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_deceased_first_name">First Name <span style="color: red;">*</span></label>
                        <input type="text" id="edit_deceased_first_name" name="deceased_first_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_deceased_middle_name">Middle Name</label>
                        <input type="text" id="edit_deceased_middle_name" name="deceased_middle_name" class="form-control">
                    </div>
                    <div class="form-group">
                        <label for="edit_deceased_family_name">Family Name <span style="color: red;">*</span></label>
                        <input type="text" id="edit_deceased_family_name" name="deceased_family_name" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_contact_number_1">Contact # (1) <span style="color: red;">*</span></label>
                        <input type="tel" id="edit_contact_number_1" name="phone_number" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_contact_number_2">Contact # (2)</label>
                        <input type="tel" id="edit_contact_number_2" name="contact_number_2" class="form-control">
                    </div>
                </div>
                <div class="form-group">
                    <label for="edit_email">E-mail Address <span class="text-muted">(optional)</span></label>
                    <input type="email" id="edit_email" name="email" class="form-control">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_reservation_date">Date Reserved (fixed)</label>
                        <input type="date" id="edit_reservation_date" name="reservation_date" class="form-control" readonly required>
                    </div>
                    <div class="form-group">
                        <label for="edit_reservation_time">Time Reserved (fixed)</label>
                        <input type="time" id="edit_reservation_time" name="reservation_time" class="form-control" readonly required>
                    </div>
                </div>

                <div class="form-section-title">Deceased Pick-Up Details</div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_pickup_location">Pick-Up Location <span style="color:red;">*</span></label>
                        <select id="edit_pickup_location" name="pickup_location" class="form-control" required>
                            <option value="">Select location</option>
                            <option value="Home">Home</option>
                            <option value="Hospital">Hospital</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_pickup_address">Pick-Up Address <span style="color:red;">*</span></label>
                        <input type="text" id="edit_pickup_address" name="pickup_address" class="form-control" required placeholder="Address where the deceased will be picked up">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_driver_id">Driver</label>
                        <select id="edit_driver_id" name="driver_id" class="form-control">
                            <option value="">Select a date first</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_helper_id">Helper</label>
                        <select id="edit_helper_id" name="helper_id" class="form-control">
                            <option value="">Select a date first</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_status">Status <span style="color: red;">*</span></label>
                    <select id="edit_status" name="status" class="form-control" required>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="edit_additional_notes">Additional Notes</label>
                    <textarea id="edit_additional_notes" name="additional_notes" class="form-control" rows="4"></textarea>
                </div>
            </form>
        </div>
        <div class="dr-modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('editReservationModal')">Cancel</button>
            <button type="button" class="btn btn-success" id="editSaveBtn" onclick="submitEditReservation()">Save Changes</button>
        </div>
    </div>
</div>

<!-- View Reservation Modal -->
<div id="viewReservationModal" class="modal dr-modal">
    <div class="modal-content dr-modal-content reservation-modal-content">
        <div class="dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">i</div>
                <div class="dr-modal-hero-text">
                    <h3 class="dr-modal-title">Reservation Details</h3>
                    <p class="dr-modal-subtitle">Review the full booking information and status history.</p>
                </div>
                <button type="button" class="dr-modal-close" onclick="closeModal('viewReservationModal')" aria-label="Close">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>
        <div class="dr-modal-body reservation-modal-body">
            <div class="view-row">
                <strong>Family Name:</strong> <span class="rv-family"></span>
            </div>
            <div class="view-row">
                <strong>Deceased:</strong> <span class="rv-deceased"></span>
            </div>
            <div class="view-row">
                <strong>Date:</strong> <span class="rv-date"></span>
            </div>
            <div class="view-row">
                <strong>Time:</strong> <span class="rv-time"></span>
            </div>
            <div class="view-row">
                <strong>Service:</strong> <span class="rv-service"></span>
            </div>
            <div class="view-row">
                <strong>Status:</strong> <span class="rv-status"></span>
            </div>
            <div class="view-row">
                <strong>Phone:</strong> <span class="rv-phone"></span>
            </div>
            <div class="view-row">
                <strong>Email:</strong> <span class="rv-email"></span>
            </div>
            <div class="view-row">
                <strong>Driver:</strong> <span class="rv-driver">—</span>
            </div>
            <div class="view-row">
                <strong>Helper:</strong> <span class="rv-helper">—</span>
            </div>
            <div class="view-row">
                <strong>Notes:</strong>
                <div class="rv-notes" style="white-space:pre-wrap;margin-top:6px;color:var(--text-muted)"></div>
            </div>

            <div class="rv-lock-notice" style="display:none;margin-top:10px;padding:10px 12px;background:#fff7e6;border:1px solid #f2d492;border-radius:8px;font-size:0.82rem;color:#8a6116;">
                This reservation now requires Admin approval to edit or cancel.
            </div>
            <div class="rv-grace-notice" style="display:none;margin-top:10px;padding:10px 12px;background:#eefbf0;border:1px solid #b7e4c0;border-radius:8px;font-size:0.82rem;color:#1f6b34;">
                ✓ Freely editable for <span class="rv-grace-countdown">30:00</span> more (then it will need Admin approval).
            </div>

            <div class="view-row" style="margin-top:14px;">
                <strong>Change History:</strong>
                <div class="rv-history-list" style="margin-top:6px;max-height:180px;overflow-y:auto;font-size:0.8rem;">
                    <div class="rv-history-empty" style="color:var(--text-muted)">No changes recorded yet.</div>
                </div>
            </div>
        </div>
        <div class="dr-modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('viewReservationModal')">Close</button>
            <?php if ($canManageReservations): ?>
            <button type="button" id="rvCancelBtn" class="btn btn-danger<?php echo permHide('reservations', 'delete'); ?>" style="display:none;" onclick="handleCancelReservation()">Cancel Reservation</button>
            <button type="button" id="rvEditBtn" class="btn btn-primary<?php echo permHide('reservations', 'edit'); ?>" onclick="handleEditReservation()">Edit</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Pick-up contract: Cancel dialog -->
<div id="pcCancelDialog" class="modal pc-dialog" role="alertdialog" aria-modal="true" aria-labelledby="pcCancelTitle" aria-describedby="pcCancelText">
    <div class="modal-content pc-dialog-content">
        <div class="pc-dialog-body">
            <div class="pc-dialog-icon pc-icon-red" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 8v5M12 16.5v.01"/><circle cx="12" cy="12" r="9.5"/></svg>
            </div>
            <h3 class="pc-dialog-title" id="pcCancelTitle">Cancel reservation?</h3>
            <p class="pc-dialog-text" id="pcCancelText"></p>
            <div id="pcCancelChargeBlock">
                <div class="pc-fee-row pc-fee-row-red">
                    <span>Retrieval fee</span>
                    <strong id="pcCancelFee">₱ 0.00</strong>
                </div>
                <label class="pc-dialog-label" for="pcCancelReason">Reason for cancellation <span style="color:#E5484D;">*</span></label>
                <textarea id="pcCancelReason" class="pc-dialog-input" rows="3" maxlength="2000"></textarea>
                <p class="pc-dialog-note">Creates an unpaid "Retrieval Fee" bill in Billing &amp; Payments.</p>
            </div>
            <p class="pc-dialog-error" id="pcCancelError" role="alert" hidden></p>
        </div>
        <div class="pc-dialog-footer">
            <button type="button" onclick="closeModal('pcCancelDialog')">Keep</button>
            <button type="button" class="pc-btn-red" id="pcCancelConfirm" onclick="confirmPickupCancel()">Cancel &amp; Charge</button>
        </div>
    </div>
</div>

<!-- Pick-up contract: Continue dialog -->
<div id="pcContinueDialog" class="modal pc-dialog" role="alertdialog" aria-modal="true" aria-labelledby="pcContinueTitle">
    <div class="modal-content pc-dialog-content">
        <div class="pc-dialog-body">
            <div class="pc-dialog-icon pc-icon-green" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            </div>
            <h3 class="pc-dialog-title" id="pcContinueTitle">Continue to services?</h3>
            <div class="pc-fee-row">
                <span>Retrieval fee</span>
                <span><s id="pcContinueFee">₱ 0.00</s> <span class="fee-badge fee-waived">Waived · ₱0</span></span>
            </div>
            <ul class="pc-dialog-list">
                <li>Status becomes Completed</li>
                <li>Added to Deceased Registry automatically</li>
                <li>You'll be taken to the registry to finish the details</li>
            </ul>
            <p class="pc-dialog-error" id="pcContinueError" role="alert" hidden></p>
        </div>
        <div class="pc-dialog-footer">
            <button type="button" id="pcContinueCancel" onclick="closeModal('pcContinueDialog')">Not now</button>
            <button type="button" class="pc-btn-green" id="pcContinueConfirm" onclick="confirmPickupContinue()">Continue</button>
        </div>
    </div>
</div>

<!-- Pick-up contract: Mark picked up dialog -->
<div id="pcPickedUpDialog" class="modal pc-dialog" role="alertdialog" aria-modal="true" aria-labelledby="pcPickedUpTitle" aria-describedby="pcPickedUpText">
    <div class="modal-content pc-dialog-content">
        <div class="pc-dialog-body">
            <div class="pc-dialog-icon pc-icon-amber" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></svg>
            </div>
            <h3 class="pc-dialog-title" id="pcPickedUpTitle">Mark as picked up?</h3>
            <p class="pc-dialog-text" id="pcPickedUpText">Confirm that <strong id="pcPickedUpName"></strong> has been retrieved.</p>
            <div class="pc-fee-row pc-fee-row-amber">
                <span>Retrieval fee if cancelled</span>
                <strong id="pcPickedUpFee">₱ 0.00</strong>
            </div>
            <p class="pc-dialog-note">From this point on, cancelling the reservation will charge the retrieval fee per the signed contract.</p>
            <p class="pc-dialog-error" id="pcPickedUpError" role="alert" hidden></p>
        </div>
        <div class="pc-dialog-footer">
            <button type="button" id="pcPickedUpCancel" onclick="closeModal('pcPickedUpDialog')">Not yet</button>
            <button type="button" class="pc-btn-amber" id="pcPickedUpConfirm" onclick="confirmPickedUp()">Mark Picked Up</button>
        </div>
    </div>
</div>

<script>
let currentMonth = <?php echo $currentMonth; ?>;
let currentYear = <?php echo $currentYear; ?>;

function changeMonth(delta) {
    currentMonth += delta;
    if (currentMonth > 12) {
        currentMonth = 1;
        currentYear++;
    } else if (currentMonth < 1) {
        currentMonth = 12;
        currentYear--;
    }
    const serviceElem = document.getElementById('serviceFilter');
    const serviceVal = serviceElem ? serviceElem.value : 'all';

    window.location.href = `?month=${currentMonth}&year=${currentYear}&service=${serviceVal}`;
}

function applyFilters() {
    const service = document.getElementById('serviceFilter').value;
    window.location.href = `?month=${currentMonth}&year=${currentYear}&service=${service}`;
}

// ── Driver / Helper assignment: populate dropdowns with staff free on the chosen date ──
async function loadAvailableStaff(prefix) {
    prefix = prefix || '';
    const dateField = document.getElementById(prefix + 'reservation_date');
    const driverSelect = document.getElementById(prefix + 'driver_id');
    const helperSelect = document.getElementById(prefix + 'helper_id');
    if (!dateField || !driverSelect || !helperSelect) return;

    const date = dateField.value;
    if (!date) {
        driverSelect.innerHTML = '<option value="">Select a date first</option>';
        helperSelect.innerHTML = '<option value="">Select a date first</option>';
        return;
    }

    const excludeId = prefix === 'edit_' ? (document.getElementById('edit_res_id').value || '') : '';
    const preselectDriver = driverSelect.dataset.preselect || '';
    const preselectHelper = helperSelect.dataset.preselect || '';

    driverSelect.innerHTML = '<option value="">Loading…</option>';
    helperSelect.innerHTML = '<option value="">Loading…</option>';

    try {
        const excludeParam = excludeId ? `&exclude_id=${encodeURIComponent(excludeId)}` : '';
        const [driverRes, helperRes] = await Promise.all([
            fetch(`../api/available_staff.php?date=${encodeURIComponent(date)}&type=driver${excludeParam}`).then(r => r.json()),
            fetch(`../api/available_staff.php?date=${encodeURIComponent(date)}&type=helper${excludeParam}`).then(r => r.json())
        ]);

        driverSelect.innerHTML = '<option value="">None</option>' +
            (driverRes.success ? driverRes.data.map(s => `<option value="${s.id}">${s.full_name}</option>`).join('') : '');
        helperSelect.innerHTML = '<option value="">None</option>' +
            (helperRes.success ? helperRes.data.map(s => `<option value="${s.id}">${s.full_name}</option>`).join('') : '');

        if (preselectDriver) driverSelect.value = preselectDriver;
        if (preselectHelper) helperSelect.value = preselectHelper;
    } catch (e) {
        driverSelect.innerHTML = '<option value="">Failed to load</option>';
        helperSelect.innerHTML = '<option value="">Failed to load</option>';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const newDateField = document.getElementById('reservation_date');
    if (newDateField) newDateField.addEventListener('change', () => loadAvailableStaff(''));

    const editDateField = document.getElementById('edit_reservation_date');
    if (editDateField) editDateField.addEventListener('change', () => loadAvailableStaff('edit_'));
});

// ── Reservation Date/Time = the moment the slot is reserved. Auto-filled,
//    read-only, and ticking live while the New Reservation form is open. ──
function tickReservationDateTime(prefix) {
    const dateField = document.getElementById(prefix + 'reservation_date');
    const timeField = document.getElementById(prefix + 'reservation_time');
    if (!dateField || !timeField) return;
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    dateField.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
    timeField.value = `${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

// ── Pick-up contract: signature pad + completeness gate ─────────────────
const pcPad = { canvas: null, ctx: null, drawing: false, hasInk: false };

function initSignaturePad() {
    const canvas = document.getElementById('pcSignaturePad');
    if (!canvas || pcPad.canvas) return;
    pcPad.canvas = canvas;
    pcPad.ctx = canvas.getContext('2d');
    pcPad.ctx.lineWidth = 2.4;
    pcPad.ctx.lineCap = 'round';
    pcPad.ctx.lineJoin = 'round';
    pcPad.ctx.strokeStyle = '#1D1D1F';

    const point = event => {
        const rect = canvas.getBoundingClientRect();
        return {
            x: (event.clientX - rect.left) * (canvas.width / rect.width),
            y: (event.clientY - rect.top) * (canvas.height / rect.height)
        };
    };
    // Pointer events cover mouse, touch and pen; touch-action:none in CSS stops page scrolling while signing.
    canvas.addEventListener('pointerdown', event => {
        pcPad.drawing = true;
        canvas.setPointerCapture(event.pointerId);
        const p = point(event);
        pcPad.ctx.beginPath();
        pcPad.ctx.moveTo(p.x, p.y);
    });
    canvas.addEventListener('pointermove', event => {
        if (!pcPad.drawing) return;
        const p = point(event);
        pcPad.ctx.lineTo(p.x, p.y);
        pcPad.ctx.stroke();
        if (!pcPad.hasInk) {
            pcPad.hasInk = true;
            document.getElementById('pcSignedAt').textContent = 'Signed: ' + new Date().toLocaleString('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' });
        }
    });
    const stop = () => {
        if (!pcPad.drawing) return;
        pcPad.drawing = false;
        updateContractGate();
    };
    canvas.addEventListener('pointerup', stop);
    canvas.addEventListener('pointercancel', stop);

    const form = document.getElementById('newReservationForm');
    form.addEventListener('input', updateContractGate);
    form.addEventListener('change', updateContractGate);
}

function clearSignaturePad() {
    if (!pcPad.ctx) return;
    pcPad.ctx.clearRect(0, 0, pcPad.canvas.width, pcPad.canvas.height);
    pcPad.hasInk = false;
    document.getElementById('signature_data').value = '';
    document.getElementById('pcSignedAt').textContent = 'Signed: —';
    updateContractGate();
}

function updateContractGate() {
    const form = document.getElementById('newReservationForm');
    const agreed = document.getElementById('contract_agreed').checked;
    // With Places search the address is a hidden field, which the browser doesn't validate.
    const addressOk = document.getElementById('pickup_address').value.trim() !== '';
    const ready = form.checkValidity() && addressOk && agreed && pcPad.hasInk;
    document.getElementById('newResSubmitBtn').disabled = !ready;
    document.getElementById('pcFooterHint').textContent = ready
        ? 'Contract signed and ready.'
        : (agreed && pcPad.hasInk ? 'Complete the required fields to continue.' : 'Agree to the contract to continue.');
    document.getElementById('pcFooterHint').classList.toggle('is-ready', ready);
}

// ── Tiered mileage retrieval fee (same formula as computePickupFee() in includes/pickup_contract_schema.php) ──
const PICKUP_FEE = <?php echo json_encode([
    'base' => $pickupSettings['fee'],
    'included' => $pickupSettings['included_km'],
    'rate' => $pickupSettings['rate_per_km'],
    'min' => $pickupSettings['min_charge'],
    'roundTrip' => $pickupSettings['round_trip_default'],
]); ?>;
function computePickupFee(distanceKm, roundTrip) {
    const distance = Math.max(0, Math.round((parseFloat(distanceKm) || 0) * 100) / 100);
    const effectiveKm = Math.round(distance * (roundTrip ? 2 : 1) * 100) / 100;
    // Excess km rounds UP to a whole km (31.4 km → 7 excess km), as on the server.
    const excessKm = Math.max(0, Math.ceil(Math.round((effectiveKm - PICKUP_FEE.included) * 100) / 100));
    const excessCharge = Math.round(excessKm * PICKUP_FEE.rate * 100) / 100;
    // base = max(flat fee, minimum charge); total = base + excess km × rate
    const base = Math.max(PICKUP_FEE.base, PICKUP_FEE.min);
    const total = Math.round((base + excessCharge) * 100) / 100;
    return { effectiveKm, excessKm, excessCharge, subtotal: total, total, minApplied: PICKUP_FEE.min > PICKUP_FEE.base };
}

function formatPesoJs(n) {
    return '₱ ' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/** Recompute the read-only fee and its breakdown from the distance (the server recomputes it on save). */
function updatePickupFee() {
    const f = computePickupFee(document.getElementById('distance_km').value, document.getElementById('round_trip').checked);
    document.getElementById('retrieval_fee').value = f.total.toFixed(2);
    let text = `Base ${formatPesoJs(PICKUP_FEE.base)} (first ${PICKUP_FEE.included} km)`
        + (f.excessKm > 0 ? ` + ${f.excessKm} excess km × ${formatPesoJs(PICKUP_FEE.rate)} = ${formatPesoJs(f.excessCharge)}` : '')
        + ` · Total ${formatPesoJs(f.total)}`;
    if (f.minApplied) text += ` (minimum ${formatPesoJs(PICKUP_FEE.min)})`;
    document.getElementById('pcFeeBreakdown').textContent = text;
    document.getElementById('pcFeeAmount').textContent = formatPesoJs(f.total);
    document.querySelectorAll('.pc-terms-fee').forEach(el => el.textContent = formatPesoJs(f.total));
}

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('distance_km').addEventListener('input', () => {
        pickupMaps.manualKm = true; // typed by staff: keep it until the pin moves again
        updatePickupFee();
    });
    document.getElementById('round_trip').addEventListener('change', updatePickupFee);
    updatePickupFee();
});

/* ── Pick-up address: OpenStreetMap search + map pin → driving distance from the chapel (all free) ──────
   Typing in the address shows Philippine suggestions (api/geocode.php → Nominatim). Choosing one fills the
   address, pickup_lat/pickup_lng and drops the pin. Clicking the map or dragging the pin moves the point
   (for a purok/sitio the search doesn't know). Each move asks api/get_distance.php (OpenRouteService) for
   the km; the fee updates from it. If anything fails, the typed address and manual km keep working. */
const PICKUP_MAPS = <?php echo json_encode([
    'chapel' => CHAPEL_LAT !== null && CHAPEL_LNG !== null ? ['lat' => (float)CHAPEL_LAT, 'lng' => (float)CHAPEL_LNG] : null,
    'chapelName' => CHAPEL_NAME,
]); ?>;
const pickupMaps = { map: null, marker: null, seq: 0, manualKm: false, search: { timer: null, seq: 0, results: [], active: -1 } };

function setPickupDistanceStatus(text, kind) {
    const el = document.getElementById('pickupDistanceStatus');
    el.textContent = text;
    el.className = 'pu-distance-status' + (kind ? ' is-' + kind : '');
    el.hidden = !text;
}

/** Leaflet (open-source map library) from the CDN, once. */
function loadLeaflet() {
    if (window.L) return Promise.resolve();
    if (window.leafletLoading) return window.leafletLoading;
    const css = document.createElement('link');
    css.rel = 'stylesheet';
    css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
    document.head.appendChild(css);
    window.leafletLoading = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.onload = resolve;
        script.onerror = reject;
        document.head.appendChild(script);
    });
    return window.leafletLoading;
}

async function initPickupMap() {
    try {
        await loadLeaflet();
    } catch (error) {
        setPickupDistanceStatus('The map could not load. Type the address and km manually.', 'error');
        return;
    }
    if (pickupMaps.map) {
        pickupMaps.map.invalidateSize(); // the modal was hidden when the map was first drawn
        return;
    }
    const center = PICKUP_MAPS.chapel || { lat: 12.8797, lng: 121.7740 }; // chapel, else the Philippines
    pickupMaps.map = L.map('pickupMap').setView([center.lat, center.lng], PICKUP_MAPS.chapel ? 12 : 6);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
    }).addTo(pickupMaps.map);
    if (PICKUP_MAPS.chapel) {
        L.circleMarker([center.lat, center.lng], { radius: 6, color: '#8A6D0B', fillColor: '#C9A227', fillOpacity: 1 })
            .bindTooltip(PICKUP_MAPS.chapelName).addTo(pickupMaps.map);
    }
    pickupMaps.marker = L.marker([center.lat, center.lng], { draggable: true, title: 'Pick-up point' });
    pickupMaps.marker.on('dragend', () => {
        const p = pickupMaps.marker.getLatLng();
        setPickupPoint(p.lat, p.lng, false);
    });
    pickupMaps.map.on('click', e => setPickupPoint(e.latlng.lat, e.latlng.lng, false));
    setTimeout(() => pickupMaps.map.invalidateSize(), 200);
}

/** Move the pin to lat/lng (zooming to a searched place) and recompute the distance. */
function setPickupPoint(lat, lng, fromSearch) {
    document.getElementById('pickup_lat').value = lat.toFixed(7);
    document.getElementById('pickup_lng').value = lng.toFixed(7);
    if (pickupMaps.map) {
        pickupMaps.marker.setLatLng([lat, lng]);
        if (!pickupMaps.map.hasLayer(pickupMaps.marker)) pickupMaps.marker.addTo(pickupMaps.map);
        if (fromSearch) pickupMaps.map.setView([lat, lng], 16);
    }
    // A pin with no typed or searched address still needs a recorded address.
    const address = document.getElementById('pickup_address');
    if (!fromSearch && !address.value.trim()) address.value = `Pinned location (${lat.toFixed(6)}, ${lng.toFixed(6)})`;
    pickupMaps.manualKm = false;
    computePickupDistance(lat, lng);
    updateContractGate();
}

/* Address suggestions under the address input (keyboard: ↑ ↓ Enter Esc). */
function showPickupSuggestions(items, emptyText) {
    const list = document.getElementById('pickupSuggestions');
    const input = document.getElementById('pickup_address');
    pickupMaps.search.results = items;
    pickupMaps.search.active = -1;
    list.replaceChildren();
    if (!items.length && !emptyText) {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        return;
    }
    if (!items.length) {
        const li = document.createElement('li');
        li.className = 'pu-empty';
        li.textContent = emptyText;
        list.appendChild(li);
    }
    items.forEach((item, i) => {
        const li = document.createElement('li');
        li.id = 'pickupSuggestion' + i;
        li.setAttribute('role', 'option');
        li.textContent = item.label;
        li.addEventListener('mousedown', e => { e.preventDefault(); choosePickupSuggestion(i); });
        list.appendChild(li);
    });
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
}

function choosePickupSuggestion(i) {
    const item = pickupMaps.search.results[i];
    if (!item) return;
    document.getElementById('pickup_address').value = item.label;
    showPickupSuggestions([]);
    setPickupPoint(item.lat, item.lng, true);
}

function searchPickupAddress(query) {
    clearTimeout(pickupMaps.search.timer);
    if (query.trim().length < 3) { showPickupSuggestions([]); return; }
    // Wait for a pause in typing: the free search allows about one request per second.
    pickupMaps.search.timer = setTimeout(async () => {
        const seq = ++pickupMaps.search.seq;
        try {
            const response = await fetch('../api/geocode.php?q=' + encodeURIComponent(query.trim()), { credentials: 'same-origin' });
            const result = await response.json();
            if (seq !== pickupMaps.search.seq) return;
            if (!response.ok || !result.success) throw new Error(result.message);
            showPickupSuggestions(result.results, 'No match found. Pin the spot on the map below.');
        } catch (error) {
            if (seq === pickupMaps.search.seq) showPickupSuggestions([], 'Search is unavailable. Pin the spot on the map below.');
        }
    }, 700);
}

document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('pickup_address');
    if (!input) return;
    input.addEventListener('input', () => searchPickupAddress(input.value));
    input.addEventListener('blur', () => setTimeout(() => showPickupSuggestions([]), 150));
    input.addEventListener('keydown', e => {
        const s = pickupMaps.search;
        if (document.getElementById('pickupSuggestions').hidden || !s.results.length) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            s.active = (s.active + (e.key === 'ArrowDown' ? 1 : -1) + s.results.length) % s.results.length;
            document.querySelectorAll('#pickupSuggestions li').forEach((li, i) => li.classList.toggle('is-active', i === s.active));
            input.setAttribute('aria-activedescendant', 'pickupSuggestion' + s.active);
        } else if (e.key === 'Enter' && s.active >= 0) {
            e.preventDefault();
            choosePickupSuggestion(s.active);
        } else if (e.key === 'Escape') {
            showPickupSuggestions([]);
        }
    });
});

async function computePickupDistance(lat, lng) {
    const seq = ++pickupMaps.seq;
    setPickupDistanceStatus('Computing distance…', '');
    const params = new URLSearchParams({ lat: lat.toFixed(7), lng: lng.toFixed(7),
        round_trip: document.getElementById('round_trip').checked ? '1' : '0' });
    try {
        const response = await fetch('../api/get_distance.php?' + params, { credentials: 'same-origin', cache: 'no-store' });
        const result = await response.json();
        if (seq !== pickupMaps.seq) return; // the pin moved again
        if (!response.ok || !result.success) throw new Error(result.message);
        if (!pickupMaps.manualKm) document.getElementById('distance_km').value = Number(result.km).toFixed(2);
        updatePickupFee();
        setPickupDistanceStatus(`Auto-computed from ${PICKUP_MAPS.chapelName} (editable)`, 'ok');
    } catch (error) {
        if (seq !== pickupMaps.seq) return;
        setPickupDistanceStatus("Couldn't compute distance. Enter km manually.", 'error');
    }
}

function resetPickupLocation() {
    pickupMaps.seq++;
    pickupMaps.manualKm = false;
    ['pickup_address', 'pickup_lat', 'pickup_lng'].forEach(id => { document.getElementById(id).value = ''; });
    showPickupSuggestions([]);
    if (pickupMaps.map && pickupMaps.map.hasLayer(pickupMaps.marker)) pickupMaps.map.removeLayer(pickupMaps.marker);
    setPickupDistanceStatus('', '');
}

function openNewReservationModal() {
    initSignaturePad();
    clearSignaturePad();
    resetPickupLocation();
    updatePickupFee();
    tickReservationDateTime('');
    loadAvailableStaff(''); // fetch once — the date only changes if the modal is left open past midnight

    if (window.newResClockInterval) clearInterval(window.newResClockInterval);
    window.newResClockInterval = setInterval(() => tickReservationDateTime(''), 1000);

    openModal('newReservationModal');
    initPickupMap(); // after the modal is visible, so the map can measure itself
}

// ── Edit Reservation (Admin: anytime. Employee: until 30-min lockout,
//    after which the button reads "Request to Edit" and submitting routes
//    through Admin approval automatically — server-side enforced.) ──────────
function handleEditReservation() {
    const data = window.currentReservationData;
    if (!data) return;

    document.getElementById('edit_res_id').value = data.id;
    document.getElementById('edit_reservation_method').value = data.reservation_method || '';
    document.getElementById('edit_informant_name').value = data.family_name || '';
    // Older reservations may hold a typed-in relationship that isn't in the list: keep it selectable.
    const relationshipSelect = document.getElementById('edit_informant_relationship');
    const relationship = data.informant_relationship || '';
    if (relationship && !Array.from(relationshipSelect.options).some(option => option.value === relationship)) {
        relationshipSelect.add(new Option(relationship, relationship));
    }
    relationshipSelect.value = relationship;
    document.getElementById('edit_informant_address').value = data.informant_address || '';
    document.getElementById('edit_deceased_first_name').value = data.deceased_first_name || '';
    document.getElementById('edit_deceased_middle_name').value = data.deceased_middle_name || '';
    document.getElementById('edit_deceased_family_name').value = data.deceased_family_name || '';
    document.getElementById('edit_pickup_location').value = data.pickup_location || '';
    document.getElementById('edit_pickup_address').value = data.pickup_address || '';
    document.getElementById('edit_contact_number_1').value = data.phone_number || '';
    document.getElementById('edit_contact_number_2').value = data.contact_number_2 || '';
    document.getElementById('edit_email').value = data.email || '';
    document.getElementById('edit_reservation_date').value = data.reservation_date || '';
    document.getElementById('edit_reservation_time').value = (data.reservation_time || '').slice(0, 5);
    document.getElementById('edit_status').value = data.status || 'pending';
    document.getElementById('edit_additional_notes').value = data.additional_notes || '';


    // Driver / Helper: preselect current assignment, then load who else is free that day
    document.getElementById('edit_driver_id').dataset.preselect = data.driver_id || '';
    document.getElementById('edit_helper_id').dataset.preselect = data.helper_id || '';
    loadAvailableStaff('edit_');

    // Restore checked requirements (shared checkbox name across all three sections)
    let checklist = [];
    try { checklist = data.requirements_checklist ? JSON.parse(data.requirements_checklist) : []; } catch (e) { checklist = []; }
    document.querySelectorAll('#editReservationForm input[name="requirements_checklist[]"]').forEach(cb => {
        cb.checked = checklist.includes(cb.value);
    });


    const locked = computeReservationLock(data).locked && !window.IS_ADMIN;
    document.getElementById('editLockNotice').style.display = locked ? 'block' : 'none';
    document.getElementById('editReservationTitle').textContent = locked ? 'Request to Edit Reservation' : 'Edit Reservation';
    document.getElementById('editSaveBtn').textContent = locked ? 'Submit Request' : 'Save Changes';

    closeModal('viewReservationModal');
    openModal('editReservationModal');
}

async function submitEditReservation() {
    const form = document.getElementById('editReservationForm');
    const formData = new FormData(form);

    try {
        const response = await fetch('../api/update_reservation.php', { method: 'POST', body: formData });
        const result = await response.json();

        if (result.success) {
            window.FIS.showToast(result.message || (result.pending_approval ? 'Submitted for Admin approval.' : 'Reservation updated!'), result.pending_approval ? 'info' : 'success');
            closeModal('editReservationModal');
            setTimeout(() => window.location.reload(), 1200);
        } else {
            window.FIS.showToast(result.message || 'Failed to update reservation', 'error');
        }
    } catch (error) {
        console.error('Reservation update error', error);
        window.FIS.showToast('An error occurred. Please try again.', 'error');
    }
}

// ── Cancel / Request Cancellation ────────────────────────────────────────
function handleCancelReservation() {
    const data = window.currentReservationData;
    if (!data) return;
    // Contracted reservations go through the fee rules, never the plain status update.
    if (window.PICKUP_CONTRACTS[data.id]) {
        if (!window.CAN_RESOLVE_PICKUP_FEES) {
            window.FIS.showToast('Only an Admin or Head Manager can cancel a reservation with a pick-up contract.', 'error');
            return;
        }
        closeModal('viewReservationModal');
        openCancelDialog(data.id);
        return;
    }
    const locked = computeReservationLock(data).locked && !window.IS_ADMIN;
    const confirmMsg = locked
        ? 'This reservation now requires Admin approval to cancel. Submit a cancellation request?'
        : 'Cancel this reservation?';
    if (!confirm(confirmMsg)) return;
    closeModal('viewReservationModal');
    updateReservationStatus(data.id, 'cancelled');
}

// ── Pick-up contract actions (server re-checks role, CSRF and fee state) ──
let pcActiveReservationId = null;

async function postPickupAction(action, reservationId, extra = {}) {
    const body = new FormData();
    body.append('action', action);
    body.append('reservation_id', reservationId);
    body.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    Object.entries(extra).forEach(([key, value]) => body.append(key, value));
    try {
        const response = await fetch('../api/pickup_contract.php', { method: 'POST', body });
        return await response.json();
    } catch (e) {
        return { success: false, message: 'Network error — nothing was changed.' };
    }
}

function pesoLabel(amount) {
    return '₱ ' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function markPickedUp(reservationId) {
    const contract = window.PICKUP_CONTRACTS[reservationId];
    if (!contract) return;
    pcActiveReservationId = reservationId;
    document.getElementById('pcPickedUpName').textContent = contract.deceased;
    document.getElementById('pcPickedUpFee').textContent = pesoLabel(contract.fee);
    document.getElementById('pcPickedUpError').hidden = true;
    setPickedUpBusy(false);
    openModal('pcPickedUpDialog');
}

function setPickedUpBusy(busy) {
    const confirmBtn = document.getElementById('pcPickedUpConfirm');
    document.getElementById('pcPickedUpCancel').disabled = busy;
    confirmBtn.disabled = busy;
    confirmBtn.setAttribute('aria-busy', busy ? 'true' : 'false');
    confirmBtn.innerHTML = busy ? '<span class="pc-spinner" aria-hidden="true"></span>Saving…' : 'Mark Picked Up';
}

async function confirmPickedUp() {
    const errorBox = document.getElementById('pcPickedUpError');
    errorBox.hidden = true;
    setPickedUpBusy(true);
    const result = await postPickupAction('mark_picked_up', pcActiveReservationId);
    if (result.success) {
        closeModal('pcPickedUpDialog');
        window.FIS.showToast(result.message || 'Marked as picked up', 'success');
        setTimeout(() => window.location.reload(), 700);
        return;
    }
    setPickedUpBusy(false);
    errorBox.textContent = result.message || 'Request failed';
    errorBox.hidden = false;
}

function openCancelDialog(reservationId) {
    const contract = window.PICKUP_CONTRACTS[reservationId];
    if (!contract) return;
    pcActiveReservationId = reservationId;
    const text = document.getElementById('pcCancelText');
    const chargeBlock = document.getElementById('pcCancelChargeBlock');
    const confirmBtn = document.getElementById('pcCancelConfirm');
    document.getElementById('pcCancelReason').value = '';
    document.getElementById('pcCancelError').hidden = true;
    if (contract.picked_up) {
        text.textContent = `${contract.deceased} was already picked up. Per the signed contract, the retrieval fee will be charged.`;
        document.getElementById('pcCancelFee').textContent = pesoLabel(contract.fee);
        chargeBlock.hidden = false;
        confirmBtn.textContent = 'Cancel & Charge';
    } else {
        text.textContent = `${contract.deceased} has not been picked up yet, so no retrieval fee applies.`;
        chargeBlock.hidden = true;
        confirmBtn.textContent = 'Cancel Reservation';
    }
    openModal('pcCancelDialog');
}

async function confirmPickupCancel() {
    const contract = window.PICKUP_CONTRACTS[pcActiveReservationId];
    const reasonField = document.getElementById('pcCancelReason');
    const errorBox = document.getElementById('pcCancelError');
    const reason = reasonField.value.trim();
    errorBox.hidden = true;
    if (contract.picked_up && !reason) {
        errorBox.textContent = 'Enter a reason for cancellation.';
        errorBox.hidden = false;
        reasonField.focus();
        return;
    }
    const btn = document.getElementById('pcCancelConfirm');
    btn.disabled = true;
    const result = await postPickupAction('cancel', pcActiveReservationId, { cancel_reason: reason });
    if (!result.success) {
        // Nothing was saved (the server rolled back). Stay in the dialog; the typed reason is kept.
        btn.disabled = false;
        errorBox.textContent = result.message || 'Could not cancel the reservation. Nothing was changed.';
        errorBox.hidden = false;
        return;
    }
    window.FIS.showToast(result.message, 'success');
    if (result.redirect) {
        // Charged: open the unpaid retrieval fee bill (billing.php?soa=ID). Button stays disabled.
        window.location.href = result.redirect;
        return;
    }
    closeModal('pcCancelDialog');
    setTimeout(() => window.location.reload(), 900);
}

function openContinueDialog(reservationId) {
    const contract = window.PICKUP_CONTRACTS[reservationId];
    if (!contract) return;
    pcActiveReservationId = reservationId;
    document.getElementById('pcContinueFee').textContent = pesoLabel(contract.fee);
    setContinueBusy(false);
    document.getElementById('pcContinueError').hidden = true;
    openModal('pcContinueDialog');
}

function setContinueBusy(busy) {
    const confirmBtn = document.getElementById('pcContinueConfirm');
    document.getElementById('pcContinueCancel').disabled = busy;
    confirmBtn.disabled = busy;
    confirmBtn.setAttribute('aria-busy', busy ? 'true' : 'false');
    confirmBtn.innerHTML = busy ? '<span class="pc-spinner" aria-hidden="true"></span>Continuing…' : 'Continue';
}

async function confirmPickupContinue() {
    const errorBox = document.getElementById('pcContinueError');
    errorBox.hidden = true;
    setContinueBusy(true);
    const result = await postPickupAction('continue', pcActiveReservationId);

    if (result.success && result.redirect) {
        closeModal('pcContinueDialog');
        window.FIS.showToast('Moved to Deceased Registry', 'success');
        // Buttons stay disabled until the redirect so the action can't be sent twice.
        setTimeout(() => { window.location.href = result.redirect; }, 600);
        return;
    }
    setContinueBusy(false);
    errorBox.textContent = result.message || 'Could not continue to services. Nothing was changed.';
    errorBox.hidden = false;
}

async function submitNewReservation() {
    const form = document.getElementById('newReservationForm');
    updateContractGate();
    if (document.getElementById('newResSubmitBtn').disabled) {
        form.reportValidity();
        window.FIS.showToast('Complete the form, agree to the contract and sign first.', 'error');
        return;
    }
    document.getElementById('signature_data').value = pcPad.canvas.toDataURL('image/png');
    const formData = new FormData(form);

    try {
        // Send as FormData so file inputs (if any) are preserved and server receives proper encoding
        const response = await fetch('../api/create_reservation.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (result.success) {
            window.FIS.showToast('Reservation created successfully!', 'success');
            closeModal('newReservationModal');
            form.reset();
            clearSignaturePad();
            // Refresh calendar immediately if present
            if (typeof refreshCalendarAjax === 'function') {
                refreshCalendarAjax();
            }
            // Also reload reservation list after a short delay to keep other parts in sync
            setTimeout(() => window.location.reload(), 1200);
        } else {
            window.FIS.showToast(result.message || 'Failed to create reservation', 'error');
        }
    } catch (error) {
        console.error('Reservation submission error', error);
        window.FIS.showToast('An error occurred. Please try again.', 'error');
    }
}

// Poll calendar every 30 seconds and refresh calendar container via AJAX
async function refreshCalendarAjax() {
    try {
        const service = document.getElementById('serviceFilter') ? document.getElementById('serviceFilter').value : 'all';
        const url = `?month=${currentMonth}&year=${currentYear}&service=${service}&ajax=calendar`;
        const resp = await fetch(url, { cache: 'no-store' });
        if (!resp.ok) return;
        const html = await resp.text();
        const layout = document.querySelector('.reservation-layout') || document;
        const container = layout.querySelector('.calendar-container');
        if (container) {
            // Parse returned HTML and replace the calendar node only
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newContainer = doc.querySelector('.calendar-container');
            if (newContainer) {
                container.replaceWith(newContainer);
            }
        }
    } catch (e) {
        console.error('Calendar refresh failed', e);
    }
}

// Start polling after page load (ensure we don't register multiple intervals)
if (!window._FIS_calendarPolling) {
    window._FIS_calendarPolling = true;
    setInterval(refreshCalendarAjax, 30000);
}

function toggleCalendarExpand(btn) {
    const container = document.querySelector('.calendar-container');
    if (!container) return;
    const isExpanded = container.classList.toggle('calendar-expanded');
    btn.classList.toggle('active', isExpanded);
    btn.title = isExpanded ? 'Collapse calendar' : 'Expand calendar';
    const icon = btn.querySelector('svg');
    if (icon) {
        icon.innerHTML = isExpanded
            ? '<path d="M9 3h2v5h5v2H9V3zM3 10h5v7H6v-5H3v-2zm6 4h2v7h-2v-7zm7-7h2v2h-5V3h2v4z"/>'
            : '<path d="M3 3h7v2H5v5H3V3zm11 0h7v7h-2V5h-5V3zM3 14h2v5h5v2H3v-7zm16 5h-5v2h7v-7h-2v5z"/>';
    }
}

function initReservationSearch() {
    const searchInput = document.getElementById('searchInput');
    const reservationList = document.querySelector('.reservation-list');

    if (!searchInput || !reservationList) {
        return;
    }

    const reservationRows = Array.from(reservationList.querySelectorAll('.res-card-item')).map((item) => {
        const name = (item.querySelector('.res-card-name')?.textContent || '').trim();
        const details = (item.querySelector('.res-card-grid')?.textContent || '').replace(/\s+/g, ' ').trim();

        return {
            item,
            name,
            haystack: `${name} ${details}`.toLowerCase()
        };
    });

    if (!reservationRows.length) {
        return;
    }

    const emptyState = document.createElement('p');
    emptyState.className = 'no-data search-empty-state';
    emptyState.textContent = 'No matching reservations found';
    emptyState.hidden = true;
    reservationList.insertAdjacentElement('afterend', emptyState);

    function applySearch(query) {
        const term = query.trim().toLowerCase();
        let visibleCount = 0;

        reservationRows.forEach((row) => {
            const isMatch = !term || row.haystack.includes(term);
            row.item.style.display = isMatch ? '' : 'none';
            if (isMatch) {
                visibleCount += 1;
            }
        });

        emptyState.hidden = visibleCount > 0;
    }

    searchInput.addEventListener('input', () => {
        applySearch(searchInput.value);
    });
}

initReservationSearch();

// Search bar extras: clear button and "/" to focus. Clearing fires the same input event the filters listen to.
(function initSearchBarControls() {
    const input = document.getElementById('searchInput');
    const clear = document.getElementById('searchClear');
    const kbd = document.getElementById('searchKbd');
    if (!input || !clear) return;
    const sync = () => {
        const hasText = input.value !== '';
        clear.hidden = !hasText;
        if (kbd) kbd.hidden = hasText;
    };
    input.addEventListener('input', sync);
    clear.addEventListener('click', () => {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
    });
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape' && input.value) {
            e.preventDefault();
            clear.click();
        }
    });
    document.addEventListener('keydown', e => {
        const tag = (e.target.tagName || '').toLowerCase();
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || ['input', 'textarea', 'select'].includes(tag) || e.target.isContentEditable) return;
        if (document.querySelector('.modal.show')) return;
        e.preventDefault();
        input.focus();
    });
    sync();
})();

// ── Pick-up Outcomes: segmented filter (client-side) combined with the existing search box ──
function initOutcomeFilter() {
    const list = document.getElementById('outcomeList');
    const segments = document.querySelectorAll('.res-card-segment');
    if (!list || !segments.length) return;
    const searchInput = document.getElementById('searchInput');
    const emptyBox = document.getElementById('outcomeEmpty');
    const emptyText = document.getElementById('outcomeEmptyText');
    const cards = Array.from(list.querySelectorAll('[data-outcome]')).map(card => ({
        card,
        outcome: card.dataset.outcome,
        haystack: card.textContent.replace(/\s+/g, ' ').toLowerCase()
    }));
    let active = 'all';

    function apply() {
        const term = (searchInput?.value || '').trim().toLowerCase();
        let visible = 0;
        cards.forEach(item => {
            const show = (active === 'all' || item.outcome === active) && (!term || item.haystack.includes(term));
            item.card.hidden = !show;
            if (show) visible++;
        });
        emptyBox.hidden = visible > 0;
        if (!visible) {
            const label = document.querySelector(`.res-card-segment[data-outcome-filter="${active}"]`)?.dataset.outcomeLabel || '';
            emptyText.textContent = term
                ? 'No matching records for this search.'
                : (active === 'all' ? 'No pick-up outcomes recorded yet.' : `No '${label}' records yet.`);
        }
    }

    segments.forEach(segment => segment.addEventListener('click', () => {
        active = segment.dataset.outcomeFilter;
        segments.forEach(s => {
            const on = s === segment;
            s.classList.toggle('active', on);
            s.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        apply();
    }));
    searchInput?.addEventListener('input', apply);
    apply();
}

initOutcomeFilter();
</script>

<!-- Pending Reservation Change Requests (Admin approval) -->
<div id="pendingApprovalsModal" class="modal dr-modal">
    <div class="modal-content dr-modal-content reservation-modal-content">
        <div class="dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">✓</div>
                <div class="dr-modal-hero-text">
                    <h3 class="dr-modal-title">Pending Reservation Changes</h3>
                    <p class="dr-modal-subtitle">Review approval requests before they are applied.</p>
                </div>
                <button type="button" class="dr-modal-close" onclick="closeModal('pendingApprovalsModal')" aria-label="Close">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>
        <div class="dr-modal-body reservation-modal-body">
            <div id="pendingApprovalsList">
                <?php if (empty($pendingChangeRequests)): ?>
                    <p class="approval-empty">No pending requests.</p>
                <?php else: foreach ($pendingChangeRequests as $req): ?>
                    <?php
                    $requestChanges = json_decode($req['changes_json'] ?? '', true);
                    if (is_array($requestChanges)) {
                        $requestChanges = array_filter($requestChanges, function ($value, $field) {
                            if ($field === 'arrangement_type') return false;
                            if ($value === null || $value === '' || $value === 'null') return false;
                            if (is_array($value) && empty($value)) return false;
                            return true;
                        }, ARRAY_FILTER_USE_BOTH);
                    }
                    ?>
                    <div class="approval-request" id="crq-<?php echo (int)$req['id']; ?>">
                        <div class="approval-request-head">
                            <div>
                                <span class="approval-request-type"><?php echo htmlspecialchars(ucfirst($req['request_type'])); ?> request</span>
                                <strong><?php echo htmlspecialchars($req['family_name'] ?? 'Reservation #' . $req['reservation_id']); ?></strong>
                            </div>
                            <span class="approval-request-id">#<?php echo (int)$req['reservation_id']; ?></span>
                        </div>
                        <div class="approval-request-meta">
                            Requested by <?php echo htmlspecialchars($req['requested_by_name'] ?? 'Staff'); ?>
                            <span>•</span>
                            <?php echo htmlspecialchars(trim(($req['reservation_date'] ?? '') . ' ' . ($req['reservation_time'] ?? ''))); ?>
                        </div>
                        <?php if (is_array($requestChanges) && !empty($requestChanges)): ?>
                            <div class="approval-changes">
                                <div class="approval-changes-title">Requested changes</div>
                                <?php foreach ($requestChanges as $field => $value): ?>
                                    <?php
                                    if (in_array($field, ['driver_id', 'helper_id'], true)) {
                                        $value = $staffNameById[(int)$value] ?? ('Staff #' . (int)$value);
                                    }
                                    ?>
                                    <div class="approval-change-row">
                                        <span><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $field))); ?></span>
                                        <strong><?php echo htmlspecialchars(is_scalar($value) ? (string)$value : json_encode($value)); ?></strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div class="approval-actions">
                            <?php if (canBtn('approvals', 'approve')): ?>
                            <button type="button" class="btn btn-primary" onclick="reviewChangeRequest(<?php echo (int)$req['id']; ?>, 'approve')">Approve</button>
                            <button type="button" class="btn btn-secondary" onclick="reviewChangeRequest(<?php echo (int)$req['id']; ?>, 'reject')">Reject</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
        <div class="dr-modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('pendingApprovalsModal')">Close</button>
        </div>
    </div>
</div>

<script>
async function reviewChangeRequest(id, decision) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const res = await makeRequest('api/reservation_change_requests.php', 'POST', { id, decision, csrf_token: csrfToken });
    if (res && res.success) {
        showToast('Request ' + decision + 'd', 'success');
        const row = document.getElementById('crq-' + id);
        if (row) row.remove();
        setTimeout(() => window.location.reload(), 700);
    } else {
        showToast((res && res.message) || 'Failed to process request', 'error');
    }
}
</script>

<style>
.dr-modal {
    z-index: 3000;
}

.dr-modal-content {
    width: min(100%, 760px);
    max-height: 82vh;
    border-radius: 18px;
    overflow: hidden;
}

.dr-modal-hero {
    position: relative;
    background: #ffffff;
    border-bottom: 0.5px solid rgba(60,60,67,0.14);
    flex-shrink: 0;
}

.dr-modal-hero-inner {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 18px 22px 16px;
}

.dr-modal-hero-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--color-primary);
    background: #ecfdf5;
    border: 1px solid #c8e6c9;
    font-size: 1.6rem;
    line-height: 1;
    font-weight: 700;
    flex-shrink: 0;
}

.dr-modal-hero-text { flex: 1; min-width: 0; }
.dr-modal-title { margin: 0 0 2px; font-size: 1.05rem; font-weight: 800; color: var(--color-text-primary); letter-spacing: -0.01em; }
.dr-modal-subtitle { margin: 0; font-size: .80rem; color: var(--color-text-muted); line-height: 1.4; }
.dr-modal-close {
    width: 36px; height: 36px; border-radius: 10px; border: 1px solid transparent; background: transparent; color: var(--color-text-muted); cursor: pointer; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.dr-modal-close:hover { background: #f3f4f6; color: #111827; border-color: #e5e7eb; }
.dr-modal-close svg { width: 16px; height: 16px; }
.dr-modal-hero-accent { display: none; }

.reservation-modal-body {
    max-height: calc(82vh - 150px);
    overflow-y: auto;
    padding: 18px 22px 12px;
}

.reservation-modal-body .form-row {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 14px;
    margin-bottom: 10px;
}

.reservation-modal-body .form-section-title {
    margin: 18px 0 12px;
    font-size: 0.76rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--color-primary);
    font-weight: 800;
}

.reservation-modal-body .form-group {
    margin-bottom: 12px;
}

.reservation-modal-body .form-group label,
.reservation-modal-body .field label,
.reservation-modal-body .form-field label {
    margin-bottom: 6px;
}

.reservation-modal-body textarea {
    min-height: 88px;
}

/* ══════════════════════════════
   PAGE SHELL
══════════════════════════════ */
.main-content:has(.pu-page) { background: #F4F2EE; }

.pu-page {
    font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", Inter, system-ui, sans-serif;
    color: #1D1D1F;
    -webkit-font-smoothing: antialiased;
}

/* ── Page header ── */
.page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 28px;
}
.page-eyebrow {
    font-size: 13px;
    font-weight: 600;
    color: var(--color-accent-ink);
    margin-bottom: 4px;
}
.page-header h2 {
    margin: 0;
    font-size: 34px;
    font-weight: 700;
    letter-spacing: -0.025em;
    line-height: 1.1;
    color: #1D1D1F;
    text-transform: none;
}

.add-btn {
    height: 44px;
    padding: 0 20px;
    background: var(--color-primary);
    color: #fff;
    border: none;
    border-radius: 999px;
    font: inherit;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: background 0.15s ease, transform 0.12s ease;
}
.add-btn:hover { background: var(--color-primary-hover); }
.add-btn:active { transform: scale(0.98); }

.pu-page :is(button, input, select, .filter-select):focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(31, 51, 46, 0.3);
}

/* Auto-filled, read-only Date/Time (the moment a slot is reserved) */
#newReservationForm input[readonly],
#editReservationForm input[readonly] {
    background: #f3f4f6;
    color: #4b5563;
    cursor: not-allowed;
}

/* ── Status cards ── */
.pu-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
    margin-bottom: 28px;
}
.pu-stat-card {
    background: #FFFFFF;
    border-radius: 18px;
    padding: 18px 20px;
    box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04);
}
.pu-stat-label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 500;
    color: var(--color-text-muted);
}
.pu-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    flex-shrink: 0;
}
.pu-stat-value {
    margin-top: 8px;
    font-size: 34px;
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    color: #1D1D1F;
}

.dot-pending   { background: var(--color-danger); }
.dot-confirmed { background: #30A46C; }
.dot-completed { background: #0B6FA4; }
.dot-cancelled { background: #8E8E93; }

/* ── Segmented control (tabs) ── */
.records-shell { margin: 0; }

.records-tabs {
    display: inline-flex;
    gap: 2px;
    padding: 2px;
    margin-bottom: 24px;
    background: rgba(118,118,128,0.12);
    border-radius: 12px;
}
.tab-btn {
    appearance: none;
    border: none;
    background: transparent;
    color: #3A3A3C;
    font: inherit;
    font-size: 14px;
    font-weight: 500;
    min-height: 40px;
    padding: 0 20px;
    border-radius: 10px;
    cursor: pointer;
    transition: background 0.2s ease, box-shadow 0.2s ease, color 0.2s ease;
}
.tab-btn:hover:not(.active) { color: #1D1D1F; }
.tab-btn.active {
    background: #FFFFFF;
    color: #1D1D1F;
    font-weight: 600;
    box-shadow: 0 1px 3px rgba(0,0,0,.12), 0 1px 1px rgba(0,0,0,.04);
}

.tab-panel { display: none; }
.tab-panel.active { display: block; }

/* ── Two-column layout ── */
.reservation-layout {
    display: grid;
    grid-template-columns: 360px minmax(0, 1fr);
    gap: 24px;
    align-items: start;
}

/* ══════════════════════════════
   CALENDAR
══════════════════════════════ */
.calendar-container {
    background: #FFFFFF;
    border-radius: 20px;
    padding: 20px;
    box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04);
    color: #1D1D1F;
}
.cal-title-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-bottom: 16px;
}
.cal-month-pill {
    font-size: 20px;
    font-weight: 600;
    letter-spacing: -0.015em;
    color: #1D1D1F;
}
.cal-year { color: var(--color-accent-ink); }
.cal-actions { display: flex; gap: 6px; }

.cal-nav-btn {
    position: relative;
    width: 36px;
    height: 36px;
    border: none;
    border-radius: 50%;
    background: rgba(118,118,128,0.12);
    color: #1D1D1F;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background 0.15s ease;
}
/* Extend the hit area to 44px without enlarging the visual bubble */
.cal-nav-btn::before { content: ""; position: absolute; inset: -4px; }
.cal-nav-btn:hover { background: rgba(118,118,128,0.2); }
.cal-expand-btn.active { background: var(--color-primary); color: #fff; }

.cal-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    row-gap: 2px;
}
.cal-dow {
    text-align: center;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.06em;
    color: var(--color-text-muted);
    padding: 4px 0 8px;
}
.cal-dow abbr { text-decoration: none; border: none; cursor: default; }

.cal-day {
    min-height: 46px;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 1px 0;
    position: relative;
}
.cal-day-num {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    font-weight: 400;
    color: #1D1D1F;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
}
.cal-day.other-month .cal-day-num { color: #C7C7CC; }
.cal-day.today .cal-day-num {
    box-shadow: inset 0 0 0 2px var(--color-accent);
    color: var(--color-accent-ink);
    font-weight: 600;
}
.cal-day.selected .cal-day-num {
    background: var(--color-primary);
    box-shadow: none;
    color: #fff;
    font-weight: 600;
}

.cal-dots {
    display: flex;
    gap: 3px;
    justify-content: center;
    align-items: center;
    margin-top: 2px;
    height: 6px;
}
.cal-dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    cursor: pointer;
    flex-shrink: 0;
}
.cal-dot-more {
    font-size: 9px;
    font-weight: 600;
    color: var(--color-text-muted);
    line-height: 1;
}

.cal-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 16px;
    margin-top: 14px;
    padding-top: 14px;
    border-top: 0.5px solid rgba(60,60,67,0.18);
}
.cal-legend-item { display: inline-flex; align-items: center; gap: 6px; }
.cal-legend-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
.cal-legend-label { font-size: 12px; color: var(--color-text-muted); }

/* Expanded overlay */
.calendar-expanded {
    position: fixed !important;
    inset: 40px !important;
    z-index: 9999 !important;
    padding: 32px !important;
    border-radius: 24px !important;
    box-shadow: 0 24px 80px rgba(0,0,0,0.25) !important;
    overflow: auto !important;
}
.calendar-expanded .cal-day { min-height: 72px; }
.calendar-expanded .cal-day-num { width: 40px; height: 40px; font-size: 17px; }

/* ══════════════════════════════
   LEFT PANEL
══════════════════════════════ */
.left-panel {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.quick-stats-box {
    background: var(--color-primary);
    border-radius: 20px;
    padding: 20px 22px;
    color: #fff;
}
.quick-stats-title {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--color-accent-soft);
    margin-bottom: 8px;
}
.qs-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 9px 0;
    border-bottom: 0.5px solid rgba(255,255,255,0.12);
    font-size: 15px;
}
.qs-row:last-child { border-bottom: none; padding-bottom: 0; }
.qs-label { color: rgba(255,255,255,0.75); }
.qs-value {
    font-size: 17px;
    font-weight: 700;
    color: #fff;
    font-variant-numeric: tabular-nums;
}

/* ══════════════════════════════
   RIGHT PANEL
══════════════════════════════ */
.right-panel {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}

.filter-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
/* Search bar: white pill on the page background, like the cards around it */
.filter-search-wrap {
    position: relative;
    flex: 1 1 220px;
}
.search-icon {
    position: absolute;
    left: 18px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--color-primary);
    pointer-events: none;
}
.filter-input {
    width: 100%;
    height: 52px;
    padding: 0 84px 0 48px;
    border: 1px solid var(--color-border);
    border-radius: 999px;
    background: var(--color-surface);
    box-shadow: var(--shadow-card);
    color: var(--color-text-primary);
    font: inherit;
    font-size: 15px;
    box-sizing: border-box;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.filter-input::placeholder { color: var(--color-text-muted); }
.filter-input:hover { border-color: var(--color-border-strong); }
.filter-input:focus {
    outline: none;
    border-color: var(--color-accent);
    box-shadow: 0 0 0 4px rgba(212, 169, 10, 0.16), var(--shadow-card);
}
/* Our own clear button replaces the browser's */
.filter-input::-webkit-search-cancel-button { -webkit-appearance: none; appearance: none; }
.filter-clear {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    width: 28px;
    height: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: none;
    border-radius: 50%;
    background: var(--color-neutral-soft);
    color: var(--color-text-secondary);
    cursor: pointer;
}
.filter-clear:hover { background: rgba(118,118,128,0.22); color: var(--color-text-primary); }
.filter-clear:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--color-focus-ring); }
.filter-kbd {
    position: absolute;
    right: 16px;
    top: 50%;
    transform: translateY(-50%);
    min-width: 24px;
    height: 24px;
    padding: 0 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--color-border-strong);
    border-bottom-width: 2px;
    border-radius: 6px;
    background: var(--color-surface-muted);
    color: var(--color-text-muted);
    font: 600 12px/1 inherit;
    pointer-events: none;
}
.filter-search-wrap:focus-within .filter-kbd,
.filter-clear[hidden],
.filter-kbd[hidden] { display: none; }
@media (max-width: 640px) {
    .filter-input { height: 48px; padding-right: 52px; }
    .filter-kbd { display: none; }
}

.search-empty-state { padding-top: 16px; }

.filter-select {
    display: inline-flex;
    align-items: center;
    height: 44px;
    padding: 0 36px 0 16px;
    border: none;
    border-radius: 12px;
    background-color: #FFFFFF;
    background-image: url("data:image/svg+xml,%3Csvg width='10' height='14' viewBox='0 0 10 14' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M1.5 5L5 1.5L8.5 5M1.5 9L5 12.5L8.5 9' stroke='%236E6E73' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
    box-shadow: 0 1px 2px rgba(0,0,0,.06), 0 0 0 0.5px rgba(0,0,0,.08);
    color: #1D1D1F;
    font: inherit;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    appearance: none;
    box-sizing: border-box;
    white-space: nowrap;
}
span.filter-select { cursor: default; }

/* Reservations card */
.res-card {
    background: #FFFFFF;
    border-radius: 20px;
    padding: 20px 24px 24px;
    box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04);
    color: #1D1D1F;
    display: flex;
    flex-direction: column;
}
.res-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}
.res-card-title {
    margin: 0;
    font-family: inherit;
    font-size: 20px;
    font-weight: 600;
    letter-spacing: -0.015em;
    color: #1D1D1F;
}
.pu-badge {
    flex-shrink: 0;
    padding: 4px 10px;
    border-radius: 999px;
    background: rgba(201,162,39,0.16);
    color: var(--color-accent-ink);
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.pu-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 48px 16px 40px;
}
.pu-empty-icon {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: rgba(31,51,46,0.08);
    color: var(--color-primary);
    display: flex;
    align-items: center;
    justify-content: center;
}
.pu-empty-title {
    margin: 16px 0 0;
    font-size: 17px;
    font-weight: 600;
    color: #1D1D1F;
}
.pu-empty-text {
    margin: 6px 0 0;
    max-width: 320px;
    font-size: 14px;
    line-height: 1.45;
    color: var(--color-text-muted);
}
.pu-soft-btn {
    margin-top: 20px;
    height: 44px;
    padding: 0 20px;
    border: none;
    border-radius: 999px;
    background: rgba(31,51,46,0.1);
    color: var(--color-primary);
    font: inherit;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s ease;
}
.pu-soft-btn:hover { background: rgba(31,51,46,0.16); }

/* Reservation list */
.reservation-list,
.res-card-list {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

/* ── Reservation card ── */
/* Vertical stack: header → details grid → action bar, each full width. */
.res-card-item {
    display: flex;
    flex-direction: column;
    min-width: 0;
    background: #FFFFFF;
    border: 1px solid #EAE6DF;
    border-radius: 16px;
    overflow: hidden;
    transition: box-shadow 0.15s ease;
}
.res-card-item[onclick] { cursor: pointer; }
.res-card-item[onclick]:hover { box-shadow: 0 4px 16px rgba(0,0,0,.06); }

.res-card-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
    padding: 20px 22px 16px;
}
.res-card-who { display: flex; align-items: center; gap: 14px; min-width: 0; flex: 1 1 240px; }
.res-card-avatar {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(31,51,46,0.08);
    color: var(--color-primary);
    font-size: 16px;
    font-weight: 700;
}
.res-card-titles { min-width: 0; }
.res-card-name {
    margin: 0;
    font-size: 19px;
    font-weight: 700;
    letter-spacing: -0.015em;
    color: #1D1D1F;
    overflow-wrap: break-word;
    word-break: normal;
}
.res-card-name-empty { color: #8E8E93; }
.res-card-sub {
    margin-top: 2px;
    font-size: 13px;
    color: var(--color-text-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.res-card-badges { display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end; }
.res-card-badge {
    padding: 5px 10px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
.res-card-status-pending   { color: #A3262B; background: #FDF1F1; }
.res-card-status-confirmed { color: #1C6B45; background: #DDF1E5; }
.res-card-status-completed { color: #0B6FA4; background: rgba(11,111,164,0.10); }
.res-card-status-cancelled { color: #545458; background: rgba(142,142,147,0.16); }
.res-card-fee-pending { color: var(--color-accent-ink); background: rgba(201,162,39,.15); }
.res-card-fee-charged { color: #A3262B; background: #FDF1F1; }
.res-card-fee-waived  { color: #1C6B45; background: #DDF1E5; }
.res-card-picked      { color: #1C6B45; background: #DDF1E5; }
.res-card-not-picked  { color: #545458; background: rgba(142,142,147,0.16); }

.res-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(200px, 100%), 1fr));
    gap: 18px 24px;
    margin: 0;
    padding: 18px 22px;
    background: #FBFAF8;
    border-top: 1px solid #F0EDE7;
    border-bottom: 1px solid #F0EDE7;
}
.res-card-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.res-card-label {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--color-text-muted);
    white-space: nowrap;
}
.res-card-value {
    margin: 0;
    font-size: 15px;
    font-weight: 500;
    line-height: 1.4;
    color: #1D1D1F;
    overflow-wrap: break-word;
    word-break: normal;
}
/* Phone numbers, times, money and timestamps never split across lines. */
.res-card-nowrap { white-space: nowrap; }
.res-card-empty { color: #8E8E93; }
.res-card-fee { font-weight: 700; }
.res-card-fee s { color: #8E8E93; font-weight: 500; }
.res-card-item:not(:has(.res-card-actions)) .res-card-grid { border-bottom: 0; }

.res-card-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px;
    padding: 6px 12px;
}
.res-card-spacer { flex: 1; }
.res-card-action {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    min-height: 44px;
    padding: 0 10px;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: #1D1D1F;
    font: inherit;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}
.res-card-action:hover { background: rgba(118,118,128,0.08); }
.res-card-action-green { color: #1C6B45; }
.res-card-action-red   { color: #C62D33; }

.res-card-link { color: var(--color-primary); font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
.res-card-link:hover { color: var(--color-primary-hover); }
.res-card-item[hidden] { display: none; }

/* ── Pick-up Outcomes ── */
.res-card-outcomes { margin-top: 16px; }
.res-card-outcome-waived  { color: #1C6B45; background: #DDF1E5; }
.res-card-outcome-charged { color: #A3262B; background: #FDF1F1; }
.res-card-outcome-none    { color: #3A3A3C; background: #EFEEEC; }

.res-card-segments {
    display: flex;
    flex-wrap: wrap;
    gap: 2px;
    width: fit-content;
    max-width: 100%;
    padding: 2px;
    margin-bottom: 16px;
    border-radius: 12px;
    background: rgba(118,118,128,0.12);
}
.res-card-segment {
    min-height: 40px;
    padding: 0 14px;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: #3A3A3C;
    font: inherit;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: background 0.2s ease, box-shadow 0.2s ease;
}
.res-card-segment:hover:not(.active) { color: #1D1D1F; }
.res-card-segment.active {
    background: #FFFFFF;
    color: #1D1D1F;
    font-weight: 600;
    box-shadow: 0 1px 3px rgba(0,0,0,.12), 0 1px 1px rgba(0,0,0,.04);
}
.res-card-segment:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(31,51,46,0.3); }
.res-card-segment-count { color: var(--color-text-muted); font-variant-numeric: tabular-nums; }

.res-card-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 16px;
}
.res-card-tile {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 14px 16px;
    border-radius: 14px;
    background: #FFFFFF;
    border: 1px solid #EAE6DF;
}
.res-card-tile-value { font-size: 20px; font-weight: 700; color: #1D1D1F; font-variant-numeric: tabular-nums; }
.res-card-tile-red { color: #C62D33; }
.res-card-tile-sub { font-size: 12px; color: var(--color-text-muted); }

.res-card-outcome-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 40px 16px;
    color: #8E8E93;
    text-align: center;
}
.res-card-outcome-empty[hidden] { display: none; }
.res-card-outcome-empty p { margin: 0; font-size: 14px; }

@media (max-width: 900px) {
    .res-card-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
    .res-card-segments { width: 100%; }
    .res-card-segment { flex: 1 1 auto; }
}

@media (max-width: 560px) {
    .res-card-head { flex-direction: column; gap: 12px; }
    .res-card-who { flex-basis: auto; width: 100%; }
    .res-card-badges { justify-content: flex-start; }
    .res-card-head, .res-card-grid { padding-left: 16px; padding-right: 16px; }
    .res-card-grid { grid-template-columns: minmax(0, 1fr); }
}

/* Status badges */
.status-badge {
    padding: 4px 10px;
    border-radius: 999px;
    font-weight: 600;
    font-size: 12px;
    white-space: nowrap;
    flex-shrink: 0;
    margin-left: 12px;
}
.status-badge.status-pending   { background: rgba(229,72,77,0.12);  color: #B42318; }
.status-badge.status-confirmed { background: rgba(48,164,108,0.14); color: #18794E; }
.status-badge.status-completed { background: rgba(11,111,164,0.12); color: #0B5A85; }
.status-badge.status-cancelled { background: rgba(142,142,147,0.16); color: #545458; }

/* Transaction record */
.transaction-panel-card { padding-top: 20px; }
.transaction-table-wrap { overflow-x: auto; }
.transaction-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.transaction-table th, .transaction-table td { padding: 12px 10px; border-bottom: 0.5px solid rgba(60,60,67,0.14); text-align: left; vertical-align: top; }
.transaction-table th { color: var(--color-text-muted); font-size: 11px; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; }
.transaction-table tbody tr:last-child td { border-bottom: none; }
.txn-family { font-weight: 600; color: #1D1D1F; }
.txn-deceased { font-size: 13px; color: var(--color-text-muted); margin-top: 2px; }
.doc-status { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
.doc-status-complete { background: rgba(48,164,108,0.14); color: #18794E; }
.doc-status-incomplete { background: rgba(201,162,39,0.16); color: var(--color-accent-ink); }

/* ── Responsive ── */
@media (max-width: 1024px) {
    .reservation-layout { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
    .page-header { align-items: flex-start; flex-direction: column; }
    .page-header h2 { font-size: 30px; }
    .pu-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .records-tabs { display: flex; }
    .tab-btn { flex: 1; padding: 0 12px; }
    .filter-select { flex: 1; }
    .res-card { padding: 18px; }
    .calendar-expanded { inset: 12px !important; padding: 20px !important; }
}

/* Dot pagination */
.pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    padding-top: 16px;
}
.page-dot {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: rgba(26,37,53,0.20);
    cursor: pointer;
    transition: background 0.2s, transform 0.2s;
    text-decoration: none;
}
.page-dot.active {
    background: var(--color-accent);
    width: 13px;
    height: 13px;
}
.page-dot:hover:not(.active) { background: rgba(26,37,53,0.40); }

/* No data */
.no-data { color: var(--color-text-muted); text-align: center; padding: 32px 0; }

/* Information Sheet form sections */
.form-section-title {
    font-weight: 700;
    font-size: 0.95rem;
    color: #000000;
    margin: 18px 0 8px;
    padding-bottom: 6px;
    border-bottom: 2px solid var(--color-accent);
}
.arrangement-section {
    background: #f7f8fa;
    border: 1px solid #e0e2e6;
    border-radius: 8px;
    padding: 12px 14px 4px;
    margin-bottom: 14px;
}
.checklist-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 4px 12px;
    margin: 8px 0 14px;
}
.chk {
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 400;
    font-size: 0.88rem;
}
.chk input[type="checkbox"] { width: auto; margin: 0; }

/* Misc */
textarea.form-control { resize: vertical; min-height: 80px; }

/* Reservation change history */
.rv-history-item { padding: 8px 0; border-bottom: 1px solid #eef2f4; }
.rv-history-field { font-weight: 700; text-transform: capitalize; color: #1f2937; }
.rv-history-meta { font-size: 0.72rem; color: #9aa4ad; margin-top: 2px; }

/* Pending change-request approval banner (Admin) */
.approval-banner {
    background: #FFFFFF; border-radius: 18px;
    box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04);
    padding: 14px 18px; margin-bottom: 24px; display: flex; align-items: center;
    justify-content: space-between; gap: 12px; flex-wrap: wrap;
}
.approval-banner strong { color: var(--color-accent-ink); }

/* Pending approval modal */
#pendingApprovalsModal .modal-content {
    width: min(680px, 92vw);
    max-height: 86vh;
}
#pendingApprovalsModal .modal-body {
    padding: 18px 22px;
    overflow-y: auto;
}
.approval-empty {
    margin: 0;
    padding: 28px 10px;
    color: #64748b;
    text-align: center;
}
.approval-request {
    padding: 16px 0 18px;
    border-bottom: 1px solid #e5e7eb;
}
.approval-request:last-child { border-bottom: none; }
.approval-request-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
}
.approval-request-head > div {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}
.approval-request-type {
    color: var(--color-primary);
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.approval-request-head strong {
    color: #000;
    font-size: 1rem;
}
.approval-request-id {
    flex-shrink: 0;
    padding: 4px 8px;
    border-radius: 999px;
    background: #E8F5E9;
    color: var(--color-primary);
    font-size: 0.72rem;
    font-weight: 800;
}
.approval-request-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 7px;
    color: #64748b;
    font-size: 0.78rem;
}
.approval-changes {
    margin-top: 13px;
    overflow: hidden;
    border: 1px solid #dbe7dc;
    border-radius: 9px;
    background: #f8fcf8;
}
.approval-changes-title {
    padding: 8px 11px;
    border-bottom: 1px solid #dbe7dc;
    color: var(--color-primary);
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}
.approval-change-row {
    display: grid;
    grid-template-columns: minmax(125px, 0.7fr) minmax(0, 1.3fr);
    gap: 12px;
    padding: 8px 11px;
    border-bottom: 1px solid #e8f0e9;
    font-size: 0.78rem;
}
.approval-change-row:last-child { border-bottom: none; }
.approval-change-row span { color: #64748b; }
.approval-change-row strong {
    min-width: 0;
    overflow-wrap: anywhere;
    color: #111827;
    font-weight: 700;
}
.approval-actions {
    display: flex;
    gap: 8px;
    margin-top: 14px;
}
.approval-actions .btn {
    min-width: 92px;
    padding: 8px 14px;
    font-size: 0.78rem;
    font-weight: 800;
}

@media (max-width: 560px) {
    .approval-change-row { grid-template-columns: 1fr; gap: 3px; }
    .approval-request-head { gap: 8px; }
}

/* ══════════════════════════════
   PICK-UP CONTRACT
══════════════════════════════ */
.pc-section-title { display: flex; align-items: center; gap: 8px; }
/* Pick-up address: OpenStreetMap search suggestions, map pin and distance status. */
.pu-search { position: relative; }
.pu-suggestions { position: absolute; z-index: 1100; left: 0; right: 0; top: calc(100% + 4px); margin: 0; padding: 4px; list-style: none;
    background: #fff; border: 1px solid var(--color-border, #e3e3e3); border-radius: 12px; box-shadow: 0 8px 24px rgba(0,0,0,.12); max-height: 240px; overflow-y: auto; }
.pu-suggestions li { padding: 8px 10px; border-radius: 8px; font-size: 13px; cursor: pointer; line-height: 1.35; }
.pu-suggestions li:hover, .pu-suggestions li.is-active { background: #FFF8E6; }
.pu-suggestions li.pu-empty { cursor: default; color: var(--color-text-muted, #6b6b6b); }
.pu-suggestions li.pu-empty:hover { background: none; }
.pu-distance-status { margin: 6px 0 0; font-size: 12px; color: var(--color-text-muted, #6b6b6b); }
.pu-distance-status.is-ok { color: #1C6B45; }
.pu-distance-status.is-error { color: #C62D33; }
.pu-map { height: 220px; margin-top: 10px; border-radius: 12px; border: 1px solid var(--color-border, #e3e3e3); overflow: hidden; }
.pu-map-hint { margin: 4px 0 0; font-size: 12px; color: var(--color-text-muted, #6b6b6b); }
#newReservationForm #retrieval_fee[readonly] { cursor: default; }
.pc-new-badge {
    padding: 2px 7px; border-radius: 999px; background: var(--color-accent); color: var(--color-primary);
    font-size: 10px; font-weight: 700; letter-spacing: 0.06em;
}
.pc-fee-box {
    display: flex; align-items: center; justify-content: space-between; gap: 16px;
    margin: 4px 0 12px; padding: 16px 18px; border-radius: 14px; background: var(--color-primary); color: #fff;
}
.pc-fee-label { font-size: 11px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--color-accent-soft); }
.pc-fee-sub { margin-top: 2px; font-size: 13px; color: rgba(255,255,255,0.78); }
.pc-fee-amount { font-size: 22px; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
.pc-fee-options { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin: -4px 0 12px; }
.pc-roundtrip { margin: 0; }
.pc-terms-fee { font-weight: 700; }

.pc-rule-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px; }
.pc-rule { display: flex; flex-direction: column; gap: 2px; padding: 12px 14px; border-radius: 12px; font-size: 13px; }
.pc-rule strong { font-size: 13px; }
.pc-rule-red   { background: rgba(229,72,77,0.10); color: #B42318; }
.pc-rule-green { background: rgba(48,164,108,0.12); color: #18794E; }

.pc-terms {
    height: 130px; overflow-y: auto; margin-bottom: 12px; padding: 12px 14px; border-radius: 12px;
    background: #FAF9F7; border: 0.5px solid rgba(60,60,67,0.18);
    white-space: pre-wrap; font-size: 12.5px; line-height: 1.55; color: #3A3A3C;
}
.pc-terms:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(31,51,46,0.3); }

.pc-agree {
    display: flex; align-items: flex-start; gap: 10px; min-height: 44px; margin-bottom: 12px;
    font-size: 14px; color: #1D1D1F; cursor: pointer;
}
.pc-agree input { width: 20px; height: 20px; margin: 1px 0 0; accent-color: var(--color-primary); flex-shrink: 0; }

.pc-sign-head { display: flex; align-items: center; justify-content: space-between; }
.pc-clear {
    min-height: 32px; padding: 0 4px; border: none; background: none; cursor: pointer;
    font: inherit; font-size: 13px; font-weight: 600; color: var(--color-accent-ink);
}
.pc-signature {
    display: block; width: 100%; height: 160px; border-radius: 12px; cursor: crosshair; touch-action: none;
    background: #fff; border: 1.5px dashed rgba(60,60,67,0.3);
}
.pc-signed-at { margin-top: 6px; font-size: 12px; color: var(--color-text-muted); }

.dr-modal-footer { align-items: center; }
.pc-footer-hint { margin-right: auto; font-size: 13px; color: var(--color-text-muted); }
.pc-footer-hint.is-ready { color: #18794E; font-weight: 600; }
#newResSubmitBtn:disabled { opacity: 0.45; cursor: not-allowed; }

.fee-badge {
    display: inline-flex; align-items: center; padding: 3px 9px; border-radius: 999px;
    font-size: 11px; font-weight: 600; white-space: nowrap;
}
.fee-pending { background: rgba(201,162,39,0.16); color: var(--color-accent-ink); }
.fee-charged { background: rgba(229,72,77,0.12); color: #B42318; }
.fee-waived  { background: rgba(48,164,108,0.14); color: #18794E; }
.fee-picked  { background: rgba(31,51,46,0.08); color: var(--color-primary); }


/* iOS-style confirm dialogs */
.pc-dialog { z-index: 3100; }
.pc-dialog .pc-dialog-content {
    width: min(92vw, 340px); padding: 0; border-radius: 18px; overflow: hidden;
    font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", Inter, system-ui, sans-serif;
}
.pc-dialog-body { padding: 24px 20px 18px; text-align: center; }
.pc-dialog-icon {
    width: 52px; height: 52px; margin: 0 auto 12px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
}
.pc-icon-red   { background: rgba(229,72,77,0.12); color: var(--color-danger); }
.pc-icon-green { background: rgba(48,164,108,0.14); color: #30A46C; }
.pc-dialog-title { margin: 0 0 6px; font-size: 17px; font-weight: 600; color: #1D1D1F; }
.pc-dialog-text { margin: 0 0 14px; font-size: 13px; line-height: 1.45; color: #3A3A3C; }
.pc-fee-row {
    display: flex; justify-content: space-between; align-items: center; gap: 10px;
    margin: 12px 0; padding: 10px 12px; border-radius: 10px; background: rgba(118,118,128,0.08);
    font-size: 13px; color: #3A3A3C; text-align: left;
}
.pc-fee-row s { color: var(--color-text-muted); }
.pc-fee-row-red { background: rgba(229,72,77,0.10); color: #B42318; }
.pc-fee-row-red strong { font-size: 15px; }
.pc-dialog-label { display: block; margin: 0 0 6px; font-size: 13px; font-weight: 500; color: #3A3A3C; text-align: left; }
.pc-dialog-input {
    width: 100%; box-sizing: border-box; padding: 10px 12px; border: none; border-radius: 10px;
    background: rgba(118,118,128,0.12); font: inherit; font-size: 14px; resize: vertical;
}
.pc-dialog-input:focus { outline: none; box-shadow: 0 0 0 3px rgba(229,72,77,0.25); }
.pc-dialog-note { margin: 8px 0 0; font-size: 12px; color: var(--color-text-muted); text-align: left; }
.pc-dialog-list { margin: 0; padding: 0 0 0 18px; text-align: left; font-size: 13px; line-height: 1.7; color: #3A3A3C; }
.pc-dialog-footer { display: grid; grid-template-columns: 1fr 1fr; border-top: 0.5px solid rgba(60,60,67,0.29); }
.pc-dialog-footer button {
    min-height: 48px; border: none; background: transparent; cursor: pointer;
    font: inherit; font-size: 16px; color: #0B6FA4;
}
.pc-dialog-footer button + button { border-left: 0.5px solid rgba(60,60,67,0.29); font-weight: 600; }
.pc-dialog-footer button:hover { background: rgba(118,118,128,0.08); }
.pc-dialog-footer button:disabled { opacity: 0.5; cursor: progress; }
.pc-dialog-error {
    margin: 12px 0 0; padding: 10px 12px; border-radius: 10px; text-align: left;
    background: #FDF1F1; color: #A3262B; font-size: 13px; line-height: 1.4;
}
.pc-dialog-error[hidden] { display: none; }
.pc-spinner {
    display: inline-block; width: 14px; height: 14px; margin-right: 8px; vertical-align: -2px;
    border: 2px solid rgba(24,121,78,0.25); border-top-color: #18794E; border-radius: 50%;
    animation: pc-spin 0.7s linear infinite;
}
@keyframes pc-spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .pc-spinner { animation-duration: 2s; } }
.pc-dialog-footer .pc-btn-red   { color: var(--color-danger); }
.pc-dialog-footer .pc-btn-green { color: #18794E; }
.pc-icon-amber { background: rgba(245,166,35,0.16); color: #B76E00; }
.pc-fee-row-amber { background: rgba(245,166,35,0.12); color: #8A5300; }
.pc-fee-row-amber strong { font-size: 15px; }
.pc-dialog-footer .pc-btn-amber { color: #B76E00; }

@media (max-width: 560px) {
    .pc-rule-cards { grid-template-columns: 1fr; }
    .pc-fee-box { flex-direction: column; align-items: flex-start; }
    .dr-modal-footer { flex-wrap: wrap; }
    .pc-footer-hint { width: 100%; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
