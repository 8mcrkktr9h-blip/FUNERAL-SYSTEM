<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../classes/ChapelTime.php';
require_once __DIR__ . '/../classes/HoldingAssignment.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';

header('Content-Type: application/json');

/**
 * Holding room API.
 *   GET  ?action=decide&start=YYYY-MM-DDTHH:MM&(days=N|end=…)&preferred_chapel_id=ID
 *        [&exclude_registry_id=ID][&exclude_reservation_id=ID]
 *        → Chapel::decidePlacement: { decision: book|choose|hold_required, rooms, hold, next_available }
 *   GET  ?action=list → active holds (holding/confirmed) for the chapel monitor
 *   POST action=transfer|cancel|switch, id, [reason], [chapel_id], csrf_token
 */
$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    $db = Database::getInstance()->getConnection();
    ensureChapelScheduleSchema($db);
    $holding = new HoldingAssignment($db, (int)$_SESSION['user_id']);
    $action = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? '') : ($_GET['action'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if ($action === 'decide') {
            $start = parseChapelScheduleDateTime((string)($_GET['start'] ?? ''));
            if (!$start) throw new InvalidArgumentException('Enter a valid start date and time.');
            if (isset($_GET['days']) && $_GET['days'] !== '') {
                $days = filter_var($_GET['days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 30]]);
                if (!$days) throw new InvalidArgumentException('Days must be a whole number from 1 to 30.');
                $end = ChapelTime::endFromBlocks($start->format('Y-m-d H:i:s'), $days);
            } else {
                $end = parseChapelScheduleDateTime((string)($_GET['end'] ?? ''));
                if (!$end || $end <= $start) throw new InvalidArgumentException('The end must be after the start.');
            }
            $result = (new Chapel())->decidePlacement(
                (int)($_GET['preferred_chapel_id'] ?? 0),
                $start->format('Y-m-d H:i:s'),
                $end->format('Y-m-d H:i:s'),
                (int)($_GET['exclude_registry_id'] ?? 0),
                (int)($_GET['exclude_reservation_id'] ?? 0)
            );
            $result['next_available'] = $result['next_available'] ? date('Y-m-d\TH:i', strtotime($result['next_available'])) : null;
            echo json_encode(['success' => true] + $result);
            exit;
        }
        if ($action === 'list') {
            echo json_encode(['success' => true, 'holds' => array_map('holdingRowForUi', $holding->listActive())]);
            exit;
        }
        throw new InvalidArgumentException('Unknown action.');
    }

    if (!$user->validateCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit;
    }
    require_once __DIR__ . '/../includes/rbac.php';
    requirePermission('scheduling', 'edit');
    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) throw new InvalidArgumentException('Select a hold.');

    switch ($action) {
        case 'transfer':
            $holding->markTransferred($id);
            echo json_encode(['success' => true, 'message' => 'Marked as transferred. The family is checked in to its chapel.']);
            break;
        case 'cancel':
            $holding->cancel($id, (string)($_POST['reason'] ?? ''));
            echo json_encode(['success' => true, 'message' => 'Hold cancelled.']);
            break;
        case 'switch':
            $chapelId = (int)($_POST['chapel_id'] ?? 0);
            if ($chapelId < 1) throw new InvalidArgumentException('Select a chapel.');
            $holding->switchToChapel($id, $chapelId);
            echo json_encode(['success' => true, 'message' => 'Moved to the selected chapel and checked in.']);
            break;
        default:
            throw new InvalidArgumentException('Unknown action.');
    }
} catch (InvalidArgumentException | DomainException | ChapelBookingException $e) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Holding API failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to process the holding request right now.']);
}

/** Labels the monitor shows: FINAL/TENTATIVE, expected transfer, wait so far. */
function holdingRowForUi(array $h) {
    return [
        'id' => (int)$h['id'],
        'status' => $h['status'],
        'reason' => $h['reason'],
        'family_name' => $h['family_name'] ?: 'Family',
        'deceased_name' => $h['deceased_name'] ?: null,
        'holding_room_name' => $h['holding_room_name'],
        'preferred_chapel_name' => $h['preferred_chapel_name'] ?: 'Any chapel',
        'target_chapel_name' => $h['target_chapel_name'],
        'hold_start' => $h['hold_start'],
        'expected_transfer_at' => $h['expected_transfer_at'],
        'expected_transfer_label' => $h['expected_transfer_at'] ? date('M j, g:i A', strtotime($h['expected_transfer_at'])) : null,
        'end_final' => (int)$h['blocking_end_finalized'] === 1 || $h['status'] === 'confirmed',
        'duration_minutes' => (int)$h['duration_minutes'],
    ];
}
