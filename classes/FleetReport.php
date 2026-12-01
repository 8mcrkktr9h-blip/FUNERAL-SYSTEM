<?php
/**
 * FleetReport.php
 * Fleet dashboard numbers and reports: trips per month by type, vehicle utilization, km driven,
 * fuel cost per vehicle and driver trip counts. Read-only.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/fleet_schema.php';
require_once __DIR__ . '/Vehicle.php';
require_once __DIR__ . '/FleetTrip.php';

class FleetReport {
    private $pdo;

    public function __construct(PDO $pdo = null) {
        $this->pdo = $pdo ?: Database::getInstance()->getConnection();
        ensureFleetSchema($this->pdo);
    }

    /** Cards, today's trips and alerts for pages/fleet.php. */
    public function dashboard() {
        $vehicles = new Vehicle($this->pdo);
        $trips = new FleetTrip($this->pdo);
        $today = $trips->getAll(['date' => date('Y-m-d'), 'exclude_cancelled' => true]);
        $counts = $vehicles->statusCounts();
        $byType = array_count_values(array_column($today, 'trip_type'));
        return [
            'cards' => [
                'available'      => $counts['available'],
                'in_use'         => $counts['in_use'],
                'maintenance'    => $counts['maintenance'] + $counts['out_of_service'],
                'pickups_today'  => (int)($byType['pickup'] ?? 0),
                'burials_today'  => (int)($byType['burial'] ?? 0),
            ],
            'today' => $today,
            'alerts' => $vehicles->allAlerts(),
            'conflicts' => $trips->conflictsForDate(date('Y-m-d')),
        ];
    }

    /** Normalised [from, to] dates (default: the current month). */
    public static function range($from, $to) {
        $valid = static function ($d) {
            $x = DateTime::createFromFormat('!Y-m-d', (string)$d);
            return $x && $x->format('Y-m-d') === $d;
        };
        $from = $valid($from) ? $from : date('Y-m-01');
        $to = $valid($to) ? $to : date('Y-m-t');
        if ($to < $from) [$from, $to] = [$to, $from];
        return [$from, $to];
    }

    /** Completed or open (not cancelled) trips per month and type, for the year of $from…$to. */
    public function tripsPerMonth($from, $to) {
        $stmt = $this->pdo->prepare("
            SELECT DATE_FORMAT(scheduled_start, '%Y-%m') AS month, trip_type, COUNT(*) AS trips
            FROM fleet_trips
            WHERE status <> 'cancelled' AND scheduled_start >= ? AND scheduled_start < DATE_ADD(?, INTERVAL 1 DAY)
            GROUP BY month, trip_type ORDER BY month
        ");
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (!isset($out[$r['month']])) $out[$r['month']] = ['month' => $r['month']] + array_fill_keys(array_keys(FLEET_TRIP_TYPES), 0) + ['total' => 0];
            $out[$r['month']][$r['trip_type']] = (int)$r['trips'];
            $out[$r['month']]['total'] += (int)$r['trips'];
        }
        return array_values($out);
    }

    /**
     * Per vehicle: trips, booked hours, utilization % of working hours in the range, km driven,
     * fuel liters / cost and maintenance cost.
     */
    public function vehicleSummary($from, $to) {
        $settings = getFleetSettings($this->pdo);
        $days = (int)((strtotime($to) - strtotime($from)) / 86400) + 1;
        $dayHours = max(1, (strtotime('2000-01-01 ' . $settings['day_end']) - strtotime('2000-01-01 ' . $settings['day_start'])) / 3600);
        $capacity = $days * $dayHours;

        $stmt = $this->pdo->prepare("
            SELECT v.id, v.vehicle_name, v.plate_number, v.type,
                   COALESCE(t.trips, 0) AS trips, COALESCE(t.hours, 0) AS hours, COALESCE(t.km, 0) AS km,
                   COALESCE(f.liters, 0) AS fuel_liters, COALESCE(f.cost, 0) AS fuel_cost,
                   COALESCE(m.cost, 0) AS maintenance_cost
            FROM vehicles v
            LEFT JOIN (
                SELECT vehicle_id, COUNT(*) AS trips,
                       SUM(TIMESTAMPDIFF(MINUTE, scheduled_start, scheduled_end)) / 60 AS hours,
                       SUM(CASE WHEN status = 'completed' AND odometer_end >= odometer_start THEN odometer_end - odometer_start ELSE 0 END) AS km
                FROM fleet_trips
                WHERE status <> 'cancelled' AND scheduled_start >= :f1 AND scheduled_start < DATE_ADD(:t1, INTERVAL 1 DAY)
                GROUP BY vehicle_id
            ) t ON t.vehicle_id = v.id
            LEFT JOIN (
                SELECT vehicle_id, SUM(liters) AS liters, SUM(cost) AS cost FROM vehicle_fuel_logs
                WHERE date BETWEEN :f2 AND :t2 GROUP BY vehicle_id
            ) f ON f.vehicle_id = v.id
            LEFT JOIN (
                SELECT vehicle_id, SUM(cost) AS cost FROM vehicle_maintenance
                WHERE status = 'completed' AND service_date BETWEEN :f3 AND :t3 GROUP BY vehicle_id
            ) m ON m.vehicle_id = v.id
            ORDER BY FIELD(v.type, 'hearse', 'pickup_van', 'service_vehicle', 'family_car'), v.vehicle_name
        ");
        $stmt->execute([':f1' => $from, ':t1' => $to, ':f2' => $from, ':t2' => $to, ':f3' => $from, ':t3' => $to]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['trips'] = (int)$r['trips'];
            $r['hours'] = round((float)$r['hours'], 1);
            $r['km'] = (int)$r['km'];
            $r['utilization'] = round(min(100, (float)$r['hours'] / $capacity * 100), 1);
            $r['fuel_liters'] = round((float)$r['fuel_liters'], 2);
            $r['fuel_cost'] = round((float)$r['fuel_cost'], 2);
            $r['maintenance_cost'] = round((float)$r['maintenance_cost'], 2);
            $r['cost_per_km'] = $r['km'] > 0 ? round(($r['fuel_cost'] + $r['maintenance_cost']) / $r['km'], 2) : null;
        }
        unset($r);
        return $rows;
    }

    /** Trips and km per driver (as the driver on the trip row). */
    public function driverSummary($from, $to) {
        $stmt = $this->pdo->prepare("
            SELECT s.id, s.full_name,
                   SUM(t.trip_type = 'pickup') AS pickups, SUM(t.trip_type = 'burial') AS burials,
                   SUM(t.trip_type NOT IN ('pickup','burial')) AS others,
                   COUNT(*) AS trips, SUM(t.status = 'completed') AS completed,
                   SUM(CASE WHEN t.status = 'completed' AND t.odometer_end >= t.odometer_start THEN t.odometer_end - t.odometer_start ELSE 0 END) AS km
            FROM fleet_trips t JOIN staff s ON s.id = t.driver_id
            WHERE t.status <> 'cancelled' AND t.scheduled_start >= ? AND t.scheduled_start < DATE_ADD(?, INTERVAL 1 DAY)
            GROUP BY s.id, s.full_name ORDER BY trips DESC, s.full_name
        ");
        $stmt->execute([$from, $to]);
        return array_map(static function ($r) {
            foreach (['pickups', 'burials', 'others', 'trips', 'completed', 'km'] as $k) $r[$k] = (int)$r[$k];
            return $r;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function full($from, $to) {
        [$from, $to] = self::range($from, $to);
        $vehicles = $this->vehicleSummary($from, $to);
        return [
            'from' => $from,
            'to' => $to,
            'months' => $this->tripsPerMonth($from, $to),
            'vehicles' => $vehicles,
            'drivers' => $this->driverSummary($from, $to),
            'totals' => [
                'trips' => array_sum(array_column($vehicles, 'trips')),
                'km' => array_sum(array_column($vehicles, 'km')),
                'fuel_cost' => round(array_sum(array_column($vehicles, 'fuel_cost')), 2),
                'maintenance_cost' => round(array_sum(array_column($vehicles, 'maintenance_cost')), 2),
            ],
        ];
    }

    /** CSV rows for one section: months | vehicles | drivers. */
    public function csv($section, $from, $to) {
        $r = $this->full($from, $to);
        if ($section === 'months') {
            $head = array_merge(['Month'], array_values(FLEET_TRIP_TYPES), ['Total']);
            $rows = array_map(static function ($m) { return array_merge([$m['month']], array_map(static function ($k) use ($m) { return $m[$k]; }, array_keys(FLEET_TRIP_TYPES)), [$m['total']]); }, $r['months']);
        } elseif ($section === 'drivers') {
            $head = ['Driver', 'Pick-ups', 'Burials', 'Other', 'Trips', 'Completed', 'Km'];
            $rows = array_map(static function ($d) { return [$d['full_name'], $d['pickups'], $d['burials'], $d['others'], $d['trips'], $d['completed'], $d['km']]; }, $r['drivers']);
        } else {
            $head = ['Vehicle', 'Plate', 'Type', 'Trips', 'Booked hours', 'Utilization %', 'Km', 'Fuel L', 'Fuel cost', 'Maintenance cost', 'Cost per km'];
            $rows = array_map(static function ($v) {
                return [$v['vehicle_name'], $v['plate_number'], FLEET_VEHICLE_TYPES[$v['type']], $v['trips'], $v['hours'], $v['utilization'], $v['km'],
                        $v['fuel_liters'], $v['fuel_cost'], $v['maintenance_cost'], $v['cost_per_km']];
            }, $r['vehicles']);
        }
        return [$head, $rows, $r['from'], $r['to']];
    }
}
