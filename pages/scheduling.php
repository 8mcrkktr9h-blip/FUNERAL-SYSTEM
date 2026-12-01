<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Reservation.php';
require_once __DIR__ . '/../classes/Inventory.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$reservation = new Reservation();
$inventory   = new Inventory();
$recentActivities = $reservation->getRecent(5);

require_once __DIR__ . '/../classes/Chapel.php';
require_once __DIR__ . '/../classes/Schedule.php';
require_once __DIR__ . '/../includes/chapel_room_schema.php';
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';
require_once __DIR__ . '/../includes/chapel_card.php';
require_once __DIR__ . '/../classes/BillingService.php';
require_once __DIR__ . '/../classes/ChapelTime.php';

ensureChapelRoomSchema(Database::getInstance()->getConnection());
ensureChapelScheduleSchema(Database::getInstance()->getConnection());
// Lock wake ends with a family waiting in holding and confirm their chapel (also run by cron).
require_once __DIR__ . '/../classes/HoldingAssignment.php';
try {
    (new HoldingAssignment(Database::getInstance()->getConnection()))->runFinalizer();
} catch (Throwable $e) {
    error_log('Holding finalizer (scheduling) failed: ' . $e->getMessage());
}

$chapelModel = new Chapel();
$chapels     = $chapelModel->getAll();
$calendarChapelList = array_values($chapels);

/* ROOM COLOR ASSIGNMENT — shared with api/chapel_monitor.php so live-refreshed cards keep the same dot colors. */
$roomPalette         = chapelRoomPalette($calendarChapelList);
$calendarRoomClasses = $roomPalette['classes'];
$calendarRoomColors  = $roomPalette['colors'];
$calendarRoomNames   = $roomPalette['names'];

$scheduleModel = new Schedule();
$schedules     = $scheduleModel->getToday();
$ds            = DataStore::getInstance();
$allStaff      = $ds->read('staff');
if (!is_array($allStaff)) $allStaff = [];

$allReservations = [];
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$currentYear  = isset($_GET['year'])  ? (int)$_GET['year']  : (int)date('Y');
$currentMonth = $currentMonth >= 1 && $currentMonth <= 12 ? $currentMonth : (int)date('n');
$currentYear  = $currentYear >= 2000 && $currentYear <= 2100 ? $currentYear : (int)date('Y');
$daysInMonth      = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
$firstDayOfWeek   = (int)date('w', mktime(0,0,0,$currentMonth,1,$currentYear));
$lastDow          = (int)date('w', mktime(0,0,0,$currentMonth,$daysInMonth,$currentYear));
$monthName        = date('F Y', mktime(0,0,0,$currentMonth,1,$currentYear));
$prevMonth = $currentMonth == 1  ? 12 : $currentMonth - 1;
$prevYear  = $currentMonth == 1  ? $currentYear - 1 : $currentYear;
$nextMonth = $currentMonth == 12 ? 1  : $currentMonth + 1;
$nextYear  = $currentMonth == 12 ? $currentYear + 1 : $currentYear;
$prevDaysInMonth = cal_days_in_month(CAL_GREGORIAN, $prevMonth, $prevYear);
$calendarMonthStart = sprintf('%04d-%02d-01', $currentYear, $currentMonth);
$calendarMonthEnd   = date('Y-m-d', strtotime($calendarMonthStart . ' +1 month'));
$today = date('Y-m-d');

