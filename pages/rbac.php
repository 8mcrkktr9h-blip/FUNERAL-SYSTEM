<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
if (!$user->isAdmin()) {
    header('Location: ../dashboard.php?denied=1');
    exit;
}

$pdo = Database::getInstance()->getConnection();
ensureRbacSchema($pdo);
$csrfToken = $user->generateCSRFToken();
$catalog = rbacCatalog();
$totalActions = array_sum(array_map(static function ($m) { return count($m['actions']); }, $catalog));
$roleLabels = [
    'admin' => 'Admin', 'head_manager' => 'Head Manager', 'administrative_staff' => 'Administrative Staff',
    'staff' => 'Staff', 'driver' => 'Driver', 'embalmer' => 'Embalmer', 'helper' => 'Helper',
];
$error = '';
$success = '';

// staff.reports_to comes from sql/migrate_staff_role.sql; the page still works before it is run.
$hasReportsTo = (bool)$pdo->query("SHOW COLUMNS FROM staff LIKE 'reports_to'")->fetchColumn();

// Active staff who can log in (+ the name of who a Staff member works under).
$staffById = [];
foreach ($pdo->query("
    SELECT s.id, s.full_name, s.username, s.role, " . ($hasReportsTo ? "sup.full_name" : "NULL") . " AS supervisor_name
    FROM staff s " . ($hasReportsTo ? "LEFT JOIN staff sup ON sup.id = s.reports_to" : "") . "
    WHERE s.username IS NOT NULL AND s.username <> '' AND LOWER(s.status) = 'active'
    ORDER BY (LOWER(s.role) = 'admin') DESC, s.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $row['role'] = rbacNormalizeRole($row['role']);
    $staffById[(int)$row['id']] = $row;
}

function rbacLogActivity(PDO $pdo, $description) {
    try {
        $pdo->prepare("INSERT INTO activities (staff_id, activity_type, description, created_at) VALUES (?, 'staff', ?, NOW())")
            ->execute([(int)$_SESSION['user_id'], mb_substr($description, 0, 1000)]);
    } catch (Throwable $e) {
        error_log('RBAC activity log failed: ' . $e->getMessage());
    }
}

// "+ New account" modal: allowed roles, form values and error (shown inside the modal).
// Login accounts get a username/password; field staff don't log in (createUser() saves those as NULL).
// Highest to lowest: Admin → Head Manager → Administrative Staff → Staff.
$accountRoles = [
    'admin'                => 'Admin (full access)',
    'head_manager'         => 'Head Manager',
    'administrative_staff' => 'Administrative Staff',
    'staff'                => 'Staff (under Administrative Staff)',
];
$fieldStaffRoles = [
    'driver'   => 'Driver',
    'helper'   => 'Helper',
    'embalmer' => 'Embalmer',
];
$newAccount = ['full_name' => '', 'username' => '', 'email' => '', 'role' => 'administrative_staff'];
$accountError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_account') {
    // Keep what was typed (never the passwords) so the modal can show it again on an error.
    foreach (['full_name', 'username', 'email', 'role'] as $field) {
        $newAccount[$field] = trim((string)($_POST[$field] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['password_confirm'] ?? '');
    $role = $newAccount['role'];
    $isFieldStaff = isset($fieldStaffRoles[$role]);

    if (!$user->validateCSRFToken((string)($_POST['csrf_token'] ?? ''))) {
        $accountError = 'Your session expired. Please try again.';
    } elseif (!$isFieldStaff && !isset($accountRoles[$role])) {
        $accountError = 'Please choose a valid role.';
    } elseif ($newAccount['full_name'] === '') {
        $accountError = 'Please enter the full name.';
    } elseif (mb_strlen($newAccount['full_name']) > 100) {
        $accountError = 'Full name is too long (100 characters max).';
    } elseif ($isFieldStaff) {
        // Field staff: only the name matters. Block the same name + same role.
        $dup = $pdo->prepare("SELECT COUNT(*) FROM staff WHERE LOWER(TRIM(full_name)) = LOWER(?) AND LOWER(role) = ?");
        $dup->execute([$newAccount['full_name'], $role]);
        if ((int)$dup->fetchColumn() > 0) {
            $accountError = 'A ' . strtolower($fieldStaffRoles[$role]) . ' named "' . $newAccount['full_name'] . '" already exists.';
        } elseif ((int)$user->createUser('', '', '', $role, $newAccount['full_name']) > 0) {
            $adminName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
            rbacLogActivity($pdo, $adminName . ' added ' . $role . ': ' . $newAccount['full_name']);
            header('Location: rbac.php?staff_added=' . urlencode($role));
            exit;
        } else {
            $accountError = 'The staff member could not be added. Please try again.';
        }
    } elseif ($newAccount['username'] === '' || $newAccount['email'] === '' || $password === '' || $confirm === '') {
        $accountError = 'Please fill in every field.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $newAccount['username'])) {
        $accountError = 'Username must be 3–30 characters: letters, numbers, dot, underscore or dash.';
    } elseif (!filter_var($newAccount['email'], FILTER_VALIDATE_EMAIL)) {
        $accountError = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $accountError = 'Password must be at least 8 characters.';
    } elseif (!hash_equals($password, $confirm)) {
        $accountError = 'The passwords don\'t match.';
    } else {
        $dup = $pdo->prepare("SELECT
                SUM(LOWER(username) = LOWER(?)) AS user_taken,
                SUM(LOWER(email) = LOWER(?))    AS email_taken
            FROM staff");
        $dup->execute([$newAccount['username'], $newAccount['email']]);
        $taken = $dup->fetch(PDO::FETCH_ASSOC);
        if ((int)$taken['user_taken'] > 0) {
            $accountError = 'That username is already taken.';
        } elseif ((int)$taken['email_taken'] > 0) {
            $accountError = 'That email is already used by another account.';
        } else {
            // createUser() hashes the password with password_hash() and sets status = 'active'.
            $newId = 0;
            $pdo->beginTransaction();
            try {
                $newId = (int)$user->createUser($newAccount['username'], $newAccount['email'], $password, $role, $newAccount['full_name']);
                if ($newId > 0) $pdo->commit(); else $pdo->rollBack();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Create account failed: ' . $e->getMessage());
                $newId = 0;
            }
            if ($newId > 0) {
                $adminName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
                rbacLogActivity($pdo, $adminName . ' created account @' . $newAccount['username'] . ' (' . $role . ')');
                header('Location: rbac.php?user=' . $newId . '&created=1');
                exit;
            }
            $accountError = 'The account could not be created. Please try again.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $targetId = (int)($_POST['staff_id'] ?? 0);
    $target = $staffById[$targetId] ?? null;
    if (!$user->validateCSRFToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Please try again.';
    } elseif (!$target || $target['role'] === 'admin') {
        $error = 'That account can\'t be edited here.';
    } else {
        $adminName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
        try {
            $before = rbacEffectiveMatrix($targetId);
            if (($_POST['action'] ?? '') === 'reset') {
                resetUserPermissions($targetId);
                $after = rbacNormalizeMatrix(rbacRoleDefaultMatrix($target['role']));
                $changes = rbacDescribeChanges($before, $after);
                rbacLogActivity($pdo, $adminName . ' reset ' . $target['full_name'] . ' to role defaults' . ($changes !== '' ? ': ' . $changes : ''));
            } else {
                $posted = is_array($_POST['perms'] ?? null) ? $_POST['perms'] : [];
                $matrix = [];
                foreach ($catalog as $page => $meta) {
                    foreach ($meta['actions'] as $action) $matrix[$page][$action] = !empty($posted[$page][$action]);
                }
                $after = rbacNormalizeMatrix($matrix);
                saveUserPermissions($targetId, $after, (int)$_SESSION['user_id']);
                $changes = rbacDescribeChanges($before, $after);
                if ($changes !== '') rbacLogActivity($pdo, $adminName . ' changed ' . $target['full_name'] . ': ' . $changes);
            }
            header('Location: rbac.php?user=' . $targetId . '&saved=1');
            exit;
        } catch (Throwable $e) {
            error_log('RBAC save failed: ' . $e->getMessage());
            $error = 'Permissions could not be saved. Please try again.';
        }
    }
}

// Effective matrices, role defaults and counts per user.
$users = [];
foreach ($staffById as $id => $row) {
    $effective = rbacEffectiveMatrix($id);
    $defaults = rbacNormalizeMatrix(rbacRoleDefaultMatrix($row['role']));
    $pages = 0;
    $actions = 0;
    foreach ($effective as $page => $acts) {
        if (!empty($acts['view'])) $pages++;
        $actions += count(array_filter($acts));
    }
    $users[$id] = $row + [
        'effective' => $effective,
        'defaults' => $defaults,
        'pages' => $pages,
        'actions' => $actions,
        'custom' => $row['role'] !== 'admin' && $effective != $defaults,
    ];
}

$selectedId = (int)($_GET['user'] ?? 0);
if (!isset($users[$selectedId])) {
    $selectedId = 0;
    foreach ($users as $id => $u) {
        if ($u['role'] !== 'admin') { $selectedId = $id; break; }
    }
    if (!$selectedId && $users) $selectedId = array_key_first($users);
}
$selected = $users[$selectedId] ?? null;
$isLocked = $selected && $selected['role'] === 'admin';

function rbacInitials($name) {
    $parts = preg_split('/\s+/', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY);
    $first = $parts ? mb_substr($parts[0], 0, 1) : '?';
    $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

$groups = [];
foreach ($catalog as $page => $meta) $groups[$meta['group']][$page] = $meta;
$quickActions = ['view' => 'All view', 'edit' => 'All edit', 'delete' => 'All delete', 'print' => 'All print'];

$currentPage = 'rbac';
include __DIR__ . '/../includes/header.php';
?>
<?php
// Column order for the switch grid; a section shows only the columns its pages use.
$gridColumns = ['view', 'create', 'edit', 'delete', 'print', 'approve'];
?>
<div class="rbac-page">
    <header class="rb-header">
        <div class="rb-eyebrow">Management · Admin only</div>
        <h2>User Permissions</h2>
        <p>Pick a staff member, then choose what they can do on each page.</p>
    </header>

    <?php if (isset($_GET['saved'])): ?>
    <div class="rb-toast" id="rbToast" role="status" aria-live="polite">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        Permissions saved
    </div>
    <?php elseif (isset($_GET['created'])): ?>
    <div class="rb-toast" id="rbToast" role="status" aria-live="polite">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        Account created — now set its permissions
    </div>
    <?php elseif (isset($fieldStaffRoles[$_GET['staff_added'] ?? ''])): ?>
    <div class="rb-toast" id="rbToast" role="status" aria-live="polite">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        <?php echo htmlspecialchars($fieldStaffRoles[$_GET['staff_added']]); ?> added — they can now be assigned to services and trips
    </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
    <div class="rb-error" role="alert"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="rb-layout">
        <aside class="rb-users" aria-label="Staff">
            <button type="button" class="rb-btn rb-btn-primary rb-new-btn" id="rbNewBtn">+ New account</button>

            <!-- Narrow screens: dropdown instead of the list. -->
            <label class="rb-select-label" for="rbUserSelect">Staff member</label>
            <select id="rbUserSelect" class="rb-user-select">
                <?php foreach ($users as $id => $u): ?>
                <option value="<?php echo (int)$id; ?>" <?php echo $id === $selectedId ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($u['full_name'] . ' — ' . ($roleLabels[$u['role']] ?? ucfirst($u['role']))); ?>
                </option>
                <?php endforeach; ?>
            </select>

            <div class="rb-list-wrap">
                <div class="rb-search-wrap">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input type="search" id="rbSearch" class="rb-search" placeholder="Search staff" aria-label="Search staff">
                </div>
                <ul class="rb-user-list" id="rbUserList">
                    <?php foreach ($users as $id => $u): ?>
                    <li>
                        <a class="rb-user<?php echo $id === $selectedId ? ' is-selected' : ''; ?>" href="rbac.php?user=<?php echo (int)$id; ?>"
                           data-search="<?php echo htmlspecialchars(mb_strtolower($u['full_name'] . ' ' . $u['username'])); ?>"
                           <?php echo $id === $selectedId ? 'aria-current="true"' : ''; ?>>
                            <span class="rb-avatar" aria-hidden="true"><?php echo htmlspecialchars(rbacInitials($u['full_name'])); ?></span>
                            <span class="rb-user-text">
                                <span class="rb-user-name"><?php echo htmlspecialchars($u['full_name']); ?></span>
                                <span class="rb-user-sub"><?php echo htmlspecialchars($roleLabels[$u['role']] ?? ucfirst($u['role'])); ?><?php
                                    // "Staff · under Maria · 5 pages" (first name keeps it short)
                                    if ($u['role'] === 'staff' && !empty($u['supervisor_name'])) echo ' · under ' . htmlspecialchars(strtok(trim($u['supervisor_name']), ' '));
                                ?> · <?php echo $u['role'] === 'admin' ? 'Full access' : (int)$u['pages'] . ' pages'; ?></span>
                            </span>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <p class="rb-empty" id="rbNoMatch" hidden>No staff match your search.</p>
            </div>
        </aside>

        <?php if ($selected): ?>
        <form method="post" class="rb-main" id="rbForm" data-total="<?php echo (int)$totalActions; ?>" data-locked="<?php echo $isLocked ? '1' : '0'; ?>">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="staff_id" value="<?php echo (int)$selectedId; ?>">
            <input type="hidden" name="action" value="save" id="rbAction">

            <div class="rb-who">
                <span class="rb-avatar rb-avatar-lg" aria-hidden="true"><?php echo htmlspecialchars(rbacInitials($selected['full_name'])); ?></span>
                <div class="rb-who-text">
                    <h3 class="rb-who-name">
                        <?php echo htmlspecialchars($selected['full_name']); ?>
                        <span class="rb-tag" id="rbCustom" <?php echo $selected['custom'] ? '' : 'hidden'; ?>>Custom</span>
                    </h3>
                    <div class="rb-who-role"><?php echo htmlspecialchars($roleLabels[$selected['role']] ?? ucfirst($selected['role'])); ?><?php
                        if ($selected['role'] === 'staff' && !empty($selected['supervisor_name'])) echo ' · under ' . htmlspecialchars($selected['supervisor_name']);
                    ?> · @<?php echo htmlspecialchars($selected['username']); ?></div>
                    <div class="rb-summary">
                        <span id="rbPages">0</span> pages ·
                        <span id="rbActions">0</span> of <?php echo (int)$totalActions; ?> actions ·
                        <span class="rb-risky-wrap"><span id="rbRisky">0</span> risky</span>
                    </div>
                </div>
            </div>

            <?php if ($isLocked): ?>
            <p class="rb-note">Admin accounts always have every permission and can't be limited.</p>
            <?php endif; ?>

            <?php foreach ($groups as $groupName => $pages):
                $used = [];
                foreach ($pages as $meta) $used = array_merge($used, $meta['actions']);
                $columns = array_values(array_intersect($gridColumns, $used)); ?>
            <section class="rb-card" data-group>
                <header class="rb-card-head">
                    <h4><?php echo htmlspecialchars($groupName); ?></h4>
                    <?php if (!$isLocked): ?><button type="button" class="rb-text-btn" data-all>Turn all on / off</button><?php endif; ?>
                </header>
                <div class="rb-grid-wrap">
                    <table class="rb-grid">
                        <thead>
                            <tr>
                                <th scope="col" class="rb-col-page">Page</th>
                                <?php foreach ($columns as $col): ?>
                                <th scope="col">
                                    <?php if ($isLocked): ?><?php echo RBAC_ACTIONS[$col]; ?>
                                    <?php else: ?><button type="button" class="rb-col-btn" data-col="<?php echo $col; ?>" title="Toggle <?php echo RBAC_ACTIONS[$col]; ?> for every page in <?php echo htmlspecialchars($groupName); ?>"><?php echo RBAC_ACTIONS[$col]; ?></button><?php endif; ?>
                                </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pages as $page => $meta): ?>
                            <tr class="rb-row" data-page="<?php echo htmlspecialchars($page); ?>">
                                <th scope="row" class="rb-col-page"><?php echo htmlspecialchars($meta['label']); ?></th>
                                <?php foreach ($columns as $col): ?>
                                <td>
                                    <?php if (in_array($col, $meta['actions'], true)): ?>
                                    <input type="checkbox" class="rbac-switch<?php echo $col === 'delete' ? ' rbac-switch-danger' : ''; ?>"
                                           name="perms[<?php echo htmlspecialchars($page); ?>][<?php echo $col; ?>]" value="1"
                                           data-action="<?php echo $col; ?>"
                                           data-default="<?php echo !empty($selected['defaults'][$page][$col]) ? '1' : '0'; ?>"
                                           aria-label="<?php echo htmlspecialchars($meta['label'] . ' – ' . RBAC_ACTIONS[$col]); ?>"
                                           <?php echo !empty($selected['effective'][$page][$col]) ? 'checked' : ''; ?>
                                           <?php echo $isLocked ? 'disabled' : ''; ?>>
                                    <?php endif; ?>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <?php endforeach; ?>

            <section class="rb-card">
                <header class="rb-card-head"><h4>Admin only</h4></header>
                <ul class="rb-locked-list">
                    <?php foreach (rbacAdminOnlyLabels() as $label): ?>
                    <li>
                        <span><?php echo htmlspecialchars($label); ?></span>
                        <span class="rb-lock">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
                            <?php echo $isLocked ? 'Always' : 'Admin'; ?>
                        </span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <div class="rb-footer" id="rbFooter">
                <span class="rb-footer-msg" id="rbFooterMsg">Dashboard is always open to every signed-in user.</span>
                <?php if (!$isLocked): ?>
                <div class="rb-footer-actions">
                    <button type="button" class="rb-btn rb-btn-text" id="rbReset">Reset</button>
                    <button type="submit" class="rb-btn rb-btn-primary" id="rbSave" disabled>Save</button>
                </div>
                <?php endif; ?>
            </div>
        </form>
        <?php else: ?>
        <div class="rb-main"><p class="rb-note">No active staff accounts can log in yet.</p></div>
        <?php endif; ?>
    </div>

    <dialog class="rb-modal" id="rbNewDialog" aria-labelledby="rbNewTitle" data-open="<?php echo $accountError !== '' ? '1' : '0'; ?>">
        <form method="post" class="rb-modal-form" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="create_account">

            <h3 class="rb-modal-title" id="rbNewTitle">New account</h3>
            <p class="rb-modal-sub" id="rbNewSub">Can log in right away. Starts with role defaults.</p>

            <?php if ($accountError !== ''): ?>
            <div class="rb-modal-error" role="alert"><?php echo htmlspecialchars($accountError); ?></div>
            <?php endif; ?>

            <label class="rb-field">
                <span>Role</span>
                <select name="role" id="rbNewRole" required>
                    <optgroup label="Login accounts">
                        <?php foreach ($accountRoles as $value => $label): ?>
                        <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $newAccount['role'] === $value ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="Field staff (no login)">
                        <?php foreach ($fieldStaffRoles as $value => $label): ?>
                        <option value="<?php echo htmlspecialchars($value); ?>" data-field-staff="1" <?php echo $newAccount['role'] === $value ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </label>
            <p class="rb-modal-note" id="rbFieldNote" hidden>Field staff don't log in. They appear in driver, helper and embalmer pickers.</p>
            <label class="rb-field">
                <span>Full name</span>
                <input type="text" name="full_name" required maxlength="100" value="<?php echo htmlspecialchars($newAccount['full_name']); ?>">
            </label>
            <div class="rb-login-fields" id="rbLoginFields">
            <label class="rb-field">
                <span>Username</span>
                <input type="text" name="username" required minlength="3" maxlength="30" pattern="[A-Za-z0-9._\-]{3,30}"
                       title="3–30 characters: letters, numbers, dot, underscore or dash" autocapitalize="none" spellcheck="false"
                       value="<?php echo htmlspecialchars($newAccount['username']); ?>">
            </label>
            <label class="rb-field">
                <span>Email</span>
                <input type="email" name="email" required maxlength="150" value="<?php echo htmlspecialchars($newAccount['email']); ?>">
            </label>
            <div class="rb-field-row">
                <label class="rb-field">
                    <span>Password</span>
                    <input type="password" name="password" required minlength="8" autocomplete="new-password">
                </label>
                <label class="rb-field">
                    <span>Confirm password</span>
                    <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
                </label>
            </div>
            </div>

            <div class="rb-modal-actions">
                <button type="button" class="rb-btn rb-btn-text" id="rbNewCancel">Cancel</button>
                <button type="submit" class="rb-btn rb-btn-primary" id="rbNewSubmit">Create account</button>
            </div>
        </form>
    </dialog>
</div>

<script>
(function () {
    // "+ New account" modal. Reopens by itself when the server sent back an error.
    const dialog = document.getElementById('rbNewDialog');
    const openBtn = document.getElementById('rbNewBtn');
    const form = dialog.querySelector('form');
    const confirmBox = form.elements.password_confirm;
    // showModal() gives the backdrop + Esc-to-close; very old browsers only get the open attribute.
    const openDialog = () => {
        if (typeof dialog.showModal === 'function') { if (!dialog.open) dialog.showModal(); }
        else dialog.setAttribute('open', '');
        form.elements.full_name.focus();
    };
    const closeDialog = () => {
        if (typeof dialog.close === 'function') dialog.close();
        else dialog.removeAttribute('open');
    };
    openBtn.addEventListener('click', openDialog);
    document.getElementById('rbNewCancel').addEventListener('click', closeDialog);
    dialog.addEventListener('click', e => { if (e.target === dialog) closeDialog(); }); // click on backdrop
    // Browser-side match check; the server checks again.
    const checkMatch = () => confirmBox.setCustomValidity(
        confirmBox.value && confirmBox.value !== form.elements.password.value ? 'The passwords don\'t match.' : '');
    form.elements.password.addEventListener('input', checkMatch);
    confirmBox.addEventListener('input', checkMatch);

    // Field-staff roles: hide AND disable the login fields (disabled inputs skip "required" and aren't posted).
    const roleSelect = document.getElementById('rbNewRole');
    const loginFields = document.getElementById('rbLoginFields');
    const applyRole = () => {
        const fieldStaff = roleSelect.selectedOptions[0]?.dataset.fieldStaff === '1';
        loginFields.hidden = fieldStaff;
        loginFields.querySelectorAll('input').forEach(i => { i.disabled = fieldStaff; });
        document.getElementById('rbFieldNote').hidden = !fieldStaff;
        document.getElementById('rbNewSub').textContent = fieldStaff
            ? 'Added to the staff list for assignments.'
            : 'Can log in right away. Starts with role defaults.';
        document.getElementById('rbNewSubmit').textContent = fieldStaff ? 'Add staff' : 'Create account';    };
    roleSelect.addEventListener('change', applyRole);
    applyRole();

    if (dialog.dataset.open === '1') openDialog();
})();

(function () {
    const search = document.getElementById('rbSearch');
    search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        document.querySelectorAll('#rbUserList .rb-user').forEach(a => {
            const match = a.dataset.search.includes(q);
            a.parentElement.hidden = !match;
            if (match) shown++;
        });
        document.getElementById('rbNoMatch').hidden = shown > 0;
    });

    const toast = document.getElementById('rbToast');
    if (toast) {
        setTimeout(() => toast.classList.add('is-hiding'), 2500);
        setTimeout(() => toast.remove(), 3000);
        const url = new URL(location.href);
        url.searchParams.delete('saved');
        url.searchParams.delete('created');
        url.searchParams.delete('staff_added');
        history.replaceState(null, '', url.pathname + url.search);
    }

    const form = document.getElementById('rbForm');
    let dirtyCount = 0;
    const confirmLeave = () => dirtyCount === 0 || confirm('You have unsaved changes. Switch user and discard them?');

    // Narrow-screen staff dropdown.
    const select = document.getElementById('rbUserSelect');
    const selectedValue = select.value;
    select.addEventListener('change', () => {
        if (!confirmLeave()) { select.value = selectedValue; return; }
        dirtyCount = 0;
        location.href = 'rbac.php?user=' + encodeURIComponent(select.value);
    });
    document.querySelectorAll('#rbUserList .rb-user').forEach(a => a.addEventListener('click', e => {
        if (!confirmLeave()) e.preventDefault();
        else dirtyCount = 0;
    }));

    if (!form) return;
    const locked = form.dataset.locked === '1';
    const rows = Array.from(form.querySelectorAll('.rb-row[data-page]'));
    const boxes = Array.from(form.querySelectorAll('input.rbac-switch'));
    const initial = new Map(boxes.map(b => [b, b.checked]));
    const saveBtn = document.getElementById('rbSave');

    const box = (row, action) => row.querySelector('input[data-action="' + action + '"]');

    // View off → the row's other switches turn off and disable.
    function applyViewRule(row) {
        const view = box(row, 'view');
        row.querySelectorAll('input.rbac-switch').forEach(b => {
            if (b === view) return;
            if (!view.checked) b.checked = false;
            if (!locked) b.disabled = !view.checked;
            const tip = view.checked ? '' : 'Turn on View first';
            b.title = tip;
            b.parentElement.title = tip; // disabled inputs don't show their own tooltip in every browser
        });
    }

    function refresh() {
        rows.forEach(applyViewRule);
        const on = boxes.filter(b => b.checked);
        document.getElementById('rbPages').textContent = rows.filter(r => box(r, 'view').checked).length;
        document.getElementById('rbActions').textContent = on.length;
        const risky = on.filter(b => b.dataset.action === 'delete' || b.dataset.action === 'approve').length;
        document.getElementById('rbRisky').textContent = risky;
        form.querySelector('.rb-risky-wrap').classList.toggle('is-risky', risky > 0);
        if (!locked) {
            document.getElementById('rbCustom').hidden = boxes.every(b => b.checked === (b.dataset.default === '1'));
        }
        dirtyCount = boxes.filter(b => b.checked !== initial.get(b)).length;
        const footer = document.getElementById('rbFooter');
        footer.classList.toggle('is-dirty', dirtyCount > 0);
        document.getElementById('rbFooterMsg').textContent = dirtyCount > 0
            ? '• ' + dirtyCount + ' unsaved change' + (dirtyCount === 1 ? '' : 's')
            : 'Dashboard is always open to every signed-in user.';
        if (saveBtn) saveBtn.disabled = dirtyCount === 0;
    }

    boxes.forEach(b => b.addEventListener('change', () => {
        const row = b.closest('.rb-row');
        if (b.dataset.action !== 'view' && b.checked) box(row, 'view').checked = true;
        refresh();
    }));

    // Set a list of switches on, or off if they are all on already (View rules applied).
    function toggleSet(targets, action) {
        if (!targets.length) return;
        const turnOn = !targets.every(b => b.checked);
        targets.forEach(b => {
            b.checked = turnOn;
            if (turnOn && b.dataset.action !== 'view') box(b.closest('.rb-row'), 'view').checked = true;
        });
        refresh();
    }

    // Column header: that column for every page in the section.
    form.querySelectorAll('[data-col]').forEach(btn => btn.addEventListener('click', () => {
        const action = btn.dataset.col;
        toggleSet(Array.from(btn.closest('[data-group]').querySelectorAll('.rb-row[data-page]'))
            .map(r => box(r, action)).filter(Boolean));
    }));

    // "Turn all on / off": every switch in the section.
    form.querySelectorAll('[data-all]').forEach(btn => btn.addEventListener('click', () => {
        toggleSet(Array.from(btn.closest('[data-group]').querySelectorAll('input.rbac-switch')));
    }));

    const reset = document.getElementById('rbReset');
    if (reset) reset.addEventListener('click', () => {
        if (!confirm('Reset this user to their role\'s default permissions? Any custom access will be removed.')) return;
        dirtyCount = 0;
        document.getElementById('rbAction').value = 'reset';
        form.submit();
    });
    form.addEventListener('submit', () => { dirtyCount = 0; });
    window.addEventListener('beforeunload', e => { if (dirtyCount > 0) { e.preventDefault(); e.returnValue = ''; } });

    refresh();
})();
</script>

<style>
/* User Permissions — minimal, switches only, system colors. Scoped to .rbac-page. */
.main-content:has(.rbac-page) { background: #F4F2EE; }
.rbac-page {
    --rb-primary: #1F332E; --rb-primary-hover: #2B4740;
    --rb-text: #1D1D1F; --rb-text-2: #6E6E73; --rb-muted: #A1A1A6;
    --rb-border: #ECEAE5; --rb-line: #F0EEE9; --rb-accent: #2F6F5E;
    --rb-danger: #B3261E; --rb-warn: #B26A00; --rb-track: #E3E1DC;
    --rb-focus: 0 0 0 3px rgba(31,51,46,.25);
    max-width: 1180px;
    font-family: -apple-system, "SF Pro Text", Inter, system-ui, sans-serif;
    font-weight: 400; color: var(--rb-text);
    -webkit-font-smoothing: antialiased;
}
.rbac-page h2, .rbac-page h3, .rbac-page h4 { font-weight: 600; }

/* Header */
.rbac-page .rb-header { margin-bottom: 24px; }
.rbac-page .rb-eyebrow { font-size: 12px; font-weight: 600; color: var(--rb-text-2); }
.rbac-page .rb-header h2 { margin: 4px 0 6px; font-size: 28px; letter-spacing: -0.01em; line-height: 1.2; color: var(--rb-text); }
.rbac-page .rb-header p { margin: 0; font-size: 14px; color: var(--rb-text-2); }
.rbac-page .rb-error { margin-bottom: 16px; padding: 12px 16px; border: 1px solid var(--rb-border); border-radius: 14px; background: #fff; color: var(--rb-danger); font-size: 14px; }

/* Toast */
.rbac-page .rb-toast {
    position: fixed; top: 24px; left: 50%; z-index: 6000; transform: translateX(-50%);
    display: flex; align-items: center; gap: 8px; padding: 10px 16px; border: 1px solid var(--rb-border); border-radius: 999px;
    background: #fff; font-size: 14px; font-weight: 600; color: var(--rb-text);
    transition: opacity .4s, transform .4s;
}
.rbac-page .rb-toast svg { width: 16px; height: 16px; color: var(--rb-primary); }
.rbac-page .rb-toast.is-hiding { opacity: 0; transform: translate(-50%, -8px); }

/* Layout */
.rbac-page .rb-layout { display: grid; grid-template-columns: 280px minmax(0, 1fr); gap: 24px; align-items: start; }
.rbac-page .rb-users { position: sticky; top: 16px; }
.rbac-page .rb-list-wrap { padding: 8px; border: 1px solid var(--rb-border); border-radius: 14px; background: #fff; }
.rbac-page .rb-select-label, .rbac-page .rb-user-select { display: none; }

/* Staff list */
.rbac-page .rb-search-wrap { position: relative; margin-bottom: 8px; }
.rbac-page .rb-search-wrap svg { position: absolute; left: 10px; top: 50%; width: 15px; height: 15px; transform: translateY(-50%); color: var(--rb-muted); pointer-events: none; }
.rbac-page .rb-search { width: 100%; box-sizing: border-box; height: 36px; padding: 0 10px 0 32px; border: 1px solid var(--rb-border); border-radius: 10px; background: #fff; font: inherit; font-size: 14px; color: var(--rb-text); }
.rbac-page .rb-search::placeholder { color: var(--rb-muted); }
.rbac-page .rb-search:focus { outline: none; border-color: var(--rb-primary); box-shadow: var(--rb-focus); }
.rbac-page .rb-user-list { list-style: none; margin: 0; padding: 0; max-height: calc(100vh - 200px); overflow-y: auto; }
.rbac-page .rb-user-list li[hidden] { display: none; }
.rbac-page .rb-user { display: flex; align-items: center; gap: 10px; padding: 8px; border-radius: 10px; color: var(--rb-text); text-decoration: none; transition: background .2s; }
.rbac-page .rb-user:hover { background: #F7F6F3; }
.rbac-page .rb-user:focus-visible { outline: none; box-shadow: var(--rb-focus); }
.rbac-page .rb-user.is-selected { background: var(--rb-primary); color: #fff; }
.rbac-page .rb-user.is-selected .rb-user-sub { color: rgba(255,255,255,.75); }
.rbac-page .rb-user.is-selected .rb-avatar { background: rgba(255,255,255,.16); color: #fff; }
.rbac-page .rb-user-text { min-width: 0; display: flex; flex-direction: column; gap: 1px; }
.rbac-page .rb-user-name { font-size: 14px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rbac-page .rb-user-sub { font-size: 12px; color: var(--rb-text-2); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rbac-page .rb-empty { margin: 8px; font-size: 13px; color: var(--rb-text-2); }
.rbac-page .rb-avatar { flex: none; width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #EEF1EF; color: var(--rb-primary); font-size: 12px; font-weight: 600; }
.rbac-page .rb-avatar-lg { width: 44px; height: 44px; font-size: 15px; }

/* Selected user */
.rbac-page .rb-main { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
.rbac-page .rb-who { display: flex; align-items: center; gap: 12px; }
.rbac-page .rb-who-name { margin: 0; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 20px; color: var(--rb-text); }
.rbac-page .rb-tag { font-size: 12px; font-weight: 600; color: var(--rb-warn); }
.rbac-page .rb-tag[hidden] { display: none; }
.rbac-page .rb-who-role { margin-top: 2px; font-size: 13px; color: var(--rb-text-2); }
.rbac-page .rb-summary { margin-top: 4px; font-size: 13px; color: var(--rb-text-2); font-variant-numeric: tabular-nums; }
.rbac-page .rb-summary span[id] { color: var(--rb-text); font-weight: 600; }
.rbac-page .rb-risky-wrap.is-risky, .rbac-page .rb-risky-wrap.is-risky span { color: var(--rb-danger); }
.rbac-page .rb-note { margin: 0; padding: 12px 16px; border: 1px solid var(--rb-border); border-radius: 14px; background: #fff; font-size: 14px; color: var(--rb-text-2); }

/* Cards */
.rbac-page .rb-card { border: 1px solid var(--rb-border); border-radius: 14px; background: #fff; overflow: hidden; }
.rbac-page .rb-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px 6px; }
.rbac-page .rb-card-head h4 { margin: 0; font-size: 15px; color: var(--rb-text); }
.rbac-page .rb-text-btn { padding: 4px 6px; margin-right: -6px; border: none; border-radius: 8px; background: none; color: var(--rb-accent); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
.rbac-page .rb-text-btn:hover { background: #F7F6F3; }
.rbac-page .rb-text-btn:focus-visible { outline: none; box-shadow: var(--rb-focus); }

/* Switch grid */
.rbac-page .rb-grid-wrap { overflow-x: auto; }
.rbac-page .rb-grid { width: 100%; border-collapse: collapse; }
.rbac-page .rb-grid th, .rbac-page .rb-grid td { padding: 0 8px; text-align: center; white-space: nowrap; }
.rbac-page .rb-grid thead th { height: 32px; font-size: 12px; font-weight: 400; color: var(--rb-muted); }
.rbac-page .rb-grid tbody tr { height: 52px; border-top: 1px solid var(--rb-line); }
.rbac-page .rb-grid .rb-col-page { position: sticky; left: 0; z-index: 1; min-width: 180px; padding-left: 16px; text-align: left; background: #fff; }
.rbac-page .rb-grid tbody .rb-col-page { font-size: 15px; font-weight: 400; color: var(--rb-text); }
.rbac-page .rb-grid td:last-child, .rbac-page .rb-grid th:last-child { padding-right: 16px; }
.rbac-page .rb-col-btn { padding: 4px 6px; border: none; border-radius: 6px; background: none; color: var(--rb-muted); font: inherit; font-size: 12px; cursor: pointer; transition: color .2s; }
.rbac-page .rb-col-btn:hover { color: var(--rb-accent); }
.rbac-page .rb-col-btn:focus-visible { outline: none; box-shadow: var(--rb-focus); }

/* One switch style everywhere: a real checkbox so the form still posts. */
.rbac-page .rbac-switch {
    -webkit-appearance: none; appearance: none; position: relative; display: inline-block; vertical-align: middle;
    width: 36px; height: 20px; margin: 0; border-radius: 999px; background: var(--rb-track); cursor: pointer;
    transition: background .2s, opacity .2s;
}
.rbac-page .rbac-switch::after {
    content: ''; position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%;
    background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.2); transition: transform .2s;
}
.rbac-page .rbac-switch:checked { background: var(--rb-primary); }
.rbac-page .rbac-switch:checked::after { transform: translateX(16px); }
.rbac-page .rbac-switch-danger:checked { background: var(--rb-danger); }
.rbac-page .rbac-switch:focus-visible { outline: none; box-shadow: var(--rb-focus); }
.rbac-page .rbac-switch:disabled { opacity: .3; cursor: not-allowed; }
.rbac-page .rb-main[data-locked="1"] .rbac-switch:disabled { opacity: .6; cursor: default; }

/* Admin only */
.rbac-page .rb-locked-list { list-style: none; margin: 0; padding: 0; }
.rbac-page .rb-locked-list li { display: flex; align-items: center; justify-content: space-between; min-height: 48px; padding: 0 16px; border-top: 1px solid var(--rb-line); font-size: 15px; color: var(--rb-text-2); }
.rbac-page .rb-lock { display: inline-flex; align-items: center; gap: 4px; font-size: 13px; color: var(--rb-muted); }
.rbac-page .rb-lock svg { width: 14px; height: 14px; }

/* Save bar (72px right padding keeps it clear of the chat button) */
.rbac-page .rb-footer {
    position: sticky; bottom: 16px; z-index: 5; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
    margin-right: 72px; padding: 12px 16px; border: 1px solid var(--rb-border); border-radius: 14px; background: #fff;
}
.rbac-page .rb-footer-msg { font-size: 13px; color: var(--rb-text-2); }
.rbac-page .rb-footer.is-dirty .rb-footer-msg { color: var(--rb-warn); font-weight: 600; }
.rbac-page .rb-footer-actions { display: flex; gap: 4px; }
.rbac-page .rb-btn { height: 36px; padding: 0 16px; border: none; border-radius: 10px; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; transition: background .2s, opacity .2s; }
.rbac-page .rb-btn:focus-visible { outline: none; box-shadow: var(--rb-focus); }
.rbac-page .rb-btn-text { background: none; color: var(--rb-text-2); }
.rbac-page .rb-btn-text:hover { background: #F7F6F3; }
.rbac-page .rb-btn-primary { background: var(--rb-primary); color: #fff; }
.rbac-page .rb-btn-primary:hover:not(:disabled) { background: var(--rb-primary-hover); }
.rbac-page .rb-btn-primary:disabled { opacity: .4; cursor: default; }

/* "+ New account" button and modal */
.rbac-page .rb-new-btn { display: block; width: 100%; height: 40px; margin-bottom: 12px; }
.rbac-page .rb-new-btn:hover { background: var(--rb-primary-hover); }
.rbac-page .rb-modal {
    width: min(480px, calc(100vw - 32px)); max-height: calc(100vh - 32px); box-sizing: border-box;
    padding: 0; border: 1px solid var(--rb-border); border-radius: 16px; background: #fff; color: var(--rb-text);
    box-shadow: 0 20px 50px rgba(0,0,0,.18);
}
.rbac-page .rb-modal::backdrop { background: rgba(17, 24, 22, .55); }
.rbac-page .rb-modal-form { display: flex; flex-direction: column; gap: 14px; padding: 24px; }
.rbac-page .rb-modal-title { margin: 0; font-size: 20px; color: var(--rb-text); }
.rbac-page .rb-modal-sub { margin: -10px 0 4px; font-size: 13px; color: var(--rb-text-2); }
.rbac-page .rb-modal-error { padding: 10px 12px; border: 1px solid #F1D3D1; border-radius: 10px; background: #FDF4F3; color: var(--rb-danger); font-size: 13px; }
.rbac-page .rb-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.rbac-page .rb-field > span { font-size: 13px; font-weight: 600; color: var(--rb-text-2); }
.rbac-page .rb-field input, .rbac-page .rb-field select {
    width: 100%; box-sizing: border-box; height: 38px; padding: 0 12px; border: 1px solid var(--rb-border); border-radius: 10px;
    background: #fff; font: inherit; font-size: 14px; color: var(--rb-text);
}
.rbac-page .rb-field input:focus, .rbac-page .rb-field select:focus { outline: none; border-color: var(--rb-primary); box-shadow: var(--rb-focus); }
.rbac-page .rb-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.rbac-page .rb-modal-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 6px; }
.rbac-page .rb-login-fields { display: flex; flex-direction: column; gap: 14px; }
.rbac-page .rb-login-fields[hidden], .rbac-page .rb-modal-note[hidden], .rbac-page .rb-field[hidden] { display: none; } /* display:flex would beat [hidden] */.rbac-page .rb-modal-note { margin: 0; padding: 10px 12px; border-radius: 10px; background: #F4F2EE; font-size: 13px; color: var(--rb-text-2); }

/* Narrow screens: dropdown instead of the list; grid scrolls with the page column pinned. */
@media (max-width: 799px) {
    .rbac-page .rb-layout { grid-template-columns: 1fr; gap: 16px; }
    .rbac-page .rb-users { position: static; }
    .rbac-page .rb-list-wrap { display: none; }
    .rbac-page .rb-select-label { display: block; margin-bottom: 6px; font-size: 12px; font-weight: 600; color: var(--rb-text-2); }
    .rbac-page .rb-user-select { display: block; width: 100%; height: 44px; padding: 0 12px; border: 1px solid var(--rb-border); border-radius: 10px; background: #fff; font: inherit; font-size: 15px; color: var(--rb-text); }
    .rbac-page .rb-user-select:focus { outline: none; border-color: var(--rb-primary); box-shadow: var(--rb-focus); }
    .rbac-page .rb-grid .rb-col-page { min-width: 140px; }
    .rbac-page .rb-footer { margin-right: 0; margin-bottom: 72px; }
    .rbac-page .rb-footer-actions { width: 100%; justify-content: flex-end; }
    .rbac-page .rb-modal-form { padding: 20px 16px; }
}
@media (max-width: 480px) {
    .rbac-page .rb-field-row { grid-template-columns: 1fr; }
    .rbac-page .rb-modal-actions .rb-btn { flex: 1; height: 44px; }
    .rbac-page .rb-field input, .rbac-page .rb-field select { height: 44px; font-size: 16px; } /* 16px stops iOS zoom */
}
@media (prefers-reduced-motion: reduce) {
    .rbac-page *, .rbac-page *::before, .rbac-page *::after { transition: none !important; animation: none !important; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
