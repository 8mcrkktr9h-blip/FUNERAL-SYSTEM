<?php
require_once __DIR__ . '/../config/datastore.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Chapel.php
 * Integrated Chapel Availability and Reservation of Chapel Monitoring.
 *
 * Computes real-time chapel status from the `schedules` table:
 *   available   - no active/confirmed booking blocking the chapel right now
 *   reserved    - has a confirmed booking today or upcoming, not checked in yet
 *   occupied    - checked in (time_in set) and the wake hasn't reached scheduled_end
 *   extended    - occupied past its expected slot / manually marked extended
 * Inactive rooms (Service Management → Chapel Rooms) are left out entirely.
 */
class Chapel {
    private $ds;
    private $db;

    public function __construct() {
        $this->ds = DataStore::getInstance();
        try {
            $this->db = Database::getInstance()->getConnection();
        } catch (Throwable $e) {
            $this->db = null;
        }
    }

    public function getAll() {
        $chapels = $this->ds->read('chapels');
        if (!is_array($chapels)) $chapels = [];
        $chapels = array_values(array_filter($chapels, static function ($room) {
            return strtolower((string)($room['room_status'] ?? 'active')) === 'active';
        }));

        $today = date('Y-m-d');

        foreach ($chapels as &$chapel) {
            $chapelId = (int)$chapel['id'];

            // Holding rooms are shown in their own panel: occupied while a family waits in them.
            if (self::isHoldingRoom($chapel)) {
                $chapel['is_holding'] = true;
                $chapel['holding'] = $this->db ? $this->activeHoldingInRoom($chapelId) : null;
                $chapel['status'] = $chapel['holding'] ? 'occupied' : 'available';
                $chapel['active_schedule'] = $chapel['next_service'] = $chapel['next_schedule'] = $chapel['next_available'] = null;
                $chapel['card'] = ['status' => $chapel['status'], 'label' => $chapel['holding'] ? 'Occupied' : 'Available',
                                   'note' => null, 'schedule' => null, 'next' => null];
                continue;
            }

            $status         = 'available';
            $nextService    = null;
            $activeSchedule = null;

            if ($this->db) {
                try {
                    // Completed reservations still hold their chapel (Continue to Services completes the
                    // pick-up reservation while the wake goes on), so only cancelled/deleted ones are ignored.
                    $stmt = $this->db->prepare("
                        SELECT s.id, s.date, s.status, s.client_name, s.time_in, s.is_extended,
                               s.scheduled_start, s.scheduled_end,
                               (SELECT COUNT(*) FROM chapel_schedule_extensions ex WHERE ex.schedule_id = s.id) AS extension_count,
                               (SELECT MAX(ex.created_at) FROM chapel_schedule_extensions ex WHERE ex.schedule_id = s.id) AS last_extension_at,
                               r.family_name, r.reservation_time, r.id AS reservation_id, r.status AS reservation_status,
                               " . self::REGISTRY_COLUMNS . "
                        FROM schedules s
                        LEFT JOIN reservations r ON r.id = s.reservation_id
                        " . self::REGISTRY_JOINS . "
                        WHERE s.chapel_id = ?
                          AND LOWER(COALESCE(s.status, '')) NOT IN ('cancelled', 'canceled', 'deleted')
                          AND (
                            (s.status IN ('pending', 'confirmed')
                             AND (r.status IS NULL OR LOWER(r.status) NOT IN ('cancelled', 'canceled', 'deleted')))
                            OR s.time_in IS NOT NULL
                          )
                          AND COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) > NOW()
                        ORDER BY
                            CASE WHEN s.time_in IS NOT NULL THEN 0 ELSE 1 END,
                            s.scheduled_start ASC, s.id ASC
                    ");
                    $stmt->execute([$chapelId]);
                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($rows as $s) {
                        if (!empty($s['time_in'])) {
                            $status = !empty($s['is_extended']) ? 'extended' : 'occupied';
                            $nextService    = 'In use: ' . ($s['family_name'] ?? 'Family');
                            $activeSchedule = $s;
                            break;
                        }

                        if (in_array(strtolower((string)($s['reservation_status'] ?? '')), ['cancelled', 'canceled', 'deleted'], true)) {
                            continue;
                        }
                        $startsAt = $s['scheduled_start'] ?? ($s['date'] . ' 00:00:00');
                        $endsAt = $s['scheduled_end'] ?? null;
                        if ($endsAt && strtotime($startsAt) <= time() && strtotime($endsAt) > time()) {
                            $status = 'reserved';
                            $nextService = 'Check-in due: ' . ($s['family_name'] ?? 'Family');
                            $activeSchedule = $s;
                            break;
                        }
                        if (!$activeSchedule && strtotime($startsAt) >= time()) {
                            $status = 'reserved';
                            $nextService = 'Next: ' . ($s['family_name'] ?? 'Family');
                            $activeSchedule = $s;
                            break;
                        }
                    }
                    $nextStmt = $this->db->prepare("
                        SELECT s.id, s.date, s.status, s.scheduled_start, s.scheduled_end, s.time_in,
                               COALESCE(r.family_name, s.client_name) AS family_name, r.id AS reservation_id,
                               ch.name AS chapel_name,
                               " . self::REGISTRY_COLUMNS . "
                        FROM schedules s
                        LEFT JOIN reservations r ON r.id = s.reservation_id
                        LEFT JOIN chapels ch ON ch.id = s.chapel_id
                        " . self::REGISTRY_JOINS . "
                        WHERE s.chapel_id = ?
                          AND s.status IN ('pending', 'confirmed')
                          AND s.scheduled_start > NOW()
                          AND (r.status IS NULL OR LOWER(r.status) NOT IN ('cancelled', 'canceled', 'deleted'))
                        ORDER BY s.scheduled_start ASC
                        LIMIT 1
                    ");
                    $nextStmt->execute([$chapelId]);
                    $chapel['next_schedule'] = $nextStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    $chapel['card'] = self::buildCard($chapel, $rows, $chapel['next_schedule']);
                    $lastStmt = $this->db->prepare("
                        SELECT s.id, s.client_name, s.time_in,
                               s.scheduled_start, s.scheduled_end, s.is_extended,
                               (SELECT COUNT(*) FROM chapel_schedule_extensions ex WHERE ex.schedule_id = s.id) AS extension_count,
                               r.family_name
                        FROM schedules s
                        LEFT JOIN reservations r ON r.id = s.reservation_id
                        WHERE s.chapel_id = ? AND s.time_in IS NOT NULL AND s.scheduled_end <= NOW()
                        ORDER BY s.scheduled_end DESC, s.id DESC
                        LIMIT 1
                    ");
                    $lastStmt->execute([$chapelId]);
                    $chapel['last_schedule'] = $lastStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } catch (Throwable $e) {
                    error_log('Chapel::getAll monitoring query failed: ' . $e->getMessage());
                    throw new RuntimeException('Unable to load chapel monitoring information.', 0, $e);
                }
            } else {
                $schedules = $this->ds->read('schedules') ?: [];
                foreach ($schedules as $s) {
                    if ((int)($s['chapel_id'] ?? 0) !== $chapelId) continue;
                    $sStatus = strtolower($s['status'] ?? 'confirmed');
                    if (in_array($sStatus, ['completed', 'cancelled'])) continue;
                    if (!empty($s['scheduled_end']) && strtotime($s['scheduled_end']) <= time()) continue;
                    $sDate = $s['date'] ?? '';
                    if ($sDate === $today) {
                        $status = 'reserved'; break;
                    } elseif ($sDate > $today && $status !== 'reserved') {
                        $status      = 'reserved';
                        $nextService = $nextService ?? $sDate;
                    }
                }
            }

            $chapel['status']          = $status;
            $chapel['next_service']    = $nextService;
            $chapel['active_schedule'] = $activeSchedule;
            $chapel['next_available']  = $status === 'available' ? null : $this->getNextAvailable($chapelId);
            if (!isset($chapel['card'])) $chapel['card'] = self::buildCard($chapel, [], null);
        }
        unset($chapel);

        return $chapels;
    }

    /** Deceased (from the registry), package and registering staff for a schedule row (aliases s, r). */
    const REGISTRY_COLUMNS = "
        dr.id AS registry_id,
        TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name, NULLIF(dr.suffix, ''))) AS deceased_name,
        COALESCE(sp.name, st_card.name) AS service_package,
        reg_staff.full_name AS registered_by";
    const REGISTRY_JOINS = "
        LEFT JOIN deceased_registry dr ON dr.id = COALESCE(s.registry_id, (
            SELECT MAX(d2.id) FROM deceased_registry d2 WHERE d2.reservation_id = s.reservation_id
        ))
        LEFT JOIN service_packages sp ON sp.id = dr.service_package_id
        LEFT JOIN service_types st_card ON st_card.id = r.service_type_id
        LEFT JOIN staff reg_staff ON reg_staff.id = dr.created_by";

