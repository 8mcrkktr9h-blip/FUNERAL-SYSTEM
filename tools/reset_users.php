<?php
/**
 * ONE-TIME script: reset every non-admin staff account.
 *
 *   php tools/reset_users.php                 -> new temp password + clear remember_token + reset permissions
 *   php tools/reset_users.php --deactivate    -> status = 'inactive' + clear remember_token + reset permissions
 *   add --yes to skip the confirmation prompt
 *
 * Never deletes users (their ids are referenced by reservations, billing, activities, fleet, schedules...).
 * Never touches role = 'admin'.  DELETE THIS FILE AFTER RUNNING IT.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Forbidden: command line only.\n");
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/rbac.php';

$deactivate = in_array('--deactivate', $argv, true);
$skipPrompt = in_array('--yes', $argv, true);

$pdo = Database::getInstance()->getConnection();

// Make sure user_permissions exists BEFORE the transaction: CREATE TABLE would auto-commit in MySQL.
ensureRbacSchema($pdo);

// --deactivate: confirm the status column can hold 'inactive' (login() only allows 'active').
if ($deactivate) {
    $col  = $pdo->query("SHOW COLUMNS FROM staff LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
    $type = strtolower($col['Type'] ?? '');
    if (strpos($type, 'enum(') === 0 && strpos($type, "'inactive'") === false) {
        exit("ERROR: staff.status is $type and does not allow 'inactive'. Nothing changed.\n");
    }
    echo "staff.status type: $type  (login() only accepts 'active', so 'inactive' users are blocked)\n";
}

$countAdmins = function () use ($pdo) {
    return (int)$pdo->query("SELECT COUNT(*) FROM staff WHERE role = 'admin'")->fetchColumn();
};
$adminsBefore = $countAdmins();
if ($adminsBefore < 1) {
    exit("ERROR: no admin account found. Refusing to run (you would lock yourself out).\n");
}

$targets = $pdo->query("SELECT id, username, role FROM staff WHERE role <> 'admin' ORDER BY id")
               ->fetchAll(PDO::FETCH_ASSOC);

echo "Admins (untouched): $adminsBefore\n";
echo "Non-admin users to " . ($deactivate ? 'DEACTIVATE' : 'RESET') . ": " . count($targets) . "\n";
if (!$targets) exit("Nothing to do.\n");

if (!$skipPrompt) {
    echo "Did you make the mysqldump backup first? Type YES to continue: ";
    if (trim((string)fgets(STDIN)) !== 'YES') exit("Cancelled.\n");
}

$updPassword = $pdo->prepare("UPDATE staff SET password = ?, remember_token = NULL, updated_at = NOW()
                              WHERE id = ? AND role <> 'admin'");
$updInactive = $pdo->prepare("UPDATE staff SET status = 'inactive', remember_token = NULL, updated_at = NOW()
                              WHERE id = ? AND role <> 'admin'");

$results = [];
$pdo->beginTransaction();
try {
    foreach ($targets as $u) {
        // PHP-side double check (the WHERE clause is the first check).
        if (strtolower(trim($u['role'])) === 'admin') {
            throw new RuntimeException("Safety stop: admin row id {$u['id']} reached the loop.");
        }

        if ($deactivate) {
            $updInactive->execute([$u['id']]);
            $stmt = $updInactive;
            $temp = '(deactivated)';
        } else {
            $temp = bin2hex(random_bytes(4)); // 8 hex chars, e.g. 3f9a0c1b
            $updPassword->execute([password_hash($temp, PASSWORD_BCRYPT), $u['id']]);
            $stmt = $updPassword;
        }
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException("Expected to update 1 row for id {$u['id']}, got {$stmt->rowCount()}.");
        }

        resetUserPermissions($u['id']); // same PDO connection, so it is inside this transaction

        $results[] = [$u['id'], $u['username'], $u['role'], $temp];
    }

    $adminsAfter = $countAdmins();
    if ($adminsAfter !== $adminsBefore) {
        throw new RuntimeException("Admin count changed ($adminsBefore -> $adminsAfter).");
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    exit("ERROR: " . $e->getMessage() . "\nRolled back. Nothing was changed.\n");
}

// Print the result table.
$w = max(8, ...array_map(fn($r) => strlen($r[1]), $results));
$line = str_repeat('-', $w + 48) . "\n";
echo "\n" . $line;
printf("%-5s %-{$w}s %-22s %s\n", 'ID', 'Username', 'Role', $deactivate ? 'Status' : 'Temporary password');
echo $line;
foreach ($results as $r) printf("%-5d %-{$w}s %-22s %s\n", ...$r);
echo $line;
echo count($results) . " user(s) " . ($deactivate ? 'deactivated' : 'reset') . ".\n";
echo "Admin count unchanged: $adminsBefore -> {$countAdmins()}\n";
if (!$deactivate) echo "Copy these passwords now; they are not stored anywhere in plain text.\n";
echo "Now DELETE tools/reset_users.php.\n";
