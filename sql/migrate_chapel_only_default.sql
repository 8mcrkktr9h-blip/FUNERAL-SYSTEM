-- Default equipment set for Chapel Only registrations (Service Packages → Customize).
-- Optional: ensureChapelOnlyEquipmentSchema() adds this column automatically on the next page load.
ALTER TABLE service_packages
    ADD COLUMN IF NOT EXISTS is_chapel_only_default TINYINT(1) NOT NULL DEFAULT 0;