    /**
     * Card status for the Scheduling "Chapel availability" map — one place, used by the page and
     * the 15-second refresh (api/chapel_monitor.php):
     *   occupied            → checked in and scheduled_end not reached yet
     *   reserved            → a booking covers now (no check-in yet) or starts within 24 hours
     *   booked_later        → only future bookings
     *   available
     * Returns ['status', 'label', 'note', 'schedule' (the booking the card shows), 'next' (booking_later)].
     */
    public static function buildCard(array $chapel, array $rows, $nextSchedule) {
        $now = time();
        $usable = array_values(array_filter($rows, static function ($s) {
            return !in_array(strtolower((string)($s['status'] ?? '')), ['cancelled', 'canceled', 'deleted'], true)
                && !in_array(strtolower((string)($s['reservation_status'] ?? '')), ['cancelled', 'canceled', 'deleted'], true);
        }));

        foreach ($usable as $s) {
            if (!empty($s['time_in']) && (empty($s['scheduled_end']) || strtotime($s['scheduled_end']) > $now)) {
                return ['status' => 'occupied', 'label' => 'Occupied',
                        'note' => null, 'schedule' => $s, 'next' => null];
            }
        }
        foreach ($usable as $s) {
            $start = strtotime($s['scheduled_start'] ?? ($s['date'] . ' 00:00:00'));
            $end = !empty($s['scheduled_end']) ? strtotime($s['scheduled_end']) : $start + 86400;
            if ($start <= $now && $now < $end) {
                return ['status' => 'reserved', 'label' => 'Reserved', 'note' => 'Check-in due now', 'schedule' => $s, 'next' => null];
            }
        }
        if ($nextSchedule && !empty($nextSchedule['scheduled_start'])) {
            $start = strtotime($nextSchedule['scheduled_start']);
            if ($start - $now <= 86400) {
                return ['status' => 'reserved', 'label' => 'Reserved',
                        'note' => 'Starts ' . date('M j, g:i A', $start), 'schedule' => $nextSchedule, 'next' => null];
            }
            return ['status' => 'booked_later', 'label' => 'Available', 'note' => null, 'schedule' => null, 'next' => $nextSchedule];
        }
        return ['status' => 'available', 'label' => 'Available', 'note' => null, 'schedule' => null, 'next' => null];
    }

