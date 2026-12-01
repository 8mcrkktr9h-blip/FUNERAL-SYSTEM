<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ChapelPricing.php';
require_once __DIR__ . '/ChapelTime.php';
require_once __DIR__ . '/../includes/billing_schema.php';
require_once __DIR__ . '/../includes/dynamic_chapel_benefits.php';

/**
 * BillingService — the ONE place that writes billing. Every module posts its charges here.
 *
 * One account per case: a billing_transactions row per reservation (or per registry record
 * for a walk-in registration without a reservation). Lines are billing_transaction_items
 * tagged (source, source_ref_id, item_type, line_key); upserting by that key means re-saving
 * a record updates its lines instead of adding duplicates.
 *
 * All methods work inside the caller's transaction when there is one, so a module change and
 * its billing change commit or roll back together. Without an open transaction, each public
 * method wraps itself in one.
 *
 * Amounts are always computed here from the database (package/room/inventory prices), never posted.
 */
class BillingService {
    const SOURCES = ['pickup', 'registry', 'schedule', 'manual', 'holding'];
    const ITEM_TYPES = ['retrieval_fee', 'service_package', 'chapel_days', 'chapel_excess', 'chapel_extension',
                        'equipment', 'custom_item', 'discount', 'adjustment', 'holding_room'];

    /** @var PDO */
    private $pdo;
    private $staffId;
    private static $schemaReady = false;

