-- Tiered mileage-based pick-up / retrieval fee.
--   effective_km = distance × 2 when round trip
--   total        = MAX(min_charge, flat_fee + MAX(0, effective_km − included_km) × excess_rate)
-- Optional: includes/pickup_contract_schema.php applies the table changes automatically on first use.
-- Settings stay in the existing app_settings table:
--   pickup_retrieval_fee = flat fee, pickup_included_km = included distance,
--   pickup_rate_per_km = excess rate per km, pickup_min_charge, pickup_round_trip_default.
-- Back up your database first.

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('pickup_included_km', '25.00'),
    ('pickup_rate_per_km', '0.00'),
    ('pickup_min_charge', '0.00'),
    ('pickup_round_trip_default', '0');

-- Pricing rule: ₱3,500.00 for the first 25 km, ₱200.00 per km after. (Also editable in Pick-up Contract settings.)
UPDATE app_settings SET setting_value = '3500.00' WHERE setting_key = 'pickup_retrieval_fee';
UPDATE app_settings SET setting_value = '25.00'   WHERE setting_key = 'pickup_included_km';
UPDATE app_settings SET setting_value = '200.00'  WHERE setting_key = 'pickup_rate_per_km';

-- Retrieval Fee Amount: standard fee within the included distance = MAX(flat fee, minimum charge).
-- The app recomputes and saves this on every settings save; this only sets the starting value.
INSERT INTO app_settings (setting_key, setting_value)
SELECT 'pickup_retrieval_fee_amount',
       CAST(GREATEST(CAST(f.setting_value AS DECIMAL(10,2)), CAST(COALESCE(m.setting_value, '0') AS DECIMAL(10,2))) AS CHAR)
FROM app_settings f LEFT JOIN app_settings m ON m.setting_key = 'pickup_min_charge'
WHERE f.setting_key = 'pickup_retrieval_fee'
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- Breakdown saved on each contract at signing. retrieval_fee is still the amount actually charged.
-- Each column is added only if missing, so this file is safe to run more than once.
DROP PROCEDURE IF EXISTS fis_add_pickup_fee_columns;
DELIMITER //
CREATE PROCEDURE fis_add_pickup_fee_columns()
BEGIN
    DECLARE CONTINUE HANDLER FOR 1060 BEGIN END; -- duplicate column: already added
    ALTER TABLE pickup_contracts ADD COLUMN distance_km DECIMAL(8,2) NULL;
    ALTER TABLE pickup_contracts ADD COLUMN round_trip TINYINT(1) NULL;
    ALTER TABLE pickup_contracts ADD COLUMN base_fee DECIMAL(10,2) NULL;
    ALTER TABLE pickup_contracts ADD COLUMN included_km DECIMAL(6,2) NULL;
    ALTER TABLE pickup_contracts ADD COLUMN rate_per_km DECIMAL(10,2) NULL;
    ALTER TABLE pickup_contracts ADD COLUMN min_charge DECIMAL(10,2) NULL;
    ALTER TABLE pickup_contracts ADD COLUMN computed_fee DECIMAL(10,2) NULL;
    ALTER TABLE pickup_contracts ADD COLUMN fee_overridden TINYINT(1) NOT NULL DEFAULT 0;
END //
DELIMITER ;
CALL fis_add_pickup_fee_columns();
DROP PROCEDURE fis_add_pickup_fee_columns;
