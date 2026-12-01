<?php
/**
 * FleetSchedule.php
 * The Fleet Schedule board (pages/fleet_schedule.php, api/fleet_schedule.php): board blocks, drag-move,
 * resize, conflict lists, "My Schedule", the daily dispatch sheet and the case search for new trips.
 *
 * Trip storage, the double-booking check (vehicle, driver, buffer, schedules.driver_id, maintenance,
 * registration) and the approval hand-off live in FleetTrip; this class adds the scheduling rules on top
 * (slot snapping, night lane, durations) and keeps them out of the page.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fleet_schema.php';
require_once __DIR__ . '/FleetTrip.php';
require_once __DIR__ . '/Notification.php';

class FleetSchedule {
    const SLOT_MINUTES = 30;
    const MAX_RANGE_DAYS = 42;

    private $pdo;
    private $staffId;
    private $trips;

    public function __construct(PDO $pdo = null, $staffId = null) {
        $this->pdo = $pdo ?: Database::getInstance()->getConnection();
        $this->staffId = $staffId !== null ? (int)$staffId : (int)($_SESSION['user_id'] ?? 0);
        $this->trips = new FleetTrip($this->pdo, $this->staffId);
    }

    public function settings() {
        return $this->trips->settings();
    }

    // ── Pure rules (tests/fleet_schedule.php) ───────────────────────────

    /** Same rule as the booking check: overlap, or closer together than the buffer. */
    public static function overlaps($aStart, $aEnd, $bStart, $bEnd, $bufferMinutes = 0) {
        return FleetTrip::overlaps($aStart, $aEnd, $bStart, $bEnd, $bufferMinutes);
    }

    public static function canTransition($from, $to) {
        return FleetTrip::canTransition($from, $to);
    }

    /** Round a datetime to the nearest 30-minute slot. */
    public static function snap($datetime) {
        $ts = is_numeric($datetime) ? (int)$datetime : strtotime($datetime);
        $slot = self::SLOT_MINUTES * 60;
        return date('Y-m-d H:i:s', (int)round($ts / $slot) * $slot);
    }

    /** True when a trip starts outside working hours and belongs in the night lane. */
    public static function isNight($start, $dayStart, $dayEnd) {
        $hm = date('H:i', strtotime($start));
        return $hm < $dayStart || $hm >= $dayEnd;
    }

    /** Error for a resize, or null. A trip is at least one slot and at most 24 hours. */
    public static function durationError($start, $end) {
        $minutes = (strtotime($end) - strtotime($start)) / 60;
        if ($minutes < self::SLOT_MINUTES) return 'A trip must be at least 30 minutes long.';
        if ($minutes > 24 * 60) return 'A trip cannot be longer than 24 hours.';
        return null;
    }

    public static function parseDate($value) {
        $d = DateTime::createFromFormat('!Y-m-d', (string)$value);
        return ($d && $d->format('Y-m-d') === $value) ? $value : null;
    }

    public static function parseDateTime($value) {
        $value = str_replace('T', ' ', trim((string)$value));
        if (strlen($value) === 16) $value .= ':00';
        $d = DateTime::createFromFormat('!Y-m-d H:i:s', $value);
        return ($d && $d->format('Y-m-d H:i:s') === $value) ? $value : null;
    }

    // ── Board ───────────────────────────────────────────────────────────

    /** Board data for [start, end]. Drivers only ever get their own trips. */
    public function board($start, $end, $view, array $filters, $user) {
        $start = self::parseDateTime($start);
        $end = self::parseDateTime($end);
        if (!$start || !$end || $end <= $start) throw new InvalidArgumentException('Choose a valid date range.');
        if (strtotime($end) - strtotime($start) > self::MAX_RANGE_DAYS * 86400) throw new InvalidArgumentException('The range is too long.');
        $view = $view === 'driver' ? 'driver' : 'vehicle';

        $clean = [];
        foreach (['type', 'vehicle_type', 'status'] as $key) {
            if (!empty($filters[$key])) $clean[$key] = (string)$filters[$key];
        }
        foreach (['driver_id', 'chapel_id'] as $key) {
            if ((int)($filters[$key] ?? 0) > 0) $clean[$key] = (int)$filters[$key];
        }
        if (!fleetCan($user, 'view_all')) {
            $view = 'driver';
            $clean['driver_id'] = $this->staffId;
        }

        $data = $this->trips->boardData($start, $end, $view, $clean);
        $settings = $data['settings'];
        $canEdit = fleetCan($user, 'manage_trips');
        foreach ($data['blocks'] as &$b) {
            $b['night'] = $b['kind'] === 'trip' && $settings['night_lane'] && self::isNight($b['start'], $settings['day_start'], $settings['day_end']);
            $b['editable'] = $canEdit && !empty($b['editable']);
        }
        unset($b);
        if ($view === 'driver' && !fleetCan($user, 'view_all')) {
            $data['rows'] = array_values(array_filter($data['rows'], function ($r) { return (int)$r['id'] === $this->staffId; }));
        }
        $data['view'] = $view;
        $data['can_edit'] = $canEdit;
        return $data;
    }

    /** Conflict panel for every day in [from, to] (max 42 days). */
    public function conflicts($from, $to = null) {
        $from = self::parseDate($from);
        $to = $to ? self::parseDate($to) : $from;
        if (!$from || !$to || $to < $from) throw new InvalidArgumentException('Choose a valid date.');
        $out = [];
        for ($d = $from, $i = 0; $d <= $to && $i < self::MAX_RANGE_DAYS; $d = date('Y-m-d', strtotime($d . ' +1 day')), $i++) {
            $out = array_merge($out, $this->trips->conflictsForDate($d));
        }
        return $out;
    }

    // ── Changes ─────────────────────────────────────────────────────────

    /**
     * Check a drag (new start, and/or new row) or resize (new end) without saving.
     * Returns [trip, changes, conflicts]. Changes keep the trip's duration on a move.
     */
    public function preview($tripId, array $in) {
        $trip = $this->trips->getById($tripId, false);
        if (!$trip) throw new RuntimeException('Trip not found.');
        if ($trip['status'] !== 'scheduled') throw new RuntimeException('Only scheduled trips can be moved or resized.');

        $changes = [];
        $duration = strtotime($trip['scheduled_end']) - strtotime($trip['scheduled_start']);
        if (($in['scheduled_start'] ?? '') !== '') {
            $start = self::parseDateTime($in['scheduled_start']);
            if (!$start) throw new InvalidArgumentException('Enter a valid start time.');
            $changes['scheduled_start'] = self::snap($start);
            $changes['scheduled_end'] = date('Y-m-d H:i:s', strtotime($changes['scheduled_start']) + $duration);
        }
        if (($in['scheduled_end'] ?? '') !== '') {
            $end = self::parseDateTime($in['scheduled_end']);
            if (!$end) throw new InvalidArgumentException('Enter a valid end time.');
            $changes['scheduled_end'] = self::snap($end);
            $error = self::durationError($changes['scheduled_start'] ?? $trip['scheduled_start'], $changes['scheduled_end']);
            if ($error) throw new InvalidArgumentException($error);
        }
        foreach (['vehicle_id', 'driver_id'] as $key) {
            if (array_key_exists($key, $in) && $in[$key] !== '' && $in[$key] !== null) {
                $changes[$key] = (int)$in[$key] ?: null;
            }
        }
        if (!$changes) throw new InvalidArgumentException('Nothing to change.');

        $next = array_merge($trip, $changes);
        $conflicts = $this->trips->findConflicts($next['vehicle_id'], $next['driver_id'], $next['scheduled_start'], $next['scheduled_end'],
            (int)$trip['id'], $trip['reservation_id'], $trip['trip_type']);
        return [$trip, $changes, $conflicts];
    }

    /**
     * Save a move or resize after preview(). Re-runs the conflict check inside FleetTrip::update.
     * Returns ['pending_approval' => bool, 'request_id' => ?int, 'trip' => ?array].
     */
    public function apply($tripId, array $in, $user, $kind = 'move') {
        [$trip, $changes] = $this->preview($tripId, $in);
        $result = $this->trips->move($tripId, $changes, $user);
        $fresh = $this->trips->getById($tripId, false);
        if ($result['pending_approval']) {
            return $result + ['trip' => $fresh];
        }
        $what = $kind === 'resize'
            ? 'Resized trip ' . $trip['trip_code'] . ' to end ' . fleetTime($fresh['scheduled_end'])
            : 'Moved trip ' . $trip['trip_code'] . ' to ' . fleetDateTime($fresh['scheduled_start']) . ($fresh['vehicle_name'] ? ' on ' . $fresh['vehicle_name'] : '');
        $this->notifyAdmins(($kind === 'resize' ? 'Trip resized: ' : 'Trip moved: ') . $trip['trip_code'], $what . '.');
        return $result + ['trip' => $fresh];
    }

    public function create(array $in) {
        $id = $this->trips->create($in);
        $trip = $this->trips->getById($id, false);
        $this->notifyAdmins('Trip scheduled: ' . $trip['trip_code'],
            FLEET_TRIP_TYPES[$trip['trip_type']] . ' trip ' . $trip['trip_code'] . ' on ' . fleetDateTime($trip['scheduled_start'])
            . ($trip['deceased_name'] ? ' for ' . $trip['deceased_name'] : '') . '.');
        return $trip;
    }

    public function cancel($tripId, $reason, $user) {
        $trip = $this->trips->changeStatus($tripId, 'cancelled', ['cancel_reason' => $reason], $user);
        $this->notifyAdmins('Trip cancelled: ' . $trip['trip_code'], "Trip {$trip['trip_code']} on " . fleetDateTime($trip['scheduled_start']) . ' was cancelled.');
        return $trip;
    }

    public function availability($start, $end, $type, $excludeTripId = null, $reservationId = null) {
        $start = self::parseDateTime($start);
        $end = self::parseDateTime($end);
        if (!$start || !$end || $end <= $start) throw new InvalidArgumentException('Choose a valid time range.');
        return $this->trips->availability($start, $end, isset(FLEET_TRIP_TYPES[$type]) ? $type : null, $excludeTripId, $reservationId);
    }

    public function trip($id) {
        return $this->trips->getById($id, true);
    }

    public function canSee(array $trip, $user) {
        return $this->trips->canSee($trip, $user);
    }

    public function crewCandidates() {
        return $this->trips->crewCandidates();
    }

    /** Admins and head managers hear about every board change (the driver is notified by FleetTrip). */
    private function notifyAdmins($title, $message) {
        try {
            $n = new Notification();
            foreach (['admin', 'head_manager'] as $role) $n->notifyRole($role, 'fleet', $title, $message);
        } catch (Throwable $e) {
            error_log('FleetSchedule::notifyAdmins: ' . $e->getMessage());
        }
    }

    // ── New-trip helpers ────────────────────────────────────────────────

    /** Reservations / deceased records matching $q, with their pick-up contract and interment time. */
    public function searchCases($q) {
        $q = trim((string)$q);
        if (mb_strlen($q) < 2) return [];
        $like = '%' . $q . '%';
        $stmt = $this->pdo->prepare("
            SELECT r.id AS reservation_id, d.id AS deceased_id, pc.id AS pickup_contract_id, pc.pickup_datetime,
                   COALESCE(NULLIF(TRIM(CONCAT_WS(' ', d.first_name, d.last_name)), ''),
                            NULLIF(TRIM(CONCAT_WS(' ', r.deceased_first_name, r.deceased_family_name)), ''), r.deceased_name) AS deceased_name,
                   COALESCE(NULLIF(d.contract_number, ''), r.contract_number) AS contract_number, r.family_name
            FROM reservations r
            LEFT JOIN deceased_registry d ON d.id = (SELECT MAX(id) FROM deceased_registry WHERE reservation_id = r.id)
            LEFT JOIN pickup_contracts pc ON pc.reservation_id = r.id
            WHERE LOWER(COALESCE(r.status, '')) <> 'cancelled'
              AND (r.deceased_name LIKE ? OR r.deceased_first_name LIKE ? OR r.deceased_family_name LIKE ? OR r.family_name LIKE ?
                   OR r.contract_number LIKE ? OR d.first_name LIKE ? OR d.last_name LIKE ? OR d.contract_number LIKE ?)
            ORDER BY r.id DESC LIMIT 15
        ");
        $stmt->execute(array_fill(0, 8, $like));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['interment_datetime'] = $r['deceased_id'] ? $this->trips->intermentDateTime((int)$r['deceased_id']) : null;
        }
        unset($r);
        return $rows;
    }

    /**
     * Form defaults for a new trip. Pick-ups follow pickup_contracts.pickup_datetime; burials follow the
     * interment date/time on the deceased record. A slot the user clicked overrides the time.
     */
    public function prefill($type, $reservationId, $deceasedId, $contractId, $slotStart = null) {
        $settings = $this->settings();
        $data = null;
        if ($type === 'pickup' && $contractId) $data = $this->trips->pickupPrefill($contractId);
        if ($type === 'burial' && $deceasedId) $data = $this->trips->burialPrefill($deceasedId);
        if (!$data) {
            $data = ['trip_type' => $type, 'reservation_id' => $reservationId ?: null, 'deceased_id' => $deceasedId ?: null,
                     'pickup_contract_id' => $contractId ?: null, 'origin' => '', 'destination' => '', 'stops' => []];
            if ($type === 'pickup') $data['destination'] = FleetTrip::CHAPEL_NAME;
            if ($type === 'burial') $data['origin'] = FleetTrip::CHAPEL_NAME;
        }
        $slotStart = $slotStart ? self::parseDateTime($slotStart) : null;
        if ($slotStart || empty($data['scheduled_start'])) {
            $start = $slotStart ?: date('Y-m-d H:i:s', strtotime(date('Y-m-d') . ' ' . $settings['day_start']) + 86400);
            $data['scheduled_start'] = $start;
            $data['scheduled_end'] = date('Y-m-d H:i:s', strtotime($start) + FleetTrip::durationFor($type, $settings) * 60);
        }
        $data['source_label'] = $type === 'pickup' && $contractId ? 'Pick-up time from the contract'
            : ($type === 'burial' && $deceasedId ? 'Interment time from the deceased record' : null);
        return $data;
    }

    // ── Driver view & dispatch sheet ────────────────────────────────────

    public function myTrips($days = 7) {
        return $this->trips->myTrips($this->staffId, $days);
    }

    /** Trips on $date grouped by vehicle and by driver, with crew and stops, for the printable sheet. */
    public function dispatchSheet($date) {
        $date = self::parseDate($date) ?: date('Y-m-d', strtotime('+1 day'));
        $trips = [];
        foreach ($this->trips->getAll(['date' => $date, 'exclude_cancelled' => true]) as $t) {
            $trips[] = $this->trips->getById((int)$t['id'], true);
        }
        $byVehicle = [];
        $byDriver = [];
        foreach ($trips as $t) {
            $byVehicle[$t['vehicle_name'] ? $t['vehicle_name'] . ' (' . $t['plate_number'] . ')' : 'No vehicle assigned'][] = $t;
            $byDriver[$t['driver_name'] ?: 'No driver assigned'][] = $t;
        }
        return ['date' => $date, 'trips' => $trips, 'by_vehicle' => $byVehicle, 'by_driver' => $byDriver, 'conflicts' => $this->trips->conflictsForDate($date)];
    }
}
