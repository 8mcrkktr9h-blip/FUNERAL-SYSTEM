<?php
require_once __DIR__ . '/../config/datastore.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Activity.php';
require_once __DIR__ . '/Reservation.php';
require_once __DIR__ . '/Chapel.php';
require_once __DIR__ . '/BillingService.php';

/** A chapel booking problem the user can fix (conflict, checked in, inactive room). */
class ChapelBookingException extends RuntimeException {}

class Schedule {
    private $db;
    private $pdo;

    /** How many minutes after creation a schedule stays freely editable. */
    const LOCKOUT_MINUTES = 30;

    public function __construct() {
        $this->db = DataStore::getInstance();
        try {
            $this->pdo = Database::getInstance()->getConnection();
        } catch (Throwable $e) {
            $this->pdo = null;
        }
    }

    public function getAll() {
        $s = $this->db->read('schedules');
        return is_array($s) ? $s : [];
    }

    public function getToday() {
        // For now, return all schedules; can be filtered by date in future
        return $this->getAll();
    }

    public function getByUserId($userId) {
        $s = $this->getAll();
        foreach ($s as $sched) {
            if ($sched['user_id'] == $userId) return $sched;
        }
        return null;
    }

    public function getById($id) {
        if (!$this->pdo) return null;
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM schedules WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    // ── 30-Minute Editing Window ─────────────────────────────────────────

    /** True once more than LOCKOUT_MINUTES have passed since the schedule was created. */
    public function isLocked($id) {
        $s = $this->getById($id);
        if (!$s || empty($s['created_at'])) return false;
        $createdAt = strtotime($s['created_at']);
        if ($createdAt === false) return false;
        return (time() - $createdAt) > self::LOCKOUT_MINUTES * 60;
    }

    public function isRoomAvailable($chapelId, $date, $days = 1, $excludeScheduleId = 0, $start = null, $end = null) {
        if (!$this->pdo || (int)$chapelId < 1 || (int)$days < 1) return false;
        if ($start === null || $end === null) {
            $parsedDate = DateTime::createFromFormat('!Y-m-d', (string)$date);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) return false;
            $start = $date . ' 00:00:00';
            $end = date('Y-m-d H:i:s', strtotime($date . ' +' . (int)$days . ' days'));
        }
        if (strtotime($start) === false || strtotime($end) === false || strtotime($end) <= strtotime($start)) return false;

        try {
            // Single source of truth for overlaps (schedules + Chapel Only wakes) lives in Chapel.
            $excludeReservationId = 0;
            if ((int)$excludeScheduleId > 0) {
                $own = $this->getById((int)$excludeScheduleId);
                $excludeReservationId = (int)($own['reservation_id'] ?? 0);
            }
            $chapel = new Chapel();
            return !$chapel->findConflicts((int)$chapelId, $start, $end, [
                'exclude_schedule_id' => (int)$excludeScheduleId,
                'exclude_reservation_id' => $excludeReservationId,
            ]);
        } catch (Throwable $e) {
            error_log('Schedule::isRoomAvailable error: ' . $e->getMessage());
            throw new RuntimeException('Unable to verify chapel room availability.', 0, $e);
        }
    }

    /** Why the last update() was refused when the reason is worth showing (e.g. the wake-end lock), or null. */
    public $lastError = null;

