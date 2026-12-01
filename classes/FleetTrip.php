<?php
/**
 * FleetTrip.php
 * Pick-up, burial and transfer trips: validation, the double-booking check, status transitions,
 * the Fleet Scheduling board, conflict lists, driver reminders and the links to pick-up contracts,
 * the deceased registry, schedules and billing.
 *
 * Pages and APIs only call into this class; every rule lives here.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fleet_schema.php';
require_once __DIR__ . '/Activity.php';
require_once __DIR__ . '/Notification.php';
require_once __DIR__ . '/Vehicle.php';

/** Thrown when a trip would double-book a vehicle or driver; carries the conflict list for the UI. */
class FleetConflictException extends RuntimeException {
    public $conflicts;
    public function __construct(array $conflicts) {
        $this->conflicts = $conflicts;
        parent::__construct(implode(' ', array_column($conflicts, 'message')));
    }
}

class FleetTrip {
    /** Allowed status moves. completed and cancelled are final. */
    const TRANSITIONS = [
        'scheduled'  => ['dispatched', 'cancelled'],
        'dispatched' => ['en_route', 'cancelled'],
        'en_route'   => ['arrived', 'cancelled'],
        'arrived'    => ['completed', 'cancelled'],
        'completed'  => [],
        'cancelled'  => [],
    ];
    const ACTIVE_STATUSES = ['dispatched', 'en_route', 'arrived'];
    /** Administrative staff may edit their own trip freely for this long; after that changes need approval (same as Scheduling). */
    const EDIT_WINDOW_MINUTES = 30;
    const CHAPEL_NAME = 'St. Peter Chapel';

    private $pdo;
    private $staffId;
    private $settings;
    private static $registryColumns = null;

    public function __construct(PDO $pdo = null, $staffId = null) {
        $this->pdo = $pdo ?: Database::getInstance()->getConnection();
        $this->staffId = $staffId !== null ? (int)$staffId : (int)($_SESSION['user_id'] ?? 0);
        if (!$this->pdo->inTransaction()) ensureFleetSchema($this->pdo);
        $this->settings = getFleetSettings($this->pdo);
    }

    public function settings() {
        return $this->settings;
    }

    // ── Pure rules (unit-tested in tests/fleet_double_booking.php and tests/fleet_status_transitions.php) ──

    /**
     * Two time ranges collide when they overlap or sit closer than the buffer (cleaning / refuel time).
     * Ranges that touch exactly are fine when the buffer is 0.
     */
    public static function overlaps($aStart, $aEnd, $bStart, $bEnd, $bufferMinutes = 0) {
        $buffer = max(0, (int)$bufferMinutes) * 60;
        $aS = is_numeric($aStart) ? (int)$aStart : strtotime($aStart);
        $aE = is_numeric($aEnd) ? (int)$aEnd : strtotime($aEnd);
        $bS = is_numeric($bStart) ? (int)$bStart : strtotime($bStart);
        $bE = is_numeric($bEnd) ? (int)$bEnd : strtotime($bEnd);
        return $aS < $bE + $buffer && $bS < $aE + $buffer;
    }

    public static function canTransition($from, $to) {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** Error message for an odometer pair, or null when valid. */
    public static function odometerError($start, $end) {
        if ($end === null || $end === '' || !is_numeric($end) || (int)$end < 0) return 'Enter the ending odometer reading.';
        if ($start !== null && $start !== '' && (int)$end < (int)$start) {
            return 'The ending odometer (' . number_format((int)$end) . ' km) cannot be lower than the starting reading (' . number_format((int)$start) . ' km).';
        }
        return null;
    }

    public static function durationFor($tripType, array $settings) {
        return (int)($settings['durations'][$tripType] ?? 90);
    }

    // ── Reading ──────────────────────────────────────────────────────────

    private function registryColumns() {
        if (self::$registryColumns === null) {
            self::$registryColumns = $this->pdo->query("SHOW TABLES LIKE 'deceased_registry'")->fetchColumn()
                ? $this->pdo->query('SHOW COLUMNS FROM deceased_registry')->fetchAll(PDO::FETCH_COLUMN)
                : [];
        }
        return self::$registryColumns;
    }

    private function deceasedNameSql() {
        return "COALESCE(NULLIF(TRIM(CONCAT_WS(' ', d.first_name, d.middle_name, d.last_name)), ''),
                         NULLIF(TRIM(CONCAT_WS(' ', r.deceased_first_name, r.deceased_middle_name, r.deceased_family_name)), ''),
                         r.deceased_name)";
    }

    private function baseSelect() {
        return "
            SELECT t.*,
                   v.vehicle_name, v.plate_number, v.type AS vehicle_type, v.status AS vehicle_status,
                   v.registration_expiry, v.insurance_expiry,
                   s.full_name AS driver_name,
                   {$this->deceasedNameSql()} AS deceased_name,
                   COALESCE(NULLIF(d.contract_number, ''), r.contract_number,
                            IF(t.pickup_contract_id IS NULL, NULL, CONCAT('PC-', LPAD(t.pickup_contract_id, 6, '0')))) AS contract_number,
                   r.family_name, r.phone_number,
                   ch.name AS chapel_name,
                   cb.full_name AS created_by_name
            FROM fleet_trips t
            LEFT JOIN vehicles v ON v.id = t.vehicle_id
            LEFT JOIN staff s ON s.id = t.driver_id
            LEFT JOIN deceased_registry d ON d.id = t.deceased_id
            LEFT JOIN reservations r ON r.id = COALESCE(t.reservation_id, d.reservation_id)
            LEFT JOIN chapels ch ON ch.id = t.chapel_id
            LEFT JOIN staff cb ON cb.id = t.created_by
        ";
    }

