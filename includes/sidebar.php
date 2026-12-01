<?php
require_once __DIR__ . '/rbac.php';
$mgmtPages = ['services','service_packages','pickup_contract_settings','assistant_settings','rbac','approvals','staff','activity'];
$mgmtOpen  = in_array($currentPage, $mgmtPages);

// Per-user page access (User Permissions); each page's own role check still applies on top.
$sidebarStaffId = (int)($_SESSION['user_id'] ?? 0);
$rbacCan = static function ($page) use ($sidebarStaffId) {
    try {
        return userCan($sidebarStaffId, $page);
    } catch (Throwable $e) {
        return true;
    }
};

$isMgmtAdmin = isset($user) && is_object($user) && method_exists($user, 'isAdmin') && ($user->isAdmin() || $user->isHeadManager());
$isMgmtReviewer = $isMgmtAdmin && $rbacCan('approvals');
$isPeopleAdmin = isset($user) && is_object($user) && method_exists($user, 'canManagePeople') && $user->canManagePeople();
// Fleet Schedule: Admin, Head Manager, Administrative Staff and drivers (drivers see My Schedule).
$canSeeFleet = isset($user) && is_object($user) && method_exists($user, 'hasRole')
    && ($isMgmtAdmin || $user->isAdministrativeStaff() || $user->hasRole('staff') || $user->hasRole('driver'))
    && $rbacCan('fleet_schedule');
