-- Backup fis_main before applying. Existing rules and charges are not deleted.
-- Run AFTER FIS_dynamic_chapel_rules.sql.
ALTER TABLE package_chapel_rules
  MODIFY COLUMN benefit_type ENUM('regular','discounted','senior','free') NOT NULL DEFAULT 'regular';