    public function getById($id) {
        return $this->ds->findOne('chapels', ['id' => $id]);
    }

    /** The family currently waiting in a holding room (status holding/confirmed), or null. */
    private function activeHoldingInRoom($roomId) {
        $stmt = $this->db->prepare("
            SELECT ha.*, pc.name AS preferred_chapel_name, tc.name AS target_chapel_name,
                   bs.scheduled_end AS blocking_end, bs.end_finalized AS blocking_end_finalized,
                   COALESCE(NULLIF(dr.informant_name, ''), r.family_name) AS family_name,
                   TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name, NULLIF(dr.suffix, ''))) AS deceased_name
            FROM holding_assignments ha
            LEFT JOIN deceased_registry dr ON dr.id = ha.registry_id
            LEFT JOIN reservations r ON r.id = ha.reservation_id
            LEFT JOIN chapels pc ON pc.id = ha.preferred_chapel_id
            LEFT JOIN chapels tc ON tc.id = ha.target_chapel_id
            LEFT JOIN schedules bs ON bs.id = ha.blocking_schedule_id
            WHERE ha.holding_room_id = ? AND ha.status IN ('holding', 'confirmed')
            ORDER BY ha.id ASC LIMIT 1
        ");
        $stmt->execute([(int)$roomId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Where can this family go for [$start, $end)?
     *   'book'          → the preferred chapel (or, with none preferred, some chapel) is free: book directly.
     *   'choose'        → the preferred chapel is taken but others are free: show them AND "wait in holding".
     *   'hold_required' → every chapel is taken: show the next available start and the holding option.
     * The hold option (HoldingAssignment::holdOption) says which booking blocks the target chapel, its end
     * (FINAL or TENTATIVE), the expected transfer time, whether a holding room is free, and warnings.
     */
    public function decidePlacement($preferredId, $start, $end, $registryId = 0, $reservationId = 0) {
        require_once __DIR__ . '/HoldingAssignment.php';
        $preferredId = (int)$preferredId;
        $rooms = $this->getAvailable($start, $end, (int)$reservationId, (int)$registryId);
        $freeIds = array_map('intval', array_column($rooms, 'id'));
        $seconds = strtotime($end) - strtotime($start);
        $base = ['rooms' => $rooms, 'total_bookable' => $this->countBookable(), 'preferred_chapel_id' => $preferredId ?: null];

        if ($preferredId && in_array($preferredId, $freeIds, true)) {
            return $base + ['decision' => 'book', 'chapel_id' => $preferredId, 'hold' => null, 'next_available' => null];
        }
        if (!$preferredId && $rooms) {
            return $base + ['decision' => 'book', 'chapel_id' => (int)$rooms[0]['id'], 'hold' => null, 'next_available' => null];
        }
        $holding = new HoldingAssignment($this->db);
        if ($rooms) {
            return $base + ['decision' => 'choose', 'chapel_id' => null, 'next_available' => null,
                            'hold' => $holding->holdOption($preferredId, $start, $seconds, (int)$registryId, (int)$reservationId)];
        }
        $buffer = HoldingAssignment::bufferSeconds();
        $next = $this->getNextAvailableStart($start, $seconds, (int)$reservationId, (int)$registryId, $buffer);
        return $base + ['decision' => 'hold_required', 'chapel_id' => null, 'next_available' => $next,
                        'hold' => $holding->holdOption($preferredId ?: null, $start, $seconds, (int)$registryId, (int)$reservationId)];
    }

    // ── Shared room availability (used by Registry, Scheduling and the availability APIs) ──

    /** A holding room (temporary wait room) — never booked as a chapel. */
    public static function isHoldingRoom(array $room) {
        return strtolower((string)($room['room_type'] ?? 'chapel')) === 'holding';
    }

    /** Room is bookable at all: a chapel (not a holding room) that is active. */
    public static function isRoomBookable(array $room) {
        return !self::isHoldingRoom($room)
            && strtolower((string)($room['room_status'] ?? 'active')) === 'active';
    }

    /**
     * THE overlap query: every booking that blocks a room between $start and $end.
     * Two sources: schedules, and Chapel Only registry wakes (which have no schedule row).
     *
     * A schedule blocks when its interval overlaps and it is either pending/confirmed with a live
     * reservation, or checked in. The room frees itself at scheduled_end (there is no check-out).
     *
     * $opts: exclude_reservation_id (a record's own booking still counts as free),
     *        exclude_schedule_id, exclude_registry_id, lock (SELECT ... FOR UPDATE).
     * Returns rows: chapel_id, chapel_name, family_name, start_at, end_at, source, schedule_id.
     */
    public function findConflicts($chapelId, $start, $end, array $opts = []) {
        if (!$this->db) throw new RuntimeException('Database unavailable.');
        $exRes = (int)($opts['exclude_reservation_id'] ?? 0);
        $exSched = (int)($opts['exclude_schedule_id'] ?? 0);
        $exReg = (int)($opts['exclude_registry_id'] ?? 0);
        $roomFilter = $chapelId ? 'AND s.chapel_id = ?' : '';
        $wakeRoomFilter = $chapelId ? 'AND dr.chapel_id = ?' : '';
        $lock = !empty($opts['lock']) ? 'FOR UPDATE' : '';

        $sql = "
            SELECT s.chapel_id, c.name AS chapel_name,
                   COALESCE(NULLIF(r.family_name, ''), s.client_name, 'Family') AS family_name,
                   COALESCE(s.scheduled_start, TIMESTAMP(s.date, '00:00:00')) AS start_at,
                   COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) AS end_at,
                   'schedule' AS source, s.id AS schedule_id
            FROM schedules s
            LEFT JOIN reservations r ON r.id = s.reservation_id
            LEFT JOIN chapels c ON c.id = s.chapel_id
            WHERE 1 = 1 {$roomFilter}
              AND (? = 0 OR s.reservation_id IS NULL OR s.reservation_id <> ?)
              AND (? = 0 OR s.id <> ?)
              AND (? = 0 OR s.registry_id IS NULL OR s.registry_id <> ?)
              AND (
                (s.status IN ('pending', 'confirmed')
                 AND (r.status IS NULL OR LOWER(r.status) NOT IN ('cancelled', 'canceled', 'deleted'))
                 AND COALESCE(s.scheduled_start, TIMESTAMP(s.date, '00:00:00')) < ?
                 AND COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) > ?)
                OR (s.time_in IS NOT NULL
                    AND COALESCE(s.scheduled_start, TIMESTAMP(s.date, '00:00:00')) < ?
                    AND COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) > ?)
              )
            {$lock}";
        $params = [];
        if ($chapelId) $params[] = (int)$chapelId;
        array_push($params, $exRes, $exRes, $exSched, $exSched, $exReg, $exReg, $end, $start, $end, $start);
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $wakeSql = "
            SELECT dr.chapel_id, c.name AS chapel_name,
                   COALESCE(NULLIF(dr.informant_name, ''), CONCAT_WS(' ', dr.first_name, dr.last_name)) AS family_name,
                   dr.wake_start AS start_at, dr.wake_end AS end_at, 'wake' AS source, NULL AS schedule_id
            FROM deceased_registry dr
            LEFT JOIN chapels c ON c.id = dr.chapel_id
            WHERE dr.registration_type = 'chapel_only' {$wakeRoomFilter}
              AND (? = 0 OR dr.id <> ?)
              AND (? = 0 OR dr.reservation_id IS NULL OR dr.reservation_id <> ?)
              AND dr.wake_start < ? AND dr.wake_end > ?
              -- Wakes that already have their schedule row are counted once, via that schedule.
              AND NOT EXISTS (SELECT 1 FROM schedules s2 WHERE s2.registry_id = dr.id AND s2.status IN ('pending', 'confirmed'))
              -- A family waiting in holding is counted by its holding slot below.
              AND NOT EXISTS (SELECT 1 FROM holding_assignments ha2 WHERE ha2.registry_id = dr.id AND ha2.status = 'holding')
            {$lock}";
        $params = [];
        if ($chapelId) $params[] = (int)$chapelId;
        array_push($params, $exReg, $exReg, $exRes, $exRes, $end, $start);
        $wakeStmt = $this->db->prepare($wakeSql);
        $wakeStmt->execute($params);

