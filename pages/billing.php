<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Billing.php';
require_once __DIR__ . '/../classes/BillingService.php';
require_once __DIR__ . '/../includes/billing_due.php';
require_once __DIR__ . '/../sql/create_deceased_custom_items_table.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
$isAdmin   = $user->isAdmin();
$csrfToken = $user->generateCSRFToken();

$pdo = Database::getInstance()->getConnection();
ensureDeceasedCustomItemsTable($pdo);
ensureBillingSchema($pdo);
$billing = new Billing();

$error = '';
$success = '';

// ---------------------------------------------------------------------
// POST: Create or update the payment account and its charge ledger
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_soa') {
    requirePermission('billing', 'print');
    $token = $_POST['csrf_token'] ?? '';
    if (!$user->validateCSRFToken($token)) {
        $error = 'Invalid CSRF token.';
    } else {
        $deceasedRegistryId = $_POST['deceased_registry_id'] !== '' ? (int)$_POST['deceased_registry_id'] : null;
        $reservationId = null;
        $payorName      = trim($_POST['payor_name'] ?? '');
        $payorTin       = trim($_POST['payor_tin'] ?? '');
        $paymentMethod  = $_POST['payment_method'] ?? 'Cash';
        $amountPaid     = (float)($_POST['amount_paid'] ?? 0);
        $refNumber      = trim($_POST['reference_number'] ?? '');
        $notes          = trim($_POST['notes'] ?? '');
        $processedBy    = (int)($_POST['processed_by'] ?? ($_SESSION['user_id'] ?? 0));
        $discountAmount = (float)($_POST['discount_amount'] ?? 0);
        $discountReason = trim($_POST['discount_reason'] ?? '');

        $itemTypes   = $_POST['item_type'] ?? [];
        $itemRefIds  = $_POST['item_ref_id'] ?? [];
        $itemDescs   = $_POST['item_description'] ?? [];
        $itemQtys    = $_POST['item_qty'] ?? [];
        $itemPrices  = $_POST['item_price'] ?? [];

        if (!$payorName) {
            $error = 'Payor name is required.';
        } else {
            $items = [];

            // Registry charges (package, chapel, custom items) are posted automatically by
            // BillingService; syncing here guarantees they're current and never copied twice.
            // The builder only adds the extra manual items below.
            $syncedAccountId = null;
            if ($deceasedRegistryId) {
                $synced = (new BillingService($pdo, (int)($_SESSION['user_id'] ?? 0)))->syncRegistryCharges($deceasedRegistryId);
                $syncedAccountId = (int)$synced['account_id'];
                $resStmt = $pdo->prepare('SELECT reservation_id FROM deceased_registry WHERE id = ?');
                $resStmt->execute([$deceasedRegistryId]);
                $reservationId = (int)$resStmt->fetchColumn() ?: null;
            }

            // Keep all manually added billing items (Service, Inventory, Custom).
            for ($i = 0; $i < count($itemTypes); $i++) {
                $items[] = [
                    'type' => $itemTypes[$i],
                    'ref_id' => $itemRefIds[$i] ?? null,
                    'description' => $itemDescs[$i] ?? '',
                    'qty' => $itemQtys[$i] ?? 1,
                    'price' => $itemPrices[$i] ?? 0,
                ];
            }

            if ($syncedAccountId && !$reservationId) {
                // Walk-in registry account (no reservation): add the manual items to it directly.
                foreach ($items as $item) {
                    $billing->addItem($syncedAccountId, $item['type'], $item['ref_id'] ?? null, $item['description'], $item['qty'], $item['price']);
                }
                if ($amountPaid > 0) $billing->recordPayment($syncedAccountId, $amountPaid, $paymentMethod, $refNumber ?: null, $processedBy, 'Initial payment');
                $newId = $syncedAccountId;
            } else
            $newId = $billing->create([
                'reservation_id' => $reservationId,
                'payor_name' => $payorName,
                'payor_tin' => $payorTin,
                'discount_amount' => $discountAmount,
                'discount_reason' => $discountReason,
                'payment_method' => $paymentMethod,
                'reference_number' => $refNumber,
                'processed_by' => $processedBy,
                'notes' => $notes,
            ], $items, $amountPaid);

            if ($newId) {
                $success = 'Payment account updated: SOA-' . str_pad($newId, 6, '0', STR_PAD_LEFT);
                require_once __DIR__ . '/../classes/Activity.php';
                Activity::log('billing', 'Updated payment account ' . $success . ' for ' . $payorName);
            } else {
                $error = 'Failed to create payment account: a database error occurred.';
            }
        }
    }
}

// ---------------------------------------------------------------------
// Fetch data for the list
// ---------------------------------------------------------------------
// One row per case account, with what the list needs (deceased, family, service chips, waived fees).
$billings = $pdo->query("
    SELECT bt.id, bt.account_no, bt.reservation_id, bt.deceased_registry_id, bt.account_status, bt.needs_review,
           bt.review_reason, bt.payor_name, bt.total_amount, bt.discount_amount, bt.amount_paid, bt.balance,
           bt.payment_status, bt.created_at,
           GREATEST(bt.total_amount - bt.discount_amount, 0) AS net_total,
           COALESCE(NULLIF(TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name, NULLIF(dr.suffix, ''))), ''),
                    NULLIF(r.deceased_name, ''), bt.payor_name) AS deceased_name,
           COALESCE(NULLIF(r.family_name, ''), NULLIF(dr.informant_name, ''), bt.payor_name) AS family_name,
           dr.service_scope, dr.registration_type, dr.chapel_days, ch.name AS chapel_name, dr.chapel_other_name,
           " . billingDueSelectSql() . ",
           EXISTS(SELECT 1 FROM billing_transaction_items i WHERE i.billing_transaction_id = bt.id AND i.source = 'pickup') AS has_pickup,
           (SELECT COALESCE(SUM(i.quantity * i.unit_price), 0) FROM billing_transaction_items i
             WHERE i.billing_transaction_id = bt.id AND i.item_type = 'retrieval_fee' AND i.is_waived = 1 AND i.status = 'active') AS waived_fees
    FROM billing_transactions bt
    LEFT JOIN reservations r ON r.id = bt.reservation_id
    -- INNER: an account is listed only while its deceased registry record exists.
    JOIN deceased_registry dr ON dr.id = COALESCE(bt.deceased_registry_id,
        (SELECT MAX(d2.id) FROM deceased_registry d2 WHERE d2.reservation_id = bt.reservation_id))
    LEFT JOIN chapels ch ON ch.id = dr.chapel_id
    -- Most recent activity first, so an account that was just charged (e.g. Cancel & Charge) comes to the top.
    ORDER BY COALESCE(bt.updated_at, bt.created_at) DESC, bt.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Due date + "due soon / today / overdue" status per account (display only; see includes/billing_due.php).
$dueToday = billingDueToday();
foreach ($billings as &$acct) {
    // array_merge, not +=: the computed due_date replaces the raw (manual) column.
    $acct = array_merge($acct, billingComputeDue($acct, $dueToday));
    $acct['due_label'] = billingDueLabel($acct);
}
unset($acct);
billingSendDueNotices($pdo);

$billingTiles = ['billed' => 0.0, 'collected' => 0.0, 'outstanding' => 0.0, 'waived' => 0.0];
foreach ($billings as $acct) {
    if (in_array($acct['account_status'], ['cancelled', 'void'], true) && (float)$acct['net_total'] <= 0) continue;
    $billingTiles['billed'] += (float)$acct['net_total'];
    $billingTiles['collected'] += (float)$acct['amount_paid'];
    $billingTiles['outstanding'] += max(0, (float)$acct['balance']);
    $billingTiles['waived'] += (float)$acct['waived_fees'];
}
$unpaidAccounts = $billing->getActiveUnpaidAccounts();