    /** Apply an update directly (Admin, or still within the grace window). */
    public function update($id, array $data, $changedBy = null, $note = null) {
        $this->lastError = null;
        if (!$this->pdo) return false;
        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) $this->pdo->beginTransaction();
            $lockStmt = $this->pdo->prepare('SELECT * FROM schedules WHERE id = ? FOR UPDATE');
            $lockStmt->execute([(int)$id]);
            $existing = $lockStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$existing) {
                if ($ownsTransaction) $this->pdo->rollBack();
                return false;
            }
            $newStatus = strtolower((string)($data['status'] ?? $existing['status']));
            $newChapelId = (int)($data['chapel_id'] ?? $existing['chapel_id']);
            $newDate = (string)($data['date'] ?? $existing['date']);
            $newStart = (string)($data['scheduled_start'] ?? $existing['scheduled_start'] ?? ($newDate . ' 00:00:00'));
            $newEnd = (string)($data['scheduled_end'] ?? $existing['scheduled_end'] ?? date('Y-m-d H:i:s', strtotime($newDate . ' +1 day')));
            // A later end is an extension: with a family waiting in holding the wake-end lock applies.
            require_once __DIR__ . '/HoldingAssignment.php';
            $holding = new HoldingAssignment($this->pdo, $changedBy);
            $isLaterEnd = !empty($existing['scheduled_end']) && strtotime($newEnd) > strtotime($existing['scheduled_end']);
            if ($isLaterEnd) {
                $rule = $holding->extensionRule($existing);
                if (!$rule['allowed']) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    $this->lastError = $rule['message'];
                    return false;
                }
            }
            if (!empty($existing['time_in'])) {
                $existingEnd = strtotime((string)($existing['scheduled_end'] ?? ''));
                $requestedEnd = strtotime($newEnd);
                if ((int)$newChapelId !== (int)$existing['chapel_id']
                    || $newDate !== (string)$existing['date']
                    || $newStart !== (string)$existing['scheduled_start']
                    || !$existingEnd || !$requestedEnd || $requestedEnd < $existingEnd
                    || in_array($newStatus, ['completed', 'cancelled'], true)) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return false;
                }
            }
            if (in_array($newStatus, ['pending', 'confirmed'], true)) {
                $roomStmt = $this->pdo->prepare('SELECT room_status, room_type FROM chapels WHERE id = ? FOR UPDATE');
                $roomStmt->execute([$newChapelId]);
                $room = $roomStmt->fetch(PDO::FETCH_ASSOC);
                if (!$room) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return false;
                }
                $roomUnavailable = !Chapel::isRoomBookable($room);
                if ($roomUnavailable && $newChapelId !== (int)$existing['chapel_id']) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return false;
                }

                $daysStmt = $this->pdo->prepare('SELECT chapel_days FROM deceased_registry WHERE reservation_id = ? LIMIT 1');
                $daysStmt->execute([(int)($existing['reservation_id'] ?? 0)]);
                $days = max(1, (int)$daysStmt->fetchColumn());
                if (!$this->isRoomAvailable($newChapelId, $newDate, $days, (int)$id, $newStart, $newEnd)) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return false;
                }
            }

            if (strtolower((string)($data['status'] ?? '')) === 'completed') {
                if (!empty($existing['reservation_id'])) {
                    $reservation = new Reservation();
                    if (!$reservation->isBillingPaidForReservation((int)$existing['reservation_id'])) {
                        if ($ownsTransaction) $this->pdo->rollBack();
                        return false;
                    }
                }
            }

            $newEndTimestamp = strtotime($newEnd);
            $existingEndTimestamp = strtotime((string)($existing['scheduled_end'] ?? ''));
            if (!empty($existing['time_in'])
                && $newEndTimestamp && $existingEndTimestamp && $newEndTimestamp > $existingEndTimestamp) {
                $history = $this->pdo->prepare("
                    INSERT INTO chapel_schedule_extensions
                        (schedule_id, previous_end, extended_end, reason, extended_by)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $history->execute([
                    (int)$id,
                    $existing['scheduled_end'],
                    $newEnd,
                    $note,
                    $changedBy !== null ? (int)$changedBy : null,
                ]);
                // Approved extensions are billed (extra days × the room's excess rate).
                (new BillingService($this->pdo, $changedBy))->postChapelExtension((int)$this->pdo->lastInsertId());
                $data['is_extended'] = 1;
            }

            $allowedFields = ['chapel_id', 'embalmer_id', 'driver_id', 'date', 'status', 'scheduled_start', 'scheduled_end'];
            $allowedFields[] = 'is_extended';
            $fields = [];
            $params = [];
            foreach ($data as $col => $val) {
                if (!in_array($col, $allowedFields, true)) {
                    throw new InvalidArgumentException('Unsupported schedule field.');
                }
                $fields[] = "`$col` = ?";
                $params[] = $val;
            }
            if (empty($fields)) {
                if ($ownsTransaction) $this->pdo->rollBack();
                return false;
            }
            $params[] = $id;

            $stmt = $this->pdo->prepare("UPDATE schedules SET " . implode(', ', $fields) . " WHERE id = ?");
            $ok = $stmt->execute($params);
            if ($ok && $newStatus === 'cancelled' && strtolower((string)$existing['status']) !== 'cancelled') {
                // Frees the chapel lines on the case's account (or flags it if already checked in).
                (new BillingService($this->pdo, $changedBy))->onScheduleCancelled((int)$id);
            }
            // Families waiting on this wake get the new transfer time.
            if ($ok && $isLaterEnd) $holding->afterExtension((int)$id, $newEnd);
            if ($ownsTransaction) {
                if ($ok) $this->pdo->commit();
                else $this->pdo->rollBack();
            }

            if ($ok) {
                try {
                    $desc = 'Updated schedule #' . $id . (isset($data['status']) ? " (status: {$data['status']})" : '') . ($note ? " — {$note}" : '');
                    Activity::log('schedule', $desc, $changedBy);
                } catch (Throwable $e) { /* skip */ }
            }
            return $ok;
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('Schedule::update error: ' . $e->getMessage());
            return false;
        }
    }

    // ── Automatic chapel booking from the Deceased Registry ────────────────

    /**
     * Create or move the chapel booking for a reservation. Must run inside the caller's transaction
     * (the registry save), so a failure rolls back the registry change too.
     * Locks the reservation row (one booking per reservation, even on a double submit) and the room row
     * (two staff can't take the same room at once), then re-checks the overlap with Chapel::getConflict.
     *
     * Returns ['action' => created|updated|unchanged|requested, 'schedule_id' => int].
     * Throws ChapelBookingException with a user-facing message on conflict / checked-in / bad room.
     */
    public function syncChapelBooking($reservationId, $chapelId, $start, $end, $clientName, $staffId, $canBypassLock, $registryId = 0) {
        if (!$this->pdo || !$this->pdo->inTransaction()) {
            throw new LogicException('syncChapelBooking must run inside a transaction.');
        }
        $reservationId = (int)$reservationId;
        $registryId = (int)$registryId;
        $chapelId = (int)$chapelId;
        if (!$reservationId && !$registryId) throw new LogicException('A reservation or registry record is required for a chapel booking.');

        // One booking per case: lock the reservation (or, for a walk-in, the registry record).
        if ($reservationId) {
            $this->pdo->prepare('SELECT id FROM reservations WHERE id = ? FOR UPDATE')->execute([$reservationId]);
        } else {
            $this->pdo->prepare('SELECT id FROM deceased_registry WHERE id = ? FOR UPDATE')->execute([$registryId]);
        }
        $roomStmt = $this->pdo->prepare('SELECT id, name, room_status, room_type FROM chapels WHERE id = ? FOR UPDATE');
        $roomStmt->execute([$chapelId]);
        $room = $roomStmt->fetch(PDO::FETCH_ASSOC);

        $existing = $this->getActiveBooking($reservationId, $registryId, true);
        if ($existing && (int)$existing['chapel_id'] === $chapelId
            && $existing['scheduled_start'] === $start && $existing['scheduled_end'] === $end) {
            return ['action' => 'unchanged', 'schedule_id' => (int)$existing['id']];
        }
        if ($existing && !empty($existing['time_in'])) {
            throw new ChapelBookingException('Already checked in — change it in Scheduling.');
        }
        if ($room && Chapel::isHoldingRoom($room)) {
            throw new ChapelBookingException('A holding room cannot be booked as a chapel. Use the holding option instead.');
        }
        if (!$room || (!Chapel::isRoomBookable($room) && (!$existing || (int)$existing['chapel_id'] !== $chapelId))) {
            throw new ChapelBookingException('That chapel room is inactive. Pick another room.');
        }

        // Excludes this case's own booking (by reservation, registry wake, and existing schedule row).
        $conflictRows = (new Chapel())->findConflicts($chapelId, $start, $end, [
            'exclude_reservation_id' => $reservationId,
            'exclude_registry_id' => $registryId,
            'exclude_schedule_id' => $existing ? (int)$existing['id'] : 0,
            'lock' => true,
        ]);
        usort($conflictRows, static function ($a, $b) { return strcmp((string)$a['start_at'], (string)$b['start_at']); });
        $conflict = $conflictRows[0] ?? null;
        if ($conflict) {
            throw new ChapelBookingException(sprintf(
                '%s was just booked %s by %s. Please pick another room.',
                $room['name'],
                self::formatRange($conflict['start_at'], $conflict['end_at']),
                $conflict['family_name']
            ), 409);
        }

        $changes = ['chapel_id' => $chapelId, 'date' => substr($start, 0, 10), 'scheduled_start' => $start, 'scheduled_end' => $end];

        if ($existing) {
            // Same 30-minute rule as Scheduling: after the window, non-admins file a change request.
            if ($this->isLocked((int)$existing['id']) && !$canBypassLock) {
                $requestId = $this->createChangeRequest((int)$existing['id'], $staffId, 'update', $changes,
                    'Chapel change from Deceased Registry after the 30-minute schedule editing window');
                if (!$requestId) throw new ChapelBookingException('Could not submit the chapel change for approval.');
                return ['action' => 'requested', 'schedule_id' => (int)$existing['id']];
            }
            if (!$this->update((int)$existing['id'], $changes, $staffId, 'Updated from Deceased Registry')) {
                throw new ChapelBookingException('The chapel booking could not be updated. Reload the rooms and try again.');
            }
            return ['action' => 'updated', 'schedule_id' => (int)$existing['id']];
        }

        $this->pdo->prepare("
            INSERT INTO schedules
                (user_id, reservation_id, registry_id, chapel_id, client_name, date, scheduled_start, scheduled_end, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'confirmed', NOW())
        ")->execute([(int)$staffId, $reservationId ?: null, $registryId ?: null, $chapelId, $clientName, $changes['date'], $start, $end]);
        $newId = (int)$this->pdo->lastInsertId();
        // Same side effect as creating the booking in Scheduling.
        if ($reservationId) {
            $this->pdo->prepare("UPDATE reservations SET status = 'confirmed' WHERE id = ? AND status = 'pending'")
                ->execute([$reservationId]);
        }
        return ['action' => 'created', 'schedule_id' => $newId];
    }

    /**
     * Cancel (never delete) the reservation's pending/confirmed booking, freeing the room.
     * Returns the cancelled schedule id, or 0 if there was none. Must run inside the caller's transaction.
     */
    public function cancelChapelBooking($reservationId, $staffId, $registryId = 0) {
        $existing = $this->getActiveBooking((int)$reservationId, (int)$registryId, true);
        if (!$existing) return 0;
        if (!empty($existing['time_in'])) {
            throw new ChapelBookingException('Already checked in — change it in Scheduling.');
        }
        $this->pdo->prepare("UPDATE schedules SET status = 'cancelled' WHERE id = ?")->execute([(int)$existing['id']]);
        (new BillingService($this->pdo, $staffId))->onScheduleCancelled((int)$existing['id']);
        try {
            Activity::log('schedule', 'Cancelled schedule #' . (int)$existing['id'] . ' — service changed from Chapel in Deceased Registry', $staffId);
        } catch (Throwable $e) { /* skip */ }
        return (int)$existing['id'];
    }

    /** The case's current pending/confirmed booking (latest) — by reservation, or by registry for walk-ins. */
    public function getActiveBooking($reservationId, $registryId = 0, $lock = false) {
        $byReservation = (int)$reservationId > 0;
        $stmt = $this->pdo->prepare("
            SELECT * FROM schedules
            WHERE " . ($byReservation ? 'reservation_id = ?' : 'registry_id = ?') . " AND status IN ('pending', 'confirmed')
            ORDER BY id DESC LIMIT 1 " . ($lock ? 'FOR UPDATE' : ''));
        $stmt->execute([$byReservation ? (int)$reservationId : (int)$registryId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getActiveBookingForReservation($reservationId, $lock = false) {
        return $this->getActiveBooking($reservationId, 0, $lock);
    }

    /** "Oct 29–30" (same month) or "Oct 29 – Nov 2". */
    public static function formatRange($start, $end) {
        $s = strtotime($start);
        $e = strtotime($end);
        return date('M', $s) === date('M', $e)
            ? date('M j', $s) . '–' . date('j', $e)
            : date('M j', $s) . ' – ' . date('M j', $e);
    }

    // ── Schedule Change Requests (Admin approval workflow) ──────────────────

    public function createChangeRequest($scheduleId, $requestedBy, $type, $changes = [], $reason = null) {
        if (!$this->pdo) return false;
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO schedule_change_requests
                    (schedule_id, requested_by, request_type, changes_json, reason, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'pending', NOW())
            ");
            $stmt->execute([
                $scheduleId,
                $requestedBy,
                $type,
                !empty($changes) ? json_encode($changes) : null,
                $reason
            ]);
            return $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('Schedule::createChangeRequest error: ' . $e->getMessage());
            return false;
        }
    }

    public function getPendingChangeRequests() {
        if (!$this->pdo) return [];
        try {
            $stmt = $this->pdo->query("
                SELECT cr.*, s.date, s.client_name, ch.name AS chapel_name,
                       req.full_name AS requested_by_name
                FROM schedule_change_requests cr
                LEFT JOIN schedules s ON s.id = cr.schedule_id
                LEFT JOIN chapels ch ON ch.id = s.chapel_id
                LEFT JOIN staff req ON req.id = cr.requested_by
                WHERE cr.status = 'pending'
                ORDER BY cr.created_at ASC
            ");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Schedule::getPendingChangeRequests error: ' . $e->getMessage());
            return [];
        }
    }

    public function getChangeRequestById($id) {
        if (!$this->pdo) return null;
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM schedule_change_requests WHERE id = ?");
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
            if ($approve && $request['changes_json']) {
                $changes = json_decode($request['changes_json'], true) ?: [];
                if (!empty($changes)) {
                    $approvalNote = ($request['request_type'] ?? '') === 'extension' && !empty($request['reason'])
                        ? 'Approved extension: ' . $request['reason']
                        : 'Approved via change request #' . $id;
                    if (!$this->update($request['schedule_id'], $changes, $reviewerId, $approvalNote)) {
                        return false;
                    }
                }
            }

            $status = $approve ? 'approved' : 'rejected';
            $stmt = $this->pdo->prepare("
                UPDATE schedule_change_requests
                SET status = ?, reviewed_by = ?, reviewed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$status, $reviewerId, $id]);
            return true;
        } catch (Throwable $e) {
            error_log('Schedule::reviewChangeRequest error: ' . $e->getMessage());
            return false;
        }
    }
}