        // Families waiting in holding claim their target chapel from the expected transfer for their wake's
        // length (until confirmed, when their own schedules row takes over). The booking they wait on
        // ($exSched) doesn't see them, so it can still be extended — their transfer moves with it.
        $holdRoomFilter = $chapelId ? 'AND ha.target_chapel_id = ?' : '';
        $holdSql = "
            SELECT ha.target_chapel_id AS chapel_id, c.name AS chapel_name,
                   COALESCE(NULLIF(dr.informant_name, ''), CONCAT_WS(' ', dr.first_name, dr.last_name), 'Family') AS family_name,
                   ha.expected_transfer_at AS start_at,
                   DATE_ADD(ha.expected_transfer_at, INTERVAL ha.duration_minutes MINUTE) AS end_at,
                   'holding' AS source, NULL AS schedule_id
            FROM holding_assignments ha
            LEFT JOIN chapels c ON c.id = ha.target_chapel_id
            LEFT JOIN deceased_registry dr ON dr.id = ha.registry_id
            WHERE ha.status = 'holding' AND ha.target_schedule_id IS NULL {$holdRoomFilter}
              AND (? = 0 OR ha.blocking_schedule_id IS NULL OR ha.blocking_schedule_id <> ?)
              AND (? = 0 OR ha.registry_id <> ?)
              AND (? = 0 OR ha.reservation_id IS NULL OR ha.reservation_id <> ?)
              AND ha.expected_transfer_at < ? AND DATE_ADD(ha.expected_transfer_at, INTERVAL ha.duration_minutes MINUTE) > ?
            {$lock}";
        $params = [];
        if ($chapelId) $params[] = (int)$chapelId;
        array_push($params, $exSched, $exSched, $exReg, $exReg, $exRes, $exRes, $end, $start);
        $holdStmt = $this->db->prepare($holdSql);
        $holdStmt->execute($params);

