<?php
session_start();
require_once __DIR__ . '/../classes/User.php';

$user = new User();
$user->logout();

// Redirect to login page
header('Location: ../index.php');
exit;