$isFleetDriverOnly = $canSeeFleet && $user->hasRole('driver');
$mgmtLinks = [];
foreach (['services', 'service_packages', 'pickup_contract_settings', 'activity'] as $mgmtPage) {
    $mgmtLinks[$mgmtPage] = $isMgmtAdmin && $rbacCan($mgmtPage);
}
$canSeeManagement = $isPeopleAdmin || $isMgmtReviewer || in_array(true, $mgmtLinks, true);
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-brand">
            <div class="sidebar-logo">
                <img src="<?php echo $basePath; ?>assets/images/funero.png" alt="<?php echo defined('APP_SHORT_NAME') ? APP_SHORT_NAME : 'Funeral Home Service'; ?>" onerror="this.style.display='none'">
            </div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <a href="<?php echo $basePath; ?>dashboard.php" class="nav-item <?php echo $currentPage === 'dashboard' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V20h5v-6h4v6h5V9.5"/>
            </svg>
            <span>Dashboard</span>
        </a>

        <?php if ($rbacCan('reservations')): ?>
        <a href="<?php echo $basePath; ?>pages/reservations.php" class="nav-item <?php echo $currentPage === 'reservations' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M2 6h12v10H2z"/><path d="M14 9h4l3.5 3.5V16H14"/><circle cx="6" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>
            </svg>
            <span>Pick-up Registration</span>
        </a>
        <?php endif; ?>

        <?php if ($rbacCan('deceased_registry')): ?>
        <a href="<?php echo $basePath; ?>pages/deceased_registry.php" class="nav-item <?php echo $currentPage === 'deceased_registry' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>
            </svg>
            <span>Deceased Registry</span>
        </a>
        <?php endif; ?>

        <?php if ($rbacCan('scheduling')): ?>
        <a href="<?php echo $basePath; ?>pages/scheduling.php" class="nav-item <?php echo $currentPage === 'scheduling' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>
            </svg>
            <span>Scheduling</span>
        </a>
        <?php endif; ?>

        <?php if ($rbacCan('billing')): ?>
        <a href="<?php echo $basePath; ?>pages/billing.php" class="nav-item <?php echo $currentPage === 'billing' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>
            </svg>
            <span>Billing &amp; Payments</span>
        </a>
        <?php endif; ?>

        <?php if ($rbacCan('inventory')): ?>
        <a href="<?php echo $basePath; ?>pages/inventory.php" class="nav-item <?php echo $currentPage === 'inventory' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
            </svg>
            <span>Inventory</span>
        </a>
        <?php endif; ?>

        <?php if ($rbacCan('equipment_movements')): ?>
        <a href="<?php echo $basePath; ?>pages/equipment_movements.php" class="nav-item <?php echo $currentPage === 'equipment_movements' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M4 8h15M15 4l4 4-4 4"/><path d="M20 16H5M9 12l-4 4 4 4"/>
            </svg>
            <span>Equipment Movements</span>
        </a>
        <?php endif; ?>

        <?php if ($canSeeFleet): ?>
        <a href="<?php echo $basePath; ?>pages/fleet_schedule.php" class="nav-item <?php echo $currentPage === 'fleet_schedule' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/><path d="M6 4h5"/>
            </svg>
            <span><?php echo $isFleetDriverOnly ? 'My Schedule' : 'Fleet Schedule'; ?></span>
        </a>
        <?php endif; ?>

        <?php if ($rbacCan('reports')): ?>
        <a href="<?php echo $basePath; ?>pages/reports.php" class="nav-item <?php echo $currentPage === 'reports' ? 'active' : ''; ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 21h18"/><path d="M6 17v-6M11 17V6M16 17v-9M21 17v-3"/>
            </svg>
            <span>Analytics</span>
        </a>
        <?php endif; ?>

        <?php if ($canSeeManagement): ?>
        <!-- Management tools; staff account controls remain Admin-only. -->
        <div class="nav-group">
            <button type="button" class="nav-dropdown-toggle <?php echo $mgmtOpen ? 'open' : ''; ?>" onclick="toggleMgmt()" id="mgmtToggle" aria-expanded="<?php echo $mgmtOpen ? 'true' : 'false'; ?>" aria-controls="mgmtMenu">
                <span class="nav-dropdown-label">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14a6 6 0 013.5 6"/>
                    </svg>
                    <span>Management</span>
                </span>
                <svg class="nav-icon nav-chevron" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M6 9l6 6 6-6"/>
                </svg>
            </button>

            <div class="nav-dropdown-menu <?php echo $mgmtOpen ? 'open' : ''; ?>" id="mgmtMenu">
                <?php if ($mgmtLinks['services']): ?>
                <a href="<?php echo $basePath; ?>pages/services.php" class="nav-item nav-subitem <?php echo $currentPage === 'services' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9L7 7M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>
                    </svg>
                    <span>Services</span>
                </a>
                <?php endif; ?>
                <?php if ($mgmtLinks['service_packages']): ?>
                <a href="<?php echo $basePath; ?>pages/service_packages.php" class="nav-item nav-subitem <?php echo $currentPage === 'service_packages' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>
                    </svg>
                    <span>Service Packages</span>
                </a>
                <?php endif; ?>                <?php if ($mgmtLinks['pickup_contract_settings']): ?>
                <a href="<?php echo $basePath; ?>pages/pickup_contract_settings.php" class="nav-item nav-subitem <?php echo $currentPage === 'pickup_contract_settings' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5"/><path d="M8 17c1.5-2 2.5-2 3.5 0s2 2 3.5 0"/>
                    </svg>
                    <span>Pick-up Contract</span>
                </a>
                <?php endif; ?>
                <?php if ($isPeopleAdmin): ?><a href="<?php echo $basePath; ?>pages/assistant_settings.php" class="nav-item nav-subitem <?php echo $currentPage === 'assistant_settings' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/>
                    </svg>
                    <span>AI Assistant</span>
                </a><?php endif; ?>
                <?php if ($isMgmtReviewer): ?><a href="<?php echo $basePath; ?>pages/approvals.php" class="nav-item nav-subitem <?php echo $currentPage === 'approvals' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>
                    </svg>
                    <span>Change Approvals</span>
                </a>
                <?php endif; ?>
                <?php if ($isPeopleAdmin): ?><a href="<?php echo $basePath; ?>pages/staff.php" class="nav-item nav-subitem <?php echo $currentPage === 'staff' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>
                    </svg>
                    <span>Staff</span>
                </a><?php endif; ?>
                <?php if ($isPeopleAdmin): ?><a href="<?php echo $basePath; ?>pages/rbac.php" class="nav-item nav-subitem <?php echo $currentPage === 'rbac' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/><path d="M12 14.5v2.5"/>
                    </svg>
                    <span>User Permissions</span>
                </a><?php endif; ?>
                <?php if ($mgmtLinks['activity']): ?>
                <a href="<?php echo $basePath; ?>pages/activity.php" class="nav-item nav-subitem <?php echo $currentPage === 'activity' ? 'active' : ''; ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>
                    </svg>
                    <span>Activity Feed</span>
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </nav>
</aside>

<script>
function toggleMgmt() {
    const toggle = document.getElementById('mgmtToggle');
    const menu   = document.getElementById('mgmtMenu');
    toggle.classList.toggle('open');
    menu.classList.toggle('open');
    toggle.setAttribute('aria-expanded', toggle.classList.contains('open') ? 'true' : 'false');
}
</script>