    public function __construct(PDO $pdo = null, $staffId = null) {
        $this->pdo = $pdo ?: Database::getInstance()->getConnection();
        $this->staffId = $staffId !== null ? (int)$staffId : (isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
        // Schema DDL would implicitly commit an open transaction, so only run it outside one.
        // Pages/APIs that post billing call ensureBillingSchema() at the top, before any transaction.
        if (!self::$schemaReady && !$this->pdo->inTransaction()) {
            ensureBillingSchema($this->pdo);
            self::$schemaReady = true;
        }
    }

    public static function peso($amount) {
        return '₱ ' . number_format((float)$amount, 2);
    }

    /** Run $fn in the caller's transaction, or in our own if none is open. */
    private function tx(callable $fn) {
        if ($this->pdo->inTransaction()) return $fn();
        $this->pdo->beginTransaction();
        try {
            $result = $fn();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    // ── Accounts ─────────────────────────────────────────────────────────

    /**
     * The case's account, created on first use. Keyed by reservation; a registry record without a
     * reservation gets its own account. Returns the account id.
     */
    public function getOrCreateAccount($reservationId, $registryId = null) {
        return $this->tx(function () use ($reservationId, $registryId) {
            $reservationId = (int)$reservationId ?: null;
            $registryId = (int)$registryId ?: null;
            if (!$reservationId && !$registryId) throw new InvalidArgumentException('A reservation or registry record is required.');

            if ($reservationId) {
                // Lock the reservation so two requests can't both create its account.
                $res = $this->pdo->prepare('SELECT id, family_name, created_at, reservation_date FROM reservations WHERE id = ? FOR UPDATE');
                $res->execute([$reservationId]);
                $reservation = $res->fetch(PDO::FETCH_ASSOC);
                if (!$reservation) throw new RuntimeException('Reservation not found for billing.');
                $find = $this->pdo->prepare('SELECT id, deceased_registry_id, account_no, created_at FROM billing_transactions WHERE reservation_id = ? FOR UPDATE');
                $find->execute([$reservationId]);
            } else {
                $find = $this->pdo->prepare('SELECT id, deceased_registry_id, account_no, created_at FROM billing_transactions WHERE deceased_registry_id = ? AND reservation_id IS NULL FOR UPDATE');
                $find->execute([$registryId]);
            }
            $existing = $find->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($registryId && (int)$existing['deceased_registry_id'] !== $registryId) {
                    $this->pdo->prepare('UPDATE billing_transactions SET deceased_registry_id = ? WHERE id = ?')
                        ->execute([$registryId, (int)$existing['id']]);
                }
                if (empty($existing['account_no'])) {
                    // Accounts made by the older SOA builder get their case number on first use.
                    $this->pdo->prepare('UPDATE billing_transactions SET account_no = ? WHERE id = ?')
                        ->execute([$this->accountNumber($reservationId, $registryId, $existing['created_at']), (int)$existing['id']]);
                }
                return (int)$existing['id'];
            }

            $payor = $reservationId ? (string)$reservation['family_name'] : $this->registryPayorName($registryId);
            $this->pdo->prepare("
                INSERT INTO billing_transactions
                    (reservation_id, deceased_registry_id, payor_name, discount_amount, payment_method, amount_paid,
                     processed_by, notes, account_status)
                VALUES (?, ?, ?, 0, 'Cash', 0, ?, 'Case billing account', 'open')
            ")->execute([$reservationId, $registryId, $payor !== '' ? $payor : 'Family', $this->staffId]);
            $accountId = (int)$this->pdo->lastInsertId();
            $accountNo = $this->accountNumber($reservationId, $registryId, null);
            $this->pdo->prepare('UPDATE billing_transactions SET account_no = ? WHERE id = ?')->execute([$accountNo, $accountId]);
            $this->audit($accountId, null, null, 'account_created', null, ['account_no' => $accountNo]);
            return $accountId;
        });
    }

    /** "SG-2026-00280" (reservation) or "SG-2026-R00012" (registry-only walk-in). */
    private function accountNumber($reservationId, $registryId, $createdAt) {
        $year = $createdAt ? date('Y', strtotime($createdAt)) : date('Y');
        return sprintf('SG-%s-%s', $year, $reservationId
            ? str_pad((string)$reservationId, 5, '0', STR_PAD_LEFT)
            : 'R' . str_pad((string)$registryId, 5, '0', STR_PAD_LEFT));
    }

    public function findAccountIdByReservation($reservationId) {
        $stmt = $this->pdo->prepare('SELECT id FROM billing_transactions WHERE reservation_id = ?');
        $stmt->execute([(int)$reservationId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    private function registryPayorName($registryId) {
        $stmt = $this->pdo->prepare("SELECT COALESCE(NULLIF(informant_name, ''), CONCAT_WS(' ', first_name, last_name)) FROM deceased_registry WHERE id = ?");
        $stmt->execute([(int)$registryId]);
        return trim((string)$stmt->fetchColumn());
    }

    public function setAccountStatus($accountId, $status) {
        $this->pdo->prepare('UPDATE billing_transactions SET account_status = ? WHERE id = ?')->execute([$status, (int)$accountId]);
    }

    public function flagForReview($accountId, $reason) {
        $this->pdo->prepare('UPDATE billing_transactions SET needs_review = 1, review_reason = ? WHERE id = ?')
            ->execute([mb_substr($reason, 0, 255), (int)$accountId]);
        $this->audit((int)$accountId, null, null, 'flagged_for_review', null, null, $reason);
    }

    // ── Items ────────────────────────────────────────────────────────────

    /**
     * Insert or update the line identified by (account, source, ref, type, line_key). Re-activates a
     * voided line. $opts: is_pending (shown, not counted), line_key, reason (waiver reason).
     * Returns the item id.
     */
    public function upsertItem($accountId, $source, $sourceRefId, $itemType, $description, $qty, $unitPrice,
                               $isWaived = false, $reason = null, array $opts = []) {
        if (!in_array($source, self::SOURCES, true) || !in_array($itemType, self::ITEM_TYPES, true)) {
            throw new InvalidArgumentException('Unknown billing source or item type.');
        }
        return $this->tx(function () use ($accountId, $source, $sourceRefId, $itemType, $description, $qty, $unitPrice, $isWaived, $reason, $opts) {
            $lineKey = (string)($opts['line_key'] ?? '');
            $new = [
                'description' => mb_substr((string)$description, 0, 255),
                'quantity' => max(1, (int)$qty),
                'unit_price' => round((float)$unitPrice, 2),
                'is_waived' => $isWaived ? 1 : 0,
                'waived_reason' => $isWaived ? ($reason !== null ? mb_substr((string)$reason, 0, 255) : null) : null,
                'is_pending' => !empty($opts['is_pending']) ? 1 : 0,
                'status' => 'active',
            ];
            $find = $this->pdo->prepare('SELECT * FROM billing_transaction_items
                WHERE billing_transaction_id = ? AND source = ? AND source_ref_id <=> ? AND item_type = ? AND line_key = ? FOR UPDATE');
            $find->execute([(int)$accountId, $source, $sourceRefId !== null ? (int)$sourceRefId : null, $itemType, $lineKey]);
            $old = $find->fetch(PDO::FETCH_ASSOC);

            if ($old) {
                // Compare normalized values ("5000.00" from the DB equals 5000.0).
                $changed = $old['description'] !== $new['description']
                    || (int)$old['quantity'] !== $new['quantity']
                    || round((float)$old['unit_price'], 2) !== $new['unit_price']
                    || (int)$old['is_waived'] !== $new['is_waived']
                    || (string)$old['waived_reason'] !== (string)$new['waived_reason']
                    || (int)$old['is_pending'] !== $new['is_pending']
                    || $old['status'] !== 'active';
                if (!$changed) return (int)$old['id'];
                $this->pdo->prepare('UPDATE billing_transaction_items
                    SET description = ?, quantity = ?, unit_price = ?, is_waived = ?, waived_reason = ?, is_pending = ?,
                        status = ?, void_reason = NULL
                    WHERE id = ?')->execute(array_merge(array_values($new), [(int)$old['id']]));
                $this->audit((int)$accountId, (int)$old['id'], null, 'item_updated',
                    array_intersect_key($old, $new), $new);
                return (int)$old['id'];
            }

            $this->pdo->prepare('INSERT INTO billing_transaction_items
                    (billing_transaction_id, source, source_ref_id, item_type, line_key, description, quantity, unit_price,
                     is_waived, waived_reason, is_pending, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([(int)$accountId, $source, $sourceRefId !== null ? (int)$sourceRefId : null, $itemType, $lineKey,
                           $new['description'], $new['quantity'], $new['unit_price'], $new['is_waived'], $new['waived_reason'],
                           $new['is_pending'], 'active', $this->staffId]);
            $id = (int)$this->pdo->lastInsertId();
            $this->audit((int)$accountId, $id, null, 'item_added', null, $new + compact('source', 'itemType'));
            return $id;
        });
    }

    /**
     * Void (never delete) active lines from one source record. $itemTypes limits the types;
     * $keepKeys = ["type|line_key", ...] are left alone (used to void "everything except what's current").
     * Returns the number of voided lines.
     */
    public function voidItemsBySource($source, $sourceRefId, array $itemTypes = [], $reason = 'Source record changed', array $keepKeys = [], $accountId = null) {
        return $this->tx(function () use ($source, $sourceRefId, $itemTypes, $reason, $keepKeys, $accountId) {
            $sql = "SELECT * FROM billing_transaction_items WHERE source = ? AND source_ref_id = ? AND status = 'active'";
            $params = [$source, (int)$sourceRefId];
            if ($accountId) { $sql .= ' AND billing_transaction_id = ?'; $params[] = (int)$accountId; }
            if ($itemTypes) {
                $sql .= ' AND item_type IN (' . implode(',', array_fill(0, count($itemTypes), '?')) . ')';
                $params = array_merge($params, $itemTypes);
            }
            $stmt = $this->pdo->prepare($sql . ' FOR UPDATE');
            $stmt->execute($params);
            $count = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
                if (in_array($item['item_type'] . '|' . $item['line_key'], $keepKeys, true)) continue;
                $this->voidItemRow($item, $reason);
                $count++;
            }
            return $count;
        });
    }

    /** Void one line by id (manual action from Billing & Payments). */
    public function voidItem($itemId, $reason) {
        if (trim((string)$reason) === '') throw new InvalidArgumentException('A reason is required to void a line.');
        return $this->tx(function () use ($itemId, $reason) {
            $stmt = $this->pdo->prepare("SELECT * FROM billing_transaction_items WHERE id = ? FOR UPDATE");
            $stmt->execute([(int)$itemId]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$item) throw new RuntimeException('Billing line not found.');
            if ($item['status'] === 'voided') return (int)$item['billing_transaction_id'];
            $this->lockAccount((int)$item['billing_transaction_id']);
            $this->voidItemRow($item, $reason);
            $this->recalculate((int)$item['billing_transaction_id']);
            return (int)$item['billing_transaction_id'];
        });
    }

    private function voidItemRow(array $item, $reason) {
        $this->pdo->prepare("UPDATE billing_transaction_items SET status = 'voided', void_reason = ? WHERE id = ?")
            ->execute([mb_substr((string)$reason, 0, 255), (int)$item['id']]);
        $this->audit((int)$item['billing_transaction_id'], (int)$item['id'], null, 'item_voided',
            ['status' => $item['status'], 'amount' => $item['subtotal']], ['status' => 'voided'], $reason);
    }

    /** Admin-only manual adjustment (positive = charge, negative = credit). */
    public function addAdjustment($accountId, $description, $amount, $reason) {
        if (trim((string)$reason) === '') throw new InvalidArgumentException('A reason is required for a manual adjustment.');
        $amount = round((float)$amount, 2);
        if ($amount == 0.0 || abs($amount) > 10000000) throw new InvalidArgumentException('Enter a non-zero adjustment amount.');
        return $this->tx(function () use ($accountId, $description, $amount, $reason) {
            $this->lockAccount((int)$accountId);
            $id = $this->upsertItem((int)$accountId, 'manual', null, $amount < 0 ? 'discount' : 'adjustment',
                trim((string)$description) ?: 'Manual adjustment', 1, $amount, false, null,
                ['line_key' => bin2hex(random_bytes(6))]);
            $this->audit((int)$accountId, $id, null, 'manual_adjustment', null, ['amount' => $amount, 'description' => $description], $reason);
            $this->recalculate((int)$accountId);
            return $id;
        });
    }

    // ── Totals & payments ────────────────────────────────────────────────

    private function lockAccount($accountId) {
        $stmt = $this->pdo->prepare('SELECT * FROM billing_transactions WHERE id = ? FOR UPDATE');
        $stmt->execute([(int)$accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('Billing account not found.');
        return $row;
    }

    /**
     * Recompute totals from the lines and payments (locks the account row). The existing triggers
     * keep balance/payment_status in step; this also sets account_status. Returns the totals.
     */
    public function recalculate($accountId) {
        return $this->tx(function () use ($accountId) {
            $account = $this->lockAccount((int)$accountId);
            $sums = $this->pdo->prepare("SELECT
                    COALESCE(SUM(CASE WHEN subtotal > 0 THEN subtotal ELSE 0 END), 0) AS charges,
                    COALESCE(SUM(CASE WHEN subtotal < 0 THEN -subtotal ELSE 0 END), 0) AS credits,
                    COALESCE(SUM(subtotal), 0) AS total
                FROM billing_transaction_items WHERE billing_transaction_id = ?");
            $sums->execute([(int)$accountId]);
            $s = $sums->fetch(PDO::FETCH_ASSOC);
            $paidStmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM billing_payments WHERE billing_transaction_id = ?');
            $paidStmt->execute([(int)$accountId]);
            $paid = round((float)$paidStmt->fetchColumn(), 2);

            $total = round((float)$s['total'] - (float)$account['discount_amount'], 2);
            if (in_array($account['account_status'], ['cancelled', 'void'], true) && $total <= 0 && $paid <= 0) {
                $status = $account['account_status'];
            } elseif ($total > 0 && $paid >= $total) {
                $status = 'paid';
            } elseif ($paid > 0) {
                $status = 'partially_paid';
            } else {
                $status = 'open';
            }
            // total_amount/amount_paid are also trigger-maintained; writing them keeps this idempotent.
            $this->pdo->prepare('UPDATE billing_transactions SET total_amount = ?, amount_paid = ?, account_status = ? WHERE id = ?')
                ->execute([round((float)$s['total'], 2), $paid, $status, (int)$accountId]);
            return [
                'subtotal' => round((float)$s['charges'], 2),
                'discount_total' => round((float)$s['credits'] + (float)$account['discount_amount'], 2),
                'total' => $total,
                'amount_paid' => $paid,
                'balance' => round($total - $paid, 2),
                'status' => $status,
            ];
        });
    }

    /** Record a payment (locks the account, refuses overpayment). Returns the payment id. */
    public function addPayment($accountId, $amount, $method, $referenceNo = null, $orNumber = null, $notes = null) {
        $amount = round((float)$amount, 2);
        if ($amount <= 0) throw new InvalidArgumentException('Payment amount must be greater than zero.');
        return $this->tx(function () use ($accountId, $amount, $method, $referenceNo, $orNumber, $notes) {
            $this->lockAccount((int)$accountId);
            $totals = $this->recalculate((int)$accountId);
            if ($amount > $totals['balance'] + 0.01) {
                throw new InvalidArgumentException('Payment (' . self::peso($amount) . ') exceeds the remaining balance (' . self::peso($totals['balance']) . ').');
            }
            $this->pdo->prepare('INSERT INTO billing_payments
                    (billing_transaction_id, amount, payment_method, reference_number, or_number, staff_id, notes, paid_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())')
                ->execute([(int)$accountId, $amount, $method ?: 'Cash', $referenceNo ?: null, $orNumber ?: null, $this->staffId, $notes ?: null]);
            $paymentId = (int)$this->pdo->lastInsertId();
            $this->audit((int)$accountId, null, $paymentId, 'payment_added', null,
                ['amount' => $amount, 'method' => $method, 'reference_no' => $referenceNo, 'or_number' => $orNumber]);
            $this->recalculate((int)$accountId);
            return $paymentId;
        });
    }

    private function audit($accountId, $itemId, $paymentId, $action, $old = null, $new = null, $reason = null) {
        $this->pdo->prepare('INSERT INTO billing_audit_log
                (billing_transaction_id, item_id, payment_id, action, old_values, new_values, reason, staff_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$accountId, $itemId, $paymentId, $action,
                       $old !== null ? json_encode($old) : null, $new !== null ? json_encode($new) : null,
                       $reason !== null ? mb_substr((string)$reason, 0, 255) : null, $this->staffId]);
    }

    // ── Module hooks: Pick-up Registration ───────────────────────────────

    /** Reservation + contract created: open the account with the retrieval fee PENDING (shown, not counted). */
    public function onPickupContractCreated($reservationId, $contractId, $fee) {
        return $this->tx(function () use ($reservationId, $contractId, $fee) {
            $accountId = $this->getOrCreateAccount($reservationId);
            $this->upsertItem($accountId, 'pickup', $contractId, 'retrieval_fee',
                'Retrieval fee (pending — charged only if cancelled after pick-up)', 1, $fee, false, null, ['is_pending' => true]);
            $this->recalculate($accountId);
            return $accountId;
        });
    }

    /** Cancelled after pick-up: the retrieval fee becomes a real charge. */
    public function onPickupCharged($reservationId, $contractId, $fee) {
        return $this->tx(function () use ($reservationId, $contractId, $fee) {
            $accountId = $this->getOrCreateAccount($reservationId);
            $this->upsertItem($accountId, 'pickup', $contractId, 'retrieval_fee',
                'Retrieval fee — cancelled after pick-up', 1, $fee);
            $this->recalculate($accountId);
            return $accountId;
        });
    }

    /** Cancelled before pick-up: void the fee line, account cancelled. */
    public function onPickupCancelledNoFee($reservationId, $contractId) {
        return $this->tx(function () use ($reservationId, $contractId) {
            $accountId = $this->getOrCreateAccount($reservationId);
            $this->voidItemsBySource('pickup', $contractId, ['retrieval_fee'], 'Cancelled before pick-up — no fee', [], $accountId);
            $this->setAccountStatus($accountId, 'cancelled');
            $this->recalculate($accountId);
            return $accountId;
        });
    }

    /** Continued to services: fee waived (₱0) and the account linked to the registry record. */
    public function onPickupWaived($reservationId, $contractId, $fee, $registryId) {
        return $this->tx(function () use ($reservationId, $contractId, $fee, $registryId) {
            $accountId = $this->getOrCreateAccount($reservationId, $registryId);
            $this->upsertItem($accountId, 'pickup', $contractId, 'retrieval_fee', 'Retrieval fee', 1, $fee,
                true, 'Waived – continued with services');
            $this->recalculate($accountId);
            return $accountId;
        });
    }

    // ── Module hooks: Deceased Registry ──────────────────────────────────

    /**
     * Post the registry record's charges (package, chapel, equipment, custom items) from what is
     * saved in the database. Lines that no longer apply (e.g. Chapel → Home) are voided.
     * Returns ['account_id', 'total' (registry lines), 'contract_price'] — they should match.
     */
    public function syncRegistryCharges($registryId) {
        return $this->tx(function () use ($registryId) {
            $stmt = $this->pdo->prepare('SELECT * FROM deceased_registry WHERE id = ?');
            $stmt->execute([(int)$registryId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new RuntimeException('Registry record not found for billing.');
            $accountId = $this->getOrCreateAccount((int)$r['reservation_id'] ?: null, (int)$r['id']);

            $lines = $this->registryLines($r);
            $keep = [];
            $total = 0.0;
            foreach ($lines as $line) {
                $this->upsertItem($accountId, 'registry', (int)$r['id'], $line['type'], $line['description'],
                    $line['qty'], $line['unit_price'], false, null, ['line_key' => $line['key']]);
                $keep[] = $line['type'] . '|' . $line['key'];
                $total += $line['qty'] * $line['unit_price'];
            }
            $this->voidItemsBySource('registry', (int)$r['id'], [], 'No longer part of the registry record', $keep, $accountId);

            $contractPrice = round((float)($r['contract_price'] ?? 0), 2);
            if (abs(round($total, 2) - $contractPrice) > 0.009) {
                error_log(sprintf('Billing mismatch: registry #%d lines %.2f vs final total %.2f (account %d)', $r['id'], $total, $contractPrice, $accountId));
                $this->flagForReview($accountId, sprintf('Registry lines (%s) differ from the record\'s final total (%s).',
                    self::peso($total), self::peso($contractPrice)));
            }
            $this->recalculate($accountId);
            return ['account_id' => $accountId, 'total' => round($total, 2), 'contract_price' => $contractPrice];
        });
    }

    /** The desired registry lines, computed exactly like the registry "Final total". */
    private function registryLines(array $r) {
        $lines = [];
        $isChapelOnly = ($r['registration_type'] ?? '') === 'chapel_only';

        if (!empty($r['service_package_id'])) {
            $pkg = $this->pdo->prepare('SELECT name, base_price FROM service_packages WHERE id = ?');
            $pkg->execute([(int)$r['service_package_id']]);
            if ($p = $pkg->fetch(PDO::FETCH_ASSOC)) {
                $lines[] = ['type' => 'service_package', 'key' => '', 'description' => 'Service package: ' . $p['name'],
                            'qty' => 1, 'unit_price' => (float)$p['base_price']];
            }
        }

        $chapelId = (int)($r['chapel_id'] ?? 0);
        $days = (int)($r['chapel_days'] ?? 0);
        if (($r['service_scope'] ?? '') === 'chapel' && $chapelId > 0 && $days > 0) {
            $room = $this->pdo->prepare('SELECT name, regular_rate, discounted_rate, senior_rate, discount_enabled, discount_duration_days FROM chapels WHERE id = ?');
            $room->execute([$chapelId]);
            $c = $room->fetch(PDO::FETCH_ASSOC);
            if ($c) {
                $rateType = ($r['room_rate_type'] ?? 'standard') === 'senior' ? 'senior' : 'standard';
                $rateLabel = $rateType === 'senior' ? 'senior citizen rate' : 'regular rate';
                // "Chapel Room A — 4 × 24h discounted (Oct 27 8:00 AM → Oct 31 8:00 AM)": blocks counted from chapel start.
                $chapelStart = $r['chapel_start'] ?? null;
                $seg = static function ($label, $fromBlock, $count) use ($c, $chapelStart) {
                    $text = "Chapel {$c['name']} — {$count} × 24h {$label}";
                    if ($chapelStart) {
                        $from = $fromBlock > 0 ? ChapelTime::endFromBlocks($chapelStart, $fromBlock) : new DateTimeImmutable($chapelStart, new DateTimeZone(ChapelTime::TZ));
                        $text .= ' (' . ChapelTime::rangeLabel($from, ChapelTime::endFromBlocks($from->format('Y-m-d H:i:s'), $count)) . ')';
                    }
                    return trim($text);
                };
                $benefit = !$isChapelOnly && !empty($r['service_package_id'])
                    ? resolveDynamicChapelBenefit($this->pdo, (int)$r['service_package_id'], $chapelId, $days, $rateType)
                    : null;
                if ($benefit !== null) {
                    // Package chapel rule: "included" adds nothing; "additional" bills benefit + extension days.
                    if ($benefit['charge_mode'] !== 'additional') {
                        $lines[] = ['type' => 'chapel_days', 'key' => '', 'qty' => $days, 'unit_price' => 0,
                                    'description' => $seg('(included in package)', 0, $days)];
                    } else {
                        if ($benefit['benefit_days'] > 0) {
                            $lines[] = ['type' => 'chapel_days', 'key' => '', 'qty' => $benefit['benefit_days'], 'unit_price' => $benefit['benefit_daily_rate'],
                                        'description' => $seg('package allowance', 0, $benefit['benefit_days'])];
                        }
                        if ($benefit['extension_days'] > 0) {
                            $lines[] = ['type' => 'chapel_excess', 'key' => '', 'qty' => $benefit['extension_days'], 'unit_price' => $benefit['extension_daily_rate'],
                                        'description' => $seg("excess, {$rateLabel}", $benefit['benefit_days'], $benefit['extension_days'])];
                        }
                    }
                } else {
                    $b = ChapelPricing::breakdown($c, $days, $rateType);
                    if ($b['discounted_days'] > 0) {
                        $lines[] = ['type' => 'chapel_days', 'key' => '', 'qty' => $b['discounted_days'], 'unit_price' => $b['discounted_rate'],
                                    'description' => $seg('discounted', 0, $b['discounted_days'])];
                    }
                    if ($b['excess_days'] > 0) {
                        $lines[] = ['type' => 'chapel_excess', 'key' => '', 'qty' => $b['excess_days'], 'unit_price' => $b['excess_rate'],
                                    'description' => $seg("excess, {$rateLabel}", $b['discounted_days'], $b['excess_days'])];
                    }
                }
            }
        }

        // Only Chapel Only records charge equipment separately; package equipment is included in the package price.
        if ($isChapelOnly) {
            $eq = $this->pdo->prepare('SELECT e.inventory_id, e.quantity, COALESCE(NULLIF(e.price, 0), i.unit_price, 0) AS price, i.item_name
                FROM deceased_service_equipment e LEFT JOIN inventory_items i ON i.id = e.inventory_id
                WHERE e.deceased_registry_id = ?');
            $eq->execute([(int)$r['id']]);
            foreach ($eq->fetchAll(PDO::FETCH_ASSOC) as $e) {
                $lines[] = ['type' => 'equipment', 'key' => 'inv' . (int)$e['inventory_id'], 'qty' => (int)$e['quantity'],
                            'unit_price' => (float)$e['price'], 'description' => 'Equipment: ' . ($e['item_name'] ?: 'Item #' . $e['inventory_id'])];
            }
        }

        $ci = $this->pdo->prepare('SELECT item_name, description, quantity, unit, price FROM deceased_custom_items WHERE deceased_registry_id = ? ORDER BY id');
        $ci->execute([(int)$r['id']]);
        $seen = [];
        foreach ($ci->fetchAll(PDO::FETCH_ASSOC) as $item) {
            // Custom item rows are rewritten on every save, so key by content (stable) rather than row id.
            $key = substr(sha1(mb_strtolower(trim($item['item_name'])) . '|' . $item['unit']), 0, 16);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            if ($seen[$key] > 1) $key .= '-' . $seen[$key];
            $lines[] = ['type' => 'custom_item', 'key' => $key, 'qty' => (int)$item['quantity'], 'unit_price' => (float)$item['price'],
                        'description' => $item['item_name'] . ($item['unit'] && $item['unit'] !== 'pcs' ? ' (' . $item['unit'] . ')' : '')];
        }
        return $lines;
    }

    // ── Module hooks: Scheduling ─────────────────────────────────────────

    /**
     * An approved chapel extension (chapel_schedule_extensions row): bill the extra time per started
     * day at the room's regular or senior rate (the registry's excess-days rate).
     */
    public function postChapelExtension($extensionId) {
        return $this->tx(function () use ($extensionId) {
            $stmt = $this->pdo->prepare('SELECT ex.*, s.reservation_id, s.chapel_id, c.name AS chapel_name,
                    c.regular_rate, c.daily_rate, c.senior_rate
                FROM chapel_schedule_extensions ex
                JOIN schedules s ON s.id = ex.schedule_id
                LEFT JOIN chapels c ON c.id = s.chapel_id
                WHERE ex.id = ?');
            $stmt->execute([(int)$extensionId]);
            $ex = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$ex || empty($ex['reservation_id'])) return null;

            $rate = $this->excessRate((int)$ex['reservation_id'], $ex);

            $days = ChapelTime::blocksBetween($ex['previous_end'], $ex['extended_end']);
            $accountId = $this->getOrCreateAccount((int)$ex['reservation_id']);
            $this->upsertItem($accountId, 'schedule', (int)$ex['id'], 'chapel_extension',
                sprintf('Chapel %s — extension %d × 24h (%s)', $ex['chapel_name'] ?: '', $days,
                    ChapelTime::rangeLabel($ex['previous_end'], $ex['extended_end'])),
                $days, $rate);
            $this->recalculate($accountId);
            return $accountId;
        });
    }

    /** Per-block rate for time beyond the booking: the room's senior rate if the registry chose it, else regular. */
    private function excessRate($reservationId, array $room) {
        $rateStmt = $this->pdo->prepare('SELECT room_rate_type FROM deceased_registry WHERE reservation_id = ? ORDER BY id DESC LIMIT 1');
        $rateStmt->execute([(int)$reservationId]);
        $senior = $rateStmt->fetchColumn() === 'senior';
        $regular = (float)$room['regular_rate'] > 0 ? (float)$room['regular_rate'] : (float)$room['daily_rate'];
        return $senior && (float)$room['senior_rate'] > 0 ? (float)$room['senior_rate'] : $regular;
    }

    /**
     * A chapel booking was cancelled. Before check-in: void its chapel lines (registry chapel days
     * and this schedule's extensions). After check-in: keep them and flag the account for review.
     */
    public function onScheduleCancelled($scheduleId) {
        return $this->tx(function () use ($scheduleId) {
            $stmt = $this->pdo->prepare('SELECT id, reservation_id, time_in FROM schedules WHERE id = ?');
            $stmt->execute([(int)$scheduleId]);
            $s = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$s || empty($s['reservation_id'])) return null;
            $accountId = $this->findAccountIdByReservation((int)$s['reservation_id']);
            if (!$accountId) return null;

            if (!empty($s['time_in'])) {
                $this->flagForReview($accountId, 'Chapel booking #' . (int)$s['id'] . ' was cancelled after check-in — review the chapel charges.');
                return $accountId;
            }
            $regs = $this->pdo->prepare('SELECT id FROM deceased_registry WHERE reservation_id = ?');
            $regs->execute([(int)$s['reservation_id']]);
            foreach ($regs->fetchAll(PDO::FETCH_COLUMN) as $registryId) {
                $this->voidItemsBySource('registry', (int)$registryId, ['chapel_days', 'chapel_excess'], 'Chapel booking cancelled', [], $accountId);
            }
            $exts = $this->pdo->prepare('SELECT id FROM chapel_schedule_extensions WHERE schedule_id = ?');
            $exts->execute([(int)$s['id']]);
            foreach ($exts->fetchAll(PDO::FETCH_COLUMN) as $extensionId) {
                $this->voidItemsBySource('schedule', (int)$extensionId, ['chapel_extension'], 'Chapel booking cancelled', [], $accountId);
            }
            $this->recalculate($accountId);
            return $accountId;
        });
    }

    // ── Read side (Billing & Payments, chips) ────────────────────────────

    /** Balance chip data per reservation id: [reservation_id => [account_id, balance, status]]. One query. */
    public function chipsByReservation() {
        $out = [];
        foreach ($this->pdo->query("SELECT id, reservation_id, account_no, balance, account_status, total_amount - discount_amount AS total
                                    FROM billing_transactions WHERE reservation_id IS NOT NULL") as $row) {
            $out[(int)$row['reservation_id']] = $row;
        }
        return $out;
    }

    /** Same as chipsByReservation, keyed by registry id (covers walk-in registry accounts). */
    public function chipsByRegistry() {
        $out = [];
        foreach ($this->pdo->query("SELECT id, reservation_id, deceased_registry_id, account_no, balance, account_status, total_amount - discount_amount AS total
                                    FROM billing_transactions WHERE deceased_registry_id IS NOT NULL") as $row) {
            $out[(int)$row['deceased_registry_id']] = $row;
        }
        return $out;
    }

    /**
     * Small chip linking to the account: "Balance ₱6,000.00" (gold) or "Paid" (green). $basePath is the
     * path from the current page to pages/ ('' when already in pages/). Returns escaped HTML.
     */
    public static function chipHtml($chip, $basePath = '') {
        if (!$chip) return '';
        $href = htmlspecialchars($basePath . 'billing.php?soa=' . (int)$chip['id']);
        $balance = (float)$chip['balance'];
        if ($chip['account_status'] === 'cancelled' && (float)$chip['total'] <= 0) {
            return '<a class="billing-chip billing-chip-muted" href="' . $href . '">No charge</a>';
        }
        return $balance > 0.009
            ? '<a class="billing-chip billing-chip-due" href="' . $href . '">Balance ' . htmlspecialchars(self::peso($balance)) . '</a>'
            : ((float)$chip['total'] > 0
                ? '<a class="billing-chip billing-chip-paid" href="' . $href . '">Paid</a>'
                : '<a class="billing-chip billing-chip-muted" href="' . $href . '">' . htmlspecialchars(self::peso(0)) . '</a>');
    }

    /** Statement of account: header, lines (grouped by source in the UI), payments, totals. */
    public function getStatement($accountId) {
        $acc = $this->pdo->prepare("
            SELECT bt.*, r.family_name, r.phone_number, r.deceased_name AS reservation_deceased,
                   TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name, NULLIF(dr.suffix, ''))) AS registry_deceased,
                   dr.informant_name, dr.informant_contact, pc.id AS contract_id
            FROM billing_transactions bt
            LEFT JOIN reservations r ON r.id = bt.reservation_id
            LEFT JOIN deceased_registry dr ON dr.id = bt.deceased_registry_id
            LEFT JOIN pickup_contracts pc ON pc.reservation_id = bt.reservation_id
            WHERE bt.id = ?");
        $acc->execute([(int)$accountId]);
        $account = $acc->fetch(PDO::FETCH_ASSOC);
        if (!$account) return null;
        $items = $this->pdo->prepare('SELECT bti.*, i.item_name AS inventory_name, bti.quantity * bti.unit_price AS amount
            FROM billing_transaction_items bti LEFT JOIN inventory_items i ON i.id = bti.inventory_item_id
            WHERE bti.billing_transaction_id = ? ORDER BY FIELD(bti.source, "pickup", "registry", "schedule", "manual"), bti.id');
        $items->execute([(int)$accountId]);
        $payments = $this->pdo->prepare('SELECT bp.*, s.full_name AS staff_name FROM billing_payments bp
            LEFT JOIN staff s ON s.id = bp.staff_id WHERE bp.billing_transaction_id = ? ORDER BY bp.paid_at, bp.id');
        $payments->execute([(int)$accountId]);
        $lines = $items->fetchAll(PDO::FETCH_ASSOC);
        $charges = $credits = 0.0;
        foreach ($lines as $l) {
            if ((float)$l['subtotal'] > 0) $charges += (float)$l['subtotal'];
            else $credits -= (float)$l['subtotal'];
        }
        $total = round($charges - $credits - (float)$account['discount_amount'], 2);
        $paid = round((float)$account['amount_paid'], 2);
        return [
            'account' => $account,
            'items' => $lines,
            'payments' => $payments->fetchAll(PDO::FETCH_ASSOC),
            'totals' => [
                'subtotal' => round($charges, 2),
                'discount_total' => round($credits + (float)$account['discount_amount'], 2),
                'total' => $total,
                'amount_paid' => $paid,
                'balance' => round($total - $paid, 2),
            ],
        ];
    }
}
