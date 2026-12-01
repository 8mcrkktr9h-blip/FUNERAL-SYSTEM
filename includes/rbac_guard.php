<?php
// Include right after session_start(), before any POST handling: requires View on the current page.
// Not logged in is left to the page itself (it redirects to the login page).
require_once __DIR__ . '/rbac.php';

if (!empty($_SESSION['user_id'])) {
    requirePermission(basename($_SERVER['PHP_SELF'], '.php'), 'view');
}
