<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Notification.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// User Permissions → Notifications: separate View/Edit for user (targeted) and system (broadcast) items.
require_once __DIR__ . '/../includes/rbac.php';
$can = [
    'user'   => ['view' => currentUserCan('notifications_user', 'view'),   'edit' => currentUserCan('notifications_user', 'edit')],
    'system' => ['view' => currentUserCan('notifications_system', 'view'), 'edit' => currentUserCan('notifications_system', 'edit')],
];
function notifForbidden($message) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}
if (!$can['user']['view'] && !$can['system']['view']) {
    notifForbidden("You don't have permission to view notifications.");
}

$method = $_SERVER['REQUEST_METHOD'];
$staffId = $_SESSION['user_id'];
$notification = new Notification();

if ($method === 'GET') {
    // Fleet: 1-hour departure reminders ride on this poll (no cron needed); each trip is reminded once.
    try {
        require_once __DIR__ . '/../classes/FleetTrip.php';
        (new FleetTrip())->sendDueReminders();
    } catch (Throwable $e) {
        error_log('fleet reminders: ' . $e->getMessage());
    }

    $unreadOnly = isset($_GET['unread_only']) && $_GET['unread_only'] === '1';
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;

    echo json_encode([
        'success' => true,
        'unread_count' => $notification->getUnreadCount($staffId, $can['user']['view'], $can['system']['view']),
        'notifications' => $notification->listForStaff($staffId, $limit, $unreadOnly, $can['user']['view'], $can['system']['view']),
        'can' => $can,
    ]);
    exit;
}

if ($method === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!$user->validateCSRFToken($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $id = (int)($_POST['id'] ?? 0);
        $kind = $id ? $notification->kindOf($id) : null;
        if ($kind === null) {
            echo json_encode(['success' => false, 'message' => 'Notification not found']);
            exit;
        }
        if (!$can[$kind]['edit']) notifForbidden("You don't have permission to mark {$kind} notifications as read.");
        $ok = $notification->markRead($id, $staffId);
        echo json_encode(['success' => $ok]);
        exit;
    }

    if ($action === 'mark_all_read') {
        if (!$can['user']['edit'] && !$can['system']['edit']) {
            notifForbidden("You don't have permission to mark notifications as read.");
        }
        // Only the kinds this user may edit (and see).
        $ok = $notification->markAllRead($staffId,
            $can['user']['edit'] && $can['user']['view'],
            $can['system']['edit'] && $can['system']['view']);
        echo json_encode(['success' => $ok]);
        exit;
    }

    if ($action === 'acknowledge_reservation') {
        if (!$can['system']['edit']) notifForbidden("You don't have permission to acknowledge reservation alerts.");
        $reservationId = (int)($_POST['reservation_id'] ?? 0);
        $ok = $reservationId ? $notification->acknowledgeReservation($reservationId, $staffId) : false;
        echo json_encode(['success' => $ok]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action']);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed']);