    /**
     * Filters: start, end (datetime range, overlap), date, type, status, vehicle_id, driver_id (driver or crew),
     * vehicle_type, chapel_id, search, reservation_id, deceased_id, limit.
     */
    public function getAll(array $f = []) {
        $where = [];
        $params = [];
        if (!empty($f['start']) && !empty($f['end'])) {
            $where[] = 't.scheduled_start < ? AND t.scheduled_end > ?';
            array_push($params, $f['end'], $f['start']);
        }
        if (!empty($f['date'])) {
            $where[] = 'DATE(t.scheduled_start) = ?';
            $params[] = $f['date'];
        }
        if (!empty($f['type']) && isset(FLEET_TRIP_TYPES[$f['type']])) { $where[] = 't.trip_type = ?'; $params[] = $f['type']; }
        if (!empty($f['status'])) {
            $statuses = array_values(array_intersect((array)$f['status'], array_keys(FLEET_TRIP_STATUS)));
            if ($statuses) {
                $where[] = 't.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
                $params = array_merge($params, $statuses);
            }
        }
        if (!empty($f['exclude_cancelled'])) $where[] = "t.status <> 'cancelled'";
        if (!empty($f['vehicle_id'])) { $where[] = 't.vehicle_id = ?'; $params[] = (int)$f['vehicle_id']; }
        if (!empty($f['vehicle_type']) && isset(FLEET_VEHICLE_TYPES[$f['vehicle_type']])) { $where[] = 'v.type = ?'; $params[] = $f['vehicle_type']; }
        if (!empty($f['chapel_id'])) { $where[] = 't.chapel_id = ?'; $params[] = (int)$f['chapel_id']; }
        if (!empty($f['reservation_id'])) { $where[] = '(t.reservation_id = ? OR d.reservation_id = ?)'; $params[] = (int)$f['reservation_id']; $params[] = (int)$f['reservation_id']; }
        if (!empty($f['deceased_id'])) { $where[] = 't.deceased_id = ?'; $params[] = (int)$f['deceased_id']; }
        if (!empty($f['driver_id'])) {
            $where[] = '(t.driver_id = ? OR EXISTS (SELECT 1 FROM fleet_trip_crew c WHERE c.trip_id = t.id AND c.staff_id = ?))';
            $params[] = (int)$f['driver_id'];
            $params[] = (int)$f['driver_id'];
        }
        if (!empty($f['search'])) {
            $where[] = "(t.trip_code LIKE ? OR t.origin LIKE ? OR t.destination LIKE ? OR {$this->deceasedNameSql()} LIKE ?)";
            $like = '%' . $f['search'] . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $limit = max(1, min(1000, (int)($f['limit'] ?? 500)));
        $order = !empty($f['order_desc']) ? 'DESC' : 'ASC';
        $stmt = $this->pdo->prepare($this->baseSelect()
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY t.scheduled_start {$order}, t.id {$order} LIMIT {$limit}");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById($id, $withDetails = true) {
        $stmt = $this->pdo->prepare($this->baseSelect() . ' WHERE t.id = ?');
        $stmt->execute([(int)$id]);
        $trip = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$trip || !$withDetails) return $trip ?: null;

        $crew = $this->pdo->prepare('SELECT c.staff_id, c.crew_role, s.full_name, s.role FROM fleet_trip_crew c JOIN staff s ON s.id = c.staff_id WHERE c.trip_id = ? ORDER BY FIELD(c.crew_role, "driver","helper","embalmer","pallbearer"), s.full_name');
        $crew->execute([(int)$id]);
        $stops = $this->pdo->prepare('SELECT * FROM fleet_trip_stops WHERE trip_id = ? ORDER BY stop_order');
        $stops->execute([(int)$id]);
        $insp = $this->pdo->prepare('SELECT i.*, s.full_name AS inspected_by_name FROM vehicle_inspections i LEFT JOIN staff s ON s.id = i.inspected_by WHERE i.trip_id = ? ORDER BY i.inspected_at DESC');
        $insp->execute([(int)$id]);
        $trip['crew'] = $crew->fetchAll(PDO::FETCH_ASSOC);
        $trip['stops'] = $stops->fetchAll(PDO::FETCH_ASSOC);
        $trip['inspections'] = $insp->fetchAll(PDO::FETCH_ASSOC);
        return $trip;
    }

    /** True when the user may see this trip (drivers: only their own or ones they crew). */
    public function canSee(array $trip, $user) {
        if (fleetCan($user, 'view_all')) return true;
        if (fleetRole($user) !== 'driver') return false;
        if ((int)$trip['driver_id'] === $this->staffId) return true;
        $stmt = $this->pdo->prepare('SELECT 1 FROM fleet_trip_crew WHERE trip_id = ? AND staff_id = ?');
        $stmt->execute([(int)$trip['id'], $this->staffId]);
        return (bool)$stmt->fetchColumn();
    }

    // ── Double-booking / availability ────────────────────────────────────

    /**
     * Everything that blocks assigning $vehicleId / $driverId to [$start, $end).
     * Each entry: ['code' => ..., 'message' => ..., 'trip_id' => ?int].
     * Checks: overlapping trips (with buffer), vehicle maintenance & status, registration/insurance on the
     * trip date, driver role/status, and the driver's duties in the existing `schedules` table.
     */
    public function findConflicts($vehicleId, $driverId, $start, $end, $excludeTripId = null, $reservationId = null, $tripType = null) {
        $conflicts = [];
        $buffer = $this->settings['buffer_minutes'];
        $exclude = (int)$excludeTripId;
        // Widen the SQL window by the buffer so neighbours inside the buffer are found too.
        $winStart = date('Y-m-d H:i:s', strtotime($start) - $buffer * 60);
        $winEnd = date('Y-m-d H:i:s', strtotime($end) + $buffer * 60);

        if ($vehicleId) {
            $vehicle = (new Vehicle($this->pdo))->getById($vehicleId);
            if (!$vehicle) {
                return [['code' => 'vehicle_missing', 'message' => 'The selected vehicle no longer exists.']];
            }
            $label = $vehicle['vehicle_name'] . ' (' . $vehicle['plate_number'] . ')';
            if (in_array($vehicle['status'], ['maintenance', 'out_of_service'], true)) {
                $conflicts[] = ['code' => 'vehicle_unavailable', 'message' => "{$label} is marked " . strtolower(FLEET_VEHICLE_STATUS[$vehicle['status']]) . '.'];
            }
            if (Vehicle::isExpiredOn($vehicle, $start)) {
                $conflicts[] = ['code' => 'vehicle_expired', 'message' => "{$label}'s registration or insurance is expired on " . date('M j, Y', strtotime($start)) . '.'];
            }
            if ($tripType === 'burial' && $vehicle['type'] !== 'hearse') {
                $conflicts[] = ['code' => 'vehicle_type', 'message' => 'Burial trips need a hearse.'];
            }
            $stmt = $this->pdo->prepare("
                SELECT id, trip_code, scheduled_start, scheduled_end FROM fleet_trips
                WHERE vehicle_id = ? AND id <> ? AND status <> 'cancelled'
                  AND scheduled_start < ? AND scheduled_end > ?
            ");
            $stmt->execute([(int)$vehicleId, $exclude, $winEnd, $winStart]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
                if (self::overlaps($start, $end, $t['scheduled_start'], $t['scheduled_end'], $buffer)) {
                    $conflicts[] = ['code' => 'vehicle_double_booked', 'trip_id' => (int)$t['id'],
                        'message' => "{$label} is already on {$t['trip_code']} (" . fleetTime($t['scheduled_start']) . '–' . fleetTime($t['scheduled_end']) . ", plus {$buffer}-min buffer)."];
                }
            }
            $maint = $this->pdo->prepare("
                SELECT maintenance_type, service_date FROM vehicle_maintenance
                WHERE vehicle_id = ? AND status IN ('scheduled','in_progress') AND service_date BETWEEN ? AND ?
            ");
            $maint->execute([(int)$vehicleId, substr($start, 0, 10), substr($end, 0, 10)]);
            foreach ($maint->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $conflicts[] = ['code' => 'vehicle_maintenance', 'message' => "{$label} is booked for " . strtolower(FLEET_MAINT_TYPES[$m['maintenance_type']] ?? 'maintenance') . ' on ' . date('M j', strtotime($m['service_date'])) . '.'];
            }
        }

        if ($driverId) {
            $driver = $this->pdo->prepare("SELECT full_name, role, status FROM staff WHERE id = ?");
            $driver->execute([(int)$driverId]);
            $d = $driver->fetch(PDO::FETCH_ASSOC);
            if (!$d || strtolower($d['role']) !== 'driver' || strtolower((string)$d['status']) !== 'active') {
                $conflicts[] = ['code' => 'driver_invalid', 'message' => 'Only active staff with the Driver role can drive.'];
            } else {
                $stmt = $this->pdo->prepare("
                    SELECT id, trip_code, scheduled_start, scheduled_end FROM fleet_trips
                    WHERE driver_id = ? AND id <> ? AND status <> 'cancelled'
                      AND scheduled_start < ? AND scheduled_end > ?
                ");
                $stmt->execute([(int)$driverId, $exclude, $winEnd, $winStart]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
                    if (self::overlaps($start, $end, $t['scheduled_start'], $t['scheduled_end'], $buffer)) {
                        $conflicts[] = ['code' => 'driver_double_booked', 'trip_id' => (int)$t['id'],
                            'message' => "{$d['full_name']} is already driving {$t['trip_code']} (" . fleetTime($t['scheduled_start']) . '–' . fleetTime($t['scheduled_end']) . ').'];
                    }
                }
                foreach ($this->driverScheduleDuties($driverId, $start, $end, $reservationId) as $duty) {
                    $conflicts[] = ['code' => 'driver_scheduled', 'message' => "{$d['full_name']} is assigned in Scheduling to {$duty['client_name']} on " . date('M j', strtotime($duty['date'])) . '.'];
                }
            }
        }
        return $conflicts;
    }

    /**
     * The driver's other duties in the existing `schedules` table on the trip's date(s). A schedule row has a
     * date (and only check-in/out times), so a duty that day blocks the driver unless it is for the same case.
     */
    private function driverScheduleDuties($driverId, $start, $end, $reservationId = null) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, date, client_name FROM schedules
                WHERE driver_id = ? AND date BETWEEN ? AND ?
                  AND LOWER(COALESCE(status, '')) NOT IN ('cancelled','completed')
                  AND (reservation_id IS NULL OR reservation_id <> ?)
            ");
            $stmt->execute([(int)$driverId, substr($start, 0, 10), substr($end, 0, 10), (int)$reservationId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('FleetTrip::driverScheduleDuties: ' . $e->getMessage());
            return [];
        }
    }

    /** Vehicles and drivers for a time range, each flagged free or with the reasons it is not. */
    public function availability($start, $end, $tripType = null, $excludeTripId = null, $reservationId = null) {
        $vehicles = [];
        foreach ((new Vehicle($this->pdo))->getAll() as $v) {
            $conflicts = $this->findConflicts((int)$v['id'], null, $start, $end, $excludeTripId, $reservationId, $tripType);
            $vehicles[] = [
                'id' => (int)$v['id'], 'vehicle_name' => $v['vehicle_name'], 'plate_number' => $v['plate_number'],
                'type' => $v['type'], 'status' => $v['status'], 'current_odometer' => (int)$v['current_odometer'],
                'available' => !$conflicts, 'reasons' => array_column($conflicts, 'message'),
                'preferred' => ($tripType === 'pickup' && $v['type'] === 'pickup_van') || ($tripType === 'burial' && $v['type'] === 'hearse'),
            ];
        }
        // Preferred type first (pick-up van for pick-ups, hearse for burials), then free ones.
        usort($vehicles, static function ($a, $b) {
            return [$b['available'], $b['preferred']] <=> [$a['available'], $a['preferred']];
        });

        $drivers = [];
        $stmt = $this->pdo->query("SELECT id, full_name FROM staff WHERE LOWER(role) = 'driver' AND LOWER(COALESCE(status,'active')) = 'active' ORDER BY full_name");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $conflicts = $this->findConflicts(null, (int)$d['id'], $start, $end, $excludeTripId, $reservationId);
            $drivers[] = ['id' => (int)$d['id'], 'full_name' => $d['full_name'], 'available' => !$conflicts, 'reasons' => array_column($conflicts, 'message')];
        }
        usort($drivers, static function ($a, $b) { return $b['available'] <=> $a['available']; });
        return ['vehicles' => $vehicles, 'drivers' => $drivers];
    }

    /** Active staff who can ride as crew (helpers, embalmers, drivers). */
    public function crewCandidates() {
        return $this->pdo->query("
            SELECT id, full_name, role FROM staff
            WHERE LOWER(role) IN ('helper','embalmer','driver') AND LOWER(COALESCE(status,'active')) = 'active'
            ORDER BY FIELD(LOWER(role), 'helper','embalmer','driver'), full_name
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Validation ───────────────────────────────────────────────────────

    private static function parseDateTime($value) {
        $value = str_replace('T', ' ', trim((string)$value));
        if (strlen($value) === 16) $value .= ':00';
        $d = DateTime::createFromFormat('!Y-m-d H:i:s', $value);
        return ($d && $d->format('Y-m-d H:i:s') === $value) ? $value : null;
    }

    /** Clean trip input. Returns the data array or throws InvalidArgumentException with a user-facing message. */
    public function validateInput(array $in, array $existing = null) {
        $str = static function ($key, $max) use ($in) {
            $value = trim((string)($in[$key] ?? ''));
            return $value === '' ? null : mb_substr($value, 0, $max);
        };
        $int = static function ($key) use ($in) {
            $value = (int)($in[$key] ?? 0);
            return $value > 0 ? $value : null;
        };

        $type = (string)($in['trip_type'] ?? ($existing['trip_type'] ?? ''));
        if (!isset(FLEET_TRIP_TYPES[$type])) throw new InvalidArgumentException('Choose a trip type.');

        $start = self::parseDateTime($in['scheduled_start'] ?? '');
        if (!$start) throw new InvalidArgumentException('Enter a valid start date and time.');
        $end = ($in['scheduled_end'] ?? '') !== '' ? self::parseDateTime($in['scheduled_end']) : null;
        if (($in['scheduled_end'] ?? '') !== '' && !$end) throw new InvalidArgumentException('Enter a valid end date and time.');
        if (!$end) $end = date('Y-m-d H:i:s', strtotime($start) + self::durationFor($type, $this->settings) * 60);
        if (strtotime($end) <= strtotime($start)) throw new InvalidArgumentException('The trip must end after it starts.');
        if (strtotime($end) - strtotime($start) > 24 * 3600) throw new InvalidArgumentException('A trip cannot be longer than 24 hours.');

        $data = [
            'trip_type' => $type,
            'reservation_id' => $int('reservation_id'),
            'deceased_id' => $int('deceased_id'),
            'pickup_contract_id' => $int('pickup_contract_id'),
            'vehicle_id' => $int('vehicle_id'),
            'driver_id' => $int('driver_id'),
            'chapel_id' => $int('chapel_id'),
            'origin' => $str('origin', 255),
            'destination' => $str('destination', 255),
            'cemetery_name' => $str('cemetery_name', 150),
            'scheduled_start' => $start,
            'scheduled_end' => $end,
            'notes' => $str('notes', 2000),
        ];
        if ($data['origin'] === null || $data['destination'] === null) throw new InvalidArgumentException('Origin and destination are required.');

        foreach (['reservations' => 'reservation_id', 'deceased_registry' => 'deceased_id', 'pickup_contracts' => 'pickup_contract_id', 'vehicles' => 'vehicle_id', 'chapels' => 'chapel_id'] as $table => $key) {
            if ($data[$key] === null) continue;
            $chk = $this->pdo->prepare("SELECT 1 FROM {$table} WHERE id = ?");
            $chk->execute([$data[$key]]);
            if (!$chk->fetchColumn()) throw new InvalidArgumentException('A linked record (' . str_replace('_id', '', $key) . ') no longer exists.');
        }
        // A deceased record carries its reservation.
        if ($data['deceased_id'] && !$data['reservation_id']) {
            $r = $this->pdo->prepare('SELECT reservation_id FROM deceased_registry WHERE id = ?');
            $r->execute([$data['deceased_id']]);
            $data['reservation_id'] = ((int)$r->fetchColumn()) ?: null;
        }

        // Crew: [{staff_id, crew_role}]
        $crew = [];
        foreach ((array)($in['crew'] ?? []) as $member) {
            $sid = (int)($member['staff_id'] ?? 0);
            $role = (string)($member['crew_role'] ?? 'helper');
            if ($sid < 1 || !isset(FLEET_CREW_ROLES[$role]) || $role === 'driver' || $sid === (int)$data['driver_id']) continue;
            $crew[$sid] = ['staff_id' => $sid, 'crew_role' => $role];
        }
        if ($crew) {
            $ids = array_keys($crew);
            $chk = $this->pdo->prepare('SELECT COUNT(*) FROM staff WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ") AND LOWER(COALESCE(status,'active')) = 'active'");
            $chk->execute($ids);
            if ((int)$chk->fetchColumn() !== count($ids)) throw new InvalidArgumentException('Every crew member must be an active staff account.');
        }
        $data['crew'] = array_values($crew);

        // Stops: [{stop_type, location, planned_time}]
        $stops = [];
        foreach ((array)($in['stops'] ?? []) as $stop) {
            $location = trim((string)($stop['location'] ?? ''));
            $stopType = (string)($stop['stop_type'] ?? '');
            if ($location === '') continue;
            if (!isset(FLEET_STOP_TYPES[$stopType])) throw new InvalidArgumentException('Choose a type for every stop.');
            $planned = ($stop['planned_time'] ?? '') !== '' ? self::parseDateTime($stop['planned_time']) : null;
            if (($stop['planned_time'] ?? '') !== '' && !$planned) throw new InvalidArgumentException('Enter valid stop times.');
            $stops[] = ['stop_type' => $stopType, 'location' => mb_substr($location, 0, 255), 'planned_time' => $planned];
            if (count($stops) >= 10) break;
        }
        $data['stops'] = $stops;
        $data['add_hearse_fee'] = !empty($in['add_hearse_fee']);
        return $data;
    }

    // ── Create / update ──────────────────────────────────────────────────

    private function nextTripCode() {
        $prefix = 'TRP-' . date('Y') . '-';
        // Runs inside the create transaction; the unique key backs this up under a race.
        $stmt = $this->pdo->prepare('SELECT trip_code FROM fleet_trips WHERE trip_code LIKE ? ORDER BY trip_code DESC LIMIT 1 FOR UPDATE');
        $stmt->execute([$prefix . '%']);
        $last = (string)$stmt->fetchColumn();
        $n = $last ? (int)substr($last, strlen($prefix)) + 1 : 1;
        return $prefix . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
    }

    /** The interment / pick-up time a trip is planned from, used to spot later date changes. */
    private function sourceDateTime(array $data) {
        if ($data['trip_type'] === 'pickup' && $data['pickup_contract_id']) {
            $stmt = $this->pdo->prepare('SELECT pickup_datetime FROM pickup_contracts WHERE id = ?');
            $stmt->execute([$data['pickup_contract_id']]);
            return $stmt->fetchColumn() ?: null;
        }
        if ($data['trip_type'] === 'burial' && $data['deceased_id']) {
            return $this->intermentDateTime($data['deceased_id']);
        }
        return null;
    }

    /**
     * Create a trip. Throws FleetConflictException when the vehicle or driver is double-booked.
     * $options: skip_conflicts (auto-created pick-up trips keep whatever fits and leave the rest unassigned).
     */
    public function create(array $input, array $options = []) {
        $data = $this->validateInput($input);
        if (empty($options['skip_conflicts'])) {
            $conflicts = $this->findConflicts($data['vehicle_id'], $data['driver_id'], $data['scheduled_start'], $data['scheduled_end'], null, $data['reservation_id'], $data['trip_type']);
            if ($conflicts) throw new FleetConflictException($conflicts);
        }
        $hearse = $this->hearseBilling($data);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) $this->pdo->beginTransaction();
        try {
            $code = $this->nextTripCode();
            $this->pdo->prepare("
                INSERT INTO fleet_trips
                    (trip_code, trip_type, reservation_id, deceased_id, pickup_contract_id, vehicle_id, driver_id, chapel_id,
                     origin, destination, cemetery_name, scheduled_start, scheduled_end, notes, source_datetime,
                     hearse_included, hearse_fee, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $code, $data['trip_type'], $data['reservation_id'], $data['deceased_id'], $data['pickup_contract_id'],
                $data['vehicle_id'], $data['driver_id'], $data['chapel_id'], $data['origin'], $data['destination'],
                $data['cemetery_name'], $data['scheduled_start'], $data['scheduled_end'], $data['notes'],
                $this->sourceDateTime($data), $hearse['included'], $hearse['fee'], $this->staffId ?: null,
            ]);
            $id = (int)$this->pdo->lastInsertId();
            $this->saveCrewAndStops($id, $data);
            if ($hearse['fee'] > 0) $this->postHearseFee($id, $code, $data, $hearse['fee']);
            if ($ownTx) $this->pdo->commit();
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        $trip = $this->getById($id, false);
        $this->log("Created " . FLEET_TRIP_TYPES[$data['trip_type']] . " trip {$code}" . $this->describe($trip));
        $this->notifyCrew($trip, 'Trip assigned: ' . $code, 'You are assigned to ' . strtolower(FLEET_TRIP_TYPES[$data['trip_type']]) . " trip {$code}" . $this->describe($trip) . '.', $data['crew']);
        return $id;
    }

    private function saveCrewAndStops($tripId, array $data) {
        $this->pdo->prepare('DELETE FROM fleet_trip_crew WHERE trip_id = ?')->execute([$tripId]);
        $crewStmt = $this->pdo->prepare('INSERT INTO fleet_trip_crew (trip_id, staff_id, crew_role) VALUES (?, ?, ?)');
        if ($data['driver_id']) $crewStmt->execute([$tripId, $data['driver_id'], 'driver']);
        foreach ($data['crew'] as $member) {
            $crewStmt->execute([$tripId, $member['staff_id'], $member['crew_role']]);
        }
        // Stops are replaced, but recorded actual times survive when the same stop (order + location) is kept.
        $old = $this->pdo->prepare('SELECT stop_order, location, actual_time FROM fleet_trip_stops WHERE trip_id = ?');
        $old->execute([$tripId]);
        $actuals = [];
        foreach ($old->fetchAll(PDO::FETCH_ASSOC) as $o) $actuals[$o['stop_order'] . '|' . $o['location']] = $o['actual_time'];
        $this->pdo->prepare('DELETE FROM fleet_trip_stops WHERE trip_id = ?')->execute([$tripId]);
        $stopStmt = $this->pdo->prepare('INSERT INTO fleet_trip_stops (trip_id, stop_order, stop_type, location, planned_time, actual_time) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($data['stops'] as $i => $stop) {
            $order = $i + 1;
            $stopStmt->execute([$tripId, $order, $stop['stop_type'], $stop['location'], $stop['planned_time'], $actuals[$order . '|' . $stop['location']] ?? null]);
        }
    }

    /**
     * Whether the user must go through the approval flow to change this trip: non-managers changing a
     * confirmed trip after the edit window (or one someone else created).
     */
    public function needsApproval(array $trip, $user) {
        if (fleetCan($user, 'edit_confirmed')) return false;
        $created = strtotime($trip['created_at']);
        $ownRecent = (int)$trip['created_by'] === $this->staffId && time() - $created <= self::EDIT_WINDOW_MINUTES * 60;
        return !$ownRecent;
    }

    /**
     * Update a scheduled trip. Returns ['pending_approval' => bool, 'request_id' => ?int].
     * $user null = already approved (called from ChangeApprovalRequest), so no approval check.
     */
    public function update($id, array $input, $user = null) {
        $trip = $this->getById($id, false);
        if (!$trip) throw new RuntimeException('Trip not found.');
        if ($trip['status'] !== 'scheduled') throw new RuntimeException('Only scheduled trips can be edited. This trip is ' . strtolower(FLEET_TRIP_STATUS[$trip['status']]) . '.');
        $data = $this->validateInput($input, $trip);
        $conflicts = $this->findConflicts($data['vehicle_id'], $data['driver_id'], $data['scheduled_start'], $data['scheduled_end'], $id, $data['reservation_id'], $data['trip_type']);
        if ($conflicts) throw new FleetConflictException($conflicts);

        if ($user !== null && $this->needsApproval($trip, $user)) {
            return ['pending_approval' => true, 'request_id' => $this->requestApproval($trip, 'update', $input)];
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM fleet_trips WHERE id = ? FOR UPDATE')->execute([(int)$id]);
            $this->pdo->prepare("
                UPDATE fleet_trips SET trip_type = ?, reservation_id = ?, deceased_id = ?, pickup_contract_id = ?, vehicle_id = ?,
                    driver_id = ?, chapel_id = ?, origin = ?, destination = ?, cemetery_name = ?, scheduled_start = ?,
                    scheduled_end = ?, notes = ?, source_datetime = ?, needs_reschedule = 0, reschedule_reason = NULL,
                    reminder_sent_at = IF(scheduled_start = ?, reminder_sent_at, NULL)
                WHERE id = ?
            ")->execute([
                $data['trip_type'], $data['reservation_id'], $data['deceased_id'], $data['pickup_contract_id'], $data['vehicle_id'],
                $data['driver_id'], $data['chapel_id'], $data['origin'], $data['destination'], $data['cemetery_name'],
                $data['scheduled_start'], $data['scheduled_end'], $data['notes'], $this->sourceDateTime($data),
                $data['scheduled_start'], (int)$id,
            ]);
            $this->saveCrewAndStops((int)$id, $data);
            if ($ownTx) $this->pdo->commit();
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        $new = $this->getById($id, false);
        $this->log("Updated trip {$trip['trip_code']}" . $this->describe($new));
        $this->notifyChange($trip, $new, $data['crew']);
        return ['pending_approval' => false, 'request_id' => null];
    }

    /**
     * Board drag/resize: move a scheduled trip to another time and/or vehicle/driver.
     * Only the given keys change. Returns the same shape as update().
     */
    public function move($id, array $changes, $user = null) {
        $trip = $this->getById($id, true);
        if (!$trip) throw new RuntimeException('Trip not found.');
        if ($trip['status'] !== 'scheduled') throw new RuntimeException('Only scheduled trips can be moved.');
        $input = [
            'trip_type' => $trip['trip_type'], 'reservation_id' => $trip['reservation_id'], 'deceased_id' => $trip['deceased_id'],
            'pickup_contract_id' => $trip['pickup_contract_id'], 'vehicle_id' => $trip['vehicle_id'], 'driver_id' => $trip['driver_id'],
            'chapel_id' => $trip['chapel_id'], 'origin' => $trip['origin'], 'destination' => $trip['destination'],
            'cemetery_name' => $trip['cemetery_name'], 'scheduled_start' => $trip['scheduled_start'], 'scheduled_end' => $trip['scheduled_end'],
            'notes' => $trip['notes'],
            'crew' => array_values(array_filter($trip['crew'], static function ($c) { return $c['crew_role'] !== 'driver'; })),
            'stops' => $trip['stops'],
        ];
        // Shift stop times with the trip so a moved burial keeps its route timing.
        if (isset($changes['scheduled_start'])) {
            $shift = strtotime(str_replace('T', ' ', $changes['scheduled_start'])) - strtotime($trip['scheduled_start']);
            foreach ($input['stops'] as &$stop) {
                if (!empty($stop['planned_time'])) $stop['planned_time'] = date('Y-m-d H:i:s', strtotime($stop['planned_time']) + $shift);
            }
            unset($stop);
        }
        foreach (['scheduled_start', 'scheduled_end', 'vehicle_id', 'driver_id'] as $key) {
            if (array_key_exists($key, $changes)) $input[$key] = $changes[$key];
        }
        return $this->update($id, $input, $user);
    }

    private function requestApproval(array $trip, $action, array $input) {
        require_once __DIR__ . '/ChangeApprovalRequest.php';
        $input['_summary'] = "Trip {$trip['trip_code']}: " . ($input['scheduled_start'] ?? $trip['scheduled_start']);
        $requestId = (new ChangeApprovalRequest())->create('fleet_trips', $action, (int)$trip['id'], $input, $this->staffId);
        $n = new Notification();
        foreach (['admin', 'head_manager'] as $role) {
            $n->notifyRole($role, 'approval', 'Fleet trip change needs approval', "A change to trip {$trip['trip_code']} is waiting for approval.");
        }
        $this->log("Requested approval to change trip {$trip['trip_code']}", false);
        return $requestId;
    }

    /** Called by ChangeApprovalRequest::apply() inside its transaction. */
    public function applyApprovedChange($id, $action, array $data) {
        unset($data['_summary']);
        if ($action === 'delete') {
            $this->changeStatus($id, 'cancelled', ['cancel_reason' => $data['cancel_reason'] ?? 'Cancelled after approval']);
            return;
        }
        $this->update($id, $data, null);
    }

    // ── Status flow ──────────────────────────────────────────────────────

    /**
     * Move a trip along scheduled → dispatched → en_route → arrived → completed (or cancelled).
     * $extra: odometer (start on dispatch / end on completion), cancel_reason.
     */
    public function changeStatus($id, $to, array $extra = [], $user = null) {
        if (!isset(FLEET_TRIP_STATUS[$to])) throw new InvalidArgumentException('Unknown status.');
        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM fleet_trips WHERE id = ? FOR UPDATE');
            $stmt->execute([(int)$id]);
            $trip = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$trip) throw new RuntimeException('Trip not found.');
            if ($user !== null && fleetRole($user) === 'driver' && (int)$trip['driver_id'] !== $this->staffId) {
                throw new RuntimeException('You can only update trips you are driving.');
            }
            if ($user !== null && $to === 'cancelled' && !fleetCan($user, 'manage_trips')) {
                throw new RuntimeException('Only office staff can cancel a trip.');
            }
            if (!self::canTransition($trip['status'], $to)) {
                throw new RuntimeException('A ' . strtolower(FLEET_TRIP_STATUS[$trip['status']]) . ' trip cannot be marked ' . strtolower(FLEET_TRIP_STATUS[$to]) . '.');
            }

            $vehicle = null;
            if ($trip['vehicle_id']) {
                $vs = $this->pdo->prepare('SELECT * FROM vehicles WHERE id = ? FOR UPDATE');
                $vs->execute([(int)$trip['vehicle_id']]);
                $vehicle = $vs->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            $now = date('Y-m-d H:i:s');
            $set = ['status' => $to];

            if ($to === 'dispatched') {
                if (!$vehicle) throw new RuntimeException('Assign a vehicle before dispatching.');
                if (!$trip['driver_id']) throw new RuntimeException('Assign a driver before dispatching.');
                if ($vehicle['status'] !== 'available') {
                    throw new RuntimeException("{$vehicle['vehicle_name']} is " . strtolower(FLEET_VEHICLE_STATUS[$vehicle['status']]) . ' and cannot be dispatched.');
                }
                if (Vehicle::isExpiredOn($vehicle, $now)) throw new RuntimeException("{$vehicle['vehicle_name']}'s registration or insurance has expired.");
                if ($trip['trip_type'] === 'burial' && $vehicle['type'] !== 'hearse') throw new RuntimeException('Burial trips must use a hearse.');
                $insp = $this->pdo->prepare("SELECT * FROM vehicle_inspections WHERE trip_id = ? AND inspection_type = 'pre_trip' ORDER BY inspected_at DESC LIMIT 1");
                $insp->execute([(int)$id]);
                $check = $insp->fetch(PDO::FETCH_ASSOC);
                if (!$check) throw new RuntimeException('Complete the pre-trip inspection before dispatching.');
                if (!$check['lights_ok'] || !$check['tires_ok']) throw new RuntimeException('The pre-trip inspection failed (lights or tires). Fix the vehicle or reassign the trip.');
                if (in_array($trip['trip_type'], ['pickup', 'transfer'], true) && !$check['stretcher_present']) {
                    throw new RuntimeException('A stretcher/cot must be on board for a pick-up or transfer.');
                }
                $odo = ($extra['odometer'] ?? '') !== '' ? (int)$extra['odometer'] : (int)$vehicle['current_odometer'];
                if ($odo < (int)$vehicle['current_odometer']) {
                    throw new RuntimeException('The starting odometer cannot be lower than the vehicle\'s recorded ' . number_format($vehicle['current_odometer']) . ' km.');
                }
                $set += ['odometer_start' => $odo, 'actual_departure' => $now];
                $this->pdo->prepare("UPDATE vehicles SET status = 'in_use', current_odometer = ? WHERE id = ?")->execute([$odo, (int)$vehicle['id']]);
            } elseif ($to === 'arrived') {
                $set['actual_arrival'] = $now;
            } elseif ($to === 'completed') {
                $end = $extra['odometer'] ?? null;
                $error = self::odometerError($trip['odometer_start'], $end);
                if ($error) throw new RuntimeException($error);
                $set += ['odometer_end' => (int)$end, 'actual_return' => $now];
                if ($vehicle) {
                    $this->pdo->prepare("UPDATE vehicles SET status = IF(status = 'in_use', 'available', status), current_odometer = GREATEST(current_odometer, ?) WHERE id = ?")
                        ->execute([(int)$end, (int)$vehicle['id']]);
                }
            } elseif ($to === 'cancelled') {
                $reason = trim((string)($extra['cancel_reason'] ?? ''));
                if ($reason === '') throw new RuntimeException('Give a reason for cancelling the trip.');
                $set['cancel_reason'] = mb_substr($reason, 0, 2000);
                if ($vehicle && in_array($trip['status'], self::ACTIVE_STATUSES, true)) {
                    $this->pdo->prepare("UPDATE vehicles SET status = IF(status = 'in_use', 'available', status) WHERE id = ?")->execute([(int)$vehicle['id']]);
                }
                if ((float)$trip['hearse_fee'] > 0) $this->voidHearseFee($trip);
            }

            $cols = implode(', ', array_map(static function ($c) { return "`{$c}` = ?"; }, array_keys($set)));
            $this->pdo->prepare("UPDATE fleet_trips SET {$cols} WHERE id = ?")->execute(array_merge(array_values($set), [(int)$id]));
            if ($ownTx) $this->pdo->commit();
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        $fresh = $this->getById($id, false);
        $label = FLEET_TRIP_STATUS[$to];
        $this->log("Trip {$trip['trip_code']} marked {$label}" . ($to === 'completed' ? ' (' . number_format((int)$fresh['odometer_end'] - (int)$fresh['odometer_start']) . ' km)' : '') . ($to === 'cancelled' ? ' — ' . $set['cancel_reason'] : ''));
        if ($to === 'cancelled') {
            $this->notifyCrew($fresh, 'Trip cancelled: ' . $trip['trip_code'], "Trip {$trip['trip_code']} on " . fleetDateTime($trip['scheduled_start']) . ' was cancelled. Reason: ' . $set['cancel_reason']);
        }
        return $fresh;
    }

    public function recordInspection($tripId, array $in, $user = null) {
        $trip = $this->getById($tripId, false);
        if (!$trip) throw new RuntimeException('Trip not found.');
        if (!$trip['vehicle_id']) throw new RuntimeException('Assign a vehicle before the inspection.');
        if ($user !== null && fleetRole($user) === 'driver' && (int)$trip['driver_id'] !== $this->staffId) {
            throw new RuntimeException('You can only inspect vehicles for trips you are driving.');
        }
        $type = ($in['inspection_type'] ?? 'pre_trip') === 'post_trip' ? 'post_trip' : 'pre_trip';
        $fuel = (string)($in['fuel_level'] ?? '');
        if (!isset(FLEET_FUEL_LEVELS[$fuel])) throw new InvalidArgumentException('Choose the fuel level.');
        $bags = filter_var($in['body_bag_supply'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 255]]);
        if ($bags === false) throw new InvalidArgumentException('Enter the number of body bags on board.');
        $this->pdo->prepare("
            INSERT INTO vehicle_inspections
                (trip_id, vehicle_id, inspection_type, fuel_level, is_clean, stretcher_present, body_bag_supply,
                 lights_ok, tires_ok, damage_notes, inspected_by, inspected_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            (int)$tripId, (int)$trip['vehicle_id'], $type, $fuel, !empty($in['is_clean']) ? 1 : 0,
            !empty($in['stretcher_present']) ? 1 : 0, $bags, !empty($in['lights_ok']) ? 1 : 0, !empty($in['tires_ok']) ? 1 : 0,
            mb_substr(trim((string)($in['damage_notes'] ?? '')), 0, 2000) ?: null, $this->staffId ?: null, date('Y-m-d H:i:s'),
        ]);
        $ok = !empty($in['lights_ok']) && !empty($in['tires_ok']);
        $this->log(($type === 'pre_trip' ? 'Pre-trip' : 'Post-trip') . " inspection for {$trip['trip_code']} ({$trip['vehicle_name']})" . ($ok ? ' — passed' : ' — issues found'), !$ok);
        return (int)$this->pdo->lastInsertId();
    }

    public function recordStopTime($tripId, $stopId) {
        $this->pdo->prepare('UPDATE fleet_trip_stops SET actual_time = ? WHERE id = ? AND trip_id = ?')
            ->execute([date('Y-m-d H:i:s'), (int)$stopId, (int)$tripId]);
    }

    public function delete($id) {
        $trip = $this->getById($id, false);
        if (!$trip) throw new RuntimeException('Trip not found.');
        if (!in_array($trip['status'], ['scheduled', 'cancelled'], true)) {
            throw new RuntimeException('Only scheduled or cancelled trips can be deleted. Cancel an active trip instead.');
        }
        $this->pdo->beginTransaction();
        try {
            if ((float)$trip['hearse_fee'] > 0 && $trip['status'] !== 'cancelled') $this->voidHearseFee($trip);
            $this->pdo->prepare('DELETE FROM fleet_trips WHERE id = ?')->execute([(int)$id]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        $this->log("Deleted trip {$trip['trip_code']}");
        if ($trip['status'] === 'scheduled') {
            $this->notifyCrew($trip, 'Trip cancelled: ' . $trip['trip_code'], "Trip {$trip['trip_code']} on " . fleetDateTime($trip['scheduled_start']) . ' was removed from the schedule.');
        }
    }

    // ── Pick-up & burial links ───────────────────────────────────────────

    /**
     * Auto-create the pick-up trip for a newly saved pick-up contract (called after the reservation commits).
     * Prefers a free pick-up van and the reservation's driver/helper; whatever is busy is left unassigned and
     * shows up in the conflict list. Returns the trip id, or null when one already exists or it's turned off.
     */
    public function createFromPickupContract($contractId) {
        if (!$this->settings['auto_pickup_trip']) return null;
        $exists = $this->pdo->prepare("SELECT id FROM fleet_trips WHERE pickup_contract_id = ? AND status <> 'cancelled' LIMIT 1");
        $exists->execute([(int)$contractId]);
        if ($exists->fetchColumn()) return null;

        $prefill = $this->pickupPrefill($contractId);
        if (!$prefill) return null;
        $avail = $this->availability($prefill['scheduled_start'], $prefill['scheduled_end'], 'pickup', null, $prefill['reservation_id']);
        foreach ($avail['vehicles'] as $v) {
            if ($v['available'] && in_array($v['type'], ['pickup_van', 'service_vehicle'], true)) { $prefill['vehicle_id'] = $v['id']; break; }
        }
        $freeDrivers = array_column(array_filter($avail['drivers'], static function ($d) { return $d['available']; }), 'id');
        if (!empty($prefill['driver_id']) && !in_array((int)$prefill['driver_id'], $freeDrivers, true)) $prefill['driver_id'] = null;
        if (empty($prefill['driver_id'])) $prefill['driver_id'] = $freeDrivers[0] ?? null;
        $prefill['notes'] = 'Auto-created from pick-up contract PC-' . str_pad((string)$contractId, 6, '0', STR_PAD_LEFT) . '.';
        return $this->create($prefill, ['skip_conflicts' => true]);
    }

    /** Form defaults for a pick-up trip from its contract. */
    public function pickupPrefill($contractId) {
        $stmt = $this->pdo->prepare("
            SELECT pc.id, pc.reservation_id, pc.pickup_datetime, pc.pickup_location,
                   r.pickup_location AS r_pickup_location, r.pickup_address, r.driver_id, r.helper_id
            FROM pickup_contracts pc JOIN reservations r ON r.id = pc.reservation_id
            WHERE pc.id = ?
        ");
        $stmt->execute([(int)$contractId]);
        $c = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$c) return null;
        $origin = trim((string)$c['pickup_location']) ?: trim($c['r_pickup_location'] . ' — ' . $c['pickup_address'], ' —');
        $start = $c['pickup_datetime'];
        $crew = [];
        if ((int)$c['helper_id']) $crew[] = ['staff_id' => (int)$c['helper_id'], 'crew_role' => 'helper'];
        $reg = $this->pdo->prepare('SELECT id FROM deceased_registry WHERE reservation_id = ? ORDER BY id DESC LIMIT 1');
        $reg->execute([(int)$c['reservation_id']]);
        return [
            'trip_type' => 'pickup',
            'reservation_id' => (int)$c['reservation_id'],
            'deceased_id' => ((int)$reg->fetchColumn()) ?: null,
            'pickup_contract_id' => (int)$c['id'],
            'origin' => $origin ?: 'Pick-up location',
            'destination' => self::CHAPEL_NAME,
            'scheduled_start' => $start,
            'scheduled_end' => date('Y-m-d H:i:s', strtotime($start) + self::durationFor('pickup', $this->settings) * 60),
            'driver_id' => (int)$c['driver_id'] ?: null,
            'crew' => $crew,
            'stops' => [
                ['stop_type' => stripos((string)$c['r_pickup_location'], 'hospital') !== false ? 'hospital' : 'residence', 'location' => $origin, 'planned_time' => $start],
                ['stop_type' => 'chapel', 'location' => self::CHAPEL_NAME, 'planned_time' => null],
            ],
        ];
    }

    /** Interment date/time recorded on a deceased record (chapel-only burial_datetime, or interment date + time). */
    public function intermentDateTime($deceasedId) {
        $cols = $this->registryColumns();
        $parts = [];
        if (in_array('burial_datetime', $cols, true)) $parts[] = 'burial_datetime';
        if (in_array('interment_date', $cols, true)) {
            $parts[] = in_array('interment_time', $cols, true)
                ? "IF(interment_date IS NULL, NULL, TIMESTAMP(interment_date, COALESCE(interment_time, '09:00:00')))"
                : "IF(interment_date IS NULL, NULL, TIMESTAMP(interment_date, '09:00:00'))";
        }
        if (!$parts) return null;
        $stmt = $this->pdo->prepare('SELECT COALESCE(' . implode(', ', $parts) . ') FROM deceased_registry WHERE id = ?');
        $stmt->execute([(int)$deceasedId]);
        return $stmt->fetchColumn() ?: null;
    }

    /** Form defaults for a burial trip from a deceased record: hearse, chapel → church → cemetery. */
    public function burialPrefill($deceasedId) {
        $cols = $this->registryColumns();
        $pick = static function ($col) use ($cols) { return in_array($col, $cols, true) ? "d.{$col}" : 'NULL'; };
        $stmt = $this->pdo->prepare("
            SELECT d.id, d.reservation_id, {$pick('service_package_id')} AS service_package_id, {$pick('chapel_id')} AS chapel_id,
                   {$pick('interment_location')} AS interment_location, {$pick('burial_place')} AS burial_place,
                   ch.name AS chapel_name
            FROM deceased_registry d
            LEFT JOIN chapels ch ON ch.id = " . (in_array('chapel_id', $cols, true) ? 'd.chapel_id' : 'NULL') . "
            WHERE d.id = ?
        ");
        $stmt->execute([(int)$deceasedId]);
        $d = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$d) return null;
        $start = $this->intermentDateTime($deceasedId) ?: date('Y-m-d 09:00:00', strtotime('+1 day'));
        $chapel = $d['chapel_name'] ? self::CHAPEL_NAME . ' — ' . $d['chapel_name'] : self::CHAPEL_NAME;
        $cemetery = trim((string)($d['interment_location'] ?: $d['burial_place'])) ?: null;
        $included = $this->packageIncludesHearse((int)$d['service_package_id']);
        $durationEnd = date('Y-m-d H:i:s', strtotime($start) + self::durationFor('burial', $this->settings) * 60);
        return [
            'trip_type' => 'burial',
            'reservation_id' => (int)$d['reservation_id'] ?: null,
            'deceased_id' => (int)$d['id'],
            'chapel_id' => (int)$d['chapel_id'] ?: null,
            'origin' => $chapel,
            'destination' => $cemetery ?: 'Cemetery',
            'cemetery_name' => $cemetery,
            'scheduled_start' => $start,
            'scheduled_end' => $durationEnd,
            'hearse_included' => $included,
            'hearse_fee' => $included ? 0 : $this->settings['hearse_fee'],
            'stops' => [
                ['stop_type' => 'chapel', 'location' => $chapel, 'planned_time' => $start],
                ['stop_type' => 'church', 'location' => '', 'planned_time' => null],
                ['stop_type' => 'cemetery', 'location' => $cemetery ?: '', 'planned_time' => null],
            ],
        ];
    }

    /** Whether a service package already covers the hearse (linked HEARSE H-01 service, or "hearse" in a linked service name). */
    public function packageIncludesHearse($packageId) {
        if ($packageId < 1) return false;
        try {
            $stmt = $this->pdo->prepare("
                SELECT 1 FROM package_services ps JOIN services s ON s.id = ps.service_id
                WHERE ps.package_id = ? AND (s.code = 'H-01' OR s.name LIKE '%hearse%') LIMIT 1
            ");
            $stmt->execute([(int)$packageId]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** For burial trips: included (1) when the package covers the hearse, else the fee to bill when requested. */
    private function hearseBilling(array $data) {
        if ($data['trip_type'] !== 'burial') return ['included' => null, 'fee' => 0];
        $packageId = 0;
        if ($data['deceased_id'] && in_array('service_package_id', $this->registryColumns(), true)) {
            $stmt = $this->pdo->prepare('SELECT service_package_id FROM deceased_registry WHERE id = ?');
            $stmt->execute([$data['deceased_id']]);
            $packageId = (int)$stmt->fetchColumn();
        }
        if ($this->packageIncludesHearse($packageId)) return ['included' => 1, 'fee' => 0];
        $fee = $data['add_hearse_fee'] && ($data['reservation_id'] || $data['deceased_id']) ? $this->settings['hearse_fee'] : 0;
        return ['included' => 0, 'fee' => $fee];
    }

    /** Post the hearse fee to the case's billing account (inside the caller's transaction). */
    private function postHearseFee($tripId, $code, array $data, $fee) {
        require_once __DIR__ . '/BillingService.php';
        $billing = new BillingService($this->pdo, $this->staffId);
        $accountId = $billing->getOrCreateAccount($data['reservation_id'], $data['deceased_id']);
        $billing->upsertItem($accountId, 'manual', (int)$tripId, 'adjustment', "Hearse service ({$code})", 1, $fee, false, null,
            ['line_key' => 'fleet_hearse_' . (int)$tripId]);
        $billing->recalculate($accountId);
    }

    private function voidHearseFee(array $trip) {
        require_once __DIR__ . '/BillingService.php';
        $billing = new BillingService($this->pdo, $this->staffId);
        $billing->voidItemsBySource('manual', (int)$trip['id'], ['adjustment'], "Trip {$trip['trip_code']} cancelled");
        $accountId = $billing->findAccountIdByReservation((int)$trip['reservation_id']);
        if ($accountId) $billing->recalculate($accountId);
    }

    /**
     * Flag scheduled trips whose pick-up time or interment date changed after they were planned.
     * The trip is never moved silently; staff reschedule it from the board.
     */
    public function flagChangedSources() {
        try {
            $this->pdo->exec("
                UPDATE fleet_trips t JOIN pickup_contracts pc ON pc.id = t.pickup_contract_id
                SET t.needs_reschedule = 1,
                    t.reschedule_reason = CONCAT('Pick-up time changed to ', DATE_FORMAT(pc.pickup_datetime, '%b %e, %Y %l:%i %p'))
                WHERE t.trip_type = 'pickup' AND t.status = 'scheduled' AND t.needs_reschedule = 0
                  AND t.source_datetime IS NOT NULL AND pc.pickup_datetime <> t.source_datetime
            ");
            $stmt = $this->pdo->query("SELECT id, deceased_id, source_datetime FROM fleet_trips
                                       WHERE trip_type = 'burial' AND status = 'scheduled' AND needs_reschedule = 0 AND deceased_id IS NOT NULL");
            $flag = $this->pdo->prepare('UPDATE fleet_trips SET needs_reschedule = 1, reschedule_reason = ? WHERE id = ?');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $current = $this->intermentDateTime((int)$t['deceased_id']);
                if ($current && $current !== $t['source_datetime']) {
                    $flag->execute(['Interment changed to ' . date('M j, Y g:i A', strtotime($current)), (int)$t['id']]);
                }
            }
        } catch (Throwable $e) {
            error_log('FleetTrip::flagChangedSources: ' . $e->getMessage());
        }
    }

    // ── Board, conflicts, driver schedule ───────────────────────────────

    /**
     * Blocks for the Fleet Scheduling board. $view = vehicle | driver.
     * Returns rows (vehicles or drivers), trip blocks, maintenance blocks and settings.
     */
    public function boardData($start, $end, $view = 'vehicle', array $filters = []) {
        $this->flagChangedSources();
        $trips = $this->getAll(array_merge($filters, ['start' => $start, 'end' => $end, 'exclude_cancelled' => empty($filters['status'])]));

        if ($view === 'driver') {
            $rows = $this->pdo->query("SELECT id, full_name AS label, 'driver' AS kind FROM staff
                                       WHERE LOWER(role) = 'driver' AND LOWER(COALESCE(status,'active')) = 'active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($filters['driver_id'])) {
                $rows = array_values(array_filter($rows, static function ($r) use ($filters) { return (int)$r['id'] === (int)$filters['driver_id']; }));
            }
        } else {
            $rows = array_map(static function ($v) {
                return ['id' => (int)$v['id'], 'label' => $v['vehicle_name'], 'sub' => $v['plate_number'], 'kind' => 'vehicle',
                        'type' => $v['type'], 'status' => $v['status'], 'alerts' => $v['alerts']];
            }, (new Vehicle($this->pdo))->getAll(['type' => $filters['vehicle_type'] ?? null]));
        }

        $blocks = [];
        foreach ($trips as $t) {
            $blocks[] = [
                'id' => (int)$t['id'], 'kind' => 'trip', 'trip_code' => $t['trip_code'], 'trip_type' => $t['trip_type'],
                'status' => $t['status'], 'row_id' => $view === 'driver' ? (int)$t['driver_id'] : (int)$t['vehicle_id'],
                'vehicle_id' => (int)$t['vehicle_id'], 'driver_id' => (int)$t['driver_id'],
                'start' => $t['scheduled_start'], 'end' => $t['scheduled_end'],
                'deceased_name' => $t['deceased_name'], 'origin' => $t['origin'], 'destination' => $t['destination'],
                'vehicle' => $t['vehicle_name'] ? $t['vehicle_name'] . ' (' . $t['plate_number'] . ')' : null,
                'driver' => $t['driver_name'], 'chapel_id' => (int)$t['chapel_id'],
                'needs_reschedule' => (int)$t['needs_reschedule'] === 1, 'reschedule_reason' => $t['reschedule_reason'],
                'editable' => $t['status'] === 'scheduled',
            ];
        }
        if ($view !== 'driver') {
            $stmt = $this->pdo->prepare("
                SELECT m.id, m.vehicle_id, m.maintenance_type, m.service_date, m.status, m.shop_name
                FROM vehicle_maintenance m
                WHERE m.status IN ('scheduled','in_progress') AND m.service_date BETWEEN ? AND ?
            ");
            $stmt->execute([substr($start, 0, 10), substr($end, 0, 10)]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $blocks[] = [
                    'id' => (int)$m['id'], 'kind' => 'maintenance', 'trip_type' => 'maintenance', 'row_id' => (int)$m['vehicle_id'],
                    'start' => $m['service_date'] . ' ' . $this->settings['day_start'] . ':00',
                    'end' => $m['service_date'] . ' ' . $this->settings['day_end'] . ':00',
                    'label' => FLEET_MAINT_TYPES[$m['maintenance_type']] ?? 'Maintenance', 'shop' => $m['shop_name'], 'editable' => false,
                ];
            }
            // A vehicle whose status is maintenance / out of service is blocked for the whole range.
            foreach ($rows as $r) {
                if (in_array($r['status'], ['maintenance', 'out_of_service'], true)) {
                    $blocks[] = ['id' => 0, 'kind' => 'maintenance', 'trip_type' => 'maintenance', 'row_id' => $r['id'],
                                 'start' => $start, 'end' => $end, 'label' => FLEET_VEHICLE_STATUS[$r['status']], 'editable' => false, 'whole_row' => true];
                }
            }
        }
        return ['rows' => $rows, 'blocks' => $blocks, 'settings' => $this->settings];
    }

    /**
     * Warning list for one day: vehicle / driver double-booked, no driver or vehicle, registration expired
     * on the trip date, driver busy in Scheduling, vehicle in maintenance, linked date changed.
     */
    public function conflictsForDate($date) {
        $this->flagChangedSources();
        $trips = $this->getAll(['date' => $date, 'exclude_cancelled' => true]);
        $out = [];
        foreach ($trips as $t) {
            if (in_array($t['status'], ['completed'], true)) continue;
            $base = ['trip_id' => (int)$t['id'], 'trip_code' => $t['trip_code'], 'start' => $t['scheduled_start']];
            if (!$t['vehicle_id']) $out[] = $base + ['code' => 'no_vehicle', 'level' => 'danger', 'message' => 'No vehicle assigned.'];
            if (!$t['driver_id']) $out[] = $base + ['code' => 'no_driver', 'level' => 'danger', 'message' => 'No driver assigned.'];
            if ((int)$t['needs_reschedule'] === 1) $out[] = $base + ['code' => 'needs_reschedule', 'level' => 'warning', 'message' => 'Needs rescheduling — ' . $t['reschedule_reason'] . '.'];
            if ($t['status'] !== 'scheduled') continue; // dispatched trips already passed these checks
            foreach ($this->findConflicts($t['vehicle_id'], $t['driver_id'], $t['scheduled_start'], $t['scheduled_end'], $t['id'], $t['reservation_id'], $t['trip_type']) as $c) {
                $out[] = $base + ['code' => $c['code'], 'level' => in_array($c['code'], ['driver_scheduled', 'vehicle_type'], true) ? 'warning' : 'danger', 'message' => $c['message']];
            }
        }
        return $out;
    }

    /** "My Schedule" for a driver or crew member: today plus the next $days days. */
    public function myTrips($staffId, $days = 7) {
        $trips = $this->getAll([
            'driver_id' => (int)$staffId,
            'start' => date('Y-m-d 00:00:00'),
            'end' => date('Y-m-d 23:59:59', strtotime('+' . (int)$days . ' days')),
        ]);
        foreach ($trips as &$t) {
            $stops = $this->pdo->prepare('SELECT stop_type, location, planned_time FROM fleet_trip_stops WHERE trip_id = ? ORDER BY stop_order');
            $stops->execute([(int)$t['id']]);
            $t['stops'] = $stops->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($t);
        return $trips;
    }

    /**
     * Reminder one hour before departure. Called from the notification poll (every page) and fleet APIs,
     * so no cron is needed; reminder_sent_at makes it fire once even with several open tabs.
     */
    public function sendDueReminders() {
        try {
            $stmt = $this->pdo->prepare("
                SELECT t.id, t.trip_code, t.driver_id, t.scheduled_start, t.origin, t.destination, v.vehicle_name, v.plate_number
                FROM fleet_trips t LEFT JOIN vehicles v ON v.id = t.vehicle_id
                WHERE t.status = 'scheduled' AND t.driver_id IS NOT NULL AND t.reminder_sent_at IS NULL
                  AND t.scheduled_start BETWEEN ? AND ?
            ");
            $stmt->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+60 minutes'))]);
            $claim = $this->pdo->prepare('UPDATE fleet_trips SET reminder_sent_at = ? WHERE id = ? AND reminder_sent_at IS NULL');
            $n = new Notification();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $claim->execute([date('Y-m-d H:i:s'), (int)$t['id']]);
                if ($claim->rowCount() !== 1) continue;
                $n->sendTo((int)$t['driver_id'], 'fleet', 'Departure in 1 hour: ' . $t['trip_code'],
                    'Leave at ' . fleetTime($t['scheduled_start']) . " with {$t['vehicle_name']} ({$t['plate_number']}): {$t['origin']} → {$t['destination']}.");
            }
        } catch (Throwable $e) {
            error_log('FleetTrip::sendDueReminders: ' . $e->getMessage());
        }
    }

    /** Linked trips per reservation / deceased id, for the registry and scheduling pages. */
    public function linkedTripsMap() {
        $rows = $this->pdo->query("
            SELECT t.id, t.trip_code, t.trip_type, t.status, t.scheduled_start, t.reservation_id, t.deceased_id,
                   t.vehicle_id, t.needs_reschedule, v.vehicle_name, v.plate_number
            FROM fleet_trips t LEFT JOIN vehicles v ON v.id = t.vehicle_id
            WHERE t.status <> 'cancelled' AND t.trip_type IN ('pickup','burial')
            ORDER BY t.scheduled_start
        ")->fetchAll(PDO::FETCH_ASSOC);
        $map = ['reservation' => [], 'deceased' => []];
        foreach ($rows as $r) {
            if ($r['reservation_id']) $map['reservation'][(int)$r['reservation_id']][$r['trip_type']] = $r;
            if ($r['deceased_id']) $map['deceased'][(int)$r['deceased_id']][$r['trip_type']] = $r;
        }
        return $map;
    }

    // ── Logging & notifications ─────────────────────────────────────────

    private function describe($trip) {
        if (!$trip) return '';
        $parts = [];
        if (!empty($trip['deceased_name'])) $parts[] = $trip['deceased_name'];
        $parts[] = fleetDateTime($trip['scheduled_start']);
        if (!empty($trip['vehicle_name'])) $parts[] = $trip['vehicle_name'];
        if (!empty($trip['driver_name'])) $parts[] = 'driver ' . $trip['driver_name'];
        return ' — ' . implode(', ', $parts);
    }

    private function log($description, $notify = true) {
        Activity::log('fleet', $description, $this->staffId ?: null, $notify);
    }

    private function notifyCrew($trip, $title, $message, array $crew = null) {
        if (!$trip) return;
        $ids = [];
        if (!empty($trip['driver_id'])) $ids[] = (int)$trip['driver_id'];
        if ($crew === null) {
            $stmt = $this->pdo->prepare('SELECT staff_id FROM fleet_trip_crew WHERE trip_id = ?');
            $stmt->execute([(int)$trip['id']]);
            $ids = array_merge($ids, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        } else {
            $ids = array_merge($ids, array_map(static function ($c) { return (int)$c['staff_id']; }, $crew));
        }
        $n = new Notification();
        foreach (array_unique($ids) as $sid) {
            if ($sid !== $this->staffId) $n->sendTo($sid, 'fleet', $title, $message, $trip['reservation_id'] ?? null);
        }
    }

    /** Tell the old driver they were taken off, and the new crew what moved. */
    private function notifyChange(array $old, array $new, array $crew) {
        $n = new Notification();
        if ($old['driver_id'] && (int)$old['driver_id'] !== (int)$new['driver_id'] && (int)$old['driver_id'] !== $this->staffId) {
            $n->sendTo((int)$old['driver_id'], 'fleet', 'Trip reassigned: ' . $old['trip_code'], "You are no longer driving {$old['trip_code']} on " . fleetDateTime($old['scheduled_start']) . '.');
        }
        $moved = $old['scheduled_start'] !== $new['scheduled_start'] || (int)$old['vehicle_id'] !== (int)$new['vehicle_id'];
        $title = ((int)$old['driver_id'] !== (int)$new['driver_id'] ? 'Trip assigned: ' : ($moved ? 'Trip moved: ' : 'Trip updated: ')) . $new['trip_code'];
        $this->notifyCrew($new, $title, "{$new['trip_code']}" . $this->describe($new) . '.', $crew);
    }
}
