<?php
/**
 * Billing due dates ("Due soon" highlight). Display/reminder only: never touches totals or payments.
 *
 * Due date, first match wins:
 *   1. billing_transactions.due_date (set by Admin/Head Manager)
 *   2. last day of the chapel stay   (registry chapel_start + chapel_days - 1, like the dashboard;
 *                                      else wake_end for Chapel Only; else the schedule's end)
 *   3. interment / burial date
 *   4. account created_at + 7 days
 * Status (only while balance > 0 and the account isn't paid/cancelled/void):
 *   overdue (past due) · today · soon (within BILLING_DUE_SOON_DAYS days) · normal
 */

require_once __DIR__ . '/../config/config.php';

function billingDueSoonDays() {
    return defined('BILLING_DUE_SOON_DAYS') ? max(1, (int)BILLING_DUE_SOON_DAYS) : 2;
}

function billingDueToday() {
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
}

// Columns billingComputeDue() reads. $bt/$dr are the billing_transactions/deceased_registry aliases.
function billingDueSelectSql($bt = 'bt', $dr = 'dr') {
    return "{$bt}.due_date, {$dr}.chapel_start AS due_chapel_start, {$dr}.chapel_days AS due_chapel_days,
            {$dr}.wake_end AS due_wake_end, {$dr}.interment_date AS due_interment_date,
            {$dr}.burial_datetime AS due_burial_datetime,
            (SELECT MAX(s.scheduled_end) FROM schedules s
              WHERE s.reservation_id = {$bt}.reservation_id AND s.chapel_id IS NOT NULL
                AND s.status IN ('pending', 'confirmed', 'completed')) AS due_schedule_end";
}

