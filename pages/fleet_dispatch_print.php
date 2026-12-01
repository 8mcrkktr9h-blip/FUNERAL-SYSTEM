<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/FleetSchedule.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
if (!fleetCan($user, 'view_all')) {
    header('Location: fleet_schedule.php');
    exit;
}
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('fleet_schedule', 'print');

$pdo = Database::getInstance()->getConnection();
ensureFleetSchema($pdo);
$sheet = (new FleetSchedule($pdo, (int)$_SESSION['user_id']))->dispatchSheet($_GET['date'] ?? date('Y-m-d', strtotime('+1 day')));
$group = ($_GET['group'] ?? 'vehicle') === 'driver' ? 'driver' : 'vehicle';
$groups = $group === 'driver' ? $sheet['by_driver'] : $sheet['by_vehicle'];

function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="../assets/images/funero.png">
<title>Dispatch Sheet <?php echo e(date('M j, Y', strtotime($sheet['date']))); ?></title>
<style>
    :root { --green: #1F332E; --gold: #C9A227; --gold-ink: #8A6D0B; --ink: #1D1D1F; --muted: #6E6E73; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #F4F2EE; color: var(--ink);
           font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", Inter, system-ui, sans-serif; }
    .toolbar { max-width: 1000px; margin: 24px auto 0; padding: 0 16px; display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: 10px; }
    .toolbar form { display: flex; flex-wrap: wrap; gap: 8px; margin-right: auto; }
    .toolbar input, .toolbar select { height: 40px; border: none; border-radius: 10px; padding: 0 12px; background: rgba(118,118,128,.12); font: inherit; font-size: 14px; }
    .toolbar button { height: 40px; padding: 0 18px; border-radius: 999px; border: none; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
    .btn-print { background: var(--green); color: #fff; }
    .btn-close { background: rgba(118,118,128,.12); color: var(--ink); }
    .sheet { max-width: 1000px; margin: 16px auto 40px; background: #fff; border-radius: 20px; padding: 40px;
             box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04); }
    .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 16px; border-bottom: 2px solid var(--gold); }
    .head h1 { margin: 0; font-size: 22px; }
    .head p { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
    .no { text-align: right; font-size: 13px; color: var(--muted); }
    .no strong { display: block; font-size: 17px; color: var(--gold-ink); }
    h2 { margin: 26px 0 8px; font-size: 13px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--gold-ink); }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th { text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); padding: 6px 8px; border-bottom: 1px solid #E5E3DE; }
    td { padding: 8px; border-bottom: 1px solid #F0EDE7; vertical-align: top; }
    td small { color: var(--muted); display: block; }
    ol { margin: 0; padding-left: 16px; }
    .type { font-weight: 700; }
    .type-pickup { color: #0F8B80; }
    .type-burial { color: #6E46AE; }
    .warn { margin-top: 20px; padding: 12px 16px; border-radius: 12px; background: #FDEDEC; color: #A1261B; font-size: 13px; }
    .warn ul { margin: 6px 0 0; padding-left: 18px; }
    .empty { padding: 30px; text-align: center; color: var(--muted); }
    .sign { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 40px; font-size: 12px; color: var(--muted); }
    .sign div { border-top: 1px solid var(--ink); padding-top: 6px; }
    @media (max-width: 700px) { .sheet { padding: 20px; } .sign { grid-template-columns: 1fr; } table { font-size: 12px; } }
    @media print {
        body { background: #fff; }
        .toolbar { display: none; }
        .sheet { box-shadow: none; margin: 0; max-width: none; padding: 0; border-radius: 0; }
        tr { break-inside: avoid; }
    }
</style>
</head>
<body>
<div class="toolbar">
    <form method="get">
        <input type="date" name="date" value="<?php echo e($sheet['date']); ?>" aria-label="Date">
        <select name="group" aria-label="Group by">
            <option value="vehicle" <?php echo $group === 'vehicle' ? 'selected' : ''; ?>>By vehicle</option>
            <option value="driver" <?php echo $group === 'driver' ? 'selected' : ''; ?>>By driver</option>
        </select>
        <button type="submit" class="btn-close">Show</button>
    </form>
    <button type="button" class="btn-close" onclick="window.close()">Close</button>
    <button type="button" class="btn-print" onclick="window.print()">Print</button>
</div>

<div class="sheet">
    <div class="head">
        <div>
            <h1>San Guillermo Funeral Services</h1>
            <p>St. Peter Chapel · Daily dispatch sheet</p>
        </div>
        <div class="no">
            <strong><?php echo e(date('l, F j, Y', strtotime($sheet['date']))); ?></strong>
            <?php echo count($sheet['trips']); ?> trip<?php echo count($sheet['trips']) === 1 ? '' : 's'; ?> · printed <?php echo e(date('M j, Y g:i A')); ?>
        </div>
    </div>

    <?php if ($sheet['conflicts']): ?>
        <div class="warn"><strong>Resolve before dispatch:</strong>
            <ul><?php foreach ($sheet['conflicts'] as $c): ?><li><?php echo e($c['trip_code'] . ' — ' . $c['message']); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if (!$sheet['trips']): ?>
        <div class="empty">No trips scheduled for this day.</div>
    <?php endif; ?>

    <?php foreach ($groups as $name => $trips): ?>
        <h2><?php echo e($name); ?></h2>
        <table>
            <thead>
                <tr>
                    <th style="width:110px">Time</th>
                    <th>Trip</th>
                    <th>Deceased</th>
                    <th>Route</th>
                    <th><?php echo $group === 'driver' ? 'Vehicle' : 'Driver'; ?> &amp; crew</th>
                    <th style="width:90px">Odometer out</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($trips as $t): ?>
                <tr>
                    <td><strong><?php echo e(fleetTime($t['scheduled_start'])); ?></strong><small>to <?php echo e(fleetTime($t['scheduled_end'])); ?></small></td>
                    <td><span class="type type-<?php echo e($t['trip_type']); ?>"><?php echo e(FLEET_TRIP_TYPES[$t['trip_type']]); ?></span>
                        <small><?php echo e($t['trip_code']); ?> · <?php echo e(FLEET_TRIP_STATUS[$t['status']]); ?></small></td>
                    <td><?php echo e($t['deceased_name'] ?: '—'); ?><?php if ($t['contract_number']): ?><small><?php echo e($t['contract_number']); ?></small><?php endif; ?></td>
                    <td>
                        <?php if ($t['stops']): ?>
                            <ol><?php foreach ($t['stops'] as $s): ?><li><?php echo e((FLEET_STOP_TYPES[$s['stop_type']] ?? $s['stop_type']) . ': ' . $s['location']); ?><?php if ($s['planned_time']): ?> · <?php echo e(fleetTime($s['planned_time'])); ?><?php endif; ?></li><?php endforeach; ?></ol>
                        <?php else: ?>
                            <?php echo e($t['origin']); ?> → <?php echo e($t['destination']); ?>
                        <?php endif; ?>
                        <?php if ($t['cemetery_name']): ?><small>Cemetery: <?php echo e($t['cemetery_name']); ?></small><?php endif; ?>
                    </td>
                    <td>
                        <?php echo e($group === 'driver'
                            ? ($t['vehicle_name'] ? $t['vehicle_name'] . ' (' . $t['plate_number'] . ')' : 'No vehicle')
                            : ($t['driver_name'] ?: 'No driver')); ?>
                        <?php foreach ($t['crew'] as $c): if ($c['crew_role'] === 'driver') continue; ?>
                            <small><?php echo e($c['full_name'] . ' · ' . (FLEET_CREW_ROLES[$c['crew_role']] ?? $c['crew_role'])); ?></small>
                        <?php endforeach; ?>
                    </td>
                    <td></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>

    <div class="sign">
        <div>Prepared by</div>
        <div>Dispatcher</div>
        <div>Head Manager</div>
    </div>
</div>
</body>
</html>
