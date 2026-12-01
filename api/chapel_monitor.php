<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';
require_once __DIR__ . '/../includes/chapel_card.php';
date_default_timezone_set('Asia/Manila');

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    $db = Database::getInstance()->getConnection();
    ensureChapelScheduleSchema($db);
    // Lock wake ends with a family waiting and confirm their chapel (same job as tools/finalize_wake_ends.php).
    require_once __DIR__ . '/../classes/HoldingAssignment.php';
    try {
        (new HoldingAssignment($db))->runFinalizer();
    } catch (Throwable $e) {
        error_log('Holding finalizer (monitor) failed: ' . $e->getMessage());
    }
    $month = (int)($_GET['month'] ?? date('n'));
    $year = (int)($_GET['year'] ?? date('Y'));
    if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Invalid calendar period.']);
        exit;
    }
    $firstDay = sprintf('%04d-%02d-01', $year, $month);
    $afterLastDay = date('Y-m-d', strtotime($firstDay . ' +1 month'));
    $stmt = $db->prepare("
        SELECT s.id, s.date, s.chapel_id, s.reservation_id, s.status,
               s.embalmer_id, s.driver_id,
               s.client_name, s.time_in, s.is_extended,
               COALESCE(r.family_name, s.client_name) AS family_name,
               s.scheduled_start, s.scheduled_end, ch.name AS chapel_name,
               st.name AS service_name, r.status AS reservation_status,
               emb.username AS embalmer_name, drv.username AS driver_name
        FROM schedules s
        LEFT JOIN reservations r ON r.id = s.reservation_id
        LEFT JOIN chapels ch ON ch.id = s.chapel_id
        LEFT JOIN service_types st ON st.id = r.service_type_id
        LEFT JOIN staff emb ON emb.id = s.embalmer_id
        LEFT JOIN staff drv ON drv.id = s.driver_id
        WHERE COALESCE(s.scheduled_start, TIMESTAMP(s.date, '00:00:00')) < ?
          AND COALESCE(s.scheduled_end, DATE_ADD(TIMESTAMP(s.date, '00:00:00'), INTERVAL 1 DAY)) > ?
        ORDER BY s.scheduled_start ASC, s.id ASC
    ");
    $stmt->execute([$afterLastDay, $firstDay]);
    $extensionRequests = (int)$db->query("
        SELECT COUNT(*) FROM schedule_change_requests
        WHERE status = 'pending' AND request_type = 'extension'
    ")->fetchColumn();
    // Same status rules (Chapel::buildCard) and same markup (includes/chapel_card.php) as the page.
    $chapels = (new Chapel())->getAll();
    ob_start();
    renderChapelMap($chapels, chapelRoomPalette(array_values($chapels))['colors']);
    $mapHtml = ob_get_clean();
    echo json_encode([
        'success' => true,
        'data' => $chapels,
        'map_html' => $mapHtml,
        'calendar' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'extension_requests' => $extensionRequests,
    ]);
} catch (Throwable $e) {
    error_log('Chapel monitor refresh failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to refresh chapel monitoring information.']);
}
