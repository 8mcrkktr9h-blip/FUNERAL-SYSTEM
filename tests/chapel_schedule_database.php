<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/Schedule.php';
require_once __DIR__ . '/../classes/Chapel.php';

$pdo = Database::getInstance()->getConnection();
$pdo->exec("
    CREATE TEMPORARY TABLE reservations (
        id INT PRIMARY KEY,
        status VARCHAR(50),
        family_name VARCHAR(255),
        reservation_time TIME NULL
    )
");
$pdo->exec("
    CREATE TEMPORARY TABLE schedules (
        id INT PRIMARY KEY,
        chapel_id INT NOT NULL,
        reservation_id INT NULL,
        date DATE NOT NULL,
        client_name VARCHAR(255) NULL,
        status VARCHAR(50) NOT NULL,
        time_in DATETIME NULL,
        time_out DATETIME NULL,
        is_extended TINYINT(1) NOT NULL DEFAULT 0,
        scheduled_start DATETIME NULL,
        scheduled_end DATETIME NULL
    )
");
$pdo->exec("
    CREATE TEMPORARY TABLE chapels (
        id INT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        capacity INT NULL,
        features VARCHAR(255) NULL,
        room_status VARCHAR(20) NOT NULL,
        manual_override VARCHAR(30) NULL,
        status VARCHAR(50) NULL
    )
");
$pdo->exec("
    CREATE TEMPORARY TABLE chapel_schedule_extensions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        schedule_id INT NOT NULL,
        previous_end DATETIME NOT NULL,
        extended_end DATETIME NOT NULL,
        reason VARCHAR(255) NULL,
        extended_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )
");
$pdo->exec("
    CREATE TEMPORARY TABLE deceased_registry (
        id INT PRIMARY KEY AUTO_INCREMENT,
        reservation_id INT NOT NULL,
        chapel_days INT NULL
    )
");
$pdo->exec("
    CREATE TEMPORARY TABLE schedule_change_requests (
        id INT PRIMARY KEY AUTO_INCREMENT,
        schedule_id INT NOT NULL,
        requested_by INT NULL,
        request_type VARCHAR(50) NOT NULL,
        changes_json TEXT NULL,
        reason VARCHAR(255) NULL,
        status VARCHAR(30) NOT NULL,
        reviewed_by INT NULL,
        reviewed_at DATETIME NULL,
        created_at DATETIME NULL
    )
");
$pdo->exec("INSERT INTO chapels (id, name, room_status) VALUES (1, 'Test Chapel A', 'Active'), (2, 'Test Chapel B', 'Active')");
$pdo->exec("INSERT INTO deceased_registry (reservation_id, chapel_days) VALUES (1, 1), (2, 1), (3, 1)");
$pdo->exec("
    INSERT INTO reservations (id, status, family_name)
    VALUES (1, 'confirmed', 'Family One'), (2, 'confirmed', 'Family Two'), (3, 'confirmed', 'Family Three')
");
$pdo->exec("
    INSERT INTO schedules
        (id, chapel_id, reservation_id, date, status, time_in, scheduled_start, scheduled_end)
    VALUES
        (101, 1, 1, '2026-10-22', 'confirmed', NULL, '2026-10-22 10:00:00', '2026-10-22 11:00:00'),
        (102, 2, 2, '2026-10-20', 'confirmed', '2026-10-20 08:00:00', '2026-10-20 08:00:00', '2026-10-20 09:00:00')
");

$schedule = new Schedule();
$checks = [
    [false, 1, '2026-10-22', '2026-10-22 10:30:00', '2026-10-22 11:30:00', 0, 'overlapping reservation'],
    [true, 1, '2026-10-22', '2026-10-22 11:00:00', '2026-10-22 12:00:00', 0, 'adjacent reservation'],
    [true, 1, '2026-10-22', '2026-10-22 10:30:00', '2026-10-22 10:45:00', 101, 'excluded edited schedule'],
    [false, 2, '2026-10-24', '2026-10-24 10:00:00', '2026-10-24 11:00:00', 0, 'overdue active occupancy'],
];

foreach ($checks as [$expected, $chapelId, $date, $start, $end, $excludeId, $label]) {
    $actual = $schedule->isRoomAvailable($chapelId, $date, 1, $excludeId, $start, $end);
    if ($actual !== $expected) {
        fwrite(STDERR, "{$label}: expected " . ($expected ? 'available' : 'unavailable') . ", got " . ($actual ? 'available' : 'unavailable') . ".\n");
        exit(1);
    }
}

$pdo->exec("
    UPDATE schedules
    SET scheduled_start = DATE_SUB(NOW(), INTERVAL 1 HOUR),
        scheduled_end = DATE_ADD(NOW(), INTERVAL 1 HOUR)
    WHERE id = 101
");
$pdo->exec("
    INSERT INTO schedules
        (id, chapel_id, reservation_id, date, status, scheduled_start, scheduled_end)
    VALUES
        (103, 1, 3, CURRENT_DATE, 'confirmed',
         DATE_ADD(NOW(), INTERVAL 90 MINUTE), DATE_ADD(NOW(), INTERVAL 3 HOUR))
");

$chapel = new Chapel();
if (!$chapel->checkIn(101) || $chapel->checkIn(101)) {
    fwrite(STDERR, "Check-in did not preserve a single actual arrival time.\n");
    exit(1);
}
if ($chapel->extendSchedule(101, 2, 7, 'Test conflict')) {
    fwrite(STDERR, "An extension overlapping the next booking was accepted.\n");
    exit(1);
}

$pdo->exec("
    UPDATE schedules
    SET scheduled_start = DATE_ADD(NOW(), INTERVAL 4 HOUR),
        scheduled_end = DATE_ADD(NOW(), INTERVAL 6 HOUR)
    WHERE id = 103
");
if (!$chapel->extendSchedule(101, 2, 7, 'Approved test extension')) {
    fwrite(STDERR, "A conflict-free extension was rejected.\n");
    exit(1);
}
$historyCount = (int)$pdo->query('SELECT COUNT(*) FROM chapel_schedule_extensions WHERE schedule_id = 101')->fetchColumn();
if ($historyCount !== 1) {
    fwrite(STDERR, "Extension history was not preserved.\n");
    exit(1);
}
$currentEnd = new DateTime($pdo->query('SELECT scheduled_end FROM schedules WHERE id = 101')->fetchColumn());
$requestedEnd = (clone $currentEnd)->modify('+1 hour');
$requestSchedule = new Schedule();
$requestId = $requestSchedule->createChangeRequest(
    101,
    8,
    'extension',
    ['scheduled_end' => $requestedEnd->format('Y-m-d H:i:s'), 'status' => 'confirmed'],
    'Approved test request'
);
if (!$requestId || !$requestSchedule->reviewChangeRequest($requestId, true, 9)) {
    fwrite(STDERR, "Approved extension request was not applied.\n");
    exit(1);
}
$historyCount = (int)$pdo->query('SELECT COUNT(*) FROM chapel_schedule_extensions WHERE schedule_id = 101')->fetchColumn();
if ($historyCount !== 2) {
    fwrite(STDERR, "Approved extension was not added to the extension history.\n");
    exit(1);
}
if (!$chapel->checkOut(101) || $chapel->checkOut(101)) {
    fwrite(STDERR, "Check-out did not preserve a single actual departure time.\n");
    exit(1);
}
$statuses = [];
foreach ($chapel->getAll() as $room) {
    $statuses[(int)$room['id']] = $room['status'];
}
if (($statuses[2] ?? null) !== 'extended') {
    fwrite(STDERR, "An overdue checked-in schedule was treated as vacant.\n");
    exit(1);
}

echo "Chapel schedule database overlap, occupancy, and extension tests passed.\n";
