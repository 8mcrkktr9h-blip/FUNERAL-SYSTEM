<?php

function ensureChapelScheduleSchema(PDO $pdo) {
    foreach ([
        'scheduled_start' => 'DATETIME NULL',
        'scheduled_end' => 'DATETIME NULL',
        // Links walk-in Chapel Only bookings (no reservation) to their registry record.
        'registry_id' => 'INT NULL',
    ] as $column => $definition) {
        $exists = $pdo->query("SHOW COLUMNS FROM schedules LIKE " . $pdo->quote($column))->fetch(PDO::FETCH_ASSOC);
        if (!$exists) {
            $pdo->exec("ALTER TABLE schedules ADD COLUMN `{$column}` {$definition}");
        }
    }

    $pdo->exec("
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
          AND (s.scheduled_start IS NULL OR s.scheduled_end IS NULL)
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS chapel_schedule_extensions (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            schedule_id INT NOT NULL,
            previous_end DATETIME NOT NULL,
            extended_end DATETIME NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            extended_by INT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_chapel_extension_schedule (schedule_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Scheduling posts extensions/cancellations to billing inside its transactions, so the billing
    // schema must exist before those start (its DDL would commit them).
    require_once __DIR__ . '/billing_schema.php';
    ensureBillingSchema($pdo);
    require_once __DIR__ . '/holding_schema.php';
    ensureHoldingSchema($pdo);
}

function parseChapelScheduleDateTime($value) {
    $dateTime = DateTime::createFromFormat('!Y-m-d\TH:i', (string)$value);
    $errors = DateTime::getLastErrors();
    if (!$dateTime || ($errors && ($errors['warning_count'] || $errors['error_count']))
        || $dateTime->format('Y-m-d\TH:i') !== $value) {
        return null;
    }
    return $dateTime;
}
