-- Chapel Only registration mode for the deceased registry.
-- Existing records default to 'full_service', so their behavior is unchanged.
-- DeceasedRegistry::ensureTableExists() and ensureDeceasedServiceEquipmentTable()
-- apply the same changes automatically; this file is for running them manually.

ALTER TABLE deceased_registry
    ADD COLUMN IF NOT EXISTS registration_type VARCHAR(20) NOT NULL DEFAULT 'full_service' AFTER service_scope,
    ADD COLUMN IF NOT EXISTS chapel_id INT NULL,
    ADD COLUMN IF NOT EXISTS wake_start DATETIME NULL,
    ADD COLUMN IF NOT EXISTS wake_end DATETIME NULL,
    ADD COLUMN IF NOT EXISTS informant_name VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS informant_relationship VARCHAR(30) NULL,
    ADD COLUMN IF NOT EXISTS informant_contact VARCHAR(50) NULL,
    ADD COLUMN IF NOT EXISTS informant_address TEXT NULL,
    ADD COLUMN IF NOT EXISTS burial_place VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS burial_datetime DATETIME NULL;

-- Chapel Only equipment rows are not tied to a service package.
ALTER TABLE deceased_service_equipment
    MODIFY COLUMN service_package_id INT NULL;
