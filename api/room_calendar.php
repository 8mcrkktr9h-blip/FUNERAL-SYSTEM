<?php
// Room details calendar (assets/js/room_calendar.js): one month of day states for a chapel room.
// GET ?room_id=&month=YYYY-MM → {room, nowState, days[], nextFree, current[]}
// Bookings come from Chapel::findConflicts (schedules, chapel-only wakes, holding transfers), the
// same overlap rule the booking form uses; the form re-checks on save, so this view is advisory.
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Chapel.php';

date_default_timezone_set('Asia/Manila');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your session ended. Please log in again.']);
    exit;
}

$roomId = (int)($_GET['room_id'] ?? 0);
$month = (string)($_GET['month'] ?? '');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = date('Y-m');

try {
    $pdo = Database::getInstance()->getConnection();
    // Occupant slots: a future max_occupants column is used when present; otherwise one per room.
    $slotsColumn = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'chapels' AND column_name = 'max_occupants'");
    $slotsColumn->execute();
    $hasSlots = (int)$slotsColumn->fetchColumn() > 0;
    $stmt = $pdo->prepare('SELECT id, name, capacity, regular_rate, room_status' . ($hasSlots ? ', max_occupants' : '') . ' FROM chapels WHERE id = ?');
    $stmt->execute([$roomId]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$room) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Room not found.']);
        exit;
    }
    $slots = max(1, (int)($room['max_occupants'] ?? 1));
    $closed = strtolower((string)$room['room_status']) !== 'active';

    $now = new DateTimeImmutable('now');
    $today = new DateTimeImmutable('today');
    $monthStart = DateTimeImmutable::createFromFormat('!Y-m', $month);
    $monthEnd = $monthStart->modify('first day of next month');
    $horizon = $today->modify('+366 days');
    $rangeStart = min($monthStart, $today);
    $rangeEnd = max($monthEnd, $horizon);

    $rows = (new Chapel())->findConflicts($roomId, $rangeStart->format('Y-m-d H:i:s'), $rangeEnd->format('Y-m-d H:i:s'));

    // Check-in state and deceased name for schedule rows.
    $scheduleIds = array_values(array_filter(array_map('intval', array_column($rows, 'schedule_id'))));
    $scheduleInfo = [];
    if ($scheduleIds) {
        $marks = implode(',', array_fill(0, count($scheduleIds), '?'));
        $info = $pdo->prepare("
            SELECT s.id, s.time_in,
                   COALESCE(NULLIF(TRIM(r.deceased_name), ''), NULLIF(TRIM(CONCAT_WS(' ', dr.first_name, dr.last_name)), '')) AS deceased
            FROM schedules s
            LEFT JOIN reservations r ON r.id = s.reservation_id
            LEFT JOIN deceased_registry dr ON dr.id = s.registry_id
            WHERE s.id IN ({$marks})");
        $info->execute($scheduleIds);
        foreach ($info->fetchAll(PDO::FETCH_ASSOC) as $row) $scheduleInfo[(int)$row['id']] = $row;
    }

    $bookings = [];
    foreach ($rows as $row) {
        $start = new DateTimeImmutable((string)$row['start_at']);
        $end = new DateTimeImmutable((string)$row['end_at']);
        $extra = $scheduleInfo[(int)($row['schedule_id'] ?? 0)] ?? null;
        if ($row['source'] === 'schedule') {
            $occupied = !empty($extra['time_in']);
        } else {
            // Chapel-only wakes have no check-in: in progress = occupied. Holding transfers are still to come.
            $occupied = $row['source'] === 'wake' && $start <= $now && $end > $now;
        }
        $bookings[] = [
            'who' => trim((string)($row['family_name'] ?? '')) ?: 'Family',
            'deceased' => (string)($extra['deceased'] ?? ''),
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
            'status' => $occupied ? 'occupied' : 'reserved',
            '_start' => $start,
            '_end' => $end,
        ];
    }
    usort($bookings, static fn($a, $b) => $a['_start'] <=> $b['_start']);
    $public = static function (array $b) { unset($b['_start'], $b['_end']); return $b; };
    $overlapping = static function (DateTimeImmutable $from, DateTimeImmutable $to) use ($bookings) {
        return array_values(array_filter($bookings, static fn($b) => $b['_start'] < $to && $b['_end'] > $from));
    };
    $dayState = static function (array $dayBookings) use ($slots, $closed) {
        if ($closed) return 'closed';
        if (!$dayBookings) return 'free';
        if (count($dayBookings) < $slots) return 'partial';
        foreach ($dayBookings as $b) if ($b['status'] === 'occupied') return 'occupied';
        return 'reserved';
    };

    $days = [];
    for ($day = $monthStart; $day < $monthEnd; $day = $day->modify('+1 day')) {
        $dayBookings = $overlapping($day, $day->modify('+1 day'));
        $days[] = [
            'date' => $day->format('Y-m-d'),
            'past' => $day < $today,
            'today' => $day == $today,
            'used' => count($dayBookings),
            'state' => $dayState($dayBookings),
            'bookings' => array_map($public, $dayBookings),
        ];
    }

    $nextFree = null;
    if (!$closed) {
        for ($day = $today; $day < $horizon; $day = $day->modify('+1 day')) {
            if (count($overlapping($day, $day->modify('+1 day'))) < $slots) { $nextFree = $day->format('Y-m-d'); break; }
        }
    }

    $current = $overlapping($now, $now->modify('+1 second'));
    $todayBookings = $overlapping($today, $today->modify('+1 day'));
    if ($closed) $nowState = 'closed';
    elseif (array_filter($current, static fn($b) => $b['status'] === 'occupied')) $nowState = 'occupied';
    elseif ($current) $nowState = 'reserved';
    elseif ($todayBookings) $nowState = 'reserved_today';
    else $nowState = 'available';

    echo json_encode([
        'success' => true,
        'month' => $month,
        'today' => $today->format('Y-m-d'),
        'room' => [
            'id' => (int)$room['id'],
            'name' => (string)$room['name'],
            'seats' => $room['capacity'] !== null ? (int)$room['capacity'] : null,
            'slots' => $slots,
            'rate' => (float)$room['regular_rate'],
            'closed' => $closed,
        ],
        'nowState' => $nowState,
        'current' => array_map($public, $current),
        'days' => $days,
        'nextFree' => $nextFree,
    ]);
} catch (Throwable $e) {
    error_log('Room calendar failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The room calendar could not be loaded. Please try again.']);
}