function billingDateOnly($value) {
    $value = trim((string)$value);
    if ($value === '' || strpos($value, '0000-00-00') === 0) return null;
    try {
        return new DateTimeImmutable(substr($value, 0, 10), new DateTimeZone('Asia/Manila'));
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Due info for one account row (needs the billingDueSelectSql() columns plus balance,
 * account_status, created_at; chapel_name/chapel_other_name are used in the reason text).
 * Returns due_date (Y-m-d), due_source, due_reason, due_status, due_days (due - today).
 */
function billingComputeDue(array $row, DateTimeImmutable $today = null) {
    $today = $today ?: billingDueToday();
    $room = trim((string)($row['chapel_name'] ?? '')) ?: trim((string)($row['chapel_other_name'] ?? ''));

    $due = null;
    $source = '';
    $reason = '';
    if ($d = billingDateOnly($row['due_date'] ?? null)) {
        [$due, $source, $reason] = [$d, 'manual', 'due date set by staff'];
    } else {
        $stayEnd = null;
        $start = billingDateOnly($row['due_chapel_start'] ?? null);
        if ($start && (int)($row['due_chapel_days'] ?? 0) > 0) {
            $stayEnd = $start->modify('+' . ((int)$row['due_chapel_days'] - 1) . ' days');
        } elseif ($d = billingDateOnly($row['due_wake_end'] ?? null)) {
            $stayEnd = $d;
        } elseif (!empty($row['due_schedule_end'])) {
            // 24-hour blocks end the morning after the last day.
            $stayEnd = billingDateOnly(date('Y-m-d', strtotime($row['due_schedule_end']) - 1));
        }
        if ($stayEnd) {
            [$due, $source, $reason] = [$stayEnd, 'stay', 'end of ' . ($room !== '' ? $room . ' stay' : 'chapel stay')];
        } elseif ($d = billingDateOnly($row['due_interment_date'] ?? null) ?: billingDateOnly($row['due_burial_datetime'] ?? null)) {
            [$due, $source, $reason] = [$d, 'interment', 'interment date'];
        } elseif ($d = billingDateOnly($row['created_at'] ?? null)) {
            [$due, $source, $reason] = [$d->modify('+7 days'), 'created', '7 days after the account was opened'];
        }
    }

    $balance = (float)($row['balance'] ?? 0);
    $closed = in_array((string)($row['account_status'] ?? ''), ['paid', 'cancelled', 'void'], true);
    $days = $due ? (int)$today->diff($due)->format('%r%a') : null;
    $status = 'normal';
    if ($due && $balance > 0.009 && !$closed) {
        if ($days < 0) $status = 'overdue';
        elseif ($days === 0) $status = 'today';
        elseif ($days <= billingDueSoonDays()) $status = 'soon';
    }

    return [
        'due_date' => $due ? $due->format('Y-m-d') : null,
        'due_source' => $source,
        'due_reason' => $reason,
        'due_status' => $status,
        'due_days' => $days,
    ];
}

/** "Due in 2 days" / "Due tomorrow" / "Due today" / "Overdue · 3 days" */
function billingDueLabel(array $due) {
    $d = (int)$due['due_days'];
    switch ($due['due_status']) {
        case 'overdue': return 'Overdue · ' . abs($d) . ' day' . (abs($d) === 1 ? '' : 's');
        case 'today': return 'Due today';
        case 'soon': return $d === 1 ? 'Due tomorrow' : "Due in {$d} days";
    }
    return '';
}

/** Unpaid open accounts with their due info (one query). */
function billingDueAccounts(PDO $pdo) {
    return billingDueQuery($pdo, "bt.balance > 0.009 AND bt.account_status NOT IN ('paid', 'cancelled', 'void')", []);
}

/** Due info for specific accounts (any status), e.g. the ledger view. */
function billingDueAccountsById(PDO $pdo, array $ids) {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    return billingDueQuery($pdo, 'bt.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
}

function billingDueQuery(PDO $pdo, $where, array $params) {
    $stmt = $pdo->prepare("
        SELECT bt.id, bt.account_no, bt.balance, bt.account_status, bt.created_at, bt.payor_name, bt.due_date AS due_date_manual,
               COALESCE(NULLIF(TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name)), ''),
                        NULLIF(r.deceased_name, ''), bt.payor_name) AS deceased_name,
               ch.name AS chapel_name, dr.chapel_other_name,
               " . billingDueSelectSql() . "
        FROM billing_transactions bt
        LEFT JOIN reservations r ON r.id = bt.reservation_id
        JOIN deceased_registry dr ON dr.id = COALESCE(bt.deceased_registry_id,
            (SELECT MAX(d2.id) FROM deceased_registry d2 WHERE d2.reservation_id = bt.reservation_id))
        LEFT JOIN chapels ch ON ch.id = dr.chapel_id
        WHERE $where
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $today = billingDueToday();
    // array_merge, not +=: the computed due_date replaces the raw (manual) column.
    foreach ($rows as &$row) $row = array_merge($row, billingComputeDue($row, $today));
    return $rows;
}

/**
 * Once per day (first call of the day wins): notify admin, head_manager and administrative_staff
 * about accounts that are due soon, due today or overdue. The claim on the day is an atomic UPDATE,
 * so two page loads at the same moment can't both send.
 */
function billingSendDueNotices(PDO $pdo) {
    try {
        // due_date must exist before the day is claimed (cheap no-op once applied).
        require_once __DIR__ . '/billing_schema.php';
        ensureBillingSchema($pdo);
        $today = billingDueToday()->format('Y-m-d');
        $pdo->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('billing_due_notices_date', '')")->execute();
        $claim = $pdo->prepare("UPDATE app_settings SET setting_value = ? WHERE setting_key = 'billing_due_notices_date' AND setting_value <> ?");
        $claim->execute([$today, $today]);
        if ($claim->rowCount() === 0) return 0; // already sent today

        require_once __DIR__ . '/../classes/Notification.php';
        $notification = new Notification();
        $sent = 0;
        foreach (billingDueAccounts($pdo) as $acct) {
            if (!in_array($acct['due_status'], ['soon', 'today', 'overdue'], true)) continue;
            $accountNo = $acct['account_no'] ?: 'SOA-' . str_pad((string)$acct['id'], 6, '0', STR_PAD_LEFT);
            $when = $acct['due_status'] === 'overdue'
                ? 'is overdue by ' . abs((int)$acct['due_days']) . ' day' . (abs((int)$acct['due_days']) === 1 ? '' : 's')
                : ($acct['due_status'] === 'today' ? 'is due today' : ((int)$acct['due_days'] === 1 ? 'is due tomorrow' : 'is due in ' . (int)$acct['due_days'] . ' days'));
            $message = sprintf('%s (%s) %s — ₱%s balance.', $accountNo, $acct['deceased_name'], $when, number_format((float)$acct['balance'], 2));
            foreach (['admin', 'head_manager', 'administrative_staff'] as $role) {
                $notification->notifyRole($role, 'billing', 'Billing due', $message);
            }
            $sent++;
        }
        return $sent;
    } catch (Throwable $e) {
        error_log('Billing due notices failed: ' . $e->getMessage());
        return 0;
    }
}
