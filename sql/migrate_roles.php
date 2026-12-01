<?php
require_once __DIR__ . '/../config/database.php';

$db = Database::getInstance()->getConnection();
$db->exec("ALTER TABLE staff MODIFY role ENUM('admin','head_manager','administrative_staff','embalmer','driver','employee','helper') NOT NULL DEFAULT 'administrative_staff'");
echo "Role schema updated.\n";