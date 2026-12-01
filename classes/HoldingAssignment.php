<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Chapel.php';
require_once __DIR__ . '/Schedule.php';
require_once __DIR__ . '/BillingService.php';
require_once __DIR__ . '/Notification.php';
require_once __DIR__ . '/Activity.php';

/**
 * Holding room: a family waits in a temporary room (chapels.room_type = 'holding') for a chapel.
 *
 *   all_full            → every chapel is taken; they wait for the chapel that frees first.
 *   preferred_occupied  → they want one chapel that is taken, even though others are free.
 *
 * Each assignment waits on one booking (blocking_schedule_id). The family moves at that booking's
 * end + HOLDING_CLEANING_BUFFER_MINUTES (expected_transfer_at).
 *
 * Status: holding → confirmed (blocking end finalized; their own schedules row created on the target
 * chapel) → transferred (staff moved the body). holding/confirmed → cancelled.
 *
 * Wake-end lock: once a family waits on a booking and that booking ends within WAKE_END_LOCK_HOURS,
 * its end is finalized (schedules.end_finalized) and it can't be extended (Admin override with a reason
 * excepted). Bookings nobody waits on are never locked. runFinalizer() applies the lock and confirms.
 *
 * Methods that write expect the caller's transaction when there is one, like BillingService.
 */
class HoldingAssignment {
    const LOCKED_MESSAGE = 'Dili na ma-extend: naay pamilya nga naghulat ug finalized na ang wake end.';
    const ACTIVE = ['holding', 'confirmed'];

    /** @var PDO */
    private $pdo;
    private $staffId;

