<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Billing.php';
require_once __DIR__ . '/../classes/BillingService.php';
require_once __DIR__ . '/../classes/Activity.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$token = $_POST['csrf_token'] ?? '';
if (!$user->validateCSRFToken($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

$billing = new Billing();
$staffId = $_SESSION['user_id'];
$action  = $_POST['action'] ?? '';
$id      = (int)($_POST['id'] ?? 0);

if (!$id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Billing transaction ID is required']);
    exit;
}

// Per-user permissions on top of the role checks below.
require_once __DIR__ . '/../includes/rbac.php';
$billingPermission = [
    'record_payment' => 'create',
    'apply_discount' => 'edit', 'add_item' => 'edit', 'add_adjustment' => 'edit',
    'void_item' => 'delete',
    'save_receipt_signature' => 'print',
][$action] ?? 'edit';
requirePermission('billing', $billingPermission);

try {
    if ($action === 'save_receipt_signature') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $signerType = $_POST['signer_type'] ?? '';
        $signatureData = $_POST['signature_data'] ?? '';
        $signerName = $signerType === 'authorized'
            ? ($_SESSION['full_name'] ?? $_SESSION['username'] ?? '')
            : ($_POST['signer_name'] ?? '');

        $result = $billing->savePaymentSignature($id, $paymentId, $signerType, $signatureData, $signerName, $staffId);
        if (!$result['success']) http_response_code(400);
        echo json_encode($result);
        exit;
    }

    if ($action === 'record_payment') {
        $amount = (float)($_POST['amount'] ?? 0);
        $method = $_POST['payment_method'] ?? 'Cash';
        if (!in_array($method, ['Cash', 'GCash', 'Bank Transfer', 'Check', 'Downpayment'], true)) $method = 'Cash';
        // Every non-cash payment carries its reference (GCash ref, bank ref, check no.).
        $ref    = $method !== 'Cash' && $method !== 'Downpayment' ? trim($_POST['reference_number'] ?? '') : '';
        $orNo   = trim($_POST['or_number'] ?? '');
        $notes  = trim($_POST['notes'] ?? '');

        $result = $billing->recordPayment($id, $amount, $method, $ref ?: null, $staffId, $notes ?: null, $orNo ?: null);
        if ($result['success']) {
            Activity::log('billing', "Recorded a {$method} payment of ₱" . number_format($amount, 2) . " on SOA-" . str_pad($id, 6, '0', STR_PAD_LEFT));
        }
        echo json_encode($result);
        exit;
    }

    // Settle-by date for the "Due soon" highlight. Doesn't touch totals or payments.
    if ($action === 'set_due_date') {
        if (!$user->isAdmin() && !$user->isHeadManager()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only an Admin or Head Manager can change the due date.']);
            exit;
        }
        $raw = trim((string)($_POST['due_date'] ?? ''));
        $date = $raw === '' ? null : DateTime::createFromFormat('!Y-m-d', $raw);
        if ($raw !== '' && (!$date || $date->format('Y-m-d') !== $raw)) {
            echo json_encode(['success' => false, 'message' => 'Enter a valid date.']);
            exit;
        }
        require_once __DIR__ . '/../includes/billing_schema.php';
        $pdo = Database::getInstance()->getConnection();
        ensureBillingSchema($pdo);
        $stmt = $pdo->prepare('UPDATE billing_transactions SET due_date = ? WHERE id = ?');
        $stmt->execute([$date ? $date->format('Y-m-d') : null, $id]);
        Activity::log('billing', ($date ? 'Set the due date of SOA-' . str_pad($id, 6, '0', STR_PAD_LEFT) . ' to ' . $date->format('M j, Y')
            : 'Cleared the due date of SOA-' . str_pad($id, 6, '0', STR_PAD_LEFT)));
        echo json_encode(['success' => true, 'message' => $date ? 'Due date saved.' : 'Due date cleared.']);
        exit;
    }

    if ($action === 'apply_discount') {
        $amount = (float)($_POST['discount_amount'] ?? 0);
        $reason = trim($_POST['discount_reason'] ?? '');
        $ok = $billing->applyDiscount($id, $amount, $reason ?: null);
        if ($ok) Activity::log('billing', "Applied a ₱" . number_format($amount, 2) . " discount to SOA-" . str_pad($id, 6, '0', STR_PAD_LEFT) . ($reason ? " ({$reason})" : ''));
        echo json_encode(['success' => $ok, 'message' => $ok ? 'Discount applied' : 'Failed to apply discount']);
        exit;
    }

    if ($action === 'add_item') {
        $type = $_POST['item_type'] ?? 'custom';
        $refId = $_POST['item_ref_id'] ?? null;
        $desc = $_POST['item_description'] ?? '';
        $qty = $_POST['item_qty'] ?? 1;
        $price = $_POST['item_price'] ?? 0;
        $ok = $billing->addItem($id, $type, $refId, $desc, $qty, $price);
        if ($ok) Activity::log('billing', "Added a line item to SOA-" . str_pad($id, 6, '0', STR_PAD_LEFT));
        echo json_encode(['success' => $ok, 'message' => $ok ? 'Item added' : 'Failed to add item']);
        exit;
    }

    // Lines are never deleted: they are voided with a reason (Admin / Head Manager).
    if ($action === 'void_item') {
        if (!$user->isAdmin() && !$user->isHeadManager()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only an Admin or Head Manager can void billing lines.']);
            exit;
        }
        $itemId = (int)($_POST['item_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        $accountId = (new BillingService(null, $staffId))->voidItem($itemId, $reason);
        if ($accountId !== $id) throw new RuntimeException('That line does not belong to this account.');
        Activity::log('billing', "Voided a line on account #{$id}: {$reason}");
        echo json_encode(['success' => true, 'message' => 'Line voided.']);
        exit;
    }

    // Manual adjustment (Admin only, reason required, audited). Negative = credit.
    if ($action === 'add_adjustment') {
        if (!$user->isAdmin()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only an Admin can add manual adjustments.']);
            exit;
        }
        $amount = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_FLOAT);
        if ($amount === false) throw new InvalidArgumentException('Enter a valid adjustment amount.');
        (new BillingService(null, $staffId))->addAdjustment($id, trim($_POST['description'] ?? ''), $amount, trim($_POST['reason'] ?? ''));
        Activity::log('billing', "Manual adjustment of ₱" . number_format($amount, 2) . " on account #{$id}: " . trim($_POST['reason'] ?? ''));
        echo json_encode(['success' => true, 'message' => 'Adjustment added.']);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action']);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
