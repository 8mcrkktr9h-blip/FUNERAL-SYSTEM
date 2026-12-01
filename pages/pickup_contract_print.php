<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../includes/pickup_contract_schema.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('reservations', 'print');

$pdo = Database::getInstance()->getConnection();
ensurePickupContractSchema($pdo);

$stmt = $pdo->prepare(reservationCardSelect() . " WHERE r.id = ? AND pc.id IS NOT NULL");
$stmt->execute([(int)($_GET['reservation_id'] ?? 0)]);
$c = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$c) {
    http_response_code(404);
    echo 'Pick-up contract not found.';
    exit;
}

function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES); }
function fmtDate($value) { return $value ? date('F j, Y · g:i A', strtotime($value)) : '—'; }

$feeLabels = ['pending' => 'Pending', 'charged' => 'Charged', 'waived' => 'Waived', 'none' => 'No fee'];
$contractNo = 'PC-' . str_pad((string)$c['contract_id'], 6, '0', STR_PAD_LEFT);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="../assets/images/funero.png">
<title>Pick-up Contract <?php echo e($contractNo); ?></title>
<style>
    :root { --green: #1F332E; --gold: #C9A227; --gold-ink: #8A6D0B; --ink: #1D1D1F; --muted: #6E6E73; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #F4F2EE; color: var(--ink);
           font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", Inter, system-ui, sans-serif; }
    .toolbar { max-width: 800px; margin: 24px auto 0; padding: 0 16px; display: flex; justify-content: flex-end; gap: 10px; }
    .toolbar button { height: 44px; padding: 0 20px; border-radius: 999px; border: none; font: inherit; font-size: 15px; font-weight: 600; cursor: pointer; }
    .btn-print { background: var(--green); color: #fff; }
    .btn-close { background: rgba(118,118,128,.12); color: var(--ink); }
    .sheet { max-width: 800px; margin: 16px auto 40px; background: #fff; border-radius: 20px; padding: 48px;
             box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04); }
    .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
            padding-bottom: 20px; border-bottom: 2px solid var(--gold); }
    .head h1 { margin: 0; font-size: 22px; letter-spacing: -0.01em; }
    .head p { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
    .no { text-align: right; font-size: 13px; color: var(--muted); }
    .no strong { display: block; font-size: 17px; color: var(--gold-ink); }
    h2 { margin: 28px 0 10px; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--gold-ink); }
    .res-card-grid { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 18px 24px; margin: 0;
                     padding: 18px 22px; border-radius: 14px; background: #FBFAF8; border: 1px solid #F0EDE7; }
    .res-card-grid-plain { margin-top: 12px; }
    .res-card-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
    .res-card-label { font-size: 11px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); white-space: nowrap; }
    .res-card-value { margin: 0; font-size: 15px; font-weight: 500; color: var(--ink); overflow-wrap: break-word; word-break: normal; }
    .res-card-nowrap { white-space: nowrap; }
    .res-card-empty { color: #8E8E93; }
    .res-card-fee { font-weight: 700; }
    .res-card-fee s { color: #8E8E93; font-weight: 500; }
    @media (max-width: 900px) { .res-card-grid { grid-template-columns: repeat(2, minmax(0,1fr)); } }
    @media print { .res-card-grid { grid-template-columns: repeat(3, minmax(0,1fr)); -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    .fee { margin-top: 20px; padding: 16px 20px; border-radius: 14px; background: var(--green); color: #fff;
           display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    .fee small { display: block; color: #E3C766; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; }
    .fee b { font-size: 24px; }
    .terms { white-space: pre-wrap; font-size: 13px; line-height: 1.6; padding: 16px 20px; border-radius: 12px; background: #FAF9F7; }
    .signs { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 32px; margin-top: 32px; }
    .sign img { display: block; height: 90px; max-width: 100%; object-fit: contain; }
    .sign .line { border-top: 1px solid var(--ink); padding-top: 6px; font-size: 13px; }
    .sign .line span { display: block; color: var(--muted); font-size: 12px; }
    .blank { height: 90px; }
    @media (max-width: 640px) { .sheet { padding: 24px; } .res-card-grid, .signs { grid-template-columns: 1fr; } }
    @media print {
        @page { size: A4; margin: 16mm; }
        body { background: #fff; }
        .toolbar { display: none; }
        .sheet { box-shadow: none; padding: 0; margin: 0; max-width: none; border-radius: 0; }
        .fee { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
</head>
<body>
<div class="toolbar">
    <button type="button" class="btn-close" onclick="window.close()">Close</button>
    <button type="button" class="btn-print" onclick="window.print()">Print</button>
</div>
<main class="sheet">
    <div class="head">
        <div>
            <h1>Pick-up &amp; Retrieval Contract</h1>
            <p><?php echo e(defined('APP_NAME') ? APP_NAME : 'San Guillermo Funeral Services'); ?> · St. Peter Chapel</p>
        </div>
        <div class="no"><strong><?php echo e($contractNo); ?></strong>Reservation #<?php echo (int)$c['id']; ?></div>
    </div>

    <h2>Details</h2>
    <?php renderReservationCardGrid($c); ?>

    <div class="fee">
        <div><small>Retrieval fee</small>Charged only if services are cancelled after pick-up</div>
        <b><?php echo e(formatPeso($c['retrieval_fee'])); ?></b>
    </div>
    <dl class="res-card-grid res-card-grid-plain">
        <div class="res-card-field"><dt class="res-card-label">Fee status</dt><dd class="res-card-value"><?php echo e($feeLabels[$c['fee_status']] ?? $c['fee_status']); ?></dd></div>
        <div class="res-card-field"><dt class="res-card-label">Fee note</dt><dd class="res-card-value<?php echo $c['fee_note'] ? '' : ' res-card-empty'; ?>"><?php echo $c['fee_note'] ? e($c['fee_note']) : '—'; ?></dd></div>
        <div class="res-card-field"><dt class="res-card-label">Picked up</dt><dd class="res-card-value"><?php echo (int)$c['picked_up'] ? 'Yes' : 'Not yet'; ?></dd></div>
    </dl>

    <?php if ($c['base_fee'] !== null): // contracts signed before mileage pricing have no breakdown
        $effectiveKm = round((float)$c['distance_km'] * ((int)$c['round_trip'] ? 2 : 1), 2);
        $includedKm = (float)($c['included_km'] ?? 0);
        // From the fee computed at signing, so contracts made under an older rounding rule still add up.
        $excessCharge = max(0, round((float)$c['computed_fee'] - (float)$c['base_fee'], 2));
        $excessKm = (float)$c['rate_per_km'] > 0 ? round($excessCharge / (float)$c['rate_per_km'], 2) : 0; ?>
    <h2>Fee breakdown</h2>
    <dl class="res-card-grid res-card-grid-plain">
        <div class="res-card-field"><dt class="res-card-label">Distance</dt><dd class="res-card-value"><?php echo e(number_format((float)$c['distance_km'], 2)); ?> km<?php echo (int)$c['round_trip'] ? e(' × 2 (round trip) = ' . number_format($effectiveKm, 2) . ' km') : ''; ?></dd></div>
        <div class="res-card-field"><dt class="res-card-label">Flat fee</dt><dd class="res-card-value"><?php echo e(formatPeso($c['base_fee'])); ?> <span class="res-card-empty">(first <?php echo e(number_format($includedKm, 2)); ?> km)</span></dd></div>
        <div class="res-card-field"><dt class="res-card-label">Excess km</dt><dd class="res-card-value"><?php echo e(number_format($excessKm, 2)); ?> km × <?php echo e(formatPeso($c['rate_per_km'])); ?></dd></div>
        <div class="res-card-field"><dt class="res-card-label">Excess charge</dt><dd class="res-card-value"><?php echo e(formatPeso($excessCharge)); ?></dd></div>
        <div class="res-card-field"><dt class="res-card-label">Minimum charge</dt><dd class="res-card-value<?php echo (float)$c['min_charge'] > 0 ? '' : ' res-card-empty'; ?>"><?php echo (float)$c['min_charge'] > 0 ? e(formatPeso($c['min_charge'])) : 'None'; ?></dd></div>
        <div class="res-card-field"><dt class="res-card-label">Computed total</dt><dd class="res-card-value res-card-fee"><?php echo e(formatPeso($c['computed_fee'])); ?></dd></div>
        <?php if ((int)$c['fee_overridden']): ?>
        <div class="res-card-field"><dt class="res-card-label">Amount charged</dt><dd class="res-card-value res-card-fee"><?php echo e(formatPeso($c['retrieval_fee'])); ?> <span class="res-card-empty">(set by staff)</span></dd></div>
        <?php endif; ?>
    </dl>
    <?php endif; ?>

    <h2>Terms (as signed)</h2>
    <div class="terms"><?php echo e($c['terms_snapshot']); ?></div>

    <div class="signs">
        <div class="sign">
            <img src="../<?php echo e($c['signature_path']); ?>" alt="Informant signature">
            <div class="line"><?php echo e($c['family_name']); ?><span>Informant · signed <?php echo e(fmtDate($c['agreed_at'])); ?></span></div>
        </div>
        <div class="sign">
            <div class="blank"></div>
            <div class="line"><?php echo e($c['witness_name'] ?: '—'); ?><span>Staff in charge (witness)</span></div>
        </div>
    </div>
</main>
</body>
</html>
