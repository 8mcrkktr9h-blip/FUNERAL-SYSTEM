<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';

header('Content-Type: application/json');

/**
 * GET ?q=address → { success, results: [{ label, lat, lng }] }
 * Philippine address suggestions from OpenStreetMap Nominatim (free, no key). Going through the server
 * lets us send an identifying User-Agent and keep to Nominatim's 1 request/second usage policy
 * (https://operations.osmfoundation.org/policies/nominatim/); repeat searches are cached for the session.
 */
$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 3 || mb_strlen($q) > 200) {
    echo json_encode(['success' => true, 'results' => []]);
    exit;
}

$cacheKey = mb_strtolower($q);
$_SESSION['geocode_cache'] = $_SESSION['geocode_cache'] ?? [];
if (isset($_SESSION['geocode_cache'][$cacheKey])) {
    echo json_encode(['success' => true, 'results' => $_SESSION['geocode_cache'][$cacheKey]]);
    exit;
}

// At most one request per second from this app (shared by every user through a lock file).
$lockPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fis_nominatim.lock';
$lock = fopen($lockPath, 'c+');
if ($lock && flock($lock, LOCK_EX)) {
    $last = (float)stream_get_contents($lock);
    $wait = 1.05 - (microtime(true) - $last);
    if ($wait > 0) usleep((int)($wait * 1000000));
}
session_write_close(); // don't block the user's other requests while waiting on the network

$url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
    'q' => $q,
    'countrycodes' => 'ph',
    'format' => 'jsonv2',
    'limit' => 6,
    'addressdetails' => 0,
]);
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_HTTPHEADER => ['Accept: application/json', 'Accept-Language: en'],
    CURLOPT_USERAGENT => 'SanGuillermoFuneralServices-FIS/1.0 (' . APP_URL . ')',
]);
$raw = curl_exec($ch);
$httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($lock) {
    ftruncate($lock, 0);
    rewind($lock);
    fwrite($lock, (string)microtime(true));
    flock($lock, LOCK_UN);
    fclose($lock);
}

$rows = is_string($raw) ? json_decode($raw, true) : null;
if ($httpStatus !== 200 || !is_array($rows)) {
    error_log('geocode: Nominatim failed (' . $httpStatus . ')');
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Address search is unavailable right now. Pin the spot on the map.']);
    exit;
}

$results = array_map(static function ($row) {
    return ['label' => (string)$row['display_name'], 'lat' => (float)$row['lat'], 'lng' => (float)$row['lon']];
}, $rows);

session_start();
$_SESSION['geocode_cache'][$cacheKey] = $results;
if (count($_SESSION['geocode_cache']) > 100) array_shift($_SESSION['geocode_cache']);
echo json_encode(['success' => true, 'results' => $results]);
