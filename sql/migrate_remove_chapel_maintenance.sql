-- Chapel rooms no longer have a manual "Maintenance / Fully booked" status.
-- A room that should not be used is set Inactive in Service Management → Chapel Rooms instead.
ALTER TABLE chapels DROP COLUMN IF EXISTS manual_override;
