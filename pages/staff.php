<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$isAdmin     = $user->isAdmin();
$csrfToken   = $user->generateCSRFToken();

// Staff management is Admin-only — employees get bounced to the dashboard
if (!$isAdmin) {
    header('Location: ../dashboard.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    $token = $_POST['csrf_token'] ?? '';
    if (!$user->validateCSRFToken($token)) {
        $error = 'Invalid CSRF token.';
    } else {
        $action = $_POST['action'] ?? '';
        $allUsers = $user->getAllUsers();

        if ($action === 'create') {
            $fullName = trim($_POST['full_name'] ?? '');
            $role     = $_POST['role'] ?? 'employee';
            $isAssignmentOnly = in_array($role, ['driver', 'helper', 'embalmer'], true);
            $username = trim($_POST['username'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $canManageReservations = isset($_POST['can_manage_reservations']) ? 1 : 0;
            $notifyReservations    = isset($_POST['notify_reservations']) ? 1 : 0;
            $dup = false;
            foreach ($allUsers as $u) {
                if ((!$isAssignmentOnly && $username !== '' && $u['username'] === $username)
                    || (!$isAssignmentOnly && $email !== '' && $u['email'] === $email)) { $dup = true; break; }
            }
            if (!$fullName) $error = 'Staff name is required.';
            elseif (!$isAssignmentOnly && (!$username || !$email || !$password)) $error = 'Username, email, and password are required for system accounts.';
            elseif (!$isAssignmentOnly && !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Invalid email.';
            elseif ($dup) $error = 'Username or email already exists.';
            elseif ($user->createUser($username, $email, $password, $role, $fullName, $canManageReservations, $notifyReservations)) {
                $success = 'Staff member added.';
            } else $error = 'Failed to add staff member.';

        } elseif ($action === 'update') {
            $id       = (int)($_POST['id'] ?? 0);
            $fullName = trim($_POST['full_name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $email    = trim($_POST['email']    ?? '');
            $password = trim($_POST['password'] ?? '');
            $role     = $_POST['role'] ?? '';
            // Never fall back to a different role: an empty/unknown value leaves the role unchanged.
            if (!in_array($role, ['admin', 'head_manager', 'administrative_staff', 'staff', 'driver', 'helper', 'embalmer'], true)) $role = '';
            $isAssignmentOnly = in_array($role, ['driver', 'helper', 'embalmer'], true);
            $canManageReservations = isset($_POST['can_manage_reservations']) ? 1 : 0;
            $notifyReservations    = isset($_POST['notify_reservations']) ? 1 : 0;
            $dup = false;
            foreach ($allUsers as $u) {
                if ((int)$u['id'] === $id) continue;
                if ((!$isAssignmentOnly && $username !== '' && $u['username'] === $username)
                    || (!$isAssignmentOnly && $email !== '' && $u['email'] === $email)) { $dup = true; break; }
            }
            if ($id <= 0 || !$fullName) $error = 'Staff name is required.';
            elseif (!$isAssignmentOnly && (!$username || !$email)) $error = 'Username and email are required for system accounts.';
            elseif (!$isAssignmentOnly && !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Invalid email.';
            elseif ($dup) $error = 'Username or email already exists.';
            elseif ($user->updateUser($id, ['full_name'=>$fullName,'username'=>$username,'email'=>$email,'role'=>$role,'password'=>$password,'can_manage_reservations'=>$canManageReservations,'notify_reservations'=>$notifyReservations])) {
                $success = 'Staff member updated.';
            } else $error = 'Failed to update staff member.';

        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id === (int)($_SESSION['user_id'] ?? 0)) $error = 'Cannot delete current account.';
            elseif ($id <= 0) $error = 'Invalid account.';
            elseif ($user->deleteUser($id)) {
                $success = 'Account deleted.';
            } else $error = 'Failed to delete.';
        }
    }
}

$staffUsers = $user->getAllUsers();

$totalStaff    = count($staffUsers);
$systemAccountCount = count(array_filter($staffUsers, function($u) {
    return !in_array(($u['role'] ?? ''), ['driver', 'helper', 'embalmer'], true);
}));
$assignmentStaffCount = $totalStaff - $systemAccountCount;
$reservationAccessCount = count(array_filter($staffUsers, function($u) {
    return !empty($u['can_manage_reservations']);
}));
$reservationNotifyCount = count(array_filter($staffUsers, function($u) {
    return !empty($u['notify_reservations']);
}));

// Login/logout activity logs from MySQL
$loginLogs = [];
try {
    require_once __DIR__ . '/../config/database.php';
    $dbConn = Database::getInstance()->getConnection();
    $stmt = $dbConn->query("
        SELECT a.activity_type, a.description, a.created_at,
               COALESCE(s.full_name, s.username, 'Unknown') AS staff_name,
               s.role AS staff_role
        FROM activities a
        LEFT JOIN staff s ON s.id = a.staff_id
        WHERE a.activity_type IN ('login','logout')
          AND a.created_at IS NOT NULL
        ORDER BY a.created_at DESC
        LIMIT 50
    ");
    $loginLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $loginLogs = [];
}

// Filters
$filterRole   = $_GET['role']   ?? 'all';
$filterStatus = $_GET['status'] ?? 'all';
$sortBy       = $_GET['sort']   ?? 'name';

$avatarColors = ['#3b82f6','#22c55e','#a855f7','#f59e0b','#ef4444','#06b6d4','#ec4899','#8b5cf6'];

$currentPage = 'staff';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container sf-page">

    <!-- Page Header -->
    <div class="page-header">
        <div class="sf-page-heading">
            <div class="sf-page-copy">
                <span class="sf-eyebrow">People &amp; access</span>
                <h2>Staff Management</h2>
                <p>Manage team accounts, roles, and reservation permissions.</p>
            </div>
            <div class="sf-page-actions">
                <button class="sf-btn sf-btn-green" onclick="openModal('addStaffModal')">
                    <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    Add Staff Member
                </button>
            </div>
        </div>
    </div>

    <!-- Stats Row -->
    <div class="sf-stats-row">
        <div class="sf-stat">
            <div>
                <div class="sf-stat-lbl">Team Members</div>
                <div class="sf-stat-val"><?php echo $totalStaff; ?></div>
                <div class="sf-stat-sub">All staff records</div>
            </div>
            <div class="sf-stat-icon" style="background:#eff6ff;color:#3b82f6;">
                <svg width="22" height="22" fill="currentColor" viewBox="0 0 20 20"><path d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z"/></svg>
            </div>
        </div>
        <div class="sf-stat">
            <div>
                <div class="sf-stat-lbl">System Accounts</div>
                <div class="sf-stat-val"><?php echo $systemAccountCount; ?></div>
                <div class="sf-stat-sub">With sign-in access</div>
            </div>
            <div class="sf-stat-icon" style="background:#f0fdf4;color:#22c55e;">
                <svg width="22" height="22" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
            </div>
        </div>
        <div class="sf-stat">
            <div>
                <div class="sf-stat-lbl">Assignment Staff</div>
                <div class="sf-stat-val"><?php echo $assignmentStaffCount; ?></div>
                <div class="sf-stat-sub">Task-assignment roles</div>
            </div>
            <div class="sf-stat-icon" style="background:#fefce8;color:#ca8a04;">
                <svg width="22" height="22" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"/></svg>
            </div>
        </div>
        <div class="sf-stat">
            <div>
                <div class="sf-stat-lbl">Reservation Access</div>
                <div class="sf-stat-val"><?php echo $reservationAccessCount; ?></div>
                <div class="sf-stat-sub">Can manage reservations</div>
            </div>
            <div class="sf-stat-icon" style="background:#fdf4ff;color:#a855f7;">
                <svg width="22" height="22" fill="currentColor" viewBox="0 0 20 20"><path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-3a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v3h-3zM4.75 12.094A5.973 5.973 0 004 15v3H1v-3a3 3 0 013.75-2.906z"/></svg>
            </div>
        </div>
        <div class="sf-stat">
            <div>
                <div class="sf-stat-lbl">Notifications</div>
                <div class="sf-stat-val"><?php echo $reservationNotifyCount; ?></div>
                <div class="sf-stat-sub">Receive reservation alerts</div>
            </div>
            <div class="sf-stat-icon" style="background:#fff7ed;color:#f97316;">
                <svg width="22" height="22" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"/></svg>
            </div>
        </div>
    </div>

    <!-- View toggle -->
    <div class="sf-view-toggle">
        <button class="sf-view-btn active" id="btnTable" onclick="setView('table')">Table View</button>
        <button class="sf-view-btn" id="btnCard" onclick="setView('card')">Card View</button>
    </div>

    <!-- Filter bar -->
    <div class="sf-filter-bar">
        <div class="sf-filter-group">
           <label>Role</label>
            <select class="sf-select" id="fRole" onchange="applyFilters()">
                <option value="all">All Roles</option>
                <option value="admin"     <?php echo $filterRole==='admin'     ?'selected':'';?>>Admin</option>
                <option value="head_manager" <?php echo $filterRole==='head_manager' ?'selected':'';?>>Head Manager</option>
                <option value="administrative_staff" <?php echo $filterRole==='administrative_staff' ?'selected':'';?>>Administrative Staff</option>
                <option value="staff"     <?php echo $filterRole==='staff'     ?'selected':'';?>>Staff</option>
                <option value="employee"  <?php echo $filterRole==='employee'  ?'selected':'';?>>Legacy Employee</option>
                <option value="driver"    <?php echo $filterRole==='driver'    ?'selected':'';?>>Driver</option>
                <option value="embalmer"  <?php echo $filterRole==='embalmer'  ?'selected':'';?>>Embalmer</option>
                <option value="helper"    <?php echo $filterRole==='helper'    ?'selected':'';?>>Helper</option>
            </select>
        </div>
        <div class="sf-filter-group">
            <span>●</span><label>Status</label>
            <select class="sf-select" id="fStatus" onchange="applyFilters()">
                <option value="all">All Status</option>
                <option value="active" <?php echo $filterStatus==='active'?'selected':'';?>>Active</option>
            </select>
        </div>
        <div class="sf-filter-group">
            <span>↕</span><label>Sort By</label>
            <select class="sf-select" id="fSort" onchange="applyFilters()">
                <option value="name" <?php echo $sortBy==='name'?'selected':'';?>>Name (A-Z)</option>
                <option value="role" <?php echo $sortBy==='role'?'selected':'';?>>Role</option>
            </select>
        </div>
    </div>

    <!-- Main two-column layout -->
    <div class="sf-main-layout">

        <!-- LEFT: Staff Directory -->
        <div class="sf-left">
            <div class="sf-card">
                <div class="sf-card-header">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span class="sf-card-title">Staff Directory</span>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button class="sf-sm-btn" onclick="applyFilters()">▼ Apply Filters</button>
                        <button class="sf-sm-btn" onclick="location.reload()">🔄 Refresh</button>
                    </div>
                </div>

                <!-- TABLE VIEW -->
                <div id="viewTable" class="sf-table-wrap">
                    <table class="sf-table">
                        <thead>
                            <tr>
                                <th>Staff Member</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Reservations Access</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($staffUsers as $idx => $s):
                            $initials  = strtoupper(substr($s['full_name'] ?? '', 0, 2));
                            $displayName = $s['full_name'] ?? $s['username'] ?? 'Staff';
                            $username = $s['username'] ?? '';
                            $avatarClr = $avatarColors[$idx % count($avatarColors)];
                        ?>
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div class="sf-avatar" style="background:<?php echo $avatarClr; ?>"><?php echo $initials; ?></div>
                                    <div>
                                        <div class="sf-name"><?php echo htmlspecialchars($displayName); ?></div>
                                        <div class="sf-meta"><?php echo $username !== '' ? htmlspecialchars($username) . ' · ' : ''; ?>ID: EMP<?php echo str_pad($s['id'],3,'0',STR_PAD_LEFT); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="sf-role-badge" style="<?php
    $rb = ['admin'=>'background:#dbeafe;color:#1d4ed8;','head_manager'=>'background:#fef3c7;color:#92400e;','administrative_staff'=>'background:#dcfce7;color:#166534;','staff'=>'background:#ecfdf5;color:#047857;','employee'=>'background:#dcfce7;color:#166534;','driver'=>'background:#fef9c3;color:#854d0e;','embalmer'=>'background:#fce7f3;color:#9d174d;','helper'=>'background:#e0e7ff;color:#3730a3;'];
    echo $rb[$s['role']] ?? 'background:#f3f4f6;color:#555;';
?>"><?php echo $s['role']==='admin' ? 'Administrator' : ($s['role']==='head_manager' ? 'Head Manager' : ($s['role']==='administrative_staff' ? 'Administrative Staff' : ucfirst($s['role']))); ?></span></td>
                            <td><span class="sf-status-badge active">Active</span></td>
                            <td style="font-size:0.78rem;color:#495b66;">
                                <?php if (!empty($s['can_manage_reservations'])): ?>
                                    <span style="color:#166534;">✓ Can edit</span>
                                <?php else: ?>
                                    <span style="color:#9ca3af;">Read-only</span>
                                <?php endif; ?>
                                <?php if (!empty($s['notify_reservations'])): ?>
                                    · <span style="color:#166534;">🔔 Notified</span>
                                <?php else: ?>
                                    · <span style="color:#9ca3af;">No alerts</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="dr-actions">
                                    <button type="button" class="dr-action-btn record-action-btn edit" onclick='openEditModal(<?php echo json_encode([
                                        "id" => (int)$s["id"],
                                        "fullName" => $s["full_name"] ?? "",
                                        "username" => $s["username"] ?? "",
                                        "email" => $s["email"] ?? "",
                                        "role" => $s["role"] ?? "",
                                        "canManage" => !empty($s["can_manage_reservations"]),
                                        "notify" => !empty($s["notify_reservations"]),
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP); ?>)'>Edit</button>
                                    <?php if ((int)$s['id'] !== (int)($_SESSION['user_id'] ?? 0)): ?>
                                    <button type="button" class="dr-action-btn record-action-btn delete" onclick="deleteStaff(<?php echo (int)$s['id']; ?>)">Delete</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- CARD VIEW -->
                <div id="viewCard" style="display:none;">
                    <div class="sf-card-grid">
                    <?php foreach ($staffUsers as $idx => $s):
                        $initials  = strtoupper(substr($s['full_name'] ?? '', 0, 2));
                        $avatarClr = $avatarColors[$idx % count($avatarColors)];
                    ?>
                    <div class="sf-member-card">
                        <div class="sf-avatar lg" style="background:<?php echo $avatarClr; ?>"><?php echo $initials; ?></div>
                        <div class="sf-name" style="margin-top:8px;"><?php echo htmlspecialchars($s['full_name'] ?? $s['username'] ?? 'Staff'); ?></div>
                        <div class="sf-meta"><?php echo htmlspecialchars($s['email'] ?? 'Task-assignment staff'); ?></div>
                        <span class="sf-role-badge" style="margin-top:6px;<?php
    $rb2 = ['admin'=>'background:#dbeafe;color:#1d4ed8;','employee'=>'background:#dcfce7;color:#166534;','driver'=>'background:#fef9c3;color:#854d0e;','embalmer'=>'background:#fce7f3;color:#9d174d;'];
    echo $rb2[$s['role']] ?? 'background:#f3f4f6;color:#555;';
?>"><?php echo $s['role']==='admin' ? 'Administrator' : ucfirst($s['role']); ?></span>
                    </div>
                    <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDEBAR -->
        <div class="sf-right">

            <!-- Activity Logs (Login / Logout) -->
            <div class="sf-card">
                <div class="sf-card-header">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span class="sf-card-title">Activity Logs</span>
                    </div>
                    <span style="font-size:0.72rem;background:#f3f4f6;color:#666;padding:2px 8px;border-radius:20px;"><?php echo count($loginLogs); ?> records</span>
                </div>
                <?php if (empty($loginLogs)): ?>
                    <p style="color:#aaa;font-size:0.83rem;padding:8px 0;">No login/logout activity yet.</p>
                <?php else: ?>
                <div class="sf-actlog-list">
                    <?php foreach ($loginLogs as $log):
                        $isLogin = $log['activity_type'] === 'login';
                        $clr     = $isLogin ? '#22c55e' : '#f59e0b';
                        $bg      = $isLogin ? '#f0fdf4' : '#fffbeb';
                        $icon    = $isLogin
                            ? 'M3 3a1 1 0 000 2h11a1 1 0 100-2H3zm0 4a1 1 0 000 2h7a1 1 0 100-2H3zm0 4a1 1 0 100 2h4a1 1 0 100-2H3zm10.293-1.293a1 1 0 011.414 0l2 2a1 1 0 010 1.414l-2 2a1 1 0 01-1.414-1.414L14.586 13H9a1 1 0 110-2h5.586l-.293-.293a1 1 0 010-1.414z'
                            : 'M3 3a1 1 0 00-1 1v12a1 1 0 102 0V4a1 1 0 00-1-1zm10.293 9.293a1 1 0 001.414 1.414l3-3a1 1 0 000-1.414l-3-3a1 1 0 10-1.414 1.414L14.586 9H7a1 1 0 100 2h7.586l-1.293 1.293z';
                        $dateStr = '';
                        if (!empty($log['created_at'])) {
                            try { $dateStr = (new DateTime($log['created_at']))->format('M j, Y · g:i A'); } catch (Exception $e) {}
                        }
                    ?>
                    <div class="sf-actlog-row">
                        <div class="sf-actlog-icon" style="background:<?php echo $bg; ?>;color:<?php echo $clr; ?>;">
                            <svg width="12" height="12" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="<?php echo $icon; ?>" clip-rule="evenodd"/>
                            </svg>
                        </div>
                        <div class="sf-actlog-body">
                            <div class="sf-actlog-name"><?php echo htmlspecialchars($log['staff_name']); ?>
                                <span class="sf-actlog-pill" style="background:<?php echo $bg; ?>;color:<?php echo $clr; ?>;"><?php echo ucfirst($log['activity_type']); ?></span>
                            </div>
                            <div class="sf-actlog-date"><?php echo $dateStr ?: '—'; ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<!-- Add Staff Modal -->
<div id="addStaffModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Add Staff Member</h3>
            <button class="modal-close" onclick="closeModal('addStaffModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <input type="hidden" name="action" value="create">
                <div class="form-group">
                    <label>Full Name <span style="color:red">*</span></label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Username <span style="color:red">*</span></label>
                        <input type="text" name="username" id="addUsername" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Email <span style="color:red">*</span></label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role" id="addRole" class="form-control">
                            <option value="head_manager">Head Manager</option>
                            <option value="administrative_staff">Administrative Staff</option>
                            <option value="admin">Admin</option>
                            <option value="driver">Driver</option>
                            <option value="embalmer">Embalmer</option>
                            <option value="helper">Helper</option>
                        </select>
                    </div>
                    <div class="form-group" id="addPasswordField">
                        <label>Password <span style="color:red">*</span></label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                </div>
                <div class="form-row" id="addAccountOptions" style="margin-top:6px;">
                    <div class="form-group" style="display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" name="can_manage_reservations" id="addCanManage" value="1" checked style="width:auto;">
                        <label for="addCanManage" style="margin:0;">Can create/edit reservations</label>
                    </div>
                    <div class="form-group" style="display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" name="notify_reservations" id="addNotify" value="1" checked style="width:auto;">
                        <label for="addNotify" style="margin:0;">Receive reservation notifications</label>
                    </div>
                </div>
                <div style="text-align:right;margin-top:12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addStaffModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Staff</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Staff Modal -->
<div id="editStaffModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Edit Staff Member</h3>
            <button class="modal-close" onclick="closeModal('editStaffModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">
                <div class="form-group">
                    <label>Full Name <span style="color:red">*</span></label>
                    <input type="text" name="full_name" id="editFullName" class="form-control" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" name="username" id="editUsername" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" id="editEmail" class="form-control" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group" id="editPasswordField">
                        <label>New Password</label>
                        <input type="password" name="password" class="form-control" placeholder="Leave blank to keep">
                    </div>
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role" id="editRole" class="form-control">
                            <option value="head_manager">Head Manager</option>
                            <option value="administrative_staff">Administrative Staff</option>
                            <option value="staff">Staff (under Administrative Staff)</option>
                            <option value="admin">Admin</option>
                            <option value="driver">Driver</option>
                            <option value="embalmer">Embalmer</option>
                            <option value="helper">Helper</option>
                        </select>
                    </div>
                </div>
                <div class="form-row" id="editAccountOptions" style="margin-top:6px;">
                    <div class="form-group" style="display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" name="can_manage_reservations" id="editCanManage" value="1" style="width:auto;">
                        <label for="editCanManage" style="margin:0;">Can create/edit reservations</label>
                    </div>
                    <div class="form-group" style="display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" name="notify_reservations" id="editNotify" value="1" style="width:auto;">
                        <label for="editNotify" style="margin:0;">Receive reservation notifications</label>
                    </div>
                </div>
                <div style="text-align:right;margin-top:12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editStaffModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete form (hidden) -->
<form id="deleteForm" method="POST" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" id="deleteId">
</form>

<script>
function applyFilters() {
    const role   = document.getElementById('fRole').value;
    const status = document.getElementById('fStatus').value;
    const sort   = document.getElementById('fSort').value;
    window.location.href = `?role=${role}&status=${status}&sort=${sort}`;
}
function setView(type) {
    document.getElementById('viewTable').style.display = type === 'table' ? '' : 'none';
    document.getElementById('viewCard').style.display  = type === 'card'  ? '' : 'none';
    document.getElementById('btnTable').classList.toggle('active', type === 'table');
    document.getElementById('btnCard').classList.toggle('active',  type === 'card');
}
function isAssignmentOnlyRole(role) {
    return ['driver', 'helper', 'embalmer'].includes(role);
}
function toggleStaffCredentialFields(prefix) {
    const role = document.querySelector(`#${prefix}Role`).value;
    const assignmentOnly = isAssignmentOnlyRole(role);
    const fields = document.getElementById(`${prefix}Username`).closest('.form-row');
    const password = document.getElementById(`${prefix}PasswordField`);
    const options = document.getElementById(`${prefix}AccountOptions`);
    fields.style.display = assignmentOnly ? 'none' : '';
    password.style.display = assignmentOnly ? 'none' : '';
    options.style.display = assignmentOnly ? 'none' : '';
    fields.querySelectorAll('input').forEach(input => {
        input.required = !assignmentOnly;
    });
    const passwordInput = password.querySelector('input');
    passwordInput.required = !assignmentOnly && prefix === 'add';
}
function openEditModal(staff) {
    document.getElementById('editId').value = staff.id;
    document.getElementById('editFullName').value = staff.fullName;
    document.getElementById('editUsername').value = staff.username;
    document.getElementById('editEmail').value = staff.email;
    document.getElementById('editRole').value = staff.role;
    document.getElementById('editCanManage').checked = staff.canManage;
    document.getElementById('editNotify').checked = staff.notify;
    toggleStaffCredentialFields('edit');
    openModal('editStaffModal');
}
document.getElementById('addRole').addEventListener('change', () => toggleStaffCredentialFields('add'));
document.getElementById('editRole').addEventListener('change', () => toggleStaffCredentialFields('edit'));
toggleStaffCredentialFields('add');
function deleteStaff(id) {
    if (!confirm('Delete this staff account?')) return;
    document.getElementById('deleteId').value = id;
    document.getElementById('deleteForm').submit();
}
</script>

<style>
/* ── Stats row ── */
.sf-stats-row {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 12px;
    margin-bottom: 16px;
}
.sf-stat {
    background: #fff;
    border-radius: 10px;
    padding: 14px 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 1px 5px rgba(0,0,0,0.06);
}
.sf-stat-lbl { font-size: 0.75rem; color: #666; margin-bottom: 3px; }
.sf-stat-val { font-size: 1.55rem; font-weight: 800; color: #1a2535; line-height: 1.1; }
.sf-stat-sub { font-size: 0.72rem; margin-top: 3px; }
.sf-stat-sub.positive { color: #22c55e; }
.sf-stat-sub.negative { color: #ef4444; }
.sf-stat-sub.neutral  { color: #3b82f6; }
.sf-stat-icon {
    width: 42px; height: 42px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}

/* ── View toggle ── */
.sf-view-btn {
    padding: 7px 14px; border-radius: 7px;
    border: 1px solid #ddd; background: #f9fafb;
    color: #444; font-size: 0.82rem; cursor: pointer;
}
.sf-view-btn.active { background: #fff; border-color: #1a2535; color: #1a2535; font-weight: 600; }

/* ── Filter bar ── */
.sf-filter-bar {
    display: flex; gap: 14px; align-items: center;
    background: #fff; border-radius: 10px;
    padding: 12px 16px; margin-bottom: 16px;
    box-shadow: 0 1px 5px rgba(0,0,0,0.05); flex-wrap: wrap;
}
.sf-filter-group { display: flex; align-items: center; gap: 6px; font-size: 0.82rem; color: #555; }
.sf-filter-group label { font-weight: 600; white-space: nowrap; }
.sf-select {
    padding: 6px 26px 6px 10px; border-radius: 7px;
    border: 1px solid #ddd; background: #f9fafb;
    font-size: 0.82rem; color: #333; cursor: pointer;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg width='10' height='6' viewBox='0 0 10 6' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M1 1L5 5L9 1' stroke='%23666' stroke-width='1.5' stroke-linecap='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 9px center;
}

/* ── Main layout ── */
.sf-main-layout {
    display: grid;
    grid-template-columns: 1fr 300px;
    gap: 16px;
    align-items: start;
}
.sf-left, .sf-right { min-width: 0; }

/* ── Cards ── */
.sf-card {
    background: #fff; border-radius: 10px;
    padding: 16px; box-shadow: 0 1px 6px rgba(0,0,0,0.06);
}
.sf-card-header {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;
}
.sf-card-title { font-weight: 700; font-size: 0.95rem; color: #1a2535; }
.sf-view-all { font-size: 0.8rem; color: #3b82f6; text-decoration: none; }
.sf-sm-btn {
    padding: 5px 11px; border-radius: 6px; border: 1px solid #ddd;
    background: #f3f4f6; color: #444; font-size: 0.78rem; cursor: pointer;
}

/* ── Table ── */
.sf-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
.sf-table th {
    text-align: left; padding: 8px 12px;
    font-size: 0.75rem; font-weight: 700; color: #888;
    border-bottom: 1px solid #eee; background: #fafafa;
}
.sf-table td {
    padding: 11px 12px; border-bottom: 1px solid #f3f4f6;
    color: #333; vertical-align: middle;
}
.sf-table tr:hover td { background: #fafbff; }
.sf-avatar {
    width: 34px; height: 34px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 0.82rem; color: #fff; flex-shrink: 0;
}
.sf-avatar.lg { width: 48px; height: 48px; font-size: 1rem; }
.sf-name { font-weight: 700; font-size: 0.88rem; color: #1a2535; }
.sf-meta { font-size: 0.72rem; color: #aaa; }
.sf-role-badge {
    display: inline-block; padding: 3px 10px; border-radius: 20px;
    font-size: 0.72rem; font-weight: 700;
}
.sf-status-badge {
    display: inline-block; padding: 3px 10px; border-radius: 20px;
    font-size: 0.72rem; font-weight: 700;
}
.sf-status-badge.active { background: #dcfce7; color: #166534; }
.sf-status-badge.on-leave { background: #fef3cd; color: #856404; }

/* Card grid view */
.sf-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 12px; padding-top: 4px;
}
.sf-member-card {
    border: 1px solid #e5e7eb; border-radius: 10px;
    padding: 16px; display: flex; flex-direction: column;
    align-items: center; text-align: center;
}

/* ── Activity log sidebar ── */
.sf-actlog-list {
    max-height: 420px;
    overflow-y: auto;
}
.sf-actlog-row {
    display: flex; align-items: flex-start; gap: 9px;
    padding: 9px 0; border-bottom: 1px solid #f3f4f6;
}
.sf-actlog-row:last-child { border-bottom: none; }
.sf-actlog-icon {
    width: 26px; height: 26px; border-radius: 7px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; margin-top: 1px;
}
.sf-actlog-body  { flex: 1; min-width: 0; }
.sf-actlog-name  { font-size: 0.83rem; font-weight: 600; color: #1a2535; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.sf-actlog-pill  { font-size: 0.65rem; font-weight: 700; padding: 1px 7px; border-radius: 20px; }
.sf-actlog-date  { font-size: 0.72rem; color: #aaa; margin-top: 2px; }

/* ── Header buttons ── */
.sf-btn {
    padding: 8px 16px; border-radius: 8px; font-size: 0.83rem;
    font-weight: 600; border: none; cursor: pointer;
    display: flex; align-items: center; gap: 6px; transition: filter 0.15s;
}
.sf-btn:hover { filter: brightness(0.93); }
.sf-btn-outline { background: #f3f4f6; color: #333; border: 1px solid #ddd; }
.sf-btn-green   { background: var(--color-primary); color: #fff; }
.sf-btn-blue    { background: #3b82f6; color: #fff; }

.sf-page {
    --sf-ink: #17332c;
    --sf-muted: #687a75;
    --sf-line: #e6eeeb;
    --sf-surface: #fff;
    max-width: 1480px;
    width: 100%;
    color: #243630;
}
.sf-page .page-header {
    border: 0;
    margin: 0 0 22px;
    padding: 0;
}
.sf-page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    width: 100%;
}
.sf-page-copy h2 {
    margin: 3px 0 4px;
    color: var(--sf-ink);
    font-size: clamp(1.55rem, 2vw, 1.9rem);
    font-weight: 750;
    letter-spacing: -0.035em;
}
.sf-page-copy p {
    margin: 0;
    color: var(--sf-muted);
    font-size: 0.9rem;
}
.sf-eyebrow {
    color: #58816f;
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.13em;
    text-transform: uppercase;
}
.sf-page-actions { display: flex; align-items: center; gap: 10px; }
.sf-page .sf-btn-green {
    min-height: 44px;
    padding: 0 17px;
    border-radius: 10px;
    background: var(--color-primary);
    box-shadow: 0 5px 12px rgba(29, 50, 45, 0.14);
    font-size: 0.86rem;
    font-weight: 700;
    transition: transform .16s ease, box-shadow .16s ease, background .16s ease;
}
.sf-page .sf-btn-green:hover {
    background: var(--color-primary-hover);
    box-shadow: 0 7px 16px rgba(29, 50, 45, 0.2);
    filter: none;
    transform: translateY(-1px);
}
.sf-stats-row {
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}
.sf-page .sf-stat {
    min-height: 110px;
    padding: 17px 18px;
    border: 1px solid var(--sf-line);
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(20, 54, 43, .035);
    transition: transform .16s ease, box-shadow .16s ease;
}
.sf-page .sf-stat:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(20, 54, 43, .08);
}
.sf-stat-lbl {
    color: var(--sf-muted);
    font-size: 0.73rem;
    font-weight: 650;
    letter-spacing: .015em;
}
.sf-stat-val {
    margin: 6px 0 0;
    color: var(--sf-ink);
    font-size: 1.72rem;
    letter-spacing: -.04em;
}
.sf-stat-sub {
    color: #899892 !important;
    font-size: .69rem;
}
.sf-stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 12px;
}
.sf-view-toggle {
    display: inline-flex;
    gap: 3px;
    margin: 0 0 12px;
    padding: 4px;
    border: 1px solid var(--sf-line);
    border-radius: 10px;
    background: #f2f6f4;
}
.sf-page .sf-view-btn {
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #687a75;
    font-size: .79rem;
    font-weight: 650;
    padding: 8px 13px;
}
.sf-page .sf-view-btn.active {
    background: #fff;
    color: var(--sf-ink);
    box-shadow: 0 1px 4px rgba(18, 45, 36, .12);
}
.sf-page .sf-filter-bar {
    gap: 18px;
    margin-bottom: 16px;
    padding: 13px 16px;
    border: 1px solid var(--sf-line);
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(20, 54, 43, .03);
}
.sf-filter-group { gap: 8px; color: var(--sf-muted); }
.sf-filter-group label {
    font-size: .76rem;
    font-weight: 700;
    color: #52655e;
}
.sf-page .sf-select {
    min-height: 36px;
    min-width: 145px;
    border-color: #dfe8e4;
    border-radius: 8px;
    background-color: #fbfdfc;
    color: #344941;
    font-size: .78rem;
}
.sf-page .sf-select:focus,
.sf-page .form-control:focus {
    border-color: #5b8c75;
    box-shadow: 0 0 0 3px rgba(91, 140, 117, .13);
    outline: 0;
}
.sf-main-layout {
    grid-template-columns: minmax(0, 1fr) 310px;
    gap: 18px;
}
.sf-page .sf-card {
    overflow: hidden;
    padding: 18px;
    border: 1px solid var(--sf-line);
    border-radius: 14px;
    box-shadow: 0 4px 16px rgba(20, 54, 43, .045);
}
.sf-page .sf-card-header {
    min-height: 36px;
    margin-bottom: 13px;
    padding-bottom: 13px;
    border-bottom-color: #edf2ef;
}
.sf-card-title {
    color: var(--sf-ink);
    font-size: .96rem;
    letter-spacing: -.01em;
}
.sf-page .sf-sm-btn {
    min-height: 34px;
    padding: 0 11px;
    border-color: #e1e9e5;
    border-radius: 8px;
    background: #fff;
    color: #52665d;
    font-size: .73rem;
    font-weight: 650;
    transition: background .15s ease, border-color .15s ease;
}
.sf-page .sf-sm-btn:hover { background: #f2f7f4; border-color: #ccdad2; }
.sf-table-wrap { width: 100%; overflow-x: auto; }
.sf-page .sf-table { min-width: 700px; }
.sf-page .sf-table th {
    padding: 11px 13px;
    background: #f7faf8;
    color: #71817b;
    font-size: .68rem;
    letter-spacing: .065em;
    text-transform: uppercase;
    border-bottom-color: var(--sf-line);
}
.sf-page .sf-table td {
    padding: 13px;
    border-bottom-color: #edf2ef;
    color: #42564d;
    font-size: .78rem;
}
.sf-page .sf-table tbody tr:last-child td { border-bottom: 0; }
.sf-page .sf-table tr:hover td { background: #f9fcfa; }
.sf-avatar {
    width: 38px;
    height: 38px;
    border: 2px solid #fff;
    box-shadow: 0 0 0 1px rgba(19, 51, 40, .08);
    font-size: .77rem;
}
.sf-name { color: #203a30; font-size: .82rem; font-weight: 700; }
.sf-meta { margin-top: 3px; color: #8b9993; font-size: .68rem; }
.sf-role-badge, .sf-status-badge {
    padding: 5px 10px;
    border-radius: 7px;
    font-size: .67rem;
    font-weight: 750;
    letter-spacing: .01em;
}
.sf-page .dr-actions { display: flex; align-items: center; gap: 6px; }
.sf-page .sf-actlog-list { max-height: 560px; }
.sf-page .sf-actlog-row { padding: 12px 0; border-bottom-color: #edf2ef; }
.sf-actlog-icon { width: 32px; height: 32px; border-radius: 9px; }
.sf-actlog-name { color: #2f483e; font-size: .78rem; }
.sf-actlog-date { color: #8a9992; font-size: .69rem; }
.sf-page .sf-card-grid { grid-template-columns: repeat(auto-fill, minmax(185px, 1fr)); gap: 14px; }
.sf-page .sf-member-card {
    min-height: 165px;
    justify-content: center;
    border-color: var(--sf-line);
    border-radius: 12px;
    background: linear-gradient(180deg, #fff, #fbfdfc);
    transition: transform .15s ease, box-shadow .15s ease;
}
.sf-page .sf-member-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 18px rgba(20, 54, 43, .08);
}
#addStaffModal .modal-content,
#editStaffModal .modal-content {
    max-width: 680px;
    border: 1px solid #e6eeeb;
    border-radius: 16px;
    box-shadow: 0 24px 70px rgba(16, 38, 30, .22);
}
#addStaffModal .modal-header,
#editStaffModal .modal-header {
    padding: 20px 24px;
    border-bottom: 1px solid var(--sf-line);
}
#addStaffModal .modal-body,
#editStaffModal .modal-body { padding: 22px 24px 24px; }
#addStaffModal .form-group label,
#editStaffModal .form-group label {
    color: #40554b;
    font-size: .78rem;
    font-weight: 700;
}
#addStaffModal .form-control,
#editStaffModal .form-control {
    min-height: 42px;
    border-color: #dfe8e4;
    border-radius: 8px;
    background: #fcfdfc;
}
@media (max-width: 1180px) {
    .sf-stats-row { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .sf-main-layout { grid-template-columns: minmax(0, 1fr) 280px; }
}
@media (max-width: 850px) {
    .sf-main-layout { grid-template-columns: 1fr; }
    .sf-stats-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
    .sf-page-heading { align-items: flex-start; flex-direction: column; }
    .sf-page-actions, .sf-page-actions .sf-btn { width: 100%; }
    .sf-page-actions .sf-btn { justify-content: center; }
    .sf-stats-row { grid-template-columns: 1fr 1fr; gap: 9px; }
    .sf-page .sf-stat { min-height: 100px; padding: 13px; }
    .sf-stat-val { font-size: 1.45rem; }
    .sf-stat-icon { width: 36px; height: 36px; }
    .sf-filter-bar { align-items: stretch; flex-direction: column; gap: 10px; }
    .sf-filter-group { justify-content: space-between; }
    .sf-page .sf-select { flex: 1; min-width: 0; }
    .sf-page .sf-card { padding: 14px; }
    .sf-card-header { align-items: flex-start; flex-direction: column; gap: 10px; }
    .sf-card-header > div:last-child { width: 100%; }
    .sf-card-header > div:last-child .sf-sm-btn { flex: 1; }
    #addStaffModal .modal-header, #editStaffModal .modal-header { padding: 16px; }
    #addStaffModal .modal-body, #editStaffModal .modal-body { padding: 16px; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>