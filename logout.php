<?php
session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/classes/User.php';

$user = new User();
$user->logout(); // logs the activity, clears session & cookie

header('Location: index.php');
exit;