<?php
/**
 * One-time migration to central billing (safe to run any number of times):
 *   php tools/migrate_billing_accounts.php            → dry run (reports what it would do, rolls back)
 *   php tools/migrate_billing_accounts.php --apply    → apply
 *
 * 1. Every reservation gets its case account (existing bills are reused, never duplicated).
 * 2. Pick-up contracts post their retrieval-fee line by fee status. A legacy hand-entered
 *    "Retrieval Fee" line on the account is adopted as that line instead of adding a second one.
 * 3. Registry records post their package / chapel / equipment / custom-item lines — EXCEPT on accounts
 *    that already hold hand-entered (legacy) lines or payments: those are flagged "needs review" so
 *    staff reconcile them, instead of risking charging the same package twice.
 * 4. Every account is recalculated (totals, balance, status).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this from the command line.');
}
date_default_timezone_set('Asia/Manila');
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../classes/BillingService.php';
require_once __DIR__ . '/../includes/pickup_contract_schema.php';
require_once __DIR__ . '/../sql/create_deceased_custom_items_table.php';
require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';

$apply = in_array('--apply', $argv, true);
$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Schema first (DDL can't run inside the migration transaction).
ensureBillingSchema($pdo);
ensurePickupContractSchema($pdo);
ensureDeceasedCustomItemsTable($pdo);
ensureDeceasedServiceEquipmentTable($pdo);

$billing = new BillingService($pdo, null);
$log = static function ($msg) { echo $msg, PHP_EOL; };
$stats = ['accounts' => 0, 'pickup_lines' => 0, 'adopted' => 0, 'registry_synced' => 0, 'flagged' => 0, 'mismatch' => 0];

$hasLegacy = static function ($accountId) use ($pdo) {
    $stmt = $pdo->prepare("SELECT
            (SELECT COUNT(*) FROM billing_transaction_items WHERE billing_transaction_id = ? AND source IS NULL) AS legacy_lines,
            (SELECT COUNT(*) FROM billing_payments WHERE billing_transaction_id = ?) AS payments,
            (SELECT COUNT(*) FROM billing_transaction_items WHERE billing_transaction_id = ? AND source = 'registry') AS registry_lines");
    $stmt->execute([$accountId, $accountId, $accountId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
};

$pdo->beginTransaction();
try {
    // 1. Accounts for every reservation.
    foreach ($pdo->query('SELECT id FROM reservations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $reservationId) {
        $before = $billing->findAccountIdByReservation($reservationId);
        $billing->getOrCreateAccount($reservationId);
        if (!$before) $stats['accounts']++;
    }

    // 2. Retrieval-fee lines from pick-up contracts.
    foreach ($pdo->query('SELECT pc.*, r.id AS res_id FROM pickup_contracts pc JOIN reservations r ON r.id = pc.reservation_id')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $accountId = $billing->getOrCreateAccount((int)$c['reservation_id']);
        // Adopt a legacy "Retrieval Fee" line (created by the earlier cancel flow) as this contract's line.
        $adopt = $pdo->prepare("UPDATE billing_transaction_items
            SET source = 'pickup', source_ref_id = ?, item_type = 'retrieval_fee', line_key = ''
            WHERE billing_transaction_id = ? AND source IS NULL AND description = 'Retrieval Fee'
              AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM billing_transaction_items
                              WHERE billing_transaction_id = ? AND source = 'pickup' AND item_type = 'retrieval_fee') x)
            LIMIT 1");
        $adopt->execute([(int)$c['id'], $accountId, $accountId]);
        if ($adopt->rowCount()) $stats['adopted']++;

        switch ($c['fee_status']) {
            case 'charged': $billing->onPickupCharged((int)$c['reservation_id'], (int)$c['id'], (float)$c['retrieval_fee']); break;
            case 'none':    $billing->onPickupCancelledNoFee((int)$c['reservation_id'], (int)$c['id']); break;
            case 'waived':  $billing->onPickupWaived((int)$c['reservation_id'], (int)$c['id'], (float)$c['retrieval_fee'], $c['registry_id'] ?: null); break;
            default:        $billing->onPickupContractCreated((int)$c['reservation_id'], (int)$c['id'], (float)$c['retrieval_fee']);
        }
        $pdo->prepare('UPDATE pickup_contracts SET billing_id = ? WHERE id = ? AND billing_id IS NULL')->execute([$accountId, (int)$c['id']]);
        $stats['pickup_lines']++;
    }

    // 3. Registry charges.
    foreach ($pdo->query('SELECT id, reservation_id, first_name, last_name FROM deceased_registry ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $accountId = $billing->getOrCreateAccount((int)$r['reservation_id'] ?: null, (int)$r['id']);
        $state = $hasLegacy($accountId);
        $name = trim($r['first_name'] . ' ' . $r['last_name']);
        if ((int)$state['registry_lines'] === 0 && ((int)$state['legacy_lines'] > 0 || (int)$state['payments'] > 0)) {
            $billing->flagForReview($accountId, 'Migrated: this account already had hand-entered charges/payments; registry charges were not auto-posted. Reconcile, then re-save the registry record.');
            $log("  review  #{$r['id']} {$name}: account {$accountId} has legacy lines/payments — flagged, not posted");
            $stats['flagged']++;
            continue;
        }
        $result = $billing->syncRegistryCharges((int)$r['id']);
        $stats['registry_synced']++;
        if (abs($result['total'] - $result['contract_price']) > 0.009) {
            $stats['mismatch']++;
            $log(sprintf('  mismatch #%d %s: lines %s vs record final total %s (flagged)', $r['id'], $name,
                BillingService::peso($result['total']), BillingService::peso($result['contract_price'])));
        }
    }

    // 4. Recalculate every account.
    foreach ($pdo->query('SELECT id FROM billing_transactions')->fetchAll(PDO::FETCH_COLUMN) as $accountId) {
        $billing->recalculate((int)$accountId);
    }

    if ($apply) {
        $pdo->commit();
        $log('APPLIED.');
    } else {
        $pdo->rollBack();
        $log('DRY RUN (nothing saved). Re-run with --apply to save.');
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $log('FAILED, nothing saved: ' . $e->getMessage());
    exit(1);
}
foreach ($stats as $k => $v) $log(str_pad($k, 16) . $v);