        return array_merge($rows, $wakeStmt->fetchAll(PDO::FETCH_ASSOC), $holdStmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** The first booking blocking $chapelId in [$start, $end), or null. Pass $lock inside a transaction. */
    public function getConflict($chapelId, $start, $end, $excludeReservationId = null, $lock = false, $excludeRegistryId = 0) {
        $rows = $this->findConflicts((int)$chapelId, $start, $end, [
            'exclude_reservation_id' => (int)$excludeReservationId,
            'exclude_registry_id' => (int)$excludeRegistryId,
            'lock' => $lock,
        ]);
        if (!$rows) return null;
        usort($rows, static function ($a, $b) { return strcmp((string)$a['start_at'], (string)$b['start_at']); });
        return $rows[0];
    }

    /** Bookable rooms with no conflicting booking in [$start, $end): [{id, name, capacity}]. */
    public function getAvailable($start, $end, $excludeReservationId = null, $excludeRegistryId = 0) {
        if (!$this->db) return [];
        $rooms = $this->db->query("SELECT id, name, capacity, room_status, room_type FROM chapels ORDER BY name ASC")
            ->fetchAll(PDO::FETCH_ASSOC);
        $busy = [];
        foreach ($this->findConflicts(null, $start, $end, [
            'exclude_reservation_id' => (int)$excludeReservationId,
            'exclude_registry_id' => (int)$excludeRegistryId,
        ]) as $conflict) {
            $busy[(int)$conflict['chapel_id']] = true;
        }
        $available = [];
        foreach ($rooms as $room) {
            if (self::isRoomBookable($room) && !isset($busy[(int)$room['id']])) {
                $available[] = ['id' => (int)$room['id'], 'name' => $room['name'], 'capacity' => (int)$room['capacity']];
            }
        }
        return $available;
    }

    /** Number of rooms that are bookable at all (the "of N" in "3 of 4 rooms available"). */
    public function countBookable() {
        if (!$this->db) return 0;
        $rooms = $this->db->query("SELECT room_status, room_type FROM chapels")->fetchAll(PDO::FETCH_ASSOC);
        return count(array_filter($rooms, [self::class, 'isRoomBookable']));
    }

    /**
     * Earliest start ≥ $start (same time-of-day steps: candidate starts are $start itself and the end of
     * each blocking booking, plus $bufferSeconds for room turnover) at which some room is free for
     * $seconds. Scans up to 60 days ahead. Holding rooms never count (getAvailable skips them).
     */
    public function getNextAvailableStart($start, $seconds, $excludeReservationId = null, $excludeRegistryId = 0, $bufferSeconds = 0) {
        $from = strtotime($start);
        $limit = $from + 60 * 86400;
        $candidates = [$from];
        foreach ($this->findConflicts(null, date('Y-m-d H:i:s', $from), date('Y-m-d H:i:s', $limit), [
            'exclude_reservation_id' => (int)$excludeReservationId,
            'exclude_registry_id' => (int)$excludeRegistryId,
        ]) as $conflict) {
            $endTs = strtotime((string)$conflict['end_at']) + (int)$bufferSeconds;
            if ($endTs > $from && $endTs < $limit) $candidates[] = $endTs;
        }
        $candidates = array_values(array_unique($candidates));
        sort($candidates);
        foreach ($candidates as $candidate) {
            $s = date('Y-m-d H:i:s', $candidate);
            $e = date('Y-m-d H:i:s', $candidate + $seconds);
            if ($this->getAvailable($s, $e, $excludeReservationId, $excludeRegistryId)) {
                return $s;
            }
        }
        return null;
    }

    /** First day (within 30 days) with no scheduled interval overlapping the day. */
    public function getNextAvailable($chapelId) {
        if (!$this->db) return null;
        try {
            $stmt = $this->db->prepare("
                SELECT s.date, s.scheduled_start, s.scheduled_end, s.time_in,
                       s.status, r.status AS reservation_status
                FROM schedules s
                LEFT JOIN reservations r ON r.id = s.reservation_id
                WHERE s.chapel_id = ?
                  AND COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) > NOW()
                  AND (s.status IN ('pending','confirmed') OR s.time_in IS NOT NULL)
                ORDER BY COALESCE(s.scheduled_start, TIMESTAMP(s.date, '00:00:00')) ASC
            ");
            $stmt->execute([$chapelId]);
            $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $intervals = [];
            foreach ($bookings as $booking) {
                $active = !empty($booking['time_in']);
                if (!$active && in_array(strtolower((string)($booking['reservation_status'] ?? '')), ['cancelled', 'canceled', 'completed', 'deleted'], true)) {
                    continue;
                }
                $start = $booking['scheduled_start'] ?: ($booking['date'] . ' 00:00:00');
                $end = $booking['scheduled_end'] ?: date('Y-m-d H:i:s', strtotime($booking['date'] . ' +1 day'));
                $intervals[] = [strtotime($start), strtotime($end)];
            }

            for ($i = 0; $i <= 30; $i++) {
                $candidate = date('Y-m-d', strtotime("+{$i} day"));
                $candidateStart = strtotime($candidate . ' 00:00:00');
                $candidateEnd = strtotime($candidate . ' +1 day');
                $isAvailable = true;
                foreach ($intervals as [$start, $end]) {
                    if ($start < $candidateEnd && $end > $candidateStart) {
                        $isAvailable = false;
                        break;
                    }
                }
                if ($isAvailable) {
                    return $candidate;
                }
            }
            return null;
        } catch (Throwable $e) {
            error_log('Chapel::getNextAvailable error: ' . $e->getMessage());
            throw new RuntimeException('Unable to calculate the next available chapel date.', 0, $e);
        }
    }

    /** Record actual arrival at the chapel -> chapel becomes Occupied. */
    public function checkIn($scheduleId) {
        if (!$this->db) return false;
        try {
            $stmt = $this->db->prepare("
                UPDATE schedules SET time_in = NOW(), is_extended = 0
                WHERE id = ? AND time_in IS NULL
                  AND status IN ('pending', 'confirmed')
            ");
            $stmt
                     ->execute([$scheduleId]);
            return $stmt->rowCount() === 1;
        } catch (Throwable $e) {
            error_log('Chapel::checkIn error: ' . $e->getMessage());
            return false;
        }
    }

    /** Why the last extendSchedule() call was refused (shown to staff), or null. */
    public $lastError = null;

    /**
     * Extend a checked-in wake by $hours. With no family waiting in holding for this room only the
     * conflict check applies. With one waiting (HoldingAssignment::extensionRule): allowed while more
     * than WAKE_END_LOCK_HOURS remain (their transfer time moves too), refused once inside that window or
     * after the end is finalized — unless an Admin overrides with a reason ($override), which is logged.
     */
    public function extendSchedule($scheduleId, $hours, $userId, $reason = null, $override = false) {
        $this->lastError = null;
        if (!$this->db || (int)$hours < 1 || (int)$hours > 72) return false;
        require_once __DIR__ . '/HoldingAssignment.php';
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare("
                SELECT id, chapel_id, scheduled_start, scheduled_end, time_in, end_finalized
                FROM schedules WHERE id = ? FOR UPDATE
            ");
            $stmt->execute([(int)$scheduleId]);
            $schedule = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$schedule || empty($schedule['time_in']) || empty($schedule['scheduled_end'])) {
                $this->db->rollBack();
                $this->lastError = 'Only an active checked-in schedule can be extended.';
                return false;
            }

            $holding = new HoldingAssignment($this->db, (int)$userId);
            $rule = $holding->extensionRule($schedule, (bool)$override, $reason);
            if (!$rule['allowed']) {
                $this->db->rollBack();
                $this->lastError = $rule['message'];
                return false;
            }

            $roomLock = $this->db->prepare('SELECT id FROM chapels WHERE id = ? FOR UPDATE');
            $roomLock->execute([(int)$schedule['chapel_id']]);
            $previousEnd = new DateTime($schedule['scheduled_end']);
            $extendedEnd = (clone $previousEnd)->modify('+' . (int)$hours . ' hours');
            // An override past the lock first moves the waiting family's confirmed booking out of the way.
            if ($rule['override']) $holding->shiftConfirmedTargets((int)$scheduleId, (int)$hours * 3600);
            require_once __DIR__ . '/Schedule.php';
            $availability = new Schedule();
            if (!$availability->isRoomAvailable(
                (int)$schedule['chapel_id'],
                substr($schedule['scheduled_start'], 0, 10),
                1,
                (int)$scheduleId,
                $previousEnd->format('Y-m-d H:i:s'),
                $extendedEnd->format('Y-m-d H:i:s')
            )) {
                $this->db->rollBack();
                $this->lastError = 'The extension conflicts with the next chapel booking.';
                return false;
            }

            $history = $this->db->prepare("
                INSERT INTO chapel_schedule_extensions
                    (schedule_id, previous_end, extended_end, reason, extended_by, is_override)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $history->execute([
                (int)$scheduleId,
                $previousEnd->format('Y-m-d H:i:s'),
                $extendedEnd->format('Y-m-d H:i:s'),
                $reason !== null ? mb_substr(trim((string)$reason), 0, 255) : null,
                (int)$userId,
                $rule['override'] ? 1 : 0,
            ]);
            $extensionId = (int)$this->db->lastInsertId();
            require_once __DIR__ . '/BillingService.php';
            (new BillingService($this->db, (int)$userId))->postChapelExtension($extensionId);
            $update = $this->db->prepare("
                UPDATE schedules SET scheduled_end = ?, is_extended = 1
                WHERE id = ?
            ");
            $update->execute([$extendedEnd->format('Y-m-d H:i:s'), (int)$scheduleId]);
            // Waiting families get the new transfer time (new end + cleaning buffer) and a notification.
            $holding->afterExtension((int)$scheduleId, $extendedEnd->format('Y-m-d H:i:s'));
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Chapel::extendSchedule error: ' . $e->getMessage());
            $this->lastError = $e instanceof DomainException ? $e->getMessage() : null;
            return false;
        }
    }

    /** Mark a currently-occupied chapel as running past its expected time. */
    public function markExtended($scheduleId, $extended = true) {
        if (!$this->db) return false;
        try {
            $this->db->prepare("UPDATE schedules SET is_extended = ? WHERE id = ?")
                     ->execute([$extended ? 1 : 0, $scheduleId]);
            return true;
        } catch (Throwable $e) {
            error_log('Chapel::markExtended error: ' . $e->getMessage());
            return false;
        }
    }
}
