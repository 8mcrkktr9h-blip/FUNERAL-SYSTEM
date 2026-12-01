<?php
require_once __DIR__ . '/../config/database.php';

$db = Database::getInstance()->getConnection();

$sql = "CREATE TABLE IF NOT EXISTS `deceased_registry` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `reservation_id` int(11) DEFAULT NULL,
    `service_scope` varchar(20) DEFAULT NULL,
    `chapel_id` int(11) DEFAULT NULL,
    `chapel_other_name` varchar(255) DEFAULT NULL,
    `chapel_days` int(11) DEFAULT NULL,
    `chapel_rate` decimal(12,2) DEFAULT NULL,
    `chapel_subtotal` decimal(12,2) DEFAULT NULL,
    `travel_location` text DEFAULT NULL,
    `interment_location` text DEFAULT NULL,
    `interment_date` date DEFAULT NULL,
    `interment_time` time DEFAULT NULL,
    `first_name` varchar(120) NOT NULL,
    `middle_name` varchar(120) DEFAULT NULL,
    `last_name` varchar(120) NOT NULL,
    `suffix` varchar(20) DEFAULT NULL,
    `age` int(11) DEFAULT NULL,
    `gender` varchar(20) DEFAULT NULL,
    `occupation` varchar(150) DEFAULT NULL,
    `date_of_birth` date DEFAULT NULL,
    `date_of_death` date NOT NULL,
    `time_of_death` time DEFAULT NULL,
    `place_of_death` varchar(255) DEFAULT NULL,
    `cause_of_death` varchar(255) DEFAULT NULL,
    `spouse_name` varchar(150) DEFAULT NULL,
    `father_name` varchar(150) DEFAULT NULL,
    `mother_maiden_name` varchar(150) DEFAULT NULL,
    `civil_status` varchar(60) DEFAULT NULL,
    `nationality` varchar(60) DEFAULT NULL,
    `religion` varchar(60) DEFAULT NULL,
    `address` varchar(255) DEFAULT NULL,
    `notes` text,
    `created_by` int(11) DEFAULT NULL,
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_registry_reservation` (`reservation_id`),
    KEY `idx_registry_last_name` (`last_name`),
    KEY `idx_registry_date_of_death` (`date_of_death`),
    KEY `idx_registry_created_by` (`created_by`),
    CONSTRAINT `fk_registry_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_registry_created_by` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

try {
    $db->exec($sql);
    echo "deceased_registry table created or already exists.\n";
} catch (Throwable $e) {
    echo "Failed to create deceased_registry table: " . $e->getMessage() . "\n";
}
