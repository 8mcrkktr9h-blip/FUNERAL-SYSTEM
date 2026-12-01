<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Schedule.php';
require_once __DIR__ . '/../classes/ChapelTime.php';
require_once __DIR__ . '/../classes/Notification.php';
require_once __DIR__ . '/../classes/Activity.php';
require_once __DIR__ . '/../includes/chapel_room_schema.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';

header('Content-Type: application/json');

set_error_handler(function($errno, $errstr) {
    echo json_encode(['success' => false, 'message' => "PHP Error: $errstr"]);
    exit;
});

try {
    $db     = Database::getInstance()->getConnection();
    ensureChapelRoomSchema($db);
    $method = $_SERVER['REQUEST_METHOD'];
    $user   = new User();

    // ── GET ──────────────────────────────────────────────────────────────
    if ($method === 'GET') {
        if (!$user->isLoggedIn()) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit;
        }
        ensureChapelScheduleSchema($db);
        $date = isset($_GET['date']) ? trim($_GET['date']) : null;

        if ($date) {
            $stmt = $db->prepare("SELECT * FROM schedules WHERE date = ? ORDER BY id DESC");
            $stmt->execute([$date]);
        } else {
            $stmt = $db->query("SELECT * FROM schedules ORDER BY id DESC");
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $rows]);
        exit;
    }

    // ── POST ─────────────────────────────────────────────────────────────
    if ($method === 'POST') {
        if (!$user->isLoggedIn()) {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit;
        }

        // Accept both JSON body and FormData
        $input = [];
        $raw   = file_get_contents('php://input');
        if ($raw && ($decoded = json_decode($raw, true)) && is_array($decoded)) {
            $input = $decoded;
        } else {
            $input = $_POST;
        }

        if (!$user->validateCSRFToken($input['csrf_token'] ?? '')) {
            echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
            exit;
        }
        ensureChapelScheduleSchema($db);

        $scheduleId = !empty($input['id']) ? (int)$input['id'] : null;

        // Per-user permissions: new schedule = Add, change = Edit, cancelling = Delete.
        require_once __DIR__ . '/../includes/rbac.php';
        if (!$scheduleId) {
            requirePermission('scheduling', 'create');
        } else {
            requirePermission('scheduling', 'edit');
            if (in_array(strtolower(trim((string)($input['status'] ?? ''))), ['cancelled', 'canceled'], true)) {
                requirePermission('scheduling', 'delete');
            }
        }

        if ($scheduleId && !$user->isAdmin() && !$user->isHeadManager() && !$user->isOfficeStaff()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only Admin, Head Manager, or administrative staff may edit schedules.']);
            exit;
        }

        // ═══════════════════════════════════════════════════════════════
        // UPDATE an existing schedule (edit modal reused for editing)
        // ═══════════════════════════════════════════════════════════════
        if ($scheduleId) {
            $schedule = new Schedule();
            $existing = $schedule->getById($scheduleId);
            if (!$existing) {
                echo json_encode(['success' => false, 'message' => 'Schedule not found.']);
                exit;
            }

            $isAdmin = $user->isAdmin();
            $staffId = $_SESSION['user_id'];

            $data = [
                'chapel_id'   => !empty($input['chapel_id']) ? (int)$input['chapel_id'] : $existing['chapel_id'],
                'embalmer_id' => !empty($input['embalmer_id']) ? (int)$input['embalmer_id'] : null,
                'driver_id'   => !empty($input['driver_id']) ? (int)$input['driver_id'] : null,
                'status'      => !empty($input['status']) ? trim($input['status']) : $existing['status'],
            ];
            $startInput = trim((string)($input['scheduled_start'] ?? ''));
            $endInput = trim((string)($input['scheduled_end'] ?? ''));
            $parsedStart = $startInput !== '' ? parseChapelScheduleDateTime($startInput) : null;
            $parsedEnd = $endInput !== '' ? parseChapelScheduleDateTime($endInput) : null;
            if (($startInput !== '' && !$parsedStart) || ($endInput !== '' && !$parsedEnd)) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Enter valid schedule start and end times.']);
                exit;
            }
            $data['scheduled_start'] = $parsedStart ? $parsedStart->format('Y-m-d H:i:s') : ($existing['scheduled_start'] ?? null);
            $data['scheduled_end'] = $parsedEnd ? $parsedEnd->format('Y-m-d H:i:s') : ($existing['scheduled_end'] ?? null);
            $data['date'] = $parsedStart ? $parsedStart->format('Y-m-d') : (!empty($input['date']) ? trim($input['date']) : $existing['date']);
            if (!$data['scheduled_start'] || !$data['scheduled_end']
                || strtotime($data['scheduled_end']) <= strtotime($data['scheduled_start'])) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'The schedule end must be after its start.']);
                exit;
            }

            if (!in_array($data['status'], ['pending', 'confirmed', 'completed', 'cancelled'], true)) {
                $data['status'] = $existing['status'];
            }

            if (in_array($data['status'], ['pending', 'confirmed'], true)) {
                $roomStatusStmt = $db->prepare('SELECT room_status, room_type FROM chapels WHERE id = ?');
                $roomStatusStmt->execute([(int)$data['chapel_id']]);
                $room = $roomStatusStmt->fetch(PDO::FETCH_ASSOC);
                $roomUnavailable = !$room || !Chapel::isRoomBookable($room);
                if ($roomUnavailable) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Select an active chapel room.']);
                    exit;
                }
                $daysStmt = $db->prepare('SELECT chapel_days FROM deceased_registry WHERE reservation_id = ? LIMIT 1');
                $daysStmt->execute([(int)($existing['reservation_id'] ?? 0)]);
                $bookingDays = max(1, (int)$daysStmt->fetchColumn());
                if (!$schedule->isRoomAvailable((int)$data['chapel_id'], $data['date'], $bookingDays, $scheduleId, $data['scheduled_start'], $data['scheduled_end'])) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'This chapel room is already reserved for part of those dates.']);
                    exit;
                }
            }

            if ($data['status'] === 'completed' && !empty($existing['reservation_id'])) {
                $reservation = new Reservation();
                if (!$reservation->isBillingPaidForReservation((int)$existing['reservation_id'])) {
                    http_response_code(409);
                    echo json_encode([
                        'success' => false,
                        'message' => 'This reservation can only be marked completed after all linked billing accounts are fully paid.'
                    ]);
                    exit;
                }
            }

            $locked = $schedule->isLocked($scheduleId);

            if ($user->isOfficeStaff() || ($locked && !$isAdmin)) {
                $approvalReason = $user->isOfficeStaff()
                    ? ($user->isStaff() ? 'Staff' : 'Administrative staff') . ' schedule edits require approval'
                    : 'Requested after the 30-minute schedule editing window';
                $requestId = $schedule->createChangeRequest(
                    $scheduleId,
                    $staffId,
                    'update',
                    $data,
                    $approvalReason
                );

                if ($requestId) {
                    try {
                        $notification = new Notification();
                        $notification->notifyOptedInStaff(
                            'approval',
                            'Schedule change needs approval',
                            "A change to {$existing['client_name']}'s schedule needs Admin or Head Manager approval.",
                            null
                        );
                    } catch (Throwable $e) { /* skip */ }

                    echo json_encode([
                        'success' => true,
                        'pending_approval' => true,
                        'message' => 'Your schedule change was submitted for Admin or Head Manager approval instead of applying immediately.'
                    ]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to submit change request.']);
                }
                exit;
            }

            // Not locked, or an Admin override — apply directly
            $note = ($locked && $isAdmin) ? 'Admin override after the 30-minute editing window' : null;
            $db->beginTransaction();
            $db->prepare('SELECT id FROM chapels WHERE id = ? FOR UPDATE')->execute([(int)$data['chapel_id']]);
            if (in_array($data['status'], ['pending', 'confirmed'], true)
                && !$schedule->isRoomAvailable((int)$data['chapel_id'], $data['date'], $bookingDays, $scheduleId, $data['scheduled_start'], $data['scheduled_end'])) {
                $db->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'This chapel room is already reserved for part of those times.']);
                exit;
            }
            $ok = $schedule->update($scheduleId, $data, $staffId, $note);
            if ($ok) {
                if (!empty($existing['reservation_id']) && in_array($data['status'], ['confirmed', 'cancelled', 'completed'], true)) {
                    $db->prepare("UPDATE reservations SET status = ? WHERE id = ?")
                       ->execute([$data['status'], $existing['reservation_id']]);
                }
                $db->commit();
            } else {
                $db->rollBack();
            }

            // Keep the chapel's status in sync with the schedule's new status
            if ($ok && $data['status'] !== $existing['status'] && !empty($data['chapel_id'])) {
                try {
                    if (in_array($data['status'], ['completed', 'cancelled'], true)) {
                        // Free the chapel — but only if no other schedule for it is still active
                        $checkStmt = $db->prepare("
                            SELECT COUNT(*) FROM schedules
                            WHERE chapel_id = ? AND id != ? AND status IN ('pending','confirmed')
                        ");
                        $checkStmt->execute([$data['chapel_id'], $scheduleId]);
                        if ((int)$checkStmt->fetchColumn() === 0) {
                            $db->prepare("UPDATE chapels SET status = 'available' WHERE id = ?")
                               ->execute([$data['chapel_id']]);
                        }
                    } elseif ($data['status'] === 'confirmed') {
                        $db->prepare("UPDATE chapels SET status = 'booked' WHERE id = ?")
                           ->execute([$data['chapel_id']]);
                    }
                } catch (Throwable $e) { /* skip */ }
            }

            echo json_encode(['success' => (bool)$ok, 'message' => $ok ? 'Schedule updated successfully.' : ($schedule->lastError ?: 'Failed to update schedule.')]);
            exit;
        }

        // ═══════════════════════════════════════════════════════════════
        // CREATE a new schedule
        // ═══════════════════════════════════════════════════════════════
        $reservation_id = !empty($input['reservation_id']) ? (int)$input['reservation_id'] : null;
        $chapel_id      = isset($input['chapel_id'])      ? (int)$input['chapel_id']      : null;
        $embalmer_id    = !empty($input['embalmer_id'])   ? (int)$input['embalmer_id']    : null;
        $driver_id      = !empty($input['driver_id'])     ? (int)$input['driver_id']      : null;
        $role           = isset($input['role'])           ? trim($input['role'])           : '';
        $date           = isset($input['date'])           ? trim($input['date'])           : date('Y-m-d');
        $client_name    = isset($input['client_name'])    ? trim($input['client_name'])    : '';

        // Validate required
        if (!$chapel_id || !$date || (!$reservation_id && $client_name === '')) {
            echo json_encode(['success' => false, 'message' => 'Client, chapel, and date are required.']);
            exit;
        }
        if (!$reservation_id && mb_strlen($client_name) > 255) {
            echo json_encode(['success' => false, 'message' => 'Client name is too long.']);
            exit;
        }

        // Registered chapel clients must have actually availed a room.
        // Fetch the reservation directly so the schedule cannot be created with
        // a manually typed/unrelated client name or date.
        if ($reservation_id) {
        $resStmt = $db->prepare("
            SELECT id, family_name, deceased_name, reservation_date, reservation_time, status
            FROM reservations
            WHERE id = ?
            LIMIT 1
        ");
        $resStmt->execute([$reservation_id]);
        $reservationRow = $resStmt->fetch(PDO::FETCH_ASSOC);

        if (!$reservationRow) {
            echo json_encode(['success' => false, 'message' => 'Selected reservation was not found.']);
            exit;
        }

        if (in_array(strtolower((string)($reservationRow['status'] ?? '')), ['cancelled','canceled','deleted'], true)) {
            echo json_encode(['success' => false, 'message' => 'Cancelled reservations cannot be scheduled.']);
            exit;
        }

        // Prevent the same reservation from being scheduled more than once.
        $dupStmt = $db->prepare("SELECT id FROM schedules WHERE reservation_id = ? LIMIT 1");
        $dupStmt->execute([$reservation_id]);
        if ($dupStmt->fetchColumn()) {
            echo json_encode(['success' => false, 'message' => 'This reservation is already linked to a schedule.']);
            exit;
        }

        // Confirm chapel was actually selected in deceased registration.
        $chapelRegistration = $db->prepare("SELECT chapel_id FROM deceased_registry
            WHERE reservation_id = ? AND service_scope = 'chapel' AND chapel_id IS NOT NULL
            ORDER BY id DESC LIMIT 1");
        $chapelRegistration->execute([$reservation_id]);
        $registeredChapelId = (int)$chapelRegistration->fetchColumn();
        if (!$registeredChapelId) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'This reservation did not avail chapel accommodation.']);
            exit;
        }
        if ($registeredChapelId !== $chapel_id) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Select the chapel chosen during registration.']);
            exit;
        }
        $client_name = trim($reservationRow['family_name'] ?? '');
        // Keep the date selected in Scheduling; reservation date may be historical.
        } // Manual entries have no linked reservation; preserve the entered name and date.

        $roomStatusStmt = $db->prepare("SELECT room_status, room_type FROM chapels WHERE id = ?");
        $roomStatusStmt->execute([$chapel_id]);
        $room = $roomStatusStmt->fetch(PDO::FETCH_ASSOC);
        if (!$room || !Chapel::isRoomBookable($room)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Select an active chapel room.']);
            exit;
        }
        $bookingDays = 1;
        if ($reservation_id) {
            $daysStmt = $db->prepare('SELECT chapel_days FROM deceased_registry WHERE reservation_id = ? LIMIT 1');
            $daysStmt->execute([$reservation_id]);
            $bookingDays = max(1, (int)$daysStmt->fetchColumn());
        }
        $startInput = trim((string)($input['scheduled_start'] ?? ''));
        $endInput = trim((string)($input['scheduled_end'] ?? ''));
        $parsedStart = $startInput !== '' ? parseChapelScheduleDateTime($startInput) : null;
        $parsedEnd = $endInput !== '' ? parseChapelScheduleDateTime($endInput) : null;
        if (($startInput !== '' && !$parsedStart) || ($endInput !== '' && !$parsedEnd)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Enter valid schedule start and end times.']);
            exit;
        }
        if (!$parsedStart) {
            $dateCheck = DateTime::createFromFormat('!Y-m-d', $date);
            $dateErrors = DateTime::getLastErrors();
            if (!$dateCheck || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count']))
                || $dateCheck->format('Y-m-d') !== $date) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Enter a valid schedule date.']);
                exit;
            }
            $startTime = $reservation_id && !empty($reservationRow['reservation_time'])
                ? $reservationRow['reservation_time']
                : '09:00';
            $parsedStart = DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . $startTime);
        }
        if (!$parsedStart) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Enter a valid schedule date and start time.']);
            exit;
        }
        if (!$parsedEnd) {
            // N × 24-hour blocks from the start (ChapelTime), not calendar days.
            $parsedEnd = DateTime::createFromImmutable(ChapelTime::endFromBlocks($parsedStart->format('Y-m-d H:i:s'), $bookingDays));
        }
        if ($parsedEnd <= $parsedStart) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'The schedule end must be after its start.']);
            exit;
        }
        $date = $parsedStart->format('Y-m-d');
        $scheduledStart = $parsedStart->format('Y-m-d H:i:s');
        $scheduledEnd = $parsedEnd->format('Y-m-d H:i:s');

        $schedule = new Schedule();
        $db->beginTransaction();
        $roomLock = $db->prepare('SELECT id, room_status, room_type FROM chapels WHERE id = ? FOR UPDATE');
        $roomLock->execute([$chapel_id]);
        $lockedRoom = $roomLock->fetch(PDO::FETCH_ASSOC);
        if (!$lockedRoom || !Chapel::isRoomBookable($lockedRoom)) {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Select an active chapel room.']);
            exit;
        }
        if ($reservation_id) {
            $duplicateLock = $db->prepare('SELECT id FROM schedules WHERE reservation_id = ? LIMIT 1');
            $duplicateLock->execute([$reservation_id]);
            if ($duplicateLock->fetchColumn()) {
                $db->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'This reservation is already linked to a schedule.']);
                exit;
            }
        }
        if (!$schedule->isRoomAvailable($chapel_id, $date, $bookingDays, 0, $scheduledStart, $scheduledEnd)) {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'This chapel room is already reserved for part of those times.']);
            exit;
        }

        // Insert schedule
        $stmt = $db->prepare("
            INSERT INTO schedules
                (user_id, reservation_id, chapel_id, client_name, embalmer_id, driver_id, role, date, scheduled_start, scheduled_end, status, created_at)
            VALUES
                (:user_id, :reservation_id, :chapel_id, :client_name, :embalmer_id, :driver_id, :role, :date, :scheduled_start, :scheduled_end, 'confirmed', NOW())
        ");

        $stmt->execute([
            ':user_id'        => (int)$_SESSION['user_id'],
            ':reservation_id' => $reservation_id,
            ':chapel_id'      => $chapel_id,
            ':client_name'    => $client_name,
            ':embalmer_id'    => $embalmer_id,
            ':driver_id'      => $driver_id,
            ':role'           => $role,
            ':date'           => $date,
            ':scheduled_start' => $scheduledStart,
            ':scheduled_end' => $scheduledEnd,
        ]);

        $newId = $db->lastInsertId();

        // Update the linked reservation status from pending → confirmed
        if ($reservation_id) {
            $updStmt = $db->prepare("
                UPDATE reservations
                SET status = 'confirmed', updated_at = NOW()
                WHERE id = ? AND status = 'pending'
            ");
            $updStmt->execute([$reservation_id]);
        }
        $db->commit();

        // ── Log activity ──
        try {
            $chapNameStmt = $db->prepare("SELECT name FROM chapels WHERE id = ? LIMIT 1");
            $chapNameStmt->execute([$chapel_id]);
            $chapName = $chapNameStmt->fetchColumn() ?: 'Chapel';

            $dateFormatted = date('M j, Y', strtotime($date));
            $desc = "Created new schedule for {$client_name} — {$chapName} on {$dateFormatted}";

            Activity::log('schedule', $desc, $_SESSION['user_id'] ?? null);
        } catch (Throwable $e) { /* silently skip logging */ }

        echo json_encode([
            'success' => true,
            'message' => 'Schedule created and reservation confirmed.',
            'data'    => ['id' => $newId, 'client_name' => $client_name, 'date' => $date]
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);

} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
