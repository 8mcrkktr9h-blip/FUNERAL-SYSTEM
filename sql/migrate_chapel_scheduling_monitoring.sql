-- Safe, additive migration for chapel scheduling intervals and extension history.
-- Existing schedules are backfilled from their schedule date, reservation time,
-- and registered chapel duration. No existing records are removed.
ALTER TABLE schedules
    ADD COLUMN IF NOT EXISTS scheduled_start DATETIME NULL,
    ADD COLUMN IF NOT EXISTS scheduled_end DATETIME NULL;

UPDATE schedules s
LEFT JOIN reservations r ON r.id = s.reservation_id
SET s.scheduled_start = COALESCE(
        s.scheduled_start,
        TIMESTAMP(s.date, COALESCE(r.reservation_time, '09:00:00'))
    ),
    s.scheduled_end = COALESCE(
        s.scheduled_end,
        DATE_ADD(
            TIMESTAMP(s.date, COALESCE(r.reservation_time, '09:00:00')),
            INTERVAL GREATEST(COALESCE(NULLIF((
                SELECT dr.chapel_days
                FROM deceased_registry dr
                WHERE dr.reservation_id = s.reservation_id
                ORDER BY dr.id DESC
                LIMIT 1
            ), 0), 1), 1) DAY
        )
    )
WHERE s.date IS NOT NULL
  AND (s.scheduled_start IS NULL OR s.scheduled_end IS NULL);

CREATE TABLE IF NOT EXISTS chapel_schedule_extensions (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT NOT NULL,
    previous_end DATETIME NOT NULL,
    extended_end DATETIME NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    extended_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_chapel_extension_schedule (schedule_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
