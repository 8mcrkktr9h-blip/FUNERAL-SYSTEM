<?php
session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/classes/User.php';
require_once __DIR__ . '/config/database.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: index.php');
    exit;
}

// Live data from MySQL
$db = Database::getInstance()->getConnection();

// Dashboard stats
$activeReservations = 0;
$totalInventory = 0;
$lowStockCount = 0;
$completedCount = 0;
$pendingApprovalCount = 0;

try {
    $currentMonth = date('Y-m');

    // Active reservations (pending + confirmed)
    $s = $db->query("SELECT COUNT(*) FROM reservations WHERE LOWER(COALESCE(status, '')) IN ('pending','confirmed')");
    $activeReservations = (int)$s->fetchColumn();

    // Inventory totals and low stock
    $s = $db->query("SELECT COUNT(*) FROM inventory_items");
    $totalInventory = (int)$s->fetchColumn();

    $s = $db->query("SELECT COUNT(*) FROM inventory_items WHERE quantity IS NOT NULL AND minimum_stock IS NOT NULL AND quantity <= minimum_stock");
    $lowStockCount = (int)$s->fetchColumn();

    // Completed this month
    $s = $db->prepare("SELECT COUNT(*) FROM reservations WHERE LOWER(COALESCE(status, '')) = 'completed' AND DATE_FORMAT(reservation_date,'%Y-%m') = ?");
    $s->execute([$currentMonth]);
    $completedCount = (int)$s->fetchColumn();

    foreach (['change_approval_requests', 'reservation_change_requests', 'schedule_change_requests'] as $approvalTable) {
        $tableCheck = $db->prepare('
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = ?
        ');
        $tableCheck->execute([$approvalTable]);
        if ((int)$tableCheck->fetchColumn() > 0) {
            $pendingApprovalCount += (int)$db->query("SELECT COUNT(*) FROM `{$approvalTable}` WHERE status = 'pending'")->fetchColumn();
        }
    }

} catch (Throwable $e) {
    error_log('Dashboard summary query failed: ' . $e->getMessage());
}

// Daily "billing due" notices: the first page load of the day (dashboard or billing) sends them once.
require_once __DIR__ . '/includes/billing_due.php';
billingSendDueNotices($db);

include 'includes/header.php';
?>

<?php if (isset($_GET['denied'])): /* set by requirePermission() */ ?>
<div class="denied-banner" role="alert" id="deniedBanner">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/></svg>
    <span>You don't have access to that. Ask an admin.</span>
    <button type="button" aria-label="Dismiss" onclick="document.getElementById('deniedBanner').remove(); history.replaceState(null, '', location.pathname);">×</button>
</div>
<style>
.denied-banner { display: flex; align-items: center; gap: 10px; margin: 0 0 16px; padding: 12px 14px 12px 16px; border-radius: 14px; background: #FFF4E5; border: 1px solid #E8C979; color: #8A5A00; font-size: 15px; font-weight: 500; }
.denied-banner svg { width: 18px; height: 18px; flex: none; }
.denied-banner span { flex: 1; }
.denied-banner button { width: 30px; height: 30px; border: none; border-radius: 8px; background: transparent; color: inherit; font-size: 20px; line-height: 1; cursor: pointer; }
.denied-banner button:hover { background: rgba(138,90,0,.1); }
</style>
<?php endif; ?>

<?php
// Display only: time-of-day greeting and widget links the user is allowed to open.
$dashHour = (int)date('G');
$dashGreeting = $dashHour < 12 ? 'Good morning' : ($dashHour < 18 ? 'Good afternoon' : 'Good evening');
$dashName = trim((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''));
$dashFirstName = $dashName !== '' ? preg_split('/\s+/', $dashName)[0] : '';
$dashLink = static function ($page) {
    return function_exists('currentUserCan') && currentUserCan($page, 'view');
};
$dashWidgets = [
    'reservations' => $dashLink('reservations') ? 'pages/reservations.php' : null,
    'inventory'    => $dashLink('inventory') ? 'pages/inventory.php' : null,
    'approvals'    => ($user->isAdmin() || $user->isHeadManager()) && $dashLink('approvals') ? 'pages/approvals.php' : null,
    'completed'    => $dashLink('reports') ? 'pages/reports.php' : null,
];
// Opening tag for a widget: a link when the user can open the page, otherwise a plain card.
$dashWidgetOpen = static function ($href, $label) {
    return $href
        ? '<a class="dash-widget" href="' . htmlspecialchars($href) . '" aria-label="' . htmlspecialchars($label) . '">'
        : '<div class="dash-widget">';
};
$dashChevron = '<span class="dash-chevron" aria-hidden="true">›</span>';
?>
<div class="dash-page dashboard-container">
    <header class="dash-header">
        <div>
            <div class="dash-greeting"><?php echo htmlspecialchars($dashGreeting . ($dashFirstName !== '' ? ', ' . $dashFirstName : '')); ?></div>
            <h2 class="dash-title">Dashboard</h2>
            <p class="dash-subtitle">Live operational summary</p>
        </div>
        <div class="dashboard-live-status dash-live" id="dashboard-live-status" role="status" aria-live="polite">
            <span class="dashboard-live-dot"></span>
            <span id="dashboard-live-label">Connecting to live data…</span>
        </div>
    </header>

    <!-- Stat widgets -->
    <div class="dash-widgets">
        <?php echo $dashWidgetOpen($dashWidgets['reservations'], 'Active reservations'); ?>
            <div class="dash-widget-top">
                <span class="dash-icon dash-icon-green">
                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"/></svg>
                </span>
                <?php if ($dashWidgets['reservations']) echo $dashChevron; ?>
            </div>
            <div class="dash-number" id="dashboard-active-reservations"><?php echo $activeReservations; ?></div>
            <div class="dash-label">Active reservations</div>
            <div class="dash-sub">Pending or confirmed</div>
        <?php echo $dashWidgets['reservations'] ? '</a>' : '</div>'; ?>

        <?php echo $dashWidgetOpen($dashWidgets['inventory'], 'Inventory items'); ?>
            <div class="dash-widget-top">
                <span class="dash-icon dash-icon-green">
                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M5 3a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2V5a2 2 0 00-2-2H5zM5 11a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2v-2a2 2 0 00-2-2H5zM11 5a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V5zM11 13a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                </span>
                <?php if ($dashWidgets['inventory']) echo $dashChevron; ?>
            </div>
            <div class="dash-number" id="dashboard-total-inventory"><?php echo $totalInventory; ?></div>
            <div class="dash-label">Inventory items</div>
            <div class="dash-sub stat-change <?php echo $lowStockCount > 0 ? 'negative' : 'neutral'; ?>" id="dashboard-low-stock" data-low-stock="<?php echo $lowStockCount; ?>">
                <?php echo $lowStockCount; ?> items low on stock
            </div>
        <?php echo $dashWidgets['inventory'] ? '</a>' : '</div>'; ?>

        <?php echo $dashWidgetOpen($dashWidgets['approvals'], 'Pending approvals'); ?>
            <div class="dash-widget-top">
                <span class="dash-icon dash-icon-gold">
                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"/></svg>
                </span>
                <?php if ($dashWidgets['approvals']) echo $dashChevron; ?>
            </div>
            <div class="dash-number" id="dashboard-pending-approvals"><?php echo $pendingApprovalCount; ?></div>
            <div class="dash-label">Pending approvals <span class="dash-badge" id="dashboard-needs-review" <?php echo $pendingApprovalCount > 0 ? '' : 'hidden'; ?>>Needs review</span></div>
            <div class="dash-sub stat-change <?php echo $pendingApprovalCount > 0 ? 'negative' : 'neutral'; ?>" id="dashboard-pending-approval-sub">
                <?php echo $pendingApprovalCount > 0 ? 'Awaiting review' : 'No requests awaiting review'; ?>
            </div>
        <?php echo $dashWidgets['approvals'] ? '</a>' : '</div>'; ?>

        <?php echo $dashWidgetOpen($dashWidgets['completed'], 'Completed this month'); ?>
            <div class="dash-widget-top">
                <span class="dash-icon dash-icon-green">
                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                </span>
                <?php if ($dashWidgets['completed']) echo $dashChevron; ?>
            </div>
            <div class="dash-number" id="dashboard-completed-count"><?php echo $completedCount; ?></div>
            <div class="dash-label">Completed this month</div>
            <div class="dash-sub">Services delivered</div>
        <?php echo $dashWidgets['completed'] ? '</a>' : '</div>'; ?>
    </div>

    <section class="dash-chapels" aria-labelledby="dashboard-chapel-heading">
        <div class="dash-chapels-head">
            <div>
                <h3 id="dashboard-chapel-heading">Chapel status today</h3>
                <p>Current occupancy and planned stay end dates</p>
            </div>
            <a href="pages/scheduling.php" class="view-all-link dash-link">Open Scheduling <span aria-hidden="true">›</span></a>
        </div>

        <div class="dash-counts" id="dashboard-chapel-counts" aria-live="polite"></div>

        <div class="dash-segmented" role="group" aria-label="Filter rooms by status" id="dashboard-chapel-filter">
            <button type="button" class="is-selected" data-filter="all" aria-pressed="true">All</button>
            <button type="button" data-filter="available" aria-pressed="false"><i class="dash-dot s-available"></i>Available</button>
            <button type="button" data-filter="reserved" aria-pressed="false"><i class="dash-dot s-reserved"></i>Reserved</button>
            <button type="button" data-filter="occupied" aria-pressed="false"><i class="dash-dot s-occupied"></i>Occupied</button>
            <button type="button" data-filter="extended" aria-pressed="false"><i class="dash-dot s-extended"></i>Extended</button>
            <button type="button" data-filter="maintenance" aria-pressed="false"><i class="dash-dot s-maintenance"></i>Maintenance</button>
            <button type="button" data-filter="overdue" aria-pressed="false"><i class="dash-dot s-overdue"></i>Overdue</button>
        </div>

        <div class="dash-rooms" id="dashboard-chapel-grid" aria-live="polite">
            <p class="no-data dash-empty">Loading chapel status…</p>
        </div>
        <p class="dash-empty" id="dashboard-chapel-filter-empty" hidden>No rooms match this filter.</p>
    </section>
</div>

<link rel="stylesheet" href="assets/css/room_calendar.css?v=<?php echo filemtime(__DIR__ . '/assets/css/room_calendar.css'); ?>">
<script src="assets/js/room_calendar.js?v=<?php echo filemtime(__DIR__ . '/assets/js/room_calendar.js'); ?>"></script>
<script>
const basePath = window.BASE_PATH || '';
let dashboardRefreshInProgress = false;
let dashboardLastUpdatedAt = null;
let dashboardChapelFilter = 'all';

function escapeDashboardHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);
}

