<?php
/**
 * VehicleMaintenance.php
 * Service history (change oil, tires, repairs, registration …) and fuel logs for fleet vehicles.
 *
 *   in_progress maintenance → vehicle status becomes `maintenance` (blocks assignment)
 *   completed / cancelled   → vehicle goes back to `available` once no other job is open
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fleet_schema.php';
require_once __DIR__ . '/Activity.php';
require_once __DIR__ . '/Vehicle.php';

class VehicleMaintenance {
    private $pdo;
    private $staffId;

    public function __construct(PDO $pdo = null, $staffId = null) {
        $this->pdo = $pdo ?: Database::getInstance()->getConnection();
        $this->staffId = $staffId !== null ? (int)$staffId : (int)($_SESSION['user_id'] ?? 0);
        if (!$this->pdo->inTransaction()) ensureFleetSchema($this->pdo);
    }

    private static function cleanDate($value, $required = false) {
        $value = trim((string)$value);
        if ($value === '') {
            if ($required) throw new InvalidArgumentException('Enter a date.');
            return null;
        }
        $d = DateTime::createFromFormat('!Y-m-d', $value);
        if (!$d || $d->format('Y-m-d') !== $value) throw new InvalidArgumentException('Enter valid dates.');
        return $value;
    }

    private static function money($value) {
        if ($value === null || $value === '') return 0.0;
        $n = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($n === false || $n < 0 || $n > 10000000) throw new InvalidArgumentException('Enter a valid amount.');
        return round($n, 2);
    }

    private static function km($value) {
        if ($value === null || $value === '') return null;
        $n = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999999]]);
        if ($n === false) throw new InvalidArgumentException('Enter a valid odometer reading.');
        return $n;
    }

    private function vehicleOrFail($id) {
        $vehicle = (new Vehicle($this->pdo))->getById($id);
        if (!$vehicle) throw new InvalidArgumentException('Choose a vehicle.');
        return $vehicle;
    }

    // ── Maintenance ──────────────────────────────────────────────────────

    public function getAll(array $f = []) {
        $where = [];
        $params = [];
        if (!empty($f['vehicle_id'])) { $where[] = 'm.vehicle_id = ?'; $params[] = (int)$f['vehicle_id']; }
        if (!empty($f['status']) && isset(FLEET_MAINT_STATUS[$f['status']])) { $where[] = 'm.status = ?'; $params[] = $f['status']; }
        if (!empty($f['type']) && isset(FLEET_MAINT_TYPES[$f['type']])) { $where[] = 'm.maintenance_type = ?'; $params[] = $f['type']; }
        $stmt = $this->pdo->prepare("
            SELECT m.*, v.vehicle_name, v.plate_number, s.full_name AS recorded_by_name
            FROM vehicle_maintenance m
            JOIN vehicles v ON v.id = m.vehicle_id
            LEFT JOIN staff s ON s.id = m.recorded_by
            " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
            ORDER BY m.service_date DESC, m.id DESC LIMIT 500
        ");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById($id) {
        $stmt = $this->pdo->prepare('SELECT * FROM vehicle_maintenance WHERE id = ?');
        $stmt->execute([(int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function validate(array $in) {
        $data = [
            'vehicle_id'        => (int)($in['vehicle_id'] ?? 0),
            'maintenance_type'  => (string)($in['maintenance_type'] ?? ''),
            'description'       => mb_substr(trim((string)($in['description'] ?? '')), 0, 2000) ?: null,
            'service_date'      => self::cleanDate($in['service_date'] ?? '', true),
            'next_due_date'     => self::cleanDate($in['next_due_date'] ?? ''),
            'next_due_odometer' => self::km($in['next_due_odometer'] ?? null),
            'cost'              => self::money($in['cost'] ?? 0),
            'shop_name'         => mb_substr(trim((string)($in['shop_name'] ?? '')), 0, 120) ?: null,
            'status'            => (string)($in['status'] ?? 'completed'),
        ];
        $this->vehicleOrFail($data['vehicle_id']);
        if (!isset(FLEET_MAINT_TYPES[$data['maintenance_type']])) throw new InvalidArgumentException('Choose a maintenance type.');
        if (!isset(FLEET_MAINT_STATUS[$data['status']])) throw new InvalidArgumentException('Choose a status.');
        if ($data['next_due_date'] && $data['next_due_date'] <= $data['service_date']) {
            throw new InvalidArgumentException('The next due date must be after the service date.');
        }
        return $data;
    }

    public function create(array $in, $receiptPath = null) {
        $data = $this->validate($in);
        $data['receipt_path'] = $receiptPath;
        $data['recorded_by'] = $this->staffId ?: null;
        $this->pdo->beginTransaction();
        try {
            $cols = array_keys($data);
            $this->pdo->prepare('INSERT INTO vehicle_maintenance (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                ->execute(array_values($data));
            $id = (int)$this->pdo->lastInsertId();
            $this->syncVehicleStatus($data['vehicle_id']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        $this->log('Recorded', $id);
        return $id;
    }

    public function update($id, array $in, $receiptPath = null) {
        $old = $this->getById($id);
        if (!$old) throw new RuntimeException('Maintenance record not found.');
        $data = $this->validate($in);
        if ($receiptPath !== null) $data['receipt_path'] = $receiptPath;
        $this->pdo->beginTransaction();
        try {
            $sets = implode(', ', array_map(static function ($c) { return "`{$c}` = ?"; }, array_keys($data)));
            $this->pdo->prepare("UPDATE vehicle_maintenance SET {$sets} WHERE id = ?")->execute(array_merge(array_values($data), [(int)$id]));
            $this->syncVehicleStatus($data['vehicle_id']);
            if ((int)$old['vehicle_id'] !== $data['vehicle_id']) $this->syncVehicleStatus((int)$old['vehicle_id']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        $this->log('Updated', $id);
        return true;
    }

    public function delete($id) {
        $old = $this->getById($id);
        if (!$old) throw new RuntimeException('Maintenance record not found.');
        $this->log('Deleted', $id);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM vehicle_maintenance WHERE id = ?')->execute([(int)$id]);
            $this->syncVehicleStatus((int)$old['vehicle_id']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        return true;
    }

    /**
     * An in-progress job puts the vehicle in `maintenance`; when none is left it returns to `available`.
     * A vehicle on a trip (in_use) or set out of service by hand is left alone.
     */
    private function syncVehicleStatus($vehicleId) {
        $open = $this->pdo->prepare("SELECT COUNT(*) FROM vehicle_maintenance WHERE vehicle_id = ? AND status = 'in_progress'");
        $open->execute([(int)$vehicleId]);
        if ((int)$open->fetchColumn() > 0) {
            $this->pdo->prepare("UPDATE vehicles SET status = 'maintenance' WHERE id = ? AND status = 'available'")->execute([(int)$vehicleId]);
        } else {
            $this->pdo->prepare("UPDATE vehicles SET status = 'available' WHERE id = ? AND status = 'maintenance'")->execute([(int)$vehicleId]);
        }
    }

    private function log($verb, $id) {
        $stmt = $this->pdo->prepare('SELECT m.maintenance_type, m.service_date, m.status, v.vehicle_name, v.plate_number
                                     FROM vehicle_maintenance m JOIN vehicles v ON v.id = m.vehicle_id WHERE m.id = ?');
        $stmt->execute([(int)$id]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m) return;
        Activity::log('fleet', "{$verb} " . strtolower(FLEET_MAINT_TYPES[$m['maintenance_type']]) . " for {$m['vehicle_name']} ({$m['plate_number']}) on "
            . date('M j, Y', strtotime($m['service_date'])) . ' — ' . strtolower(FLEET_MAINT_STATUS[$m['status']]), $this->staffId ?: null);
    }

    // ── Fuel ─────────────────────────────────────────────────────────────

    public function getFuelLogs(array $f = []) {
        $where = [];
        $params = [];
        if (!empty($f['vehicle_id'])) { $where[] = 'f.vehicle_id = ?'; $params[] = (int)$f['vehicle_id']; }
        if (!empty($f['from'])) { $where[] = 'f.date >= ?'; $params[] = $f['from']; }
        if (!empty($f['to'])) { $where[] = 'f.date <= ?'; $params[] = $f['to']; }
        if (!empty($f['recorded_by'])) { $where[] = 'f.recorded_by = ?'; $params[] = (int)$f['recorded_by']; }
        $stmt = $this->pdo->prepare("
            SELECT f.*, v.vehicle_name, v.plate_number, t.trip_code, s.full_name AS recorded_by_name
            FROM vehicle_fuel_logs f
            JOIN vehicles v ON v.id = f.vehicle_id
            LEFT JOIN fleet_trips t ON t.id = f.trip_id
            LEFT JOIN staff s ON s.id = f.recorded_by
            " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
            ORDER BY f.date DESC, f.id DESC LIMIT 500
        ");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Record a fuel purchase. $driverOnly: a driver may log fuel only against a trip they drive
     * (the vehicle is taken from that trip).
     */
    public function createFuelLog(array $in, $receiptPath = null, $driverOnly = false) {
        $tripId = (int)($in['trip_id'] ?? 0) ?: null;
        $vehicleId = (int)($in['vehicle_id'] ?? 0);
        if ($tripId) {
            $stmt = $this->pdo->prepare('SELECT vehicle_id, driver_id FROM fleet_trips WHERE id = ?');
            $stmt->execute([$tripId]);
            $trip = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$trip) throw new InvalidArgumentException('The selected trip no longer exists.');
            if ($driverOnly && (int)$trip['driver_id'] !== $this->staffId) throw new RuntimeException('You can only log fuel for trips you are driving.');
            if ($trip['vehicle_id']) $vehicleId = (int)$trip['vehicle_id'];
        } elseif ($driverOnly) {
            throw new RuntimeException('Choose the trip this fuel was for.');
        }
        $vehicle = $this->vehicleOrFail($vehicleId);

        $liters = filter_var($in['liters'] ?? '', FILTER_VALIDATE_FLOAT);
        if ($liters === false || $liters <= 0 || $liters > 1000) throw new InvalidArgumentException('Enter the liters (0–1,000).');
        $data = [
            'vehicle_id'  => $vehicleId,
            'trip_id'     => $tripId,
            'date'        => self::cleanDate($in['date'] ?? '', true),
            'liters'      => round($liters, 2),
            'cost'        => self::money($in['cost'] ?? 0),
            'odometer'    => self::km($in['odometer'] ?? null),
            'station'     => mb_substr(trim((string)($in['station'] ?? '')), 0, 120) ?: null,
            'receipt_path'=> $receiptPath,
            'recorded_by' => $this->staffId ?: null,
        ];
        if ($data['date'] > date('Y-m-d')) throw new InvalidArgumentException('The fuel date cannot be in the future.');

        $this->pdo->beginTransaction();
        try {
            $cols = array_keys($data);
            $this->pdo->prepare('INSERT INTO vehicle_fuel_logs (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                ->execute(array_values($data));
            $id = (int)$this->pdo->lastInsertId();
            if ($data['odometer'] !== null) {
                $this->pdo->prepare('UPDATE vehicles SET current_odometer = GREATEST(current_odometer, ?) WHERE id = ?')->execute([$data['odometer'], $vehicleId]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        Activity::log('fleet', "Logged fuel for {$vehicle['vehicle_name']} ({$vehicle['plate_number']}): " . number_format($data['liters'], 2) . ' L, ₱' . number_format($data['cost'], 2), $this->staffId ?: null);
        return $id;
    }

    public function deleteFuelLog($id) {
        $stmt = $this->pdo->prepare('SELECT f.*, v.vehicle_name, v.plate_number FROM vehicle_fuel_logs f JOIN vehicles v ON v.id = f.vehicle_id WHERE f.id = ?');
        $stmt->execute([(int)$id]);
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$log) throw new RuntimeException('Fuel log not found.');
        $this->pdo->prepare('DELETE FROM vehicle_fuel_logs WHERE id = ?')->execute([(int)$id]);
        Activity::log('fleet', "Deleted fuel log of " . date('M j, Y', strtotime($log['date'])) . " for {$log['vehicle_name']} ({$log['plate_number']})", $this->staffId ?: null);
        return true;
    }
}
