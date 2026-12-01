<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../classes/Schedule.php';
require_once __DIR__ . '/../classes/Activity.php';
require_once __DIR__ . '/../classes/HoldingAssignment.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';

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

// Only staff with reservation/scheduling access may operate the chapel monitor
if (!$user->isAdmin() && !$user->isHeadManager() && !$user->isOfficeStaff()) {
    try {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT can_manage_reservations FROM staff WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $canManage = (int)($stmt->fetchColumn() ?: 0);
        if (!$canManage) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have access to manage chapel status.']);
            exit;
        }
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Server error']);
        exit;
    }
}

// Check-in and extend change chapel schedules.
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('scheduling', 'edit');

$chapel = new Chapel();
$action = $_POST['action'] ?? '';

try {
    ensureChapelScheduleSchema(Database::getInstance()->getConnection());
    switch ($action) {
        case 'checkin':
            $scheduleId = (int)($_POST['schedule_id'] ?? 0);
            if (!$scheduleId) throw new Exception('schedule_id is required');
            $ok = $chapel->checkIn($scheduleId);
            if ($ok) Activity::log('schedule', 'Checked in chapel usage for schedule #' . $scheduleId);
            echo json_encode(['success' => $ok]);
            break;

        case 'extend':
            $scheduleId = (int)($_POST['schedule_id'] ?? 0);
            if (!$scheduleId) throw new Exception('schedule_id is required');
            // Extensions are whole 24-hour blocks: +1 day = +24h to scheduled_end.
            $extensionDays = (int)($_POST['days'] ?? 0);
            if ($extensionDays < 1 || $extensionDays > 3) throw new Exception('Extensions are 1 to 3 days (24-hour blocks).');
            $hours = $extensionDays * 24;
            $reason = trim((string)($_POST['reason'] ?? ''));
            // Emergency override of the wake-end lock: Admin only, reason required, logged as is_override.
            $override = ($_POST['override'] ?? '') === '1';
            if ($override && !$user->isAdmin()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Only an Admin can override the wake-end lock.']);
                break;
            }
            if (!$user->isAdmin() && !$user->isHeadManager()) {
                $db = Database::getInstance()->getConnection();
                $stmt = $db->prepare('SELECT id, chapel_id, date, status, scheduled_start, scheduled_end, time_in, end_finalized FROM schedules WHERE id = ?');
                $stmt->execute([$scheduleId]);
                $current = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$current || empty($current['time_in']) || empty($current['scheduled_end'])) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Only an active checked-in schedule can be extended.']);
                    break;
                }
                // Refuse up front when a family is waiting and the end is locked (approval would refuse it too).
                require_once __DIR__ . '/../classes/HoldingAssignment.php';
                $rule = (new HoldingAssignment($db))->extensionRule($current);
                if (!$rule['allowed']) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => $rule['message']]);
                    break;
                }
                $oldEnd = new DateTime($current['scheduled_end']);
                $newEnd = (clone $oldEnd)->modify('+' . $hours . ' hours');
                $scheduleModel = new Schedule();
                if (!$scheduleModel->isRoomAvailable(
                    (int)$current['chapel_id'],
                    (string)$current['date'],
                    1,
                    $scheduleId,
                    $oldEnd->format('Y-m-d H:i:s'),
                    $newEnd->format('Y-m-d H:i:s')
                )) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'The requested extension conflicts with another chapel booking.']);
                    break;
                }
                $requestId = $scheduleModel->createChangeRequest(
                    $scheduleId,
                    (int)$_SESSION['user_id'],
                    'extension',
                    ['scheduled_end' => $newEnd->format('Y-m-d H:i:s'), 'status' => $current['status']],
                    $reason !== '' ? $reason : "{$extensionDays}-day (" . $hours . "h) chapel extension"
                );
                if (!$requestId) {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'message' => 'Unable to submit the chapel extension request.']);
                    break;
                }
                Activity::log('schedule', "Requested a {$hours}-hour chapel extension for schedule #{$scheduleId}");
                echo json_encode([
                    'success' => true,
                    'pending_approval' => true,
                    'message' => 'Chapel extension request submitted for Admin or Head Manager approval.',
                ]);
                break;
            }
            $ok = $chapel->extendSchedule($scheduleId, $hours, (int)$_SESSION['user_id'], $reason, $override);
            if ($ok) {
                Activity::log('schedule', "Extended chapel usage for schedule #{$scheduleId} by {$hours} hour(s)"
                    . ($override ? ' — ADMIN OVERRIDE of the wake-end lock: ' . $reason : ''));
                echo json_encode(['success' => true]);
            } else {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'locked' => $chapel->lastError === HoldingAssignment::LOCKED_MESSAGE,
                    'message' => $chapel->lastError ?: 'Extension conflicts with another chapel booking or the schedule is not currently checked in.',
                ]);
            }
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action']);
    }
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
