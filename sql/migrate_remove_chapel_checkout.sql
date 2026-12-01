-- Chapel wakes end at scheduled_end (the wake end); there is no manual check-out anymore.
ALTER TABLE schedules DROP COLUMN time_out;
