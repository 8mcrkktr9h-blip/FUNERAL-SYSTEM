<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../classes/Schedule.php';
require_once __DIR__ . '/../classes/ChapelTime.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';

header('Content-Type: application/json');

/**
 * GET ?start=YYYY-MM-DDTHH:MM & (days=N | end=YYYY-MM-DDTHH:MM)
 *     [&exclude_reservation_id=ID] [&exclude_schedule_id=ID] [&exclude_registry_id=ID]
 * → { success, rooms: [{id, name, capacity}], total_bookable, start, end, next_available }
 *     [&statuses=1] → also room_statuses: [{id, name, capacity, available, booked_until, family, next_free_start}]
 *                     for every bookable room (Deceased Registry, Chapel Only dropdown + result box).
 * GET ?month=YYYY-MM [&chapel_id=ID] → free-room counts per day, or (with chapel_id) that room's days.
 * Used by the Deceased Registry chapel picker and the Scheduling "New Schedule" modal.
 */
$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    ensureChapelScheduleSchema(Database::getInstance()->getConnection()); // chapels.room_type (holding rooms are skipped)
    // GET ?month=YYYY-MM → { success, total_bookable, days: { 'YYYY-MM-DD': free rooms for the whole day } }
    // Read-only overview for the "View calendar" popup.
    if (isset($_GET['month'])) {
        $monthStart = DateTime::createFromFormat('!Y-m', (string)$_GET['month']);
        if (!$monthStart || $monthStart->format('Y-m') !== $_GET['month']) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Invalid month.']);
            exit;
        }
        $chapel = new Chapel();
        $excludeReservationId = (int)($_GET['exclude_reservation_id'] ?? 0);
        $excludeRegistryId = (int)($_GET['exclude_registry_id'] ?? 0);

        // One room's month: { days: { 'YYYY-MM-DD': { state: free|booked, family, past } } } ("This room" calendar).
        $roomId = (int)($_GET['chapel_id'] ?? 0);
        if ($roomId > 0) {
            $monthEnd = (clone $monthStart)->modify('first day of next month');
            $bookings = $chapel->findConflicts($roomId, $monthStart->format('Y-m-d 00:00:00'), $monthEnd->format('Y-m-d 00:00:00'), [
                'exclude_reservation_id' => $excludeReservationId,
                'exclude_registry_id' => $excludeRegistryId,
            ]);
            $today = date('Y-m-d');
            $days = [];
            for ($cursor = clone $monthStart; $cursor < $monthEnd; $cursor->modify('+1 day')) {
                $dayStart = $cursor->format('Y-m-d 00:00:00');
                $dayEnd = date('Y-m-d 00:00:00', strtotime($dayStart . ' +1 day'));
                $family = null;
                foreach ($bookings as $booking) {
                    if ($booking['start_at'] < $dayEnd && $booking['end_at'] > $dayStart) { $family = (string)($booking['family_name'] ?: 'Booked'); break; }
                }
                $key = $cursor->format('Y-m-d');
                $days[$key] = ['state' => $family === null ? 'free' : 'booked', 'family' => $family, 'past' => $key < $today];
            }
            echo json_encode(['success' => true, 'chapel_id' => $roomId, 'days' => $days]);
            exit;
        }

        $days = [];
        $cursor = clone $monthStart;
        while ($cursor->format('m') === $monthStart->format('m')) {
            $dayStart = $cursor->format('Y-m-d 00:00:00');
            $cursor->modify('+1 day');
            $rooms = $chapel->getAvailable($dayStart, $cursor->format('Y-m-d 00:00:00'), $excludeReservationId, $excludeRegistryId);
            $days[substr($dayStart, 0, 10)] = count($rooms);
        }
        echo json_encode(['success' => true, 'total_bookable' => $chapel->countBookable(), 'days' => $days]);
        exit;
    }

    $start = parseChapelScheduleDateTime((string)($_GET['start'] ?? ''));
    if (!$start) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Enter a valid chapel start date and time.']);
        exit;
    }
    if (isset($_GET['days']) && $_GET['days'] !== '') {
        $days = filter_var($_GET['days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 30]]);
        if (!$days) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Days must be a whole number from 1 to 30.']);
            exit;
        }
        $end = ChapelTime::endFromBlocks($start->format('Y-m-d H:i:s'), $days); // N × 24h from the start
    } else {
        $end = parseChapelScheduleDateTime((string)($_GET['end'] ?? ''));
        if (!$end || $end <= $start) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'The end must be after the start.']);
            exit;
        }
    }

    $excludeReservationId = (int)($_GET['exclude_reservation_id'] ?? 0);
    $excludeScheduleId = (int)($_GET['exclude_schedule_id'] ?? 0);
    if ($excludeScheduleId > 0 && $excludeReservationId === 0) {
        // Editing a booking in Scheduling: that booking's own room must stay selectable.
        $own = (new Schedule())->getById($excludeScheduleId);
        $excludeReservationId = (int)($own['reservation_id'] ?? 0);
    }
    $excludeRegistryId = (int)($_GET['exclude_registry_id'] ?? 0);

    $chapel = new Chapel();
    $startSql = $start->format('Y-m-d H:i:s');
    $endSql = $end->format('Y-m-d H:i:s');
    $rooms = $chapel->getAvailable($startSql, $endSql, $excludeReservationId, $excludeRegistryId);

    $nextAvailable = null;
    if (!$rooms) {
        $next = $chapel->getNextAvailableStart($startSql, $end->getTimestamp() - $start->getTimestamp(), $excludeReservationId, $excludeRegistryId);
        $nextAvailable = $next ? date('Y-m-d\TH:i', strtotime($next)) : null;
    }

    $payload = [
        'success' => true,
        'rooms' => $rooms,
        'total_bookable' => $chapel->countBookable(),
        'start' => $start->format('Y-m-d\TH:i'),
        'end' => $end->format('Y-m-d\TH:i'),
        'next_available' => $nextAvailable,
    ];

    // Per-room status for this exact range: free, or booked until X with that room's next free start
    // for the same duration (candidates: the start itself and each blocking booking's end, up to 60 days).
    if (!empty($_GET['statuses'])) {
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        $exclude = ['exclude_reservation_id' => $excludeReservationId, 'exclude_registry_id' => $excludeRegistryId];
        $freeIds = array_column($rooms, 'id');
        $allRooms = Database::getInstance()->getConnection()->query('SELECT id, name, capacity, room_status, room_type FROM chapels ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $statuses = [];
        foreach ($allRooms as $room) {
            if (!Chapel::isRoomBookable($room)) continue; // inactive and holding rooms are not offered
            $status = ['id' => (int)$room['id'], 'name' => $room['name'], 'capacity' => (int)$room['capacity'],
                       'available' => in_array((int)$room['id'], $freeIds, true), 'booked_until' => null, 'family' => null, 'next_free_start' => null];
            if (!$status['available']) {
                $conflicts = $chapel->findConflicts((int)$room['id'], $startSql, $endSql, $exclude);
                usort($conflicts, static fn($a, $b) => strcmp((string)$b['end_at'], (string)$a['end_at']));
                $status['booked_until'] = $conflicts ? date('Y-m-d\TH:i', strtotime((string)$conflicts[0]['end_at'])) : null;
                $status['family'] = $conflicts ? (string)$conflicts[0]['family_name'] : null;
                $from = $start->getTimestamp();
                $limit = $from + 60 * 86400;
                $candidates = [$from];
                foreach ($chapel->findConflicts((int)$room['id'], $startSql, date('Y-m-d H:i:s', $limit), $exclude) as $conflict) {
                    $endTs = strtotime((string)$conflict['end_at']);
                    if ($endTs > $from && $endTs < $limit) $candidates[] = $endTs;
                }
                sort($candidates);
                foreach (array_unique($candidates) as $candidate) {
                    if (!$chapel->findConflicts((int)$room['id'], date('Y-m-d H:i:s', $candidate), date('Y-m-d H:i:s', $candidate + $seconds), $exclude)) {
                        $status['next_free_start'] = date('Y-m-d\TH:i', $candidate);
                        break;
                    }
                }
            }
            $statuses[] = $status;
        }
        $payload['room_statuses'] = $statuses;
    }

    echo json_encode($payload);
} catch (Throwable $e) {
    error_log('available_chapels failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to check chapel availability right now.']);
}
