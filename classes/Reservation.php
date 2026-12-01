<?php
require_once __DIR__ . '/../config/datastore.php';
require_once __DIR__ . '/../config/database.php';

class Reservation {
    private $db;
    private $pdo;

    /** How many minutes before the scheduled service edits/cancellations get locked. */
    const LOCKOUT_MINUTES = 30;

    public function __construct() {
        $this->db = DataStore::getInstance();
        try {
            $this->pdo = Database::getInstance()->getConnection();
        } catch (Throwable $e) {
            $this->pdo = null;
        }
        $this->ensureDeceasedNameColumns();
    }

    private function ensureDeceasedNameColumns() {
        if (!$this->pdo) return;
        try {
            $this->pdo->exec("ALTER TABLE reservations
                ADD COLUMN IF NOT EXISTS deceased_first_name varchar(120) DEFAULT NULL AFTER deceased_name,
                ADD COLUMN IF NOT EXISTS deceased_middle_name varchar(120) DEFAULT NULL AFTER deceased_first_name,
                ADD COLUMN IF NOT EXISTS deceased_family_name varchar(120) DEFAULT NULL AFTER deceased_middle_name");
        } catch (Throwable $e) {
            error_log('Reservation name columns check failed: ' . $e->getMessage());
        }
    }

    public function create($data) {
        try {
            $reservationData = [
                'family_name' => $data['family_name'],
                'phone_number' => $data['phone_number'],
                'email' => $data['email'],
                'deceased_name' => $data['deceased_name'],
                'deceased_first_name' => $data['deceased_first_name'] ?? null,
                'deceased_middle_name' => $data['deceased_middle_name'] ?? null,
                'deceased_family_name' => $data['deceased_family_name'] ?? null,
                'reservation_date' => $data['reservation_date'],
                'reservation_time' => $data['reservation_time'],
                'service_type_id' => $data['service_type_id'] ?? null,
                'additional_notes' => $data['additional_notes'] ?? '',
                'status' => $data['status'] ?? 'pending',
                'created_by' => $_SESSION['user_id'],

                'reservation_method' => $data['reservation_method'] ?? null,
                'informant_relationship' => $data['informant_relationship'] ?? null,
                'informant_address' => $data['informant_address'] ?? null,
                'contact_number_2' => $data['contact_number_2'] ?? null,
                'pickup_location' => $data['pickup_location'] ?? null,
                'pickup_address' => $data['pickup_address'] ?? null,
                // Arrangement type and its additional fields are managed in the
                // Deceased Registry, not in the Reservation form.  Do not send
                // NULL into the legacy reservations.arrangement_type column,
                // which may still be NOT NULL on existing databases; its DB
                // default is allowed to handle that legacy field.
                'driver_id' => !empty($data['driver_id']) ? (int)$data['driver_id'] : null,
                'helper_id' => !empty($data['helper_id']) ? (int)$data['helper_id'] : null
            ];

            $id = $this->db->insert('reservations', $reservationData);
            return $id !== false ? $id : false;
        } catch(Exception $e) {
            error_log("Create reservation error: " . $e->getMessage());
            return false;
        }
    }

    public function update($id, $data, $changedBy = null, $note = null) {
        try {
            $before = $this->getById($id);
            if (strtolower((string)($data['status'] ?? '')) === 'completed' && !$this->isBillingPaidForReservation($id)) {
                return false;
            }
            $updateData = [
                'family_name' => $data['family_name'],
                'phone_number' => $data['phone_number'],
                'email' => $data['email'],
                'deceased_name' => $data['deceased_name'],
                'deceased_first_name' => $data['deceased_first_name'] ?? null,
                'deceased_middle_name' => $data['deceased_middle_name'] ?? null,
                'deceased_family_name' => $data['deceased_family_name'] ?? null,
                'reservation_date' => $data['reservation_date'],
                'reservation_time' => $data['reservation_time'],
                'service_type_id' => $data['service_type_id'] ?? null,
                'additional_notes' => $data['additional_notes'] ?? '',
                'status' => $data['status'],

                'reservation_method' => $data['reservation_method'] ?? null,
                'informant_relationship' => $data['informant_relationship'] ?? null,
                'informant_address' => $data['informant_address'] ?? null,
                'contact_number_2' => $data['contact_number_2'] ?? null,
                'pickup_location' => $data['pickup_location'] ?? null,
                'pickup_address' => $data['pickup_address'] ?? null,
                // Arrangement type and its additional fields belong to the
                // Deceased Registry. Preserve the legacy reservation values
                // instead of overwriting them with NULL during an edit.
                'driver_id' => !empty($data['driver_id']) ? (int)$data['driver_id'] : null,
                'helper_id' => !empty($data['helper_id']) ? (int)$data['helper_id'] : null
            ];

            $result = $this->db->update('reservations', $id, $updateData);
            if ($result && $before) {
                $this->logFieldChanges($id, $before, $updateData, $changedBy, $note);
            }
            return $result;
        } catch(Exception $e) {
            error_log("Update reservation error: " . $e->getMessage());
            return false;
        }
    }

    public function updateStatus($id, $status, $changedBy = null, $note = null) {
        try {
            if (strtolower((string)$status) === 'completed' && !$this->isBillingPaidForReservation($id)) {
                return false;
            }
            $before = $this->getById($id);
            $result = $this->db->update('reservations', $id, ['status' => $status]);
            if ($result && $before && ($before['status'] ?? null) != $status) {
                $this->logHistory($id, 'status', $before['status'] ?? null, $status, $changedBy, $note);
            }
            return $result;
        } catch(Exception $e) {
            error_log("Update status error: " . $e->getMessage());
            return false;
        }
    }

    public function isBillingPaidForReservation($reservationId) {
        if (!$this->pdo || (int)$reservationId < 1) return false;

        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) AS billing_count,
                       SUM(CASE WHEN payment_status <> 'Paid' OR balance > 0 THEN 1 ELSE 0 END) AS unpaid_count
                FROM billing_transactions
                WHERE reservation_id = ?
            ");
            $stmt->execute([(int)$reservationId]);
            $billingState = $stmt->fetch(PDO::FETCH_ASSOC);
            return (int)($billingState['billing_count'] ?? 0) > 0
                && (int)($billingState['unpaid_count'] ?? 0) === 0;
        } catch (Throwable $e) {
            error_log('Reservation::isBillingPaidForReservation error: ' . $e->getMessage());
            return false;
        }
    }

    // ── Reservation activity log / field change history ────────────────────

    private function logFieldChanges($id, $before, $updateData, $changedBy = null, $note = null) {
        foreach ($updateData as $field => $newValue) {
            $oldValue = $before[$field] ?? null;
            // Loose comparison: DB may return numeric strings, empty vs null, etc.
            if ((string)$oldValue === (string)$newValue) continue;
            $this->logHistory($id, $field, $oldValue, $newValue, $changedBy, $note);
        }
    }

    private function logHistory($reservationId, $field, $oldValue, $newValue, $changedBy = null, $note = null) {
        if (!$this->pdo) return;
        try {
            $changedBy = $changedBy ?? ($_SESSION['user_id'] ?? null);
            $stmt = $this->pdo->prepare("
                INSERT INTO reservation_history (reservation_id, field_name, old_value, new_value, changed_by, change_note, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$reservationId, $field, $oldValue, $newValue, $changedBy, $note]);
        } catch (Throwable $e) {
            error_log('Reservation::logHistory error: ' . $e->getMessage());
        }
    }

    /** Full change history for a reservation, most recent first, with the staff name who made each change. */
    public function getHistory($reservationId) {
        if (!$this->pdo) return [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT h.*, s.full_name AS changed_by_name
                FROM reservation_history h
                LEFT JOIN staff s ON s.id = h.changed_by
                WHERE h.reservation_id = ?
                ORDER BY h.created_at DESC, h.id DESC
            ");
            $stmt->execute([$reservationId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Reservation::getHistory error: ' . $e->getMessage());
            return [];
        }
    }

    // ── 30-Minute Schedule Lockout Policy ───────────────────────────────────

    /**
     * True when "now" is within LOCKOUT_MINUTES of the scheduled service
     * (or the service already started/passed). Edits/cancellations made
     * during this window must go through Admin approval.
     */
    /**
     * True once either:
     *  (a) more than LOCKOUT_MINUTES have passed since the reservation was
     *      created — staff get a short grace window to fix mistakes right
     *      after booking, then further edits need Admin approval; or
     *  (b) the scheduled service is less than LOCKOUT_MINUTES away (or has
     *      already started).
     * Admins bypass this entirely (enforced by the callers, not here).
     */
    public function isLocked($reservationId) {
        $r = $this->getById($reservationId);
        if (!$r) return false;

        if (!empty($r['created_at'])) {
            $createdAt = strtotime($r['created_at']);
            if ($createdAt !== false && (time() - $createdAt) > self::LOCKOUT_MINUTES * 60) {
                return true;
            }
        }

        if (!empty($r['reservation_date'])) {
            $timePart = !empty($r['reservation_time']) ? $r['reservation_time'] : '00:00:00';
            $scheduledAt = strtotime($r['reservation_date'] . ' ' . $timePart);
            if ($scheduledAt !== false) {
                $minutesUntil = ($scheduledAt - time()) / 60;
                if ($minutesUntil <= self::LOCKOUT_MINUTES) return true;
            }
        }

        return false;
    }

    // ── Driver / Helper assignment ──────────────────────────────────────────

    /**
     * Staff available to assign as 'driver' or 'helper' on a given date —
     * i.e. matching role, and not already assigned to a different, still-active
     * reservation on that same date. Pass $excludeReservationId when editing
     * a reservation so its own current assignee still shows up as available.
     */
    public function getAvailableStaff($date, $type, $excludeReservationId = null) {
        if (!$this->pdo || empty($date)) return [];

        $roles = $type === 'driver' ? ['driver'] : ['helper'];
        $column = $type === 'driver' ? 'driver_id' : 'helper_id';
        $placeholders = implode(',', array_fill(0, count($roles), '?'));

        try {
            $sql = "
                SELECT s.id, s.full_name
                FROM staff s
                WHERE s.role IN ($placeholders)
                  AND (s.status = 'active' OR s.status IS NULL)
                  AND s.id NOT IN (
                        SELECT r.$column FROM reservations r
                        WHERE r.$column IS NOT NULL
                          AND r.reservation_date = ?
                          AND r.status NOT IN ('cancelled')
                          " . ($excludeReservationId ? "AND r.id != ?" : "") . "
                  )
                ORDER BY s.full_name
            ";
            $params = $roles;
            $params[] = $date;
            if ($excludeReservationId) $params[] = $excludeReservationId;

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Reservation::getAvailableStaff error: ' . $e->getMessage());
            return [];
        }
    }

    // ── Reservation Change Requests (Admin approval workflow) ───────────────

    public function createChangeRequest($reservationId, $requestedBy, $type, $changes = [], $reason = null) {
        if (!$this->pdo) return false;
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO reservation_change_requests
                    (reservation_id, requested_by, request_type, changes_json, reason, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'pending', NOW())
            ");
            $stmt->execute([
                $reservationId,
                $requestedBy,
                $type,
                !empty($changes) ? json_encode($changes) : null,
                $reason
            ]);
            return $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('Reservation::createChangeRequest error: ' . $e->getMessage());
            return false;
        }
    }

    public function getPendingChangeRequests() {
        if (!$this->pdo) return [];
        try {
            $stmt = $this->pdo->query("
                SELECT cr.*, r.family_name, r.deceased_name, r.reservation_date, r.reservation_time,
                       s.full_name AS requested_by_name
                FROM reservation_change_requests cr
                LEFT JOIN reservations r ON r.id = cr.reservation_id
                LEFT JOIN staff s ON s.id = cr.requested_by
                WHERE cr.status = 'pending'
                ORDER BY cr.created_at ASC
            ");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Reservation::getPendingChangeRequests error: ' . $e->getMessage());
            return [];
        }
    }

    public function getChangeRequestById($id) {
        if (!$this->pdo) return null;
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM reservation_change_requests WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function reviewChangeRequest($id, $approve, $reviewerId) {
        if (!$this->pdo) return false;
        $request = $this->getChangeRequestById($id);
        if (!$request || $request['status'] !== 'pending') return false;

        try {
            if ($approve) {
                if ($request['request_type'] === 'cancel') {
                    $this->updateStatus($request['reservation_id'], 'cancelled', $reviewerId, 'Approved via change request #' . $id);
                } elseif ($request['request_type'] === 'update' && $request['changes_json']) {
                    $changes = json_decode($request['changes_json'], true) ?: [];
                    $current = $this->getById($request['reservation_id']);
                    if ($current) {
                        $merged = array_merge($current, $changes);
                        $this->update($request['reservation_id'], $merged, $reviewerId, 'Approved via change request #' . $id);
                    }
                }
            }

            $status = $approve ? 'approved' : 'rejected';
            $stmt = $this->pdo->prepare("
                UPDATE reservation_change_requests
                SET status = ?, reviewed_by = ?, reviewed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$status, $reviewerId, $id]);
            return true;
        } catch (Throwable $e) {
            error_log('Reservation::reviewChangeRequest error: ' . $e->getMessage());
            return false;
        }
    }

    public function getById($id) {
        $reservation = $this->db->findOne('reservations', ['id' => $id]);
        if ($reservation) {
            $serviceTypes = $this->db->read('service_types');
            foreach ($serviceTypes as $st) {
                if (!empty($reservation['service_type_id']) && $st['id'] == $reservation['service_type_id']) {
                    $reservation['service_name'] = $st['name'];
                    $reservation['base_price'] = $st['base_price'];
                    break;
                }
            }
            // New workflow: service package is stored with the deceased registry.
            $deceasedRows = $this->db->read('deceased_registry');
            $packageRows = $this->db->read('service_packages');
            foreach ($deceasedRows as $dr) {
                if ((int)($dr['reservation_id'] ?? 0) === (int)$id && !empty($dr['service_package_id'])) {
                    foreach ($packageRows as $pkg) {
                        if ((int)$pkg['id'] === (int)$dr['service_package_id']) {
                            $reservation['service_package_id'] = (int)$pkg['id'];
                            $reservation['service_package_name'] = $pkg['name'];
                            $reservation['service_name'] = $pkg['name'];
                            $reservation['base_price'] = $pkg['base_price'];
                            break 2;
                        }
                    }
                }
            }
            
            $users = $this->db->read('staff');
            foreach ($users as $u) {
                if ($u['id'] == $reservation['created_by']) {
                    $reservation['created_by_name'] = $u['username'];
                    break;
                }
            }

            if (!empty($reservation['driver_id'])) {
                foreach ($users as $u) {
                    if ($u['id'] == $reservation['driver_id']) {
                        $reservation['driver_name'] = $u['full_name'] ?? $u['username'];
                        break;
                    }
                }
            }
            if (!empty($reservation['helper_id'])) {
                foreach ($users as $u) {
                    if ($u['id'] == $reservation['helper_id']) {
                        $reservation['helper_name'] = $u['full_name'] ?? $u['username'];
                        break;
                    }
                }
            }
        }
        return $reservation;
    }

    public function getAll($filters = [], $limit = null, $offset = 0) {
        $reservations = $this->db->read('reservations');
        
        // Apply filters
        if (!empty($filters['status'])) {
            $reservations = array_filter($reservations, function($r) use ($filters) {
                return $r['status'] == $filters['status'];
            });
        }

        if (!empty($filters['service_type_id'])) {
            $reservations = array_filter($reservations, function($r) use ($filters) {
                return $r['service_type_id'] == $filters['service_type_id'];
            });
        }

        if (!empty($filters['search'])) {
            $search = strtolower($filters['search']);
            $reservations = array_filter($reservations, function($r) use ($search) {
                return strpos(strtolower($r['family_name']), $search) !== false ||
                       strpos(strtolower($r['deceased_name']), $search) !== false ||
                       strpos(strtolower((string)($r['email'] ?? '')), $search) !== false;
            });
        }

        if (!empty($filters['date_from'])) {
            $reservations = array_filter($reservations, function($r) use ($filters) {
                return $r['reservation_date'] >= $filters['date_from'];
            });
        }

        if (!empty($filters['date_to'])) {
            $reservations = array_filter($reservations, function($r) use ($filters) {
                return $r['reservation_date'] <= $filters['date_to'];
            });
        }

        // Add service names
        $serviceTypes = $this->db->read('service_types');
        foreach ($reservations as &$r) {
            foreach ($serviceTypes as $st) {
                if ($st['id'] == $r['service_type_id']) {
                    $r['service_name'] = $st['name'];
                    break;
                }
            }
        }

        // New workflow: derive service package from the linked deceased registry.
        $deceasedRows = $this->db->read('deceased_registry');
        $packageRows = $this->db->read('service_packages');
        foreach ($reservations as &$r) {
            foreach ($deceasedRows as $dr) {
                if ((int)($dr['reservation_id'] ?? 0) === (int)$r['id'] && !empty($dr['service_package_id'])) {
                    foreach ($packageRows as $pkg) {
                        if ((int)$pkg['id'] === (int)$dr['service_package_id']) {
                            $r['service_package_id'] = (int)$pkg['id'];
                            $r['service_package_name'] = $pkg['name'];
                            $r['service_name'] = $pkg['name'];
                            break 2;
                        }
                    }
                }
            }
        }
        unset($r);

        // Sort by date descending
        usort($reservations, function($a, $b) {
            $dateCompare = strcmp((string)($b['reservation_date'] ?? ''), (string)($a['reservation_date'] ?? ''));
            if ($dateCompare == 0) {
                return strcmp((string)($b['reservation_time'] ?? ''), (string)($a['reservation_time'] ?? ''));
            }
            return $dateCompare;
        });

        if ($limit) {
            $reservations = array_slice($reservations, $offset, $limit);
        }

        return array_values($reservations);
    }

    public function getRecent($limit = 5) {
        $reservations = $this->db->read('reservations');
        
        // Add service names
        $serviceTypes = $this->db->read('service_types');
        foreach ($reservations as &$r) {
            foreach ($serviceTypes as $st) {
                if ($st['id'] == $r['service_type_id']) {
                    $r['service_name'] = $st['name'];
                    break;
                }
            }
        }
        
        // New workflow: derive service package from the linked deceased registry.
        $deceasedRows = $this->db->read('deceased_registry');
        $packageRows = $this->db->read('service_packages');
        foreach ($reservations as &$r) {
            foreach ($deceasedRows as $dr) {
                if ((int)($dr['reservation_id'] ?? 0) === (int)$r['id'] && !empty($dr['service_package_id'])) {
                    foreach ($packageRows as $pkg) {
                        if ((int)$pkg['id'] === (int)$dr['service_package_id']) {
                            $r['service_package_id'] = (int)$pkg['id'];
                            $r['service_package_name'] = $pkg['name'];
                            $r['service_name'] = $pkg['name'];
                            break 2;
                        }
                    }
                }
            }
        }
        unset($r);

        // Sort by created_at descending
        usort($reservations, function($a, $b) {
            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        });
        
        return array_slice($reservations, 0, $limit);
    }

    public function getByDateRange($startDate, $endDate) {
        $reservations = $this->db->read('reservations');
        
        $filtered = array_filter($reservations, function($r) use ($startDate, $endDate) {
            return $r['reservation_date'] >= $startDate && $r['reservation_date'] <= $endDate;
        });

        // Add service names
        $serviceTypes = $this->db->read('service_types');
        $deceasedRows = $this->db->read('deceased_registry');
        $packageRows = $this->db->read('service_packages');
        foreach ($filtered as &$r) {
            foreach ($serviceTypes as $st) {
                if (!empty($r['service_type_id']) && $st['id'] == $r['service_type_id']) {
                    $r['service_name'] = $st['name'];
                    break;
                }
            }
            foreach ($deceasedRows as $dr) {
                if ((int)($dr['reservation_id'] ?? 0) === (int)$r['id'] && !empty($dr['service_package_id'])) {
                    foreach ($packageRows as $pkg) {
                        if ((int)$pkg['id'] === (int)$dr['service_package_id']) {
                            $r['service_package_id'] = (int)$pkg['id'];
                            $r['service_package_name'] = $pkg['name'];
                            $r['service_name'] = $pkg['name'];
                            break 2;
                        }
                    }
                }
            }
        }

        // Sort
        usort($filtered, function($a, $b) {
            $dateCompare = strcmp((string)($a['reservation_date'] ?? ''), (string)($b['reservation_date'] ?? ''));
            if ($dateCompare == 0) {
                return strcmp((string)($a['reservation_time'] ?? ''), (string)($b['reservation_time'] ?? ''));
            }
            return $dateCompare;
        });

        return array_values($filtered);
    }

    public function getByMonth($year, $month) {
        $reservations = $this->db->read('reservations');
        
        $filtered = array_filter($reservations, function($r) use ($year, $month) {
            $date = new DateTime($r['reservation_date']);
            return $date->format('Y') == $year && $date->format('n') == $month;
        });

        // Add service names
        $serviceTypes = $this->db->read('service_types');
        $deceasedRows = $this->db->read('deceased_registry');
        $packageRows = $this->db->read('service_packages');
        foreach ($filtered as &$r) {
            foreach ($serviceTypes as $st) {
                if (!empty($r['service_type_id']) && $st['id'] == $r['service_type_id']) {
                    $r['service_name'] = $st['name'];
                    break;
                }
            }
            foreach ($deceasedRows as $dr) {
                if ((int)($dr['reservation_id'] ?? 0) === (int)$r['id'] && !empty($dr['service_package_id'])) {
                    foreach ($packageRows as $pkg) {
                        if ((int)$pkg['id'] === (int)$dr['service_package_id']) {
                            $r['service_package_id'] = (int)$pkg['id'];
                            $r['service_package_name'] = $pkg['name'];
                            $r['service_name'] = $pkg['name'];
                            break 2;
                        }
                    }
                }
            }
        }

        // Sort
        usort($filtered, function($a, $b) {
            $dateCompare = strcmp((string)($a['reservation_date'] ?? ''), (string)($b['reservation_date'] ?? ''));
            if ($dateCompare == 0) {
                return strcmp((string)($a['reservation_time'] ?? ''), (string)($b['reservation_time'] ?? ''));
            }
            return $dateCompare;
        });

        return array_values($filtered);
    }

    public function getActiveCount() {
        $reservations = $this->db->read('reservations');
        $count = 0;
        foreach ($reservations as $r) {
            if (in_array($r['status'], ['pending', 'confirmed'])) {
                $count++;
            }
        }
        return $count;
    }

    public function getCountByStatus($status) {
        $reservations = $this->db->read('reservations');
        $count = 0;
        foreach ($reservations as $r) {
            if ($r['status'] == $status) {
                $count++;
            }
        }
        return $count;
    }

    public function delete($id) {
        try {
            return $this->db->delete('reservations', $id);
        } catch(Exception $e) {
            error_log("Delete reservation error: " . $e->getMessage());
            return false;
        }
    }

    public function checkConflict($date, $time, $excludeId = null) {
        $reservations = $this->db->read('reservations');
        foreach ($reservations as $r) {
            if ($r['reservation_date'] != $date) continue;

            // Normalize times to H:i for comparison so differences in seconds don't break conflict detection
            try {
                $existing = new DateTime($r['reservation_time']);
                $existingTime = $existing->format('H:i');
            } catch (Exception $e) {
                $existingTime = substr($r['reservation_time'], 0, 5);
            }

            try {
                $cmp = new DateTime($time);
                $cmpTime = $cmp->format('H:i');
            } catch (Exception $e) {
                $cmpTime = substr($time, 0, 5);
            }

            if ($existingTime === $cmpTime && in_array($r['status'], ['pending', 'confirmed'])) {
                if ($excludeId && isset($r['id']) && $r['id'] == $excludeId) {
                    continue;
                }
                return true;
            }
        }

        return false;
    }
}