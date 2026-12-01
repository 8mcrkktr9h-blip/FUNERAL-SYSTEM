<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Billing.php';
require_once __DIR__ . '/../classes/BillingService.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$billing = new Billing();
$mode = $_GET['mode'] ?? 'report';

// Statement/usage/unpaid data feeds the Billing page; the collections report feeds Analytics (pages/reports.php).
require_once __DIR__ . '/../includes/rbac.php';
if (in_array($mode, ['summary', 'chapel_usage', 'unpaid'], true)) {
    requirePermission('billing', 'view');
} else {
    requirePermission('reports', 'view');
}

if ($mode === 'summary' && isset($_GET['id'])) {
    $summary = $billing->getItemizedSummary((int)$_GET['id']);
    if (!$summary) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'SOA not found']);
        exit;
    }
    // Statement of account from the central service: source-tagged lines (incl. waived/pending/voided),
    // case header and totals. The legacy keys stay for the print/receipt code.
    $statement = (new BillingService())->getStatement((int)$_GET['id']);
    $summary['account'] = $statement['account'];
    $summary['items'] = $statement['items'];
    $summary['payments'] = $statement['payments'];
    $summary['totals'] = $statement['totals'];
    $summary['permissions'] = [
        'can_void' => ($user->isAdmin() || $user->isHeadManager()) && currentUserCan('billing', 'delete'),
        'can_adjust' => $user->isAdmin() && currentUserCan('billing', 'edit'),
        'can_pay' => currentUserCan('billing', 'create'),
        'can_print' => currentUserCan('billing', 'print'),
        'can_set_due' => ($user->isAdmin() || $user->isHeadManager()) && currentUserCan('billing', 'edit'),
    ];
    // Due date banner/field in the ledger (display only; see includes/billing_due.php).
    require_once __DIR__ . '/../includes/billing_due.php';
    foreach (billingDueAccountsById(Database::getInstance()->getConnection(), [(int)$_GET['id']]) as $dueRow) {
        $summary['due'] = array_intersect_key($dueRow, array_flip(['due_date', 'due_source', 'due_reason', 'due_status', 'due_days']))
            + ['manual_due_date' => $dueRow['due_date_manual']];
    }
    echo json_encode(['success' => true, 'data' => $summary]);
    exit;
}

if ($mode === 'chapel_usage' && isset($_GET['reservation_id'])) {
    echo json_encode(['success' => true, 'data' => $billing->getChapelUsage((int)$_GET['reservation_id'])]);
    exit;
}

if ($mode === 'unpaid') {
    echo json_encode(['success' => true, 'data' => $billing->getUnpaidAccounts()]);
    exit;
}

// Default: Billing and Collection Report
$start = $_GET['start'] ?? null;
$end = $_GET['end'] ?? null;
$groupBy = $_GET['group_by'] ?? 'day';
echo json_encode(['success' => true, 'report' => $billing->getCollectionsReport($start, $end, $groupBy)]);