function setDashboardLiveStatus(state, message) {
    const status = document.getElementById('dashboard-live-status');
    const label = document.getElementById('dashboard-live-label');
    if (!status || !label) return;
    status.classList.remove('is-live', 'is-stale', 'is-loading');
    status.classList.add(state);
    label.textContent = message;
}

function updateSummary(summary) {
    const activeEl = document.getElementById('dashboard-active-reservations');
    const inventoryEl = document.getElementById('dashboard-total-inventory');
    const lowStockEl = document.getElementById('dashboard-low-stock');
    const approvalsEl = document.getElementById('dashboard-pending-approvals');
    const approvalsSubEl = document.getElementById('dashboard-pending-approval-sub');
    const completedCardEl = document.getElementById('dashboard-completed-count');

    if (activeEl) activeEl.textContent = summary.activeReservations ?? 0;
    if (inventoryEl) inventoryEl.textContent = summary.totalInventory ?? 0;
    if (lowStockEl) {
        const lowStockCount = Number(summary.lowStockCount ?? 0);
        lowStockEl.textContent = `${lowStockCount} ${lowStockCount === 1 ? 'item' : 'items'} low on stock`;
        lowStockEl.classList.toggle('negative', lowStockCount > 0);
        lowStockEl.classList.toggle('neutral', lowStockCount === 0);
    }
    if (approvalsEl) approvalsEl.textContent = summary.pendingApprovalCount ?? 0;
    if (approvalsSubEl) {
        const pendingApprovals = Number(summary.pendingApprovalCount ?? 0);
        approvalsSubEl.textContent = pendingApprovals > 0 ? 'Awaiting review' : 'No requests awaiting review';
        approvalsSubEl.classList.toggle('negative', pendingApprovals > 0);
        approvalsSubEl.classList.toggle('neutral', pendingApprovals === 0);
        const needsReview = document.getElementById('dashboard-needs-review');
        if (needsReview) needsReview.hidden = pendingApprovals === 0;
    }
    if (completedCardEl) completedCardEl.textContent = summary.completedCount ?? 0;
}

