<?php
/**
 * Central billing schema. One billing account per case = one billing_transactions row per reservation.
 *
 *   billing_transactions       → the account (header). total_amount / amount_paid / balance /
 *                                payment_status stay trigger-maintained, as before.
 *   billing_transaction_items  → line items, now tagged with their source (pickup / registry /
 *                                schedule / manual) so each module upserts its own lines.
 *   billing_payments           → payments (unchanged, plus or_number).
 *   billing_audit_log          → who changed which item/payment, old → new.
 *
 * The item triggers are redefined so `subtotal` is the COUNTED amount: 0 for waived, pending
 * (e.g. an unresolved retrieval fee) and voided lines. Everything that already sums subtotal
 * (account totals, reports, dashboard) keeps working unchanged. The shown amount is quantity × unit_price.
 */
function ensureBillingSchema(PDO $pdo) {
    // Every step below is skipped once applied, so after the first run this issues no DDL
    // (DDL would implicitly commit a caller's open transaction). Call it before beginTransaction().
    $addColumns = static function ($table, array $columns) use ($pdo) {
        foreach ($columns as $column => $definition) {
            $exists = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC);
            if (!$exists) $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    };
    $hasIndex = static function ($table, $index) use ($pdo) {
        return (bool)$pdo->query("SHOW INDEX FROM `{$table}` WHERE Key_name = " . $pdo->quote($index))->fetch(PDO::FETCH_ASSOC);
    };

    $addColumns('billing_transactions', [
        'account_no'           => 'VARCHAR(30) NULL',
        'deceased_registry_id' => 'INT NULL',
        'account_status'       => "ENUM('open','partially_paid','paid','cancelled','void') NOT NULL DEFAULT 'open'",
        'needs_review'         => 'TINYINT(1) NOT NULL DEFAULT 0',
        'review_reason'        => 'VARCHAR(255) NULL',
        // Optional settle-by date; when NULL the due date comes from the stay/interment (includes/billing_due.php).
        'due_date'             => 'DATE NULL',
    ]);
    if (!$hasIndex('billing_transactions', 'uq_billing_account_no')) {
        $pdo->exec('ALTER TABLE billing_transactions ADD UNIQUE KEY uq_billing_account_no (account_no)');
    }
    if (!$hasIndex('billing_transactions', 'uq_billing_reservation')) {
        // One account per case. Fails loudly (instead of silently merging money) if duplicates exist.
        $dupes = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT reservation_id FROM billing_transactions
                                   WHERE reservation_id IS NOT NULL GROUP BY reservation_id HAVING COUNT(*) > 1) d")->fetchColumn();
        if ($dupes === 0) {
            $pdo->exec('ALTER TABLE billing_transactions ADD UNIQUE KEY uq_billing_reservation (reservation_id)');
        } else {
            error_log("ensureBillingSchema: {$dupes} reservation(s) have several billing accounts; resolve them before UNIQUE(reservation_id) can be added.");
        }
    }

    $addColumns('billing_transaction_items', [
        'source'        => "ENUM('pickup','registry','schedule','manual') NULL",
        'source_ref_id' => 'INT NULL',
        'item_type'     => "ENUM('retrieval_fee','service_package','chapel_days','chapel_excess','chapel_extension','equipment','custom_item','discount','adjustment') NULL",
        'line_key'      => "VARCHAR(64) NOT NULL DEFAULT ''",
        'is_waived'     => 'TINYINT(1) NOT NULL DEFAULT 0',
        'waived_reason' => 'VARCHAR(255) NULL',
        'is_pending'    => 'TINYINT(1) NOT NULL DEFAULT 0',
        'status'        => "ENUM('active','voided') NOT NULL DEFAULT 'active'",
        'void_reason'   => 'VARCHAR(255) NULL',
        'created_by'    => 'INT NULL',
        'updated_at'    => 'DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP',
    ]);
    if (!$hasIndex('billing_transaction_items', 'uq_billing_item_source')) {
        // Legacy (hand-entered) lines have NULL source, which UNIQUE allows any number of.
        $pdo->exec('ALTER TABLE billing_transaction_items
                    ADD UNIQUE KEY uq_billing_item_source (billing_transaction_id, source, source_ref_id, item_type, line_key)');
    }
    // Widen money columns for multi-day chapel totals (only once: DDL commits any open transaction).
    $priceType = $pdo->query("SHOW COLUMNS FROM billing_transaction_items LIKE 'unit_price'")->fetch(PDO::FETCH_ASSOC);
    if ($priceType && stripos((string)$priceType['Type'], 'decimal(12,2)') === false) {
        $pdo->exec('ALTER TABLE billing_transaction_items MODIFY unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00, MODIFY subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00');
    }

    $addColumns('billing_payments', ['or_number' => 'VARCHAR(50) NULL']);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS billing_audit_log (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            billing_transaction_id INT NOT NULL,
            item_id INT NULL,
            payment_id INT NULL,
            action VARCHAR(40) NOT NULL,
            old_values TEXT NULL,
            new_values TEXT NULL,
            reason VARCHAR(255) NULL,
            staff_id INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_billing_audit_account (billing_transaction_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Item triggers: subtotal counts only active, non-waived, non-pending lines. Recreated only
    // when the current definition is the old one (marker comment), so this runs once.
    $current = $pdo->query("SELECT ACTION_STATEMENT FROM information_schema.TRIGGERS
                            WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_item_before_insert'")->fetchColumn();
    if ($current === false || strpos((string)$current, 'counted-subtotal') === false) {
        $pdo->exec('DROP TRIGGER IF EXISTS trg_item_before_insert');
        $pdo->exec("CREATE TRIGGER trg_item_before_insert BEFORE INSERT ON billing_transaction_items FOR EACH ROW BEGIN
            /* counted-subtotal */
            IF NEW.inventory_item_id IS NOT NULL AND NEW.unit_price = 0 THEN
                SET NEW.unit_price = (SELECT unit_price FROM inventory_items WHERE id = NEW.inventory_item_id);
            END IF;
            SET NEW.subtotal = CASE WHEN NEW.status = 'active' AND NEW.is_waived = 0 AND NEW.is_pending = 0
                                    THEN NEW.quantity * NEW.unit_price ELSE 0 END;
        END");
        $pdo->exec('DROP TRIGGER IF EXISTS trg_item_before_update');
        $pdo->exec("CREATE TRIGGER trg_item_before_update BEFORE UPDATE ON billing_transaction_items FOR EACH ROW BEGIN
            /* counted-subtotal */
            SET NEW.subtotal = CASE WHEN NEW.status = 'active' AND NEW.is_waived = 0 AND NEW.is_pending = 0
                                    THEN NEW.quantity * NEW.unit_price ELSE 0 END;
        END");
    }
}
