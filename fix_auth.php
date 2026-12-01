<?php
/**
 * fix_auth.php — Run this ONCE in your browser: localhost/FIS_main/fix_auth.php
 * Fixes:
 *   1. Expands staff.password column from varchar(30) to varchar(255)
 *   2. Adds admin and employee accounts with correct bcrypt passwords
 *   3. Fixes activities table to use staff_id column correctly
 *
 * DELETE THIS FILE after running it.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';

$db = Database::getInstance()->getConnection();
$log = [];

// ── 1. Fix password column width ───────────────────────────────────────────
try {
    $db->exec("ALTER TABLE `staff` MODIFY `password` VARCHAR(255) NOT NULL");
    $log[] = ['ok', 'staff.password column expanded to VARCHAR(255)'];
} catch (Exception $e) {
    $log[] = ['warn', 'password column: ' . $e->getMessage()];
}

// ── 2. Fix email column width (was varchar(25), emails can be longer) ───────
try {
    $db->exec("ALTER TABLE `staff` MODIFY `email` VARCHAR(255) NOT NULL");
    $log[] = ['ok', 'staff.email column expanded to VARCHAR(255)'];
} catch (Exception $e) {
    $log[] = ['warn', 'email column: ' . $e->getMessage()];
}

// ── 3. Generate correct bcrypt hashes ──────────────────────────────────────
$hashAdmin = password_hash('admin123',    PASSWORD_BCRYPT);
$hashEmp   = password_hash('employee123', PASSWORD_BCRYPT);

// ── 4. Upsert admin account (jdelacruz / admin123) ─────────────────────────
try {
    $stmt = $db->prepare("UPDATE `staff` SET `password` = ? WHERE `username` = 'jdelacruz'");
    $stmt->execute([$hashAdmin]);
    if ($stmt->rowCount() > 0) {
        $log[] = ['ok', "Password updated for jdelacruz (admin123)"];
    } else {
        // Insert if not exists
        $db->prepare("
            INSERT INTO `staff` (`full_name`,`username`,`email`,`password`,`role`,`status`,`created_at`)
            VALUES ('Juan Dela Cruz','jdelacruz','juan@eternalbookings.com',?,'admin','active',NOW())
        ")->execute([$hashAdmin]);
        $log[] = ['ok', "jdelacruz inserted with correct password"];
    }
} catch (Exception $e) {
    $log[] = ['err', 'jdelacruz: ' . $e->getMessage()];
}

// ── 5. Upsert employee account (msantos / employee123) ─────────────────────
try {
    $stmt = $db->prepare("UPDATE `staff` SET `password` = ? WHERE `username` = 'msantos'");
    $stmt->execute([$hashEmp]);
    if ($stmt->rowCount() > 0) {
        $log[] = ['ok', "Password updated for msantos (employee123)"];
    } else {
        $db->prepare("
            INSERT INTO `staff` (`full_name`,`username`,`email`,`password`,`role`,`status`,`created_at`)
            VALUES ('Maria Santos','msantos','maria@eternalbookings.com',?,'embalmer','active',NOW())
        ")->execute([$hashEmp]);
        $log[] = ['ok', "msantos inserted with correct password"];
    }
} catch (Exception $e) {
    $log[] = ['err', 'msantos: ' . $e->getMessage()];
}

// ── 6. Also update ALL other staff with the truncated hash ──────────────────
try {
    $stmt = $db->prepare("
        UPDATE `staff` SET `password` = ?
        WHERE `password` NOT LIKE '\$2y\$10\$%' OR LENGTH(`password`) < 50
    ");
    $stmt->execute([$hashEmp]);
    $log[] = ['ok', $stmt->rowCount() . ' other staff accounts had passwords fixed (employee123)'];
} catch (Exception $e) {
    $log[] = ['warn', 'bulk password fix: ' . $e->getMessage()];
}

// ── 7. Fix activities table: add user_id alias if missing ───────────────────
try {
    // Check if user_id column already exists
    $cols = $db->query("SHOW COLUMNS FROM `activities`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('user_id', $cols)) {
        $db->exec("ALTER TABLE `activities` ADD COLUMN `user_id` INT NULL AFTER `id`");
        $db->exec("UPDATE `activities` SET `user_id` = `staff_id` WHERE `user_id` IS NULL");
        $log[] = ['ok', 'activities.user_id column added and synced from staff_id'];
    } else {
        // Keep in sync
        $db->exec("UPDATE `activities` SET `user_id` = `staff_id` WHERE `user_id` IS NULL AND `staff_id` IS NOT NULL");
        $log[] = ['ok', 'activities.user_id already exists — synced with staff_id'];
    }
} catch (Exception $e) {
    $log[] = ['warn', 'activities fix: ' . $e->getMessage()];
}

// ── 8. Verify login works ───────────────────────────────────────────────────
try {
    $stmt = $db->prepare("SELECT password FROM staff WHERE username = 'jdelacruz'");
    $stmt->execute();
    $hash = $stmt->fetchColumn();
    if ($hash && password_verify('admin123', $hash)) {
        $log[] = ['ok', '✓ Login verification passed — jdelacruz / admin123 works!'];
    } else {
        $log[] = ['err', '✗ Login verification FAILED — hash may still be wrong. Hash length: ' . strlen($hash)];
    }
} catch (Exception $e) {
    $log[] = ['err', 'verification: ' . $e->getMessage()];
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>FIS Auth Fix</title>
    <style>
        body { font-family: monospace; max-width: 700px; margin: 40px auto; padding: 20px; background: #f8f9fb; }
        h2   { color: #1a2535; }
        .ok   { color: #166534; background: #dcfce7; padding: 6px 12px; border-radius: 6px; margin: 4px 0; }
        .warn { color: #856404; background: #fef9c3; padding: 6px 12px; border-radius: 6px; margin: 4px 0; }
        .err  { color: #991b1b; background: #fee2e2; padding: 6px 12px; border-radius: 6px; margin: 4px 0; }
        .box  { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 20px; margin-top: 20px; }
        code  { background: #f3f4f6; padding: 2px 6px; border-radius: 4px; }
    </style>
</head>
<body>
    <h2>FIS Auth Fix — Results</h2>
    <?php foreach ($log as [$type, $msg]): ?>
        <div class="<?php echo $type; ?>"><?php echo htmlspecialchars($msg); ?></div>
    <?php endforeach; ?>

    <div class="box">
        <strong>Login credentials after fix:</strong><br><br>
        Admin &nbsp;&nbsp;&nbsp;: <code>jdelacruz</code> / <code>admin123</code><br>
        Employee: <code>msantos</code> &nbsp;&nbsp;/ <code>employee123</code><br><br>
        <strong style="color:#991b1b;">⚠ Delete this file after running it!</strong>
    </div>
</body>
</html>