-- Equipment tracking: handler per transaction, optional location override, and a status/activity log.
-- A transaction = one deceased_registry row; its items are equipment_movements rows.
-- Location normally comes from the interment record (deceased_registry.service_scope / chapel_id /
-- chapel_other_name / interment_location); location_name / location_address hold an OVERRIDE only.
-- Rooms come from the existing `chapels` table; the chapel's street address is app_settings 'branch_address'.
-- includes/equipment_tracking.php applies the same table changes automatically on first use.
-- Safe to run more than once. Back up your database first.

-- 1) Columns on deceased_registry --------------------------------------------------------------
DROP PROCEDURE IF EXISTS fis_add_equipment_tracking_cols;
DELIMITER //
CREATE PROCEDURE fis_add_equipment_tracking_cols()
BEGIN
    DECLARE CONTINUE HANDLER FOR 1060 BEGIN END; -- duplicate column: already added
    ALTER TABLE deceased_registry ADD COLUMN handled_by INT NULL;
    ALTER TABLE deceased_registry ADD COLUMN location_name VARCHAR(150) NULL;     -- override only
    ALTER TABLE deceased_registry ADD COLUMN location_address VARCHAR(255) NULL;  -- override only
END //
DELIMITER ;
CALL fis_add_equipment_tracking_cols();
DROP PROCEDURE fis_add_equipment_tracking_cols;

-- 2) Log table -------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS equipment_status_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,                 -- deceased_registry.id
    status ENUM('Reserved','Released','In Use','For Return','Returned') NOT NULL,
    handled_by INT NULL,                         -- staff.id who did this step
    location_name VARCHAR(150) NULL,             -- where the equipment was at that moment
    note VARCHAR(255) NULL,                      -- handler / location changes
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY equipment_status_log_tx (transaction_id, changed_at),
    KEY equipment_status_log_staff (handled_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3) Backfill the log from data that already exists ---------------------------------------
-- The location written is the venue from the interment record at migration time.
-- Reserved: the transaction's first assigned date, by the staff who reserved it.
INSERT INTO equipment_status_log (transaction_id, status, handled_by, location_name, changed_at)
SELECT em.deceased_registry_id, 'Reserved',
       SUBSTRING_INDEX(GROUP_CONCAT(em.borrowed_by ORDER BY em.created_at, em.id), ',', 1),
       LEFT(COALESCE(NULLIF(ch.name, ''), NULLIF(dr.chapel_other_name, ''), NULLIF(dr.interment_location, '')), 150),
       MIN(em.created_at)
FROM equipment_movements em
JOIN deceased_registry dr ON dr.id = em.deceased_registry_id
LEFT JOIN chapels ch ON ch.id = dr.chapel_id
WHERE NOT EXISTS (SELECT 1 FROM equipment_status_log l WHERE l.transaction_id = em.deceased_registry_id)
GROUP BY em.deceased_registry_id, ch.name, dr.chapel_other_name, dr.interment_location;

-- Released: the pickup assignment.
INSERT INTO equipment_status_log (transaction_id, status, handled_by, location_name, changed_at)
SELECT a.deceased_registry_id, 'Released', a.assigned_by,
       LEFT(COALESCE(NULLIF(ch.name, ''), NULLIF(dr.chapel_other_name, ''), NULLIF(dr.interment_location, '')), 150),
       a.assigned_at
FROM equipment_pickup_assignments a
JOIN deceased_registry dr ON dr.id = a.deceased_registry_id
LEFT JOIN chapels ch ON ch.id = dr.chapel_id
WHERE NOT EXISTS (SELECT 1 FROM equipment_status_log l WHERE l.transaction_id = a.deceased_registry_id AND l.status = 'Released');

-- For Return: the return pickup assignment, when the transaction actually reached that step.
INSERT INTO equipment_status_log (transaction_id, status, handled_by, location_name, changed_at)
SELECT a.deceased_registry_id, 'For Return', a.assigned_by,
       LEFT(COALESCE(NULLIF(ch.name, ''), NULLIF(dr.chapel_other_name, ''), NULLIF(dr.interment_location, '')), 150),
       a.assigned_at
FROM equipment_return_pickup_assignments a
JOIN deceased_registry dr ON dr.id = a.deceased_registry_id
LEFT JOIN chapels ch ON ch.id = dr.chapel_id
WHERE EXISTS (SELECT 1 FROM equipment_movements em
              WHERE em.deceased_registry_id = a.deceased_registry_id AND em.status IN ('for_return', 'returned'))
  AND NOT EXISTS (SELECT 1 FROM equipment_status_log l WHERE l.transaction_id = a.deceased_registry_id AND l.status = 'For Return');

-- Returned: transactions whose items are all returned; the last return.
INSERT INTO equipment_status_log (transaction_id, status, handled_by, location_name, changed_at)
SELECT em.deceased_registry_id, 'Returned',
       SUBSTRING_INDEX(GROUP_CONCAT(em.returned_by ORDER BY em.returned_at DESC, em.id DESC), ',', 1),
       LEFT(COALESCE(NULLIF(ch.name, ''), NULLIF(dr.chapel_other_name, ''), NULLIF(dr.interment_location, '')), 150),
       MAX(em.returned_at)
FROM equipment_movements em
JOIN deceased_registry dr ON dr.id = em.deceased_registry_id
LEFT JOIN chapels ch ON ch.id = dr.chapel_id
GROUP BY em.deceased_registry_id, ch.name, dr.chapel_other_name, dr.interment_location
HAVING SUM(em.status <> 'returned') = 0 AND MAX(em.returned_at) IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM equipment_status_log l WHERE l.transaction_id = em.deceased_registry_id AND l.status = 'Returned');
-- "In Use" has no earlier record to copy from; the tracker shows it as done without a time/name.

-- 4) Chapel street address (one per branch). Set it on the Equipment Movements page (admin),
--    or here, e.g.: INSERT INTO app_settings (setting_key, setting_value) VALUES ('branch_address', '<your address>')
--                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);