// "2026-10-25" → "Oct 25" (local date, no timezone shift).
function formatDashboardShortDate(ymd) {
    const parts = String(ymd || '').split('-').map(Number);
    if (parts.length !== 3 || !parts[0]) return '';
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

// Show/hide tiles for the selected segment; no new requests.
function applyDashboardChapelFilter() {
    const tiles = document.querySelectorAll('#dashboard-chapel-grid .dash-room');
    let shown = 0;
    tiles.forEach(tile => {
        const match = dashboardChapelFilter === 'all'
            || tile.dataset.filter === dashboardChapelFilter
            || (dashboardChapelFilter === 'overdue' && tile.dataset.urgent === '1');
        tile.hidden = !match;
        if (match) shown++;
    });
    const empty = document.getElementById('dashboard-chapel-filter-empty');
    if (empty) empty.hidden = tiles.length === 0 || shown > 0;
}

function renderChapelStatus(chapels) {
    const container = document.getElementById('dashboard-chapel-grid');
    const counts = document.getElementById('dashboard-chapel-counts');
    if (!container) return;
    if (!Array.isArray(chapels) || chapels.length === 0) {
        container.innerHTML = '<p class="no-data dash-empty">No chapels are configured.</p>';
        if (counts) counts.innerHTML = '';
        applyDashboardChapelFilter();
        return;
    }

    const allowedStatuses = ['available', 'reserved', 'occupied', 'extended', 'maintenance', 'fully_booked'];
    const tally = { available: 0, reserved: 0, occupied: 0, extended: 0, maintenance: 0, overdue: 0 };
    const calendarIcon = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="4.5" width="14" height="12" rx="2"/><path d="M3 8.5h14M7 3v3M13 3v3"/></svg>';

    container.innerHTML = chapels.map(chapel => {
        const rawStatus = String(chapel.status || 'available').toLowerCase();
        const status = allowedStatuses.includes(rawStatus) ? rawStatus : 'unavailable';
        const statusLabel = status === 'fully_booked'
            ? 'Fully booked'
            : status === 'unavailable'
                ? 'Unavailable'
                : status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ');
        const urgent = chapel.daysRemaining !== null && Number(chapel.daysRemaining) <= 1 && status === 'occupied';
        // Maintenance, fully booked and unavailable share the gray "Maintenance" filter.
        const filterKey = ['maintenance', 'fully_booked', 'unavailable'].includes(status) ? 'maintenance' : status;
        tally[filterKey] = (tally[filterKey] || 0) + 1;
        if (urgent) tally.overdue++;

        const occupant = chapel.occupantName
            ? `<div class="dashboard-chapel-occupant dash-room-occupant">${escapeDashboardHtml(chapel.occupantName)}</div>`
            : `<div class="dashboard-chapel-occupant dash-room-occupant is-empty">${status === 'available' ? 'No current occupant' : 'Occupant not recorded'}</div>`;
        // Checkout time comes from the schedule's end time ("Until Oct 25, 8:00 AM").
        const endTime = chapel.endAt
            ? ', ' + new Date(String(chapel.endAt).replace(' ', 'T')).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
            : '';
        const until = (status === 'occupied' || status === 'extended') && chapel.endDate
            ? `Until ${formatDashboardShortDate(chapel.endDate)}${endTime} · `
            : '';
        const stay = until + (chapel.stayLabel || 'Stay duration not recorded');

        return `<article class="dashboard-chapel-tile dash-room status-${status}${urgent ? ' is-urgent' : ''}" data-filter="${filterKey}" data-urgent="${urgent ? '1' : '0'}"
                data-room-id="${Number(chapel.id)}" tabindex="0" role="button" aria-label="${escapeDashboardHtml(chapel.name || 'Chapel')}: open room details and calendar">
            <div class="dashboard-chapel-tile-head dash-room-head">
                <h4><i class="dash-dot" aria-hidden="true"></i>${escapeDashboardHtml(chapel.name || 'Chapel')}</h4>
                <span class="dashboard-chapel-status dash-pill">${escapeDashboardHtml(urgent ? (Number(chapel.daysRemaining) < 0 ? 'Overdue' : 'Last day') : statusLabel)}</span>
            </div>
            ${occupant}
            <div class="dashboard-chapel-stay dash-room-stay${urgent ? ' is-urgent' : ''}">${calendarIcon}<span>${escapeDashboardHtml(stay)}</span></div>
        </article>`;
    }).join('');

    if (counts) {
        const parts = [
            ['available', 'available'], ['reserved', 'reserved'], ['occupied', 'occupied'],
            ['extended', 'extended'], ['maintenance', 'maintenance'], ['overdue', 'overdue'],
        ].filter(([key]) => key === 'available' || key === 'reserved' || key === 'occupied' || tally[key] > 0);
        counts.innerHTML = parts.map(([key, label]) =>
            `<span class="dash-count-pill s-${key}">${tally[key] || 0} ${label}</span>`).join('');
    }
    applyDashboardChapelFilter();
}

// Room tile → room details + month calendar ("Book these dates" continues in the Deceased Registry, Chapel Only).
function openDashboardRoomCalendar(tile) {
    window.RoomCalendar.open(tile.dataset.roomId);
}
document.getElementById('dashboard-chapel-grid').addEventListener('click', event => {
    const tile = event.target.closest('.dash-room[data-room-id]');
    if (tile) openDashboardRoomCalendar(tile);
});
document.getElementById('dashboard-chapel-grid').addEventListener('keydown', event => {
    const tile = event.target.closest('.dash-room[data-room-id]');
    if (tile && event.target === tile && (event.key === 'Enter' || event.key === ' ')) {
        event.preventDefault();
        openDashboardRoomCalendar(tile);
    }
});

document.getElementById('dashboard-chapel-filter').addEventListener('click', event => {
    const btn = event.target.closest('button[data-filter]');
    if (!btn) return;
    dashboardChapelFilter = btn.dataset.filter;
    btn.parentElement.querySelectorAll('button').forEach(b => {
        const on = b === btn;
        b.classList.toggle('is-selected', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    applyDashboardChapelFilter();
});

async function refreshDashboardMetrics() {
    if (dashboardRefreshInProgress || document.visibilityState === 'hidden') return;
    dashboardRefreshInProgress = true;
    try {
        const response = await fetch(`${basePath}api/dashboard_metrics.php`, { cache: 'no-store' });
        if (!response.ok) {
            throw new Error(`Dashboard refresh failed (${response.status})`);
        }
        const payload = await response.json();
        if (!payload.success) {
            throw new Error(payload.message || 'Dashboard update failed');
        }

        updateSummary(payload.summary || {});
        renderChapelStatus(payload.chapels || []);
        dashboardLastUpdatedAt = payload.updatedAt ? new Date(payload.updatedAt) : new Date();
        setDashboardLiveStatus('is-live', `Live · Updated ${dashboardLastUpdatedAt.toLocaleTimeString([], {hour: 'numeric', minute: '2-digit', second: '2-digit'})}`);
    } catch (error) {
        console.error('Dashboard refresh failed:', error);
        if (dashboardLastUpdatedAt) {
            setDashboardLiveStatus('is-stale', `Connection issue · Last updated ${dashboardLastUpdatedAt.toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'})}`);
        } else {
            setDashboardLiveStatus('is-stale', 'Live data unavailable · Retry scheduled');
        }
    } finally {
        dashboardRefreshInProgress = false;
    }
}

window.refreshDashboardMetrics = refreshDashboardMetrics;
refreshDashboardMetrics();
window.dashboardRefreshTimer = setInterval(refreshDashboardMetrics, 15000);
document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') refreshDashboardMetrics();
});
</script>

<style>
/* Dashboard — Apple widget style in the system's colors. Scoped to .dash-page. */
.main-content:has(.dash-page) { background: #F4F2EE; }
.dash-page {
    --d-green: #1F332E; --d-icon: #66BB6A; --d-gold: var(--primary-gold, #D4A90A);
    --d-text: #1D1D1F; --d-text-2: #6E6E73; --d-muted: #A1A1A6; --d-chevron: #C7C7CC;
    --d-border: rgba(0,0,0,0.05); --d-shadow: 0 1px 2px rgba(0,0,0,0.04);
    --d-ease: 0.2s cubic-bezier(0.25, 0.1, 0.25, 1);
    --d-focus: 0 0 0 3px rgba(31,51,46,0.25);
    /* Status colors (same as before): dot / text */
    --s-available: #22a06b;   --s-available-ink: #167448;
    --s-reserved: #D4A90A;    --s-reserved-ink: #8a6500;
    --s-occupied: #378add;    --s-occupied-ink: #1d4ed8;
    --s-extended: #e07a3c;    --s-extended-ink: #a0501b;
    --s-maintenance: #89919b; --s-maintenance-ink: #4b5563;
    --s-overdue: #E5484D;     --s-overdue-ink: #b42318;
    padding-bottom: 96px; /* keeps the floating chat button clear of the last cards */
    font-family: -apple-system, BlinkMacSystemFont, "SF Pro Display", "SF Pro Text", Inter, system-ui, sans-serif;
    -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale;
    color: var(--d-text);
}

/* Header */
.dash-page .dash-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 0 0 24px; }
.dash-page .dash-greeting { font-size: 13px; color: var(--d-text-2); }
.dash-page .dash-title { margin: 2px 0 4px; font-size: 34px; font-weight: 700; letter-spacing: -0.02em; line-height: 1.1; color: var(--d-text); }
.dash-page .dash-subtitle { margin: 0; font-size: 15px; color: var(--d-text-2); }
.dash-page .dash-live {
    display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; border-radius: 999px;
    background: rgba(255,255,255,0.7); -webkit-backdrop-filter: blur(20px); backdrop-filter: blur(20px);
    border: 1px solid rgba(0,0,0,0.06); color: var(--d-text-2); font-size: 13px; white-space: nowrap;
}
.dash-page .dashboard-live-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--d-muted); }
.dash-page .dash-live.is-live .dashboard-live-dot { background: #22c55e; animation: dash-pulse 2s ease-in-out infinite; }
.dash-page .dash-live.is-stale { color: var(--s-overdue-ink); }
.dash-page .dash-live.is-stale .dashboard-live-dot { background: var(--s-overdue); }
@keyframes dash-pulse { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }

/* Stat widgets */
.dash-page .dash-widgets { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin-bottom: 16px; }
.dash-page .dash-widget {
    display: flex; flex-direction: column; min-height: 140px; box-sizing: border-box; padding: 20px;
    border: 1px solid var(--d-border); border-radius: 20px; background: #fff; box-shadow: var(--d-shadow);
    color: var(--d-text); text-decoration: none;
    transition: transform var(--d-ease), box-shadow var(--d-ease);
}
.dash-page a.dash-widget:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.06); }
.dash-page a.dash-widget:active { transform: scale(0.98); }
.dash-page a.dash-widget:focus-visible { outline: none; box-shadow: var(--d-focus); }
.dash-page .dash-widget-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.dash-page .dash-icon { width: 36px; height: 36px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; }
.dash-page .dash-icon-green { background: rgba(102,187,106,0.12); color: var(--d-icon); }
.dash-page .dash-icon-gold { background: rgba(212,169,10,0.12); color: var(--d-gold); }
.dash-page .dash-chevron { font-size: 22px; line-height: 1; color: var(--d-chevron); }
.dash-page .dash-number { font-size: 40px; font-weight: 700; letter-spacing: -0.02em; line-height: 1.05; font-variant-numeric: tabular-nums; }
.dash-page .dash-label { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 6px; font-size: 15px; font-weight: 600; }
.dash-page .dash-sub { margin-top: 2px; font-size: 13px; color: var(--d-text-2); }
.dash-page .dash-sub.negative { color: var(--s-overdue-ink); }
.dash-page .dash-badge { padding: 2px 8px; border-radius: 999px; background: rgba(212,169,10,0.16); color: var(--s-reserved-ink); font-size: 11px; font-weight: 600; }
.dash-page .dash-badge[hidden] { display: none; }