try {
    require_once __DIR__ . '/../config/database.php';
    $dbConn = Database::getInstance()->getConnection();
    $stmt = $dbConn->prepare("
        SELECT s.id, s.date AS calendar_date, s.chapel_id, s.client_name,
               s.scheduled_start, s.scheduled_end, s.status AS schedule_status,
               s.status, COALESCE(NULLIF(r.family_name, ''), NULLIF(s.client_name, ''), NULLIF(dr.informant_name, '')) AS family_name,
               s.reservation_id, r.reservation_time, r.status AS reservation_status,
               ch.name AS chapel_name,
               st.name AS service_name,
               s.time_in, s.is_extended,
               (SELECT COUNT(*) FROM chapel_schedule_extensions ex WHERE ex.schedule_id = s.id) AS extension_count,
               (SELECT MAX(ex.created_at) FROM chapel_schedule_extensions ex WHERE ex.schedule_id = s.id) AS last_extension_at,
               TRIM(CONCAT_WS(' ',
                   dr.first_name,
                   NULLIF(dr.middle_name, ''),
                   dr.last_name,
                   NULLIF(dr.suffix, '')
               )) AS deceased_name
        FROM schedules s
        LEFT JOIN reservations r ON r.id = s.reservation_id
        LEFT JOIN chapels ch ON ch.id = s.chapel_id
        LEFT JOIN service_types st ON st.id = r.service_type_id
        LEFT JOIN deceased_registry dr ON dr.id = COALESCE(s.registry_id,
            (SELECT MAX(d2.id) FROM deceased_registry d2 WHERE d2.reservation_id = s.reservation_id))
        WHERE (
            COALESCE(s.scheduled_start, TIMESTAMP(s.date, '00:00:00')) < ?
            AND COALESCE(s.scheduled_end, DATE_ADD(TIMESTAMP(s.date, '00:00:00'), INTERVAL 1 DAY)) > ?
        ) OR s.date = ?
        ORDER BY s.date ASC, s.scheduled_start ASC
    ");
    $stmt->execute([$calendarMonthEnd, $calendarMonthStart, $today]);
    $allReservations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Only schedules belong on the calendar; never fall back to raw reservations.
    error_log('Scheduling calendar query failed: ' . $e->getMessage());
    $allReservations = [];
}

$allSchedules = $ds->read('schedules');
$allInventory = $ds->read('inventory_items');

$totalChapels = is_array($chapels) ? count($chapels) : 0;
$availableChapels = 0;
$availableNames   = [];
foreach ($chapels as $c) {
    if (!empty($c['is_holding'])) continue; // holding rooms are not chapels
    if (strtolower($c['status'] ?? '') === 'available') {
        $availableChapels++;
        $availableNames[] = $c['name'];
    }
}

/* Build calendar occupancy dates */
$resByDate = [];
$calendarTimezone = new DateTimeZone('Asia/Manila');
$monthStartDate = new DateTimeImmutable($calendarMonthStart, $calendarTimezone);
$monthEndDate   = new DateTimeImmutable($calendarMonthEnd, $calendarTimezone);

foreach ($allReservations as $r) {
    $scheduleStatus    = strtolower((string)($r['schedule_status'] ?? $r['status'] ?? 'confirmed'));
    $reservationStatus = strtolower((string)($r['reservation_status'] ?? ''));
    if (in_array($scheduleStatus, ['cancelled', 'canceled', 'deleted'], true)
        || in_array($reservationStatus, ['cancelled', 'canceled', 'deleted'], true)) continue;

    $legacyDate = $r['calendar_date'] ?? $r['reservation_date'] ?? $r['date'] ?? '';
    $startValue = $r['scheduled_start'] ?? ($legacyDate . ' 00:00:00');
    try {
        $intervalStart = new DateTimeImmutable((string)$startValue, $calendarTimezone);
        $intervalEnd = !empty($r['scheduled_end'])
            ? new DateTimeImmutable((string)$r['scheduled_end'], $calendarTimezone)
            : $intervalStart->modify('+1 day');
    } catch (Throwable $e) {
        continue;
    }
    if ($intervalEnd <= $intervalStart) continue;

    $endDay = $intervalEnd->format('H:i:s') === '00:00:00'
        ? $intervalEnd->modify('-1 day')
        : $intervalEnd;

    $cursor = $intervalStart->setTime(0, 0);
    while ($cursor < $intervalEnd && $cursor < $monthEndDate) {
        if ($cursor >= $monthStartDate) {
            $dayKey = $cursor->format('Y-m-d');
            $isStart = $cursor->format('Y-m-d') === $intervalStart->format('Y-m-d');
            $isCheckout = $cursor->format('Y-m-d') === $endDay->format('Y-m-d');
            $r['__day_state'] = $isStart && $isCheckout ? 'single'
                              : ($isStart ? 'start'
                              : ($isCheckout ? 'checkout' : 'continue'));
            $resByDate[$dayKey][] = $r;
        }
        $cursor = $cursor->modify('+1 day');
    }
}

$todaySchedule = [];
foreach ($allReservations as $r) {
    if (($r['calendar_date'] ?? $r['reservation_date'] ?? $r['date'] ?? '') === $today) {
        $todaySchedule[] = $r;
    }
}

/* ─────────────────────────────────────────────────────────────────────
   ALL SCHEDULES — fetch + classify into Active vs History.
   ───────────────────────────────────────────────────────────────────── */
$allSchedulesFull = [];
try {
    $stmtSched = $dbConn->query("
        SELECT s.*,
               -- Family: reservation → the booking's client name → the registry informant (walk-in Chapel Only).
               COALESCE(NULLIF(r.family_name, ''), NULLIF(s.client_name, ''), NULLIF(dr.informant_name, '')) AS family_name,
               r.reservation_date, r.reservation_time,
               r.status AS res_status,
               st.name AS service_name,
               ch.name AS chapel_name,
               emb.username AS embalmer_name,
               drv.username AS driver_name,
               NULLIF(TRIM(CONCAT_WS(' ',
                   dr.first_name,
                   NULLIF(dr.middle_name, ''),
                   dr.last_name,
                   NULLIF(dr.suffix, '')
               )), '') AS deceased_name
        FROM schedules s
        LEFT JOIN reservations r ON r.id = s.reservation_id
        LEFT JOIN service_types st ON st.id = r.service_type_id
        LEFT JOIN chapels ch ON ch.id = s.chapel_id
        LEFT JOIN staff emb ON emb.id = s.embalmer_id
        LEFT JOIN staff drv ON drv.id = s.driver_id
        -- The booking's registry record: linked directly (walk-in) or the reservation's latest record.
        LEFT JOIN deceased_registry dr ON dr.id = COALESCE(s.registry_id,
            (SELECT MAX(d2.id) FROM deceased_registry d2 WHERE d2.reservation_id = s.reservation_id))
        ORDER BY s.date DESC, s.id DESC
    ");
    $allSchedulesFull = $stmtSched->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $allSchedulesFull = [];
}

// Classify each record into 'active' | 'history' with flags.
$nowTs = time();
foreach ($allSchedulesFull as &$sc) {
    $scStatus     = strtolower((string)($sc['status'] ?? $sc['res_status'] ?? 'pending'));
    $resStatus    = strtolower((string)($sc['res_status'] ?? ''));
    $hasCheckin   = !empty($sc['time_in']);
    $cancelled    = in_array($scStatus, ['cancelled','canceled','deleted'], true)
                 || in_array($resStatus, ['cancelled','canceled','deleted'], true);
    $wakeEnded    = !empty($sc['scheduled_end']) && strtotime($sc['scheduled_end']) <= $nowTs;

    // Active / History follow check-in and the wake end (scheduled_end), not the status field:
    //   wake end passed      → History ("Ended")
    //   checked in           → Active  ("In chapel")
    //   not checked in       → Active  ("Not checked in")
    if ($wakeEnded) {
        $sc['__bucket'] = 'history';
        $sc['__stage'] = $cancelled && !$hasCheckin ? 'cancelled' : 'ended';
    } elseif ($hasCheckin) {
        $sc['__bucket'] = 'active';
        $sc['__stage'] = 'in_chapel';
    } elseif ($cancelled) {
        $sc['__bucket'] = 'history';
        $sc['__stage'] = 'cancelled';
    } else {
        $sc['__bucket'] = 'active';
        $sc['__stage'] = 'not_checked_in';
    }
    $sc['__final_status'] = $sc['__stage'];
    $sc['__has_checkin']  = $hasCheckin;
    $sc['__schedule_status'] = $scStatus;
}
unset($sc);

// Billing chip per reservation for the All schedules table (one query).
$scheduleBillingChips = (new BillingService(Database::getInstance()->getConnection()))->chipsByReservation();

$activeScheduleCount  = 0;
$historyScheduleCount = 0;
foreach ($allSchedulesFull as $row) {
    if ($row['__bucket'] === 'active')  $activeScheduleCount++;
    else                                $historyScheduleCount++;
}

$isAdmin   = $user->isAdmin();
$csrfToken = $user->generateCSRFToken();
$currentPage = 'scheduling';
include __DIR__ . '/../includes/header.php';

$pendingScheduleRequests = ($isAdmin || $user->isHeadManager())
    ? $scheduleModel->getPendingChangeRequests()
    : [];
?>
<meta name="csrf-token" content="<?php echo $csrfToken; ?>">
<script>
window.IS_ADMIN = <?php echo $isAdmin ? 'true' : 'false'; ?>;
window.CAN_APPROVE_SCHEDULE_CHANGES = <?php echo ($isAdmin || $user->isHeadManager()) ? 'true' : 'false'; ?>;
window.CALENDAR_ROOM_COLORS = <?php echo json_encode($calendarRoomColors); ?>;
window.CALENDAR_ROOM_NAMES  = <?php
    // Holding rooms are never booked, so they are left out of the calendar's per-day room list.
    $holdingRoomIds = array_map(static function ($c) { return (int)$c['id']; },
        array_filter($chapels, static function ($c) { return !empty($c['is_holding']); }));
    echo json_encode(array_diff_key($calendarRoomNames, array_flip($holdingRoomIds)) ?: new stdClass()); ?>;
window.CALENDAR_MONTH_START = <?php echo json_encode($calendarMonthStart); ?>;
window.CALENDAR_MONTH_END   = <?php echo json_encode($calendarMonthEnd); ?>;
</script>

<div class="dashboard-container sched-page">

    <div class="sched-page-header">
        <div class="sched-page-heading">
            <h2>Scheduling</h2>
            <p><?php echo date('l, F j, Y'); ?> · Chapel rooms and services</p>
        </div>
        <div class="sched-page-actions">
            <a href="reservations.php" class="sched-btn sched-btn-secondary btn-find-slot">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path></svg>
                Find Available Slot
            </a>
            <?php if (($user->isAdmin() || $user->isHeadManager() || $user->isOfficeStaff()) && canBtn('fleet_schedule', 'view')): ?>
            <a href="fleet_schedule.php" class="sched-btn sched-btn-secondary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 7h11v9H3z"></path><path d="M14 10h4l3 3v3h-7"></path><circle cx="7" cy="17.5" r="1.8"></circle><circle cx="17.5" cy="17.5" r="1.8"></circle></svg>
                Fleet Schedule
            </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (($isAdmin || $user->isHeadManager()) && !empty($pendingScheduleRequests)): ?>
    <div class="sched-banner">
        <span class="sched-banner-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
        </span>
        <div class="sched-banner-text">
            <strong><?php echo count($pendingScheduleRequests); ?> schedule change<?php echo count($pendingScheduleRequests) === 1 ? '' : 's'; ?> awaiting your approval</strong>
            <span>Requested after the 30-minute schedule editing window.</span>
        </div>
        <button type="button" class="sched-btn sched-btn-primary" onclick="openModal('pendingSchedApprovalsModal')">Review Requests</button>
    </div>
    <?php endif; ?>

    <div id="chapelMonitoringAlerts" class="sched-alerts" role="status" aria-live="polite" style="display:none;"></div>

    <div class="sched-layout">

        <!-- ── Calendar ─────────────────────────────────────────── -->
        <section class="sched-card calendar-card" aria-labelledby="calMonthLabel">
            <div class="cal-toolbar">
                <div class="cal-nav">
                    <a class="cal-arrow" href="?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>" aria-label="Previous month">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"></path></svg>
                    </a>
                    <a class="cal-arrow" href="?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>" aria-label="Next month">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"></path></svg>
                    </a>
                    <h3 class="cal-month-lbl" id="calMonthLabel"><?php echo $monthName; ?></h3>
                    <a class="cal-today-btn" href="?month=<?php echo (int)date('n'); ?>&year=<?php echo (int)date('Y'); ?>">Today</a>
                </div>
                <div class="cal-filters">
                    <label class="sr-only" for="calendarChapelFilter">Filter by room</label>
                    <select id="calendarChapelFilter" class="sched-select sched-select-sm" onchange="filterCalendarEvents()">
                        <option value="all">All rooms</option>
                        <?php foreach ($calendarChapelList as $calendarChapel):
                            $roomId = (int)$calendarChapel['id'];
                            $roomClass = $calendarRoomClasses[$roomId] ?? 'room-extra-1';
                        ?>
                            <option value="<?php echo $roomId; ?>" data-room-class="<?php echo htmlspecialchars($roomClass, ENT_QUOTES); ?>"><?php echo htmlspecialchars($calendarChapel['name'] ?? 'Room'); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="sr-only" for="calendarStatusFilter">Filter by status</label>
                    <select id="calendarStatusFilter" class="sched-select sched-select-sm" onchange="filterCalendarEvents()">
                        <option value="all">All statuses</option>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
            </div>

            <div class="cal-grid">
                <?php foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $d): ?>
                    <div class="cal-dow"><?php echo $d; ?></div>
                <?php endforeach; ?>

                <?php for ($i = 0; $i < $firstDayOfWeek; $i++):
                    $pd = $prevDaysInMonth - ($firstDayOfWeek - 1 - $i); ?>
                    <div class="cal-day other-month"><span class="cal-num"><?php echo $pd; ?></span></div>
                <?php endfor; ?>

                <?php for ($day = 1; $day <= $daysInMonth; $day++):
                    $ds2    = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
                    $isToday = $ds2 === $today;
                    $dayRes  = $resByDate[$ds2] ?? [];

                    $roomStates = [];
                    foreach ($dayRes as $booking) {
                        $roomId = (int)($booking['chapel_id'] ?? 0);
                        $state  = $booking['__day_state'] ?? 'continue';
                        $status = strtolower((string)($booking['schedule_status'] ?? $booking['status'] ?? 'confirmed'));
                        if (!isset($roomStates[$roomId])) {
                            $roomStates[$roomId] = ['count' => 0, 'state' => $state, 'status' => $status];
                        }
                        $roomStates[$roomId]['count']++;
                        $priority = ['single'=>4, 'checkout'=>3, 'start'=>2, 'continue'=>1];
                        if (($priority[$state] ?? 0) > ($priority[$roomStates[$roomId]['state']] ?? 0)) {
                            $roomStates[$roomId]['state'] = $state;
                        }
                    }
                    $totalOnDay = count($dayRes);
                ?>
                    <button type="button" class="cal-day<?php echo $isToday ? ' cal-today' : ''; ?>"
                            data-date="<?php echo $ds2; ?>"
                            aria-label="<?php echo date('F j, Y', strtotime($ds2)); ?> schedules">
                        <span class="cal-num"><?php echo $day; ?></span>
                        <span class="cal-day-indicators" aria-hidden="true">
                            <?php foreach ($roomStates as $roomId => $info):
                                $roomClass = $calendarRoomClasses[$roomId] ?? 'room-extra-1';
                                $statusClass = 'status-' . ($info['status'] ?: 'confirmed');
                            ?>
                                <span class="cal-room-indicator <?php echo $roomClass; ?> <?php echo $statusClass; ?>"
                                      data-room-id="<?php echo (int)$roomId; ?>"
                                      data-state="<?php echo htmlspecialchars($info['state']); ?>"
                                      title="<?php echo htmlspecialchars(($calendarRoomNames[$roomId] ?? 'Room') . ' · ' . ucfirst($info['state'])); ?>"
                                      style="--room:<?php echo htmlspecialchars($calendarRoomColors[$roomId] ?? '#8b5cf6', ENT_QUOTES); ?>"><?php echo htmlspecialchars($calendarRoomNames[$roomId] ?? 'Room'); ?></span>
                            <?php endforeach; ?>
                            <?php if ($totalOnDay > count($roomStates)): ?>
                                <span class="cal-room-count" title="<?php echo $totalOnDay; ?> bookings"><?php echo $totalOnDay; ?></span>
                            <?php endif; ?>
                        </span>
                    </button>
                <?php endfor; ?>

                <?php for ($i = $lastDow + 1; $i <= 6; $i++): ?>
                    <div class="cal-day other-month"><span class="cal-num"><?php echo $i - $lastDow; ?></span></div>
                <?php endfor; ?>
            </div>

            <div class="cal-legend cal-status-legend" aria-label="Booking status legend">
                <span class="cal-legend-item"><span class="cal-status-dot status-pending"></span>Pending</span>
                <span class="cal-legend-item"><span class="cal-status-dot status-confirmed"></span>Confirmed</span>
                <span class="cal-legend-item"><span class="cal-status-dot status-ongoing"></span>Ongoing</span>
                <span class="cal-legend-item"><span class="cal-status-dot status-completed"></span>Completed</span>
                <span class="cal-legend-item"><span class="cal-status-dot status-cancelled"></span>Cancelled</span>
                <span class="cal-legend-hint">Click a date to see its room schedules</span>
            </div>
        </section>

        <!-- ── Side panel: selected date + today ────────────────── -->
        <aside class="sched-side">
            <section id="calendarDateDetails" class="sched-card calendar-date-details" aria-live="polite">
                <div class="sched-card-header">
                    <span class="sched-title" id="calendarSelectedDateTitle">Select a date to view room schedules</span>
                </div>
                <div id="calendarDateScheduleList" class="calendar-date-schedule-list">
                    <p class="no-sched">Choose a date on the calendar to review its occupancy schedule.</p>
                </div>

                <div id="calendarRoomAvailability" class="calendar-room-availability" style="display:none;">
                    <div class="sched-subtitle">Room availability</div>
                    <div id="calendarRoomAvailabilityList" class="calendar-room-availability-list"></div>
                </div>
            </section>

            <section class="sched-card today-schedule-card">
                <div class="sched-card-header">
                    <span class="sched-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M3 10h18M8 3v4M16 3v4"></path></svg>
                    </span>
                    <span class="sched-title">Today's schedule</span>
                </div>
                <?php if (empty($todaySchedule)): ?>
                    <p class="no-sched">No services scheduled for today.</p>
                <?php else: ?>
                    <?php foreach ($todaySchedule as $ts):
                        $family    = htmlspecialchars($ts['family_name'] ?? 'Family');
                        $svcName   = htmlspecialchars($ts['service_name'] ?? 'Service');
                        $chapName  = htmlspecialchars($ts['chapel_name'] ?? 'Chapel');
                        $attendees = (int)($ts['attendees'] ?? 0);
                        $timeStart = !empty($ts['scheduled_start']) ? date('g:i A', strtotime($ts['scheduled_start'])) : (!empty($ts['reservation_time']) ? date('g:i A', strtotime($ts['reservation_time'])) : '—');
                        $status    = strtolower($ts['schedule_status'] ?? $ts['status'] ?? 'confirmed');
                    ?>
                    <div class="today-item <?php echo $status; ?>">
                        <div>
                            <div class="today-name"><?php echo $family . ' ' . $svcName; ?></div>
                            <div class="today-meta"><?php echo $chapName; ?><?php if ($attendees): ?> • <?php echo $attendees; ?> attendees<?php endif; ?><?php if ($status !== 'confirmed'): ?> (<?php echo ucfirst($status); ?>)<?php endif; ?></div>
                        </div>
                        <div class="today-time"><?php echo $timeStart; ?></div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </aside>
    </div>

    <!-- ── Chapel availability map ──────────────────────────────── -->
    <section class="sched-card chapel-map-card-wrapper">
        <div class="sched-card-header">
            <span class="sched-title">Chapel availability</span>
            <span class="sched-card-hint">Live status · updates every 15 seconds</span>
        </div>
        <?php renderChapelMap($chapels, $calendarRoomColors); ?>
    </section>

    <section class="sched-all-wrap">
        <div class="sched-card">
            <div class="sched-card-header sched-card-header--split">
                <div class="sched-head-title">
                    <span class="sched-title">All schedules</span>
                    <span id="schedTotalBadge" class="sched-count-badge">
                        <?php echo count($allSchedulesFull); ?> total
                    </span>
                </div>
                <div class="sched-head-tools">
                    <select id="schedStatusFilter" class="sched-filter-sel" aria-label="Filter schedules by check-in" onchange="filterSchedules()">
                        <option value="all">All</option>
                        <option value="not_checked_in">Not checked in</option>
                        <option value="in_chapel">In chapel</option>
                        <option value="ended">Ended</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <input type="text" id="schedSearch" class="sched-filter-input" aria-label="Search schedules" placeholder="Search family, deceased, room..." oninput="filterSchedules()">
                </div>
            </div>

            <!-- Tabs -->
            <div class="sched-tabs" role="tablist" aria-label="Schedule views">
                <button type="button" class="sched-tab is-active" role="tab" aria-selected="true"
                        data-bucket="active" onclick="switchScheduleTab('active')">
                    Active
                    <span class="sched-tab-count" id="schedActiveCount"><?php echo $activeScheduleCount; ?></span>
                </button>
                <button type="button" class="sched-tab" role="tab" aria-selected="false"
                        data-bucket="history" onclick="switchScheduleTab('history')">
                    History
                    <span class="sched-tab-count" id="schedHistoryCount"><?php echo $historyScheduleCount; ?></span>
                </button>
            </div>

            <?php if (empty($allSchedulesFull)): ?>
                <p class="no-sched">No schedules found.</p>
            <?php else: ?>
            <div class="sched-table-scroll">
                <table class="sched-all-table" id="schedAllTable">
                    <thead>
                        <tr>
                            <th>Family</th>
                            <th>Deceased</th>
                            <th>Chapel</th>
                            <th>Date &amp; time</th>
                            <th>Time in</th>
                            <th class="sched-col-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($allSchedulesFull as $sc):
                        $scStatus       = $sc['__schedule_status'] ?? 'pending';
                        $finalStatus    = $sc['__final_status']    ?? $scStatus;
                        $bucket         = $sc['__bucket']          ?? 'active';
                        $scDate         = !empty($sc['date']) ? date('M j, Y', strtotime($sc['date'])) : (!empty($sc['reservation_date']) ? date('M j, Y', strtotime($sc['reservation_date'])) : '—');
                        // "7:30 PM → Nov 4, 7:30 PM": the end date is shown whenever it's a different day.
                        $scTime         = !empty($sc['scheduled_start'])
                            ? date('g:i A', strtotime($sc['scheduled_start'])) . ' → ' . (!empty($sc['scheduled_end'])
                                ? (date('Y-m-d', strtotime($sc['scheduled_end'])) !== date('Y-m-d', strtotime($sc['scheduled_start']))
                                    ? date('M j, g:i A', strtotime($sc['scheduled_end']))
                                    : date('g:i A', strtotime($sc['scheduled_end'])))
                                : '—')
                            : (!empty($sc['reservation_time']) ? date('g:i A', strtotime($sc['reservation_time'])) : '—');
                        $timeIn         = !empty($sc['time_in'])  ? date('M j, g:i A', strtotime($sc['time_in']))  : '—';
                        $familyName     = $sc['family_name']  ?? '—';
                        $deceasedName   = $sc['deceased_name'] ?? '';
                        $chapelName     = $sc['chapel_name']  ?? '—';

                        $searchBlob = strtolower(trim(
                            ($sc['family_name'] ?? '') . ' ' .
                            ($sc['deceased_name'] ?? '') . ' ' .
                            ($sc['chapel_name'] ?? '') . ' ' .
                            ($sc['date'] ?? '')
                        ));

                        $isSchedLocked = !empty($sc['created_at']) && (time() - strtotime($sc['created_at'])) > 1800;
                        $schedJson = htmlspecialchars(json_encode([
                            'id' => (int)$sc['id'],
                            'client_name' => $sc['client_name'] ?? $sc['family_name'] ?? '',
                            'chapel_id' => (int)($sc['chapel_id'] ?? 0),
                            'embalmer_id' => $sc['embalmer_id'] ?? '',
                            'driver_id' => $sc['driver_id'] ?? '',
                            'date' => $sc['date'] ?? '',
                            'scheduled_start' => $sc['scheduled_start'] ?? '',
                            'scheduled_end'   => $sc['scheduled_end'] ?? '',
                            'status' => $scStatus,
                            'is_locked' => $isSchedLocked,
                            'created_at' => $sc['created_at'] ?? '',
                        ]), ENT_QUOTES);
                    ?>
                    <tr data-bucket="<?php echo $bucket; ?>"
                        data-status="<?php echo htmlspecialchars($finalStatus); ?>"
                        data-family="<?php echo htmlspecialchars($searchBlob); ?>">
                        <td>
                            <div class="sched-cell-strong"><?php echo htmlspecialchars($familyName); ?></div>
                            <?php echo BillingService::chipHtml($scheduleBillingChips[(int)($sc['reservation_id'] ?? 0)] ?? null); ?>
                        </td>
                        <td class="sched-cell-muted"><?php echo $deceasedName !== '' ? htmlspecialchars($deceasedName) : '—'; ?></td>
                        <td class="sched-cell-muted"><?php echo htmlspecialchars($chapelName); ?></td>
                        <td>
                            <div class="sched-cell-date"><?php echo $scDate; ?></div>
                            <div class="sched-cell-sub"><?php echo $scTime; ?></div>
                            <?php if (!empty($sc['scheduled_start']) && !empty($sc['scheduled_end'])): ?>
                                <div class="sched-cell-sub"><?php echo htmlspecialchars(ChapelTime::durationLabel(ChapelTime::blocksBetween($sc['scheduled_start'], $sc['scheduled_end']))); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="sched-cell-in">
                            <?php if (!empty($sc['time_in'])): ?>
                                <div class="sched-time-actions">
                                    <span><?php echo $timeIn; ?></span>
                                    <?php if (($sc['__stage'] ?? '') === 'in_chapel'): ?>
                                        <button type="button" class="sched-time-btn" onclick="requestChapelExtension(<?php echo (int)$sc['id']; ?>)">Extend</button>
                                    <?php endif; ?>
                                </div>
                            <?php elseif (($sc['__stage'] ?? '') === 'not_checked_in'): ?>
                                <button type="button" class="sched-time-btn sched-time-btn-in" onclick="chapelCheckIn(<?php echo (int)$sc['id']; ?>, <?php echo htmlspecialchars(json_encode($chapelName), ENT_QUOTES); ?>)">Check in</button>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td class="sched-col-actions">
                            <?php if ($bucket === 'active'): ?>
                                <button type="button" class="sched-edit-btn record-action-btn edit<?php echo permHide('scheduling', 'edit'); ?>"
                                        onclick='openScheduleModal(<?php echo $schedJson; ?>)'
                                        title="Edit Schedule">Edit</button>
                            <?php else: ?>
                                <button type="button" class="sched-edit-btn record-action-btn edit<?php echo permHide('scheduling', 'edit'); ?>"
                                        onclick='openScheduleModal(<?php echo $schedJson; ?>)'
                                        title="<?php echo $isAdmin ? 'Admin correction' : 'Read-only — Admin corrections only'; ?>"
                                        <?php echo $isAdmin ? '' : 'disabled'; ?>>
                                    <?php echo $isAdmin ? 'Edit' : 'View'; ?>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div id="schedPagination" class="sched-pagination" aria-label="Schedule pages"></div>
                <p id="schedEmptyState" class="no-sched" style="display:none;">No schedules match this tab and filter.</p>
            </div>
            <?php endif; ?>
        </div>
    </section>

</div>

<?php // Room details + month calendar modal (opened from the chapel cards below). ?>
<link rel="stylesheet" href="../assets/css/room_calendar.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/room_calendar.css'); ?>">
<script src="../assets/js/room_calendar.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/room_calendar.js'); ?>"></script>

<div id="calendarScheduleDetailsModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="calendarScheduleDetailsTitle">
    <div class="modal-content chapel-details-modal">
        <div class="modal-header">
            <h3 class="modal-title" id="calendarScheduleDetailsTitle">Schedule Details</h3>
            <button type="button" class="modal-close" onclick="closeModal('calendarScheduleDetailsModal')" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body" id="calendarScheduleDetailsBody"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('calendarScheduleDetailsModal')">Close</button>
        </div>
    </div>
</div>

<div id="pendingSchedApprovalsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Pending Schedule Changes</h3>
            <button class="modal-close" onclick="closeModal('pendingSchedApprovalsModal')" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <div id="pendingSchedApprovalsList">
                <?php if (empty($pendingScheduleRequests)): ?>
                    <p class="no-sched">No pending requests.</p>
                <?php else: foreach ($pendingScheduleRequests as $req): ?>
                    <div class="sched-request" id="scrq-<?php echo (int)$req['id']; ?>">
                        <strong><?php echo ($req['request_type'] ?? '') === 'extension' ? 'Chapel extension request' : 'Update request'; ?></strong> — <?php echo htmlspecialchars($req['client_name'] ?? 'Schedule #' . $req['schedule_id']); ?>
                        <div class="sched-request-meta">
                            Requested by <?php echo htmlspecialchars($req['requested_by_name'] ?? 'Staff'); ?>
                            — <?php echo htmlspecialchars($req['chapel_name'] ?? ''); ?> on <?php echo htmlspecialchars($req['date'] ?? ''); ?>
                        </div>
                        <?php if (!empty($req['changes_json'])): ?>
                            <pre class="sched-request-changes"><?php echo htmlspecialchars($req['changes_json']); ?></pre>
                        <?php endif; ?>
                        <div class="sched-request-actions">
                            <?php if (canBtn('approvals', 'approve')): ?>
                            <button type="button" class="btn btn-primary btn-sm" onclick="reviewScheduleChangeRequest(<?php echo (int)$req['id']; ?>, 'approve')">Approve</button>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="reviewScheduleChangeRequest(<?php echo (int)$req['id']; ?>, 'reject')">Reject</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('pendingSchedApprovalsModal')">Close</button>
        </div>
    </div>
</div>

<div id="newScheduleModal" class="modal dr-modal">
    <div class="modal-content dr-modal-content">
        <form id="scheduleForm" onsubmit="event.preventDefault(); submitScheduleForm('scheduleForm');">
            <input type="hidden" id="s_schedule_id" name="id" value="">
            <div class="dr-modal-hero">
                <div class="dr-modal-hero-inner">
                    <div class="dr-modal-hero-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                            <path d="M8 2v4M16 2v4M3 10h18"></path>
                        </svg>
                    </div>
                    <div class="dr-modal-hero-text">
                        <h3 class="dr-modal-title" id="s_modal_title">New Schedule</h3>
                        <p class="dr-modal-subtitle">Create a chapel booking linked to an existing reservation.</p>
                    </div>
                    <button type="button" class="dr-modal-close" onclick="closeModal('newScheduleModal')" aria-label="Close">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                </div>
                <div class="dr-modal-hero-accent" aria-hidden="true"></div>
            </div>

            <div class="dr-modal-body">
                <div class="sched-form-grid">
                    <div class="sched-field" id="s_booking_mode_field" style="grid-column:1/-1;">
                        <label class="sched-label">BOOKING TYPE</label>
                        <select id="s_booking_mode" class="sched-select" onchange="toggleScheduleBookingMode()">
                            <option value="existing">Existing Chapel Registration</option>
                            <option value="manual">Manual Entry (Walk-in)</option>
                        </select>
                    </div>
                    <div class="sched-field" id="s_reservation_field">
                        <label class="sched-label">RESERVATION / CLIENT <span class="sched-required">*</span></label>
                        <select id="s_reservation_id" name="reservation_id" class="sched-select" required onchange="autoFillClient()">
                            <option value="">-- Select Reservation --</option>
                            <?php
                            $modalRes = [];
                            try {
                                $stmtModalRes = $dbConn->query("
                                    SELECT r.id, dr.id AS registry_id, r.family_name, r.reservation_date, r.reservation_time,
                                           dr.chapel_id AS registry_chapel_id,
                                           dr.chapel_days,
                                           TRIM(CONCAT_WS(' ', dr.first_name, NULLIF(dr.middle_name, ''), dr.last_name, NULLIF(dr.suffix, ''))) AS registered_deceased
                                    FROM deceased_registry dr
                                    INNER JOIN reservations r ON r.id = dr.reservation_id
                                    WHERE dr.service_scope = 'chapel'
                                      AND dr.chapel_id IS NOT NULL
                                      AND COALESCE(dr.chapel_days, 0) > 0
                                      AND LOWER(COALESCE(r.status, '')) NOT IN ('cancelled','canceled','deleted')
                                      AND NOT EXISTS (
                                          SELECT 1 FROM schedules sc
                                          WHERE sc.reservation_id = r.id
                                            AND sc.status IN ('pending','confirmed','completed')
                                      )
                                      AND dr.id = (
                                          SELECT MAX(d2.id) FROM deceased_registry d2
                                          WHERE d2.reservation_id = r.id
                                      )
                                    ORDER BY dr.id DESC
                                ");
                                $modalRes = $stmtModalRes->fetchAll(PDO::FETCH_ASSOC);
                            } catch (Throwable $e) {
                                error_log('Pending chapel registration query: ' . $e->getMessage());
                            }
                            foreach ($modalRes as $mr):
                                $family   = (string)($mr['family_name'] ?? '');
                                $deceased = (string)($mr['registered_deceased'] ?? '');
                                $days     = (int)($mr['chapel_days'] ?? 0);
                                $label    = $deceased . ' — ' . $family . ' (' . $days . ' days)';
                            ?>
                            <option value="<?php echo (int)$mr['id']; ?>"
                                    data-family="<?php echo htmlspecialchars($family, ENT_QUOTES); ?>"
                                    data-deceased="<?php echo htmlspecialchars($deceased, ENT_QUOTES); ?>"
                                    data-days="<?php echo $days; ?>"
                                    data-time="<?php echo htmlspecialchars(substr((string)($mr['reservation_time'] ?? '09:00:00'), 0, 5), ENT_QUOTES); ?>"
                                    data-chapel-id="<?php echo (int)$mr['registry_chapel_id']; ?>">
                                <?php echo htmlspecialchars($label, ENT_QUOTES); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sched-field" id="s_deceased_name_field">
                        <label class="sched-label">DECEASED NAME <span class="sched-auto">(AUTO)</span></label>
                        <input id="s_deceased_name_display" type="text" class="sched-input" readonly placeholder="Select a chapel registration">
                    </div>
                    <div class="sched-field">
                        <label class="sched-label">CLIENT NAME <span class="sched-auto">(AUTO)</span></label>
                        <input type="hidden" id="s_client_name_hidden" name="client_name">
                        <input id="s_client_name_manual" type="text" class="sched-input" maxlength="255" placeholder="Enter client / family name" style="display:none; margin-top:6px;" autocomplete="off">
                        <div class="sched-auto-display" id="s_client_name_display">—</div>
                    </div>
                </div>

                <div class="sched-form-grid">
                    <div class="sched-field">
                        <label class="sched-label">EMBALMER</label>
                        <select id="s_embalmer" name="embalmer_id" class="sched-select">
                            <option value="">-- Select Embalmer --</option>
                            <?php foreach ($allStaff as $st): if (strtolower($st['role'] ?? '') === 'embalmer'): ?>
                                <option value="<?php echo (int)$st['id']; ?>"><?php echo htmlspecialchars($st['full_name'] ?? $st['username'] ?? ''); ?></option>
                            <?php endif; endforeach; ?>
                        </select>
                    </div>
                    <div class="sched-field">
                        <label class="sched-label">DRIVER</label>
                        <select id="s_driver" name="driver_id" class="sched-select">
                            <option value="">-- Select Driver --</option>
                            <?php foreach ($allStaff as $st): if (strtolower($st['role'] ?? '') === 'driver'): ?>
                                <option value="<?php echo (int)$st['id']; ?>"><?php echo htmlspecialchars($st['full_name'] ?? $st['username'] ?? ''); ?></option>
                            <?php endif; endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="sched-form-grid">
                    <div class="sched-field">
                        <label class="sched-label">CHAPEL <span class="sched-required">*</span></label>
                        <select id="s_chapel_id" name="chapel_id" class="sched-select" required>
                            <option value="">-- Select Chapel --</option>
                            <?php foreach ($chapels as $chp): ?>
                                <?php if (!empty($chp['is_holding'])
                                    || strtolower((string)($chp['room_status'] ?? 'active')) !== 'active') continue; ?>
                                <option value="<?php echo (int)$chp['id']; ?>" data-name="<?php echo htmlspecialchars($chp['name']); ?>"><?php echo htmlspecialchars($chp['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="sched-rooms-status" id="s_chapel_rooms_status" role="status" aria-live="polite" hidden></p>
                    </div>
                    <div class="sched-field">
                        <label class="sched-label">SCHEDULED START <span class="sched-required">*</span></label>
                        <input id="s_scheduled_start" name="scheduled_start" type="datetime-local" class="sched-input" required>
                    </div>
                    <div class="sched-field">
                        <label class="sched-label">EXPECTED CHECKOUT <span class="sched-required">*</span></label>
                        <input id="s_scheduled_end" name="scheduled_end" type="datetime-local" class="sched-input" required>
                    </div>
                </div>
                <div id="s_availability_message" role="status" style="display:none;"></div>
                <div id="s_existing_reservations" class="sched-existing" style="display:none;"></div>

                <div class="sched-form-grid" id="s_status_row" style="display:none;">
                    <div class="sched-field">
                        <label class="sched-label">STATUS</label>
                        <select id="s_status" name="status" class="sched-select">
                            <option value="pending">Pending</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>

                <div id="s_lock_notice" class="sched-lock-notice" style="display:none;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
                    <span>This schedule now requires Admin approval to edit. Saving will submit your change as a request instead of applying it immediately.</span>
                </div>
            </div>

            <div class="dr-modal-footer">
                <button class="dr-footer-btn dr-footer-btn-ghost" type="button" onclick="closeModal('newScheduleModal')">Cancel</button>
                <button class="dr-footer-btn dr-footer-btn-primary" type="submit" id="s_submit_btn">CREATE SCHEDULE</button>
            </div>
        </form>
    </div>
</div>

<section class="sched-card sched-pending-registrations">
    <div class="sched-card-header sched-card-header--split">
        <div class="sched-head-title">
            <span class="sched-title">Pending scheduling</span>
            <span class="sched-count-badge"><?php echo count($modalRes ?? []); ?></span>
        </div>
    </div>
    <p class="sched-card-desc">Registered deceased clients who selected Chapel and have not yet been scheduled.</p>
    <div class="sched-table-scroll">
        <table class="sched-all-table sched-pending-table">
            <thead>
                <tr><th>Deceased name</th><th>Client name</th><th>Chapel</th><th>Days</th><th class="sched-col-actions">Action</th></tr>
            </thead>
            <tbody>
            <?php foreach ($modalRes ?? [] as $pending): ?>
                <tr>
                    <td><span class="sched-cell-strong"><?php echo htmlspecialchars($pending['registered_deceased'] ?? '', ENT_QUOTES); ?></span></td>
                    <td class="sched-cell-muted"><?php echo htmlspecialchars($pending['family_name'] ?? '', ENT_QUOTES); ?></td>
                    <td class="sched-cell-muted"><?php echo htmlspecialchars((string)($pending['registry_chapel_id'] ?? ''), ENT_QUOTES); ?></td>
                    <td class="sched-cell-muted"><?php echo (int)($pending['chapel_days'] ?? 0); ?></td>
                    <td class="sched-col-actions"><a class="sched-btn sched-btn-primary sched-btn-sm" href="deceased_registry.php?id=<?php echo (int)$pending['registry_id']; ?>" title="Set the chapel dates on the registry record; saving books the room">Open record</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($modalRes)): ?><tr><td colspan="5" class="no-sched">No pending linked chapel registrations.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
async function chapelAction(action, params) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const data = Object.assign({ action, csrf_token: csrfToken }, params);
    const res = await makeRequest('api/chapel_action.php', 'POST', data);
    if (res && res.success) {
        showToast(res.message || (res.pending_approval ? 'Extension request submitted.' : 'Chapel status updated'), res.pending_approval ? 'info' : 'success');
        refreshLiveData();
    } else {
        showToast((res && res.message) || 'Failed to update chapel status', 'error');
    }
}

let chapelDetailsTimer = null;
let chapelDetailsData = null;
let chapelDetailsLoadedAt = 0;
let chapelDetailsLoading = false;
let chapelDetailsContainer = null; // the "Current occupant" section of the room calendar modal

function parseChapelDate(value) {
    if (!value) return null;
    let normalized = String(value).trim().replace(' ', 'T');
    if (/^\d{4}-\d{2}-\d{2}$/.test(normalized)) normalized += 'T00:00:00';
    const date = new Date(/[zZ]|[+-]\d{2}:\d{2}$/.test(normalized) ? normalized : `${normalized}+08:00`);
    return Number.isNaN(date.getTime()) ? null : date;
}

function chapelDuration(milliseconds) {
    const minutes = Math.max(0, Math.floor(milliseconds / 60000));
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    const remainder = minutes % 60;
    const parts = [];
    if (days) parts.push(`${days} ${days === 1 ? 'day' : 'days'}`);
    if (hours) parts.push(`${hours} ${hours === 1 ? 'hour' : 'hours'}`);
    if (remainder || !parts.length) parts.push(`${remainder} ${remainder === 1 ? 'minute' : 'minutes'}`);
    return parts.join(', ');
}

function chapelDateLabel(value) {
    const date = parseChapelDate(value);
    return date
        ? new Intl.DateTimeFormat('en-US', {
            timeZone: 'Asia/Manila',
            month: 'long', day: 'numeric', year: 'numeric',
            hour: 'numeric', minute: '2-digit'
        }).format(date)
        : '—';
}

function renderChapelDetails() {
    if (!chapelDetailsData) return;
    const { data } = chapelDetailsData;
    const body = chapelDetailsContainer;
    if (!body) return;
    const now = new Date(Date.now() + (chapelDetailsData.clockOffset || 0));
    const active = data.card_schedule || data.active_schedule;
    const completed = !active ? data.last_schedule : null;
    const schedule = active || completed;
    const start = parseChapelDate(schedule?.scheduled_start);
    const expectedEnd = parseChapelDate(schedule?.scheduled_end);
    const checkIn = parseChapelDate(schedule?.time_in);
    const referenceNow = now;
    // The wake ends by itself at scheduled_end; there is no check-out.
    const ended = Boolean(checkIn && expectedEnd && expectedEnd <= referenceNow);
    const occupied = Boolean(checkIn && !ended);
    const elapsedEnd = ended ? expectedEnd : (occupied ? referenceNow : null);
    const scheduledMs = start && expectedEnd ? Math.max(0, expectedEnd - start) : null;
    const usedMs = checkIn && elapsedEnd ? Math.max(0, elapsedEnd - checkIn) : null;
    const remainingMs = expectedEnd && occupied ? expectedEnd - referenceNow : null;
    // Was referenced below without being defined (threw for any room with a booking).
    const overdue = data.card_status === 'overdue';
    body.replaceChildren();

    const status = document.createElement('div');
    status.className = 'chapel-detail-status';
    status.textContent = ended ? 'Wake ended' : (occupied ? 'Currently occupied' : String(data.status || 'Available').replaceAll('_', ' '));
    body.appendChild(status);

    const rows = [
        ['Family / Client', schedule?.family_name || schedule?.client_name || '—'],
        ['Deceased', schedule?.deceased_name || '—'],
        ['Service package', schedule?.service_package || '—'],
        ['Registered by', schedule?.registered_by || '—'],
        ['Scheduled check-in', chapelDateLabel(schedule?.scheduled_start)],
        ['Actual check-in', chapelDateLabel(schedule?.time_in)],
        ['Wake end', chapelDateLabel(schedule?.scheduled_end)],
        ['Total scheduled stay', scheduledMs === null ? '—' : chapelDuration(scheduledMs)],
        [ended ? 'Total actual occupancy' : 'Time already used', usedMs === null ? (schedule ? 'Not checked in' : 'No occupancy record') : chapelDuration(usedMs)],
        ['Remaining time', occupied && remainingMs !== null
            ? chapelDuration(remainingMs)
            : (schedule && !checkIn ? 'Not checked in' : '—')],
        ['Extension status', schedule
            ? (overdue ? 'Overdue' : (Number(schedule.extension_count) > 0 || Number(schedule.is_extended) === 1 ? `Extended (${schedule.extension_count || 1})` : 'No extension recorded'))
            : '—'],
    ];

    const details = document.createElement('dl');
    details.className = 'chapel-detail-list';
    rows.forEach(([label, value]) => {
        const row = document.createElement('div');
        const term = document.createElement('dt');
        term.textContent = label;
        const description = document.createElement('dd');
        description.textContent = String(value);
        row.append(term, description);
        details.appendChild(row);
    });
    body.appendChild(details);

    if (schedule?.registry_id) {
        const registryLink = document.createElement('a');
        registryLink.className = 'chapel-detail-registry-link';
        registryLink.href = `deceased_registry.php?id=${encodeURIComponent(schedule.registry_id)}`;
        registryLink.textContent = 'View registry record';
        body.appendChild(registryLink);
    }

    if (checkIn && expectedEnd && scheduledMs > 0) {
        const progress = document.createElement('div');
        progress.className = 'chapel-detail-progress';
        const label = document.createElement('div');
        const percentage = Math.min(100, Math.max(0, Math.round((usedMs / scheduledMs) * 100)));
        label.textContent = `Scheduled stay used: ${percentage}%`;
        const track = document.createElement('div');
        track.className = 'chapel-detail-progress-track';
        track.setAttribute('role', 'progressbar');
        track.setAttribute('aria-label', 'Scheduled stay used');
        track.setAttribute('aria-valuemin', '0');
        track.setAttribute('aria-valuemax', '100');
        track.setAttribute('aria-valuenow', String(percentage));
        const fill = document.createElement('span');
        fill.style.width = `${percentage}%`;
        track.appendChild(fill);
        progress.append(label, track);
        body.appendChild(progress);
    }

    const next = data.next_schedule;
    const nextBlock = document.createElement('div');
    nextBlock.className = 'chapel-detail-next';
    const nextStart = parseChapelDate(next?.scheduled_start);
    const nextEnd = parseChapelDate(next?.scheduled_end);
    const nextDuration = nextStart && nextEnd ? ` · Scheduled stay: ${chapelDuration(nextEnd - nextStart)}` : '';
    nextBlock.textContent = next
        ? `Next scheduled reservation: ${next.family_name || next.client_name || 'Family'} · ${chapelDateLabel(next.scheduled_start)}${next.scheduled_end ? ` to ${chapelDateLabel(next.scheduled_end)}` : ''}${nextDuration}`
        : (data.next_available ? `Next available: ${chapelDateLabel(data.next_available)}` : 'No upcoming reservation.');
    body.appendChild(nextBlock);
}

async function loadChapelDetails(chapelId) {
    const body = chapelDetailsContainer;
    if (!body) return;
    if (!chapelDetailsData) body.textContent = 'Loading room details...';
    chapelDetailsLoading = true;
    try {
        const response = await fetch(`../api/chapel_details.php?chapel_id=${encodeURIComponent(chapelId)}`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Unable to load chapel details.');
        chapelDetailsData = result;
        chapelDetailsData.clockOffset = Date.parse(result.server_now) - Date.now();
        chapelDetailsLoadedAt = Date.now();
        renderChapelDetails();
    } catch (error) {
        body.textContent = error.message || 'Unable to load chapel details.';
    } finally {
        chapelDetailsLoading = false;
    }
}

// Room details modal with the month calendar; the existing occupant details fill its "Current occupant" section.
function openChapelRoomCalendar(chapelId) {
    chapelDetailsData = null;
    // "Book these dates" continues in the Deceased Registry as a Chapel Only registration (room_calendar.js).
    window.RoomCalendar.open(chapelId, {
        renderDetails(container) {
            chapelDetailsContainer = container;
            loadChapelDetails(chapelId);
        },
        onClose() { chapelDetailsContainer = null; chapelDetailsData = null; },
    });
}

// Delegated: the chapel map is re-rendered every 15 seconds, so cards are bound at the document level.
document.addEventListener('click', event => {
    const card = event.target.closest('.chapel-map-card[data-chapel-id]');
    if (!card || event.target.closest('button, a, [data-no-chapel-details]')) return;
    openChapelRoomCalendar(card.dataset.chapelId);
});
document.addEventListener('keydown', event => {
    const card = event.target.closest && event.target.closest('.chapel-map-card[data-chapel-id]');
    if (card && event.target === card && (event.key === 'Enter' || event.key === ' ')) {
        event.preventDefault();
        openChapelRoomCalendar(card.dataset.chapelId);
    }
});

if (chapelDetailsTimer) clearInterval(chapelDetailsTimer);
chapelDetailsTimer = setInterval(() => {
    if (!window.RoomCalendar?.isOpen() || !chapelDetailsContainer || !chapelDetailsData) return;
    renderChapelDetails();
    if (Date.now() - chapelDetailsLoadedAt >= 15000 && !chapelDetailsLoading) {
        const selectedId = chapelDetailsData.data.id;
        loadChapelDetails(selectedId);
    }
}, 1000);

// Time in is recorded at the moment the button is pressed (server time, Asia/Manila).
// The wake ends on its own at scheduled_end, so there is no check-out.
async function chapelCheckIn(scheduleId, room) {
    if (!confirm(`Check in to ${room} now? Time in will be recorded as the current time.`)) return;
    await chapelAction('checkin', { schedule_id: scheduleId });
}

async function requestChapelExtension(scheduleId) {
    // Whole 24-hour blocks: +1 day adds exactly 24 hours to the scheduled checkout.
    const rawDays = window.prompt('Extend by how many days? Each day is a 24-hour block (1–3).');
    if (rawDays === null) return;
    const days = Number(rawDays);
    if (!Number.isInteger(days) || days < 1 || days > 3) {
        showToast('Enter a whole number of days from 1 to 3.', 'error');
        return;
    }
    const reason = window.prompt('Extension reason (optional):') || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const res = await makeRequest('api/chapel_action.php', 'POST', { action: 'extend', csrf_token: csrfToken, schedule_id: scheduleId, days, reason });
    if (res && res.success) {
        showToast(res.message || (res.pending_approval ? 'Extension request submitted.' : 'Chapel status updated'), res.pending_approval ? 'info' : 'success');
        refreshLiveData();
        return;
    }
    showToast((res && res.message) || 'Failed to extend.', 'error');
    // A family is waiting in holding and the wake end is locked: an Admin may override in an emergency.
    if (res && res.locked && SCHED_IS_ADMIN
        && confirm('A family is waiting for this chapel and the wake end is locked.\n\nOverride for an emergency? Their transfer moves later and this is logged.')) {
        const overrideReason = (window.prompt('Override reason (required):') || '').trim();
        if (!overrideReason) { showToast('An override needs a reason.', 'error'); return; }
        await chapelAction('extend', { schedule_id: scheduleId, days, reason: overrideReason, override: '1' });
    }
}

const SCHED_IS_ADMIN = <?php echo !empty($isAdmin) ? 'true' : 'false'; ?>;

// Holding rooms (chapel monitor): Mark transferred / Cancel hold / Switch to available chapel.
async function holdingAction(id, action, extra) {
    if (action === 'transfer' && !confirm('Confirm the body has been moved to its chapel? The family will be checked in.')) return;
    let reason = '';
    if (action === 'cancel') {
        if (!confirm('Cancel this hold? Their booked chapel (if any) is released and the current wake can be extended again.')) return;
        reason = window.prompt('Reason for cancelling (optional):') || '';
    }
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const res = await makeRequest('api/holding.php', 'POST', Object.assign({ action, id, reason, csrf_token: csrfToken }, extra || {}));
    showToast((res && res.message) || (res && res.success ? 'Done.' : 'Failed.'), res && res.success ? 'success' : 'error');
    if (res && res.success) refreshLiveData();
}

async function holdingSwitch(id, durationMinutes) {
    // Chapels free from now for the family's whole wake.
    const start = new Date();
    start.setSeconds(0, 0);
    start.setMinutes(start.getMinutes() + 1);
    const end = new Date(start.getTime() + durationMinutes * 60000);
    const params = new URLSearchParams({ start: localDateTimeValue(start), end: localDateTimeValue(end) });
    let rooms = [];
    try {
        const response = await fetch('../api/available_chapels.php?' + params, { cache: 'no-store', credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Unable to check availability.');
        rooms = result.rooms;
    } catch (error) {
        showToast(error.message, 'error');
        return;
    }
    if (!rooms.length) { showToast('No chapel is free for the whole wake right now.', 'error'); return; }
    const list = rooms.map((room, i) => `${i + 1}. ${room.name}`).join('\n');
    const pick = Number(window.prompt(`Move the family now to which chapel?\n\n${list}\n\nEnter the number:`));
    const room = rooms[pick - 1];
    if (!room) return;
    await holdingAction(id, 'switch', { chapel_id: room.id });
}

function localDateTimeValue(date) {
    const pad = value => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function initializeScheduleRange(days = 1, time = '09:00') {
    const start = new Date();
    const [hours, minutes] = time.split(':').map(Number);
    start.setHours(hours || 9, minutes || 0, 0, 0);
    // Default checkout = N × 24-hour blocks after the start (same rule as ChapelTime::endFromBlocks).
    const end = new Date(start.getTime() + Math.max(1, Number(days) || 1) * 24 * 3600 * 1000);
    document.getElementById('s_scheduled_start').value = localDateTimeValue(start);
    document.getElementById('s_scheduled_end').value = localDateTimeValue(end);
    checkScheduleAvailability();
}

function toggleScheduleBookingMode() {
    const manual = document.getElementById('s_booking_mode').value === 'manual';
    const resField = document.getElementById('s_reservation_field');
    const resSelect = document.getElementById('s_reservation_id');
    const manualInput = document.getElementById('s_client_name_manual');
    const display = document.getElementById('s_client_name_display');
    resField.style.display = manual ? 'none' : '';
    document.getElementById('s_deceased_name_field').style.display = manual ? 'none' : '';
    resSelect.required = !manual;
    manualInput.style.display = manual ? 'block' : 'none';
    manualInput.required = manual;
    if (manual) {
        resSelect.value = '';
        document.getElementById('s_client_name_hidden').value = '';
        display.textContent = 'Manual client';
        checkScheduleAvailability();
    } else {
        manualInput.value = '';
        autoFillClient();
    }
}

function autoFillClient() {
    const sel    = document.getElementById('s_reservation_id');
    const opt    = sel.options[sel.selectedIndex];
    const family = opt ? (opt.getAttribute('data-family') || '') : '';
    const time   = opt ? (opt.getAttribute('data-time')   || '') : '';
    const days   = opt ? (opt.getAttribute('data-days') || 1) : 1;
    const chapelId = opt ? (opt.getAttribute('data-chapel-id') || '') : '';
    const deceasedName = opt ? (opt.getAttribute('data-deceased') || '') : '';
    const deceasedDisplay = document.getElementById('s_deceased_name_display');
    if (deceasedDisplay) deceasedDisplay.value = deceasedName;

    document.getElementById('s_client_name_hidden').value = family;
    document.getElementById('s_chapel_id').value = chapelId;
    if (family && !document.getElementById('s_schedule_id').value) {
        initializeScheduleRange(days, time || '09:00');
    } else {
        checkScheduleAvailability();
    }
    const display = document.getElementById('s_client_name_display');
    if (family) {
        display.textContent      = family;
        display.style.color      = '#000000';
        display.style.fontWeight = '600';
    } else {
        display.textContent      = '—';
        display.style.color      = '#aaa';
        display.style.fontWeight = '400';
    }
}

// After a Chapel Only registration is saved, the registry sends us here with its "Saved · …" message.
document.addEventListener('DOMContentLoaded', function () {
    let data = null;
    try {
        data = JSON.parse(sessionStorage.getItem('registryBookingToast') || 'null');
        sessionStorage.removeItem('registryBookingToast');
    } catch (e) { return; }
    if (data && typeof showToast === 'function') showToast(data.booking ? 'Saved · ' + data.booking.text : (data.message || 'Saved'), 'success');
});

// New chapel bookings are made in the Deceased Registry (Chapel Only, or a record's chapel dates);
// this modal is only used to edit an existing booking.
function openScheduleModal(data) {
    const form = document.getElementById('scheduleForm');
    form.reset();

    document.getElementById('s_schedule_id').value = data.id;
    document.getElementById('s_booking_mode_field').style.display = 'none';
    document.getElementById('s_client_name_manual').style.display = 'none';
    document.getElementById('s_client_name_manual').required = false;
    document.getElementById('s_modal_title').textContent = 'Edit Schedule';

    document.getElementById('s_reservation_field').style.display = 'none';
    document.getElementById('s_reservation_id').required = false;
    document.getElementById('s_client_name_hidden').value = data.client_name || '';
    const display = document.getElementById('s_client_name_display');
    display.textContent = data.client_name || '—';
    display.style.color = '#101c1b';
    display.style.fontWeight = '600';

    document.getElementById('s_embalmer').value = data.embalmer_id || '';
    document.getElementById('s_driver').value = data.driver_id || '';
    document.getElementById('s_chapel_id').value = data.chapel_id || '';
    document.getElementById('s_scheduled_start').value = data.scheduled_start
        ? data.scheduled_start.slice(0, 16).replace(' ', 'T')
        : `${data.date || ''}T09:00`;
    document.getElementById('s_scheduled_end').value = data.scheduled_end
        ? data.scheduled_end.slice(0, 16).replace(' ', 'T')
        : `${data.date || ''}T09:00`;

    document.getElementById('s_status_row').style.display = '';
    document.getElementById('s_status').value = data.status || 'pending';

    const locked = !!data.is_locked && !window.IS_ADMIN;
    document.getElementById('s_lock_notice').style.display = locked ? 'block' : 'none';
    document.getElementById('s_submit_btn').textContent = locked ? 'SUBMIT REQUEST' : 'SAVE CHANGES';
    checkScheduleAvailability();

    openModal('newScheduleModal');
}

async function submitScheduleForm(formId) {
    const form     = document.getElementById(formId);
    const schedId  = document.getElementById('s_schedule_id').value;
    const isEdit   = !!schedId;
    const chapel   = form.querySelector('[name="chapel_id"]').value;
    const scheduledStart = form.querySelector('[name="scheduled_start"]').value;
    const scheduledEnd = form.querySelector('[name="scheduled_end"]').value;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    if (!chapel || !scheduledStart || !scheduledEnd || new Date(scheduledEnd) <= new Date(scheduledStart)) {
        showToast('Select a chapel and a valid schedule start and end.', 'error');
        return;
    }
    if (!(await checkScheduleAvailability(true))) return;

    let payload;
    if (isEdit) {
        payload = {
            id:          schedId,
            embalmer_id: (form.querySelector('[name="embalmer_id"]') || {}).value || '',
            driver_id:   (form.querySelector('[name="driver_id"]')   || {}).value || '',
            chapel_id:   chapel,
            scheduled_start: scheduledStart,
            scheduled_end: scheduledEnd,
            status:      (form.querySelector('[name="status"]')      || {}).value || '',
            csrf_token:  csrfToken
        };
    } else {
        const manual = document.getElementById('s_booking_mode').value === 'manual';
        const resId  = manual ? '' : document.getElementById('s_reservation_id').value;
        const client = manual ? document.getElementById('s_client_name_manual').value.trim()
                              : document.getElementById('s_client_name_hidden').value;
        if ((!manual && !resId) || (manual && !client)) {
            showToast(manual ? 'Please enter a client name.' : 'Please select a chapel reservation.', 'error');
            return;
        }
        payload = {
            reservation_id: resId,
            client_name:    client,
            embalmer_id:    (form.querySelector('[name="embalmer_id"]') || {}).value || '',
            driver_id:      (form.querySelector('[name="driver_id"]')   || {}).value || '',
            chapel_id:      chapel,
            scheduled_start: scheduledStart,
            scheduled_end:   scheduledEnd,
            role:           (form.querySelector('[name="role"]')        || {}).value || '',
            csrf_token:     csrfToken
        };
    }

    try {
        const res  = await fetch('../api/schedules.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify(payload)
        });

        const text = await res.text();
        let result;
        try {
            result = JSON.parse(text);
        } catch (e) {
            console.error('Non-JSON response from ../api/schedules.php:', text);
            showToast('Server error — check console for details.', 'error');
            return;
        }

        if (result.success) {
            if (result.pending_approval) {
                showToast(result.message || 'Submitted for Admin approval.', 'info');
            } else {
                showToast(isEdit ? 'Schedule updated!' : 'Schedule created! Reservation confirmed.', 'success');
            }
            closeModal('newScheduleModal');
            form.reset();
            document.getElementById('s_client_name_display').textContent = '—';
            refreshLiveData();
        } else {
            showToast(result.message || 'Failed to save schedule.', 'error');
        }
    } catch (err) {
        console.error('Network error:', err);
        showToast('Network error — could not reach the server.', 'error');
    }
}

// ── Chapel dropdown shows only rooms free for the chosen start/end (same API as the Deceased Registry) ──
let scheduleRoomsTimer = null;
let scheduleRoomsSeq = 0;

function scheduleChapelOptionsRefresh() {
    clearTimeout(scheduleRoomsTimer);
    scheduleRoomsTimer = setTimeout(refreshScheduleChapelOptions, 300);
}

async function refreshScheduleChapelOptions() {
    const select = document.getElementById('s_chapel_id');
    const start = document.getElementById('s_scheduled_start')?.value;
    const end = document.getElementById('s_scheduled_end')?.value;
    const status = document.getElementById('s_chapel_rooms_status');
    if (!select || !status) return;
    const placeholder = select.querySelector('option[value=""]');
    if (!start || !end || new Date(end) <= new Date(start)) {
        select.disabled = true;
        if (placeholder) placeholder.textContent = 'Select start and checkout first';
        status.hidden = true;
        return;
    }
    const seq = ++scheduleRoomsSeq;
    const wanted = select.value;
    select.disabled = true;
    if (placeholder) placeholder.textContent = 'Checking availability…';
    const params = new URLSearchParams({ start, end });
    const scheduleId = document.getElementById('s_schedule_id').value;
    if (scheduleId) params.set('exclude_schedule_id', scheduleId);
    const reservationId = document.getElementById('s_reservation_id')?.value;
    if (reservationId) params.set('exclude_reservation_id', reservationId);

    let result;
    try {
        const response = await fetch(`../api/available_chapels.php?${params}`, { cache: 'no-store' });
        result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Unable to check availability.');
    } catch (error) {
        if (seq !== scheduleRoomsSeq) return;
        select.disabled = false;
        if (placeholder) placeholder.textContent = '-- Select Chapel --';
        status.textContent = error.message;
        status.className = 'sched-rooms-status is-error';
        status.hidden = false;
        return;
    }
    if (seq !== scheduleRoomsSeq) return;

    const available = new Map(result.rooms.map(room => [String(room.id), room]));
    Array.from(select.options).forEach(option => {
        if (!option.value) return;
        const name = option.dataset.name || option.textContent.trim();
        const room = available.get(option.value);
        option.hidden = !room;
        option.disabled = !room;
        option.textContent = room && room.capacity > 0 ? `${name} · up to ${room.capacity} people` : name;
    });

    status.replaceChildren();
    if (wanted && !available.has(wanted)) {
        const lost = select.querySelector(`option[value="${CSS.escape(wanted)}"]`);
        select.value = '';
        status.textContent = `${lost?.dataset.name || 'That room'} is not available for these dates. Pick another room.`;
        status.className = 'sched-rooms-status is-error';
    } else {
        select.value = wanted;
        status.textContent = `${result.rooms.length} of ${result.total_bookable} rooms available`;
        status.className = 'sched-rooms-status is-ok';
    }
    if (!result.rooms.length) {
        select.disabled = true;
        if (placeholder) placeholder.textContent = 'No chapel rooms available for these dates';
        status.className = 'sched-rooms-status is-error';
        status.textContent = result.next_available
            ? `Next available: ${new Date(result.next_available).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })} — `
            : 'No chapel room frees up in the next 60 days.';
        if (result.next_available) {
            const use = document.createElement('button');
            use.type = 'button';
            use.textContent = 'use this date';
            use.addEventListener('click', () => {
                const startField = document.getElementById('s_scheduled_start');
                const endField = document.getElementById('s_scheduled_end');
                const length = new Date(endField.value) - new Date(startField.value);
                const next = new Date(result.next_available);
                startField.value = localDateTimeValue(next);
                endField.value = localDateTimeValue(new Date(next.getTime() + length));
                checkScheduleAvailability();
            });
            status.appendChild(use);
        }
    } else {
        select.disabled = false;
        if (placeholder) placeholder.textContent = '-- Select Chapel --';
    }
    status.hidden = false;
    // showErrors=true skips the refresh hook, so this can't loop back into refreshScheduleChapelOptions.
    if (select.value) checkScheduleAvailability(true);
}

async function checkScheduleAvailability(showErrors = false) {
    // Any change to the dates (typed or set by code) re-filters the room list.
    if (!showErrors) scheduleChapelOptionsRefresh();
    const chapelId = document.getElementById('s_chapel_id')?.value;
    const start = document.getElementById('s_scheduled_start')?.value;
    const end = document.getElementById('s_scheduled_end')?.value;
    const message = document.getElementById('s_availability_message');
    const reservations = document.getElementById('s_existing_reservations');
    if (!chapelId || !start || !end) {
        message.style.display = 'none';
        reservations.style.display = 'none';
        return true;
    }
    if (new Date(end) <= new Date(start)) {
        message.textContent = 'Expected checkout must be later than scheduled start.';
        message.style.display = 'block';
        message.style.background = 'rgba(185,71,61,0.10)';
        message.style.color = '#b9473d';
        reservations.style.display = 'none';
        return false;
    }

    const query = new URLSearchParams({
        chapel_id: chapelId,
        scheduled_start: start,
        scheduled_end: end,
        exclude_id: document.getElementById('s_schedule_id').value || '0'
    });
    try {
        const response = await fetch(`../api/schedule_availability.php?${query}`, { cache: 'no-store' });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Unable to check availability.');
        const conflicts = result.conflicts || [];
        message.textContent = result.available
            ? 'Chapel is available for this schedule.'
            : (result.message || 'Warning: this chapel is unavailable during the selected time.');
        message.style.display = 'block';
        message.style.background = result.available ? '#dfe7e0' : 'rgba(212,176,106,0.20)';
        message.style.color = result.available ? '#1d322d' : '#6b5220';
        reservations.replaceChildren();
        if (conflicts.length) {
            const title = document.createElement('strong');
            title.textContent = 'Conflicting reservation(s):';
            reservations.appendChild(title);
            const list = document.createElement('ul');
            list.style.margin = '6px 0 0';
            for (const conflict of conflicts) {
                const item = document.createElement('li');
                item.textContent = `${conflict.client_name} · ${conflict.scheduled_start || 'start unavailable'} – ${conflict.scheduled_end || 'end unavailable'} (${conflict.status})`;
                list.appendChild(item);
            }
            reservations.appendChild(list);
            reservations.style.display = 'block';
        } else {
            reservations.style.display = 'none';
        }
        return !!result.available;
    } catch (error) {
        message.textContent = error.message || 'Availability could not be verified. Try again before saving.';
        message.style.display = 'block';
        message.style.background = 'rgba(185,71,61,0.10)';
        message.style.color = '#b9473d';
        reservations.style.display = 'none';
        return !showErrors;
    }
}

/* ═══════════════════════════════════════════════════════════════════════
   CALENDAR OCCUPANCY, FILTERS, DATE DETAILS, ROOM AVAILABILITY SUMMARY
   ═══════════════════════════════════════════════════════════════════════ */
let calendarSchedules = [];
let calendarSelectedDate = null;
let calendarScheduleDateMap = new WeakMap();

const calendarRoomClasses = new Map(
    Array.from(document.querySelectorAll('#calendarChapelFilter option[data-room-class]'),
        option => [option.value, option.dataset.roomClass])
);
const CALENDAR_ROOM_COLORS = window.CALENDAR_ROOM_COLORS || {};
const CALENDAR_ROOM_NAMES  = window.CALENDAR_ROOM_NAMES  || {};

function calendarDateKey(value) {
    const match = String(value || '').match(/^(\d{4}-\d{2}-\d{2})/);
    return match ? match[1] : '';
}

function calendarDateKeys(schedule) {
    if (calendarScheduleDateMap.has(schedule)) return calendarScheduleDateMap.get(schedule);
    const startValue = schedule.scheduled_start || `${schedule.date || ''} 00:00:00`;
    const endValue = schedule.scheduled_end || `${schedule.date || ''} 23:59:59`;
    let first = calendarDateKey(startValue);
    let last = calendarDateKey(endValue);
    if (!first || !last) return [];
    const endTime = String(endValue).match(/[T ](\d{2}):(\d{2})(?::(\d{2}))?/);
    if (endTime && endTime[1] === '00' && endTime[2] === '00'
        && (!endTime[3] || endTime[3] === '00') && last > first) {
        const previous = new Date(`${last}T00:00:00Z`);
        previous.setUTCDate(previous.getUTCDate() - 1);
        last = previous.toISOString().slice(0, 10);
    }
    const visibleDates = Array.from(document.querySelectorAll('.cal-day[data-date]'), d => d.dataset.date).sort();
    if (!visibleDates.length) return [];
    first = first < visibleDates[0] ? visibleDates[0] : first;
    last = last > visibleDates[visibleDates.length - 1] ? visibleDates[visibleDates.length - 1] : last;
    if (first > last) return [];
    const cursor = new Date(`${first}T00:00:00Z`);
    const finalDate = new Date(`${last}T00:00:00Z`);
    const keys = [];
    while (cursor <= finalDate) {
        keys.push(cursor.toISOString().slice(0, 10));
        cursor.setUTCDate(cursor.getUTCDate() + 1);
    }
    calendarScheduleDateMap.set(schedule, keys);
    return keys;
}

function calendarRoomClass(chapelId) {
    return calendarRoomClasses.get(String(chapelId)) || 'room-extra-1';
}

function calendarScheduleStatus(schedule) {
    const reservationStatus = String(schedule.reservation_status || '').toLowerCase();
    if (['cancelled', 'canceled', 'deleted'].includes(reservationStatus)) return reservationStatus;
    return String(schedule.status || '').toLowerCase();
}

function calendarStatusClass(status) {
    status = String(status || '').toLowerCase();
    if (['cancelled', 'canceled'].includes(status)) return 'status-cancelled';
    if (status === 'completed') return 'status-completed';
    if (status === 'pending')   return 'status-pending';
    if (status === 'confirmed') return 'status-confirmed';
    if (status === 'occupied' || status === 'ongoing') return 'status-ongoing';
    return 'status-confirmed';
}

function filteredCalendarSchedules() {
    const roomFilter = document.getElementById('calendarChapelFilter')?.value || 'all';
    const statusFilter = document.getElementById('calendarStatusFilter')?.value || 'all';
    return calendarSchedules.filter(schedule =>
        (roomFilter === 'all' || String(schedule.chapel_id) === roomFilter)
        && (statusFilter === 'all'
            ? !['cancelled', 'canceled', 'deleted'].includes(calendarScheduleStatus(schedule))
            : calendarScheduleStatus(schedule) === statusFilter)
    );
}

function renderCalendarOccupancy() {
    const byDate = new Map();
    for (const schedule of filteredCalendarSchedules().filter(item => !['cancelled', 'canceled', 'deleted'].includes(calendarScheduleStatus(item)))) {
        for (const date of calendarDateKeys(schedule)) {
            const records = byDate.get(date) || [];
            records.push(schedule);
            byDate.set(date, records);
        }
    }
    document.querySelectorAll('.cal-day[data-date]').forEach(day => {
        const schedules = byDate.get(day.dataset.date) || [];
        const container = day.querySelector('.cal-day-indicators');
        if (!container) return;
        container.replaceChildren();
        const roomStates = new Map();
        schedules.forEach(schedule => {
            const room = String(schedule.chapel_id);
            const status = calendarScheduleStatus(schedule);
            const existing = roomStates.get(room) || { count: 0, status };
            existing.count++;
            roomStates.set(room, existing);
        });
        for (const [roomId, info] of roomStates) {
            const dot = document.createElement('span');
            dot.className = `cal-room-indicator ${calendarRoomClass(roomId)} ${calendarStatusClass(info.status)}`;
            dot.title = `${info.count} schedule${info.count === 1 ? '' : 's'} · ${CALENDAR_ROOM_NAMES[roomId] || 'Room'}`;
            dot.textContent = CALENDAR_ROOM_NAMES[roomId] || 'Room';
            dot.style.setProperty('--room', CALENDAR_ROOM_COLORS[roomId] || '#8b5cf6');
            container.appendChild(dot);
        }
        if (schedules.length > roomStates.size) {
            const badge = document.createElement('span');
            badge.className = 'cal-room-count';
            badge.textContent = String(schedules.length);
            badge.title = `${schedules.length} total bookings`;
            container.appendChild(badge);
        }
        day.classList.toggle('has-occupancy', schedules.length > 0);
        day.classList.toggle('is-selected', day.dataset.date === calendarSelectedDate);
        day.setAttribute('aria-label', `${day.dataset.date}${schedules.length ? `, ${schedules.length} schedule${schedules.length === 1 ? '' : 's'}` : ', no scheduled occupancy'}`);
    });
    renderCalendarDateDetails();
}

function renderCalendarDateDetails() {
    const title = document.getElementById('calendarSelectedDateTitle');
    const list = document.getElementById('calendarDateScheduleList');
    const availBox = document.getElementById('calendarRoomAvailability');
    const availList = document.getElementById('calendarRoomAvailabilityList');
    if (!title || !list) return;
    if (!calendarSelectedDate) {
        title.textContent = 'Select a date to view room schedules';
        list.innerHTML = '<p class="no-sched">Choose a date on the calendar to review its occupancy schedule.</p>';
        if (availBox) availBox.style.display = 'none';
        return;
    }
    const selectedDate = new Date(`${calendarSelectedDate}T00:00:00Z`);
    title.textContent = new Intl.DateTimeFormat('en-US', {
        timeZone: 'UTC', month: 'long', day: 'numeric', year: 'numeric'
    }).format(selectedDate) + ' · Room schedules';

    const records = filteredCalendarSchedules()
        .filter(schedule => calendarDateKeys(schedule).includes(calendarSelectedDate))
        .sort((a, b) => String(a.scheduled_start || '').localeCompare(String(b.scheduled_start || '')));

    list.replaceChildren();
    if (!records.length) {
        const empty = document.createElement('p');
        empty.className = 'no-sched';
        empty.textContent = 'No room schedules for this date with the selected filters.';
        list.appendChild(empty);
    } else {
        records.forEach(schedule => list.appendChild(buildScheduleCard(schedule)));
    }

    if (availBox && availList) {
        const summary = buildRoomAvailabilitySummary(records);
        availList.replaceChildren();
        summary.forEach(item => {
            const row = document.createElement('div');
            row.className = 'calendar-room-availability-row';
            const dot = document.createElement('span');
            dot.className = `cal-room-dot ${calendarRoomClass(item.chapelId)}`;
            const name = document.createElement('span');
            name.className = 'calendar-room-availability-name';
            name.textContent = item.chapelName;
            const state = document.createElement('span');
            state.className = `calendar-room-availability-state state-${item.state}`;
            state.textContent = item.label;
            row.append(dot, name, state);
            availList.appendChild(row);
        });
        availBox.style.display = summary.length ? 'block' : 'none';
    }
}

function buildScheduleCard(schedule) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = `calendar-date-schedule ${calendarRoomClass(schedule.chapel_id)}`;
    const status = calendarScheduleStatus(schedule);
    const start = parseChapelDate(schedule.scheduled_start);
    const end = parseChapelDate(schedule.scheduled_end);
    const checkIn  = parseChapelDate(schedule.time_in);

    const head = document.createElement('div');
    head.className = 'calendar-date-schedule-head';
    const name = document.createElement('strong');
    name.textContent = schedule.family_name || schedule.client_name || 'Family';
    const room = document.createElement('span');
    room.className = 'calendar-date-schedule-room';
    room.textContent = schedule.chapel_name || 'Room';
    const statusPill = document.createElement('span');
    statusPill.className = `calendar-date-schedule-status ${calendarStatusClass(status)}`;
    statusPill.textContent = status.replaceAll('_', ' ');
    head.append(name, room, statusPill);

    const timing = document.createElement('div');
    timing.className = 'calendar-date-schedule-timing';
    timing.textContent = `${chapelDateLabel(schedule.scheduled_start)} → ${chapelDateLabel(schedule.scheduled_end)}`
        + (start && end ? ` · ${chapelDuration(end - start)}` : '');

    const actual = document.createElement('div');
    actual.className = 'calendar-date-schedule-actual';
    const inTxt  = checkIn  ? chapelDateLabel(schedule.time_in)  : 'Not yet checked in';
    actual.textContent = `Check-in: ${inTxt}`;

    button.append(head, timing, actual);

    if (checkIn && end) {
        const now = Date.now();
        const endMs = end.getTime();
        if (endMs > now && endMs - now <= 3600 * 1000) {
            const warn = document.createElement('div');
            warn.className = 'calendar-date-schedule-warning due-soon';
            warn.textContent = `⏰ Wake ends within ${chapelDuration(endMs - now)}`;
            button.appendChild(warn);
        }
    }

    button.addEventListener('click', () => showCalendarScheduleDetails(schedule));
    return button;
}

function buildRoomAvailabilitySummary(records) {
    const result = [];
    const selectedDate = calendarSelectedDate;
    if (!selectedDate) return result;
    const dayStart = new Date(`${selectedDate}T00:00:00+08:00`);
    const dayEnd   = new Date(dayStart.getTime() + 24 * 3600 * 1000);
    const roomMap = new Map();

    for (const schedule of calendarSchedules) {
        const status = calendarScheduleStatus(schedule);
        if (['cancelled', 'canceled', 'deleted'].includes(status)) continue;
        const roomId = Number(schedule.chapel_id);
        if (!roomId) continue;
        const start = parseChapelDate(schedule.scheduled_start);
        const end   = parseChapelDate(schedule.scheduled_end);
        if (!start || !end) continue;
        const overlapsDay = start < dayEnd && end > dayStart;
        if (!overlapsDay) continue;
        if (!roomMap.has(roomId)) {
            roomMap.set(roomId, {
                chapelId: roomId,
                chapelName: schedule.chapel_name || CALENDAR_ROOM_NAMES[roomId] || `Room ${roomId}`,
                state: 'reserved',
                label: 'Reserved',
            });
        }
        const entry = roomMap.get(roomId);
        const checkIn = schedule.time_in ? parseChapelDate(schedule.time_in) : null;
        if (checkIn && end > new Date()) {
            entry.state = 'occupied';
            entry.label = 'Occupied';
        } else if (!checkIn && entry.state === 'reserved') {
            const coversWholeDay = start <= dayStart && end >= dayEnd;
            entry.label = coversWholeDay ? 'Reserved (full day)' : 'Reserved (partial day)';
        }
    }

    for (const [id, name] of Object.entries(CALENDAR_ROOM_NAMES)) {
        const roomId = Number(id);
        if (roomMap.has(roomId)) continue;
        roomMap.set(roomId, { chapelId: roomId, chapelName: name, state: 'available', label: 'Available' });
    }

    const order = { occupied: 0, reserved: 1, available: 2 };
    return Array.from(roomMap.values()).sort((a, b) => {
        const sa = order[a.state] ?? 9;
        const sb = order[b.state] ?? 9;
        if (sa !== sb) return sa - sb;
        return a.chapelName.localeCompare(b.chapelName);
    });
}

function showCalendarScheduleDetails(schedule) {
    const body = document.getElementById('calendarScheduleDetailsBody');
    document.getElementById('calendarScheduleDetailsTitle').textContent =
        `${schedule.chapel_name || 'Room'} — ${schedule.family_name || schedule.client_name || 'Schedule'}`;
    body.replaceChildren();
    const start = parseChapelDate(schedule.scheduled_start);
    const end   = parseChapelDate(schedule.scheduled_end);
    const checkIn  = parseChapelDate(schedule.time_in);
    const now = new Date();
    const remainingMs = end && checkIn && end > now ? end - now : null;

    const fields = [
        ['Schedule ID', schedule.id],
        ['Room', schedule.chapel_name],
        ['Family / Client', schedule.family_name || schedule.client_name],
        ['Service', schedule.service_name],
        ['Status', calendarScheduleStatus(schedule)],
        ['Scheduled check-in', chapelDateLabel(schedule.scheduled_start)],
        ['Wake end', chapelDateLabel(schedule.scheduled_end)],
        ['Total duration', start && end ? chapelDuration(end - start) : '—'],
        ['Actual check-in', checkIn ? chapelDateLabel(schedule.time_in) : 'Not yet checked in'],
        ['Remaining', remainingMs === null ? '—' : chapelDuration(remainingMs) + ' remaining'],
        ['Extension', Number(schedule.is_extended) ? `Extended (${schedule.extension_count || 1})` : 'No extension recorded'],
        ['Embalmer', schedule.embalmer_name],
        ['Driver', schedule.driver_name],
        ['Reservation ID', schedule.reservation_id]
    ];
    const details = document.createElement('dl');
    details.className = 'chapel-detail-list';
    fields.forEach(([label, value]) => {
        if (value === null || value === undefined || value === '') return;
        const row = document.createElement('div');
        const term = document.createElement('dt');
        term.textContent = label;
        const description = document.createElement('dd');
        description.textContent = String(value);
        row.append(term, description);
        details.appendChild(row);
    });
    body.appendChild(details);
    openModal('calendarScheduleDetailsModal');
}

function filterCalendarEvents() {
    renderCalendarOccupancy();
}

document.addEventListener('click', event => {
    const day = event.target.closest('.cal-day[data-date]');
    if (!day) return;
    calendarSelectedDate = day.dataset.date;
    document.querySelectorAll('.cal-day.is-selected').forEach(item => item.classList.remove('is-selected'));
    day.classList.add('is-selected');
    renderCalendarDateDetails();
});
document.addEventListener('keydown', event => {
    const day = event.target.closest('.cal-day[data-date]');
    if (day && (event.key === 'Enter' || event.key === ' ')) {
        event.preventDefault();
        day.click();
    }
});

document.getElementById('s_chapel_id')?.addEventListener('change', () => checkScheduleAvailability());
document.getElementById('s_scheduled_start')?.addEventListener('change', () => checkScheduleAvailability());
document.getElementById('s_scheduled_end')?.addEventListener('change', () => checkScheduleAvailability());

/* ═══════════════════════════════════════════════════════════════════════
   ALL SCHEDULES — Active / History tabs + filter + search + pagination
   ═══════════════════════════════════════════════════════════════════════ */
let scheduleBucket = 'active';       // 'active' | 'history'
let schedulePage   = 1;
const schedulePageSize = 5;

function switchScheduleTab(bucket) {
    scheduleBucket = bucket === 'history' ? 'history' : 'active';
    document.querySelectorAll('.sched-tab').forEach(tab => {
        const on = tab.dataset.bucket === scheduleBucket;
        tab.classList.toggle('is-active', on);
        tab.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    schedulePage = 1;
    filterSchedules(true);
}

function filterSchedules(resetPage = true) {
    const statusEl = document.getElementById('schedStatusFilter');
    const searchEl = document.getElementById('schedSearch');
    if (!statusEl || !searchEl) return;
    const statusVal = statusEl.value;
    const searchVal = searchEl.value.trim().toLowerCase();

    const rows = Array.from(document.querySelectorAll('#schedAllTable tbody tr'));

    const matchingRows = rows.filter(row => {
        if (row.dataset.bucket !== scheduleBucket) return false;
        if (statusVal !== 'all' && row.dataset.status !== statusVal) return false;
        if (searchVal && !row.dataset.family.includes(searchVal))   return false;
        return true;
    });

    const totalPages = Math.max(1, Math.ceil(matchingRows.length / schedulePageSize));
    if (resetPage) schedulePage = 1;
    schedulePage = Math.min(Math.max(1, schedulePage), totalPages);

    const firstRow   = (schedulePage - 1) * schedulePageSize;
    const visibleSet = new Set(matchingRows.slice(firstRow, firstRow + schedulePageSize));

    rows.forEach(row => {
        row.style.display = (row.dataset.bucket === scheduleBucket && visibleSet.has(row)) ? '' : 'none';
    });

    const pagination = document.getElementById('schedPagination');
    const emptyState = document.getElementById('schedEmptyState');
    if (emptyState) emptyState.style.display = matchingRows.length ? 'none' : 'block';

    if (!pagination) return;
    pagination.innerHTML = `
        <span class="sched-page-info">${matchingRows.length ? firstRow + 1 : 0}-${Math.min(firstRow + schedulePageSize, matchingRows.length)} of ${matchingRows.length}</span>
        <button type="button" class="sched-page-btn" ${schedulePage <= 1 ? 'disabled' : ''} onclick="changeSchedulePage(-1)">Previous</button>
        <span class="sched-page-number">Page ${schedulePage} of ${totalPages}</span>
        <button type="button" class="sched-page-btn" ${schedulePage >= totalPages ? 'disabled' : ''} onclick="changeSchedulePage(1)">Next</button>`;
}

function changeSchedulePage(direction) {
    schedulePage += direction;
    filterSchedules(false);
}

// Initialise on Active tab
switchScheduleTab('active');

async function reviewScheduleChangeRequest(id, decision) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const res = await makeRequest('api/schedule_change_requests.php', 'POST', { id, decision, csrf_token: csrfToken });
    if (res && res.success) {
        showToast('Request ' + decision + 'd', 'success');
        const row = document.getElementById('scrq-' + id);
        if (row) row.remove();
        refreshLiveData();
    } else {
        showToast((res && res.message) || 'Failed to process request', 'error');
    }
}

async function refreshLiveData() {
    try {
        const resp = await fetch(window.location.href, { cache: 'no-store' });
        if (!resp.ok) return;
        const html = await resp.text();
        const doc  = new DOMParser().parseFromString(html, 'text/html');

        const newChapelMap = doc.getElementById('chapelMap');
        const curChapelMap = document.getElementById('chapelMap');
        if (newChapelMap && curChapelMap) curChapelMap.replaceWith(newChapelMap);

        const newCalendarGrid = doc.querySelector('.cal-grid');
        const curCalendarGrid = document.querySelector('.cal-grid');
        if (newCalendarGrid && curCalendarGrid) curCalendarGrid.replaceWith(newCalendarGrid);
        filterCalendarEvents();

        const newTbody = doc.querySelector('#schedAllTable tbody');
        const curTbody = document.querySelector('#schedAllTable tbody');
        if (newTbody && curTbody) {
            curTbody.replaceWith(newTbody);
            const newActiveCount  = doc.querySelector('#schedActiveCount');
            const newHistoryCount = doc.querySelector('#schedHistoryCount');
            const newTotalBadge   = doc.querySelector('#schedTotalBadge');
            const curActiveCount  = document.getElementById('schedActiveCount');
            const curHistoryCount = document.getElementById('schedHistoryCount');
            const curTotalBadge   = document.getElementById('schedTotalBadge');
            if (newActiveCount  && curActiveCount)  curActiveCount.textContent  = newActiveCount.textContent;
            if (newHistoryCount && curHistoryCount) curHistoryCount.textContent = newHistoryCount.textContent;
            if (newTotalBadge   && curTotalBadge)   curTotalBadge.textContent   = newTotalBadge.textContent;
            filterSchedules(false);
        }
        await refreshChapelMonitoring();
    } catch (e) { console.error('Live refresh failed', e); }
}

async function refreshChapelMonitoring() {
    try {
        const search = new URLSearchParams(window.location.search);
        const period = new URLSearchParams({
            month: search.get('month') || String(new Date().getMonth() + 1),
            year: search.get('year') || String(new Date().getFullYear())
        });
        const response = await fetch(`../api/chapel_monitor.php?${period}`, { cache: 'no-store' });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Could not refresh chapel statuses.');
        calendarSchedules = result.calendar || [];
        calendarScheduleDateMap = new WeakMap();
        renderCalendarOccupancy();
        // Server-rendered cards (same partial + Chapel::buildCard status as the page). Cards whose status
        // didn't change keep their element, so only real changes animate (background transition .3s).
        if (result.map_html) {
            const fresh = new DOMParser().parseFromString(result.map_html, 'text/html').getElementById('chapelMap');
            const current = document.getElementById('chapelMap');
            if (fresh && current) {
                current.querySelector('.chapel-legend')?.replaceWith(fresh.querySelector('.chapel-legend'));
                const grid = current.querySelector('.chapel-map-grid');
                const existing = new Map(Array.from(grid.children).map(el => [el.dataset.chapelId, el]));
                const ordered = Array.from(fresh.querySelector('.chapel-map-grid').children).map(next => {
                    const old = existing.get(next.dataset.chapelId);
                    if (!old) return next;
                    // Morph in place: swap the class first so the color transitions, then the content.
                    old.className = next.className;
                    old.dataset.cardStatus = next.dataset.cardStatus;
                    old.setAttribute('aria-label', next.getAttribute('aria-label') || '');
                    if (old.innerHTML !== next.innerHTML) old.innerHTML = next.innerHTML;
                    return old;
                });
                grid.replaceChildren(...ordered);
                // Holding rooms: replace the whole panel (added, changed or gone).
                const freshHolding = fresh.querySelector('.holding-panel');
                const currentHolding = current.querySelector('.holding-panel');
                if (freshHolding && currentHolding) currentHolding.replaceWith(freshHolding);
                else if (freshHolding) current.appendChild(freshHolding);
                else if (currentHolding) currentHolding.remove();
            }
        }
        const availableNames = result.data
            .filter(chapel => !chapel.is_holding && String(chapel.status || '').toLowerCase() === 'available')
            .map(chapel => chapel.name);
        const count = document.querySelector('.summary-row .summary-lbl strong');
        const names = document.querySelector('.summary-row .summary-sub');
        if (count) count.textContent = String(availableNames.length);
        if (names) names.textContent = availableNames.join(', ') || 'None';

        const alerts = [];
        const now = Date.now();
        if (Number(result.extension_requests) > 0) {
            alerts.push(`${result.extension_requests} chapel extension request${Number(result.extension_requests) === 1 ? '' : 's'} awaiting approval.`);
        }
        for (const chapel of result.data) {
            const active = chapel.active_schedule;
            if (!active) continue;
            const start = active.scheduled_start ? new Date(active.scheduled_start.replace(' ', 'T')).getTime() : NaN;
            const end = active.scheduled_end ? new Date(active.scheduled_end.replace(' ', 'T')).getTime() : NaN;
            if (!active.time_in && Number.isFinite(start) && start >= now && start - now <= 60 * 60 * 1000) {
                alerts.push(`${chapel.name}: check-in for ${active.family_name || active.client_name || 'Family'} is due soon.`);
            }
            if (active.time_in && Number.isFinite(end) && end > now && end - now <= 60 * 60 * 1000) {
                alerts.push(`${chapel.name}: wake ends within one hour.`);
            }
            if (active.is_extended && Number(active.extension_count) > 0) {
                alerts.push(`${chapel.name}: extension logged through ${active.scheduled_end || 'the updated expected checkout'}.`);
            }
        }
        const activeCalendarSchedules = (result.calendar || [])
            .filter(schedule => ['pending', 'confirmed'].includes(String(schedule.status).toLowerCase())
                && !['cancelled', 'canceled', 'deleted'].includes(String(schedule.reservation_status || '').toLowerCase()))
            .sort((left, right) => String(left.scheduled_start).localeCompare(String(right.scheduled_start)));
        for (let index = 0; index < activeCalendarSchedules.length; index++) {
            const current = activeCalendarSchedules[index];
            const currentEnd = new Date(String(current.scheduled_end || '').replace(' ', 'T')).getTime();
            for (let nextIndex = index + 1; nextIndex < activeCalendarSchedules.length; nextIndex++) {
                const next = activeCalendarSchedules[nextIndex];
                if (Number(next.chapel_id) !== Number(current.chapel_id)) continue;
                const nextStart = new Date(String(next.scheduled_start || '').replace(' ', 'T')).getTime();
                if (Number.isFinite(currentEnd) && Number.isFinite(nextStart) && nextStart < currentEnd) {
                    alerts.push(`${current.chapel_name || 'Chapel'}: existing schedules for ${current.family_name || 'Family'} and ${next.family_name || 'Family'} overlap.`);
                    break;
                }
            }
        }
        const alertPanel = document.getElementById('chapelMonitoringAlerts');
        alertPanel.replaceChildren();
        if (alerts.length) {
            const heading = document.createElement('strong');
            heading.textContent = 'Chapel monitoring alerts';
            alertPanel.appendChild(heading);
            const list = document.createElement('ul');
            list.style.margin = '6px 0 0';
            alerts.forEach(alert => {
                const item = document.createElement('li');
                item.textContent = alert;
                list.appendChild(item);
            });
            alertPanel.appendChild(list);
            if (Number(result.extension_requests) > 0 && window.CAN_APPROVE_SCHEDULE_CHANGES) {
                const review = document.createElement('button');
                review.type = 'button';
                review.className = 'btn btn-primary';
                review.style.marginTop = '8px';
                review.textContent = 'Reload to review extension requests';
                review.addEventListener('click', () => window.location.reload());
                alertPanel.appendChild(review);
            }
            alertPanel.style.display = 'block';
        } else {
            alertPanel.style.display = 'none';
        }
    } catch (error) {
        console.error('Chapel monitor polling failed:', error);
    }
}

refreshChapelMonitoring();
setInterval(refreshChapelMonitoring, 15000);
</script>

<style>
/* ═══════════════════════════════════════════════════════════════════
   SCHEDULING — minimalist redesign (system colors only)
   ═══════════════════════════════════════════════════════════════════ */
:root {
    --sg-green: var(--primary-green, var(--color-primary));
    --sg-green-dark: var(--primary-dark, var(--color-primary-hover));
    --sg-gold: var(--primary-gold, var(--color-accent));
    --sg-gold-ink: #6b5220;
    --sg-gold-tint: rgba(212, 176, 106, 0.20);
    --sg-bg: var(--bg-light, #f3efe9);
    --sg-soft: var(--bg-soft, #ece6df);
    --sg-powder: var(--bg-powder, #dfe7e0);
    --sg-ivory: #faf8f4;
    --sg-ink: var(--text-dark, #101c1b);
    --sg-muted: var(--text-light, #455b57);
    --sg-faint: #8a9591;
    --sg-gray: #9aa6a2;
    --sg-border: var(--border-color, #d7cfc2);
    --sg-hairline: rgba(215, 207, 194, 0.55);
    --sg-red: var(--danger-red, var(--color-danger));
    --sg-red-tint: rgba(185, 71, 61, 0.10);
    --sg-radius: 16px;
    --sg-radius-sm: 10px;
    --sg-shadow: 0 1px 2px rgba(16, 28, 27, 0.04);
    --sg-shadow-pop: 0 16px 40px rgba(16, 28, 27, 0.14);
    --sg-focus: 0 0 0 3px rgba(29, 50, 45, 0.18);
}

.sr-only {
    position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
    overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0;
}

.sched-page { display: flex; flex-direction: column; gap: 20px; color: var(--sg-ink); }
.sched-page-after { max-width: 1400px; margin-top: 20px; }

/* ── Page header ─────────────────────────────────────────────── */
.sched-page-header { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 16px; }
.sched-page-heading h2 { margin: 0; font-size: 28px; font-weight: 700; letter-spacing: -0.02em; color: var(--sg-ink); }
.sched-page-heading p { margin: 4px 0 0; font-size: 15px; color: var(--sg-muted); }
.sched-page-actions { margin-left: auto; display: flex; flex-wrap: wrap; gap: 10px; }

/* ── Buttons ─────────────────────────────────────────────────── */
.sched-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    height: 40px; padding: 0 16px; border-radius: var(--sg-radius-sm);
    font: inherit; font-size: 14px; font-weight: 600; line-height: 1;
    text-decoration: none; cursor: pointer; white-space: nowrap;
    transition: background 150ms ease, box-shadow 150ms ease, color 150ms ease;
}
.sched-btn-primary { background: var(--sg-green); color: #fff; border: 1px solid var(--sg-green); }
.sched-btn-primary:hover { background: var(--sg-green-dark); color: #fff; }
.sched-btn-secondary { background: #fff; color: var(--sg-green); border: 1px solid var(--sg-border); }
.sched-btn-secondary:hover { background: var(--sg-bg); color: var(--sg-green); }
.sched-btn-sm { height: 34px; padding: 0 14px; font-size: 13px; }
.sched-btn:focus-visible, .cal-arrow:focus-visible, .cal-today-btn:focus-visible,
.sched-tab:focus-visible, .sched-page-btn:focus-visible, .sched-edit-btn:focus-visible { outline: none; box-shadow: var(--sg-focus); }

/* ── Banners / alerts ────────────────────────────────────────── */
.sched-banner {
    display: flex; flex-wrap: wrap; align-items: center; gap: 14px;
    padding: 14px 16px; border-radius: 14px;
    background: var(--sg-gold-tint); border: 1px solid rgba(212, 176, 106, 0.45);
}
.sched-banner-icon {
    width: 36px; height: 36px; border-radius: 50%; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    background: rgba(212, 176, 106, 0.30); color: var(--sg-gold-ink);
}
.sched-banner-text { display: flex; flex-direction: column; gap: 2px; flex: 1 1 260px; }
.sched-banner-text strong { font-size: 14px; color: var(--sg-ink); }
.sched-banner-text span { font-size: 13px; color: var(--sg-gold-ink); }

.sched-alerts {
    padding: 14px 16px; border-radius: 14px; font-size: 14px; color: var(--sg-ink);
    background: #fff; border: 1px solid rgba(212, 176, 106, 0.55); border-left: 4px solid var(--sg-gold);
}
.sched-alerts strong { color: var(--sg-gold-ink); }
.sched-alerts ul { padding-left: 18px; color: var(--sg-muted); }
.sched-alerts li { margin: 2px 0; }

/* ── Layout ──────────────────────────────────────────────────── */
.sched-layout { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 20px; align-items: start; }
.sched-side { display: flex; flex-direction: column; gap: 20px; min-width: 0; position: sticky; top: 16px; }

/* ── Cards ───────────────────────────────────────────────────── */
.sched-card {
    background: #fff; border: 1px solid var(--sg-hairline); border-radius: var(--sg-radius);
    box-shadow: var(--sg-shadow); padding: 20px; min-width: 0;
}
.sched-card-header { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
.sched-card-header--split { justify-content: space-between; flex-wrap: wrap; }
.sched-title { font-size: 16px; font-weight: 600; color: var(--sg-ink); letter-spacing: -0.01em; }
.sched-subtitle { font-size: 13px; font-weight: 600; color: var(--sg-muted); margin: 18px 0 8px; }
.sched-card-hint { margin-left: auto; font-size: 12px; color: var(--sg-faint); }
.sched-card-desc { margin: -6px 0 14px; font-size: 13px; color: var(--sg-muted); }
.sched-icon {
    width: 30px; height: 30px; border-radius: 9px; flex-shrink: 0;
    display: inline-flex; align-items: center; justify-content: center;
    background: var(--sg-powder); color: var(--sg-green);
}
.sched-head-title { display: flex; align-items: center; gap: 8px; }
.sched-head-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.sched-count-badge {
    display: inline-flex; align-items: center; height: 22px; padding: 0 9px; border-radius: 999px;
    background: var(--sg-soft); color: var(--sg-muted); font-size: 12px; font-weight: 600;
}
.no-sched { margin: 0; padding: 18px 12px; text-align: center; font-size: 13px; color: var(--sg-muted); }

/* ── Calendar toolbar ────────────────────────────────────────── */
.calendar-card { padding: 0; overflow: hidden; }
.cal-toolbar {
    display: flex; flex-wrap: wrap; align-items: center; gap: 12px;
    padding: 14px 18px; border-bottom: 1px solid var(--sg-soft);
}
.cal-nav { display: flex; align-items: center; gap: 8px; }
.cal-arrow {
    width: 34px; height: 34px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center;
    background: var(--sg-bg); color: var(--sg-ink); text-decoration: none; transition: background 150ms ease;
}
.cal-arrow:hover { background: var(--sg-soft); color: var(--sg-ink); }
.cal-month-lbl { margin: 0 6px; font-size: 19px; font-weight: 700; letter-spacing: -0.01em; color: var(--sg-ink); }
.cal-today-btn {
    height: 30px; padding: 0 12px; border-radius: 8px; border: 1px solid var(--sg-border);
    display: inline-flex; align-items: center; font-size: 13px; font-weight: 500;
    color: var(--sg-ink); background: #fff; text-decoration: none;
}
.cal-today-btn:hover { background: var(--sg-bg); color: var(--sg-ink); }
.cal-filters { margin-left: auto; display: flex; flex-wrap: wrap; gap: 8px; }

/* ── Calendar grid ───────────────────────────────────────────── */
.cal-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); }
.cal-dow {
    padding: 10px 12px; font-size: 12px; font-weight: 600; color: var(--sg-muted);
    border-bottom: 1px solid var(--sg-soft); background: #fff;
}
.cal-day {
    position: relative; display: flex; flex-direction: column; align-items: stretch; gap: 4px;
    min-height: 108px; padding: 8px; box-sizing: border-box; text-align: left;
    font: inherit; color: var(--sg-ink); background: #fff; cursor: pointer;
    border: 0; border-right: 1px solid var(--sg-soft); border-bottom: 1px solid var(--sg-soft);
    border-radius: 0; transition: background 120ms ease;
}
.cal-grid > :nth-child(7n) { border-right: 0; }
.cal-day:hover:not(.other-month) { background: var(--sg-ivory); }
.cal-day.other-month { background: var(--sg-ivory); cursor: default; }
.cal-day.is-selected { background: rgba(223, 231, 224, 0.45); box-shadow: inset 0 0 0 2px var(--sg-green); }
.cal-day:focus-visible { outline: none; box-shadow: inset 0 0 0 2px var(--sg-green), var(--sg-focus); }
.cal-num {
    align-self: flex-start; min-width: 26px; height: 26px; padding: 0 6px; box-sizing: border-box;
    display: inline-flex; align-items: center; justify-content: center; border-radius: 999px;
    font-size: 13px; font-weight: 500; color: var(--sg-ink);
}
.cal-day.cal-today .cal-num { background: var(--sg-green); color: #fff; font-weight: 700; }
.cal-day.other-month .cal-num { color: #b3bbb8; }

.cal-day-indicators { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.cal-room-indicator {
    display: block; min-width: 0; padding: 3px 7px; border-radius: 5px;
    font-size: 11px; font-weight: 600; line-height: 1.35;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    background: var(--sg-powder); color: var(--sg-green); border-left: 3px solid var(--sg-green);
}
.cal-room-indicator.status-pending   { background: var(--sg-gold-tint); color: var(--sg-gold-ink); border-left-color: var(--sg-gold); }
.cal-room-indicator.status-confirmed { background: var(--sg-powder); color: var(--sg-green); border-left-color: var(--sg-green); }
.cal-room-indicator.status-ongoing   { background: var(--sg-green); color: #fff; border-left-color: var(--sg-green-dark); }
.cal-room-indicator.status-completed { background: var(--sg-soft); color: var(--sg-muted); border-left-color: var(--sg-gray); }
.cal-room-indicator.status-cancelled { background: #fff; color: var(--sg-faint); border-left-color: var(--sg-red); text-decoration: line-through; }
.cal-room-count {
    align-self: flex-start; padding: 1px 7px; border-radius: 999px;
    font-size: 11px; font-weight: 600; color: var(--sg-muted); background: var(--sg-bg);
}

/* ── Legend ──────────────────────────────────────────────────── */
.cal-legend {
    display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px;
    padding: 12px 18px; font-size: 12px; color: var(--sg-muted);
}
.cal-legend-item { display: inline-flex; align-items: center; gap: 6px; }
.cal-legend-hint { margin-left: auto; color: var(--sg-faint); }
.cal-status-dot { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.cal-status-dot.status-pending   { background: var(--sg-gold-tint); box-shadow: inset 3px 0 0 var(--sg-gold); }
.cal-status-dot.status-confirmed { background: var(--sg-powder); box-shadow: inset 3px 0 0 var(--sg-green); }
.cal-status-dot.status-ongoing   { background: var(--sg-green); }
.cal-status-dot.status-completed { background: var(--sg-soft); box-shadow: inset 3px 0 0 var(--sg-gray); }
.cal-status-dot.status-cancelled { background: #fff; box-shadow: inset 0 0 0 1px var(--sg-border), inset 3px 0 0 var(--sg-red); }

/* Room color dots are no longer used for meaning: neutral marker only */
.cal-room-dot {
    width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; display: inline-block;
    background: transparent; box-shadow: inset 0 0 0 1.5px var(--sg-gray);
}

/* ── Selected date panel ─────────────────────────────────────── */
.calendar-date-details .sched-card-header { margin-bottom: 12px; }
.calendar-date-schedule-list { display: flex; flex-direction: column; gap: 10px; }
.calendar-date-schedule {
    display: flex; flex-direction: column; gap: 4px; width: 100%;
    padding: 12px 12px 12px 14px; text-align: left; font: inherit; cursor: pointer;
    background: var(--sg-ivory); border: 1px solid var(--sg-soft); border-left: 3px solid var(--sg-green);
    border-radius: 12px; transition: background 150ms ease, box-shadow 150ms ease;
}
.calendar-date-schedule:has(.status-pending)   { border-left-color: var(--sg-gold); }
.calendar-date-schedule:has(.status-completed) { border-left-color: var(--sg-gray); }
.calendar-date-schedule:has(.status-cancelled) { border-left-color: var(--sg-red); }
.calendar-date-schedule:hover { background: #fff; box-shadow: 0 4px 14px rgba(16, 28, 27, 0.06); }
.calendar-date-schedule:focus-visible { outline: none; box-shadow: var(--sg-focus); }
.calendar-date-schedule-head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; }
.calendar-date-schedule-head strong { font-size: 14px; font-weight: 600; color: var(--sg-ink); }
.calendar-date-schedule-room {
    font-size: 12px; font-weight: 500; color: var(--sg-muted);
    padding: 1px 8px; border-radius: 999px; background: #fff; border: 1px solid var(--sg-soft);
}
.calendar-date-schedule-status {
    margin-left: auto; padding: 2px 9px; border-radius: 999px;
    font-size: 11px; font-weight: 600; text-transform: capitalize;
    background: var(--sg-powder); color: var(--sg-green);
}
.calendar-date-schedule-status.status-pending   { background: var(--sg-gold-tint); color: var(--sg-gold-ink); }
.calendar-date-schedule-status.status-confirmed { background: var(--sg-powder); color: var(--sg-green); }
.calendar-date-schedule-status.status-ongoing   { background: var(--sg-green); color: #fff; }
.calendar-date-schedule-status.status-completed { background: var(--sg-soft); color: var(--sg-muted); }
.calendar-date-schedule-status.status-cancelled { background: var(--sg-red-tint); color: var(--sg-red); }
.calendar-date-schedule-timing { font-size: 13px; color: var(--sg-ink); }
.calendar-date-schedule-actual { font-size: 12px; color: var(--sg-muted); }
.calendar-date-schedule-warning { margin-top: 4px; padding: 6px 10px; border-radius: 8px; font-size: 12px; font-weight: 600; }
.calendar-date-schedule-warning.overdue  { background: var(--sg-red-tint); color: var(--sg-red); }
.calendar-date-schedule-warning.due-soon { background: var(--sg-gold-tint); color: var(--sg-gold-ink); }

.calendar-room-availability { border-top: 1px solid var(--sg-soft); margin-top: 16px; }
.calendar-room-availability-list { display: flex; flex-direction: column; }
.calendar-room-availability-row {
    display: flex; align-items: center; gap: 10px; padding: 8px 0;
    border-bottom: 1px solid var(--sg-bg); font-size: 13px;
}
.calendar-room-availability-row:last-child { border-bottom: 0; }
.calendar-room-availability-name { font-weight: 500; color: var(--sg-ink); }
.calendar-room-availability-state {
    margin-left: auto; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap;
}
.calendar-room-availability-state.state-available   { background: var(--sg-powder); color: var(--sg-green); }
.calendar-room-availability-state.state-reserved    { background: var(--sg-gold-tint); color: var(--sg-gold-ink); }
.calendar-room-availability-state.state-occupied    { background: var(--sg-green); color: #fff; }

/* ── Today's schedule ────────────────────────────────────────── */
.today-item {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    padding: 10px 0 10px 12px; border-left: 3px solid var(--sg-green); margin-bottom: 8px;
}
.today-item:last-child { margin-bottom: 0; }
.today-item.pending   { border-left-color: var(--sg-gold); }
.today-item.cancelled { border-left-color: var(--sg-red); opacity: 0.7; }
.today-name { font-size: 14px; font-weight: 600; color: var(--sg-ink); }
.today-meta { font-size: 12px; color: var(--sg-muted); margin-top: 2px; }
.today-time {
    flex-shrink: 0; padding: 3px 9px; border-radius: 999px;
    font-size: 12px; font-weight: 600; color: var(--sg-green); background: var(--sg-powder);
}

/* ── Chapel availability map ─────────────────────────────────── */
/* The whole card color means STATUS (Chapel::buildCard); the small dot by the name is the room's calendar color. */
.chapel-legend { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 14px; }
.chapel-legend-chip {
    display: inline-flex; align-items: center; gap: 7px; padding: 5px 10px; border-radius: 999px;
    font-size: 12px; font-weight: 500; color: #3A3A3C; background: #fff; border: 1px solid #E5E2DC;
}
.chapel-legend-chip strong { font-weight: 700; color: #1D1D1F; font-variant-numeric: tabular-nums; }
.chapel-legend-swatch { width: 12px; height: 12px; border-radius: 4px; border: 1px solid #E5E2DC; background: #fff; }
.chapel-legend-chip.status-reserved .chapel-legend-swatch    { background: #FFF8E6; border: 1.5px solid var(--color-accent); }
.chapel-legend-chip.status-occupied .chapel-legend-swatch    { background: var(--color-primary); border-color: var(--color-primary); }
.chapel-legend-chip.status-overdue .chapel-legend-swatch     { background: #FDF1F1; border: 1.5px solid var(--color-danger); }

.chapel-map-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; }
/* Holding rooms (temporary wait rooms) under the chapel grid. */
.holding-panel { margin-top: 18px; }
.holding-panel-title { font-weight: 700; font-size: 13px; color: var(--sg-muted); text-transform: uppercase; letter-spacing: .04em; margin-bottom: 8px; }
.holding-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; }
.holding-card { display: flex; flex-direction: column; gap: 6px; padding: 14px 16px; border-radius: 14px; border: 1px dashed var(--sg-border); background: #fff; min-width: 0; }
.holding-card.is-occupied { border-style: solid; border-color: var(--sg-gold); background: var(--sg-gold-tint); }
.holding-card-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.holding-room-name { font-weight: 700; }
.holding-state { font-size: 12px; color: var(--sg-muted); }
.holding-badge { display: inline-block; padding: 1px 7px; border-radius: 999px; font-size: 11px; font-weight: 700; margin-left: 4px; }
.holding-badge.is-final { background: var(--sg-green); color: #fff; }
.holding-badge.is-tentative { background: #fff; color: var(--sg-gold-ink); border: 1px solid var(--sg-gold); }
.holding-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.chapel-map-card {
    position: relative; display: flex; flex-direction: column; gap: 6px;
    padding: 16px; border-radius: 14px; cursor: pointer; min-width: 0;
    background: #FFFFFF; border: 1px solid #E5E2DC; color: #1D1D1F;
    transition: background-color .3s ease, border-color .3s ease, color .3s ease, box-shadow 150ms ease, transform 150ms ease;
}
.chapel-map-card:hover { box-shadow: 0 8px 24px rgba(16, 28, 27, 0.08); transform: translateY(-1px); }
.chapel-map-card:focus-visible { outline: none; box-shadow: var(--sg-focus); }
.chapel-map-card .chap-icon { width: 26px; height: 26px; color: var(--color-primary); transition: color .3s ease; }
.chapel-map-card .chap-name { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 600; padding-right: 110px; }
.chapel-map-card .chap-room-dot { width: 6px; height: 6px; border-radius: 50%; flex-shrink: 0; background: var(--room, #8b5cf6); box-shadow: 0 0 0 2px rgba(255,255,255,.85); }
.chapel-map-card .chap-badge {
    position: absolute; top: 16px; right: 16px; max-width: 58%; padding: 3px 10px; border-radius: 999px;
    font-size: 11px; font-weight: 600; text-align: right; background: #EEF7F1; color: #1C6B45;
    transition: background-color .3s ease, color .3s ease;
}
.chapel-map-card .chap-capacity { font-size: 12px; color: var(--color-text-muted); }
.chapel-map-card .chap-next { font-size: 12px; font-weight: 500; color: #3A3A3C; }
.chapel-map-card .chap-divider { height: 1px; background: rgba(60,60,67,.12); margin: 6px 0; }
.chapel-map-card .chap-two-col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 14px; }
.chapel-map-card .chap-col { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.chapel-map-card .chap-col-right { padding-left: 14px; border-left: 1px solid rgba(60,60,67,.12); }
.chapel-map-card .chap-field { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
.chapel-map-card .chap-field-label { font-size: 11px; font-weight: 500; color: var(--color-text-muted); }
.chapel-map-card .chap-field-value { font-size: 13px; color: inherit; overflow-wrap: break-word; }
.chapel-map-card .chap-field-value.chap-empty { color: var(--color-text-muted); }
.chapel-map-card .chap-field-value.chap-overdue { color: #B42318; font-weight: 700; }

/* Reserved: light gold */
.chapel-map-card.status-reserved { background: #FFF8E6; border: 1.5px solid var(--color-accent); }
.chapel-map-card.status-reserved .chap-icon { color: var(--color-accent-ink); }
.chapel-map-card.status-reserved .chap-badge { background: var(--color-accent); color: var(--color-primary); font-weight: 700; }
.chapel-map-card.status-reserved .chap-divider { background: rgba(138,109,11,.2); }

/* Occupied: dark green, white text */
.chapel-map-card.status-occupied { background: var(--color-primary); border-color: var(--color-primary); color: #FFFFFF; }
.chapel-map-card.status-occupied .chap-icon { color: var(--color-accent-soft); }
.chapel-map-card.status-occupied .chap-badge { background: var(--color-accent-soft); color: var(--color-primary); font-weight: 700; }
.chapel-map-card.status-occupied .chap-capacity,
.chapel-map-card.status-occupied .chap-field-label,
.chapel-map-card.status-occupied .chap-field-value.chap-empty { color: rgba(255,255,255,.75); }
.chapel-map-card.status-occupied .chap-divider,
.chapel-map-card.status-occupied .chap-col-right { background-color: transparent; border-color: rgba(255,255,255,.18); }
.chapel-map-card.status-occupied .chap-divider { background: rgba(255,255,255,.18); }
.chapel-map-card.status-occupied:focus-visible { box-shadow: 0 0 0 3px var(--color-accent-soft); }

/* Overdue: light red */
.chapel-map-card.status-overdue { background: #FDF1F1; border: 1.5px solid var(--color-danger); }
.chapel-map-card.status-overdue .chap-icon { color: #B42318; }
.chapel-map-card.status-overdue .chap-badge { background: #C62D33; color: #FFFFFF; font-weight: 700; }


.chapel-detail-registry-link { display: inline-block; margin-top: 14px; font-size: 13px; font-weight: 600; color: var(--color-primary); text-decoration: underline; }

@media (prefers-reduced-motion: reduce) {
    .chapel-map-card, .chapel-map-card .chap-icon, .chapel-map-card .chap-badge { transition: none; }
}

/* ── All schedules table ─────────────────────────────────────── */
.sched-tabs { display: inline-flex; gap: 2px; padding: 3px; border-radius: var(--sg-radius-sm); background: var(--sg-bg); margin-bottom: 12px; }
.sched-tab {
    display: inline-flex; align-items: center; gap: 8px; height: 34px; padding: 0 14px;
    border: 0; border-radius: 8px; background: transparent; cursor: pointer;
    font: inherit; font-size: 13px; font-weight: 500; color: var(--sg-muted);
    transition: background 150ms ease, color 150ms ease;
}
.sched-tab:hover { color: var(--sg-ink); }
.sched-tab.is-active { background: #fff; color: var(--sg-ink); font-weight: 600; box-shadow: 0 1px 3px rgba(16, 28, 27, 0.10); }
.sched-tab-count {
    min-width: 22px; height: 20px; padding: 0 6px; box-sizing: border-box; border-radius: 999px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 600; background: var(--sg-soft); color: var(--sg-muted);
}
.sched-tab.is-active .sched-tab-count { background: var(--sg-green); color: #fff; }

.sched-filter-sel, .sched-filter-input {
    height: 38px; padding: 0 12px; border-radius: var(--sg-radius-sm);
    border: 1px solid var(--sg-border); background: #fff; color: var(--sg-ink);
    font: inherit; font-size: 13px;
}
.sched-filter-input { width: 260px; max-width: 100%; }
.sched-filter-sel:focus, .sched-filter-input:focus { outline: none; border-color: var(--sg-green); box-shadow: var(--sg-focus); }

.sched-table-scroll { overflow-x: auto; }
.sched-all-table { width: 100%; min-width: 820px; border-collapse: collapse; font-size: 13px; }
.sched-all-table th {
    text-align: left; padding: 10px 12px; font-size: 12px; font-weight: 500; color: var(--sg-muted);
    border-bottom: 1px solid var(--sg-soft); white-space: nowrap; background: #fff;
}
.sched-all-table td { padding: 14px 12px; border-bottom: 1px solid var(--sg-soft); vertical-align: middle; color: var(--sg-ink); }
.sched-all-table tbody tr:last-child td { border-bottom: 0; }
.sched-all-table tr:hover td { background: var(--sg-ivory); }
.sched-pending-table { min-width: 640px; }
.sched-col-actions { text-align: right; }
.sched-cell-strong { display: block; font-size: 14px; font-weight: 600; color: var(--sg-ink); }
.sched-cell-muted  { color: var(--sg-muted); }
.sched-cell-date   { font-weight: 600; color: var(--sg-ink); }
.sched-cell-sub    { font-size: 12px; color: var(--sg-muted); margin-top: 1px; }
.sched-cell-in     { color: var(--sg-green); font-size: 12px; }
.sched-cell-out    { color: var(--sg-muted); font-size: 12px; }

.sched-status-pill {
    display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 999px;
    font-size: 12px; font-weight: 600; white-space: nowrap; background: var(--sg-soft); color: var(--sg-muted);
}
.sched-status-pill.status-pending   { background: var(--sg-gold-tint); color: var(--sg-gold-ink); }
.sched-status-pill.status-confirmed { background: var(--sg-powder); color: var(--sg-green); }
.sched-status-pill.status-ongoing   { background: var(--sg-green); color: #fff; }
.sched-status-pill.status-completed { background: var(--sg-soft); color: var(--sg-muted); }
.sched-status-pill.status-cancelled { background: var(--sg-red-tint); color: var(--sg-red); }

.sched-flag {
    display: inline-flex; margin: 4px 4px 0 0; padding: 1px 8px; border-radius: 999px;
    font-size: 11px; font-weight: 600;
}
.sched-flag-review  { background: var(--sg-gold-tint); color: var(--sg-gold-ink); }
.sched-flag-overdue { background: var(--sg-red-tint); color: var(--sg-red); }

.sched-edit-btn {
    height: 32px; padding: 0 14px; border-radius: 9px; cursor: pointer;
    border: 1px solid var(--sg-border); background: #fff; color: var(--sg-green);
    font: inherit; font-size: 13px; font-weight: 600; transition: background 150ms ease;
}
.sched-edit-btn:hover:not([disabled]) { background: var(--sg-bg); }
.sched-edit-btn[disabled] { opacity: 0.55; cursor: not-allowed; }

.sched-pagination { display: flex; align-items: center; justify-content: flex-end; gap: 8px; padding-top: 14px; font-size: 13px; color: var(--sg-muted); }
.sched-page-info { margin-right: auto; }
.sched-page-number { color: var(--sg-ink); font-weight: 500; }
.sched-page-btn {
    min-width: 34px; height: 34px; padding: 0 10px; border-radius: 9px; cursor: pointer;
    border: 1px solid var(--sg-soft); background: #fff; color: var(--sg-ink); font: inherit; font-size: 13px;
}
.sched-page-btn:hover:not(:disabled) { background: var(--sg-bg); }
.sched-page-btn:disabled { opacity: 0.45; cursor: default; }

/* ── Generic modals on this page ─────────────────────────────── */
.modal { background: rgba(16, 28, 27, 0.35); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); }
.modal .modal-content { border-radius: 20px; box-shadow: var(--sg-shadow-pop); }
.modal .modal-title { font-size: 18px; font-weight: 700; letter-spacing: -0.01em; color: var(--sg-ink); }
.modal .btn { border-radius: var(--sg-radius-sm); font-size: 14px; font-weight: 600; }
.modal .btn-primary { background: var(--sg-green); color: #fff; }
.modal .btn-primary:hover { background: var(--sg-green-dark); }
.modal .btn-secondary { background: #fff; color: var(--sg-green); box-shadow: 0 0 0 1px var(--sg-border); }
.btn.btn-sm { padding: 6px 12px; font-size: 13px; }

.sched-request { padding: 0 0 14px; margin-bottom: 14px; border-bottom: 1px solid var(--sg-soft); }
.sched-request:last-child { border-bottom: 0; margin-bottom: 0; }
.sched-request-meta { margin-top: 2px; font-size: 12px; color: var(--sg-muted); }
.sched-request-changes {
    margin: 8px 0 0; padding: 8px 10px; border-radius: 8px; white-space: pre-wrap;
    font-size: 12px; background: var(--sg-ivory); border: 1px solid var(--sg-soft); color: var(--sg-ink);
}
.sched-request-actions { display: flex; gap: 8px; margin-top: 10px; }

/* Chapel / schedule detail modals */
.chapel-details-modal { max-width: 560px; }
.chapel-detail-status {
    display: inline-flex; padding: 4px 12px; border-radius: 999px; margin-bottom: 14px;
    font-size: 12px; font-weight: 600; text-transform: capitalize; background: var(--sg-powder); color: var(--sg-green);
}
.chapel-detail-status.overdue { background: var(--sg-red-tint); color: var(--sg-red); }
.chapel-detail-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 18px; margin: 0; }
.chapel-detail-list > div { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.chapel-detail-list dt { font-size: 12px; font-weight: 500; color: var(--sg-faint); }
.chapel-detail-list dd { margin: 0; font-size: 14px; color: var(--sg-ink); overflow-wrap: anywhere; }
.chapel-detail-progress { margin-top: 16px; }
.chapel-detail-progress-track { height: 8px; border-radius: 999px; background: var(--sg-soft); overflow: hidden; }
.chapel-detail-progress-track span { display: block; height: 100%; border-radius: 999px; background: var(--sg-green); }
.chapel-detail-progress-track span.overdue { background: var(--sg-red); }
.chapel-detail-next { margin-top: 14px; padding: 10px 12px; border-radius: 10px; font-size: 13px; background: var(--sg-ivory); color: var(--sg-muted); }
.chap-act-btn {
    height: 36px; padding: 0 14px; border-radius: 9px; cursor: pointer;
    border: 1px solid var(--sg-border); background: #fff; color: var(--sg-green); font: inherit; font-size: 13px; font-weight: 600;
}
.chap-act-btn:hover { background: var(--sg-bg); }

/* Summary row (kept for live refresh compatibility) */
.summary-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.summary-lbl { font-size: 13px; color: var(--sg-muted); }
.summary-sub { font-size: 12px; color: var(--sg-faint); }
.summary-badge { padding: 2px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; background: var(--sg-soft); color: var(--sg-muted); }
.summary-badge.good { background: var(--sg-powder); color: var(--sg-green); }

/* ── New / Edit schedule modal ───────────────────────────────── */
.dr-modal .dr-modal-content {
    max-width: 720px; width: min(94vw, 720px); max-height: 92vh; padding: 0;
    display: flex; flex-direction: column; overflow: hidden; border-radius: 20px;
}
.dr-modal-content > form { display: flex; flex-direction: column; min-height: 0; flex: 1 1 auto; }
.dr-modal-hero { position: relative; flex-shrink: 0; }
.dr-modal-hero-inner { display: flex; align-items: flex-start; gap: 14px; padding: 22px 24px 18px; }
.dr-modal-hero-icon {
    width: 44px; height: 44px; border-radius: 12px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    background: var(--sg-powder); color: var(--sg-green);
}
.dr-modal-hero-icon svg { width: 22px; height: 22px; }
.dr-modal-hero-text { flex: 1 1 auto; min-width: 0; }
.dr-modal-title { margin: 0; font-size: 20px; font-weight: 700; letter-spacing: -0.01em; color: var(--sg-ink); }
.dr-modal-subtitle { margin: 4px 0 0; font-size: 14px; color: var(--sg-muted); }
.dr-modal-close {
    width: 36px; height: 36px; border-radius: 9px; border: 0; cursor: pointer; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; background: transparent; color: var(--sg-muted);
}
.dr-modal-close:hover { background: var(--sg-bg); color: var(--sg-ink); }
.dr-modal-close svg { width: 18px; height: 18px; }
.dr-modal-hero-accent { height: 1px; background: var(--sg-soft); }
.dr-modal-body { padding: 20px 24px; overflow-y: auto; flex: 1 1 auto; }
.dr-modal-body::-webkit-scrollbar { width: 8px; }
.dr-modal-body::-webkit-scrollbar-thumb { background: var(--sg-soft); border-radius: 999px; }
.dr-modal-body::-webkit-scrollbar-track { background: transparent; }
.dr-modal-footer {
    display: flex; justify-content: flex-end; gap: 10px; flex-shrink: 0;
    padding: 14px 24px; border-top: 1px solid var(--sg-soft); background: var(--sg-ivory);
}
.dr-footer-btn {
    height: 42px; padding: 0 20px; border-radius: var(--sg-radius-sm); cursor: pointer;
    font: inherit; font-size: 14px; font-weight: 600; text-transform: lowercase;
    transition: background 150ms ease;
}
.dr-footer-btn::first-letter { text-transform: uppercase; }
.dr-footer-btn:active { transform: translateY(1px); }
.dr-footer-btn-ghost { background: #fff; color: var(--sg-ink); border: 1px solid var(--sg-border); }
.dr-footer-btn-ghost:hover { background: var(--sg-bg); }
.dr-footer-btn-primary { background: var(--sg-green); color: #fff; border: 1px solid var(--sg-green); }
.dr-footer-btn-primary:hover { background: var(--sg-green-dark); }

.sched-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-bottom: 16px; }
.sched-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.sched-label {
    font-size: 13px; font-weight: 500; color: var(--sg-muted);
    text-transform: lowercase; letter-spacing: 0;
}
.sched-label::first-letter { text-transform: uppercase; }
.sched-required { color: var(--sg-red); margin-left: 1px; }
.sched-auto { font-size: 11px; font-weight: 600; color: var(--sg-faint); }
.sched-select, .sched-input {
    width: 100%; height: 44px; padding: 0 12px; box-sizing: border-box;
    border: 1px solid var(--sg-border); border-radius: var(--sg-radius-sm);
    background: #fff; color: var(--sg-ink); font: inherit; font-size: 14px;
    transition: border-color 150ms ease, box-shadow 150ms ease;
}
.sched-select-sm { width: auto; height: 34px; font-size: 13px; padding-right: 28px; }
.sched-select:focus, .sched-input:focus { outline: none; border-color: var(--sg-green); box-shadow: var(--sg-focus); }
.sched-input[readonly], .sched-readonly { background: var(--sg-ivory); color: var(--sg-muted); }
.sched-auto-display {
    min-height: 44px; display: flex; align-items: center; padding: 0 12px; box-sizing: border-box;
    border-radius: var(--sg-radius-sm); background: var(--sg-ivory); border: 1px solid var(--sg-soft);
    font-size: 14px;
}
.sched-btn-create { background: var(--sg-green); color: #fff; }

#s_availability_message { margin: -4px 0 16px; padding: 10px 12px; border-radius: 10px; font-size: 13px; }
.sched-time-actions { display: flex; flex-wrap: wrap; gap: 6px; }
.sched-time-btn {
    min-height: 32px; padding: 0 12px; border-radius: 9px; cursor: pointer; white-space: nowrap;
    border: 1px solid var(--sg-border); background: #fff; color: var(--sg-ink);
    font: inherit; font-size: 12px; font-weight: 600; transition: background 150ms ease;
}
.sched-time-btn:hover { background: var(--sg-bg); }
.sched-time-btn:focus-visible { outline: none; box-shadow: var(--sg-focus); }
.sched-time-btn-in  { background: var(--sg-green); border-color: var(--sg-green); color: #fff; }
.sched-time-btn-in:hover  { background: var(--sg-green-dark); }
.sched-time-btn-out { border-color: var(--color-accent); color: var(--color-accent-ink); }
.sched-rooms-status { margin: 4px 0 0; font-size: 12px; }
.sched-rooms-status.is-ok { color: #1C6B45; }
.sched-rooms-status.is-error { color: #C62D33; }
.sched-rooms-status[hidden] { display: none; }
.sched-rooms-status button { padding: 0; border: none; background: none; font: inherit; font-weight: 700; color: var(--color-accent-ink); text-decoration: underline; cursor: pointer; }
.sched-existing {
    margin-bottom: 16px; padding: 10px 12px; border-radius: 10px; font-size: 13px;
    background: var(--sg-ivory); border: 1px solid var(--sg-soft); color: var(--sg-muted);
}
.sched-lock-notice {
    display: flex; gap: 10px; align-items: flex-start; margin-top: 6px; padding: 12px;
    border-radius: 10px; font-size: 13px; background: var(--sg-gold-tint);
    border: 1px solid rgba(212, 176, 106, 0.45); color: var(--sg-gold-ink);
}
.sched-lock-notice svg { flex-shrink: 0; margin-top: 1px; }

/* ── Pending scheduling ──────────────────────────────────────── */
.sched-pending-registrations { max-width: 1400px; margin: 20px 0; }

/* ── Responsive ──────────────────────────────────────────────── */
@media (max-width: 1180px) {
    .sched-layout { grid-template-columns: minmax(0, 1fr); }
    .sched-side { position: static; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 760px) {
    .sched-side { grid-template-columns: minmax(0, 1fr); }
    .sched-page-actions { margin-left: 0; width: 100%; }
    .sched-page-actions .sched-btn { flex: 1 1 auto; }
    .cal-filters { margin-left: 0; width: 100%; }
    .cal-filters .sched-select-sm { flex: 1 1 140px; }
    .cal-day { min-height: 64px; padding: 4px; }
    .cal-num { min-width: 22px; height: 22px; font-size: 12px; }
    .cal-room-indicator { font-size: 0; padding: 0; height: 6px; border-left-width: 0; border-radius: 999px; }
    .cal-legend-hint { display: none; }
    .chapel-map-card .chap-two-col { grid-template-columns: minmax(0, 1fr); }
    .chapel-map-card .chap-col-right { padding-left: 0; border-left: 0; }
    .sched-form-grid { grid-template-columns: minmax(0, 1fr); }
    .chapel-detail-list { grid-template-columns: minmax(0, 1fr); }
    .sched-filter-input { width: 100%; }
    .sched-head-tools { width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .cal-arrow, .cal-day, .calendar-date-schedule, .chapel-map-card, .sched-btn, .sched-tab { transition: none; }
    .chapel-map-card:hover { transform: none; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