    public function __construct(PDO $pdo = null, $staffId = null) {
        $this->pdo = $pdo ?: Database::getInstance()->getConnection();
        $this->staffId = $staffId !== null ? (int)$staffId : (isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
    }

    public static function bufferSeconds() { return max(0, (int)HOLDING_CLEANING_BUFFER_MINUTES) * 60; }
    public static function maxSeconds() { return max(1, (int)HOLDING_MAX_HOURS) * 3600; }
    public static function lockSeconds() { return max(0, (int)WAKE_END_LOCK_HOURS) * 3600; }

    private static function fmt($ts) { return date('Y-m-d H:i:s', $ts); }
    private static function label($datetime) { return date('M j, g:i A', strtotime($datetime)); }

    /** Run $fn in the caller's transaction, or in our own. */
    private function tx(callable $fn) {
        if ($this->pdo->inTransaction()) return $fn();
        $this->pdo->beginTransaction();
        try {
            $result = $fn();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    // ── Reads ────────────────────────────────────────────────────────────

    public function get($id, $lock = false) {
        $stmt = $this->pdo->prepare('SELECT * FROM holding_assignments WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([(int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** The registry record's active hold (holding/confirmed), or null. */
    public function activeForRegistry($registryId, $lock = false) {
        $stmt = $this->pdo->prepare("SELECT * FROM holding_assignments WHERE registry_id = ? AND status IN ('holding', 'confirmed')
                                     ORDER BY id DESC LIMIT 1" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([(int)$registryId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Families waiting on this booking (holding/confirmed). */
    public function waitingFor($scheduleId, $lock = false) {
        $stmt = $this->pdo->prepare("SELECT * FROM holding_assignments WHERE blocking_schedule_id = ? AND status IN ('holding', 'confirmed')
                                     ORDER BY id" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([(int)$scheduleId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Every active hold with names, for the chapel monitor and api/holding.php?action=list. */
    public function listActive() {
        return $this->pdo->query("
            SELECT ha.*, hr.name AS holding_room_name, pc.name AS preferred_chapel_name, tc.name AS target_chapel_name,
                   bs.scheduled_end AS blocking_end, bs.end_finalized AS blocking_end_finalized,
                   COALESCE(NULLIF(r.family_name, ''), NULLIF(dr.informant_name, ''), bs.client_name) AS family_name,
                   TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name, NULLIF(dr.suffix, ''))) AS deceased_name,
                   ts.scheduled_start AS target_start, ts.scheduled_end AS target_end
            FROM holding_assignments ha
            LEFT JOIN chapels hr ON hr.id = ha.holding_room_id
            LEFT JOIN chapels pc ON pc.id = ha.preferred_chapel_id
            LEFT JOIN chapels tc ON tc.id = ha.target_chapel_id
            LEFT JOIN schedules bs ON bs.id = ha.blocking_schedule_id
            LEFT JOIN schedules ts ON ts.id = ha.target_schedule_id
            LEFT JOIN deceased_registry dr ON dr.id = ha.registry_id
            LEFT JOIN reservations r ON r.id = ha.reservation_id
            WHERE ha.status IN ('holding', 'confirmed')
            ORDER BY ha.expected_transfer_at ASC, ha.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Holding rooms that can take a family now (active, nobody in them). */
    public function freeHoldingRooms($lock = false) {
        $rooms = $this->pdo->query("SELECT id, name, room_status FROM chapels
                                    WHERE room_type = 'holding' ORDER BY name" . ($lock ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_ASSOC);
        $busy = array_map('intval', $this->pdo->query("SELECT holding_room_id FROM holding_assignments
                                                       WHERE status IN ('holding', 'confirmed')")->fetchAll(PDO::FETCH_COLUMN));
        return array_values(array_filter($rooms, static function ($room) use ($busy) {
            return strtolower((string)$room['room_status']) === 'active' && !in_array((int)$room['id'], $busy, true);
        }));
    }

    // ── Placement: the hold option ───────────────────────────────────────

    /**
     * What waiting in holding would look like for a wake of $seconds wanted from $start.
     * $preferredId null = any chapel (the one that frees first). Returns:
     *   feasible, message, target_chapel_id/name, blocking (schedule id, family, end, final), transfer_at,
     *   wait_hours, exceeds_max, lock_needed, lock_warning, holding_room (id/name or null).
     */
    public function holdOption($preferredId, $start, $seconds, $registryId = 0, $reservationId = 0) {
        $chapel = new Chapel();
        $startTs = strtotime($start);
        $candidates = [];
        if ($preferredId) {
            $candidates[] = (int)$preferredId;
        } else {
            $rooms = $this->pdo->query('SELECT id, room_status, room_type FROM chapels')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rooms as $room) if (Chapel::isRoomBookable($room)) $candidates[] = (int)$room['id'];
        }

        $best = null;
        $lastProblem = 'No chapel can take this family after its current booking.';
        foreach ($candidates as $chapelId) {
            $option = $this->optionForChapel($chapel, $chapelId, $startTs, (int)$seconds, (int)$registryId, (int)$reservationId);
            if (!$option['feasible']) { $lastProblem = $option['message']; continue; }
            if (!$best || $option['transfer_ts'] < $best['transfer_ts']) $best = $option;
        }
        $rooms = $this->freeHoldingRooms();
        $holdingRoom = $rooms ? ['id' => (int)$rooms[0]['id'], 'name' => $rooms[0]['name']] : null;
        if (!$best) {
            return ['feasible' => false, 'message' => $lastProblem, 'holding_room' => $holdingRoom];
        }
        unset($best['transfer_ts']);
        if (!$holdingRoom) {
            $best['feasible'] = false;
            $best['message'] = 'Walay bakanteng holding room karon — all holding rooms are in use. Wait for one to free up or book another chapel.';
        } elseif ($best['exceeds_max']) {
            $best['feasible'] = false;
            $best['message'] = sprintf('The wait would be about %s hours, longer than the %d-hour holding limit.', $best['wait_hours'], (int)HOLDING_MAX_HOURS);
        }
        return $best + ['holding_room' => $holdingRoom];
    }

    /** Hold option for one target chapel: the booking in the way, and whether the chapel is free after it. */
    private function optionForChapel(Chapel $chapel, $chapelId, $startTs, $seconds, $registryId, $reservationId) {
        $nameStmt = $this->pdo->prepare('SELECT name FROM chapels WHERE id = ?');
        $nameStmt->execute([$chapelId]);
        $chapelName = (string)$nameStmt->fetchColumn();
        $excl = ['exclude_registry_id' => $registryId, 'exclude_reservation_id' => $reservationId];
        $conflicts = $chapel->findConflicts($chapelId, self::fmt($startTs), self::fmt($startTs + $seconds), $excl);
        if (!$conflicts) {
            return ['feasible' => false, 'message' => "{$chapelName} is free — book it directly."];
        }
        usort($conflicts, static function ($a, $b) { return strcmp((string)$a['start_at'], (string)$b['start_at']); });
        $blocking = $conflicts[0];
        if (($blocking['source'] ?? '') === 'holding') {
            return ['feasible' => false, 'message' => "Another family is already waiting in holding for {$chapelName}."];
        }
        if (empty($blocking['schedule_id'])) {
            return ['feasible' => false, 'message' => "{$chapelName} is held by a Chapel Only wake without a schedule; holding can't wait on it."];
        }
        $schedStmt = $this->pdo->prepare('SELECT id, scheduled_end, end_finalized, client_name FROM schedules WHERE id = ?');
        $schedStmt->execute([(int)$blocking['schedule_id']]);
        $blockingRow = $schedStmt->fetch(PDO::FETCH_ASSOC);
        $transferTs = strtotime($blockingRow['scheduled_end']) + self::bufferSeconds();
        $transferTs = max($transferTs, $startTs);
        // The chapel must then be free for the family's whole wake (no other booking, and no other family
        // already waiting for that slot). The current wake ends before the transfer, so it doesn't count.
        $after = $chapel->findConflicts($chapelId, self::fmt($transferTs), self::fmt($transferTs + $seconds), $excl);
        if ($after) {
            return ['feasible' => false, 'message' => ($after[0]['source'] ?? '') === 'holding'
                ? "Another family is already waiting in holding for {$chapelName}."
                : "{$chapelName} has another booking right after the current wake, so holding for it won't work."];
        }
        $final = (int)$blockingRow['end_finalized'] === 1;
        $lockNeeded = !$final && strtotime($blockingRow['scheduled_end']) - time() <= self::lockSeconds();
        $waitSeconds = max(0, $transferTs - $startTs);
        return [
            'feasible' => true,
            'message' => null,
            'target_chapel_id' => (int)$chapelId,
            'target_chapel_name' => $chapelName,
            'blocking' => [
                'schedule_id' => (int)$blockingRow['id'],
                'family_name' => $blocking['family_name'] ?: $blockingRow['client_name'],
                'scheduled_end' => $blockingRow['scheduled_end'],
                'end_label' => self::label($blockingRow['scheduled_end']),
                'final' => $final,
            ],
            'transfer_at' => self::fmt($transferTs),
            'transfer_label' => self::label(self::fmt($transferTs)),
            'transfer_ts' => $transferTs,
            'wait_hours' => round($waitSeconds / 3600, 1),
            'exceeds_max' => $waitSeconds > self::maxSeconds(),
            'lock_needed' => $lockNeeded,
            'lock_warning' => $lockNeeded
                ? sprintf('Kung i-hold ninyo ang %s, ma-lock na ang end sa kasamtangang pamilya (%s) ug dili na sila maka-extend.',
                    $chapelName, self::label($blockingRow['scheduled_end']))
                : null,
        ];
    }

    // ── Create ───────────────────────────────────────────────────────────

    /**
     * Put a registry record's family in holding. Runs in the caller's transaction (the registry save).
     * $p: registry_id, reservation_id, preferred_chapel_id (0 = any), start, seconds, confirm_lock.
     * Throws ChapelBookingException (shown to staff); code 428 = the lock warning must be confirmed first.
     * Returns the assignment row (an existing active hold for the record is returned unchanged).
     */
    public function create(array $p) {
        return $this->tx(function () use ($p) {
            $registryId = (int)$p['registry_id'];
            $reservationId = (int)($p['reservation_id'] ?? 0);
            $preferredId = (int)($p['preferred_chapel_id'] ?? 0);
            $start = (string)$p['start'];
            $seconds = (int)$p['seconds'];
            if ($registryId < 1 || $seconds < 1 || strtotime($start) === false) throw new InvalidArgumentException('Invalid holding request.');

            $this->pdo->prepare('SELECT id FROM deceased_registry WHERE id = ? FOR UPDATE')->execute([$registryId]);
            $existing = $this->activeForRegistry($registryId, true);
            if ($existing) return $existing;

            $chapel = new Chapel();
            $end = self::fmt(strtotime($start) + $seconds);
            $free = $chapel->getAvailable($start, $end, $reservationId, $registryId);
            $freeIds = array_map('intval', array_column($free, 'id'));
            if ($preferredId && in_array($preferredId, $freeIds, true)) {
                throw new ChapelBookingException('That chapel is free for these dates — book it directly instead of holding.');
            }
            if (!$preferredId && $free) {
                throw new ChapelBookingException('A chapel is free for these dates — book it directly instead of holding.');
            }
            $reason = $preferredId && $free ? 'preferred_occupied' : 'all_full';

            $holdingRooms = $this->freeHoldingRooms(true); // locks the holding rooms
            $option = $this->holdOption($preferredId ?: null, $start, $seconds, $registryId, $reservationId);
            if (empty($option['feasible'])) throw new ChapelBookingException($option['message'] ?: 'Holding is not possible right now.');
            if (!$holdingRooms) throw new ChapelBookingException('Walay bakanteng holding room karon — all holding rooms are in use.');

            // Lock the booking we wait on; re-read its end under the lock.
            $blockingId = (int)$option['blocking']['schedule_id'];
            $lockStmt = $this->pdo->prepare('SELECT id, scheduled_end, end_finalized FROM schedules WHERE id = ? FOR UPDATE');
            $lockStmt->execute([$blockingId]);
            $blocking = $lockStmt->fetch(PDO::FETCH_ASSOC);
            if (!$blocking || $blocking['scheduled_end'] !== $option['blocking']['scheduled_end']) {
                throw new ChapelBookingException('The current booking on that chapel just changed. Check the options again.');
            }
            if ($option['lock_needed'] && empty($p['confirm_lock'])) {
                throw new ChapelBookingException($option['lock_warning'], 428);
            }

            $this->pdo->prepare("
                INSERT INTO holding_assignments
                    (registry_id, reservation_id, holding_room_id, preferred_chapel_id, target_chapel_id, reason,
                     blocking_schedule_id, hold_start, expected_transfer_at, duration_minutes, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'holding', ?)
            ")->execute([$registryId, $reservationId ?: null, (int)$holdingRooms[0]['id'], $preferredId ?: null,
                         (int)$option['target_chapel_id'], $reason, $blockingId, $start, $option['transfer_at'],
                         (int)ceil($seconds / 60), $this->staffId]);
            $id = (int)$this->pdo->lastInsertId();
            $this->updateRegistryWindow($registryId, (int)$option['target_chapel_id'], $option['transfer_at'],
                self::fmt(strtotime($option['transfer_at']) + $seconds));

            $family = $this->familyName($registryId, $reservationId);
            $this->notify($reservationId, 'Family in holding: ' . $family, sprintf('%s waits in %s for %s (expected transfer %s, %s).',
                $family, $holdingRooms[0]['name'], $option['target_chapel_name'], $option['transfer_label'],
                $option['blocking']['final'] ? 'FINAL' : 'TENTATIVE'));
            $this->log("Placed {$family} in holding ({$holdingRooms[0]['name']}) for {$option['target_chapel_name']} — hold #{$id}");

            // The booking ends within the lock window: lock it now and confirm the family's chapel.
            if ($option['lock_needed'] || $option['blocking']['final']) {
                $this->finalizeSchedule($blockingId);
                $this->confirm($id);
            }
            return $this->get($id);
        });
    }

    // ── Confirm / transfer / cancel / switch ─────────────────────────────

    /**
     * The booking we wait on is final: create the family's schedules row on the target chapel at its end
     * + buffer and mark the hold confirmed. Idempotent (a non-holding assignment is returned as is).
     * Returns true when it confirmed now.
     */
    public function confirm($id) {
        return $this->tx(function () use ($id) {
            $a = $this->get($id, true);
            if (!$a || $a['status'] !== 'holding' || $a['target_schedule_id']) return false;
            $stmt = $this->pdo->prepare('SELECT id, status, scheduled_end FROM schedules WHERE id = ? FOR UPDATE');
            $stmt->execute([(int)$a['blocking_schedule_id']]);
            $blocking = $stmt->fetch(PDO::FETCH_ASSOC);
            $endTs = $blocking && !in_array(strtolower((string)$blocking['status']), ['cancelled', 'canceled'], true)
                ? strtotime($blocking['scheduled_end']) : time();
            // Never schedule the move in the past.
            $transferTs = max($endTs + self::bufferSeconds(), (int)ceil(time() / 60) * 60);
            $start = self::fmt($transferTs);
            $end = self::fmt($transferTs + (int)$a['duration_minutes'] * 60);

            $schedule = new Schedule();
            try {
                $result = $schedule->syncChapelBooking((int)$a['reservation_id'], (int)$a['target_chapel_id'], $start, $end,
                    $this->familyName((int)$a['registry_id'], (int)$a['reservation_id']), (int)$this->staffId, true,
                    $a['reservation_id'] ? 0 : (int)$a['registry_id']);
            } catch (ChapelBookingException $e) {
                $this->notify((int)$a['reservation_id'], 'Holding not confirmed', 'Could not book the chapel for hold #' . (int)$a['id'] . ': ' . $e->getMessage());
                return false;
            }
            $this->pdo->prepare("UPDATE holding_assignments SET status = 'confirmed', target_schedule_id = ?, expected_transfer_at = ? WHERE id = ?")
                ->execute([(int)$result['schedule_id'], $start, (int)$a['id']]);
            $this->updateRegistryWindow((int)$a['registry_id'], (int)$a['target_chapel_id'], $start, $end);
            (new BillingService($this->pdo, $this->staffId))->syncRegistryCharges((int)$a['registry_id']);

            $family = $this->familyName((int)$a['registry_id'], (int)$a['reservation_id']);
            $chapelName = $this->chapelName((int)$a['target_chapel_id']);
            $this->notify((int)$a['reservation_id'], 'Holding confirmed: ' . $chapelName,
                sprintf('Confirmed na ang %s para sa pamilya %s, transfer %s.', $chapelName, $family, self::label($start)));
            $this->log("Confirmed {$chapelName} for {$family} (hold #{$a['id']}), transfer {$start}");
            return true;
        });
    }

    /** Staff confirm the body was moved: the family is checked in to its chapel and holding time is billed. */
    public function markTransferred($id) {
        return $this->tx(function () use ($id) {
            $a = $this->get($id, true);
            if (!$a || $a['status'] !== 'confirmed' || !$a['target_schedule_id']) {
                throw new DomainException('Only a confirmed hold (its chapel booked) can be marked transferred.');
            }
            $this->pdo->prepare("UPDATE holding_assignments SET status = 'transferred', transferred_at = NOW() WHERE id = ?")->execute([(int)$a['id']]);
            $this->pdo->prepare("UPDATE schedules SET time_in = COALESCE(time_in, NOW()) WHERE id = ? AND status IN ('pending', 'confirmed')")
                ->execute([(int)$a['target_schedule_id']]);
            $this->postHoldingCharge($a, date('Y-m-d H:i:s'));
            $this->log('Marked hold #' . (int)$a['id'] . ' transferred to ' . $this->chapelName((int)$a['target_chapel_id']));
            return true;
        });
    }

    /** Cancel a hold (holding or confirmed): frees its booked chapel (if not yet checked in) and the wake-end lock. */
    public function cancel($id, $reason = null) {
        return $this->tx(function () use ($id, $reason) {
            $a = $this->get($id, true);
            if (!$a || !in_array($a['status'], self::ACTIVE, true)) throw new DomainException('This hold is no longer active.');
            if ($a['target_schedule_id']) {
                $this->pdo->prepare("UPDATE schedules SET status = 'cancelled' WHERE id = ? AND time_in IS NULL AND status IN ('pending', 'confirmed')")
                    ->execute([(int)$a['target_schedule_id']]);
                (new BillingService($this->pdo, $this->staffId))->onScheduleCancelled((int)$a['target_schedule_id']);
            }
            $this->pdo->prepare("UPDATE holding_assignments SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?")
                ->execute([$reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null, (int)$a['id']]);
            $this->postHoldingCharge($a, date('Y-m-d H:i:s'));
            $this->releaseLockIfUnwaited((int)$a['blocking_schedule_id']);
            $this->log('Cancelled hold #' . (int)$a['id'] . ($reason ? ' — ' . $reason : ''));
            return true;
        });
    }

    /** The family takes a chapel that is free now instead of waiting: book it from now and move them in. */
    public function switchToChapel($id, $chapelId) {
        return $this->tx(function () use ($id, $chapelId) {
            $a = $this->get($id, true);
            if (!$a || !in_array($a['status'], self::ACTIVE, true)) throw new DomainException('This hold is no longer active.');
            $startTs = (int)ceil(time() / 60) * 60;
            $start = self::fmt($startTs);
            $end = self::fmt($startTs + (int)$a['duration_minutes'] * 60);
            // syncChapelBooking moves the confirmed booking if there is one, otherwise creates it.
            $result = (new Schedule())->syncChapelBooking((int)$a['reservation_id'], (int)$chapelId, $start, $end,
                $this->familyName((int)$a['registry_id'], (int)$a['reservation_id']), (int)$this->staffId, true,
                $a['reservation_id'] ? 0 : (int)$a['registry_id']);
            $this->pdo->prepare("UPDATE schedules SET time_in = COALESCE(time_in, NOW()) WHERE id = ?")->execute([(int)$result['schedule_id']]);
            $this->pdo->prepare("UPDATE holding_assignments SET status = 'transferred', transferred_at = NOW(), target_chapel_id = ?,
                                 target_schedule_id = ?, expected_transfer_at = ? WHERE id = ?")
                ->execute([(int)$chapelId, (int)$result['schedule_id'], $start, (int)$a['id']]);
            $this->updateRegistryWindow((int)$a['registry_id'], (int)$chapelId, $start, $end);
            (new BillingService($this->pdo, $this->staffId))->syncRegistryCharges((int)$a['registry_id']);
            $this->postHoldingCharge($a, $start);
            $this->releaseLockIfUnwaited((int)$a['blocking_schedule_id']);
            $this->log('Hold #' . (int)$a['id'] . ' switched to ' . $this->chapelName((int)$chapelId));
            return (int)$result['schedule_id'];
        });
    }

    // ── Wake-end lock ────────────────────────────────────────────────────

    /**
     * May this checked-in booking be extended? Call inside the extension transaction, after locking the
     * schedules row. Returns ['allowed', 'message', 'override'].
     */
    public function extensionRule(array $schedule, $override = false, $reason = null) {
        $waiting = $this->waitingFor((int)$schedule['id'], true);
        if (!$waiting) return ['allowed' => true, 'message' => null, 'override' => false];
        $locked = (int)($schedule['end_finalized'] ?? 0) === 1
            || strtotime($schedule['scheduled_end']) - time() <= self::lockSeconds();
        if (!$locked) return ['allowed' => true, 'message' => null, 'override' => false];
        if ($override) {
            if ($reason === null || trim((string)$reason) === '') {
                return ['allowed' => false, 'message' => 'An emergency override needs a reason.', 'override' => false];
            }
            return ['allowed' => true, 'message' => null, 'override' => true];
        }
        return ['allowed' => false, 'message' => self::LOCKED_MESSAGE, 'override' => false];
    }

    /** After an extension: waiting families move to the new end + buffer, and are notified. */
    public function afterExtension($scheduleId, $newEnd) {
        foreach ($this->waitingFor($scheduleId, true) as $a) {
            if ($a['status'] !== 'holding') continue; // confirmed ones were moved by shiftConfirmedTargets()
            $transfer = self::fmt(strtotime($newEnd) + self::bufferSeconds());
            $this->pdo->prepare('UPDATE holding_assignments SET expected_transfer_at = ? WHERE id = ?')->execute([$transfer, (int)$a['id']]);
            $this->updateRegistryWindow((int)$a['registry_id'], (int)$a['target_chapel_id'], $transfer,
                self::fmt(strtotime($transfer) + (int)$a['duration_minutes'] * 60));
            $over = strtotime($transfer) - strtotime($a['hold_start']) > self::maxSeconds();
            $this->notify((int)$a['reservation_id'], 'Holding transfer moved',
                sprintf('The wake on %s was extended. New expected transfer for %s: %s.%s',
                    $this->chapelName((int)$a['target_chapel_id']), $this->familyName((int)$a['registry_id'], (int)$a['reservation_id']),
                    self::label($transfer), $over ? ' Warning: this is past the ' . (int)HOLDING_MAX_HOURS . '-hour holding limit.' : ''));
        }
    }

    /** Admin override past the lock: move the waiting families' confirmed bookings by the same amount. */
    public function shiftConfirmedTargets($scheduleId, $deltaSeconds) {
        $chapel = new Chapel();
        foreach ($this->waitingFor($scheduleId, true) as $a) {
            if ($a['status'] !== 'confirmed' || !$a['target_schedule_id']) continue;
            $stmt = $this->pdo->prepare('SELECT * FROM schedules WHERE id = ? FOR UPDATE');
            $stmt->execute([(int)$a['target_schedule_id']]);
            $target = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$target || !empty($target['time_in'])) throw new DomainException('The waiting family is already in its chapel.');
            $start = self::fmt(strtotime($target['scheduled_start']) + $deltaSeconds);
            $end = self::fmt(strtotime($target['scheduled_end']) + $deltaSeconds);
            // The wake being extended is checked by the extension itself; any other booking is a real clash.
            $clashes = array_filter($chapel->findConflicts((int)$target['chapel_id'], $start, $end, [
                'exclude_schedule_id' => (int)$target['id'], 'exclude_registry_id' => (int)$a['registry_id'],
                'exclude_reservation_id' => (int)$a['reservation_id'],
            ]), static function ($c) use ($scheduleId) { return (int)$c['schedule_id'] !== (int)$scheduleId; });
            if ($clashes) throw new DomainException('Override refused: the waiting family\'s booking cannot move later (another booking follows).');
            $this->pdo->prepare('UPDATE schedules SET scheduled_start = ?, scheduled_end = ?, date = ? WHERE id = ?')
                ->execute([$start, $end, substr($start, 0, 10), (int)$target['id']]);
            $this->pdo->prepare('UPDATE holding_assignments SET expected_transfer_at = ? WHERE id = ?')->execute([$start, (int)$a['id']]);
            $this->updateRegistryWindow((int)$a['registry_id'], (int)$a['target_chapel_id'], $start, $end);
            $this->notify((int)$a['reservation_id'], 'Holding transfer moved (override)',
                sprintf('An Admin override extended the current wake. %s now transfers %s.',
                    $this->familyName((int)$a['registry_id'], (int)$a['reservation_id']), self::label($start)));
        }
    }

    private function finalizeSchedule($scheduleId) {
        $this->pdo->prepare('UPDATE schedules SET end_finalized = 1, end_finalized_at = COALESCE(end_finalized_at, NOW()) WHERE id = ?')
            ->execute([(int)$scheduleId]);
    }

    /** Nobody waits on this booking any more: it may be extended again. */
    private function releaseLockIfUnwaited($scheduleId) {
        if (!$scheduleId || $this->waitingFor($scheduleId, true)) return;
        $this->pdo->prepare('UPDATE schedules SET end_finalized = 0, end_finalized_at = NULL WHERE id = ? AND scheduled_end > NOW()')
            ->execute([(int)$scheduleId]);
    }

    /**
     * Finalizer (tools/finalize_wake_ends.php, cron every 15–30 min; also on each chapel monitor load).
     *  1. Lock (end_finalized) bookings that a family waits on and that end within WAKE_END_LOCK_HOURS.
     *     Bookings nobody waits on are never locked.
     *  2. Confirm every waiting hold whose booking is now final (or was cancelled): book the target chapel.
     * Idempotent: already-final bookings and confirmed holds are skipped. Returns counts.
     */
    public function runFinalizer() {
        $finalized = $this->tx(function () {
            $ids = $this->pdo->prepare("
                SELECT s.id FROM schedules s
                WHERE s.end_finalized = 0
                  AND s.scheduled_end <= DATE_ADD(NOW(), INTERVAL ? SECOND)
                  AND EXISTS (SELECT 1 FROM holding_assignments ha WHERE ha.blocking_schedule_id = s.id AND ha.status = 'holding')
                FOR UPDATE
            ");
            $ids->execute([self::lockSeconds()]);
            $ids = $ids->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $scheduleId) $this->finalizeSchedule((int)$scheduleId);
            return count($ids);
        });

        $pending = $this->pdo->query("
            SELECT ha.id FROM holding_assignments ha
            LEFT JOIN schedules s ON s.id = ha.blocking_schedule_id
            WHERE ha.status = 'holding' AND ha.target_schedule_id IS NULL
              AND (s.id IS NULL OR s.end_finalized = 1 OR LOWER(s.status) IN ('cancelled', 'canceled'))
            ORDER BY ha.id
        ")->fetchAll(PDO::FETCH_COLUMN);
        $confirmed = 0;
        foreach ($pending as $id) {
            try {
                if ($this->confirm((int)$id)) $confirmed++;
            } catch (Throwable $e) {
                error_log('Holding finalizer: hold #' . (int)$id . ' failed: ' . $e->getMessage());
            }
        }
        return ['finalized' => $finalized, 'confirmed' => $confirmed];
    }

    // ── Billing ──────────────────────────────────────────────────────────

    /** Holding-room time hold_start → $endAt, per HOLDING_RATE_MODE (free / hourly / daily). */
    private function postHoldingCharge(array $a, $endAt) {
        $mode = strtolower((string)HOLDING_RATE_MODE);
        $rate = (float)HOLDING_RATE_AMOUNT;
        if (!in_array($mode, ['hourly', 'daily'], true) || $rate <= 0) return;
        $seconds = max(0, strtotime($endAt) - strtotime($a['hold_start']));
        if ($seconds <= 0) return;
        $qty = $mode === 'hourly' ? (int)ceil($seconds / 3600) : (int)ceil($seconds / 86400);
        $billing = new BillingService($this->pdo, $this->staffId);
        $accountId = $billing->getOrCreateAccount((int)$a['reservation_id'], (int)$a['registry_id']);
        $billing->upsertItem($accountId, 'holding', (int)$a['id'], 'holding_room',
            sprintf('Holding room %s — %d %s (%s → %s)', $this->chapelName((int)$a['holding_room_id']), $qty,
                $mode === 'hourly' ? ($qty === 1 ? 'hour' : 'hours') : ($qty === 1 ? 'day' : 'days'),
                self::label($a['hold_start']), self::label($endAt)),
            $qty, $rate);
        $billing->recalculate($accountId);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** Keep the registry record's chapel and wake/start in step with where the family will actually be. */
    private function updateRegistryWindow($registryId, $chapelId, $start, $end) {
        $stmt = $this->pdo->prepare('SELECT registration_type FROM deceased_registry WHERE id = ?');
        $stmt->execute([(int)$registryId]);
        if ($stmt->fetchColumn() === 'chapel_only') {
            $this->pdo->prepare('UPDATE deceased_registry SET chapel_id = ?, chapel_start = ?, wake_start = ?, wake_end = ? WHERE id = ?')
                ->execute([(int)$chapelId, $start, $start, $end, (int)$registryId]);
        } else {
            $this->pdo->prepare('UPDATE deceased_registry SET chapel_id = ?, chapel_start = ? WHERE id = ?')
                ->execute([(int)$chapelId, $start, (int)$registryId]);
        }
    }

    private function familyName($registryId, $reservationId) {
        if ($reservationId) {
            $stmt = $this->pdo->prepare('SELECT family_name FROM reservations WHERE id = ?');
            $stmt->execute([(int)$reservationId]);
            $name = trim((string)$stmt->fetchColumn());
            if ($name !== '') return $name;
        }
        $stmt = $this->pdo->prepare("SELECT COALESCE(NULLIF(informant_name, ''), CONCAT_WS(' ', first_name, last_name)) FROM deceased_registry WHERE id = ?");
        $stmt->execute([(int)$registryId]);
        return trim((string)$stmt->fetchColumn()) ?: 'Family';
    }

    private function chapelName($chapelId) {
        $stmt = $this->pdo->prepare('SELECT name FROM chapels WHERE id = ?');
        $stmt->execute([(int)$chapelId]);
        return (string)$stmt->fetchColumn() ?: 'chapel';
    }

    private function notify($reservationId, $title, $message) {
        (new Notification())->broadcast('holding', $title, $message, $reservationId ?: null);
    }

    private function log($description) {
        try { Activity::log('schedule', $description, $this->staffId); } catch (Throwable $e) { /* skip */ }
    }
}
