-- Import ONCE after backing up fis_main.
-- Existing service package rows are retained unchanged.
-- Enter each package's verified casket type in Package Management after import.
ALTER TABLE `service_packages`
    ADD COLUMN IF NOT EXISTS `casket_type` VARCHAR(150) NULL DEFAULT NULL AFTER `base_price`;
