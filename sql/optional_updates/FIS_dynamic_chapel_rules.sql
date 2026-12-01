-- Run once after backing up fis_main. Adds configuration only; does not alter old records.
CREATE TABLE IF NOT EXISTS package_chapel_rules (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 package_id INT NOT NULL,
 service_id INT NOT NULL,
 chapel_id INT NOT NULL,
 activation_condition VARCHAR(40) NOT NULL DEFAULT 'chapel_selected',
 benefit_type ENUM('regular','discounted','free') NOT NULL DEFAULT 'regular',
 benefit_days INT UNSIGNED NOT NULL DEFAULT 0,
 discounted_daily_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
 charge_mode ENUM('additional','included') NOT NULL DEFAULT 'additional',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_package_service_room (package_id, service_id, chapel_id),
 KEY idx_package_room (package_id, chapel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
