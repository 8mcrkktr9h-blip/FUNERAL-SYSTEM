<?php
// Optional. Copy to config/secrets.php and fill in. secrets.php is git-ignored; never commit a real key.
// Easier: paste the key on Management → AI Assistant instead. A key here takes priority over that one.
define('GEMINI_API_KEY', 'your-google-ai-studio-key');

// Pick-up distance (README_PICKUP_DISTANCE.md): free OpenRouteService key from openrouteservice.org.
// Used only by PHP (api/get_distance.php); never sent to the browser.
define('ORS_API_KEY', 'your-openrouteservice-key');
