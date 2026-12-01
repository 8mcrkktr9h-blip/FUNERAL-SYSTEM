<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';
require_once __DIR__ . '/../classes/Notification.php';
require_once __DIR__ . '/../classes/Activity.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$reservation = new Reservation();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!$user->isAdmin() && !$user->isHeadManager()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Admin or Head Manager access required']);
        exit;
    }
    echo json_encode(['success' => true, 'requests' => $reservation->getPendingChangeRequests()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!$user->validateCSRFToken($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit;
    }

    if (!$user->isAdmin() && !$user->isHeadManager()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only Admin or Head Manager can approve or reject reservation changes']);
        exit;
    }
    require_once __DIR__ . '/../includes/rbac.php';
    requirePermission('approvals', 'approve');

    $id = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? ''; // 'approve' | 'reject'
    if (!$id || !in_array($decision, ['approve', 'reject'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'id and decision are required']);
        exit;
    }

    $request = $reservation->getChangeRequestById($id);
    if (!$request) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Change request not found']);
        exit;
    }

    $ok = $reservation->reviewChangeRequest($id, $decision === 'approve', $_SESSION['user_id']);

    if ($ok) {
        Activity::log('reservation', ucfirst($decision) . 'd reservation change request #' . $id . ' (reservation #' . $request['reservation_id'] . ')');

        if (!empty($request['requested_by'])) {
            $notification = new Notification();
            $notification->sendTo(
                $request['requested_by'],
                'reservation',
                $decision === 'approve' ? 'Change request approved' : 'Change request rejected',
                'Your ' . $request['request_type'] . ' request for reservation #' . $request['reservation_id'] . ' was ' . $decision . 'd by an Admin.',
                $request['reservation_id']
            );
        }
    }

    echo json_encode(['success' => $ok]);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed']);
