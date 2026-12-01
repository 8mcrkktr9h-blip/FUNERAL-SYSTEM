<?php
/**
 * Fleet Schedule API. Every response is {success, message, data}.
 *
 * GET  ?action=board&start=&end=&view=vehicle|driver[&type=&vehicle_type=&driver_id=&status=&chapel_id=]
 * GET  ?action=conflicts&date=[&to=]
 * GET  ?action=availability&start=&end=&type=[&exclude_trip_id=&reservation_id=]
 * GET  ?action=search&q=            reservations / deceased records for a new trip
 * GET  ?action=prefill&type=&reservation_id=&deceased_id=&pickup_contract_id=&start=
 * GET  ?action=trip&id=
 * GET  ?action=my_schedule
 * POST action=move     trip_id, scheduled_start?, vehicle_id?, driver_id?, confirm=0|1
 * POST action=resize   trip_id, scheduled_end, confirm=0|1
 * POST action=create   trip fields (crew[i][staff_id|crew_role], stops[i][stop_type|location|planned_time])
 * POST action=cancel   trip_id, cancel_reason
 * POST action=save_settings
 *
 * move/resize with confirm=0 only checks: 200 with the new times when the drop is valid, 409 with the
 * conflict list when it is not. confirm=1 re-checks and saves.
 */
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/FleetSchedule.php';

header('Content-Type: application/json');

function fleetJson($status, $success, $message = '', $data = null) {
    http_response_code($status);
    echo json_encode(['success' => $success, 'message' => $message, 'data' => $data]);
    exit;
}

$user = new User();
if (!$user->isLoggedIn()) {
    fleetJson(401, false, 'Unauthorized');
}
if (!fleetCan($user, 'view')) {
    fleetJson(403, false, 'The fleet schedule is not available for your role.');
}
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$isPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    fleetJson(405, false, 'Method not allowed');
}
if ($isPost && !$user->validateCSRFToken($_POST['csrf_token'] ?? '')) {
    fleetJson(403, false, 'Invalid CSRF token');
}

$pdo = Database::getInstance()->getConnection();
ensureFleetSchema($pdo);
$staffId = (int)$_SESSION['user_id'];
$schedule = new FleetSchedule($pdo, $staffId);
$action = (string)($isPost ? ($_POST['action'] ?? '') : ($_GET['action'] ?? 'board'));

$requireManage = static function () use ($user) {
    if (!fleetCan($user, 'manage_trips')) fleetJson(403, false, 'Only office staff can change the fleet schedule.');
};

// Per-user permissions on top of fleetCan(): reads need View, then each change its own action.
require_once __DIR__ . '/../includes/rbac.php';
requirePermission('fleet_schedule', 'view');
if ($isPost) {
    requirePermission('fleet_schedule', [
        'create' => 'create', 'move' => 'edit', 'resize' => 'edit', 'save_settings' => 'edit', 'cancel' => 'delete',
    ][$action] ?? 'edit');
}

try {
    if (!$isPost) {
        switch ($action) {
            case 'board':
                $filters = array_intersect_key($_GET, array_flip(['type', 'vehicle_type', 'driver_id', 'status', 'chapel_id']));
                fleetJson(200, true, '', $schedule->board($_GET['start'] ?? '', $_GET['end'] ?? '', $_GET['view'] ?? 'vehicle', $filters, $user));

            case 'conflicts':
                if (!fleetCan($user, 'view_all')) fleetJson(403, false, 'Only office staff can see the conflict list.');
                fleetJson(200, true, '', $schedule->conflicts($_GET['date'] ?? date('Y-m-d'), $_GET['to'] ?? null));

            case 'availability':
                $requireManage();
                fleetJson(200, true, '', $schedule->availability($_GET['start'] ?? '', $_GET['end'] ?? '', $_GET['type'] ?? '',
                    (int)($_GET['exclude_trip_id'] ?? 0) ?: null, (int)($_GET['reservation_id'] ?? 0) ?: null));

            case 'search':
                $requireManage();
                fleetJson(200, true, '', $schedule->searchCases($_GET['q'] ?? ''));

            case 'prefill':
                $requireManage();
                $type = (string)($_GET['type'] ?? '');
                if (!isset(FLEET_TRIP_TYPES[$type])) fleetJson(400, false, 'Choose a trip type.');
                fleetJson(200, true, '', $schedule->prefill($type, (int)($_GET['reservation_id'] ?? 0), (int)($_GET['deceased_id'] ?? 0),
                    (int)($_GET['pickup_contract_id'] ?? 0), $_GET['start'] ?? null));

            case 'trip':
                $trip = $schedule->trip((int)($_GET['id'] ?? 0));
                if (!$trip || !$schedule->canSee($trip, $user)) fleetJson(404, false, 'Trip not found.');
                fleetJson(200, true, '', $trip);

            case 'my_schedule':
                fleetJson(200, true, '', $schedule->myTrips(7));
        }
        fleetJson(400, false, 'Unknown action');
    }

    switch ($action) {
        case 'move':
        case 'resize':
            $requireManage();
            $tripId = (int)($_POST['trip_id'] ?? 0);
            $in = $action === 'resize'
                ? ['scheduled_end' => $_POST['scheduled_end'] ?? '']
                : array_intersect_key($_POST, array_flip(['scheduled_start', 'vehicle_id', 'driver_id']));
            if (empty($_POST['confirm'])) {
                [$trip, $changes, $conflicts] = $schedule->preview($tripId, $in);
                if ($conflicts) {
                    fleetJson(409, false, implode(' ', array_column($conflicts, 'message')), ['conflicts' => $conflicts]);
                }
                fleetJson(200, true, 'This slot is free.', ['trip_code' => $trip['trip_code'], 'changes' => $changes]);
            }
            $result = $schedule->apply($tripId, $in, $user, $action);
            fleetJson(200, true, $result['pending_approval']
                ? 'Change sent for approval. The trip stays where it is until an Admin or Head Manager approves it.'
                : ($action === 'resize' ? 'Trip resized.' : 'Trip moved.'), $result);

        case 'create':
            $requireManage();
            $trip = $schedule->create($_POST);
            fleetJson(200, true, 'Trip ' . $trip['trip_code'] . ' scheduled.', $trip);

        case 'cancel':
            $requireManage();
            $trip = $schedule->cancel((int)($_POST['trip_id'] ?? 0), $_POST['cancel_reason'] ?? '', $user);
            fleetJson(200, true, 'Trip ' . $trip['trip_code'] . ' cancelled.', $trip);

        case 'save_settings':
            if (!fleetCan($user, 'manage_settings')) fleetJson(403, false, 'Only an Admin or Head Manager can change fleet settings.');
            saveFleetSettings($pdo, $_POST, $staffId);
            Activity::log('settings', 'Updated fleet schedule settings (durations, buffer, working hours)');
            fleetJson(200, true, 'Fleet settings saved.', getFleetSettings($pdo));
    }
    fleetJson(400, false, 'Unknown action');
} catch (FleetConflictException $e) {
    fleetJson(409, false, $e->getMessage(), ['conflicts' => $e->conflicts]);
} catch (InvalidArgumentException $e) {
    fleetJson(400, false, $e->getMessage());
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('fleet_schedule api error: ' . $e->getMessage());
    fleetJson(500, false, 'Server error — nothing was changed.');
} catch (RuntimeException $e) {
    fleetJson(409, false, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('fleet_schedule api error: ' . $e->getMessage());
    fleetJson(500, false, 'Server error — nothing was changed.');
}
