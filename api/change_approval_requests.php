<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/ChangeApprovalRequest.php';
require_once __DIR__ . '/../classes/Notification.php';

header('Content-Type: application/json; charset=utf-8');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!$user->isAdmin() && !$user->isHeadManager()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Admin or Head Manager access required.']);
        exit;
    }
    try {
        echo json_encode(['success' => true, 'requests' => (new ChangeApprovalRequest())->getPending()]);
    } catch (Throwable $e) {
        error_log('Load change approval requests failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to load pending requests.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = $raw ? json_decode($raw, true) : $_POST;
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request body.']);
    exit;
}
if (!$user->validateCSRFToken($input['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
    exit;
}

try {
    $requests = new ChangeApprovalRequest();
    if (($input['action'] ?? '') === 'submit') {
        if (!$user->isOfficeStaff()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only administrative staff and staff may submit approval requests.']);
            exit;
        }
        $data = $input['request_data'] ?? null;
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Request details are required.']);
            exit;
        }
        $requestId = $requests->create(
            (string)($input['module'] ?? ''),
            (string)($input['operation'] ?? ''),
            (int)($input['record_id'] ?? 0),
            $data,
            (int)$_SESSION['user_id']
        );
        try {
            $notice = new Notification();
            $notice->notifyRole('admin', 'approval', 'Change approval requested', 'Administrative staff submitted a ' . ($input['operation'] ?? 'change') . ' request for ' . ($input['module'] ?? 'a record') . '.');
            $notice->notifyRole('head_manager', 'approval', 'Change approval requested', 'Administrative staff submitted a ' . ($input['operation'] ?? 'change') . ' request for ' . ($input['module'] ?? 'a record') . '.');
        } catch (Throwable $e) {
            error_log('Change request notification failed: ' . $e->getMessage());
        }
        echo json_encode(['success' => true, 'pending_approval' => true, 'request_id' => $requestId, 'message' => 'Your request was submitted for Admin or Head Manager approval.']);
        exit;
    }

    if (!$user->isAdmin() && !$user->isHeadManager()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only Admin or Head Manager can review change requests.']);
        exit;
    }
    require_once __DIR__ . '/../includes/rbac.php';
    requirePermission('approvals', 'approve');

    $requestId = (int)($input['request_id'] ?? 0);
    $decision = (string)($input['decision'] ?? '');
    if ($requestId < 1 || !in_array($decision, ['approve', 'reject'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'A valid request and decision are required.']);
        exit;
    }
    $request = $requests->getById($requestId);
    $requests->review($requestId, $decision, (int)$_SESSION['user_id']);
    if ($request && !empty($request['requested_by'])) {
        try {
            (new Notification())->sendTo(
                (int)$request['requested_by'],
                'approval',
                $decision === 'approve' ? 'Change request approved' : 'Change request rejected',
                'Your ' . $request['action'] . ' request for ' . $request['module'] . ' record #' . $request['record_id'] . ' was ' . ($decision === 'approve' ? 'approved and applied' : 'rejected') . '.',
                (int)$request['record_id']
            );
        } catch (Throwable $e) {
            error_log('Change approval result notification failed: ' . $e->getMessage());
        }
    }
    echo json_encode(['success' => true, 'message' => $decision === 'approve' ? 'Change request approved and applied.' : 'Change request rejected.']);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (RuntimeException $e) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Change approval request failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to process the approval request.']);
}
