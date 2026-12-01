<?php
/**
 * Holding room + conditional wake-end lock. Run: php tests/holding_room.php
 * Every table it touches is a TEMPORARY copy (CREATE TEMPORARY TABLE … LIKE …), so real data is never
 * read or changed. Needs the migration applied (sql/migrate_holding_room.sql or first page load).
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';
require_once __DIR__ . '/../classes/HoldingAssignment.php';

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
ensureChapelScheduleSchema($pdo);
new BillingService($pdo); // billing schema check runs once, before the temporary tables exist

$tables = ['chapels', 'schedules', 'deceased_registry', 'reservations', 'holding_assignments', 'chapel_schedule_extensions',
           'schedule_change_requests', 'notifications', 'activities', 'billing_transactions', 'billing_transaction_items',
           'billing_payments', 'billing_audit_log'];
foreach ($tables as $table) {
    // Same structure as the real table (minus foreign keys); the temporary table shadows it in this session.
    $ddl = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
    $ddl = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl);
    $ddl = preg_replace('/^\s*CONSTRAINT `[^`]+` FOREIGN KEY.*$\R?/m', '', $ddl);
    $ddl = preg_replace('/,(\s*\R\))/', '$1', $ddl); // the line before the removed constraints kept its comma
    $pdo->exec($ddl);
}

$failures = 0;
function check($label, $ok, $detail = '') {
    global $failures;
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " — {$detail}") . "\n";
}
function at($hours) { return date('Y-m-d H:i:00', time() + (int)round($hours * 3600)); }

function reset_fixtures(PDO $pdo) {
    global $tables;
    foreach ($tables as $table) $pdo->exec("DELETE FROM `{$table}`");
    $room = $pdo->prepare("INSERT INTO chapels (id, name, room_code, room_status, status, room_type, items_allocated) VALUES (?, ?, ?, 'Active', 'available', ?, 0)");
    $room->execute([1, 'Room A', 'T-A', 'chapel']);
    $room->execute([2, 'Room B', 'T-B', 'chapel']);
    $room->execute([3, 'Holding 1', 'T-H', 'holding']);
}
/** A checked-in (or reserved) wake on $chapelId. */
function wake(PDO $pdo, $chapelId, $start, $end, $checkedIn = true) {
    $pdo->prepare("INSERT INTO schedules (user_id, role, chapel_id, client_name, date, scheduled_start, scheduled_end, status, time_in, created_at)
                   VALUES (1, '', ?, 'Current family', ?, ?, ?, 'confirmed', ?, NOW())")
        ->execute([$chapelId, substr($start, 0, 10), $start, $end, $checkedIn ? $start : null]);
    return (int)$pdo->lastInsertId();
}
/** A walk-in Chapel Only registry record (no reservation), like the registry creates. */
function family(PDO $pdo, $name) {
    $pdo->prepare("INSERT INTO deceased_registry (first_name, last_name, registration_type, service_scope, informant_name)
                   VALUES (?, 'Test', 'chapel_only', 'chapel', ?)")->execute([$name, $name . ' family']);
    return (int)$pdo->lastInsertId();
}
function hold(PDO $pdo, $registryId, $preferredId, $start, $hours, $confirmLock = false) {
    return (new HoldingAssignment($pdo, 1))->create([
        'registry_id' => $registryId, 'reservation_id' => 0, 'preferred_chapel_id' => $preferredId,
        'start' => $start, 'seconds' => (int)($hours * 3600), 'confirm_lock' => $confirmLock,
    ]);
}
function row(PDO $pdo, $sql, array $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$chapel = new Chapel();
$buffer = HoldingAssignment::bufferSeconds();

// 1. All chapels full → hold_required; holding needs the lock confirmed, then is confirmed at once.
reset_fixtures($pdo);
$a = wake($pdo, 1, at(-2), at(30));
$b = wake($pdo, 2, at(-2), at(40));
$decision = $chapel->decidePlacement(0, at(1), at(25));
check('all full → hold_required', $decision['decision'] === 'hold_required', $decision['decision']);
check('all full → waits for the chapel that frees first (Room A)', ($decision['hold']['target_chapel_id'] ?? 0) === 1);
$reg = family($pdo, 'Allfull');
try {
    hold($pdo, $reg, 0, at(1), 24);
    check('all full, Room A ends in 30h → lock warning must be confirmed', false, 'no warning');
} catch (ChapelBookingException $e) {
    check('all full, Room A ends in 30h → lock warning must be confirmed', $e->getCode() === 428, $e->getMessage());
}
$h = hold($pdo, $reg, 0, at(1), 24, true);
check('all full → reason all_full, preferred = any', $h['reason'] === 'all_full' && $h['preferred_chapel_id'] === null);
check('lock confirmed → Room A wake end finalized', (int)row($pdo, 'SELECT end_finalized FROM schedules WHERE id = ?', [$a])['end_finalized'] === 1);
check('lock confirmed → hold confirmed with its Room A booking', $h['status'] === 'confirmed' && $h['target_schedule_id']);
$target = row($pdo, 'SELECT * FROM schedules WHERE id = ?', [(int)$h['target_schedule_id']]);
check('target booking starts at Room A end + cleaning buffer',
    $target && strtotime($target['scheduled_start']) === strtotime(at(30)) + $buffer && (int)$target['chapel_id'] === 1);

// 2. Preferred occupied, another chapel free → choose. (The family arrives in 30h, so its wait for a
//    wake with 72h left is 42h — inside the 48h holding limit.)
reset_fixtures($pdo);
wake($pdo, 1, at(-2), at(72));
$decision = $chapel->decidePlacement(1, at(30), at(54));
check('preferred occupied, Room B free → choose', $decision['decision'] === 'choose', $decision['decision']);
check('choose lists Room B as free', in_array(2, array_map('intval', array_column($decision['rooms'], 'id')), true));
check('choose → hold option for Room A is TENTATIVE (72h left)', $decision['hold']['feasible'] && !$decision['hold']['blocking']['final'] && !$decision['hold']['lock_needed']);
check('preferred free → book', $chapel->decidePlacement(2, at(1), at(25))['decision'] === 'book');
$tooLong = $chapel->decidePlacement(1, at(1), at(25))['hold'];
check('wait past the 48h holding limit → hold not offered', !$tooLong['feasible'] && $tooLong['exceeds_max'], (string)$tooLong['message']);

// 3. Nobody waiting, under 2 days left → extension allowed.
reset_fixtures($pdo);
$a = wake($pdo, 1, at(-2), at(20));
check('extend, nobody waiting, 20h left → allowed', $chapel->extendSchedule($a, 24, 1, 'test') === true, (string)$chapel->lastError);
check('… and it is not locked', (int)row($pdo, 'SELECT end_finalized FROM schedules WHERE id = ?', [$a])['end_finalized'] === 0);

// 4. Family waiting, more than 2 days left → allowed, their transfer time moves.
reset_fixtures($pdo);
$a = wake($pdo, 1, at(-2), at(72));
$reg = family($pdo, 'Waiting');
$h = hold($pdo, $reg, 1, at(30), 24);
check('hold for Room A (72h left) → status holding, TENTATIVE', $h['status'] === 'holding' && $h['reason'] === 'preferred_occupied');
check('expected transfer = end + buffer', strtotime($h['expected_transfer_at']) === strtotime(at(72)) + $buffer);
check('extend, family waiting, 72h left → allowed', $chapel->extendSchedule($a, 24, 1, 'family asked') === true, (string)$chapel->lastError);
$moved = row($pdo, 'SELECT expected_transfer_at FROM holding_assignments WHERE id = ?', [(int)$h['id']]);
check('… waiting family transfer moved by 24h', strtotime($moved['expected_transfer_at']) === strtotime(at(96)) + $buffer);
check('… and staff were notified', (int)row($pdo, "SELECT COUNT(*) c FROM notifications WHERE title = 'Holding transfer moved'")['c'] === 1);

// 5. Family waiting, 2 days or less left → rejected; Admin override with a reason is allowed and logged.
reset_fixtures($pdo);
$a = wake($pdo, 1, at(-2), at(30));
$reg = family($pdo, 'Locked');
$h = hold($pdo, $reg, 1, at(0), 24, true);
check('extend, family waiting, 30h left → rejected', $chapel->extendSchedule($a, 24, 1, 'please') === false);
check('… with the lock message', $chapel->lastError === HoldingAssignment::LOCKED_MESSAGE, (string)$chapel->lastError);
check('override without a reason → rejected', $chapel->extendSchedule($a, 24, 1, '', true) === false);
check('Admin override with a reason → allowed', $chapel->extendSchedule($a, 24, 1, 'Typhoon, roads closed', true) === true, (string)$chapel->lastError);
check('… logged as an override', (int)row($pdo, 'SELECT is_override FROM chapel_schedule_extensions WHERE schedule_id = ? ORDER BY id DESC LIMIT 1', [$a])['is_override'] === 1);
$target = row($pdo, 'SELECT scheduled_start FROM schedules WHERE id = ?', [(int)$h['target_schedule_id']]);
check('… waiting family booking moved by 24h', strtotime($target['scheduled_start']) === strtotime(at(54)) + $buffer);

// 6. Finalizer confirms once only.
reset_fixtures($pdo);
$a = wake($pdo, 1, at(-2), at(72));
$reg = family($pdo, 'Finalizer');
$h = hold($pdo, $reg, 1, at(30), 24);
$holding = new HoldingAssignment($pdo, 1);
$first = $holding->runFinalizer();
check('finalizer leaves a wake 72h out alone', $first['finalized'] === 0 && $first['confirmed'] === 0, json_encode($first));
$pdo->prepare('UPDATE schedules SET scheduled_end = ? WHERE id = ?')->execute([at(40), $a]); // time passes: 40h left
$second = $holding->runFinalizer();
check('finalizer locks the wake and confirms the hold', $second['finalized'] === 1 && $second['confirmed'] === 1, json_encode($second));
$third = $holding->runFinalizer();
check('finalizer run again does nothing', $third['finalized'] === 0 && $third['confirmed'] === 0, json_encode($third));
check('exactly one booking was created for the family',
    (int)row($pdo, "SELECT COUNT(*) c FROM schedules WHERE registry_id = ? AND status IN ('pending', 'confirmed')", [$reg])['c'] === 1);
check('confirmation notification sent',
    (int)row($pdo, "SELECT COUNT(*) c FROM notifications WHERE message LIKE 'Confirmed na ang Room A para sa pamilya%'")['c'] === 1);
$wakeOnly = wake($pdo, 2, at(-2), at(10));
$holding->runFinalizer();
check('a wake nobody waits on is never locked', (int)row($pdo, 'SELECT end_finalized FROM schedules WHERE id = ?', [$wakeOnly])['end_finalized'] === 0);

// 7. A waiting family's slot is protected; holding room full → blocked.
reset_fixtures($pdo);
wake($pdo, 1, at(-2), at(72));
wake($pdo, 2, at(-2), at(60));
hold($pdo, family($pdo, 'First'), 1, at(30), 24);
$sameSlot = $chapel->decidePlacement(1, at(30), at(54))['hold'];
check('a second family cannot wait for the same slot', !$sameSlot['feasible'] && strpos((string)$sameSlot['message'], 'already waiting') !== false, (string)$sameSlot['message']);
check('the waiting family\'s slot blocks a direct booking',
    !in_array(1, array_map('intval', array_column($chapel->getAvailable(at(73), at(80)), 'id')), true));
try {
    hold($pdo, family($pdo, 'Second'), 2, at(30), 24);
    check('second family, only holding room in use → blocked', false, 'hold was created');
} catch (ChapelBookingException $e) {
    check('second family, only holding room in use → blocked', strpos($e->getMessage(), 'Walay bakanteng holding room') === 0, $e->getMessage());
}

// Transfer, cancel and the holding room never being bookable.
reset_fixtures($pdo);
$a = wake($pdo, 1, at(-2), at(30));
$h = hold($pdo, family($pdo, 'Transfer'), 1, at(0), 24, true);
$holding->markTransferred((int)$h['id']);
check('mark transferred → status transferred, checked in',
    row($pdo, 'SELECT status FROM holding_assignments WHERE id = ?', [(int)$h['id']])['status'] === 'transferred'
    && row($pdo, 'SELECT time_in FROM schedules WHERE id = ?', [(int)$h['target_schedule_id']])['time_in'] !== null);
$b = wake($pdo, 2, at(-2), at(30));
$h2 = hold($pdo, family($pdo, 'Cancel'), 2, at(0), 24, true);
$holding->cancel((int)$h2['id'], 'Family left');
check('cancel → booking released and the wake end unlocked',
    row($pdo, 'SELECT status FROM schedules WHERE id = ?', [(int)$h2['target_schedule_id']])['status'] === 'cancelled'
    && (int)row($pdo, 'SELECT end_finalized FROM schedules WHERE id = ?', [$b])['end_finalized'] === 0);
check('holding room is never offered as a chapel',
    !in_array(3, array_map('intval', array_column($chapel->getAvailable(at(100), at(124)), 'id')), true)
    && $chapel->countBookable() === 2);

echo $failures ? "\n{$failures} check(s) FAILED\n" : "\nAll holding room checks passed\n";
exit($failures ? 1 : 0);
