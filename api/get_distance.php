<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../includes/pickup_contract_schema.php';

header('Content-Type: application/json');

/**
 * GET ?lat=…&lng=…[&round_trip=1]
 * → { success, km, fee, breakdown } — one-way driving distance from the chapel (CHAPEL_LAT/LNG) to the
 *   pick-up point via OpenRouteService (free; driving-car), and the retrieval fee for it
 *   (computePickupFee, the same rule used on save). The key (ORS_API_KEY) stays on the server.
 * Errors: { success: false, message } — the form then asks staff to type the km.
 */
$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

function distanceError($status, $message) {
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

$lat = filter_var($_GET['lat'] ?? '', FILTER_VALIDATE_FLOAT);
$lng = filter_var($_GET['lng'] ?? '', FILTER_VALIDATE_FLOAT);
if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    distanceError(422, 'Invalid pick-up location.');
}
if (CHAPEL_LAT === null || CHAPEL_LNG === null || ORS_API_KEY === '') {
    error_log('get_distance: set CHAPEL_LAT/CHAPEL_LNG in config/config.php and ORS_API_KEY in config/secrets.php.');
    distanceError(503, 'Distance lookup is not set up yet.');
}

// OpenRouteService takes [longitude, latitude] pairs.
$body = json_encode(['coordinates' => [[(float)CHAPEL_LNG, (float)CHAPEL_LAT], [$lng, $lat]], 'units' => 'm']);
$ch = curl_init('https://api.openrouteservice.org/v2/directions/driving-car');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Accept: application/json',
        'Authorization: ' . ORS_API_KEY,
    ],
]);
$raw = curl_exec($ch);
$httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

$response = is_string($raw) ? json_decode($raw, true) : null;
if ($raw === false || !is_array($response)) {
    error_log('get_distance: OpenRouteService unreachable (' . $httpStatus . ') ' . $curlError);
    distanceError(502, 'Could not reach the map service.');
}
if ($httpStatus !== 200) {
    // 404 / code 2010: the point is too far from any road (e.g. pinned in the sea or a rice field).
    error_log('get_distance: OpenRouteService ' . $httpStatus . ' ' . substr((string)$raw, 0, 300));
    distanceError($httpStatus === 404 ? 422 : 502, $httpStatus === 404
        ? 'No road found near that pin. Move it closer to a road.'
        : 'The map service could not compute the distance.');
}
$meters = $response['routes'][0]['summary']['distance'] ?? null;
if (!is_numeric($meters)) {
    distanceError(422, 'No driving route found to that location.');
}

$km = round((float)$meters / 1000, 2);
$pdo = Database::getInstance()->getConnection();
$settings = getPickupContractSettings($pdo);
$roundTrip = isset($_GET['round_trip']) ? $_GET['round_trip'] === '1' : $settings['round_trip_default'];
$breakdown = computePickupFee($settings, $km, $roundTrip);
echo json_encode(['success' => true, 'km' => $km, 'fee' => $breakdown['total'], 'breakdown' => $breakdown]);
