<?php
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
// Pages normally run this right after session_start(); repeated here as a safety net.
require_once __DIR__ . '/rbac_guard.php';

// Don't let the browser keep signed-in pages: after logout, Back must ask the server again.
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}
$currentPage = basename($_SERVER['PHP_SELF'], '.php');

// Determine base path based on current directory
$scriptPath = dirname($_SERVER['PHP_SELF']);
$basePath = '';
if (strpos($scriptPath, '/pages') !== false || strpos($scriptPath, '\\pages') !== false) {
    $basePath = '../';
}

// Site-wide CSRF token (used by header widgets like the notification bell;
// pages that already output their own csrf-token meta tag simply override this one).
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Header avatar: photo or colored initials. Cached in the session; pages/profile.php updates it.
if (!array_key_exists('avatar_path', $_SESSION) || !array_key_exists('avatar_color', $_SESSION)) {
    $_SESSION['avatar_path'] = '';
    $_SESSION['avatar_color'] = '#1F332E';
    try {
        $avatarPdo = Database::getInstance()->getConnection();
        if ($avatarPdo->query("SHOW COLUMNS FROM staff LIKE 'avatar_color'")->fetchColumn()) {
            $avatarStmt = $avatarPdo->prepare("SELECT avatar_path, avatar_color FROM staff WHERE id = ?");
            $avatarStmt->execute([(int)$_SESSION['user_id']]);
            $avatarRow = $avatarStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $_SESSION['avatar_path'] = basename((string)($avatarRow['avatar_path'] ?? ''));
            if (preg_match('/^#[0-9A-Fa-f]{6}$/', (string)($avatarRow['avatar_color'] ?? ''))) $_SESSION['avatar_color'] = $avatarRow['avatar_color'];
        }
    } catch (Throwable $e) {
        error_log('Header avatar lookup failed: ' . $e->getMessage());
    }
}
$headerAvatarFile = basename((string)$_SESSION['avatar_path']);
if ($headerAvatarFile !== '' && !is_file(__DIR__ . '/../uploads/avatars/' . $headerAvatarFile)) $headerAvatarFile = '';
$headerAvatarColor = preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$_SESSION['avatar_color']) ? $_SESSION['avatar_color'] : '#1F332E';

