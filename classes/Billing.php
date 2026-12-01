<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Notification.php';

/**
 * Billing.php
 * Billing and Payment Management module.
 *
 * billing_transactions.amount_paid / balance / payment_status are kept
 * in sync automatically by database triggers whenever a row in
 * billing_payments is inserted, updated, or deleted — see
 * sql/migration_billing_payment.sql.
 */
class Billing {
    private $pdo;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
        $this->ensureReceiptSignatureTable();
    }

    private function ensureReceiptSignatureTable() {
        try {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS billing_payment_signatures (
                    billing_payment_id INT(11) NOT NULL PRIMARY KEY,
                    customer_signature_data MEDIUMTEXT DEFAULT NULL,
                    customer_signer_name VARCHAR(150) DEFAULT NULL,
                    customer_signed_at DATETIME DEFAULT NULL,
                    authorized_signature_data MEDIUMTEXT DEFAULT NULL,
                    authorized_signer_name VARCHAR(150) DEFAULT NULL,
                    authorized_staff_id INT(11) DEFAULT NULL,
                    authorized_signed_at DATETIME DEFAULT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    CONSTRAINT fk_billing_payment_signature_payment
                        FOREIGN KEY (billing_payment_id) REFERENCES billing_payments(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (Throwable $e) {
            error_log('Billing::ensureReceiptSignatureTable error: ' . $e->getMessage());
        }
    }

    // ── Automatic Statement of Account (SOA) generation ─────────────────────

    /**
     * Create a new SOA with itemized charges. Optional $initialPayment
     * records a first installment (e.g. a downpayment) via recordPayment()
     * so the installment history stays accurate from day one.
     */
    public function create($data, $items, $initialPayment = null) {
        try {
            if (!empty($data['reservation_id'])) {
                $existingStmt = $this->pdo->prepare("SELECT id FROM billing_transactions WHERE reservation_id = ? ORDER BY id ASC LIMIT 1");
                $existingStmt->execute([(int)$data['reservation_id']]);
                $existingId = (int)$existingStmt->fetchColumn();

                if ($existingId > 0) {
                    $this->pdo->beginTransaction();
                    $this->appendItems($existingId, $items);
                    $this->pdo->prepare("UPDATE billing_transactions SET payor_name = ?, payor_tin = ?, discount_amount = ?, discount_reason = ?, notes = ? WHERE id = ?")
                        ->execute([
                            $data['payor_name'],
                            $data['payor_tin'] ?: null,
                            $data['discount_amount'] ?? 0,
                            $data['discount_reason'] ?? null,
                            $data['notes'] ?? null,
                            $existingId
                        ]);
                    $this->pdo->commit();

                    if ($initialPayment && (float)$initialPayment > 0) {
                        $this->recordPayment($existingId, (float)$initialPayment, $data['payment_method'] ?? 'Cash',
                            $data['reference_number'] ?? null, $data['processed_by'] ?? null, 'Payment recorded while updating account');
                    }
                    return $existingId;
                }
            }

            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                INSERT INTO billing_transactions
                    (reservation_id, payor_name, payor_tin, discount_amount, discount_reason,
                     payment_method, amount_paid, reference_number, processed_by, notes)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?)
            ");
            $stmt->execute([
                $data['reservation_id'] ?: null,
                $data['payor_name'],
                $data['payor_tin'] ?: null,
                $data['discount_amount'] ?? 0,
                $data['discount_reason'] ?? null,
                $data['payment_method'] ?? 'Cash',
                $data['reference_number'] ?? null,
                $data['processed_by'] ?: null,
                $data['notes'] ?? null
            ]);
            $billingId = (int)$this->pdo->lastInsertId();

            $this->appendItems($billingId, $items);

            $this->pdo->commit();

            if ($initialPayment && (float)$initialPayment > 0) {
                $this->recordPayment($billingId, (float)$initialPayment, $data['payment_method'] ?? 'Cash',
                    $data['reference_number'] ?? null, $data['processed_by'] ?? null, 'Initial payment at SOA creation');
            }

            return $billingId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Billing::create error: ' . $e->getMessage());
            return false;
        }
    }

    private function appendItems($billingId, $items) {
        foreach ($items as $item) {
            $qty = max(1, (int)($item['qty'] ?? 1));
            $price = (float)($item['price'] ?? 0);
            $desc = trim($item['description'] ?? '');

            if (($item['type'] ?? '') !== 'inventory' && $desc !== '') {
                $duplicate = $this->pdo->prepare("SELECT id FROM billing_transaction_items WHERE billing_transaction_id = ? AND description = ? AND quantity = ? AND unit_price = ? LIMIT 1");
                $duplicate->execute([$billingId, $desc, $qty, $price]);
                if ($duplicate->fetchColumn()) continue;
            }

            if (($item['type'] ?? '') === 'inventory' && !empty($item['ref_id'])) {
                $ins = $this->pdo->prepare("INSERT INTO billing_transaction_items (billing_transaction_id, inventory_item_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
                $ins->execute([$billingId, (int)$item['ref_id'], $qty, $price]);
            } elseif ($desc !== '') {
                $ins = $this->pdo->prepare("INSERT INTO billing_transaction_items (billing_transaction_id, description, quantity, unit_price) VALUES (?, ?, ?, ?)");
                $ins->execute([$billingId, $desc, $qty, $price]);
            }
        }
    }

    public function getById($id) {
        $stmt = $this->pdo->prepare("
            SELECT bt.*, r.deceased_name, r.family_name, r.reservation_date
            FROM billing_transactions bt
            LEFT JOIN reservations r ON r.id = bt.reservation_id
            WHERE bt.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getAll() {
        return $this->pdo->query("
            SELECT bt.*, r.deceased_name, r.family_name
            FROM billing_transactions bt
            LEFT JOIN reservations r ON bt.reservation_id = r.id
            ORDER BY bt.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Itemized Billing Summary ──────────────────────────────────────────

    /** Full SOA detail: header + line items + payment history, for viewing/printing. */
    public function getItemizedSummary($id) {
        $transaction = $this->getById($id);
        if (!$transaction) return null;

        $stmt = $this->pdo->prepare("
            SELECT bti.*, i.item_name AS inventory_name
            FROM billing_transaction_items bti
            LEFT JOIN inventory_items i ON i.id = bti.inventory_item_id
            WHERE bti.billing_transaction_id = ?
            ORDER BY bti.id ASC
        ");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'transaction' => $transaction,
            'items' => $items,
            'payments' => $this->getPayments($id),
        ];
    }

    public function addItem($billingId, $type, $refId, $description, $qty, $price) {
        try {
            $qty = max(1, (int)$qty);
            $price = (float)$price;
            if ($type === 'inventory' && $refId) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO billing_transaction_items (billing_transaction_id, inventory_item_id, quantity, unit_price)
                    VALUES (?, ?, ?, ?)
                ");
                return $stmt->execute([$billingId, (int)$refId, $qty, $price]);
            }
            $desc = trim($description ?? '');
            if ($desc === '') return false;
            $stmt = $this->pdo->prepare("
                INSERT INTO billing_transaction_items (billing_transaction_id, description, quantity, unit_price)
                VALUES (?, ?, ?, ?)
            ");
            return $stmt->execute([$billingId, $desc, $qty, $price]);
        } catch (Throwable $e) {
            error_log('Billing::addItem error: ' . $e->getMessage());
            return false;
        }
    }

    // ── Automatic discounting ────────────────────────────────────────────

    public function applyDiscount($billingId, $amount, $reason = null) {
        try {
            $stmt = $this->pdo->prepare("UPDATE billing_transactions SET discount_amount = ?, discount_reason = ? WHERE id = ?");
            return $stmt->execute([max(0, (float)$amount), $reason, $billingId]);
        } catch (Throwable $e) {
            error_log('Billing::applyDiscount error: ' . $e->getMessage());
            return false;
        }
    }

    // ── Installment Payment Tracking ─────────────────────────────────────

    /**
     * Record cash, bank transfer, installment, or other payment transactions,
     * each with its own date/time. billing_transactions.amount_paid,
     * balance, and payment_status update automatically via DB triggers.
     */
    public function recordPayment($billingId, $amount, $method, $referenceNumber = null, $staffId = null, $notes = null, $orNumber = null) {
        $amount = (float)$amount;
        if ($amount <= 0) return ['success' => false, 'message' => 'Payment amount must be greater than zero'];

        $transaction = $this->getById($billingId);
        if (!$transaction) return ['success' => false, 'message' => 'Billing transaction not found'];

        try {
            // Locked, audited and balance-checked in the central service.
            require_once __DIR__ . '/BillingService.php';
            (new BillingService($this->pdo, $staffId))->addPayment($billingId, $amount, $method, $referenceNumber, $orNumber, $notes);
            $ok = true;

            if ($ok) {
                $updated = $this->getById($billingId);
                if ((float)$updated['balance'] <= 0.01) {
                    try {
                        $notification = new Notification();
                        $notification->notifyOptedInStaff('billing', 'Fully paid: ' . ($updated['deceased_name'] ?? $updated['payor_name']),
                            'SOA-' . str_pad($billingId, 6, '0', STR_PAD_LEFT) . ' has been fully settled.');
                    } catch (Throwable $e) { /* skip */ }
                }
            }
            return ['success' => (bool)$ok, 'message' => $ok ? 'Payment recorded' : 'Failed to record payment'];
        } catch (InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage()]; // e.g. exceeds the remaining balance
        } catch (Throwable $e) {
            error_log('Billing::recordPayment error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Server error while recording payment'];
        }
    }

    public function getPayments($billingId) {
        $stmt = $this->pdo->prepare("
            SELECT bp.*, s.full_name AS staff_name,
                   sig.customer_signature_data, sig.customer_signer_name, sig.customer_signed_at,
                   sig.authorized_signature_data, sig.authorized_signer_name, sig.authorized_signed_at
            FROM billing_payments bp
            LEFT JOIN staff s ON s.id = bp.staff_id
            LEFT JOIN billing_payment_signatures sig ON sig.billing_payment_id = bp.id
            WHERE bp.billing_transaction_id = ?
            ORDER BY bp.paid_at ASC, bp.id ASC
        ");
        $stmt->execute([$billingId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function savePaymentSignature($billingId, $paymentId, $signerType, $signatureData, $signerName, $staffId) {
        if (!in_array($signerType, ['customer', 'authorized'], true)) {
            return ['success' => false, 'message' => 'Choose a valid signer type.'];
        }

        $signatureData = trim((string)$signatureData);
        if (strlen($signatureData) > 1500000
            || !preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $signatureData, $matches)) {
            return ['success' => false, 'message' => 'The signature image is invalid or too large.'];
        }
        $signatureBytes = base64_decode($matches[1], true);
        if ($signatureBytes === false || substr($signatureBytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return ['success' => false, 'message' => 'The signature image could not be verified.'];
        }

        $signerName = trim((string)$signerName);
        if ($signerName === '' || strlen($signerName) > 150) {
            return ['success' => false, 'message' => 'Enter the signer name before saving.'];
        }

        try {
            $paymentStmt = $this->pdo->prepare("SELECT id FROM billing_payments WHERE id = ? AND billing_transaction_id = ? LIMIT 1");
            $paymentStmt->execute([(int)$paymentId, (int)$billingId]);
            if (!$paymentStmt->fetchColumn()) {
                return ['success' => false, 'message' => 'Payment record not found for this account.'];
            }

            if ($signerType === 'customer') {
                $stmt = $this->pdo->prepare("
                    INSERT INTO billing_payment_signatures
                        (billing_payment_id, customer_signature_data, customer_signer_name, customer_signed_at)
                    VALUES (?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE
                        customer_signature_data = VALUES(customer_signature_data),
                        customer_signer_name = VALUES(customer_signer_name),
                        customer_signed_at = NOW()
                ");
                $stmt->execute([(int)$paymentId, $signatureData, $signerName]);
            } else {
                $stmt = $this->pdo->prepare("
                    INSERT INTO billing_payment_signatures
                        (billing_payment_id, authorized_signature_data, authorized_signer_name, authorized_staff_id, authorized_signed_at)
                    VALUES (?, ?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE
                        authorized_signature_data = VALUES(authorized_signature_data),
                        authorized_signer_name = VALUES(authorized_signer_name),
                        authorized_staff_id = VALUES(authorized_staff_id),
                        authorized_signed_at = NOW()
                ");
                $stmt->execute([(int)$paymentId, $signatureData, $signerName, (int)$staffId]);
            }

            return ['success' => true, 'message' => 'Signature saved to this receipt.'];
        } catch (Throwable $e) {
            error_log('Billing::savePaymentSignature error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to save the receipt signature.'];
        }
    }

    // ── Unpaid Balance Monitoring ─────────────────────────────────────────

    /** An account (alias bt) counts only while its deceased registry record exists. */
    const LINKED_TO_REGISTRY = "EXISTS (SELECT 1 FROM deceased_registry dr_link
        WHERE dr_link.id = bt.deceased_registry_id
           OR (bt.reservation_id IS NOT NULL AND dr_link.reservation_id = bt.reservation_id))";

    /** Outstanding accounts, most overdue (oldest) first. */
    public function getUnpaidAccounts() {
        return $this->pdo->query("
            SELECT bt.*, r.deceased_name, r.family_name
            FROM billing_transactions bt
            LEFT JOIN reservations r ON r.id = bt.reservation_id
            WHERE bt.balance > 0 AND " . self::LINKED_TO_REGISTRY . "
            ORDER BY bt.created_at ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Dashboard-only totals for clients currently in service workflow. */
    public function getActiveDashboardTotals() {
        $stmt = $this->pdo->query("
            SELECT
                COALESCE(SUM(bt.total_amount - bt.discount_amount), 0) AS total_billed,
                COALESCE(SUM(bt.amount_paid), 0) AS total_collected,
                COALESCE(SUM(bt.balance), 0) AS total_unpaid,
                COALESCE(SUM(CASE WHEN bt.balance > 0 THEN 1 ELSE 0 END), 0) AS unpaid_accounts
            FROM billing_transactions bt
            INNER JOIN reservations r ON r.id = bt.reservation_id
            WHERE r.status IN ('pending', 'confirmed') AND " . self::LINKED_TO_REGISTRY . "
        ");
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [
            'total_billed' => 0,
            'total_collected' => 0,
            'total_unpaid' => 0,
            'unpaid_accounts' => 0
        ];
    }

    /** Dashboard-only unpaid accounts for active clients. */
    public function getActiveUnpaidAccounts() {
        $stmt = $this->pdo->query("
            SELECT bt.*, r.deceased_name, r.family_name
            FROM billing_transactions bt
            INNER JOIN reservations r ON r.id = bt.reservation_id
            WHERE bt.balance > 0
              AND r.status IN ('pending', 'confirmed')
              AND " . self::LINKED_TO_REGISTRY . "
            ORDER BY bt.created_at ASC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Chapel time-in / scheduled-end based billing accuracy ────────────

    /**
     * Pull actual chapel usage (time_in → scheduled_end, extended flag) for a
     * reservation's schedule so staff can add an accurate usage charge
     * line item, reflecting any approved schedule changes.
     */
    public function getChapelUsage($reservationId) {
        $stmt = $this->pdo->prepare("
            SELECT s.*, c.name AS chapel_name
            FROM schedules s
            LEFT JOIN chapels c ON c.id = s.chapel_id
            WHERE s.reservation_id = ?
            ORDER BY s.date DESC
            LIMIT 1
        ");
        $stmt->execute([$reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;

        $hours = null;
        if (!empty($row['time_in']) && !empty($row['scheduled_end'])) {
            $hours = round((strtotime($row['scheduled_end']) - strtotime($row['time_in'])) / 3600, 1);
        }
        $row['duration_hours'] = $hours;
        return $row;
    }

    // ── Billing and Collection Reports ───────────────────────────────────

    /**
     * Daily/weekly/monthly summary of billed amounts, collected payments,
     * and unpaid balances within a date range.
     */
    public function getCollectionsReport($startDate = null, $endDate = null, $groupBy = 'day') {
        $startDate = $startDate ?: date('Y-m-d', strtotime('-30 days'));
        $endDate = $endDate ?: date('Y-m-d');

        $format = [
            'day' => '%Y-%m-%d',
            'week' => '%x-W%v',
            'month' => '%Y-%m',
            'year' => '%Y',
        ][$groupBy] ?? '%Y-%m-%d';

        $linked = self::LINKED_TO_REGISTRY;
        $billedStmt = $this->pdo->prepare("
            SELECT DATE_FORMAT(bt.created_at, ?) AS period, COALESCE(SUM(bt.total_amount - bt.discount_amount), 0) AS billed
            FROM billing_transactions bt
            WHERE DATE(bt.created_at) BETWEEN ? AND ? AND $linked
            GROUP BY period ORDER BY period ASC
        ");
        $billedStmt->execute([$format, $startDate, $endDate]);
        $billed = $billedStmt->fetchAll(PDO::FETCH_ASSOC);

        $collectedStmt = $this->pdo->prepare("
            SELECT DATE_FORMAT(bp.paid_at, ?) AS period, COALESCE(SUM(bp.amount), 0) AS collected
            FROM billing_payments bp
            JOIN billing_transactions bt ON bt.id = bp.billing_transaction_id
            WHERE DATE(bp.paid_at) BETWEEN ? AND ? AND $linked
            GROUP BY period ORDER BY period ASC
        ");
        $collectedStmt->execute([$format, $startDate, $endDate]);
        $collected = $collectedStmt->fetchAll(PDO::FETCH_ASSOC);

        $totalsStmt = $this->pdo->prepare("
            SELECT
                COALESCE((
                    SELECT SUM(bt.total_amount - bt.discount_amount)
                    FROM billing_transactions bt
                    WHERE DATE(bt.created_at) BETWEEN ? AND ? AND $linked
                ), 0) AS total_billed,
                COALESCE((
                    SELECT SUM(bp.amount)
                    FROM billing_payments bp
                    JOIN billing_transactions bt ON bt.id = bp.billing_transaction_id
                    WHERE DATE(bp.paid_at) BETWEEN ? AND ? AND $linked
                ), 0) AS total_collected,
                COALESCE((
                    SELECT SUM(bt.balance)
                    FROM billing_transactions bt
                    WHERE DATE(bt.created_at) BETWEEN ? AND ? AND $linked
                ), 0) AS total_unpaid
        ");
        $totalsStmt->execute([$startDate, $endDate, $startDate, $endDate, $startDate, $endDate]);
        $totals = $totalsStmt->fetch(PDO::FETCH_ASSOC);

        return [
            'range' => ['start' => $startDate, 'end' => $endDate, 'group_by' => $groupBy],
            'billed_by_period' => $billed,
            'collected_by_period' => $collected,
            'totals' => $totals,
            'unpaid_accounts' => $this->getUnpaidAccounts(),
        ];
    }
}
