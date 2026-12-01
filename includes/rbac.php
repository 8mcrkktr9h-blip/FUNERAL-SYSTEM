<?php
// Per-user action permissions (View, Add, Edit, Delete, Print, Approve) per page.
// The admin sets them on pages/rbac.php; a user without saved rows gets their role's defaults.
// Read from the database on every request (one query per user, cached) so changes apply on the next load.

require_once __DIR__ . '/../config/database.php';

const RBAC_ADMIN_ONLY_PAGES = ['rbac', 'staff', 'assistant_settings'];
const RBAC_ACTIONS = ['view' => 'View', 'create' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete', 'print' => 'Print', 'approve' => 'Approve'];

function rbacCatalog() {
    return [
        'reservations'             => ['label' => 'Pick-up Registration', 'group' => 'Operations', 'actions' => ['view', 'create', 'edit', 'delete', 'print']],
        'deceased_registry'        => ['label' => 'Deceased Registry',    'group' => 'Operations', 'actions' => ['view', 'create', 'edit', 'delete', 'print']],
        'scheduling'               => ['label' => 'Scheduling',           'group' => 'Operations', 'actions' => ['view', 'create', 'edit', 'delete']],
        'billing'                  => ['label' => 'Billing & Payments',   'group' => 'Operations', 'actions' => ['view', 'create', 'edit', 'delete', 'print']],
        'inventory'                => ['label' => 'Inventory',            'group' => 'Operations', 'actions' => ['view', 'create', 'edit', 'delete', 'print']],
        'equipment_movements'      => ['label' => 'Equipment Movements',  'group' => 'Operations', 'actions' => ['view', 'create', 'edit', 'delete']],
        'fleet_schedule'           => ['label' => 'Fleet Schedule',       'group' => 'Operations', 'actions' => ['view', 'create', 'edit', 'delete', 'print']],
        'reports'                  => ['label' => 'Analytics',            'group' => 'Operations', 'actions' => ['view', 'print']],
        'services'                 => ['label' => 'Services',             'group' => 'Management', 'actions' => ['view', 'create', 'edit', 'delete']],
        'service_packages'         => ['label' => 'Service Packages',     'group' => 'Management', 'actions' => ['view', 'create', 'edit', 'delete']],
        'pickup_contract_settings' => ['label' => 'Pick-up Contract settings', 'group' => 'Management', 'actions' => ['view', 'edit']],
        'approvals'                => ['label' => 'Change Approvals',     'group' => 'Management', 'actions' => ['view', 'approve']],
        'activity'                 => ['label' => 'Activity Feed',        'group' => 'Management', 'actions' => ['view', 'print']],
        // View = that tab and its items in the bell; Edit = mark as read (+ acknowledge for system).
        'notifications_user'       => ['label' => 'User notifications',   'group' => 'Notifications', 'actions' => ['view', 'edit']],
        'notifications_system'     => ['label' => 'System notifications', 'group' => 'Notifications', 'actions' => ['view', 'edit']],
    ];
}

function rbacAdminOnlyLabels() {
    return ['rbac' => 'Roles & Permissions', 'staff' => 'Staff', 'assistant_settings' => 'AI Assistant settings'];
}

function rbacNormalizeRole($role) {
    $role = strtolower(trim((string)$role));
    return $role === 'employee' ? 'administrative_staff' : $role;
}

// Role defaults match what each role could do before per-user permissions existed.
// Administrative staff deletes/cancellations still go to the Head Manager as approval requests
// (the pages' own role checks do that); voiding billing lines stays Admin/Head Manager only.
function rbacRoleDefault($role, $page, $action) {
    $role = rbacNormalizeRole($role);
    $catalog = rbacCatalog();
    if (!isset($catalog[$page]) || !in_array($action, $catalog[$page]['actions'], true)) return false;
    if ($role === 'admin' || $role === 'head_manager') return true;
    // Everyone signed in keeps the bell (view + edit) until the Admin turns it off.
    // Must stay above the Management rule below.
    if ($page === 'notifications_user' || $page === 'notifications_system') return true;
    if ($catalog[$page]['group'] === 'Management') return false;

    if ($role === 'administrative_staff') {
        return !($page === 'billing' && $action === 'delete');
    }
    // Staff (under Administrative Staff): day-to-day records without delete; money and stock view-only.
    if ($role === 'staff') {
        if (in_array($page, ['reservations', 'deceased_registry', 'scheduling', 'equipment_movements'], true)) {
            return in_array($action, ['view', 'create', 'edit', 'print'], true);
        }
        if ($page === 'fleet_schedule') return in_array($action, ['view', 'print'], true);
        return $action === 'view' && in_array($page, ['billing', 'inventory', 'reports'], true);
    }
    if ($role === 'driver') {
        if ($page === 'fleet_schedule') return in_array($action, ['view', 'print'], true);
        return $action === 'view' && in_array($page, ['reservations', 'deceased_registry', 'scheduling'], true);
    }
    // embalmer, helper and anything else
    return $action === 'view' && in_array($page, ['reservations', 'deceased_registry', 'scheduling'], true);
}

function rbacRoleDefaultMatrix($role) {
    $matrix = [];
    foreach (rbacCatalog() as $page => $meta) {
        foreach ($meta['actions'] as $action) $matrix[$page][$action] = rbacRoleDefault($role, $page, $action);
    }
    return $matrix;
}

function ensureRbacSchema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $exists = $pdo->query("SHOW TABLES LIKE 'user_permissions'")->fetchColumn();
    if ($exists) {
        $hasAction = $pdo->query("SHOW COLUMNS FROM user_permissions LIKE 'action'")->fetchColumn();
        if (!$hasAction) rbacMigratePageTable($pdo);
    } else {
        rbacCreateTable($pdo, 'user_permissions', 'fk_user_permissions_action_staff');
    }
    $done = true;
}

