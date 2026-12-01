<?php
/**
 * Vehicle.php
 * Fleet vehicles: CRUD, status changes, expiry / maintenance-due alerts and the vehicle profile.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fleet_schema.php';
require_once __DIR__ . '/Activity.php';

class Vehicle {
    private $pdo;

    public function __construct(PDO $pdo = null) {
        $this->pdo = $pdo ?: Database::getInstance()->getConnection();
        if (!$this->pdo->inTransaction()) ensureFleetSchema($this->pdo);
    }

    public function getAll(array $filters = []) {
        $where = [];
        $params = [];
        if (!empty($filters['type']) && isset(FLEET_VEHICLE_TYPES[$filters['type']])) {
            $where[] = 'v.type = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['status']) && isset(FLEET_VEHICLE_STATUS[$filters['status']])) {
            $where[] = 'v.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(v.plate_number LIKE ? OR v.vehicle_name LIKE ? OR v.brand LIKE ? OR v.model LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $stmt = $this->pdo->prepare("
            SELECT v.* FROM vehicles v
            " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
            ORDER BY FIELD(v.type, 'hearse', 'pickup_van', 'service_vehicle', 'family_car'), v.vehicle_name
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $due = $this->maintenanceDueMap();
        foreach ($rows as &$row) {
            $row['alerts'] = self::expiryAlerts($row);
            if (isset($due[(int)$row['id']])) {
                $row['alerts'] = array_merge($row['alerts'], $due[(int)$row['id']]);
            }
        }
        unset($row);
        return $rows;
    }

    public function getById($id) {
        $stmt = $this->pdo->prepare('SELECT * FROM vehicles WHERE id = ?');
        $stmt->execute([(int)$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Validate posted fields; returns [clean data, error message|null]. */
    public function validate(array $input, $id = null) {
        $s = static function ($key, $max) use ($input) {
            $value = trim((string)($input[$key] ?? ''));
            return $value === '' ? null : mb_substr($value, 0, $max);
        };
        $date = static function ($key) use ($input) {
            $value = trim((string)($input[$key] ?? ''));
            if ($value === '') return null;
            $d = DateTime::createFromFormat('!Y-m-d', $value);
            return ($d && $d->format('Y-m-d') === $value) ? $value : false;
        };
        $data = [
            'plate_number'        => strtoupper((string)$s('plate_number', 20)),
            'vehicle_name'        => $s('vehicle_name', 100),
            'type'                => (string)($input['type'] ?? ''),
            'brand'               => $s('brand', 60),
            'model'               => $s('model', 60),
            'year'                => ($input['year'] ?? '') === '' ? null : filter_var($input['year'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1950, 'max_range' => (int)date('Y') + 1]]),
            'color'               => $s('color', 40),
            'seating_capacity'    => ($input['seating_capacity'] ?? '') === '' ? null : filter_var($input['seating_capacity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 60]]),
            'current_odometer'    => filter_var($input['current_odometer'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999999]]),
            'fuel_type'           => $s('fuel_type', 20),
            'or_cr_number'        => $s('or_cr_number', 60),
            'registration_expiry' => $date('registration_expiry'),
            'insurance_expiry'    => $date('insurance_expiry'),
            'notes'               => $s('notes', 2000),
        ];
        if ($data['plate_number'] === '' || !preg_match('/^[A-Z0-9 \-]{2,20}$/', $data['plate_number'])) return [null, 'Enter a valid plate number (letters, numbers, spaces or dashes).'];
        if ($data['vehicle_name'] === null) return [null, 'Vehicle name is required.'];
        if (!isset(FLEET_VEHICLE_TYPES[$data['type']])) return [null, 'Choose a vehicle type.'];
        if ($data['year'] === false) return [null, 'Enter a valid model year.'];
        if ($data['seating_capacity'] === false) return [null, 'Seating capacity must be 1–60.'];
        if ($data['current_odometer'] === false) return [null, 'Enter a valid odometer reading.'];
        if ($data['registration_expiry'] === false || $data['insurance_expiry'] === false) return [null, 'Enter valid expiry dates.'];

        $dupe = $this->pdo->prepare('SELECT id FROM vehicles WHERE plate_number = ? AND id <> ?');
        $dupe->execute([$data['plate_number'], (int)$id]);
        if ($dupe->fetchColumn()) return [null, 'Another vehicle already uses plate ' . $data['plate_number'] . '.'];

        if ($id) {
            $existing = $this->getById($id);
            if ($existing && $data['current_odometer'] < (int)$existing['current_odometer']) {
                return [null, 'The odometer cannot go lower than the recorded ' . number_format($existing['current_odometer']) . ' km.'];
            }
        }
        return [$data, null];
    }

    public function create(array $data, $photoPath = null) {
        $data['photo_path'] = $photoPath;
        $columns = array_keys($data);
        $this->pdo->prepare('INSERT INTO vehicles (' . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')')
            ->execute(array_values($data));
        $id = (int)$this->pdo->lastInsertId();
        Activity::log('fleet', "Added vehicle {$data['vehicle_name']} ({$data['plate_number']})");
        return $id;
    }

    public function update($id, array $data, $photoPath = null) {
        if ($photoPath !== null) $data['photo_path'] = $photoPath;
        $sets = implode(', ', array_map(static function ($c) { return "`{$c}` = ?"; }, array_keys($data)));
        $this->pdo->prepare("UPDATE vehicles SET {$sets} WHERE id = ?")->execute(array_merge(array_values($data), [(int)$id]));
        Activity::log('fleet', "Updated vehicle {$data['vehicle_name']} ({$data['plate_number']})");
        return true;
    }

    /** Deleting is blocked while the vehicle has open trips; finished trips keep their history (vehicle_id → NULL). */
    public function delete($id) {
        $vehicle = $this->getById($id);
        if (!$vehicle) throw new RuntimeException('Vehicle not found.');
        $open = $this->pdo->prepare("SELECT COUNT(*) FROM fleet_trips WHERE vehicle_id = ? AND status IN ('scheduled','dispatched','en_route','arrived')");
        $open->execute([(int)$id]);
        if ((int)$open->fetchColumn() > 0) {
            throw new RuntimeException('This vehicle still has scheduled or active trips. Reassign or cancel them first.');
        }
        $this->pdo->prepare('DELETE FROM vehicles WHERE id = ?')->execute([(int)$id]);
        Activity::log('fleet', "Deleted vehicle {$vehicle['vehicle_name']} ({$vehicle['plate_number']})");
        return true;
    }

    /** Manual status change (maintenance / out of service / available). in_use is set only by dispatching a trip. */
    public function setStatus($id, $status) {
        if (!in_array($status, ['available', 'maintenance', 'out_of_service'], true)) {
            throw new InvalidArgumentException('Choose Available, Maintenance or Out of service.');
        }
        $vehicle = $this->getById($id);
        if (!$vehicle) throw new RuntimeException('Vehicle not found.');
        if ($vehicle['status'] === 'in_use') {
            throw new RuntimeException('This vehicle is on an active trip. Complete or cancel the trip first.');
        }
        $this->pdo->prepare('UPDATE vehicles SET status = ? WHERE id = ?')->execute([$status, (int)$id]);
        Activity::log('fleet', "Set vehicle {$vehicle['vehicle_name']} ({$vehicle['plate_number']}) to " . FLEET_VEHICLE_STATUS[$status]);
        return true;
    }

    /**
     * Registration / insurance warnings for one vehicle row, as of $onDate (default today).
     * Each alert: ['level' => 'danger'|'warning', 'code' => ..., 'message' => ...].
     */
    public static function expiryAlerts(array $vehicle, $onDate = null) {
        $alerts = [];
        $on = new DateTimeImmutable($onDate ?: 'today');
        foreach (['registration_expiry' => 'Registration', 'insurance_expiry' => 'Insurance'] as $field => $label) {
            if (empty($vehicle[$field])) continue;
            $expiry = new DateTimeImmutable($vehicle[$field]);
            $days = (int)$on->diff($expiry)->format('%r%a');
            if ($days < 0) {
                $alerts[] = ['level' => 'danger', 'code' => $field . '_expired', 'message' => "{$label} expired on " . $expiry->format('M j, Y')];
            } elseif ($days <= FLEET_EXPIRY_WARN_DAYS) {
                $alerts[] = ['level' => 'warning', 'code' => $field . '_expiring', 'message' => "{$label} expires in {$days} day" . ($days === 1 ? '' : 's') . ' (' . $expiry->format('M j, Y') . ')'];
            }
        }
        return $alerts;
    }

    /** True when registration or insurance is expired on the given date. */
    public static function isExpiredOn(array $vehicle, $date) {
        foreach (['registration_expiry', 'insurance_expiry'] as $field) {
            if (!empty($vehicle[$field]) && $vehicle[$field] < substr((string)$date, 0, 10)) return true;
        }
        return false;
    }

    /**
     * Maintenance due per vehicle: the latest record of each type whose next due date has passed
     * (or is within 7 days) or whose next due odometer has been reached (or is within 500 km).
     */
    public function maintenanceDueMap() {
        $rows = $this->pdo->query("
            SELECT m.vehicle_id, m.maintenance_type, m.next_due_date, m.next_due_odometer, v.current_odometer
            FROM vehicle_maintenance m
            JOIN vehicles v ON v.id = m.vehicle_id
            JOIN (SELECT vehicle_id, maintenance_type, MAX(service_date) AS last_date
                  FROM vehicle_maintenance WHERE status = 'completed'
                  GROUP BY vehicle_id, maintenance_type) last
              ON last.vehicle_id = m.vehicle_id AND last.maintenance_type = m.maintenance_type AND last.last_date = m.service_date
            WHERE m.status = 'completed' AND (m.next_due_date IS NOT NULL OR m.next_due_odometer IS NOT NULL)
        ")->fetchAll(PDO::FETCH_ASSOC);
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+7 days'));
        $map = [];
        foreach ($rows as $r) {
            $label = FLEET_MAINT_TYPES[$r['maintenance_type']] ?? $r['maintenance_type'];
            $alert = null;
            if ($r['next_due_date'] && $r['next_due_date'] <= $today) {
                $alert = ['level' => 'danger', 'code' => 'maintenance_due', 'message' => "{$label} was due " . date('M j, Y', strtotime($r['next_due_date']))];
            } elseif ($r['next_due_odometer'] && (int)$r['current_odometer'] >= (int)$r['next_due_odometer']) {
                $alert = ['level' => 'danger', 'code' => 'maintenance_due', 'message' => "{$label} due at " . number_format($r['next_due_odometer']) . ' km'];
            } elseif ($r['next_due_date'] && $r['next_due_date'] <= $soon) {
                $alert = ['level' => 'warning', 'code' => 'maintenance_soon', 'message' => "{$label} due " . date('M j', strtotime($r['next_due_date']))];
            } elseif ($r['next_due_odometer'] && (int)$r['next_due_odometer'] - (int)$r['current_odometer'] <= 500) {
                $alert = ['level' => 'warning', 'code' => 'maintenance_soon', 'message' => "{$label} due in " . number_format((int)$r['next_due_odometer'] - (int)$r['current_odometer']) . ' km'];
            }
            if ($alert) $map[(int)$r['vehicle_id']][] = $alert;
        }
        return $map;
    }

    /** Every vehicle alert, flattened for the dashboard. */
    public function allAlerts() {
        $alerts = [];
        foreach ($this->getAll() as $v) {
            foreach ($v['alerts'] as $a) {
                $alerts[] = $a + ['vehicle_id' => (int)$v['id'], 'vehicle' => $v['vehicle_name'] . ' (' . $v['plate_number'] . ')'];
            }
        }
        usort($alerts, static function ($a, $b) { return strcmp($a['level'], $b['level']); }); // danger before warning
        return $alerts;
    }

    /** Vehicle profile: trips, maintenance, fuel and totals. */
    public function profile($id) {
        $vehicle = $this->getById($id);
        if (!$vehicle) return null;
        $vehicle['alerts'] = array_merge(self::expiryAlerts($vehicle), $this->maintenanceDueMap()[(int)$id] ?? []);

        $trips = $this->pdo->prepare("
            SELECT t.id, t.trip_code, t.trip_type, t.status, t.scheduled_start, t.origin, t.destination,
                   t.odometer_start, t.odometer_end, s.full_name AS driver_name,
                   COALESCE(NULLIF(CONCAT_WS(' ', d.first_name, d.last_name), ''), r.deceased_name) AS deceased_name
            FROM fleet_trips t
            LEFT JOIN staff s ON s.id = t.driver_id
            LEFT JOIN deceased_registry d ON d.id = t.deceased_id
            LEFT JOIN reservations r ON r.id = t.reservation_id
            WHERE t.vehicle_id = ? ORDER BY t.scheduled_start DESC LIMIT 100
        ");
        $trips->execute([(int)$id]);

        $maint = $this->pdo->prepare('SELECT * FROM vehicle_maintenance WHERE vehicle_id = ? ORDER BY service_date DESC, id DESC LIMIT 100');
        $maint->execute([(int)$id]);
        $fuel = $this->pdo->prepare('SELECT * FROM vehicle_fuel_logs WHERE vehicle_id = ? ORDER BY date DESC, id DESC LIMIT 100');
        $fuel->execute([(int)$id]);

        $totals = $this->pdo->prepare("
            SELECT
              (SELECT COUNT(*) FROM fleet_trips WHERE vehicle_id = :v1 AND status = 'completed') AS completed_trips,
              (SELECT COALESCE(SUM(odometer_end - odometer_start), 0) FROM fleet_trips
                 WHERE vehicle_id = :v2 AND status = 'completed' AND odometer_end >= odometer_start) AS total_km,
              (SELECT COALESCE(SUM(cost), 0) FROM vehicle_maintenance WHERE vehicle_id = :v3 AND status = 'completed') AS maintenance_cost,
              (SELECT COALESCE(SUM(cost), 0) FROM vehicle_fuel_logs WHERE vehicle_id = :v4) AS fuel_cost,
              (SELECT COALESCE(SUM(liters), 0) FROM vehicle_fuel_logs WHERE vehicle_id = :v5) AS fuel_liters
        ");
        $totals->execute([':v1' => (int)$id, ':v2' => (int)$id, ':v3' => (int)$id, ':v4' => (int)$id, ':v5' => (int)$id]);

        return [
            'vehicle' => $vehicle,
            'trips' => $trips->fetchAll(PDO::FETCH_ASSOC),
            'maintenance' => $maint->fetchAll(PDO::FETCH_ASSOC),
            'fuel' => $fuel->fetchAll(PDO::FETCH_ASSOC),
            'totals' => $totals->fetch(PDO::FETCH_ASSOC),
        ];
    }

    public function statusCounts() {
        $counts = array_fill_keys(array_keys(FLEET_VEHICLE_STATUS), 0);
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS n FROM vehicles GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $counts[$r['status']] = (int)$r['n'];
        }
        return $counts;
    }
}
