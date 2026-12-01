-- Versioned pick-up contract pricing + terms.
-- Saving in the app INSERTs version_no + 1 and makes it the only active row; old rows are never updated.
-- includes/pickup_contract_schema.php (ensurePickupContractVersions) applies the same changes on first use.
-- Safe to run more than once. Back up your database first.

CREATE TABLE IF NOT EXISTS pickup_contract_versions (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    version_no INT NOT NULL,
    flat_fee DECIMAL(10,2) NOT NULL,
    included_km DECIMAL(6,2) NOT NULL,
    excess_rate DECIMAL(10,2) NOT NULL,
    minimum_charge DECIMAL(10,2) NULL,
    round_trip_default TINYINT(1) NOT NULL DEFAULT 0,
    retrieval_fee DECIMAL(10,2) NOT NULL,           -- MAX(flat_fee, minimum_charge), computed by PHP on save
    terms TEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pcv_version (version_no),
    KEY idx_pcv_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each pick-up contract remembers the version it was signed with.
DROP PROCEDURE IF EXISTS fis_add_contract_version_col;
DELIMITER //
CREATE PROCEDURE fis_add_contract_version_col()
BEGIN
    DECLARE CONTINUE HANDLER FOR 1060 BEGIN END; -- duplicate column
    DECLARE CONTINUE HANDLER FOR 1061 BEGIN END; -- duplicate key
    ALTER TABLE pickup_contracts ADD COLUMN contract_version_id INT NULL;
    ALTER TABLE pickup_contracts ADD KEY idx_pc_version (contract_version_id);
END //
DELIMITER ;
CALL fis_add_contract_version_col();
DROP PROCEDURE fis_add_contract_version_col;

-- Version 1 = the current settings from app_settings (only if no version exists yet).
INSERT INTO pickup_contract_versions
    (version_no, flat_fee, included_km, excess_rate, minimum_charge, round_trip_default, retrieval_fee, terms, is_active, created_by)
SELECT 1,
       CAST(COALESCE(f.setting_value, '5000') AS DECIMAL(10,2)),
       CAST(COALESCE(NULLIF(k.setting_value, '0.00'), '25') AS DECIMAL(6,2)),
       CAST(COALESCE(r.setting_value, '0') AS DECIMAL(10,2)),
       NULLIF(CAST(COALESCE(m.setting_value, '0') AS DECIMAL(10,2)), 0),
       IF(COALESCE(rt.setting_value, '0') = '1', 1, 0),
       GREATEST(CAST(COALESCE(f.setting_value, '5000') AS DECIMAL(10,2)), CAST(COALESCE(m.setting_value, '0') AS DECIMAL(10,2))),
       COALESCE(t.setting_value, ''),
       1,
       COALESCE(f.updated_by, t.updated_by)
FROM (SELECT 1 AS one) x
LEFT JOIN app_settings f  ON f.setting_key  = 'pickup_retrieval_fee'
LEFT JOIN app_settings k  ON k.setting_key  = 'pickup_included_km'
LEFT JOIN app_settings r  ON r.setting_key  = 'pickup_rate_per_km'
LEFT JOIN app_settings m  ON m.setting_key  = 'pickup_min_charge'
LEFT JOIN app_settings rt ON rt.setting_key = 'pickup_round_trip_default'
LEFT JOIN app_settings t  ON t.setting_key  = 'pickup_contract_terms'
WHERE NOT EXISTS (SELECT 1 FROM pickup_contract_versions);

-- Existing contracts were signed before versioning; link them to version 1 for reference.
-- (Their own fee breakdown columns remain the source of truth for what they were charged.)
UPDATE pickup_contracts
SET contract_version_id = (SELECT id FROM pickup_contract_versions WHERE version_no = 1)
WHERE contract_version_id IS NULL;