function rbacCreateTable(PDO $pdo, $table, $fkName) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `$table` (
            staff_id INT NOT NULL,
            permission VARCHAR(80) NOT NULL,
            action VARCHAR(20) NOT NULL,
            allowed TINYINT(1) NOT NULL DEFAULT 0,
            updated_by INT DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (staff_id, permission, action),
            CONSTRAINT `$fkName` FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

// One-time move from the old page-only table (staff_id, permission, allowed):
// allowed=1 → view on + role defaults for the other actions; allowed=0 → every action off.
function rbacMigratePageTable(PDO $pdo) {
    $old = $pdo->query("
        SELECT up.staff_id, up.permission, up.allowed, up.updated_by, s.role
        FROM user_permissions up JOIN staff s ON s.id = up.staff_id
    ")->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("DROP TABLE IF EXISTS user_permissions_v2");
    rbacCreateTable($pdo, 'user_permissions_v2', 'fk_user_permissions_action_staff');
    $insert = $pdo->prepare("INSERT INTO user_permissions_v2 (staff_id, permission, action, allowed, updated_by) VALUES (?, ?, ?, ?, ?)");
    $catalog = rbacCatalog();
    $pdo->beginTransaction();
    try {
        foreach ($old as $row) {
            if (!isset($catalog[$row['permission']])) continue;
            foreach ($catalog[$row['permission']]['actions'] as $action) {
                $allowed = (int)$row['allowed'] === 1 && ($action === 'view' || rbacRoleDefault($row['role'], $row['permission'], $action));
                $insert->execute([(int)$row['staff_id'], $row['permission'], $action, $allowed ? 1 : 0, $row['updated_by']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        $pdo->exec("DROP TABLE IF EXISTS user_permissions_v2");
        throw $e;
    }
    $pdo->exec("RENAME TABLE user_permissions TO user_permissions_page_backup, user_permissions_v2 TO user_permissions");
}

// [role, saved[page][action] => bool] for one staff member: one query, cached per request.
function rbacUserState($staffId) {
    static $cache = [];
    $staffId = (int)$staffId;
    if (isset($cache[$staffId])) return $cache[$staffId];
    $pdo = Database::getInstance()->getConnection();
    ensureRbacSchema($pdo);
    $stmt = $pdo->prepare("
        SELECT s.role, up.permission, up.action, up.allowed
        FROM staff s LEFT JOIN user_permissions up ON up.staff_id = s.id
        WHERE s.id = ?
    ");
    $stmt->execute([$staffId]);
    $role = '';
    $saved = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $role = rbacNormalizeRole($row['role']);
        if ($row['permission'] !== null) $saved[$row['permission']][$row['action']] = (int)$row['allowed'] === 1;
    }
    return $cache[$staffId] = ['role' => $role, 'saved' => $saved];
}

function rbacRawAllowed(array $state, $page, $action) {
    return $state['saved'][$page][$action] ?? rbacRoleDefault($state['role'], $page, $action);
}

function userCan($staffId, $page, $action = 'view') {
    $page = (string)$page;
    if ($page === 'dashboard') return true;
    $state = rbacUserState($staffId);
    if ($state['role'] === 'admin') return true;
    if (in_array($page, RBAC_ADMIN_ONLY_PAGES, true)) return false;
    $catalog = rbacCatalog();
    if (!isset($catalog[$page])) return true;
    if (!in_array($action, $catalog[$page]['actions'], true)) return false;
    if ($action !== 'view' && !rbacRawAllowed($state, $page, 'view')) return false;
    return rbacRawAllowed($state, $page, $action);
}

function currentUserCan($page, $action = 'view') {
    if (empty($_SESSION['user_id'])) return false;
    try {
        return userCan((int)$_SESSION['user_id'], $page, $action);
    } catch (Throwable $e) {
        // If the permission lookup itself fails, fall back to each page's own role checks.
        error_log('RBAC check failed: ' . $e->getMessage());
        return true;
    }
}

// Short alias for templates: show a button only when the current user may do the action.
function canBtn($page, $action) {
    return currentUserCan($page, $action);
}

// For buttons page JS also shows/hides: returns ' perm-hidden' (force-hidden) when not allowed.
function permHide($page, $action) {
    return currentUserCan($page, $action) ? '' : ' perm-hidden';
}

function rbacIsApiRequest() {
    return strpos(str_replace('\\', '/', (string)$_SERVER['PHP_SELF']), '/api/') !== false;
}

function requirePermission($page, $action = 'view') {
    if (currentUserCan($page, $action)) return;
    if (rbacIsApiRequest()) {
        $label = rbacCatalog()[$page]['label'] ?? $page;
        $verb = ['create' => 'add to', 'view' => 'view', 'edit' => 'edit', 'delete' => 'delete in', 'print' => 'print from', 'approve' => 'approve in'][$action] ?? $action;
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'message' => "You don't have permission to {$verb} {$label}."]);
        exit;
    }
    $inSub = preg_match('#/(pages|api)/[^/]+$#', str_replace('\\', '/', (string)$_SERVER['PHP_SELF']));
    header('Location: ' . ($inSub ? '../' : '') . 'dashboard.php?denied=1');
    exit;
}

// Effective matrix (view rule applied): page => action => bool.
function rbacEffectiveMatrix($staffId) {
    $out = [];
    foreach (rbacCatalog() as $page => $meta) {
        foreach ($meta['actions'] as $action) $out[$page][$action] = userCan($staffId, $page, $action);
    }
    return $out;
}

// For window.USER_PERMS: the current user's effective matrix.
function rbacCurrentUserMatrix() {
    if (empty($_SESSION['user_id'])) return [];
    try {
        return rbacEffectiveMatrix((int)$_SESSION['user_id']);
    } catch (Throwable $e) {
        return [];
    }
}

// Applies the View rules: no view → nothing; any other action → view.
function rbacNormalizeMatrix(array $matrix) {
    $out = [];
    foreach (rbacCatalog() as $page => $meta) {
        $row = [];
        foreach ($meta['actions'] as $action) $row[$action] = !empty($matrix[$page][$action]);
        if (in_array(true, $row, true)) $row['view'] = true;
        $out[$page] = $row;
    }
    return $out;
}

function saveUserPermissions($staffId, array $matrix, $adminId) {
    $pdo = Database::getInstance()->getConnection();
    ensureRbacSchema($pdo);
    $matrix = rbacNormalizeMatrix($matrix);
    $stmt = $pdo->prepare("
        INSERT INTO user_permissions (staff_id, permission, action, allowed, updated_by) VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE allowed = VALUES(allowed), updated_by = VALUES(updated_by)
    ");
    $pdo->beginTransaction();
    try {
        foreach ($matrix as $page => $actions) {
            foreach ($actions as $action => $allowed) {
                $stmt->execute([(int)$staffId, $page, $action, $allowed ? 1 : 0, (int)$adminId]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function resetUserPermissions($staffId) {
    $pdo = Database::getInstance()->getConnection();
    ensureRbacSchema($pdo);
    $pdo->prepare("DELETE FROM user_permissions WHERE staff_id = ?")->execute([(int)$staffId]);
}

// Human-readable list of changes between two matrices: "Billing & Payments +Delete −Print".
function rbacDescribeChanges(array $before, array $after) {
    $parts = [];
    foreach (rbacCatalog() as $page => $meta) {
        $diff = [];
        foreach ($meta['actions'] as $action) {
            $was = !empty($before[$page][$action]);
            $now = !empty($after[$page][$action]);
            if ($was !== $now) $diff[] = ($now ? '+' : '−') . RBAC_ACTIONS[$action];
        }
        if ($diff) $parts[] = $meta['label'] . ' ' . implode(' ', $diff);
    }
    return implode(', ', $parts);
}
