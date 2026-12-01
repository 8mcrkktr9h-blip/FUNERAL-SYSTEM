-- COMBINED FIS IMPORT: 5 non-consumable equipment types and 150 unique unit control numbers.
-- Import once; safe to rerun for existing matching SKUs/control numbers.
-- BACK UP database before import. Does not alter existing stock quantities.
-- If an item already exists under the same name with a different SKU, review the mapping before importing.

-- FIS Viewing Equipment: add missing non-consumable equipment only.
-- Back up the database before importing. Existing inventory is never overwritten.
-- The inventory_items schema uses item_type='equipment' for non-consumables.
START TRANSACTION;
INSERT INTO inventory_items (item_name, sku, category, item_type, unit_price, quantity, minimum_stock, last_restocked)
SELECT v.item_name, v.sku, 'Viewing Equipment', 'equipment', 0.00, 30, 0, CURRENT_DATE()
FROM (
 SELECT 'Viewing Lights' AS item_name, 'VE-LIGHTS-001' AS sku
 UNION ALL SELECT 'Viewing Carpet', 'VE-CARPET-001'
 UNION ALL SELECT 'Viewing Curtain', 'VE-CURTAIN-001'
 UNION ALL SELECT 'Candle Stands', 'VE-CANDLE-001'
 UNION ALL SELECT 'Guest Stands', 'VE-GUEST-001'
) AS v
WHERE NOT EXISTS (
 SELECT 1 FROM inventory_items i
 WHERE LOWER(TRIM(i.item_name)) = LOWER(v.item_name) OR i.sku = v.sku
);
COMMIT;
-- Check inserted/existing equipment:
SELECT id, item_name, sku, category, item_type, quantity
FROM inventory_items
WHERE sku IN ('VE-LIGHTS-001','VE-CARPET-001','VE-CURTAIN-001','VE-CANDLE-001','VE-GUEST-001')
ORDER BY item_name;


-- Add individual control numbers for 30 units of each of five viewing equipment types.
-- Equipment insertion is included above in this same file.
-- Does not modify existing inventory quantities or delete any records.
-- Separate per-unit registry is necessary because inventory_items stores aggregate quantity.
CREATE TABLE IF NOT EXISTS inventory_equipment_units (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inventory_item_id INT NOT NULL,
  control_number VARCHAR(40) NOT NULL,
  unit_status ENUM('available','checked_out','damaged','missing','maintenance') NOT NULL DEFAULT 'available',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inventory_unit_control (control_number),
  KEY idx_inventory_unit_item (inventory_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;
INSERT INTO inventory_equipment_units (inventory_item_id, control_number)
SELECT i.id, CONCAT(v.prefix, '-', LPAD(n.num, 3, '0'))
FROM inventory_items AS i
JOIN (
 SELECT 'VE-LIGHTS-001' sku, 'VL' prefix
 UNION ALL SELECT 'VE-CARPET-001', 'VC'
 UNION ALL SELECT 'VE-CURTAIN-001', 'VCR'
 UNION ALL SELECT 'VE-CANDLE-001', 'CS'
 UNION ALL SELECT 'VE-GUEST-001', 'GS'
) AS v ON i.sku = v.sku
CROSS JOIN (
 SELECT ones.n + tens.n * 10 + 1 AS num
 FROM (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) ones
 CROSS JOIN (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2) tens
) AS n
WHERE NOT EXISTS (
 SELECT 1 FROM inventory_equipment_units u
 WHERE u.control_number = CONCAT(v.prefix, '-', LPAD(n.num, 3, '0'))
);
COMMIT;

SELECT i.item_name, COUNT(u.id) AS registered_units, MIN(u.control_number) AS first_control_number, MAX(u.control_number) AS last_control_number
FROM inventory_items i
JOIN inventory_equipment_units u ON u.inventory_item_id = i.id
WHERE i.sku IN ('VE-LIGHTS-001','VE-CARPET-001','VE-CURTAIN-001','VE-CANDLE-001','VE-GUEST-001')
GROUP BY i.id, i.item_name;
-- Note: UI, checkout/checkin and damage flows require PHP integration to use this table.