/* Chapel status card */
.dash-page .dash-chapels { padding: 24px; border: 1px solid var(--d-border); border-radius: 20px; background: #fff; box-shadow: var(--d-shadow); }
.dash-page .dash-chapels-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
.dash-page .dash-chapels-head h3 { margin: 0; font-size: 20px; font-weight: 600; color: var(--d-text); }
.dash-page .dash-chapels-head p { margin: 4px 0 0; font-size: 14px; color: var(--d-text-2); }
.dash-page .dash-link { flex: none; color: var(--d-gold); font-size: 15px; font-weight: 600; border-radius: 6px; }
.dash-page .dash-link:focus-visible { outline: none; box-shadow: var(--d-focus); }
.dash-page .dash-counts { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0; }
.dash-page .dash-count-pill { padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }

/* Segmented filter */
.dash-page .dash-segmented { display: flex; flex-wrap: wrap; gap: 2px; width: fit-content; max-width: 100%; margin-bottom: 16px; padding: 2px; border-radius: 10px; background: rgba(118,118,128,0.12); }
.dash-page .dash-segmented button {
    display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 12px; border: none; border-radius: 8px;
    background: transparent; color: var(--d-text); font: inherit; font-size: 13px; cursor: pointer;
    transition: background var(--d-ease), box-shadow var(--d-ease);
}
.dash-page .dash-segmented button.is-selected { background: #fff; font-weight: 600; box-shadow: 0 1px 3px rgba(0,0,0,0.1), 0 1px 1px rgba(0,0,0,0.04); }
.dash-page .dash-segmented button:focus-visible { outline: none; box-shadow: var(--d-focus); }

/* Status dot + pill colors */
.dash-page .dash-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; flex: none; }
.dash-page .s-available { --s: var(--s-available); --s-ink: var(--s-available-ink); }
.dash-page .s-reserved { --s: var(--s-reserved); --s-ink: var(--s-reserved-ink); }
.dash-page .s-occupied { --s: var(--s-occupied); --s-ink: var(--s-occupied-ink); }
.dash-page .s-extended { --s: var(--s-extended); --s-ink: var(--s-extended-ink); }
.dash-page .s-maintenance { --s: var(--s-maintenance); --s-ink: var(--s-maintenance-ink); }
.dash-page .s-overdue { --s: var(--s-overdue); --s-ink: var(--s-overdue-ink); }
.dash-page .dash-dot.s-available, .dash-page .dash-dot.s-reserved, .dash-page .dash-dot.s-occupied,
.dash-page .dash-dot.s-extended, .dash-page .dash-dot.s-maintenance, .dash-page .dash-dot.s-overdue { background: var(--s); }
.dash-page .dash-count-pill { background: color-mix(in srgb, var(--s) 12%, transparent); color: var(--s-ink); }

/* Room tiles */
.dash-page .dash-rooms { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
.dash-page .dash-room {
    --s: var(--s-available); --s-ink: var(--s-available-ink);
    min-width: 0; min-height: 120px; box-sizing: border-box; padding: 16px;
    border: 1px solid rgba(0,0,0,0.06); border-radius: 14px;
    background: color-mix(in srgb, var(--s) 6%, #fff);
    transition: transform var(--d-ease), box-shadow var(--d-ease);
}
.dash-page .dash-room[hidden] { display: none; }
.dash-page .dash-room[data-room-id] { cursor: pointer; }
.dash-page .dash-room[data-room-id]:focus-visible { outline: none; box-shadow: var(--d-focus); }
.dash-page .dash-room:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.06); }
.dash-page .dash-room.status-reserved { --s: var(--s-reserved); --s-ink: var(--s-reserved-ink); }
.dash-page .dash-room.status-occupied { --s: var(--s-occupied); --s-ink: var(--s-occupied-ink); }
.dash-page .dash-room.status-extended { --s: var(--s-extended); --s-ink: var(--s-extended-ink); }
.dash-page .dash-room.status-maintenance,
.dash-page .dash-room.status-fully_booked,
.dash-page .dash-room.status-unavailable { --s: var(--s-maintenance); --s-ink: var(--s-maintenance-ink); }
.dash-page .dash-room.is-urgent { --s: var(--s-overdue); --s-ink: var(--s-overdue-ink); border-color: var(--s-overdue); }
.dash-page .dash-room-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.dash-page .dash-room-head h4 { display: flex; align-items: center; gap: 8px; min-width: 0; margin: 0; font-size: 16px; font-weight: 600; color: var(--d-text); overflow-wrap: anywhere; }
.dash-page .dash-room .dash-dot { width: 10px; height: 10px; background: var(--s); }
.dash-page .dash-room.is-urgent .dash-dot { animation: dash-pulse 2s ease-in-out infinite; }
.dash-page .dash-pill { flex: none; padding: 3px 9px; border-radius: 999px; background: color-mix(in srgb, var(--s) 14%, transparent); color: var(--s-ink); font-size: 12px; font-weight: 600; }
.dash-page .dash-room-occupant { margin-top: 12px; font-size: 14px; color: var(--d-text); overflow-wrap: anywhere; }
.dash-page .dash-room-occupant.is-empty { color: var(--d-muted); }
.dash-page .dash-room-stay { display: flex; align-items: center; gap: 6px; margin-top: 6px; font-size: 13px; color: var(--d-text-2); }
.dash-page .dash-room-stay svg { width: 14px; height: 14px; flex: none; }
.dash-page .dash-room-stay.is-urgent { color: var(--s-overdue-ink); font-weight: 600; }
.dash-page .dash-empty { grid-column: 1 / -1; margin: 24px 0; text-align: center; font-size: 14px; color: var(--d-muted); }
.dash-page .dash-empty[hidden] { display: none; }

/* Responsive */
@media (max-width: 1199px) { .dash-page .dash-rooms { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 899px) { .dash-page .dash-widgets { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 799px) { .dash-page .dash-rooms { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 600px) {
    .dash-page .dash-header { flex-direction: column; align-items: flex-start; }
    .dash-page .dash-live { white-space: normal; }
    .dash-page .dash-chapels { padding: 16px; }
    .dash-page .dash-chapels-head { flex-direction: column; gap: 8px; }
}
@media (max-width: 479px) {
    .dash-page .dash-widgets, .dash-page .dash-rooms { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) {
    .dash-page *, .dash-page *::before, .dash-page *::after { transition: none !important; animation: none !important; }
}
</style>

<?php include 'includes/footer.php'; ?>