// Data for the Generate Payment builder. Deceased Registry is the source of
// truth for the selectable deceased and their service package.
$deceasedRegistryOptions = $pdo->query("
    SELECT dr.id, dr.reservation_id,
           TRIM(CONCAT_WS(' ', NULLIF(dr.first_name, ''), NULLIF(dr.middle_name, ''), NULLIF(dr.last_name, ''))) AS full_name,
           dr.date_of_death, dr.service_package_id,
           sp.name AS service_package_name, sp.base_price AS service_package_price,
           CASE
               WHEN TRIM(COALESCE(dr.chapel_other_name, '')) <> '' THEN dr.chapel_other_name
               WHEN dr.chapel_id IS NOT NULL THEN chapel.name
               ELSE NULL
           END AS room_name,
           COALESCE(dr.chapel_subtotal, 0) AS room_subtotal,
           COALESCE(dr.chapel_rate, 0) AS room_rate,
           COALESCE(dr.chapel_days, 1) AS room_days,
           COALESCE((SELECT SUM(quantity * price) FROM deceased_custom_items dci WHERE dci.deceased_registry_id = dr.id), 0) AS custom_total
    FROM deceased_registry dr
    LEFT JOIN service_packages sp ON sp.id = dr.service_package_id
    LEFT JOIN chapels chapel ON chapel.id = dr.chapel_id
    ORDER BY dr.date_of_death DESC, dr.id DESC
")->fetchAll(PDO::FETCH_ASSOC);
$registryCustomItems = [];
$customItemsStmt = $pdo->query("
    SELECT deceased_registry_id, item_name, description, quantity, unit, price
    FROM deceased_custom_items
    ORDER BY id
");
foreach ($customItemsStmt->fetchAll(PDO::FETCH_ASSOC) as $customItem) {
    $registryCustomItems[(int)$customItem['deceased_registry_id']][] = $customItem;
}

// Keep the same variable for the existing package-display JavaScript.
$registryPackages = $deceasedRegistryOptions;

$servicesCatalog = $pdo->query("SELECT id, name, price FROM services WHERE is_active = 1 ORDER BY category, name")->fetchAll(PDO::FETCH_ASSOC);
$inventoryCatalog = $pdo->query("SELECT id, item_name, unit_price, quantity FROM inventory_items ORDER BY item_name")->fetchAll(PDO::FETCH_ASSOC);
$staffList = $pdo->query("SELECT id, full_name FROM staff WHERE (status = 'active' OR status IS NULL) AND role IN ('admin', 'head_manager', 'administrative_staff') ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

// Dashboard cards show active clients only. Historical totals remain in Reports.
$dashboardTotals = $billing->getActiveDashboardTotals();

$currentPage = 'billing';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container">

    <div class="page-header" style="margin-bottom:18px;">
        <div style="display:flex;align-items:center;justify-content:space-between;width:100%;gap:16px;">
            <div><h2>Billing &amp; Payments</h2></div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end;">
                <button class="svc-btn svc-btn-gold" onclick="openSoaBuilder()">+ Generate Payment</button>
            </div>
        </div>
    </div>

    <?php if (!empty($unpaidAccounts)): ?>
    <div class="svc-card" style="margin-bottom:16px;">
        <div style="font-weight:700;font-size:0.9rem;margin-bottom:8px;">⚠️ Unpaid Balance Monitoring</div>
        <div style="overflow-x:auto;">
            <table class="svc-table">
                <thead><tr><th>SOA #</th><th>Deceased / Payor</th><th>Balance</th><th>Since</th><th></th></tr></thead>
                <tbody>
                <?php foreach (array_slice($unpaidAccounts, 0, 6) as $ua): ?>
                    <tr>
                        <td style="font-weight:600;color:#d4a90a;">SOA-<?php echo str_pad($ua['id'], 6, '0', STR_PAD_LEFT); ?></td>
                        <td><?php echo htmlspecialchars($ua['deceased_name'] ?? $ua['payor_name']); ?></td>
                        <td style="color:#991b1b;font-weight:600;">₱<?php echo number_format($ua['balance'], 2); ?></td>
                        <td><?php echo htmlspecialchars(date('M j, Y', strtotime($ua['created_at']))); ?></td>
                        <td><button class="svc-btn svc-btn-outline sm" onclick="openSoaView(<?php echo (int)$ua['id']; ?>)">Payment Ledger</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>


    <div class="svc-card">
        <div class="billing-list-toolbar acct-toolbar">
            <div class="svc-filter-search">
                <input type="search" id="billingSearch" class="svc-search-input" placeholder="Search name or account no." aria-label="Search accounts" oninput="billingCurrentPage = 1; renderBillingTable()">
            </div>
            <select id="acctStatusFilter" class="form-control acct-filter" aria-label="Filter by status" onchange="billingCurrentPage = 1; renderBillingTable()">
                <option value="">All statuses</option>
                <option value="open">Open</option>
                <option value="partially_paid">Partially paid</option>
                <option value="paid">Paid</option>
                <option value="cancelled">Cancelled</option>
                <option value="due_soon">Due soon</option>
                <option value="due_today">Due today</option>
                <option value="overdue">Overdue</option>
            </select>
            <select id="acctServiceFilter" class="form-control acct-filter" aria-label="Filter by service" onchange="billingCurrentPage = 1; renderBillingTable()">
                <option value="">All services</option>
                <option value="pickup">Pick-up</option>
                <option value="chapel">Chapel</option>
                <option value="home">Home</option>
                <option value="travel">Travel</option>
            </select>
            <label class="acct-date"><span>From</span><input type="date" id="acctFrom" class="form-control" onchange="billingCurrentPage = 1; renderBillingTable()"></label>
            <label class="acct-date"><span>To</span><input type="date" id="acctTo" class="form-control" onchange="billingCurrentPage = 1; renderBillingTable()"></label>
        </div>
        <div class="due-strip" id="dueStrip" aria-label="Accounts close to their settlement date" hidden></div>
        <div style="overflow-x:auto;">
            <table class="svc-table" id="billingTable">
                <thead>
                    <tr><th>Account no.</th><th>Deceased</th><th>Informant / Family</th><th>Services</th><th>Total</th><th>Paid</th><th>Balance</th><th>Due</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody id="billingTableBody"></tbody>
            </table>
        </div>
        <div class="no-data" id="billingNoData" style="display:none;">No data available in table</div>
        <nav id="billingPagination" class="billing-pagination" aria-label="Billing pages"></nav>
    </div>
</div>

<!-- ===================== Generate Payment Builder ===================== -->
<div id="soaOverlay" class="builder-overlay" style="display:none;">
    <div class="builder-panel">
        <div class="builder-header">
            <h3>Generate Payment</h3>
            <span class="close" onclick="closeSoaBuilder()">&times;</span>
        </div>
        <form method="POST" id="soaForm">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="generate_soa">

            <div class="builder-grid">
                <div class="builder-main">
                    <div class="form-group">
                        <label>Deceased</label>
                        <input type="hidden" name="reservation_id" value="">
                        <select name="deceased_registry_id" class="form-control">
                            <option value="">Select deceased</option>
                            <?php foreach ($deceasedRegistryOptions as $d): ?>
                                <option value="<?php echo (int)$d['id']; ?>">
                                    <?php
                                    $label = $d['full_name'] ?: 'Unnamed Deceased';
                                    if (!empty($d['date_of_death'])) {
                                        $label .= ' — DOD: ' . $d['date_of_death'];
                                    }
                                    echo htmlspecialchars($label);
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Payor Name <span style="color:red;">*</span></label><input type="text" name="payor_name" class="form-control" required></div>
                        <div class="form-group"><label>TIN</label><input type="text" name="payor_tin" class="form-control" placeholder="e.g. 123-456-789-000"></div>
                    </div>

                    <!-- Package comes from the Deceased Registry for the selected reservation. -->
                    <div id="soaPackageBox" style="margin:2px 0 18px;padding:13px 15px;border:1px solid #e4e8ed;border-radius:10px;background:#fafafa;">
                        <div style="font-size:0.78rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#667085;margin-bottom:5px;">Service Package</div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;">
                            <div id="soaPackageName" style="font-weight:700;color:#20262e;">Select a reservation to reflect its package.</div>
                            <div id="soaPackagePrice" style="font-weight:800;color:#20262e;white-space:nowrap;">₱0.00</div>
                        </div>
                        <div id="soaPackageHint" style="font-size:0.76rem;color:#8a94a3;margin-top:4px;">The package and price are taken from the Deceased Registry.</div>
                    </div>

                    <div class="form-section-title" style="display:flex;justify-content:space-between;align-items:center;">
                        <span>Billing Items</span>
                        <div style="display:flex;gap:6px;">
                            <button type="button" class="svc-btn svc-btn-outline sm" onclick="addBillingRow('service')">+ Service</button>
                            <button type="button" class="svc-btn svc-btn-outline sm" onclick="addBillingRow('inventory')">+ Inventory</button>
                            <button type="button" class="svc-btn svc-btn-gold sm" onclick="addBillingRow('custom')">+ Custom</button>
                        </div>
                    </div>
                    <div id="billingItemsContainer"></div>
                    <div style="text-align:right;font-weight:700;margin-top:8px;">Estimated Total: <span id="soaEstTotal">₱0.00</span></div>
                </div>

                <div class="builder-side">
                    <div class="form-section-title">Account Adjustments</div>
                    <p style="font-size:0.8rem;color:#667085;margin:0 0 12px;">Payments are recorded separately in the payment ledger after the statement is generated.</p>
                    <div class="form-row">
                        <div class="form-group"><label>Discount Amount</label><input type="number" step="0.01" name="discount_amount" class="form-control" value="0" oninput="updateSoaTotal()"></div>
                        <div class="form-group"><label>Discount Reason</label><input type="text" name="discount_reason" class="form-control" placeholder="e.g. Senior/PWD, LGU"></div>
                    </div>
                    <div class="form-group"><label>Processed By</label>
                        <select name="processed_by" class="form-control">
                            <option value="">Select staff</option>
                            <?php foreach ($staffList as $s): ?>
                                <option value="<?php echo $s['id']; ?>" <?php echo (isset($_SESSION['staff_id']) && $_SESSION['staff_id'] == $s['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($s['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group"><label>Notes</label><textarea name="notes" class="form-control" rows="3"></textarea></div>
                </div>
            </div>

            <div class="builder-footer">
                <button type="button" class="svc-btn svc-btn-outline" onclick="closeSoaBuilder()">Cancel</button>
                <button type="submit" class="svc-btn svc-btn-gold">Generate Payment</button>
            </div>
        </form>
    </div>
</div>

<script>
const billingData = <?php echo json_encode($billings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
// Default order: overdue, due today, due soon, then everything else in its existing order.
const DUE_RANK = { overdue: 0, today: 1, soon: 2 };
billingData.forEach((b, i) => { b._order = i; });
billingData.sort((a, b) => ((DUE_RANK[a.due_status] ?? 3) - (DUE_RANK[b.due_status] ?? 3)) || (a._order - b._order));
const servicesCatalog = <?php echo json_encode($servicesCatalog); ?>;
const inventoryCatalog = <?php echo json_encode($inventoryCatalog); ?>;
const registryPackages = <?php echo json_encode($registryPackages); ?>;
const registryCustomItems = <?php echo json_encode($registryCustomItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
const registryPackageByDeceased = Object.fromEntries(
    registryPackages.map(p => [String(p.id), p])
);
const billingPageSize = 5;
let billingCurrentPage = 1;
// Deep link (billing.php?soa=ID): open the page of the list that holds that account and highlight its row.
const billingHighlightId = parseInt(new URLSearchParams(window.location.search).get('soa'), 10) || 0;
if (billingHighlightId) {
    const index = billingData.findIndex(b => Number(b.id) === billingHighlightId);
    if (index >= 0) billingCurrentPage = Math.floor(index / billingPageSize) + 1;
}

function money(n) { return '\u20b1' + parseFloat(n||0).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}); }
function escapeHtml(value) {
    return String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
function soaNumber(id) { return 'SOA-' + String(id).padStart(6, '0'); }

const ACCOUNT_STATUS = {
    open: ['Open', 'acct-open'], partially_paid: ['Partially paid', 'acct-partial'],
    paid: ['Paid', 'acct-paid'], cancelled: ['Cancelled', 'acct-cancelled'], void: ['Void', 'acct-cancelled'],
};
function accountNo(b) { return b.account_no || soaNumber(b.id); }

/** "Pick-up", "Chapel · Room A · 4 days", "Home" … from the account's linked records. */
function serviceChips(b) {
    const chips = [];
    if (Number(b.has_pickup)) chips.push(['pickup', 'Pick-up']);
    if (b.service_scope === 'chapel') {
        const room = b.chapel_name || b.chapel_other_name;
        chips.push(['chapel', ['Chapel', room, b.chapel_days ? `${b.chapel_days} day${Number(b.chapel_days) === 1 ? '' : 's'}` : ''].filter(Boolean).join(' · ')]);
    } else if (b.service_scope === 'home') chips.push(['home', 'Home']);
    else if (b.service_scope === 'travel') chips.push(['travel', 'Travel']);
    return chips;
}

// ── Due dates (computed server-side in includes/billing_due.php) ──
const DUE_FILTER = { due_soon: 'soon', due_today: 'today', overdue: 'overdue' };
const DUE_CLOCK = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="8" cy="8" r="6.2"/><path d="M8 4.8V8l2.2 1.4"/></svg>';
function dueShortDate(ymd) {
    const [y, m, d] = String(ymd || '').split('-').map(Number);
    return y ? new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) : '';
}
function dueRelative(b) {
    const d = Number(b.due_days);
    if (b.due_days === null || b.due_days === undefined) return '';
    if (d === 0) return 'Today';
    if (d === 1) return 'Tomorrow';
    return d > 0 ? `in ${d} days` : `${-d} day${d === -1 ? '' : 's'} overdue`;
}
function dueTooltip(b) {
    return `Balance ${money(b.balance)} · settle by ${dueShortDate(b.due_date)}${b.due_reason ? ` (${b.due_reason})` : ''}`;
}
function duePill(b) {
    if (!DUE_RANK.hasOwnProperty(b.due_status)) return '';
    return `<span class="due-pill due-pill-${b.due_status}" title="${escapeHtml(dueTooltip(b))}">${DUE_CLOCK}${escapeHtml(b.due_label)}</span>`;
}
function dueCell(b) {
    if (!b.due_date) return '<span class="acct-muted">—</span>';
    const flagged = DUE_RANK.hasOwnProperty(b.due_status);
    const settled = Number(b.balance) <= 0.009 || ['paid', 'cancelled', 'void'].includes(b.account_status);
    return `<div class="due-date" title="${escapeHtml(dueTooltip(b))}">${escapeHtml(dueShortDate(b.due_date))}</div>
        ${settled ? '' : `<div class="due-rel${flagged ? ' due-rel-' + b.due_status : ''}">${escapeHtml(dueRelative(b))}</div>`}`;
}

// "3 due soon · 1 due today · 2 overdue · ₱64,500.00 outstanding"; clicking a count filters the table.
function renderDueStrip() {
    const strip = document.getElementById('dueStrip');
    const counts = { soon: 0, today: 0, overdue: 0 };
    let outstanding = 0;
    billingData.forEach(b => {
        if (counts.hasOwnProperty(b.due_status)) { counts[b.due_status]++; outstanding += Math.max(0, Number(b.balance) || 0); }
    });
    if (!counts.soon && !counts.today && !counts.overdue) { strip.hidden = true; return; }
    const part = (key, filter, label) => `<button type="button" class="due-strip-btn due-strip-${key}" data-due-filter="${filter}"><strong>${counts[key]}</strong> ${label}</button>`;
    strip.innerHTML = `${DUE_CLOCK}
        ${part('soon', 'due_soon', 'due soon')}<span aria-hidden="true">·</span>
        ${part('today', 'due_today', 'due today')}<span aria-hidden="true">·</span>
        ${part('overdue', 'overdue', 'overdue')}<span aria-hidden="true">·</span>
        <span><strong>${money(outstanding)}</strong> outstanding on these</span>`;
    strip.hidden = false;
    strip.querySelectorAll('[data-due-filter]').forEach(btn => btn.addEventListener('click', () => {
        const select = document.getElementById('acctStatusFilter');
        select.value = select.value === btn.dataset.dueFilter ? '' : btn.dataset.dueFilter;
        billingCurrentPage = 1;
        renderBillingTable();
    }));
}

function renderBillingTable() {
    const q = (document.getElementById('billingSearch').value || '').toLowerCase();
    const status = document.getElementById('acctStatusFilter').value;
    document.querySelectorAll('#dueStrip [data-due-filter]').forEach(btn => btn.classList.toggle('is-active', btn.dataset.dueFilter === status));
    const service = document.getElementById('acctServiceFilter').value;
    const from = document.getElementById('acctFrom').value;
    const to = document.getElementById('acctTo').value;
    let rows = billingData.filter(b => {
        const created = String(b.created_at || '').slice(0, 10);
        return (!q || [b.deceased_name, b.family_name, b.payor_name, accountNo(b)].some(v => String(v || '').toLowerCase().includes(q)))
            && (!status || (DUE_FILTER[status] ? b.due_status === DUE_FILTER[status] : b.account_status === status))
            && (!service || serviceChips(b).some(c => c[0] === service))
            && (!from || created >= from)
            && (!to || created <= to);
    });
    const totalPages = Math.max(1, Math.ceil(rows.length / billingPageSize));
    billingCurrentPage = Math.min(Math.max(1, billingCurrentPage), totalPages);
    const firstRow = (billingCurrentPage - 1) * billingPageSize;
    const pageRows = rows.slice(firstRow, firstRow + billingPageSize);

    const tbody = document.getElementById('billingTableBody');
    tbody.innerHTML = '';
    document.getElementById('billingNoData').style.display = rows.length ? 'none' : 'block';
    pageRows.forEach(b => {
        const tr = document.createElement('tr');
        if (Number(b.id) === billingHighlightId) tr.className = 'acct-row-highlight';
        if (DUE_RANK.hasOwnProperty(b.due_status)) tr.classList.add('due-row', 'due-row-' + b.due_status);
        const [statusLabel, statusClass] = ACCOUNT_STATUS[b.account_status] || ACCOUNT_STATUS.open;
        const chips = serviceChips(b).map(c => `<span class="acct-chip acct-chip-${c[0]}">${escapeHtml(c[1])}</span>`).join('') || '<span class="acct-muted">—</span>';
        tr.innerHTML = `
            <td class="acct-no">${escapeHtml(accountNo(b))}${Number(b.needs_review) ? `<span class="acct-review" title="${escapeHtml(b.review_reason || 'Needs review')}">Review</span>` : ''}${duePill(b)}</td>
            <td>${escapeHtml(b.deceased_name || '—')}</td>
            <td>${escapeHtml(b.family_name || '—')}</td>
            <td><div class="acct-chips">${chips}</div></td>
            <td class="acct-num">${money(b.net_total)}</td>
            <td class="acct-num">${money(b.amount_paid)}</td>
            <td class="acct-num ${Number(b.balance) > 0 ? 'acct-due' : ''}">${money(b.balance)}</td>
            <td class="due-cell">${dueCell(b)}</td>
            <td>${b.account_status === 'open' || !ACCOUNT_STATUS[b.account_status]
                // Open accounts: the status pill reads "View" and opens the ledger (same as the View button).
                ? `<button type="button" class="acct-status ${statusClass} acct-status-btn" onclick="openSoaView(${Number(b.id)})"
                       aria-label="View ${escapeHtml(accountNo(b))} (open)" title="Open account — view ledger">View</button>`
                : `<span class="acct-status ${statusClass}">${statusLabel}</span>`}</td>
            <td><button class="svc-btn svc-btn-outline sm" onclick="openSoaView(${Number(b.id)})">View</button></td>`;
        tbody.appendChild(tr);
    });

    const pagination = document.getElementById('billingPagination');
    const visibleTo = Math.min(firstRow + billingPageSize, rows.length);
    pagination.innerHTML = `
        <span class="billing-page-info">${rows.length ? `${firstRow + 1}-${visibleTo}` : '0-0'} of ${rows.length}</span>
        <button type="button" class="billing-page-btn" ${billingCurrentPage <= 1 ? 'disabled' : ''} onclick="changeBillingPage(-1)">Previous</button>
        <span class="billing-page-number">Page ${billingCurrentPage} of ${totalPages}</span>
        <button type="button" class="billing-page-btn" ${billingCurrentPage >= totalPages ? 'disabled' : ''} onclick="changeBillingPage(1)">Next</button>`;
}

function changeBillingPage(direction) {
    billingCurrentPage += direction;
    renderBillingTable();
}

function updateSelectedPackage() {
    const deceasedSelect = document.querySelector('#soaForm select[name="deceased_registry_id"]');
    const pkg = deceasedSelect ? registryPackageByDeceased[String(deceasedSelect.value)] : null;
    const nameEl = document.getElementById('soaPackageName');
    const priceEl = document.getElementById('soaPackagePrice');
    const hintEl = document.getElementById('soaPackageHint');
    const customItems = registryCustomItems[String(deceasedSelect ? deceasedSelect.value : '')] || [];
    const customItemTotal = customItems.reduce((total, item) => total + (Number(item.quantity) * Number(item.price)), 0);
    const roomSubtotal = Number(pkg && (pkg.room_subtotal || pkg.chapel_subtotal) ? (pkg.room_subtotal || pkg.chapel_subtotal) : 0);
    const packageTotal = Number(pkg && pkg.service_package_price ? pkg.service_package_price : 0);
    const combinedTotal = packageTotal + roomSubtotal + customItemTotal;

    const rows = [];
    if (pkg && pkg.service_package_name) {
        rows.push({ label: pkg.service_package_name, value: packageTotal });
    }
    if (roomSubtotal > 0) {
        const roomLabel = pkg && (pkg.room_name || pkg.chapel_name) ? (pkg.room_name || pkg.chapel_name) : 'Room / Chapel';
        rows.push({ label: roomLabel, value: roomSubtotal });
    }
    if (customItems.length) {
        rows.push({ label: 'Custom items', value: customItemTotal });
    }

    if (rows.length) {
        nameEl.innerHTML = '<ul class="soa-package-list">' + rows.map(item => `
            <li>
                <span>${escapeHtml(item.label)}</span>
                <strong>${money(item.value)}</strong>
            </li>
        `).join('') + '</ul>';
        priceEl.textContent = money(combinedTotal);
        hintEl.textContent = 'Included automatically in the SOA: ' + rows.map(item => `${escapeHtml(item.label)} (${money(item.value)})`).join(' • ') + '. Billing items below remain available for additional charges.';
    } else {
        nameEl.innerHTML = '<div class="soa-package-empty">' + (deceasedSelect && deceasedSelect.value ? 'No service package assigned to this deceased.' : 'Select a deceased to reflect its package.') + '</div>';
        priceEl.textContent = money(0);
        hintEl.textContent = customItems.length
            ? customItems.length + ' saved custom item(s) (' + money(customItemTotal) + ') will be included automatically in the SOA.'
            : 'The package, room, and custom charges are taken from the Deceased Registry.';
    }
    updateSoaTotal();
}

function openSoaBuilder() {
    document.getElementById('soaForm').reset();
    document.getElementById('billingItemsContainer').innerHTML = '';
    document.getElementById('soaOverlay').style.display = 'flex';
    updateSelectedPackage();
    updateSoaTotal();
}
function closeSoaBuilder() { document.getElementById('soaOverlay').style.display = 'none'; }

function addBillingRow(type) {
    const row = document.createElement('div');
    row.className = 'item-row billing-row';
    let selectHtml = '';

    if (type === 'service') {
        selectHtml = `<select class="form-control ref-select" onchange="onRefChange(this)">
            <option value="">Select service</option>
            ${servicesCatalog.map(s => `<option value="${s.id}" data-price="${s.price}" data-name="${s.name.replace(/"/g,'&quot;')}">${s.name}</option>`).join('')}
        </select>`;
    } else if (type === 'inventory') {
        selectHtml = `<select class="form-control ref-select" onchange="onRefChange(this)">
            <option value="">Select inventory item</option>
            ${inventoryCatalog.map(i => `<option value="${i.id}" data-price="${i.unit_price}" data-name="${i.item_name.replace(/"/g,'&quot;')}">${i.item_name} (stock: ${i.quantity})</option>`).join('')}
        </select>`;
    } else {
        selectHtml = `<input type="text" class="form-control desc-input" placeholder="Description">`;
    }

    row.innerHTML = `
        <input type="hidden" name="item_type[]" value="${type}">
        <input type="hidden" class="ref-id-input" name="item_ref_id[]" value="">
        <input type="hidden" class="desc-hidden" name="item_description[]" value="">
        <div class="ref-wrap">${selectHtml}</div>
        <input type="number" name="item_qty[]" class="form-control qty" value="1" min="1">
        <input type="number" step="0.01" name="item_price[]" class="form-control price" placeholder="Price" oninput="updateSoaTotal()">
        <button type="button" class="row-del" onclick="this.parentElement.remove();updateSoaTotal();">🗑</button>`;
    document.getElementById('billingItemsContainer').appendChild(row);

    if (type === 'custom') {
        row.querySelector('.desc-input').addEventListener('input', function() {
            row.querySelector('.desc-hidden').value = this.value;
        });
    }
}

function onRefChange(sel) {
    const row = sel.closest('.billing-row');
    const opt = sel.options[sel.selectedIndex];
    row.querySelector('.ref-id-input').value = sel.value;
    row.querySelector('.desc-hidden').value = opt.dataset.name || '';
    const priceInput = row.querySelector('.price');
    if (opt.dataset.price) priceInput.value = parseFloat(opt.dataset.price).toFixed(2);
    updateSoaTotal();
}

function updateSoaTotal() {
    let total = 0;

    const deceasedSelect = document.querySelector('#soaForm select[name="deceased_registry_id"]');
    const pkg = deceasedSelect ? registryPackageByDeceased[String(deceasedSelect.value)] : null;
    if (pkg) total += parseFloat(pkg.service_package_price) || 0;
    total += Number(pkg && (pkg.room_subtotal || pkg.chapel_subtotal) ? (pkg.room_subtotal || pkg.chapel_subtotal) : 0);
    const customItems = deceasedSelect ? (registryCustomItems[String(deceasedSelect.value)] || []) : [];
    total += customItems.reduce((subtotal, item) => subtotal + (Number(item.quantity) * Number(item.price)), 0);

    document.querySelectorAll('.billing-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.qty').value) || 0;
        const price = parseFloat(row.querySelector('.price').value) || 0;
        total += qty * price;
    });

    const discountInput = document.querySelector('input[name="discount_amount"]');
    const discount = discountInput ? (parseFloat(discountInput.value) || 0) : 0;
    document.getElementById('soaEstTotal').textContent = money(Math.max(0, total - discount)) + (discount ? ` (before discount: ${money(total)})` : '');
}

const soaDeceasedSelect = document.querySelector('#soaForm select[name="deceased_registry_id"]');
if (soaDeceasedSelect) {
    soaDeceasedSelect.addEventListener('change', function() {
        const selected = registryPackageByDeceased[String(this.value)];
        const reservationInput = document.querySelector('#soaForm input[name="reservation_id"]');
        if (reservationInput) {
            reservationInput.value = selected && selected.reservation_id ? selected.reservation_id : '';
        }
        updateSelectedPackage();
    });
}

renderDueStrip();
renderBillingTable();
</script>

<!-- ===================== Payment Ledger / SOA View ===================== -->
<div id="soaViewOverlay" class="builder-overlay" style="display:none;">
    <div class="builder-panel" style="max-width:700px;">
        <div class="builder-header">
            <h3 id="soaViewTitle">Payment Ledger</h3>
            <span class="close" onclick="closeSoaView()">&times;</span>
        </div>
        <div style="padding:20px 24px;max-height:70vh;overflow-y:auto;" id="soaViewBody">
            <div style="color:#888;">Loading…</div>
        </div>
        <div class="builder-footer">
            <button type="button" class="svc-btn svc-btn-gold<?php echo permHide('billing', 'print'); ?>" onclick="generateSoaFromLedger()">Print Statement of Account</button>
            <button type="button" class="svc-btn svc-btn-outline" onclick="closeSoaView()">Close</button>
        </div>
    </div>
</div>

<div id="officialReceiptOverlay" class="builder-overlay receipt-overlay" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="officialReceiptTitle">
    <div class="builder-panel receipt-modal-panel">
        <div class="builder-header">
            <h3 id="officialReceiptTitle">Official Receipt</h3>
            <button type="button" class="receipt-close" onclick="closeOfficialReceipt()" aria-label="Close receipt">&times;</button>
        </div>
        <div class="receipt-preview-wrap" id="receiptPreviewWrap">
            <iframe id="receiptPreviewFrame" title="Official receipt preview"></iframe>
        </div>
        <div class="receipt-signature-editor" id="receiptSignatureEditor" style="display:none;">
            <div class="receipt-signature-heading">
                <div>
                    <strong id="receiptSignatureEditorTitle">Add signature</strong>
                    <span id="receiptSignatureEditorHint">Sign inside the box below.</span>
                </div>
                <button type="button" class="receipt-close" onclick="closeReceiptSignatureEditor()" aria-label="Return to receipt preview">&times;</button>
            </div>
            <label class="receipt-signer-label" id="receiptSignerNameLabel" for="receiptSignerName">Signer name</label>
            <input type="text" class="form-control" id="receiptSignerName" maxlength="150" autocomplete="name">
            <div class="receipt-signature-pad-wrap">
                <canvas id="receiptSignatureCanvas" width="900" height="280" aria-label="Draw signature here"></canvas>
            </div>
            <div class="receipt-signature-actions">
                <button type="button" class="svc-btn svc-btn-outline" onclick="clearReceiptSignaturePad()">Clear</button>
                <button type="button" class="svc-btn svc-btn-outline" onclick="closeReceiptSignatureEditor()">Cancel</button>
                <button type="button" class="svc-btn svc-btn-gold" id="saveReceiptSignatureBtn" onclick="saveReceiptSignature()" disabled>Save Signature</button>
            </div>
        </div>
        <div class="builder-footer receipt-modal-actions" id="receiptModalActions">
            <button type="button" class="svc-btn svc-btn-outline<?php echo permHide('billing', 'print'); ?>" id="addCustomerReceiptSignatureBtn" onclick="openReceiptSignatureEditor('customer')">Add Customer Signature</button>
            <button type="button" class="svc-btn svc-btn-outline<?php echo permHide('billing', 'print'); ?>" id="addAuthorizedReceiptSignatureBtn" onclick="openReceiptSignatureEditor('authorized')">Add Authorized Signature</button>
            <button type="button" class="svc-btn svc-btn-gold<?php echo permHide('billing', 'print'); ?>" onclick="printReceiptPreview()">Print OR</button>
        </div>
    </div>
</div>

<script>
const csrfToken = <?php echo json_encode($csrfToken); ?>;
const receiptAuthorizedSignerName = <?php echo json_encode($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''); ?>;

async function apiPost(url, data) {
    data.csrf_token = csrfToken;
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(data) });
    return r.json();
}
async function apiGet(url) {
    const r = await fetch(url);
    return r.json();
}

// ── Itemized Billing Summary / Payment / Discount ───────────────────────
let currentSoaId = null;

// Deep link from other pages (e.g. Pick-up Outcomes → "Billing"): billing.php?soa=123
document.addEventListener('DOMContentLoaded', () => {
    const soaId = parseInt(new URLSearchParams(window.location.search).get('soa'), 10);
    if (soaId > 0) openSoaView(soaId);
});

async function openSoaView(id) {
    currentSoaId = id;
    document.getElementById('soaViewTitle').textContent = 'Payment Ledger — ' + soaNumber(id);
    document.getElementById('soaViewBody').innerHTML = '<div style="color:#888;">Loading…</div>';
    document.getElementById('soaViewOverlay').style.display = 'flex';

    const res = await apiGet('../api/billing_report.php?mode=summary&id=' + id);
    if (!res.success) {
        document.getElementById('soaViewBody').innerHTML = '<div style="color:#991b1b;">Failed to load statement.</div>';
        return;
    }
    renderSoaView(res.data);
}

// "Settle this account in 2 days — balance ₱29,000.00" (screen only).
function soaDueBanner(data, totals) {
    const due = data.due;
    if (!due || !DUE_RANK.hasOwnProperty(due.due_status)) return '';
    const d = Math.abs(Number(due.due_days));
    const when = due.due_status === 'overdue' ? `is ${d} day${d === 1 ? '' : 's'} overdue`
        : due.due_status === 'today' ? 'is due today'
        : `is due ${d === 1 ? 'tomorrow' : `in ${d} days`}`;
    const text = due.due_status === 'soon'
        ? `Settle this account ${d === 1 ? 'tomorrow' : `in ${d} days`}`
        : `This account ${when}`;
    return `<div class="soa-screen-only due-banner due-banner-${due.due_status}" role="status">${DUE_CLOCK}
        <span>${escapeHtml(text)} — balance ${money(totals.balance)} · settle by ${escapeHtml(dueShortDate(due.due_date))} (${escapeHtml(due.due_reason)})</span></div>`;
}

async function saveDueDate() {
    const value = document.getElementById('soaDueDate').value;
    const res = await apiPost('../api/billing_payment.php', { action: 'set_due_date', id: currentSoaId, due_date: value });
    if (res && res.success) {
        // Reload so the list highlight, filters and summary use the new date.
        window.location.href = 'billing.php?soa=' + encodeURIComponent(currentSoaId);
    } else {
        alert((res && res.message) || 'Could not save the due date.');
    }
}

function renderSoaView(data) {
    const t = data.transaction;
    const logoUrl = new URL('../assets/images/sanlogo.png', window.location.href).href;
    const issuedDate = new Date().toLocaleDateString(undefined, { year: 'numeric', month: '2-digit', day: '2-digit' });
    const formatLedgerDate = value => {
        if (!value) return '—';
        const parsed = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(parsed.getTime()) ? String(value) : parsed.toLocaleDateString(undefined, { year: '2-digit', month: '2-digit', day: '2-digit' });
    };
    const acct = data.account || t;
    const totals = data.totals || { subtotal: t.total_amount, discount_total: t.discount_amount, total: t.total_amount - t.discount_amount, amount_paid: t.amount_paid, balance: t.balance };
    const perms = data.permissions || {};
    // Lines that appear on the printed statement: not voided, not pending.
    const billedItems = data.items.filter(i => i.status !== 'voided' && !Number(i.is_pending));
    const SOURCE_GROUPS = [
        ['pickup', 'Pick-up'],
        ['registry', 'Registry / Package', i => !['chapel_days', 'chapel_excess', 'custom_item'].includes(i.item_type)],
        ['chapel', 'Chapel & Scheduling', i => ['chapel_days', 'chapel_excess', 'chapel_extension'].includes(i.item_type)],
        ['custom', 'Custom items', i => i.item_type === 'custom_item'],
        ['manual', 'Adjustments & other charges'],
    ];
    const groupOf = i => {
        if (i.source === 'pickup') return 'pickup';
        if (['chapel_days', 'chapel_excess', 'chapel_extension'].includes(i.item_type)) return 'chapel';
        if (i.item_type === 'custom_item') return 'custom';
        if (i.source === 'registry') return 'registry';
        return 'manual'; // manual adjustments and lines entered before central billing
    };
    const sourceLink = i => {
        if (i.source === 'pickup' && acct.reservation_id) return `<a class="soa-src" href="pickup_contract_print.php?reservation_id=${encodeURIComponent(acct.reservation_id)}" target="_blank" rel="noopener">View pick-up contract</a>`;
        if (i.source === 'registry' && i.source_ref_id) return `<a class="soa-src" href="deceased_registry.php?id=${encodeURIComponent(i.source_ref_id)}">View registry record</a>`;
        if (i.source === 'schedule') return `<a class="soa-src" href="scheduling.php">View schedule</a>`;
        return '';
    };
    const lineHtml = i => {
        const amount = (parseFloat(i.quantity) || 1) * (parseFloat(i.unit_price) || 0);
        const voided = i.status === 'voided';
        const waived = Number(i.is_waived) === 1;
        const pending = Number(i.is_pending) === 1;
        let amountCell = money(amount);
        if (waived) amountCell = `<s>${money(amount)}</s> <span class="soa-tag soa-tag-waived">Waived</span>`;
        else if (pending) amountCell = `<span class="soa-muted">${money(amount)}</span> <span class="soa-tag soa-tag-pending">Pending</span>`;
        else if (voided) amountCell = `<s>${money(amount)}</s> <span class="soa-tag">Voided</span>`;
        const note = waived ? (i.waived_reason || '') : (voided ? (i.void_reason || '') : '');
        const voidBtn = perms.can_void && !voided
            ? `<button type="button" class="soa-void-btn" onclick="voidBillingLine(${Number(i.id)})" aria-label="Void line">Void</button>` : '';
        return `<tr class="soa-line${voided ? ' is-voided' : ''}">
            <td><div>${escapeHtml(i.description || i.inventory_name || '—')}</div>
                <div class="soa-line-meta">${note ? escapeHtml(note) + ' · ' : ''}${sourceLink(i)}</div></td>
            <td class="align-center">${Number(i.quantity)} × ${money(i.unit_price)}</td>
            <td class="align-right">${amountCell}</td>
            <td class="align-right">${voidBtn}</td>
        </tr>`;
    };
    const itemsHtml = SOURCE_GROUPS.map(([key, label]) => {
        const lines = data.items.filter(i => groupOf(i) === key);
        if (!lines.length) return '';
        const groupTotal = lines.reduce((sum, i) => sum + (parseFloat(i.subtotal) || 0), 0);
        return `<tr class="soa-group"><td colspan="2">${label}</td><td class="align-right">${money(groupTotal)}</td><td></td></tr>${lines.map(lineHtml).join('')}`;
    }).join('') || '<tr><td colspan="4" class="soa-muted">No charges yet.</td></tr>';
    const hasVoided = data.items.some(i => i.status === 'voided');

    window.currentLedgerData = data;
    const paymentsHtml = data.payments.length ? data.payments.map(p => `
        <tr>
            <td>${new Date(p.paid_at.replace(' ', 'T')).toLocaleString()}</td>
            <td>${p.payment_method}</td>
            <td>${p.reference_number || '—'}</td>
            <td>${p.staff_name || '—'}</td>
            <td style="text-align:right;">${money(p.amount)}</td>
            <td><button type="button" class="ledger-receipt-btn" onclick="printOfficialReceipt(${Number(p.id)})">Official Receipt</button></td>
        </tr>`).join('') : '<tr><td colspan="6" style="color:#9aa4ad;">No payments recorded yet.</td></tr>';
    let runningBalance = 0;
    const ledgerRows = [];
    billedItems.forEach(item => {
        const amount = parseFloat(item.subtotal) || 0; // counted amount (0 when waived)
        runningBalance += amount;
        ledgerRows.push(`<tr><td>${formatLedgerDate(item.created_at || t.created_at)}</td><td>${item.description || item.inventory_name || 'Charge'}</td><td>—</td><td class="align-right">—</td><td class="align-right">${money(amount)}</td><td class="align-right">${money(runningBalance)}</td></tr>`);
    });
    data.payments.forEach(payment => {
        const amount = parseFloat(payment.amount) || 0;
        runningBalance -= amount;
        ledgerRows.push(`<tr><td>${formatLedgerDate(payment.paid_at)}</td><td>Payment - ${payment.payment_method || 'Cash'}</td><td>${payment.reference_number || '—'}</td><td class="align-right">${money(amount)}</td><td class="align-right">—</td><td class="align-right">${money(runningBalance)}</td></tr>`);
    });
    const statementLedgerHtml = ledgerRows.length ? ledgerRows.join('') : '<tr><td colspan="6" class="empty-ledger">No transactions recorded.</td></tr>';
    const printParticularsHtml = billedItems.length ? billedItems.map((item, index) => {
        const amount = parseFloat(item.subtotal) || 0;
        const label = escapeHtml(item.description || item.inventory_name || 'Funeral service') + (Number(item.is_waived) ? ' (waived)' : '');
        return `<tr><td class="particular-index">${index + 1}</td><td>${label}</td><td class="align-right">${money(amount)}</td></tr>`;
    }).join('') : '<tr><td class="particular-index">1</td><td>Funeral services</td><td class="align-right">' + money(totals.total) + '</td></tr>';
    const contractNumber = acct.account_no || t.contract_number || t.reference_number || soaNumber(t.id);
    const grandTotal = Math.max(0, parseFloat(totals.total) || 0);
    const deceasedLabel = acct.registry_deceased || acct.reservation_deceased || t.deceased_name || t.payor_name;
    const [acctStatusLabel, acctStatusClass] = ACCOUNT_STATUS[acct.account_status] || ACCOUNT_STATUS.open;

    document.getElementById('soaViewBody').innerHTML = `
        <div class="soa-print-document">
        <div class="soa-header">
            <div class="soa-letterhead">
                <img src="${logoUrl}" alt="San Guillermo Funeral Parlor">
                <div>
                    <div class="soa-brand">SAN GUILLERMO</div>
                    <div class="soa-parlor">FUNERAL PARLOR</div>
                    <div class="soa-contact">Main Office: 186 Iponan, Cagayan de Oro City<br>Chapel: 190 Iponan, Highway, Cagayan de Oro City</div>
                </div>
            </div>
            <div class="soa-contact soa-contact-right">Tel. No. 880-9053 / 880-1194<br>Cell.No. (0918) 926-3650 / (0997) 622-8147<br>E-mail address: sgfcpdobl@gmail.com</div>
        </div>
        <div class="soa-reference-box">
            <div><strong>STATEMENT DATE</strong><span>${issuedDate}</span></div>
            <div><strong>LPA/CONTRACT #</strong><span>${contractNumber}</span></div>
        </div>
        <div class="soa-form-title">STATEMENT OF ACCOUNT</div>
        <div class="soa-service-intro">For the funeral services rendered to the late <strong>${escapeHtml(deceasedLabel)}</strong>, they are as follows:</div>
        <table class="soa-print-only soa-particulars-table"><thead><tr><th>#</th><th>PARTICULARS</th><th class="align-right">AMOUNT (IN PESO)</th></tr></thead>
        <tbody>${printParticularsHtml}
            <tr class="particular-spacer-row"><td></td><td></td><td></td></tr>
            <tr class="grand-total-row"><td class="particular-index"><strong>${billedItems.length + 1}</strong></td><td><strong>GRAND TOTAL</strong></td><td class="align-right"><strong>${money(grandTotal)}</strong></td></tr>
        </tbody></table>
        <div class="soa-notes">
            <p>If you have any queries about this statement, please approach our authorized representative. You may also contact us through our numbers found on our letterhead.</p>
            <p>Kindly settle your balance a day before interment/transfer.</p>
            <p>Please be reminded of the no-payment-no-interment/transfer policy.</p>
            <p>Thank you.</p>
        </div>
        <div class="soa-signature-block">
            <div class="soa-signature">
                <div class="signature-line"></div>
                <strong>ENRICO LUIS J. PINEDA</strong>
                <div>CHAPEL MANAGER</div>
                <div>ST. PETER CHAPELS</div>
                <div>CAGAYAN DE ORO CITY</div>
            </div>
            <div class="soa-received">
                <div>Received and acknowledged by:</div>
                <div class="signature-line"></div>
                <strong>Family Representative</strong>
            </div>
        </div>
        <div class="soa-screen-only soa-meta-grid">
            <div>
                <div class="soa-eyebrow">Deceased</div>
                <div class="soa-person">${escapeHtml(deceasedLabel || '—')}</div>
                <div class="soa-deceased">Informant: ${escapeHtml(acct.family_name || acct.informant_name || t.payor_name || '—')}
                    · ${escapeHtml(acct.phone_number || acct.informant_contact || 'no contact on file')}</div>
            </div>
            <div class="soa-party-meta">
                <div><strong>Account no.</strong> ${escapeHtml(acct.account_no || soaNumber(t.id))}</div>
                <div><strong>Status</strong> <span class="acct-status ${acctStatusClass}">${acctStatusLabel}</span></div>
                <div><strong>Statement</strong> ${issuedDate}</div>
                ${t.payor_tin ? `<div><strong>TIN</strong> ${escapeHtml(t.payor_tin)}</div>` : ''}
                ${Number(acct.needs_review) ? `<div class="soa-review">Needs review: ${escapeHtml(acct.review_reason || '')}</div>` : ''}
                ${data.due && data.due.due_date ? `<div><strong>Settle by</strong> ${escapeHtml(dueShortDate(data.due.due_date))}
                    <span class="acct-muted">(${escapeHtml(data.due.due_reason)})</span></div>` : ''}
            </div>
        </div>
        ${soaDueBanner(data, totals)}
        ${perms.can_set_due ? `
        <div class="soa-screen-only due-edit">
            <label for="soaDueDate">Due date</label>
            <input type="date" id="soaDueDate" class="form-control" value="${escapeHtml(data.due && data.due.manual_due_date || '')}">
            <button type="button" class="svc-btn svc-btn-outline sm" onclick="saveDueDate()">Save</button>
            <span class="acct-muted">Leave empty to use the stay end / interment date.</span>
        </div>` : ''}

        <div class="soa-remittance-box">
            <div class="soa-remittance-title">Remittance Details</div>
            <div class="soa-remittance-line"><span>Payment status</span><strong>${t.payment_status}</strong></div>
            <div class="soa-remittance-line"><span>Balance due</span><strong>${money(t.balance)}</strong></div>
        </div>

        <div class="soa-print-legacy"> <div class="soa-print-only soa-section-title">Account Transactions</div>
        <table class="soa-print-only soa-table soa-statement-table"><thead><tr><th>Date</th><th>Description</th><th>Reference No</th><th class="align-right">Credit</th><th class="align-right">Debit</th><th class="align-right">Balance</th></tr></thead>
        <tbody>${statementLedgerHtml}</tbody></table>
        </div>

        <div class="soa-screen-only soa-section-head">
            <div class="soa-section-title">Charges</div>
            ${hasVoided ? `<label class="soa-voided-toggle"><input type="checkbox" onchange="document.getElementById('soaLines').classList.toggle('show-voided', this.checked)"> Show voided</label>` : ''}
        </div>
        <table class="soa-screen-only soa-table soa-lines" id="soaLines"><thead><tr><th>Description</th><th class="align-center">Qty × price</th><th class="align-right">Amount</th><th></th></tr></thead>
        <tbody>${itemsHtml}</tbody></table>

        <div class="soa-screen-only soa-totals-block">
            <div><span>Subtotal</span><strong>${money(totals.subtotal)}</strong></div>
            <div><span>Discounts${t.discount_reason ? ' (' + escapeHtml(t.discount_reason) + ')' : ''}</span><strong>${totals.discount_total > 0 ? '−' + money(totals.discount_total) : money(0)}</strong></div>
            <div><span>Total</span><strong>${money(totals.total)}</strong></div>
            <div><span>Paid</span><strong>${money(totals.amount_paid)}</strong></div>
            <div class="soa-balance-big ${totals.balance > 0 ? 'is-due' : 'is-paid'}">
                <span>Balance</span><strong>${totals.balance > 0 ? money(totals.balance) : 'Fully paid'}</strong>
            </div>
        </div>

        <div class="soa-screen-only soa-section-title">Payment Ledger</div>
        <table class="soa-screen-only soa-table ledger-payment-table"><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th>Staff</th><th class="align-right">Amount</th><th>Receipt</th></tr></thead>
        <tbody>${paymentsHtml}</tbody></table>

        <div class="soa-print-legacy soa-print-only soa-totals-detail">
            <div><span>Subtotal</span><strong>${money(t.total_amount)}</strong></div>
            <div><span>Discount${t.discount_reason ? ' (' + t.discount_reason + ')' : ''}</span><strong>${parseFloat(t.discount_amount) > 0 ? '-' + money(t.discount_amount) : '—'}</strong></div>
            <div><span>Total</span><strong>${money(Math.max(0, (parseFloat(t.total_amount) || 0) - (parseFloat(t.discount_amount) || 0)))} </strong></div>
            <div><span>Amount Paid</span><strong>${money(t.amount_paid)}</strong></div>
            <div class="soa-grand-total"><span>Balance Due</span><strong>${money(t.balance)}</strong></div>
        </div>
        <div class="soa-print-legacy soa-print-only soa-payment-details"><div class="soa-remittance-title">Payment Details</div><div>Payment records: ${data.payments.length}</div><div>Latest method: ${data.payments.length ? data.payments[data.payments.length - 1].payment_method : 'No payment recorded'}</div></div>

        <div class="soa-controls">${totals.balance > 0 ? `${perms.can_pay !== false ? `
        <div class="form-section-title">Add Payment</div>
        <div class="form-row">
            <div class="form-group"><input type="number" step="0.01" min="0.01" max="${totals.balance}" id="pay_amount" class="form-control" placeholder="Amount" aria-label="Payment amount"></div>
            <div class="form-group">
                <select id="pay_method" class="form-control" aria-label="Payment method">
                    <option>Cash</option><option>GCash</option><option>Bank Transfer</option><option>Check</option>
                </select>
            </div>
            <div class="form-group"><input type="text" id="pay_ref" class="form-control" placeholder="Reference / check no." aria-label="Reference number" disabled></div>
            <div class="form-group"><input type="text" id="pay_or" class="form-control" placeholder="OR number" aria-label="Official receipt number"></div>
            <div class="form-group"><button type="button" class="svc-btn svc-btn-gold" onclick="submitPayment()">Record</button></div>
        </div>` : ''}${window.userCan('billing', 'edit') ? `

        <div class="form-section-title">Apply / Update Discount</div>
        <div class="form-row">
            <div class="form-group"><input type="number" step="0.01" id="disc_amount" class="form-control" placeholder="Discount amount" value="${t.discount_amount || 0}"></div>
            <div class="form-group"><input type="text" id="disc_reason" class="form-control" placeholder="Reason" value="${t.discount_reason || ''}"></div>
            <div class="form-group"><button type="button" class="svc-btn svc-btn-outline" onclick="submitDiscount()">Apply</button></div>
        </div>` : ''}` : '<p style="color:#166534;font-weight:600;margin-top:10px;">✓ Fully paid</p>'}</div>
        </div>
    `;
    const paymentMethod = document.getElementById('pay_method');
    if (paymentMethod) paymentMethod.addEventListener('change', updatePaymentReferenceState);
    updatePaymentReferenceState();
}

function updatePaymentReferenceState() {
    const method = document.getElementById('pay_method');
    const reference = document.getElementById('pay_ref');
    if (!method || !reference) return;
    const needsReference = method.value !== 'Cash';
    reference.disabled = !needsReference;
    reference.required = needsReference;
    if (!needsReference) reference.value = '';
}

async function submitPayment() {
    const amount = document.getElementById('pay_amount').value;
    const method = document.getElementById('pay_method').value;
    const ref = document.getElementById('pay_ref').value;
    const orNumber = document.getElementById('pay_or')?.value || '';
    if (!amount || parseFloat(amount) <= 0) { showToast('Enter a valid payment amount.', 'error'); return; }
    if (method !== 'Cash' && !ref.trim()) { showToast('Enter the reference / check number for this payment.', 'error'); return; }

    try {
        const res = await apiPost('../api/billing_payment.php', { action: 'record_payment', id: currentSoaId, amount, payment_method: method, reference_number: ref, or_number: orNumber });
        if (res.success) {
            showToast(res.message || 'Payment recorded successfully.', 'success');
            openSoaView(currentSoaId);
            setTimeout(() => location.reload(), 1200);
        } else {
            showToast(res.message || 'Failed to record payment.', 'error');
        }
    } catch (error) {
        showToast('Payment failed. Please check your connection and try again.', 'error');
    }
}

async function submitDiscount() {
    const amount = document.getElementById('disc_amount').value;
    const reason = document.getElementById('disc_reason').value;
    try {
        const res = await apiPost('../api/billing_payment.php', { action: 'apply_discount', id: currentSoaId, discount_amount: amount, discount_reason: reason });
        if (res.success) {
            showToast(res.message || 'Discount applied successfully.', 'success');
            openSoaView(currentSoaId);
            setTimeout(() => location.reload(), 1200);
        } else {
            showToast(res.message || 'Failed to apply discount.', 'error');
        }
    } catch (error) {
        showToast('Discount update failed. Please check your connection and try again.', 'error');
    }
}

async function voidBillingLine(itemId) {
    const reason = prompt('Reason for voiding this line (required):');
    if (reason === null) return;
    if (!reason.trim()) { showToast('A reason is required to void a line.', 'error'); return; }
    const res = await apiPost('../api/billing_payment.php', { action: 'void_item', id: currentSoaId, item_id: itemId, reason });
    showToast(res.message || (res.success ? 'Line voided.' : 'Failed to void line.'), res.success ? 'success' : 'error');
    if (res.success) openSoaView(currentSoaId);
}

async function submitAdjustment() {
    const description = document.getElementById('adj_desc').value;
    const amount = document.getElementById('adj_amount').value;
    const reason = document.getElementById('adj_reason').value;
    if (!amount || Number(amount) === 0) { showToast('Enter a non-zero amount.', 'error'); return; }
    if (!reason.trim()) { showToast('A reason is required.', 'error'); return; }
    const res = await apiPost('../api/billing_payment.php', { action: 'add_adjustment', id: currentSoaId, description, amount, reason });
    showToast(res.message || (res.success ? 'Adjustment added.' : 'Failed to add adjustment.'), res.success ? 'success' : 'error');
    if (res.success) openSoaView(currentSoaId);
}

function closeSoaView() { document.getElementById('soaViewOverlay').style.display = 'none'; }
function generateSoaFromLedger() {
    if (!currentSoaId) return;
    printSoaView();
}
function printSoaView() {
    const w = window.open('', '_blank');
    const printStyles = `
        @page { size: Letter; margin: 0.45in; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: #243447; font-family: "Segoe UI", Arial, sans-serif; font-size: 14px; }
        .soa-print-document { width: 100%; margin: 0 auto; }
        .soa-screen-only { display: none !important; }
        .soa-print-only { display: block !important; }
        .soa-print-only.soa-table { display: table !important; }
        .soa-print-only.soa-particulars-table { display: table !important; }
        .soa-print-legacy { display: none !important; }
        .soa-header { display: flex; justify-content: space-between; align-items: flex-start; padding: 0 2px 11px; border-bottom: 2px solid #28333b; }
        .soa-letterhead { display: flex; align-items: center; gap: 10px; }
        .soa-letterhead img { width: 92px; height: 92px; object-fit: contain; }
        .soa-brand { color: #202a2e; font-family: Georgia, 'Times New Roman', serif; font-size: 28px; letter-spacing: .6px; }
        .soa-parlor { color: #8f4236; font-family: Georgia, 'Times New Roman', serif; font-size: 17px; letter-spacing: 1px; text-align: center; }
        .soa-contact { color: #293238; font-size: 10px; line-height: 1.5; margin-top: 5px; }
        .soa-contact-right { margin-top: 38px; text-align: right; }
        .soa-reference-box { display: flex; justify-content: flex-end; margin: 38px 0 62px; }
        .soa-reference-box > div { border: 1px solid #20282d; min-width: 122px; text-align: center; }
        .soa-reference-box strong, .soa-reference-box span { display: block; font-size: 12px; padding: 7px 10px; }
        .soa-reference-box strong { background: #f4f5f5; border-bottom: 1px solid #20282d; font-size: 10px; }
        .soa-form-title { color: #20282d; font-size: 25px; font-weight: 800; letter-spacing: 3px; margin-bottom: 52px; text-align: center; text-decoration: underline; }
        .soa-service-intro { color: #20282d; font-size: 14px; line-height: 1.5; margin: 0 12px 34px; }
        .soa-service-intro strong { font-weight: 800; }
        .soa-meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; padding: 18px 4px 16px; }
        .soa-eyebrow { color: #718096; font-size: 9px; font-weight: 700; letter-spacing: 1.2px; text-transform: uppercase; }
        .soa-person { color: #000000; font-size: 17px; font-weight: 750; margin-top: 5px; }
        .soa-deceased { color: #687789; font-size: 10px; margin-top: 7px; }
        .soa-party-meta { color: #526273; font-size: 10px; line-height: 1.8; }
        .soa-party-meta strong { color: #243447; display: inline-block; min-width: 72px; }
        .soa-remittance-box { display: none; }
        .soa-remittance-title { font-size: 10px; font-weight: 800; letter-spacing: .7px; margin-bottom: 5px; text-transform: uppercase; }
        .soa-remittance-line { display: flex; justify-content: space-between; font-size: 10px; line-height: 1.65; }
        .soa-remittance-line strong { font-size: 12px; }
        .soa-section-title { color: #000000; font-size: 11px; font-weight: 800; letter-spacing: .5px; margin: 22px 0 8px; text-transform: uppercase; }
        .soa-table { border-collapse: collapse; width: 100%; }
        .soa-table th { background: #1d322d; color: #fff; font-size: 8px; letter-spacing: .5px; padding: 8px 7px; text-align: left; text-transform: uppercase; }
        .soa-table td { border-bottom: 1px solid #e5eaf0; color: #405163; padding: 9px; }
        .soa-table tbody tr:nth-child(even) { background: #f7f9fb; }
        .soa-particulars-table { width: 100%; table-layout: fixed; border: 1px solid #20282d; font-size: 14px; margin: 0 0 42px; }
        .soa-particulars-table th, .soa-particulars-table td { border: 1px solid #20282d; padding: 10px 12px; line-height: 1.35; vertical-align: middle; }
        .soa-particulars-table th { background: #fff; color: #20282d; font-size: 13px; }
        .soa-particulars-table th:first-child, .soa-particulars-table td:first-child { width: 8%; text-align: center; }
        .soa-particulars-table th:nth-child(2), .soa-particulars-table td:nth-child(2) { width: 62%; text-align: left; }
        .soa-particulars-table th:nth-child(3), .soa-particulars-table td:nth-child(3) { width: 30%; text-align: right; white-space: nowrap; }
        .particular-index { text-align: center; }
        .particular-spacer-row td { height: 28px; }
        .grand-total-row td { height: 30px; }
        .soa-notes { color: #20282d; font-size: 13px; line-height: 1.75; margin: 0 12px; }
        .soa-notes p { margin: 0 0 14px; }
        .soa-signature-block { position: relative; height: 250px; margin: 72px 12px 0; }
        .soa-signature, .soa-received { color: #20282d; font-size: 12px; text-align: center; }
        .soa-signature { position: absolute; right: 3%; top: 0; min-width: 260px; }
        .soa-signature strong { display: block; font-size: 12px; text-decoration: underline; }
        .soa-received { position: absolute; left: 0; bottom: 18px; min-width: 225px; text-align: left; }
        .signature-line { border-bottom: 1px solid #20282d; height: 36px; margin-top: 10px; }
        .soa-received .signature-line { height: 30px; margin-top: 18px; width: 190px; }
        .soa-received strong { display: block; font-size: 11px; font-style: italic; text-align: center; width: 190px; }
        .soa-statement-table { font-size: 10px; }
        .soa-statement-table th:first-child { width: 12%; }
        .soa-statement-table th:nth-child(2) { width: 34%; }
        .soa-statement-table th:nth-child(3) { width: 18%; }
        .soa-statement-table th:nth-child(n+4) { width: 12%; }
        .empty-ledger { color: #8995a3; text-align: center; }
        .align-center { text-align: center !important; }
        .align-right { text-align: right !important; }
        .soa-totals { color: #526273; line-height: 1.9; margin: 12px 0 22px; text-align: right; }
        .soa-totals-detail { display: none; }
        .soa-totals-detail > div { display: flex; justify-content: space-between; line-height: 1.8; }
        .soa-totals-detail strong { color: #243447; }
        .soa-grand-total { border-top: 2px solid #1d322d; color: #000000; font-size: 12px; font-weight: 800; margin-top: 4px; padding-top: 4px; }
        .soa-payment-details { display: none; }
        .soa-payment-details .soa-remittance-title { background: #1d322d; color: #fff; margin: 0 0 5px; padding: 5px 8px; }
        .soa-controls { display: none; }
        .soa-footer { border-top: 2px solid #8f4236; color: #20282d; font-family: Georgia, 'Times New Roman', serif; font-size: 17px; font-style: italic; margin-top: 0; padding: 10px 15px; text-align: left; }
        .soa-totals { display: none; }
    `;
    w.document.write('<html><head><title>' + soaNumber(currentSoaId) + '</title><style>' + printStyles + '</style></head><body>' + document.getElementById('soaViewBody').innerHTML + '</body></html>');
    w.document.close();
    w.onload = function() { w.focus(); w.print(); };
}

function printOfficialReceipt(paymentId) {
    const data = window.currentLedgerData;
    if (!data || !data.transaction) return;
    const payment = (data.payments || []).find(item => Number(item.id) === Number(paymentId));
    if (!payment) return;

    const transaction = data.transaction;
    const receiptNumber = String(payment.id).padStart(4, '0');
    window.activeReceiptPaymentId = Number(payment.id);
    window.activeReceiptTransactionId = Number(transaction.id);
    const paidDate = new Date(String(payment.paid_at || '').replace(' ', 'T'));
    const formattedDate = Number.isNaN(paidDate.getTime()) ? (payment.paid_at || '—') : paidDate.toLocaleDateString();
    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[char]);
    const amountToWords = value => {
        const small = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        const scales = ['', 'Thousand', 'Million', 'Billion', 'Trillion'];
        const wordsUnderThousand = number => {
            const words = [];
            if (number >= 100) {
                words.push(small[Math.floor(number / 100)], 'Hundred');
                number %= 100;
            }
            if (number >= 20) {
                words.push(tens[Math.floor(number / 10)]);
                number %= 10;
            }
            if (number > 0) words.push(small[number]);
            return words.join(' ');
        };
        let centsTotal = Math.round((Number(value) || 0) * 100);
        const cents = centsTotal % 100;
        let whole = Math.floor(centsTotal / 100);
        const chunks = [];
        let scaleIndex = 0;
        while (whole > 0) {
            const chunk = whole % 1000;
            if (chunk > 0) {
                chunks.unshift([wordsUnderThousand(chunk), scales[scaleIndex]].filter(Boolean).join(' '));
            }
            whole = Math.floor(whole / 1000);
            scaleIndex++;
        }
        const words = chunks.join(' ') || 'Zero';
        const centavos = cents > 0 ? ` and ${wordsUnderThousand(cents)} Centavos` : '';
        return `${words} Pesos${centavos} Only`;
    };
    const amountReceived = Number(payment.amount) || 0;
    const method = String(payment.payment_method || 'Cash');
    const normalizedMethod = method.toLowerCase();
    const isCash = normalizedMethod === 'cash';
    const isCheck = normalizedMethod.includes('check') || normalizedMethod.includes('cheque');
    const methodOther = !isCash && !isCheck ? method : '';
    const invoiceItems = data.items || [];
    const invoiceRows = invoiceItems.length
        ? invoiceItems.map(item => {
            const itemAmount = Number(item.subtotal) || (Number(item.quantity || 1) * Number(item.unit_price || 0));
            return `<tr><td>${escapeHtml(item.description || item.inventory_name || 'Funeral service')}</td><td class="amount-cell">${money(itemAmount)}</td></tr>`;
        }).join('')
        : `<tr><td>Funeral services</td><td class="amount-cell">${money(transaction.total_amount)}</td></tr>`;
    const discountAmount = Number(transaction.discount_amount) || 0;
    const totalDue = Math.max(0, (Number(transaction.total_amount) || 0) - discountAmount);
    const customerSignatureMarkup = payment.customer_signature_data
        ? `<img src="${escapeHtml(payment.customer_signature_data)}" alt="Customer signature">`
        : '';
    const authorizedSignatureMarkup = payment.authorized_signature_data
        ? `<img src="${escapeHtml(payment.authorized_signature_data)}" alt="Authorized signature">`
        : '';

    const receiptDocument = `
        <html><head><title>Service Invoice No. ${receiptNumber}</title><style>
            @page { size: 5.5in 14in; margin: 0.18in; }
            * { box-sizing: border-box; }
            body { margin: 0; color: #242424; font-family: Arial, Helvetica, sans-serif; background: #fff; font-size: 10pt; }
            .invoice { width: 100%; max-width: 5.14in; margin: 0 auto; padding: 0; }
            .business-name { margin: 0; font-family: Georgia, 'Times New Roman', serif; font-size: 23pt; line-height: 1.1; font-weight: 700; }
            .business-details { font-family: Georgia, 'Times New Roman', serif; font-size: 10.5pt; line-height: 1.34; }
            .invoice-heading { display: flex; justify-content: space-between; align-items: center; margin: 14px 0 10px; }
            .invoice-title { display: inline-block; padding: 7px 14px; border-radius: 18px; background: #333; color: #fff; font-size: 17pt; line-height: 1.2; font-style: italic; font-weight: 700; }
            .invoice-number { color: #b51f45; font-family: Georgia, 'Times New Roman', serif; font-size: 22pt; font-weight: 700; letter-spacing: 4px; white-space: nowrap; }
            .form-lines { display: grid; gap: 8px; margin: 8px 0; }
            .line-field { display: flex; align-items: end; gap: 6px; min-height: 23px; font-size: 10pt; }
            .line-field label { white-space: nowrap; }
            .line-field span { flex: 1; min-width: 30px; min-height: 19px; border-bottom: 1px solid #333; padding: 0 3px 2px; }
            .field-row { display: grid; grid-template-columns: 1.2fr 0.75fr 1.25fr; gap: 10px; }
            .amount-payment { width: 100%; border: 1px solid #333; border-collapse: collapse; margin: 10px 0; }
            .amount-payment th, .amount-payment td { border: 1px solid #333; padding: 7px 9px; }
            .amount-payment th { text-align: center; font-weight: 700; }
            .amount-words { height: 56px; vertical-align: top; font-size: 9pt; }
            .payment-mode td { height: 38px; width: 33.333%; }
            .tick { font-weight: 700; }
            .items { width: 100%; margin-top: 11px; border-collapse: collapse; table-layout: fixed; }
            .items th, .items td { border: 1px solid #333; padding: 6px 8px; }
            .items th { background: #555; color: #fff; text-align: left; font-size: 9pt; }
            .items th:last-child, .items td:last-child { width: 27%; }
            .items .amount-head { text-align: center; background: #fff; color: #222; }
            .items tbody td { height: 32px; font-size: 9pt; }
            .items .amount-cell { text-align: left; white-space: nowrap; }
            .items .section-row td { height: 32px; font-weight: 700; }
            .items .total-row td { height: 38px; font-weight: 700; }
            .items .tax-row td { height: 32px; color: #444; }
            .items .tax-label { text-align: right; }
            .items .grand-total td { font-size: 11pt; font-weight: 700; }
            .signature-area { display: grid; grid-template-columns: 1fr 1.1fr; gap: 48px; align-items: end; margin: 14px 0 12px; }
            .customer-box { border: 1px solid #333; border-radius: 9px; overflow: hidden; }
            .customer-box div { min-height: 27px; padding: 5px 8px; border-bottom: 1px solid #333; font-size: 8.5pt; }
            .customer-box div:last-child { display: grid; grid-template-columns: 1fr 1fr; border: 0; padding: 0; }
            .customer-box div:last-child span { padding: 5px 8px; }
            .customer-box div:last-child span + span { border-left: 1px solid #333; }
            .authorized-signature { text-align: center; padding-bottom: 2px; font-size: 8pt; }
            .signature-click-target { cursor: pointer; }
            .signature-click-target:hover { background: #f4f6f4; }
            .customer-signature-area { display: grid; grid-template-rows: 32px auto; min-width: 0; }
            .customer-signature-area .signature-image { padding: 0 !important; border: 0 !important; display: grid; place-items: center; }
            .signature-image img { display: block; max-width: 100%; max-height: 30px; object-fit: contain; }
            .customer-signature-area .signature-caption { padding: 3px 5px !important; border: 0 !important; border-top: 1px solid #333 !important; font-size: 7pt; }
            .authorized-signature-line { display: grid; place-items: end center; height: 42px; border-bottom: 1px solid #333; margin-bottom: 3px; }
            .authorized-signature-line img { max-width: 92%; max-height: 38px; object-fit: contain; }
            .authorized-signer-name { font-size: 7pt; min-height: 10px; }
            .printer-footer { display: flex; justify-content: space-between; gap: 15px; font-size: 7.4pt; line-height: 1.45; }
            .printer-footer > div { max-width: 50%; }
            .printer-accreditation { text-align: right; align-self: end; }
            @media screen {
                body { background: #e8e8e8; padding: 18px 0; }
                .invoice { background: white; min-height: 13.6in; padding: 0.08in; box-shadow: 0 2px 12px rgba(0,0,0,.16); }
            }
            @media print {
                .invoice { max-width: none; }
                tr, .signature-area, .printer-footer { break-inside: avoid; }
                .signature-click-target:hover { background: transparent; }
            }
        </style></head><body>
        <main class="invoice">
            <header>
                <h1 class="business-name">San Guillermo Funeral Parlor</h1>
                <div class="business-details">VAT Reg. TIN: 103-313-156-000<br>LUIS RAMON M. PINEDA - <em>Proprietor</em><br>#186 Iponan, Cagayan de Oro City</div>
            </header>
            <div class="invoice-heading">
                <div class="invoice-title">SERVICE INVOICE</div>
                <div class="invoice-number">No. ${receiptNumber}</div>
            </div>
            <section class="form-lines" aria-label="Receipt details">
                <div class="line-field"><label>DATE:</label><span>${escapeHtml(formattedDate)}</span></div>
                <div class="line-field"><label>RECEIVED FROM:</label><span>${escapeHtml(transaction.payor_name || '')}</span></div>
                <div class="line-field"><label>ADDRESS:</label><span></span></div>
                <div class="field-row">
                    <div class="line-field"><label>TIN:</label><span>${escapeHtml(transaction.payor_tin || '')}</span></div>
                    <div class="line-field"><label>QTY:</label><span>1</span></div>
                    <div class="line-field"><label>UNIT COST:</label><span>${money(amountReceived)}</span></div>
                </div>
            </section>
            <table class="amount-payment">
                <tr><th colspan="3">THE AMOUNT OF</th></tr>
                <tr><td class="amount-words" colspan="3">${escapeHtml(amountToWords(amountReceived))}</td></tr>
                <tr><th colspan="3">MODE OF PAYMENT</th></tr>
                <tr class="payment-mode">
                    <td>CASH: ${isCash ? '<span class="tick">&#10003;</span>' : ''}</td>
                    <td>CHECK NO.: ${isCheck ? escapeHtml(payment.reference_number || '') : ''}</td>
                    <td>OTHERS: ${methodOther ? escapeHtml(methodOther) : ''}</td>
                </tr>
            </table>
            <table class="items">
                <thead><tr><th colspan="2">IN PAYMENT OF THE FOLLOWING:</th></tr><tr><th></th><th class="amount-head">AMOUNT</th></tr></thead>
                <tbody>
                    ${invoiceRows}
                    <tr class="total-row"><td style="text-align:center;">TOTAL</td><td class="amount-cell">${money(transaction.total_amount)}</td></tr>
                    <tr class="tax-row"><td>VATable Sales</td><td class="amount-cell">—</td></tr>
                    <tr class="tax-row"><td>VAT-Exempt Sales</td><td class="amount-cell">—</td></tr>
                    <tr class="tax-row"><td>Zero Rated Sales</td><td class="amount-cell">—</td></tr>
                    <tr class="tax-row"><td>VAT Amount</td><td class="amount-cell">—</td></tr>
                    <tr class="tax-row"><td class="tax-label">Total Sales (VAT Inclusive)</td><td class="amount-cell">—</td></tr>
                    <tr class="tax-row"><td class="tax-label">Less: VAT</td><td class="amount-cell">—</td></tr>
                    <tr class="tax-row"><td class="tax-label">Amount Net of VAT</td><td class="amount-cell">—</td></tr>
                    <tr class="tax-row"><td class="tax-label">Less: Discount${transaction.discount_reason ? ' (' + escapeHtml(transaction.discount_reason) + ')' : ''}</td><td class="amount-cell">${money(discountAmount)}</td></tr>
                    <tr class="tax-row"><td class="tax-label">Amount Due</td><td class="amount-cell">${money(totalDue)}</td></tr>
                    <tr class="tax-row"><td class="tax-label">Payment Received This Receipt</td><td class="amount-cell">${money(amountReceived)}</td></tr>
                    <tr class="tax-row"><td class="tax-label">Balance After Payment</td><td class="amount-cell">${money(transaction.balance)}</td></tr>
                    <tr class="grand-total"><td style="text-align:center;">TOTAL AMOUNT DUE:</td><td class="amount-cell">${money(totalDue)}</td></tr>
                </tbody>
            </table>
            <section class="signature-area">
                <div class="customer-box">
                    <div>Sr. Citizen TIN:</div>
                    <div class="customer-fields"><span>OSCA/PWD ID NO.:</span><span class="customer-signature-area signature-click-target" data-signature-role="customer"><span class="signature-image">${customerSignatureMarkup}</span><span class="signature-caption">Signature: ${escapeHtml(payment.customer_signer_name || '')}</span></span></div>
                </div>
                <div class="authorized-signature signature-click-target" data-signature-role="authorized"><div class="authorized-signature-line">${authorizedSignatureMarkup}</div><div class="authorized-signer-name">${escapeHtml(payment.authorized_signer_name || '')}</div>Authorized Signature</div>
            </section>
            <footer class="printer-footer">
                <div><strong>4J PRINTING SERVICES</strong> #57 Makahambus St., CDOC<br>NON-VAT Reg. TIN: 181-680-216-000<br>Auth. to Print No.: 098AU20260000003733<br>Date issued: MAR. 12, 2026<br>100 Bks. (50x2) 0001 - 5000</div>
                <div class="printer-accreditation">Printer's Accredit. No.: 098MP20240000000025<br>Accredit. Date: MAY 23, 2024<br>Expiry Date: MAY 22, 2029</div>
            </footer>
        </main></body></html>
    `;

    const previewFrame = document.getElementById('receiptPreviewFrame');
    previewFrame.onload = function() {
        const signatureAreas = previewFrame.contentDocument.querySelectorAll('[data-signature-role]');
        signatureAreas.forEach(area => {
            area.addEventListener('click', () => openReceiptSignatureEditor(area.dataset.signatureRole));
        });
    };
    previewFrame.srcdoc = receiptDocument;
    updateReceiptSignatureButtons(payment);
    document.getElementById('receiptPreviewWrap').style.display = 'block';
    document.getElementById('receiptSignatureEditor').style.display = 'none';
    document.getElementById('receiptModalActions').style.display = 'flex';
    document.getElementById('officialReceiptOverlay').style.display = 'flex';
}

function updateReceiptSignatureButtons(payment) {
    document.getElementById('addCustomerReceiptSignatureBtn').textContent = payment.customer_signature_data
        ? 'Replace Customer Signature'
        : 'Add Customer Signature';
    document.getElementById('addAuthorizedReceiptSignatureBtn').textContent = payment.authorized_signature_data
        ? 'Replace Authorized Signature'
        : 'Add Authorized Signature';
}

function closeOfficialReceipt() {
    document.getElementById('officialReceiptOverlay').style.display = 'none';
    window.activeReceiptPaymentId = null;
    window.activeReceiptTransactionId = null;
}

function printReceiptPreview() {
    const frame = document.getElementById('receiptPreviewFrame');
    if (frame && frame.contentWindow) {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    }
}

function openReceiptSignatureEditor(signerType) {
    const payment = (window.currentLedgerData?.payments || []).find(item => Number(item.id) === Number(window.activeReceiptPaymentId));
    if (!payment || !['customer', 'authorized'].includes(signerType)) return;

    window.receiptSignerType = signerType;
    const isCustomer = signerType === 'customer';
    document.getElementById('receiptSignatureEditorTitle').textContent = isCustomer ? 'Customer / Representative Signature' : 'Authorized Signature';
    document.getElementById('receiptSignatureEditorHint').textContent = isCustomer
        ? 'Ask the customer or representative to sign in the box below.'
        : 'Sign in the box below using the authorized staff member’s signature.';
    document.getElementById('receiptSignerNameLabel').textContent = isCustomer ? 'Customer / Representative name' : 'Authorized signer';
    const nameInput = document.getElementById('receiptSignerName');
    nameInput.value = isCustomer ? (payment.customer_signer_name || window.currentLedgerData.transaction.payor_name || '') : receiptAuthorizedSignerName;
    nameInput.readOnly = !isCustomer;
    nameInput.required = isCustomer;

    const canvas = document.getElementById('receiptSignatureCanvas');
    const context = canvas.getContext('2d');
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.strokeStyle = '#172622';
    context.lineWidth = 3;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    window.receiptSignatureHasInk = false;
    let isDrawing = false;
    let lastPoint = null;

    const getPoint = event => {
        const rect = canvas.getBoundingClientRect();
        return {
            x: (event.clientX - rect.left) * canvas.width / rect.width,
            y: (event.clientY - rect.top) * canvas.height / rect.height
        };
    };
    canvas.onpointerdown = event => {
        event.preventDefault();
        canvas.setPointerCapture(event.pointerId);
        isDrawing = true;
        lastPoint = getPoint(event);
        context.beginPath();
        context.moveTo(lastPoint.x, lastPoint.y);
        context.lineTo(lastPoint.x + 0.1, lastPoint.y + 0.1);
        context.stroke();
        window.receiptSignatureHasInk = true;
        document.getElementById('saveReceiptSignatureBtn').disabled = false;
    };
    canvas.onpointermove = event => {
        if (!isDrawing) return;
        event.preventDefault();
        const point = getPoint(event);
        context.beginPath();
        context.moveTo(lastPoint.x, lastPoint.y);
        context.lineTo(point.x, point.y);
        context.stroke();
        lastPoint = point;
    };
    canvas.onpointerup = canvas.onpointercancel = canvas.onpointerleave = () => {
        isDrawing = false;
        lastPoint = null;
    };

    document.getElementById('saveReceiptSignatureBtn').disabled = true;
    document.getElementById('receiptPreviewWrap').style.display = 'none';
    document.getElementById('receiptModalActions').style.display = 'none';
    document.getElementById('receiptSignatureEditor').style.display = 'block';
    canvas.style.touchAction = 'none';
}

function clearReceiptSignaturePad() {
    const canvas = document.getElementById('receiptSignatureCanvas');
    const context = canvas.getContext('2d');
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    window.receiptSignatureHasInk = false;
    document.getElementById('saveReceiptSignatureBtn').disabled = true;
}

function closeReceiptSignatureEditor() {
    document.getElementById('receiptSignatureEditor').style.display = 'none';
    document.getElementById('receiptPreviewWrap').style.display = 'block';
    document.getElementById('receiptModalActions').style.display = 'flex';
    window.receiptSignerType = null;
}

async function saveReceiptSignature() {
    if (!window.receiptSignatureHasInk || !window.receiptSignerType) return;
    const signerType = window.receiptSignerType;
    const signerName = document.getElementById('receiptSignerName').value.trim();
    if (!signerName) {
        showToast('Enter the signer name before saving.', 'error');
        return;
    }

    const saveButton = document.getElementById('saveReceiptSignatureBtn');
    saveButton.disabled = true;
    try {
        const result = await apiPost('../api/billing_payment.php', {
            action: 'save_receipt_signature',
            id: window.activeReceiptTransactionId,
            payment_id: window.activeReceiptPaymentId,
            signer_type: signerType,
            signer_name: signerName,
            signature_data: document.getElementById('receiptSignatureCanvas').toDataURL('image/png')
        });
        if (!result.success) {
            showToast(result.message || 'Could not save this signature.', 'error');
            saveButton.disabled = false;
            return;
        }

        const payment = (window.currentLedgerData?.payments || []).find(item => Number(item.id) === Number(window.activeReceiptPaymentId));
        if (payment) {
            if (signerType === 'customer') {
                payment.customer_signature_data = document.getElementById('receiptSignatureCanvas').toDataURL('image/png');
                payment.customer_signer_name = signerName;
            } else {
                payment.authorized_signature_data = document.getElementById('receiptSignatureCanvas').toDataURL('image/png');
                payment.authorized_signer_name = receiptAuthorizedSignerName;
            }
            updateReceiptSignatureButtons(payment);
        }
        closeReceiptSignatureEditor();
        printOfficialReceipt(window.activeReceiptPaymentId);
        showToast(result.message || 'Signature saved to this receipt.', 'success');
    } catch (error) {
        saveButton.disabled = false;
        showToast('Unable to save the signature. Check your connection and try again.', 'error');
    }
}

</script>

<style>
.soa-print-only { display: none !important; }
.soa-screen-only { display: block; }
.soa-screen-only.soa-table { display: table; }
.builder-panel #soaViewBody { padding: 22px 24px 18px !important; max-height: 66vh !important; overflow-y: auto; overflow-x: hidden; background: #f8fafc; }
.builder-panel #soaViewBody .soa-print-document { width: 100%; max-width: 760px; margin: 0 auto; }
.builder-panel #soaViewBody .soa-header,
.builder-panel #soaViewBody .soa-reference-box,
.builder-panel #soaViewBody .soa-form-title,
.builder-panel #soaViewBody .soa-service-intro,
.builder-panel #soaViewBody .soa-notes,
.builder-panel #soaViewBody .soa-signature-block { display: none !important; }
.builder-panel #soaViewBody .soa-screen-only.soa-meta-grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 18px; margin-bottom: 14px; padding: 16px 18px; background: #fff; border: 1px solid #e3e9ef; border-radius: 10px; }
.builder-panel #soaViewBody .soa-eyebrow { color: #8491a0; font-size: .68rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
    .builder-panel #soaViewBody .soa-person { color: #000000; font-size: 1.1rem; font-weight: 800; margin-top: 4px; }
.builder-panel #soaViewBody .soa-deceased { color: #667789; font-size: .75rem; margin-top: 5px; }
.builder-panel #soaViewBody .soa-party-meta { color: #526273; font-size: .74rem; line-height: 1.7; }
.builder-panel #soaViewBody .soa-party-meta strong { color: #243447; display: inline-block; min-width: 82px; }
    .builder-panel #soaViewBody .soa-remittance-box { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 0 0 18px; padding: 13px 16px; background: var(--color-primary); border-radius: 10px; color: #fff; }
.builder-panel #soaViewBody .soa-remittance-title { grid-column: 1 / -1; color: #d8b765; font-size: .7rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
.builder-panel #soaViewBody .soa-remittance-line { display: flex; flex-direction: column; gap: 3px; font-size: .73rem; color: #cbd8e3; }
.builder-panel #soaViewBody .soa-remittance-line strong { color: #fff; font-size: .95rem; }
    .builder-panel #soaViewBody .soa-screen-only.soa-section-title { color: #000000; font-size: .82rem; font-weight: 800; letter-spacing: .04em; margin: 16px 0 8px; text-transform: uppercase; }
.builder-panel #soaViewBody .soa-screen-only.soa-table { border-collapse: collapse; table-layout: fixed; width: 100%; font-size: .75rem; }
.builder-panel #soaViewBody .soa-screen-only.soa-table th { background: #edf2f6; color: #526273; font-size: .67rem; font-weight: 800; padding: 9px 8px; text-align: left; text-transform: uppercase; }
.builder-panel #soaViewBody .soa-screen-only.soa-table td { border-bottom: 1px solid #e4eaf0; color: #405163; padding: 9px 8px; overflow-wrap: anywhere; }
.builder-panel #soaViewBody .ledger-payment-table th:last-child { width: 118px; }
.builder-panel #soaViewBody .ledger-payment-table td:last-child { text-align: center; white-space: nowrap; }
.ledger-receipt-btn { background: #fff7df; border: 1px solid var(--color-accent); border-radius: 6px; color: #8a641e; cursor: pointer; font-size: .68rem; font-weight: 800; padding: 6px 8px; }
.ledger-receipt-btn:hover { background: var(--color-accent); color: #fff; }
.receipt-overlay { z-index: 2200; align-items: center; overflow: hidden; padding: 16px; }
.receipt-modal-panel {
    display: flex;
    flex-direction: column;
    width: min(900px, 100%);
    height: min(94vh, 1260px);
    overflow: hidden;
    background: #f5f6f3;
    box-shadow: 0 22px 60px rgba(16, 40, 36, 0.28);
}
.receipt-modal-panel .builder-header { flex: 0 0 auto; }
.receipt-modal-panel .builder-header h3 { color: var(--color-primary); }
.receipt-close {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border: 1px solid #d8e1db;
    border-radius: 7px;
    background: #fff;
    color: #41554d;
    cursor: pointer;
    font-size: 1.35rem;
}
.receipt-preview-wrap {
    flex: 1;
    min-height: 0;
    padding: 14px;
}
.receipt-preview-wrap iframe {
    display: block;
    width: 100%;
    height: 100%;
    border: 1px solid #d8ddd8;
    border-radius: 6px;
    background: #e8e8e8;
}
.receipt-modal-actions {
    flex: 0 0 auto;
    flex-wrap: wrap;
}
.receipt-signature-editor {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 22px 24px;
    background: #fff;
}
.receipt-signature-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 18px;
}
.receipt-signature-heading > div { display: grid; gap: 4px; }
.receipt-signature-heading strong { color: var(--color-primary); font-size: 1rem; }
.receipt-signature-heading span { color: #66766f; font-size: 0.82rem; }
.receipt-signer-label {
    display: block;
    margin: 0 0 6px;
    color: #43564f;
    font-size: 0.76rem;
    font-weight: 700;
}
#receiptSignerName { max-width: 480px; margin-bottom: 14px; }
.receipt-signature-pad-wrap {
    overflow: hidden;
    border: 1px solid #cbd6ce;
    border-radius: 8px;
    background: #fff;
}
#receiptSignatureCanvas {
    display: block;
    width: 100%;
    height: 260px;
    background: #fff;
    cursor: crosshair;
    touch-action: none;
}
.receipt-signature-actions {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 14px;
}
.receipt-signature-actions button:disabled { opacity: 0.55; cursor: not-allowed; }
@media (max-width: 680px) {
    .receipt-overlay { padding: 8px; }
    .receipt-modal-panel { height: calc(100vh - 16px); }
    .receipt-preview-wrap { padding: 8px; }
    .receipt-modal-actions { justify-content: stretch; padding: 12px; }
    .receipt-modal-actions button { flex: 1 1 100%; justify-content: center; }
    .receipt-signature-editor { padding: 16px; }
    #receiptSignatureCanvas { height: 220px; }
}
.builder-panel #soaViewBody .soa-screen-only.soa-table tbody tr:nth-child(even) { background: #fff; }
.builder-panel #soaViewBody .soa-totals { display: block; margin: 12px 0 18px auto; max-width: 260px; color: #526273; font-size: .78rem; line-height: 1.8; text-align: right; }
    .builder-panel #soaViewBody .soa-balance { border-top: 2px solid var(--color-primary); color: #000000; font-size: .95rem; font-weight: 800; padding-top: 4px; }
.builder-panel #soaViewBody .soa-controls { display: block; border-top: 1px solid #dfe6ed; margin-top: 18px; padding-top: 2px; }
.builder-panel #soaViewBody .soa-controls .form-row { display: grid; grid-template-columns: minmax(110px, .8fr) minmax(140px, 1fr) minmax(180px, 1.2fr) auto; gap: 10px; align-items: end; }
.builder-panel #soaViewBody .soa-controls .form-group { min-width: 0; }
.builder-panel #soaViewBody .soa-controls .form-control { min-height: 38px; border: 1px solid #d6e0e8; border-radius: 8px; box-sizing: border-box; padding: 8px 10px; }
.builder-panel #soaViewBody .soa-controls .form-control:focus { border-color: #c59a45; box-shadow: 0 0 0 3px rgba(197,154,69,.14); outline: none; }
.builder-panel #soaViewBody .soa-controls .form-control:disabled { background: #eef2f5; color: #9aa6b2; cursor: not-allowed; }
@media (max-width: 700px) {
    .builder-panel #soaViewBody { padding: 16px 14px 14px !important; }
    .builder-panel #soaViewBody .soa-screen-only.soa-meta-grid { grid-template-columns: 1fr; gap: 8px; }
    .builder-panel #soaViewBody .soa-controls .form-row { grid-template-columns: 1fr 1fr; }
    .builder-panel #soaViewBody .soa-controls .form-group:nth-child(3) { grid-column: 1 / -1; }
}
.billing-stats-row { display:grid; grid-template-columns:repeat(4,1fr); gap:18px; margin-bottom:22px; }
.billing-stat-card { background:#fff; border:1px solid #edf0f3; border-radius:12px; padding:18px 18px 16px; box-shadow:0 2px 10px rgba(15,23,42,0.04); min-height:112px; display:flex; flex-direction:column; justify-content:center; }
.billing-stat-label { font-size:0.72rem; color:var(--color-text-muted); margin-bottom:10px; font-weight:700; letter-spacing:0.04em; text-transform:uppercase; }
.billing-stat-value { font-size:1.8rem; line-height:1.1; font-weight:800; color:#111827; }
.billing-list-toolbar { display:flex; justify-content:flex-end; align-items:center; gap:14px; margin-bottom:12px; }
.billing-pagination { display:flex; align-items:center; justify-content:flex-end; gap:10px; padding:14px 12px 2px; color:#555; font-size:0.78rem; }

/* Due soon / due today / overdue */
.due-row.due-row-soon > td { background:#FFF8E6; }
.due-row.due-row-today > td { background:#FFF1EC; }
.due-row.due-row-overdue > td { background:#FDECEC; }
.due-row > td:first-child { box-shadow:inset 3px 0 0 var(--due-edge); }
.due-row-soon { --due-edge:#F5A623; }
.due-row-today { --due-edge:#E8590C; }
.due-row-overdue { --due-edge:#C62828; }
.due-pill { display:inline-flex; align-items:center; gap:4px; margin-left:6px; padding:2px 8px; border-radius:999px; font-size:0.7rem; font-weight:700; white-space:nowrap; vertical-align:middle; cursor:help; }
.due-pill svg, .due-strip svg, .due-banner svg { width:12px; height:12px; flex:none; }
.due-pill-soon { background:#FDEFC8; color:#8A5A00; }
.due-pill-today { background:#FFE0D2; color:#B5410A; }
.due-pill-overdue { background:#FAD4D4; color:#A11A1A; }
.due-cell { white-space:nowrap; }
.due-date { font-weight:600; color:#1D1D1F; }
.due-rel { font-size:0.72rem; color:#6E6E73; }
.due-rel-soon { color:#8A5A00; font-weight:600; }
.due-rel-today { color:#B5410A; font-weight:600; }
.due-rel-overdue { color:#A11A1A; font-weight:600; }
.due-strip { display:flex; align-items:center; flex-wrap:wrap; gap:6px 8px; margin:0 0 12px; padding:9px 12px; border:1px solid #ECEAE5; border-radius:12px; background:#FAF8F4; color:#6E6E73; font-size:0.8rem; }
.due-strip[hidden] { display:none; }
.due-strip svg { width:14px; height:14px; color:#1F332E; }
.due-strip-btn { padding:2px 8px; border:none; border-radius:999px; background:transparent; color:inherit; font:inherit; cursor:pointer; }
.due-strip-btn:hover, .due-strip-btn.is-active { background:#fff; box-shadow:0 0 0 1px #ECEAE5; }
.due-strip-btn:focus-visible { outline:none; box-shadow:0 0 0 3px rgba(31,51,46,.25); }
.due-strip-soon strong { color:#8A5A00; }
.due-strip-today strong { color:#B5410A; }
.due-strip-overdue strong { color:#A11A1A; }
.due-strip strong { color:#1D1D1F; }
.due-banner { display:flex; align-items:center; gap:8px; margin:12px 0; padding:10px 14px; border-radius:12px; font-size:0.86rem; font-weight:600; }
.due-banner svg { width:16px; height:16px; }
.due-banner-soon { background:#FFF8E6; color:#8A5A00; border-left:3px solid #F5A623; }
.due-banner-today { background:#FFF1EC; color:#B5410A; border-left:3px solid #E8590C; }
.due-banner-overdue { background:#FDECEC; color:#A11A1A; border-left:3px solid #C62828; }
.due-edit { display:flex; align-items:center; flex-wrap:wrap; gap:8px; margin:0 0 12px; font-size:0.8rem; }
.due-edit label { font-weight:600; color:#1F332E; }
.due-edit input { width:auto; max-width:170px; }
@media print { .due-banner, .due-edit, .due-strip { display:none !important; } }
.billing-page-info { margin-right:auto; color:#666; }
.billing-page-number { min-width:76px; text-align:center; color:#000; font-weight:700; }
.billing-page-btn { padding:6px 11px; border:1px solid #C8E6C9; border-radius:7px; background:#fff; color:var(--color-primary); font-size:0.76rem; font-weight:700; cursor:pointer; }
.billing-page-btn:hover:not(:disabled) { background:#E8F5E9; }
.billing-page-btn:disabled { color:#9aa4ad; background:#f5f5f5; cursor:not-allowed; }
.svc-btn { padding: 10px 18px; border-radius: 10px; font-size: 0.82rem; font-weight: 700; border: none; cursor: pointer; letter-spacing: 0.01em; transition: all 0.15s ease; }
.svc-btn.sm { padding: 6px 10px; font-size: 0.76rem; }
.svc-btn:hover { filter: brightness(0.95); transform: translateY(-1px); }
.svc-btn-outline { background: #f7f7f5; color: #1f2937; border: 1px solid #dfe3e6; }
.svc-btn-gold { background: var(--color-primary); color: #fff; box-shadow: 0 6px 14px rgba(29,50,45,0.12); }

.svc-card { background: #fff; border: 1px solid #edf0f3; border-radius: 12px; padding: 18px; box-shadow: 0 2px 10px rgba(15,23,42,0.04); }
.svc-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
.svc-table th { text-align: left; padding: 8px 12px; font-size: 0.75rem; font-weight: 700; color: #888; border-bottom: 1px solid #eee; background: #fafafa; }
.svc-table td { padding: 11px 12px; border-bottom: 1px solid #f3f4f6; color: #333; vertical-align: middle; }
.svc-status-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 700; }
.svc-status-badge.active { background: #dcfce7; color: #166534; }
.svc-status-badge.inactive { background: #f3f4f6; color: var(--color-text-muted); }
.svc-status-badge.pending { background: #fef9c3; color: #92400e; }
.svc-filter-search { min-width: 220px; }
.svc-search-input { width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #ddd; background: #f9fafb; font-size: 0.84rem; box-sizing: border-box; }
.svc-select { padding: 4px 8px; border-radius: 6px; border: 1px solid #ddd; }
.no-data { color: #888; text-align: center; padding: 32px 0; }

.builder-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 2100; display: flex; align-items: flex-start; justify-content: center; overflow-y: auto; padding: 30px 16px; }
.builder-panel { background: #f8f9fb; border-radius: 12px; width: 100%; max-width: 950px; }
.builder-header { display: flex; justify-content: space-between; align-items: center; padding: 18px 24px; border-bottom: 1px solid #e5e7eb; background: #fff; border-radius: 12px 12px 0 0; }
.builder-header .close { cursor: pointer; font-size: 1.4rem; color: #888; }
.builder-grid { display: grid; grid-template-columns: 1fr 280px; gap: 18px; padding: 20px 24px; }
.builder-side { background: #fff; border-radius: 10px; padding: 16px; align-self: start; }
.builder-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 16px 24px; border-top: 1px solid #e5e7eb; background: #fff; border-radius: 0 0 12px 12px; }
.soa-package-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.soa-package-list li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 7px 9px;
    border-radius: 8px;
    background: #f7faf8;
    border: 1px solid #e7efe9;
    color: #1f2937;
    font-size: 0.82rem;
}
.soa-package-list li span {
    display: inline-block;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.soa-package-list li strong {
    color: var(--color-primary);
    font-weight: 800;
    white-space: nowrap;
}
.soa-package-empty {
    font-size: 0.82rem;
    color: #607080;
    padding: 10px 0;
}

/* Keep the Generate Payment controls visible and above the site header. */
#soaOverlay.builder-overlay {
    align-items: center;
    overflow: hidden;
    padding: 16px;
}
#soaOverlay .builder-panel {
    height: min(720px, calc(100vh - 32px));
    max-height: calc(100vh - 32px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 20px 52px rgba(0, 0, 0, 0.28);
}
#soaOverlay #soaForm {
    min-height: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}
#soaOverlay .builder-grid {
    min-height: 0;
    flex: 1;
    grid-template-columns: minmax(0, 1fr) 310px;
    gap: 22px;
    overflow-y: auto;
    padding: 20px 24px 16px;
}
#soaOverlay .builder-side {
    padding: 18px;
}
#soaOverlay .builder-footer {
    flex: 0 0 auto;
    padding: 12px 24px;
    box-shadow: 0 -5px 14px rgba(15, 23, 42, 0.06);
    position: relative;
    z-index: 1;
}
@media (max-width: 780px) {
    #soaOverlay.builder-overlay { align-items: flex-start; overflow-y: auto; }
    #soaOverlay .builder-panel { height: auto; min-height: calc(100vh - 32px); }
    #soaOverlay #soaForm { overflow: visible; }
    #soaOverlay .builder-grid { grid-template-columns: 1fr; overflow: visible; }
}
.form-section-title { font-weight: 700; font-size: 0.9rem; color: #000000; margin: 18px 0 8px; padding-bottom: 6px; border-bottom: 2px solid #66BB6A; }

.item-row.billing-row { display: grid; grid-template-columns: 1fr 70px 110px 34px; gap: 6px; margin-bottom: 6px; align-items: center; }
.item-row .form-control { padding: 6px 8px; font-size: 0.8rem; }
.row-del { background: #fef2f2; color: #ef4444; border: none; border-radius: 6px; height: 32px; cursor: pointer; }
@media (max-width: 560px) {
    .billing-pagination { flex-wrap:wrap; gap:7px; padding-right:4px; padding-left:4px; }
    .billing-page-info { flex:1 0 100%; }
}

/* ── Case accounts list ── */
.acct-toolbar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
.acct-toolbar .svc-filter-search { flex: 1 1 220px; }
.acct-filter { width: auto; min-width: 140px; height: 40px; }
.acct-date { display: flex; flex-direction: column; gap: 2px; font-size: 11px; font-weight: 600; color: var(--color-text-muted); }
.acct-date .form-control { height: 40px; }
.acct-no { font-weight: 700; color: var(--color-accent-ink); white-space: nowrap; }
.acct-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.acct-due { color: #A3262B; font-weight: 700; }
.acct-muted { color: #8E8E93; }
.acct-chips { display: flex; flex-wrap: wrap; gap: 4px; }
.acct-chip { padding: 3px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; background: #F2F1EF; color: #3A3A3C; }
.acct-chip-pickup { background: rgba(201,162,39,.15); color: var(--color-accent-ink); }
.acct-chip-chapel { background: rgba(31,51,46,.08); color: var(--color-primary); }
.acct-chip-home   { background: #EEF7F1; color: #1C6B45; }
.acct-status { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.acct-open      { background: rgba(201,162,39,.18); color: var(--color-accent-ink); }
.acct-status-btn { border: none; font-family: inherit; cursor: pointer; }
.acct-status-btn:hover { background: rgba(201,162,39,.32); }
.acct-status-btn:focus-visible { outline: 2px solid var(--color-accent-ink); outline-offset: 2px; }
.acct-partial   { background: rgba(11,111,164,.12); color: #0B5A85; }
.acct-paid      { background: #DDF1E5; color: #1C6B45; }
.acct-cancelled { background: #EFEEEC; color: #545458; }
.acct-row-highlight > td { background: #FFF6D6; }
.acct-row-highlight > td:first-child { box-shadow: inset 4px 0 0 var(--color-accent); }
.acct-review { margin-left: 6px; padding: 2px 6px; border-radius: 6px; font-size: 10px; font-weight: 700; background: #FDF1F1; color: #A3262B; }

/* ── Statement of account (screen) ── */
.soa-section-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.soa-voided-toggle { font-size: 12px; color: var(--color-text-muted); display: inline-flex; gap: 6px; align-items: center; }
.soa-lines .soa-group td { background: #FBFAF8; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--color-text-muted); }
.soa-lines .soa-line.is-voided { display: none; }
.soa-lines.show-voided .soa-line.is-voided { display: table-row; opacity: .6; }
.soa-line-meta { margin-top: 2px; font-size: 11px; color: var(--color-text-muted); }
.soa-src { color: var(--color-primary); font-weight: 600; text-decoration: underline; }
.soa-tag { display: inline-block; margin-left: 4px; padding: 1px 6px; border-radius: 6px; font-size: 10px; font-weight: 700; background: #EFEEEC; color: #545458; }
.soa-tag-waived  { background: #DDF1E5; color: #1C6B45; }
.soa-tag-pending { background: rgba(201,162,39,.18); color: var(--color-accent-ink); }
.soa-muted { color: #8E8E93; }
.soa-void-btn { padding: 4px 8px; border: none; border-radius: 6px; background: transparent; color: #A3262B; font-size: 12px; font-weight: 600; cursor: pointer; }
.soa-void-btn:hover { background: #FDF1F1; }
.soa-totals-block { margin: 14px 0 20px auto; max-width: 340px; font-size: 14px; }
.soa-totals-block > div { display: flex; justify-content: space-between; padding: 4px 0; }
.soa-balance-big { margin-top: 6px; padding: 12px 14px !important; border-radius: 12px; font-size: 16px; }
.soa-balance-big strong { font-size: 22px; }
.soa-balance-big.is-due  { background: #FDF1F1; color: #A3262B; }
.soa-balance-big.is-paid { background: #DDF1E5; color: #1C6B45; }
.soa-review { color: #A3262B; font-weight: 600; }
.soa-adjust { margin: 4px 0 14px; font-size: 13px; }
.soa-adjust summary { cursor: pointer; font-weight: 600; color: #3A3A3C; }

/* ── Payment Ledger modal: screen polish (print layout is unaffected) ── */
#soaViewOverlay .builder-panel { max-width: 760px !important; border-radius: 18px; overflow: hidden; box-shadow: 0 30px 80px rgba(15,23,20,.28); }
#soaViewOverlay .builder-header { padding: 18px 24px; border-bottom: 1px solid #ECEEF0; background: #fff; }
#soaViewOverlay .builder-header h3 { margin: 0; font-size: 1.05rem; font-weight: 700; letter-spacing: -.01em; color: #1F332E; }
#soaViewOverlay .builder-header .close { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; color: #6B7280; font-size: 22px; line-height: 1; cursor: pointer; transition: background .15s; }
#soaViewOverlay .builder-header .close:hover { background: #F2F3F5; color: #1F332E; }
#soaViewOverlay .builder-footer { padding: 14px 24px; border-top: 1px solid #ECEEF0; background: #fff; gap: 10px; }
#soaViewOverlay .builder-panel #soaViewBody { background: #F7F8F9; padding: 22px 24px !important; }

#soaViewOverlay #soaViewBody .soa-screen-only.soa-meta-grid { grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 24px; padding: 20px 22px; border: 1px solid #E8EAED; border-radius: 14px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
#soaViewOverlay #soaViewBody .soa-eyebrow { color: #9AA1A9; font-size: .66rem; letter-spacing: .1em; }
#soaViewOverlay #soaViewBody .soa-person { font-size: 1.15rem; font-weight: 700; line-height: 1.35; color: #1F332E; margin-top: 6px; overflow-wrap: anywhere; }
#soaViewOverlay #soaViewBody .soa-deceased { margin-top: 8px; font-size: .78rem; color: #6B7280; }
#soaViewOverlay #soaViewBody .soa-party-meta { display: grid; gap: 8px; align-content: start; padding-left: 22px; border-left: 1px solid #EEF0F2; font-size: .8rem; line-height: 1.4; color: #374151; }
#soaViewOverlay #soaViewBody .soa-party-meta > div { display: grid; grid-template-columns: 92px 1fr; align-items: center; }
#soaViewOverlay #soaViewBody .soa-party-meta strong { min-width: 0; color: #9AA1A9; font-weight: 600; font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; }
#soaViewOverlay #soaViewBody .soa-party-meta .acct-status { justify-self: start; padding: 3px 10px; font-size: .72rem; }
#soaViewOverlay #soaViewBody .soa-party-meta .acct-muted { grid-column: 2; font-size: .72rem; color: #9AA1A9; }

#soaViewOverlay #soaViewBody .due-banner { margin: 16px 0; padding: 12px 16px; border-left-width: 0; border: 1px solid transparent; border-radius: 12px; font-size: .82rem; font-weight: 500; }
#soaViewOverlay #soaViewBody .due-banner-soon    { border-color: #F6E2B3; }
#soaViewOverlay #soaViewBody .due-banner-today   { border-color: #F8CDB8; }
#soaViewOverlay #soaViewBody .due-banner-overdue { border-color: #F2C0C0; }

#soaViewOverlay #soaViewBody .due-edit { gap: 10px; margin: 0 0 18px; padding: 12px 16px; background: #fff; border: 1px solid #E8EAED; border-radius: 12px; }
#soaViewOverlay #soaViewBody .due-edit label { font-size: .72rem; text-transform: uppercase; letter-spacing: .06em; color: #6B7280; }
#soaViewOverlay #soaViewBody .due-edit input { height: 36px; padding: 0 10px; border: 1px solid #DDE1E5; border-radius: 8px; background: #fff; font-size: .82rem; }
#soaViewOverlay #soaViewBody .due-edit .acct-muted { flex-basis: 100%; font-size: .72rem; color: #9AA1A9; }

#soaViewOverlay #soaViewBody .soa-remittance-box { gap: 0; padding: 0; margin-bottom: 22px; border-radius: 14px; background: linear-gradient(135deg, #1F332E 0%, #2A4740 100%); overflow: hidden; }
#soaViewOverlay #soaViewBody .soa-remittance-title { padding: 14px 20px 0; font-size: .66rem; letter-spacing: .12em; }
#soaViewOverlay #soaViewBody .soa-remittance-line { padding: 10px 20px 16px; font-size: .72rem; color: rgba(255,255,255,.65); }
#soaViewOverlay #soaViewBody .soa-remittance-line + .soa-remittance-line { border-left: 1px solid rgba(255,255,255,.12); }
#soaViewOverlay #soaViewBody .soa-remittance-line strong { font-size: 1.3rem; font-weight: 700; letter-spacing: -.01em; text-transform: capitalize; font-variant-numeric: tabular-nums; }

#soaViewOverlay #soaViewBody .soa-screen-only.soa-section-title,
#soaViewOverlay #soaViewBody .soa-section-head .soa-section-title { margin: 24px 0 10px; font-size: .72rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: #6B7280; }
#soaViewOverlay #soaViewBody .soa-screen-only.soa-table { border-collapse: separate; border-spacing: 0; background: #fff; border: 1px solid #E8EAED; border-radius: 12px; overflow: hidden; font-size: .8rem; }
#soaViewOverlay #soaViewBody .soa-screen-only.soa-table th { background: #FAFBFB; border-bottom: 1px solid #E8EAED; color: #9AA1A9; font-size: .64rem; font-weight: 700; letter-spacing: .08em; padding: 10px 14px; }
#soaViewOverlay #soaViewBody .soa-screen-only.soa-table td { padding: 11px 14px; border-bottom: 1px solid #F1F2F4; color: #374151; font-variant-numeric: tabular-nums; }
#soaViewOverlay #soaViewBody .soa-screen-only.soa-table tbody tr:last-child td { border-bottom: 0; }
#soaViewOverlay #soaViewBody .soa-lines .soa-group td { background: #F7F5EF; color: #8A6D1E; font-size: .66rem; letter-spacing: .08em; padding: 8px 14px; }

#soaViewOverlay #soaViewBody .soa-totals-block { max-width: 320px; margin: 16px 0 8px auto; padding: 14px 16px; background: #fff; border: 1px solid #E8EAED; border-radius: 12px; font-size: .82rem; color: #4B5563; }
#soaViewOverlay #soaViewBody .soa-totals-block strong { color: #1F332E; font-variant-numeric: tabular-nums; }
#soaViewOverlay #soaViewBody .soa-balance-big { margin-top: 10px; border-radius: 10px; }
#soaViewOverlay #soaViewBody .soa-balance-big strong { font-size: 1.25rem; color: inherit; }

#soaViewOverlay #soaViewBody .soa-controls .form-section-title { margin: 24px 0 10px; font-size: .72rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: #6B7280; }
#soaViewOverlay #soaViewBody .soa-controls .form-control { height: 38px; border: 1px solid #DDE1E5; border-radius: 8px; background: #fff; font-size: .82rem; }

@media (max-width: 640px) {
    #soaViewOverlay #soaViewBody .soa-screen-only.soa-meta-grid { grid-template-columns: 1fr; }
    #soaViewOverlay #soaViewBody .soa-party-meta { padding-left: 0; border-left: 0; padding-top: 14px; border-top: 1px solid #EEF0F2; }
    #soaViewOverlay #soaViewBody .soa-remittance-box { grid-template-columns: 1fr; }
    #soaViewOverlay #soaViewBody .soa-remittance-line + .soa-remittance-line { border-left: 0; border-top: 1px solid rgba(255,255,255,.12); }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
