-- Adds the "Staff" login role (under Administrative Staff) and the reports_to link.
-- Run once in phpMyAdmin on the fis_main database. Back up the staff table first.

-- 1. Add 'staff' to the role list (all the old values are kept).
ALTER TABLE staff
    MODIFY role ENUM('admin','head_manager','administrative_staff','staff','embalmer','driver','employee','helper')
    NOT NULL DEFAULT 'administrative_staff';

-- 2. Who a Staff member works under. NULL = nobody (e.g. their supervisor was deleted).
ALTER TABLE staff
    ADD COLUMN reports_to INT NULL AFTER role,
    ADD INDEX idx_staff_reports_to (reports_to),
    ADD CONSTRAINT fk_staff_reports_to FOREIGN KEY (reports_to) REFERENCES staff(id) ON DELETE SET NULL;

-- Check:
-- SHOW COLUMNS FROM staff LIKE 'role';
-- SHOW COLUMNS FROM staff LIKE 'reports_to';
