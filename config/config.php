<?php
// Application Configuration

// Application Settings
define('APP_NAME', 'Funeral Home Service Reservation and Inventory Management System with Service Demand Trend Analysis');
define('APP_SHORT_NAME', 'Funeral Home Service');
define('APP_TAGLINE', 'Honoring life with dignity');
define('APP_URL', 'http://localhost');

// Data Storage Path
define('DATA_PATH', __DIR__ . '/../data/');

// Session Settings
define('SESSION_LIFETIME', 3600); // 1 hour
define('REMEMBER_ME_LIFETIME', 2592000); // 30 days

// Security Settings
define('CSRF_TOKEN_NAME', 'csrf_token');
define('PASSWORD_MIN_LENGTH', 6);

// Pagination Settings
define('ITEMS_PER_PAGE', 10);

// Date & Time Format
define('DATE_FORMAT', 'Y-m-d');
define('TIME_FORMAT', 'H:i:s');
define('DATETIME_FORMAT', 'Y-m-d H:i:s');
define('APP_TIMEZONE', 'Asia/Singapore');
date_default_timezone_set(APP_TIMEZONE);

// Upload Settings
define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('MAX_FILE_SIZE', 5242880); // 5MB

// Forecast Settings
define('FORECAST_MONTHS_BACK', 12);
define('MOVING_AVERAGE_PERIOD', 3);

// Database defaults (update to match your MySQL setup)
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'fis_main');
define('DB_USER', 'root');
define('DB_PASS', '');
// Enable using MySQL database instead of JSON datastore. Set to false to keep JSON files.
define('USE_DB', true);

// Pick-up distance (README_PICKUP_DISTANCE.md). Free services: OpenStreetMap map + address search
// (api/geocode.php) and OpenRouteService driving distance (api/get_distance.php) from the chapel to the
// pinned pick-up point. Set the chapel's coordinates (right-click it in Google Maps or openstreetmap.org
// to copy them). The fee rule (₱ base, included km, ₱ per excess km) is on
// Management → Pick-up Contract Settings. The OpenRouteService key lives in config/secrets.php.
define('CHAPEL_NAME', 'St. Peter Chapel');
define('CHAPEL_LAT', 8.4984885);
define('CHAPEL_LNG', 124.5994193);

// Billing: highlight unpaid accounts this many days before their due date (pages/billing.php).
define('BILLING_DUE_SOON_DAYS', 2);

// Holding room (classes/HoldingAssignment.php, README_HOLDING_ROOM.md).
define('HOLDING_CLEANING_BUFFER_MINUTES', 60); // room turnover between the current wake's end and the transfer
define('HOLDING_MAX_HOURS', 48);               // longest a family may wait in holding
define('WAKE_END_LOCK_HOURS', 48);             // with a family waiting, the wake end locks this close to it
define('HOLDING_RATE_MODE', 'free');           // 'free', 'hourly' or 'daily' (per started 24 hours)
define('HOLDING_RATE_AMOUNT', 0);              // pesos per hour / per day when not free

// AI Assistant (Google Gemini). The API key never lives in this file: save it on
// Management → AI Assistant, or put it in config/secrets.php (git-ignored, see
// secrets.example.php) or the GEMINI_API_KEY environment variable.
if (file_exists(__DIR__ . '/secrets.php')) {
    require_once __DIR__ . '/secrets.php';
}
if (!defined('GEMINI_API_KEY')) {
    define('GEMINI_API_KEY', (string)getenv('GEMINI_API_KEY'));
}
// OpenRouteService (free, openrouteservice.org): driving distance for pick-ups. Used only in PHP.
if (!defined('ORS_API_KEY')) {
    define('ORS_API_KEY', (string)getenv('ORS_API_KEY'));
}
define('AI_ASSISTANT_MODEL', 'gemini-3.8-flash');
// Tried in order when the main model is busy (HTTP 429/500/503).
define('AI_ASSISTANT_FALLBACK_MODELS', 'gemini-3.7-flash,gemini-flash-latest');
define('AI_ASSISTANT_MAX_TOOL_ROUNDS', 5);
define('AI_ASSISTANT_RATE_LIMIT', 20);        // messages per user per minute
define('AI_ASSISTANT_TIMEZONE', 'Asia/Manila');