// Notifications permission (User Permissions → General). Read fresh on every page load.
if (!function_exists('currentUserCan')) require_once __DIR__ . '/rbac.php';
$canSeeUserNotifs     = currentUserCan('notifications_user', 'view');
$canSeeSystemNotifs   = currentUserCan('notifications_system', 'view');
$canSeeNotifications  = $canSeeUserNotifs || $canSeeSystemNotifs;
$canEditNotifications = ($canSeeUserNotifs && currentUserCan('notifications_user', 'edit'))
                     || ($canSeeSystemNotifs && currentUserCan('notifications_system', 'edit'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token']; ?>">
    <title><?php echo APP_NAME; ?></title>
    <link rel="icon" type="image/png" href="<?php echo $basePath; ?>assets/images/funero.png">
    <?php $cssPath = __DIR__ . '/../assets/css/style.css'; ?>
    <link rel="stylesheet" href="<?php echo $basePath; ?>assets/css/style.css?v=<?php echo file_exists($cssPath) ? filemtime($cssPath) : time(); ?>">
    <?php $themePath = __DIR__ . '/../assets/css/theme.css'; ?>
    <!-- Design tokens + shared components; must load after style.css -->
    <link rel="stylesheet" href="<?php echo $basePath; ?>assets/css/theme.css?v=<?php echo file_exists($themePath) ? filemtime($themePath) : time(); ?>">
    <style>
        /* Inline override for scheduling stat cards to avoid caching issues */
        .page-content .stats-grid.compact .stat-card {
            background: #ffffff !important;
            border-radius: 10px !important;
            padding: 12px 14px !important;
            box-shadow: 0 1px 2px rgba(44,62,80,0.04) !important;
            min-height: 64px !important;
            border: 1px solid #eef6f9 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: flex-start !important;
            gap: 12px !important;
        }
        .page-content .stats-grid.compact .stat-content { padding-right: 8px !important }
        .page-content .stats-grid.compact .stat-value { font-size: 1.1rem !important; font-weight:800 !important; color: #111827 !important }
        .page-content .stats-grid.compact .stat-label { font-size:0.82rem !important; color: #495b66 !important; margin-top:2px !important }
        .page-content .stats-grid.compact .stat-change-small { font-size:0.75rem !important; margin-top:4px !important }
        .page-content .stats-grid.compact .stat-icon-circle { width:40px !important; height:40px !important; top:10px !important; right:10px !important; background:#f3f6f7 !important }
        .page-content .stats-grid.compact .stat-icon-circle svg { width:18px !important; height:18px !important }
        .page-content .stats-grid.compact .stat-icon-circle { border-radius:8px !important }
        .page-content .stats-grid.compact .stat-icon-circle { color: #66BB6A !important }

        /* Logout confirmation: the shared .modal look, just narrower */
        #logoutConfirmModal .logout-confirm-content { width: min(92vw, 440px); max-width: 440px; }
        #logoutConfirmModal .logout-confirm-body { display: flex; align-items: flex-start; gap: 14px; }
        #logoutConfirmModal .logout-confirm-body p { margin: 0; line-height: 1.5; }
        #logoutConfirmModal .logout-confirm-icon { flex: none; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #FDECEA; color: #B3261E; }
        #logoutConfirmModal .logout-confirm-icon svg { width: 20px; height: 20px; }
        #logoutConfirmModal .modal-footer .btn { text-decoration: none; }

        /* Header avatar photo */
        .user-avatar.user-avatar-photo { padding: 0; overflow: hidden; background: #1F332E; }
        .user-avatar.user-avatar-photo img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; display: block; }

        /* Buttons the user's permissions don't allow (kept in the DOM where page JS toggles them). */
        .perm-hidden { display: none !important; }

        /* ── Notification bell ── */
        .notif-bell-wrap { position: relative; display: flex; align-items: center; margin-right: 6px; }
        .notif-bell-btn {
            position: relative; background: rgba(255,255,255,0.08); border: none; cursor: pointer;
            width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center;
            color: #ffffff; transition: background 0.15s;
        }
        .notif-bell-btn:hover { background: rgba(255,255,255,0.18); }
        .notif-bell-btn.has-unread { background: rgba(255,255,255,0.18); }
        .notif-bell-btn.has-new-notification { animation: notif-bell-pulse 0.9s ease-in-out 2; }
        @keyframes notif-bell-pulse {
            0%, 100% { transform: scale(1); }
            45% { transform: scale(1.13); background: rgba(255,255,255,0.28); }
        }
    </style>
    <script>
        // This user's effective permissions (page → action → bool), for hiding buttons in JS-built tables.
        window.USER_PERMS = <?php echo json_encode(rbacCurrentUserMatrix(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.userCan = function (page, action) {
            const p = window.USER_PERMS[page];
            return !p || !!p[action || 'view'];
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
</head>
<body>
    <div class="dashboard-layout" id="fis">
        <!-- Top Header - Full Width -->
        <header class="top-header">
            <div class="header-left">
                <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Toggle menu">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
                <div class="header-brand">
                    <h1 class="header-brand-name">San Guillermo Funeral Services - St. Peter Chapel</h1>
                    <span class="header-brand-sub">Web-Based Funeral Home Management System with Descriptive Service Demand Analysis for San Guillermo Funeral Parlor</span>
                </div>
            </div>
            <div class="header-right">
                <?php if ($canSeeNotifications): /* no bell, badge or dropdown at all → main.js skips loading */ ?>
                <div class="notif-bell-wrap">
                    <button class="notif-bell-btn" id="notifBellButton" type="button" onclick="toggleNotifDropdown()" title="Notifications" aria-label="Notifications" aria-expanded="false" aria-controls="notifDropdown">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M18 8a6 6 0 10-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 01-3.46 0"/>
                        </svg>
                        <span class="notif-badge" id="notifBadge" style="display:none;" aria-hidden="true">0</span>
                    </button>
                    <div class="notif-dropdown" id="notifDropdown" role="dialog" aria-labelledby="notifHeading">
                        <div class="notif-dropdown-header">
                            <h2 class="notif-heading" id="notifHeading">Notifications</h2>
                            <button type="button" class="notif-icon-btn" onclick="refreshNotifications(this)" aria-label="Refresh notifications" title="Refresh">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 11a8 8 0 00-14.3-4.9L4 8"/><path d="M4 3v5h5"/><path d="M4 13a8 8 0 0014.3 4.9L20 16"/><path d="M20 21v-5h-5"/>
                                </svg>
                            </button>
                        </div>
                        <div class="notif-tabs" role="tablist" aria-label="Filter notifications">
                            <button type="button" class="notif-tab" role="tab" data-notif-tab="all" aria-selected="true" aria-controls="notifList">All <span class="notif-tab-count" id="notifCountAll">0</span></button>
                            <?php if ($canSeeUserNotifs): ?>
                            <button type="button" class="notif-tab" role="tab" data-notif-tab="user" aria-selected="false" aria-controls="notifList" tabindex="-1">User <span class="notif-tab-count" id="notifCountUser">0</span></button>
                            <?php endif; ?>
                            <?php if ($canSeeSystemNotifs): ?>
                            <button type="button" class="notif-tab" role="tab" data-notif-tab="system" aria-selected="false" aria-controls="notifList" tabindex="-1">System <span class="notif-tab-count" id="notifCountSystem">0</span></button>
                            <?php endif; ?>
                        </div>
                        <div class="notif-dropdown-list" id="notifList" role="tabpanel">
                            <div class="notif-empty">You're all caught up</div>
                        </div>
                        <div class="notif-dropdown-footer">
                            <?php if ($canEditNotifications): ?>
                            <button type="button" class="notif-text-btn" onclick="markAllNotificationsRead()">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12.5l4.5 4.5L15 8.5"/><path d="M9.5 15.5l1.5 1.5L22 6"/></svg>
                                Mark all as read
                            </button>
                            <?php else: ?><span></span><?php /* keeps "View all" on the right */ ?>
                            <?php endif; ?>
                            <button type="button" class="notif-primary-btn" id="notifViewAllBtn" onclick="toggleAllNotifications()">View all</button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <div class="user-info">
                    <?php if ($headerAvatarFile !== ''): ?>
                    <div class="user-avatar user-avatar-photo">
                        <img src="<?php echo $basePath; ?>uploads/avatars/<?php echo rawurlencode($headerAvatarFile); ?>" alt="">
                    </div>
                    <?php else: ?>
                    <div class="user-avatar" style="background: <?php echo htmlspecialchars($headerAvatarColor); ?>; color: #fff;">
                        <?php echo htmlspecialchars(strtoupper(substr((string)$_SESSION['username'], 0, 1))); ?>
                    </div>
                    <?php endif; ?>
                    <div class="user-details">
                        <span class="user-name" title="<?php echo htmlspecialchars(ucfirst($_SESSION['role'])); ?>"><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                    </div>
                    <div class="user-menu">
                        <button class="user-menu-toggle" onclick="toggleUserMenu()">▼</button>
                        <div class="user-menu-dropdown" id="userMenuDropdown">
                            <a href="<?php echo $basePath; ?>pages/profile.php">Profile</a>
                            <a href="<?php echo $basePath; ?>pages/profile.php?tab=preferences">Settings</a>
                            <a href="<?php echo $basePath; ?>api/logout.php" onclick="openLogoutModal(event)">Logout</a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- Logout confirmation (shared .modal styles; Esc and outside click close it via main.js) -->
        <div id="logoutConfirmModal" class="modal" role="dialog" aria-modal="true"
             aria-labelledby="logoutConfirmTitle" aria-describedby="logoutConfirmText">
            <div class="modal-content logout-confirm-content">
                <div class="modal-header">
                    <h3 class="modal-title" id="logoutConfirmTitle">Log out?</h3>
                    <button type="button" class="modal-close" onclick="closeModal('logoutConfirmModal')" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body logout-confirm-body">
                    <span class="logout-confirm-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                    </span>
                    <p id="logoutConfirmText">Are you sure you want to log out, <strong><?php echo htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''); ?></strong>? Any unsaved changes on this page will be lost.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" id="logoutCancelBtn" onclick="closeModal('logoutConfirmModal')">Cancel</button>
                    <a href="<?php echo $basePath; ?>api/logout.php" class="btn btn-danger">Log out</a>
                </div>
            </div>
        </div>
        <script>
            // Logout link → confirmation modal. Without JS (or main.js) the link just logs out.
            function openLogoutModal(event) {
                if (typeof window.openModal !== 'function') return;
                event.preventDefault();
                const menu = document.getElementById('userMenuDropdown');
                if (menu) menu.classList.remove('show');
                window.openModal('logoutConfirmModal');
                // Focus Cancel so an accidental Enter doesn't log out.
                setTimeout(() => { const c = document.getElementById('logoutCancelBtn'); if (c) c.focus(); }, 30);
            }
        </script>
        
        <!-- Content Wrapper - Sidebar + Main -->
        <div class="content-wrapper">
            <?php include 'sidebar.php'; ?>
            
            <div class="main-content">
                <main class="page-content">
