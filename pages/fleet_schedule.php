<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/FleetSchedule.php';
require_once __DIR__ . '/../classes/Vehicle.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
if (!fleetCan($user, 'view')) {
    header('Location: scheduling.php');
    exit;
}

$pdo = Database::getInstance()->getConnection();
ensureFleetSchema($pdo);
$schedule = new FleetSchedule($pdo, (int)$_SESSION['user_id']);
$settings = $schedule->settings();
$canViewAll = fleetCan($user, 'view_all');
// Role (fleetCan) and per-user permission must both allow it.
$canEdit = fleetCan($user, 'manage_trips') && canBtn('fleet_schedule', 'edit');
$canSettings = fleetCan($user, 'manage_settings') && canBtn('fleet_schedule', 'edit');

if ($canViewAll) {
    $vehicles = (new Vehicle($pdo))->getAll();
    $drivers = $pdo->query("SELECT id, full_name FROM staff WHERE LOWER(role) = 'driver' AND LOWER(COALESCE(status,'active')) = 'active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
    try {
        $chapels = $pdo->query('SELECT id, name FROM chapels ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $chapels = [];
    }
    $crewCandidates = array_values(array_filter($schedule->crewCandidates(), static function ($c) { return strtolower($c['role']) !== 'driver'; }));
} else {
    $myTrips = $schedule->myTrips(7);
}
$csrfToken = $user->generateCSRFToken();

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$currentPage = 'fleet_schedule';
include __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?php echo h($csrfToken); ?>">

<div class="fs-page">
    <div class="fs-header">
        <div>
            <div class="fs-eyebrow">Fleet</div>
            <h2><?php echo $canViewAll ? 'Fleet Schedule' : 'My Schedule'; ?></h2>
            <p><?php echo $canViewAll
                ? 'Pick-up and burial trips by vehicle or driver. Drag a trip to move it, drag its right edge to change its length, or click an empty slot to book one.'
                : 'Your trips today and over the next 7 days.'; ?></p>
        </div>
        <?php if ($canViewAll): ?>
        <div class="fs-header-actions">
            <a class="fs-btn fs-btn-secondary" href="scheduling.php">Chapel Scheduling</a>
            <?php if (canBtn('fleet_schedule', 'print')): ?><a class="fs-btn fs-btn-secondary" href="fleet_dispatch_print.php?date=<?php echo h(date('Y-m-d', strtotime('+1 day'))); ?>" target="_blank" rel="noopener">Tomorrow's dispatch sheet</a><?php endif; ?>
            <?php if ($canSettings): ?><button type="button" class="fs-btn fs-btn-secondary" onclick="openModal('fsSettingsModal')">Settings</button><?php endif; ?>
            <?php if (fleetCan($user, 'manage_trips') && canBtn('fleet_schedule', 'create')): ?><button type="button" class="fs-btn" onclick="fsOpenCreate({})">New trip</button><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

<?php if (!$canViewAll): ?>
    <?php
    $byDay = [];
    foreach ($myTrips as $t) $byDay[substr($t['scheduled_start'], 0, 10)][] = $t;
    ?>
    <?php if (!$myTrips): ?>
        <div class="fs-card fs-empty">No trips assigned to you for the next 7 days.</div>
    <?php endif; ?>
    <?php foreach ($byDay as $day => $trips): ?>
        <section class="fs-my-day">
            <h3><?php
                $label = $day === date('Y-m-d') ? 'Today · ' : ($day === date('Y-m-d', strtotime('+1 day')) ? 'Tomorrow · ' : '');
                echo h($label . date('l, F j, Y', strtotime($day)));
            ?></h3>
            <?php foreach ($trips as $t): ?>
                <article class="fs-card fs-my-trip fs-my-<?php echo h(in_array($t['trip_type'], ['pickup', 'burial'], true) ? $t['trip_type'] : 'other'); ?>">
                    <div class="fs-my-time">
                        <strong><?php echo h(fleetTime($t['scheduled_start'])); ?></strong>
                        <span>to <?php echo h(fleetTime($t['scheduled_end'])); ?></span>
                    </div>
                    <div class="fs-my-body">
                        <div class="fs-my-title">
                            <span class="fs-pill fs-pill-<?php echo h($t['trip_type']); ?>"><?php echo h(FLEET_TRIP_TYPES[$t['trip_type']]); ?></span>
                            <strong><?php echo h($t['trip_code']); ?></strong>
                            <span class="fs-status"><?php echo h(FLEET_TRIP_STATUS[$t['status']]); ?></span>
                        </div>
                        <?php if ($t['deceased_name']): ?><div><?php echo h($t['deceased_name']); ?><?php if ($t['contract_number']): ?> · <?php echo h($t['contract_number']); ?><?php endif; ?></div><?php endif; ?>
                        <?php if ($t['stops']): ?>
                            <ol class="fs-my-stops">
                                <?php foreach ($t['stops'] as $s): ?>
                                    <li><?php echo h(FLEET_STOP_TYPES[$s['stop_type']] ?? $s['stop_type']); ?>: <?php echo h($s['location']); ?><?php if ($s['planned_time']): ?> · <?php echo h(fleetTime($s['planned_time'])); ?><?php endif; ?></li>
                                <?php endforeach; ?>
                            </ol>
                        <?php else: ?>
                            <div class="fs-muted"><?php echo h($t['origin']); ?> → <?php echo h($t['destination']); ?></div>
                        <?php endif; ?>
                        <div class="fs-muted">Vehicle: <?php echo h($t['vehicle_name'] ? $t['vehicle_name'] . ' (' . $t['plate_number'] . ')' : 'Not assigned yet'); ?></div>
                        <?php if ((int)$t['needs_reschedule'] === 1): ?><div class="fs-flag-note">Needs rescheduling: <?php echo h($t['reschedule_reason']); ?></div><?php endif; ?>
                        <?php if ($t['notes']): ?><div class="fs-muted"><?php echo h($t['notes']); ?></div><?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

<?php else: ?>
    <div class="fs-card fs-toolbar">
        <div class="fs-seg" role="group" aria-label="View">
            <button type="button" data-view="day" class="active">Day</button>
            <button type="button" data-view="week">Week</button>
            <button type="button" data-view="month">Month</button>
        </div>
        <div class="fs-nav">
            <button type="button" class="fs-icon-btn" id="fsPrev" aria-label="Previous">&#8249;</button>
            <button type="button" class="fs-btn fs-btn-secondary fs-btn-sm" id="fsToday">Today</button>
            <button type="button" class="fs-icon-btn" id="fsNext" aria-label="Next">&#8250;</button>
            <input type="date" id="fsDate" class="fs-input fs-input-sm" aria-label="Date">
            <span class="fs-range-label" id="fsRangeLabel"></span>
        </div>
        <div class="fs-seg" role="group" aria-label="Rows">
            <button type="button" data-rows="vehicle" class="active">Vehicles</button>
            <button type="button" data-rows="driver">Drivers</button>
        </div>
        <div class="fs-filters">
            <select id="fsFType" class="fs-input fs-input-sm" aria-label="Trip type">
                <option value="">All trip types</option>
                <?php foreach (FLEET_TRIP_TYPES as $k => $v): ?><option value="<?php echo h($k); ?>"><?php echo h($v); ?></option><?php endforeach; ?>
            </select>
            <select id="fsFVehicleType" class="fs-input fs-input-sm" aria-label="Vehicle type">
                <option value="">All vehicle types</option>
                <?php foreach (FLEET_VEHICLE_TYPES as $k => $v): ?><option value="<?php echo h($k); ?>"><?php echo h($v); ?></option><?php endforeach; ?>
            </select>
            <select id="fsFDriver" class="fs-input fs-input-sm" aria-label="Driver">
                <option value="">All drivers</option>
                <?php foreach ($drivers as $d): ?><option value="<?php echo (int)$d['id']; ?>"><?php echo h($d['full_name']); ?></option><?php endforeach; ?>
            </select>
            <select id="fsFStatus" class="fs-input fs-input-sm" aria-label="Status">
                <option value="">Open trips</option>
                <?php foreach (FLEET_TRIP_STATUS as $k => $v): ?><option value="<?php echo h($k); ?>"><?php echo h($v); ?></option><?php endforeach; ?>
            </select>
            <select id="fsFChapel" class="fs-input fs-input-sm" aria-label="Chapel">
                <option value="">All chapels</option>
                <?php foreach ($chapels as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo h($c['name']); ?></option><?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="fs-legend" aria-hidden="true">
        <span><i class="fs-sw fs-t-pickup"></i>Pick-up</span>
        <span><i class="fs-sw fs-t-burial"></i>Burial</span>
        <span><i class="fs-sw fs-t-other"></i>Transfer / other</span>
        <span><i class="fs-sw fs-t-maintenance"></i>Maintenance</span>
        <span><i class="fs-sw fs-sw-flag"></i>Needs rescheduling</span>
        <span class="fs-muted">Buffer between trips: <?php echo (int)$settings['buffer_minutes']; ?> min</span>
    </div>

    <div class="fs-layout">
        <div class="fs-card fs-board-card">
            <div class="fs-board-scroll" id="fsBoard"><div class="fs-loading">Loading schedule…</div></div>
        </div>
        <aside class="fs-card fs-conflicts" aria-labelledby="fsConflictsTitle">
            <h3 id="fsConflictsTitle">Conflicts <span class="fs-count" id="fsConflictCount">0</span></h3>
            <div id="fsConflictList" class="fs-conflict-list"><p class="fs-muted">Loading…</p></div>
        </aside>
    </div>
<?php endif; ?>
</div>

<?php if ($canViewAll): ?>
<!-- Trip details -->
<div id="fsDetailModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="fsDetailTitle">
    <div class="modal-content fs-modal">
        <div class="modal-header">
            <h3 class="modal-title" id="fsDetailTitle">Trip</h3>
            <button type="button" class="modal-close" onclick="closeModal('fsDetailModal')" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body" id="fsDetailBody"></div>
        <div class="modal-footer" id="fsDetailFooter"></div>
    </div>
</div>

<!-- Move / resize confirmation -->
<div id="fsConfirmModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="fsConfirmTitle">
    <div class="modal-content fs-modal fs-modal-sm">
        <div class="modal-header">
            <h3 class="modal-title" id="fsConfirmTitle">Confirm change</h3>
        </div>
        <div class="modal-body" id="fsConfirmBody"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" id="fsConfirmNo">Keep as is</button>
            <button type="button" class="btn btn-primary" id="fsConfirmYes">Save change</button>
        </div>
    </div>
</div>

<?php if ($canEdit): ?>
<!-- New trip -->
<div id="fsTripModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="fsTripTitle">
    <div class="modal-content fs-modal fs-modal-lg">
        <div class="modal-header">
            <h3 class="modal-title" id="fsTripTitle">New trip</h3>
            <button type="button" class="modal-close" onclick="closeModal('fsTripModal')" aria-label="Close">&times;</button>
        </div>
        <form id="fsTripForm" onsubmit="event.preventDefault(); fsSubmitTrip();">
            <div class="modal-body">
                <div id="fsTripErrors" class="fs-errors" role="alert" hidden></div>
                <div class="fs-grid">
                    <label class="fs-field">
                        <span>Trip type</span>
                        <select name="trip_type" id="fsTripType" class="fs-input" required>
                            <?php foreach (FLEET_TRIP_TYPES as $k => $v): ?><option value="<?php echo h($k); ?>"><?php echo h($v); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <div class="fs-field fs-span2">
                        <span>Reservation / deceased</span>
                        <div class="fs-case" id="fsCaseSelected" hidden>
                            <span id="fsCaseLabel"></span>
                            <button type="button" class="fs-link" onclick="fsClearCase()">Change</button>
                        </div>
                        <input type="search" id="fsCaseSearch" class="fs-input" placeholder="Search by deceased, family or contract number" autocomplete="off" aria-controls="fsCaseResults">
                        <div id="fsCaseResults" class="fs-case-results" role="listbox" hidden></div>
                        <input type="hidden" name="reservation_id" id="fsReservationId">
                        <input type="hidden" name="deceased_id" id="fsDeceasedId">
                        <input type="hidden" name="pickup_contract_id" id="fsContractId">
                    </div>
                    <label class="fs-field">
                        <span>Start</span>
                        <input type="datetime-local" name="scheduled_start" id="fsStart" class="fs-input" step="1800" required>
                    </label>
                    <label class="fs-field">
                        <span>End</span>
                        <input type="datetime-local" name="scheduled_end" id="fsEnd" class="fs-input" step="1800" required>
                    </label>
                    <p class="fs-hint fs-span2" id="fsSourceNote" hidden></p>
                    <label class="fs-field">
                        <span>Origin</span>
                        <input type="text" name="origin" id="fsOrigin" class="fs-input" maxlength="255" required>
                    </label>
                    <label class="fs-field">
                        <span>Destination</span>
                        <input type="text" name="destination" id="fsDestination" class="fs-input" maxlength="255" required>
                    </label>
                    <label class="fs-field fs-burial-only">
                        <span>Cemetery</span>
                        <input type="text" name="cemetery_name" id="fsCemetery" class="fs-input" maxlength="150">
                    </label>
                    <label class="fs-field">
                        <span>Chapel</span>
                        <select name="chapel_id" id="fsChapel" class="fs-input">
                            <option value="">—</option>
                            <?php foreach ($chapels as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo h($c['name']); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="fs-field">
                        <span>Vehicle <small>(free at this time)</small></span>
                        <select name="vehicle_id" id="fsVehicle" class="fs-input"><option value="">Not assigned</option></select>
                    </label>
                    <label class="fs-field">
                        <span>Driver <small>(free at this time)</small></span>
                        <select name="driver_id" id="fsDriver" class="fs-input"><option value="">Not assigned</option></select>
                    </label>
                    <p class="fs-hint fs-span2" id="fsAvailNote" hidden></p>
                    <label class="fs-check fs-span2 fs-burial-only" id="fsHearseWrap">
                        <input type="checkbox" name="add_hearse_fee" value="1" id="fsHearseFee">
                        <span id="fsHearseLabel">Add hearse fee (₱<?php echo h(number_format($settings['hearse_fee'], 2)); ?>) to the case's billing</span>
                    </label>
                    <fieldset class="fs-field fs-span2">
                        <legend>Crew</legend>
                        <div class="fs-crew">
                            <?php foreach ($crewCandidates as $c): ?>
                                <label class="fs-check"><input type="checkbox" class="fs-crew-box" value="<?php echo (int)$c['id']; ?>" data-role="<?php echo strtolower($c['role']) === 'embalmer' ? 'embalmer' : 'helper'; ?>"> <?php echo h($c['full_name']); ?> <small><?php echo h(ucfirst($c['role'])); ?></small></label>
                            <?php endforeach; ?>
                            <?php if (!$crewCandidates): ?><span class="fs-muted">No active helpers or embalmers.</span><?php endif; ?>
                        </div>
                    </fieldset>
                    <fieldset class="fs-field fs-span2">
                        <legend>Route stops</legend>
                        <div id="fsStops"></div>
                        <button type="button" class="fs-link" onclick="fsAddStop({})">+ Add stop</button>
                    </fieldset>
                    <label class="fs-field fs-span2">
                        <span>Notes</span>
                        <textarea name="notes" id="fsNotes" class="fs-input fs-textarea" rows="2" maxlength="2000"></textarea>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('fsTripModal')">Cancel</button>
                <button type="submit" class="btn btn-primary" id="fsTripSave">Schedule trip</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canSettings): ?>
<div id="fsSettingsModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="fsSettingsTitle">
    <div class="modal-content fs-modal">
        <div class="modal-header">
            <h3 class="modal-title" id="fsSettingsTitle">Fleet schedule settings</h3>
            <button type="button" class="modal-close" onclick="closeModal('fsSettingsModal')" aria-label="Close">&times;</button>
        </div>
        <form id="fsSettingsForm" onsubmit="event.preventDefault(); fsSaveSettings();">
            <div class="modal-body">
                <p class="fs-hint">Default trip lengths are used when a trip is booked. Existing trips keep their times.</p>
                <div class="fs-grid">
                    <?php foreach (['pickup' => 'Pick-up', 'burial' => 'Burial', 'transfer' => 'Transfer', 'cremation' => 'Cremation', 'other' => 'Other'] as $k => $label): ?>
                        <label class="fs-field"><span><?php echo h($label); ?> (minutes)</span>
                            <input type="number" name="duration_<?php echo h($k); ?>" class="fs-input" min="15" max="1440" step="15" required value="<?php echo (int)$settings['durations'][$k]; ?>"></label>
                    <?php endforeach; ?>
                    <label class="fs-field"><span>Buffer between trips (minutes)</span>
                        <input type="number" name="buffer_minutes" class="fs-input" min="0" max="240" step="5" required value="<?php echo (int)$settings['buffer_minutes']; ?>"></label>
                    <label class="fs-field"><span>Working hours start</span>
                        <input type="time" name="day_start" class="fs-input" step="1800" required value="<?php echo h($settings['day_start']); ?>"></label>
                    <label class="fs-field"><span>Working hours end</span>
                        <input type="time" name="day_end" class="fs-input" step="1800" required value="<?php echo h($settings['day_end']); ?>"></label>
                    <label class="fs-check fs-span2"><input type="checkbox" name="night_lane" value="1" <?php echo $settings['night_lane'] ? 'checked' : ''; ?>> Show a Night lane for after-hours pick-ups</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('fsSettingsModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save settings</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const FS = {
    api: '../api/fleet_schedule.php',
    canEdit: <?php echo $canEdit ? 'true' : 'false'; ?>,
    settings: <?php echo json_encode($settings); ?>,
    tripTypes: <?php echo json_encode(FLEET_TRIP_TYPES); ?>,
    tripStatus: <?php echo json_encode(FLEET_TRIP_STATUS); ?>,
    vehicleTypes: <?php echo json_encode(FLEET_VEHICLE_TYPES); ?>,
    stopTypes: <?php echo json_encode(FLEET_STOP_TYPES); ?>,
    crewRoles: <?php echo json_encode(FLEET_CREW_ROLES); ?>,
    view: 'day',
    rows: 'vehicle',
    date: null,
    data: null,
    range: null,
};
const SLOT_W = 44;
const SLOT_MIN = 30;

// ── Date helpers (local time; the server and the office are both Asia/Manila) ──
const pad = n => String(n).padStart(2, '0');
const ymd = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const fmtDT = d => `${ymd(d)} ${pad(d.getHours())}:${pad(d.getMinutes())}:00`;
const parseDT = s => new Date(String(s).replace(' ', 'T'));
const parseDay = s => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
const addDays = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
const addMin = (d, n) => new Date(d.getTime() + n * 60000);
const hmToMin = hm => { const [h, m] = hm.split(':').map(Number); return h * 60 + m; };
const atMinutes = (day, min) => { const d = parseDay(day); d.setMinutes(min); return d; };
const toInput = s => s ? String(s).replace(' ', 'T').slice(0, 16) : '';
const fromInput = s => s ? s.replace('T', ' ') + ':00' : '';
function fmtTime(d) {
    if (!(d instanceof Date)) d = parseDT(d);
    const h = d.getHours() % 12 || 12;
    return `${h}:${pad(d.getMinutes())} ${d.getHours() < 12 ? 'AM' : 'PM'}`;
}
function fmtDate(d, opts) {
    if (!(d instanceof Date)) d = parseDT(d);
    return d.toLocaleDateString('en-US', opts || { month: 'short', day: 'numeric', year: 'numeric' });
}
const fmtDateTime = s => `${fmtDate(s)} · ${fmtTime(s)}`;

function csrf() {
    return document.querySelector('meta[name="csrf-token"]').content;
}
async function fsGet(params) {
    try {
        const res = await fetch(FS.api + '?' + new URLSearchParams(params));
        return await res.json();
    } catch (e) {
        return { success: false, message: 'Network error — please try again.' };
    }
}
async function fsPost(fields, formData) {
    const fd = formData || new FormData();
    Object.entries(fields).forEach(([k, v]) => fd.append(k, v == null ? '' : v));
    fd.append('csrf_token', csrf());
    try {
        const res = await fetch(FS.api, { method: 'POST', body: fd });
        return await res.json();
    } catch (e) {
        return { success: false, message: 'Network error — nothing was changed.' };
    }
}
const typeClass = t => (t === 'pickup' || t === 'burial' || t === 'maintenance') ? t : 'other';

// ── Range & loading ──
function fsRange() {
    const d = parseDay(FS.date);
    let start, end;
    if (FS.view === 'day') {
        start = d; end = addDays(d, 1);
    } else if (FS.view === 'week') {
        start = addDays(d, -((d.getDay() + 6) % 7)); end = addDays(start, 7);
    } else {
        start = new Date(d.getFullYear(), d.getMonth(), 1); end = new Date(d.getFullYear(), d.getMonth() + 1, 1);
    }
    const days = [];
    for (let x = start; x < end; x = addDays(x, 1)) days.push(ymd(x));
    return { start: ymd(start) + ' 00:00:00', end: ymd(end) + ' 00:00:00', days };
}

function fsFilters() {
    return {
        type: document.getElementById('fsFType').value,
        vehicle_type: document.getElementById('fsFVehicleType').value,
        driver_id: document.getElementById('fsFDriver').value,
        status: document.getElementById('fsFStatus').value,
        chapel_id: document.getElementById('fsFChapel').value,
    };
}

async function fsLoad() {
    FS.range = fsRange();
    document.getElementById('fsDate').value = FS.date;
    const first = parseDay(FS.range.days[0]);
    document.getElementById('fsRangeLabel').textContent = FS.view === 'day'
        ? fmtDate(first, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })
        : FS.view === 'week'
            ? `${fmtDate(first, { month: 'short', day: 'numeric' })} – ${fmtDate(parseDay(FS.range.days[6]))}`
            : fmtDate(first, { month: 'long', year: 'numeric' });
    const r = await fsGet({ action: 'board', start: FS.range.start, end: FS.range.end, view: FS.rows, ...fsFilters() });
    if (!r.success) {
        document.getElementById('fsBoard').innerHTML = `<div class="fs-loading">${escapeHtml(r.message || 'Could not load the schedule.')}</div>`;
        return;
    }
    FS.data = r.data;
    fsRender();
    fsLoadConflicts();
}

async function fsLoadConflicts() {
    const days = FS.range.days;
    const r = await fsGet({ action: 'conflicts', date: days[0], to: days[days.length - 1] });
    const list = document.getElementById('fsConflictList');
    const items = r.success ? r.data : [];
    document.getElementById('fsConflictCount').textContent = items.length;
    if (!r.success) { list.innerHTML = `<p class="fs-muted">${escapeHtml(r.message)}</p>`; return; }
    if (!items.length) { list.innerHTML = '<p class="fs-muted">No conflicts in this range.</p>'; return; }
    list.innerHTML = items.map(c => `
        <button type="button" class="fs-conflict fs-lv-${escapeHtml(c.level)}" data-trip="${Number(c.trip_id)}">
            <span class="fs-conflict-head"><strong>${escapeHtml(c.trip_code)}</strong> · ${escapeHtml(fmtDateTime(c.start))}</span>
            <span>${escapeHtml(c.message)}</span>
        </button>`).join('');
}

// ── Rendering ──
function fsRows() {
    const rows = FS.data.rows.slice();
    if (FS.data.blocks.some(b => b.kind === 'trip' && !b.row_id)) {
        rows.push({ id: 0, label: 'Unassigned', sub: FS.rows === 'driver' ? 'No driver' : 'No vehicle', kind: 'none' });
    }
    return rows;
}

function fsRowLabel(r) {
    let extra = '';
    if (r.kind === 'vehicle') {
        extra = `<span class="fs-row-sub">${escapeHtml(r.sub)} · ${escapeHtml(FS.vehicleTypes[r.type] || '')}</span>`;
        if (r.status !== 'available') extra += `<span class="fs-row-status fs-vs-${escapeHtml(r.status)}">${escapeHtml(r.status.replace(/_/g, ' '))}</span>`;
        (r.alerts || []).forEach(a => { extra += `<span class="fs-row-alert fs-lv-${escapeHtml(a.level)}" title="${escapeHtml(a.message)}">${a.level === 'danger' ? '!' : 'i'}</span>`; });
    } else if (r.sub) {
        extra = `<span class="fs-row-sub">${escapeHtml(r.sub)}</span>`;
    }
    return `<div class="fs-label"><span class="fs-row-name">${escapeHtml(r.label)}</span>${extra}</div>`;
}

function fsTitle(b) {
    if (b.kind === 'maintenance') return `${b.label}${b.shop ? ' — ' + b.shop : ''} (vehicle unavailable)`;
    return [
        `${b.trip_code} · ${FS.tripTypes[b.trip_type] || b.trip_type} · ${FS.tripStatus[b.status] || b.status}`,
        b.deceased_name ? `Deceased: ${b.deceased_name}` : null,
        `Route: ${b.origin || '—'} → ${b.destination || '—'}`,
        `${fmtDateTime(b.start)} – ${fmtTime(b.end)}`,
        `Vehicle: ${b.vehicle || 'not assigned'} · Driver: ${b.driver || 'not assigned'}`,
        b.needs_reschedule ? `Needs rescheduling: ${b.reschedule_reason}` : null,
    ].filter(Boolean).join('\n');
}

function fsBlock(b, style, opts = {}) {
    const editable = b.kind === 'trip' && b.editable && FS.canEdit;
    const cls = ['fs-block', 'fs-t-' + typeClass(b.trip_type), 'fs-s-' + (b.status || 'maint')];
    if (b.needs_reschedule) cls.push('fs-flag');
    if (editable) cls.push('fs-editable');
    if (opts.chip) cls.push('fs-chip');
    const body = b.kind === 'maintenance'
        ? `<span class="fs-b-code">${escapeHtml(b.label)}</span>`
        : opts.compact
            ? `<span class="fs-b-code">${escapeHtml(b.trip_code.replace(/^TRP-\d{4}-/, '#'))}</span>`
            : `<span class="fs-b-code">${opts.chip ? escapeHtml(fmtTime(b.start)) + ' · ' : ''}${escapeHtml(b.trip_code)}</span><span class="fs-b-name">${escapeHtml(b.deceased_name || b.destination || '')}</span>`;
    return `<div class="${cls.join(' ')}" style="${style || ''}" data-id="${Number(b.id)}" data-kind="${b.kind}" data-editable="${editable ? 1 : 0}"
        ${opts.vstart ? `data-vstart="${escapeHtml(opts.vstart)}"` : ''} title="${escapeHtml(fsTitle(b))}" ${b.kind === 'trip' ? 'tabindex="0" role="button"' : ''}>
        ${body}${editable && opts.resizable ? '<span class="fs-resize" aria-hidden="true"></span>' : ''}</div>`;
}

function fsRender() {
    const board = document.getElementById('fsBoard');
    const rows = fsRows();
    if (!rows.length) {
        board.innerHTML = `<div class="fs-loading">No ${FS.rows === 'driver' ? 'active drivers' : 'vehicles'} match the filters.</div>`;
        return;
    }
    board.innerHTML = FS.view === 'day' ? fsRenderDay(rows) : fsRenderGrid(rows, FS.view === 'month');
}

function fsRenderDay(rows) {
    const day = FS.range.days[0];
    const dayStart = hmToMin(FS.settings.day_start), dayEnd = hmToMin(FS.settings.day_end);
    const slots = (dayEnd - dayStart) / SLOT_MIN;
    const midnight = parseDay(day).getTime();
    const minOf = s => (parseDT(s).getTime() - midnight) / 60000;

    const lanes = {};
    rows.forEach(r => lanes[r.id] = { track: [], night: [] });
    FS.data.blocks.forEach(b => {
        const lane = lanes[b.row_id || 0];
        if (!lane) return;
        let s = minOf(b.start), e = minOf(b.end);
        if (b.kind === 'maintenance') { s = Math.max(s, dayStart); e = Math.min(e, dayEnd); }
        const visible = e > dayStart && s < dayEnd && !b.night;
        if (!visible) { if (b.kind === 'trip') lane.night.push(b); return; }
        const vs = Math.max(s, dayStart), ve = Math.min(e, dayEnd);
        const left = (vs - dayStart) / SLOT_MIN * SLOT_W;
        const width = Math.max(SLOT_W / 2, (ve - vs) / SLOT_MIN * SLOT_W);
        lane.track.push(fsBlock(b, `left:${left}px;width:${width - 2}px`, { resizable: true, vstart: fmtDT(addMin(parseDay(day), vs)) }));
    });
    const showNight = FS.settings.night_lane || Object.values(lanes).some(l => l.night.length);

    let head = '';
    for (let i = 0; i < slots; i++) {
        const m = dayStart + i * SLOT_MIN;
        head += `<span class="fs-slot-h${m % 60 ? ' half' : ''}">${m % 60 ? '' : escapeHtml(fmtTime(atMinutes(day, m)).replace(':00', ''))}</span>`;
    }
    const cols = `--fs-cols: 170px ${slots * SLOT_W}px${showNight ? ' 150px' : ''}`;
    let html = `<div class="fs-grid-day" style="${cols}; --fs-slot:${SLOT_W}px">
        <div class="fs-row fs-head"><div class="fs-label fs-corner">${FS.rows === 'driver' ? 'Driver' : 'Vehicle'}</div>
        <div class="fs-times">${head}</div>${showNight ? '<div class="fs-night-h">Night</div>' : ''}</div>`;
    rows.forEach(r => {
        const l = lanes[r.id];
        html += `<div class="fs-row">${fsRowLabel(r)}
            <div class="fs-track" data-row="${Number(r.id)}" data-date="${day}">${l.track.join('')}</div>
            ${showNight ? `<div class="fs-night" data-row="${Number(r.id)}" data-date="${day}">${l.night.sort((a, b) => a.start.localeCompare(b.start)).map(b => fsBlock(b, '', { chip: true })).join('')}</div>` : ''}
        </div>`;
    });
    return html + '</div>';
}

function fsRenderGrid(rows, compact) {
    const days = FS.range.days;
    const today = ymd(new Date());
    const cells = {};
    rows.forEach(r => cells[r.id] = {});
    FS.data.blocks.forEach(b => {
        const lane = cells[b.row_id || 0];
        if (!lane) return;
        if (b.kind === 'maintenance') {
            days.forEach(d => {
                if (b.whole_row || b.start.slice(0, 10) === d) (lane[d] = lane[d] || { trips: [], maint: [] }).maint.push(b);
            });
            return;
        }
        const d = b.start.slice(0, 10);
        (lane[d] = lane[d] || { trips: [], maint: [] }).trips.push(b);
    });
    const colW = compact ? 'minmax(40px, 1fr)' : 'minmax(120px, 1fr)';
    let html = `<div class="fs-grid-days${compact ? ' fs-compact' : ''}" style="--fs-cols: 170px repeat(${days.length}, ${colW})">
        <div class="fs-row fs-head"><div class="fs-label fs-corner">${FS.rows === 'driver' ? 'Driver' : 'Vehicle'}</div>
        ${days.map(d => { const x = parseDay(d); return `<button type="button" class="fs-day-h${d === today ? ' today' : ''}" data-goto="${d}" title="Open day view">
            <span>${escapeHtml(x.toLocaleDateString('en-US', { weekday: compact ? 'narrow' : 'short' }))}</span><strong>${x.getDate()}</strong></button>`; }).join('')}</div>`;
    rows.forEach(r => {
        html += `<div class="fs-row">${fsRowLabel(r)}`;
        days.forEach(d => {
            const c = cells[r.id][d] || { trips: [], maint: [] };
            const maint = c.maint.length ? fsBlock(c.maint[0], '', { chip: true, compact }) : '';
            const trips = c.trips.sort((a, b) => a.start.localeCompare(b.start)).map(b => fsBlock(b, '', { chip: true, compact })).join('');
            html += `<div class="fs-cell${d === today ? ' today' : ''}${c.maint.length ? ' fs-cell-maint' : ''}" data-row="${Number(r.id)}" data-date="${d}">${maint}${trips}</div>`;
        });
        html += '</div>';
    });
    return html + '</div>';
}

// ── Drag to move, drag the right edge to resize, click to open / create ──
let fsDrag = null;
function fsFind(id) {
    return FS.data.blocks.find(b => b.kind === 'trip' && Number(b.id) === Number(id));
}
function fsRowName(id) {
    const r = fsRows().find(x => Number(x.id) === Number(id));
    return r ? r.label + (r.sub && r.kind === 'vehicle' ? ` (${r.sub})` : '') : 'Unassigned';
}

function fsBindBoard() {
    const board = document.getElementById('fsBoard');
    board.addEventListener('pointerdown', e => {
        const block = e.target.closest('.fs-block[data-kind="trip"]');
        if (!block || e.button !== 0) return;
        const rect = block.getBoundingClientRect();
        fsDrag = {
            block, id: Number(block.dataset.id), x0: e.clientX, y0: e.clientY, moved: false,
            editable: block.dataset.editable === '1',
            mode: e.target.closest('.fs-resize') ? 'resize' : 'move',
            offsetX: e.clientX - rect.left, w0: block.offsetWidth,
        };
        block.setPointerCapture(e.pointerId);
    });
    board.addEventListener('pointermove', e => {
        const d = fsDrag;
        if (!d || !d.editable) return;
        const dx = e.clientX - d.x0, dy = e.clientY - d.y0;
        if (!d.moved && Math.hypot(dx, dy) < 5) return;
        d.moved = true;
        d.block.classList.add('fs-dragging');
        if (d.mode === 'resize') d.block.style.width = Math.max(SLOT_W - 2, d.w0 + dx) + 'px';
        else d.block.style.transform = `translate(${dx}px, ${dy}px)`;
    });
    board.addEventListener('pointerup', e => {
        const d = fsDrag;
        fsDrag = null;
        if (!d) return;
        if (!d.moved) { fsOpenDetail(d.id); return; }
        fsDrop(d, e);
    });
    board.addEventListener('pointercancel', () => { fsDrag = null; fsRender(); });
    board.addEventListener('keydown', e => {
        const block = e.target.closest('.fs-block[data-kind="trip"]');
        if (block && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); fsOpenDetail(Number(block.dataset.id)); }
    });
    board.addEventListener('click', e => {
        const goto = e.target.closest('[data-goto]');
        if (goto) { FS.date = goto.dataset.goto; fsSetView('day'); return; }
        if (!FS.canEdit || e.target.closest('.fs-block')) return;
        const slot = e.target.closest('.fs-track, .fs-cell, .fs-night');
        if (!slot) return;
        let start;
        if (slot.classList.contains('fs-track')) {
            const x = e.clientX - slot.getBoundingClientRect().left;
            start = atMinutes(slot.dataset.date, hmToMin(FS.settings.day_start) + Math.floor(x / SLOT_W) * SLOT_MIN);
        } else if (slot.classList.contains('fs-night')) {
            start = atMinutes(slot.dataset.date, hmToMin(FS.settings.day_end));
        } else {
            start = atMinutes(slot.dataset.date, Math.max(hmToMin(FS.settings.day_start), 9 * 60));
        }
        fsOpenCreate({ row: Number(slot.dataset.row), start: fmtDT(start) });
    });
    document.getElementById('fsConflictList').addEventListener('click', e => {
        const item = e.target.closest('[data-trip]');
        if (item) fsOpenDetail(Number(item.dataset.trip));
    });
}

async function fsDrop(d, e) {
    const b = fsFind(d.id);
    if (!b) { fsRender(); return; }
    if (d.mode === 'resize') {
        const slots = Math.max(1, Math.round((d.block.offsetWidth + 2) / SLOT_W));
        const end = addMin(parseDT(d.block.dataset.vstart || b.start), slots * SLOT_MIN);
        if (fmtDT(end) === b.end) { fsRender(); return; }
        fsPropose('resize', b, { scheduled_end: fmtDT(end) });
        return;
    }
    d.block.style.visibility = 'hidden';
    const el = document.elementFromPoint(e.clientX, e.clientY);
    d.block.style.visibility = '';
    const target = el && el.closest('.fs-track, .fs-cell, .fs-night');
    if (!target) { showToast('Drop the trip on a row of the board.', 'error'); fsRender(); return; }

    const orig = parseDT(b.start);
    let start = orig;
    if (target.classList.contains('fs-track')) {
        const x = e.clientX - target.getBoundingClientRect().left - d.offsetX;
        start = atMinutes(target.dataset.date, hmToMin(FS.settings.day_start) + Math.round(x / SLOT_W) * SLOT_MIN);
    } else if (target.classList.contains('fs-cell')) {
        start = atMinutes(target.dataset.date, orig.getHours() * 60 + orig.getMinutes());
    }
    const payload = {};
    if (fmtDT(start) !== b.start) payload.scheduled_start = fmtDT(start);
    const row = Number(target.dataset.row);
    if (row !== Number(b.row_id || 0)) payload[FS.rows === 'driver' ? 'driver_id' : 'vehicle_id'] = row;
    if (!Object.keys(payload).length) { fsRender(); return; }
    fsPropose('move', b, payload);
}

/** Check the drop, ask for confirmation, then save. Anything invalid snaps back. */
async function fsPropose(action, b, payload) {
    const check = await fsPost({ action, trip_id: b.id, confirm: 0, ...payload });
    if (!check.success) {
        showToast(check.message || 'That slot is not available.', 'error');
        fsRender();
        return;
    }
    const ch = check.data.changes;
    const lines = [];
    if (ch.scheduled_start || ch.scheduled_end) {
        const s = ch.scheduled_start || b.start, en = ch.scheduled_end || b.end;
        lines.push(`<li><strong>Time:</strong> ${escapeHtml(fmtDateTime(s))} – ${escapeHtml(fmtTime(en))} <span class="fs-muted">(was ${escapeHtml(fmtDateTime(b.start))} – ${escapeHtml(fmtTime(b.end))})</span></li>`);
    }
    if ('vehicle_id' in ch) lines.push(`<li><strong>Vehicle:</strong> ${escapeHtml(fsRowName(ch.vehicle_id || 0))}</li>`);
    if ('driver_id' in ch) lines.push(`<li><strong>Driver:</strong> ${escapeHtml(fsRowName(ch.driver_id || 0))}</li>`);
    const ok = await fsConfirm(`${action === 'resize' ? 'Resize' : 'Move'} ${b.trip_code}?`,
        `<p>No conflicts found. Save this change?</p><ul class="fs-confirm-list">${lines.join('')}</ul>
         <p class="fs-hint">The driver and crew are notified. Changes to a confirmed trip may need Admin approval.</p>`);
    if (!ok) { fsRender(); return; }
    const saved = await fsPost({ action, trip_id: b.id, confirm: 1, ...payload });
    showToast(saved.message || (saved.success ? 'Saved' : 'Not saved'), saved.success ? (saved.data && saved.data.pending_approval ? 'info' : 'success') : 'error');
    fsLoad();
}

function fsConfirm(title, html) {
    return new Promise(resolve => {
        document.getElementById('fsConfirmTitle').textContent = title;
        document.getElementById('fsConfirmBody').innerHTML = html;
        const yes = document.getElementById('fsConfirmYes'), no = document.getElementById('fsConfirmNo');
        const done = v => { yes.onclick = no.onclick = null; closeModal('fsConfirmModal'); resolve(v); };
        yes.onclick = () => done(true);
        no.onclick = () => done(false);
        openModal('fsConfirmModal');
        yes.focus();
    });
}

// ── Trip details ──
async function fsOpenDetail(id) {
    const body = document.getElementById('fsDetailBody'), foot = document.getElementById('fsDetailFooter');
    body.innerHTML = '<p class="fs-muted">Loading…</p>';
    foot.innerHTML = '';
    openModal('fsDetailModal');
    const r = await fsGet({ action: 'trip', id });
    if (!r.success) { body.innerHTML = `<p>${escapeHtml(r.message)}</p>`; return; }
    const t = r.data;
    document.getElementById('fsDetailTitle').textContent = `${t.trip_code} · ${FS.tripTypes[t.trip_type]}`;
    const row = (k, v) => v ? `<dt>${k}</dt><dd>${v}</dd>` : '';
    const crew = (t.crew || []).map(c => `${escapeHtml(c.full_name)} <span class="fs-muted">(${escapeHtml(FS.crewRoles[c.crew_role] || c.crew_role)})</span>`).join('<br>');
    const stops = (t.stops || []).map(s => `<li>${escapeHtml(FS.stopTypes[s.stop_type] || s.stop_type)}: ${escapeHtml(s.location)}${s.planned_time ? ' · ' + escapeHtml(fmtTime(s.planned_time)) : ''}</li>`).join('');
    body.innerHTML = `
        ${Number(t.needs_reschedule) === 1 ? `<div class="fs-flag-note">Needs rescheduling: ${escapeHtml(t.reschedule_reason)}. Drag the trip to the new time on the board.</div>` : ''}
        <dl class="fs-dl">
            ${row('Status', escapeHtml(FS.tripStatus[t.status]))}
            ${row('Deceased', escapeHtml(t.deceased_name))}
            ${row('Contract', escapeHtml(t.contract_number))}
            ${row('Family', escapeHtml(t.family_name))}
            ${row('When', escapeHtml(fmtDateTime(t.scheduled_start)) + ' – ' + escapeHtml(fmtTime(t.scheduled_end)))}
            ${row('Route', escapeHtml(t.origin) + ' → ' + escapeHtml(t.destination))}
            ${row('Cemetery', escapeHtml(t.cemetery_name))}
            ${row('Stops', stops ? `<ol class="fs-my-stops">${stops}</ol>` : '')}
            ${row('Vehicle', t.vehicle_name ? escapeHtml(`${t.vehicle_name} (${t.plate_number})`) : '<span class="fs-warn">Not assigned</span>')}
            ${row('Driver', t.driver_name ? escapeHtml(t.driver_name) : '<span class="fs-warn">Not assigned</span>')}
            ${row('Crew', crew)}
            ${row('Chapel', escapeHtml(t.chapel_name))}
            ${row('Hearse', t.trip_type === 'burial' ? (Number(t.hearse_included) === 1 ? 'Included in package' : (Number(t.hearse_fee) > 0 ? 'Fee billed: ₱' + Number(t.hearse_fee).toLocaleString('en-US', { minimumFractionDigits: 2 }) : 'Not billed')) : '')}
            ${row('Notes', escapeHtml(t.notes))}
            ${row('Cancel reason', escapeHtml(t.cancel_reason))}
            ${row('Created by', escapeHtml(t.created_by_name))}
        </dl>
        <div id="fsCancelBox" hidden>
            <label class="fs-field"><span>Reason for cancelling</span>
            <textarea id="fsCancelReason" class="fs-input fs-textarea" rows="2" maxlength="2000"></textarea></label>
        </div>`;
    let buttons = `<button type="button" class="btn btn-secondary" onclick="closeModal('fsDetailModal')">Close</button>`;
    if (FS.canEdit && !['completed', 'cancelled'].includes(t.status)) {
        buttons = `<button type="button" class="btn btn-danger" id="fsCancelBtn">Cancel trip</button>` + buttons;
    }
    foot.innerHTML = buttons;
    const cancelBtn = document.getElementById('fsCancelBtn');
    if (cancelBtn) cancelBtn.onclick = async () => {
        const box = document.getElementById('fsCancelBox');
        if (box.hidden) { box.hidden = false; cancelBtn.textContent = 'Confirm cancellation'; document.getElementById('fsCancelReason').focus(); return; }
        const r2 = await fsPost({ action: 'cancel', trip_id: t.id, cancel_reason: document.getElementById('fsCancelReason').value });
        showToast(r2.message, r2.success ? 'success' : 'error');
        if (r2.success) { closeModal('fsDetailModal'); fsLoad(); }
    };
}

// ── New trip ──
const FT = { slot: null, preferVehicle: null, preferDriver: null, availTimer: null, searchTimer: null, durationMin: 120 };

function fsOpenCreate(opts) {
    if (!FS.canEdit) return;
    const form = document.getElementById('fsTripForm');
    form.reset();
    document.getElementById('fsTripErrors').hidden = true;
    document.getElementById('fsStops').innerHTML = '';
    fsClearCase(true);
    FT.slot = opts.start || null;
    FT.preferVehicle = FS.rows === 'vehicle' && opts.row ? opts.row : null;
    FT.preferDriver = FS.rows === 'driver' && opts.row ? opts.row : null;
    openModal('fsTripModal');
    fsApplyPrefill();
}

function fsToggleType() {
    const burial = document.getElementById('fsTripType').value === 'burial';
    document.querySelectorAll('.fs-burial-only').forEach(el => el.hidden = !burial);
}

async function fsApplyPrefill() {
    fsToggleType();
    const type = document.getElementById('fsTripType').value;
    const hasCase = !!document.getElementById('fsReservationId').value;
    const r = await fsGet({
        action: 'prefill', type,
        reservation_id: document.getElementById('fsReservationId').value,
        deceased_id: document.getElementById('fsDeceasedId').value,
        pickup_contract_id: document.getElementById('fsContractId').value,
        start: hasCase && (type === 'pickup' || type === 'burial') ? '' : (FT.slot || ''),
    });
    if (!r.success) { showToast(r.message, 'error'); return; }
    const p = r.data;
    document.getElementById('fsStart').value = toInput(p.scheduled_start);
    document.getElementById('fsEnd').value = toInput(p.scheduled_end);
    FT.durationMin = (parseDT(p.scheduled_end) - parseDT(p.scheduled_start)) / 60000;
    if (p.origin) document.getElementById('fsOrigin').value = p.origin;
    if (p.destination) document.getElementById('fsDestination').value = p.destination;
    document.getElementById('fsCemetery').value = p.cemetery_name || '';
    if (p.chapel_id) document.getElementById('fsChapel').value = p.chapel_id;
    const note = document.getElementById('fsSourceNote');
    note.hidden = !p.source_label;
    note.textContent = p.source_label ? `${p.source_label}. If that date changes later, this trip is flagged "needs rescheduling".` : '';
    const included = p.hearse_included === true || p.hearse_included === 1;
    document.getElementById('fsHearseFee').disabled = included;
    document.getElementById('fsHearseFee').checked = false;
    document.getElementById('fsHearseLabel').textContent = included
        ? 'The service package already includes the hearse.'
        : `Add hearse fee (₱${Number(FS.settings.hearse_fee).toLocaleString('en-US', { minimumFractionDigits: 2 })}) to the case's billing`;
    if (p.driver_id && !FT.preferDriver) FT.preferDriver = p.driver_id;
    (p.crew || []).forEach(c => { const box = document.querySelector(`.fs-crew-box[value="${Number(c.staff_id)}"]`); if (box) box.checked = true; });
    document.getElementById('fsStops').innerHTML = '';
    (p.stops || []).forEach(fsAddStop);
    fsRefreshAvailability();
}

function fsAddStop(s) {
    const wrap = document.getElementById('fsStops');
    if (wrap.children.length >= 10) return;
    const div = document.createElement('div');
    div.className = 'fs-stop';
    div.innerHTML = `
        <select class="fs-input fs-input-sm" data-k="stop_type" aria-label="Stop type">${Object.entries(FS.stopTypes).map(([k, v]) => `<option value="${k}"${s.stop_type === k ? ' selected' : ''}>${escapeHtml(v)}</option>`).join('')}</select>
        <input type="text" class="fs-input fs-input-sm" data-k="location" maxlength="255" placeholder="Location" aria-label="Stop location" value="${escapeHtml(s.location || '')}">
        <input type="datetime-local" class="fs-input fs-input-sm" data-k="planned_time" step="1800" aria-label="Planned time" value="${escapeHtml(toInput(s.planned_time))}">
        <button type="button" class="fs-icon-btn" aria-label="Remove stop">&times;</button>`;
    div.querySelector('button').onclick = () => div.remove();
    wrap.appendChild(div);
}

function fsQueueAvailability() {
    clearTimeout(FT.availTimer);
    FT.availTimer = setTimeout(fsRefreshAvailability, 250);
}

async function fsRefreshAvailability() {
    const start = fromInput(document.getElementById('fsStart').value), end = fromInput(document.getElementById('fsEnd').value);
    const vSel = document.getElementById('fsVehicle'), dSel = document.getElementById('fsDriver');
    const note = document.getElementById('fsAvailNote');
    if (!start || !end || end <= start) return;
    const keepV = vSel.value || FT.preferVehicle, keepD = dSel.value || FT.preferDriver;
    const r = await fsGet({ action: 'availability', start, end, type: document.getElementById('fsTripType').value,
                            reservation_id: document.getElementById('fsReservationId').value });
    if (!r.success) { note.hidden = false; note.textContent = r.message; return; }
    const freeV = r.data.vehicles.filter(v => v.available), freeD = r.data.drivers.filter(d => d.available);
    vSel.innerHTML = '<option value="">Not assigned</option>' + freeV.map(v =>
        `<option value="${v.id}">${escapeHtml(v.vehicle_name)} (${escapeHtml(v.plate_number)})${v.preferred ? ' ★' : ''}</option>`).join('');
    dSel.innerHTML = '<option value="">Not assigned</option>' + freeD.map(d => `<option value="${d.id}">${escapeHtml(d.full_name)}</option>`).join('');
    const msgs = [];
    if (keepV) {
        if (freeV.some(v => String(v.id) === String(keepV))) vSel.value = keepV;
        else { const v = r.data.vehicles.find(x => String(x.id) === String(keepV)); if (v) msgs.push(`${v.vehicle_name} is not free: ${v.reasons.join(' ')}`); }
    } else {
        const pref = freeV.find(v => v.preferred);
        if (pref) vSel.value = pref.id;
    }
    if (keepD) {
        if (freeD.some(d => String(d.id) === String(keepD))) dSel.value = keepD;
        else { const d = r.data.drivers.find(x => String(x.id) === String(keepD)); if (d) msgs.push(`${d.full_name} is not free: ${d.reasons.join(' ')}`); }
    }
    if (!freeV.length) msgs.push('No vehicle is free at this time.');
    if (!freeD.length) msgs.push('No driver is free at this time.');
    note.hidden = !msgs.length;
    note.textContent = msgs.join(' ');
}

async function fsSearchCases() {
    const q = document.getElementById('fsCaseSearch').value.trim();
    const box = document.getElementById('fsCaseResults');
    if (q.length < 2) { box.hidden = true; return; }
    const r = await fsGet({ action: 'search', q });
    const rows = r.success ? r.data : [];
    box.hidden = false;
    box.innerHTML = rows.length ? rows.map((c, i) => `
        <button type="button" role="option" class="fs-case-opt" data-i="${i}">
            <strong>${escapeHtml(c.deceased_name || 'Unnamed')}</strong>
            <span class="fs-muted">${escapeHtml([c.contract_number, c.family_name ? 'Family: ' + c.family_name : null,
                c.pickup_datetime ? 'Pick-up ' + fmtDateTime(c.pickup_datetime) : null,
                c.interment_datetime ? 'Interment ' + fmtDateTime(c.interment_datetime) : null].filter(Boolean).join(' · '))}</span>
        </button>`).join('') : '<p class="fs-muted fs-pad">No matching reservations.</p>';
    box.querySelectorAll('.fs-case-opt').forEach(btn => btn.onclick = () => fsSelectCase(rows[Number(btn.dataset.i)]));
}

function fsSelectCase(c) {
    document.getElementById('fsReservationId').value = c.reservation_id || '';
    document.getElementById('fsDeceasedId').value = c.deceased_id || '';
    document.getElementById('fsContractId').value = c.pickup_contract_id || '';
    document.getElementById('fsCaseLabel').textContent = `${c.deceased_name || 'Unnamed'}${c.contract_number ? ' · ' + c.contract_number : ''}`;
    document.getElementById('fsCaseSelected').hidden = false;
    document.getElementById('fsCaseSearch').hidden = true;
    document.getElementById('fsCaseResults').hidden = true;
    const type = document.getElementById('fsTripType');
    if (type.value === 'pickup' && !c.pickup_contract_id && c.deceased_id) type.value = 'burial';
    fsApplyPrefill();
}

function fsClearCase(silent) {
    ['fsReservationId', 'fsDeceasedId', 'fsContractId'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('fsCaseSelected').hidden = true;
    const search = document.getElementById('fsCaseSearch');
    search.hidden = false;
    search.value = '';
    document.getElementById('fsCaseResults').hidden = true;
    if (silent !== true) fsApplyPrefill();
}

async function fsSubmitTrip() {
    const form = document.getElementById('fsTripForm');
    const errors = document.getElementById('fsTripErrors');
    const fd = new FormData(form);
    fd.set('scheduled_start', fromInput(document.getElementById('fsStart').value));
    fd.set('scheduled_end', fromInput(document.getElementById('fsEnd').value));
    document.querySelectorAll('.fs-crew-box:checked').forEach((box, i) => {
        fd.append(`crew[${i}][staff_id]`, box.value);
        fd.append(`crew[${i}][crew_role]`, box.dataset.role);
    });
    document.querySelectorAll('#fsStops .fs-stop').forEach((row, i) => {
        row.querySelectorAll('[data-k]').forEach(input => {
            fd.append(`stops[${i}][${input.dataset.k}]`, input.dataset.k === 'planned_time' ? fromInput(input.value) : input.value);
        });
    });
    const btn = document.getElementById('fsTripSave');
    btn.disabled = true;
    const r = await fsPost({ action: 'create' }, fd);
    btn.disabled = false;
    if (!r.success) {
        const list = r.data && r.data.conflicts ? r.data.conflicts.map(c => `<li>${escapeHtml(c.message)}</li>`).join('') : '';
        errors.innerHTML = list ? `<strong>This booking conflicts:</strong><ul>${list}</ul>` : escapeHtml(r.message);
        errors.hidden = false;
        errors.scrollIntoView({ block: 'nearest' });
        return;
    }
    closeModal('fsTripModal');
    showToast(r.message, 'success');
    fsLoad();
}

async function fsSaveSettings() {
    const fd = new FormData(document.getElementById('fsSettingsForm'));
    const r = await fsPost({ action: 'save_settings' }, fd);
    showToast(r.message, r.success ? 'success' : 'error');
    if (r.success) { FS.settings = r.data; closeModal('fsSettingsModal'); fsLoad(); }
}

function fsSetView(view) {
    FS.view = view;
    document.querySelectorAll('[data-view]').forEach(b => b.classList.toggle('active', b.dataset.view === view));
    fsLoad();
}

function fsStep(dir) {
    const d = parseDay(FS.date);
    if (FS.view === 'day') FS.date = ymd(addDays(d, dir));
    else if (FS.view === 'week') FS.date = ymd(addDays(d, 7 * dir));
    else FS.date = ymd(new Date(d.getFullYear(), d.getMonth() + dir, 1));
    fsLoad();
}

document.addEventListener('DOMContentLoaded', () => {
    FS.date = ymd(new Date());
    document.querySelectorAll('[data-view]').forEach(b => b.addEventListener('click', () => fsSetView(b.dataset.view)));
    document.querySelectorAll('[data-rows]').forEach(b => b.addEventListener('click', () => {
        FS.rows = b.dataset.rows;
        document.querySelectorAll('[data-rows]').forEach(x => x.classList.toggle('active', x === b));
        fsLoad();
    }));
    document.getElementById('fsPrev').onclick = () => fsStep(-1);
    document.getElementById('fsNext').onclick = () => fsStep(1);
    document.getElementById('fsToday').onclick = () => { FS.date = ymd(new Date()); fsLoad(); };
    document.getElementById('fsDate').onchange = e => { if (e.target.value) { FS.date = e.target.value; fsLoad(); } };
    ['fsFType', 'fsFVehicleType', 'fsFDriver', 'fsFStatus', 'fsFChapel'].forEach(id => document.getElementById(id).onchange = fsLoad);
    fsBindBoard();
    if (FS.canEdit) {
        document.getElementById('fsTripType').onchange = fsApplyPrefill;
        document.getElementById('fsStart').onchange = () => {
            const s = fromInput(document.getElementById('fsStart').value);
            if (s) document.getElementById('fsEnd').value = toInput(fmtDT(addMin(parseDT(s), FT.durationMin || 120)));
            fsQueueAvailability();
        };
        document.getElementById('fsEnd').onchange = fsQueueAvailability;
        document.getElementById('fsCaseSearch').oninput = () => { clearTimeout(FT.searchTimer); FT.searchTimer = setTimeout(fsSearchCases, 300); };
    }
    fsLoad();
});
</script>
<?php endif; ?>

<style>
.main-content:has(.fs-page) { background: #F4F2EE; }
.fs-page { font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", Inter, system-ui, sans-serif; color: #1D1D1F; min-width: 0; }
.fs-header { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
.fs-eyebrow { font-size: 13px; font-weight: 600; color: var(--color-accent-ink); }
.fs-header h2 { margin: 4px 0 6px; font-size: 34px; font-weight: 700; letter-spacing: -0.025em; }
.fs-header p { margin: 0; font-size: 15px; color: var(--color-text-muted); max-width: 720px; }
.fs-header-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.fs-card { background: #fff; border-radius: 20px; padding: 16px; box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04); }
.fs-btn { display: inline-flex; align-items: center; height: 40px; padding: 0 18px; border: none; border-radius: 999px; background: var(--color-primary); color: #fff;
          font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; white-space: nowrap; }
.fs-btn:hover { background: var(--color-primary-hover); }
.fs-btn-secondary { background: rgba(118,118,128,0.12); color: #1D1D1F; }
.fs-btn-secondary:hover { background: rgba(118,118,128,0.2); }
.fs-btn-sm { height: 34px; padding: 0 14px; }
.fs-icon-btn { width: 34px; height: 34px; border: none; border-radius: 10px; background: rgba(118,118,128,0.12); font-size: 20px; line-height: 1; cursor: pointer; color: #1D1D1F; flex: none; }
.fs-icon-btn:hover { background: rgba(118,118,128,0.2); }
.fs-input { width: 100%; box-sizing: border-box; height: 40px; padding: 0 12px; border: none; border-radius: 10px; background: rgba(118,118,128,0.12);
            font: inherit; font-size: 14px; color: #1D1D1F; }
.fs-input:focus, .fs-btn:focus-visible, .fs-icon-btn:focus-visible, .fs-seg button:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(31,51,46,.3); }
.fs-input-sm { height: 34px; width: auto; font-size: 13px; }
.fs-textarea { height: auto; padding: 10px 12px; resize: vertical; }
.fs-muted { color: var(--color-text-muted); font-size: 13px; }
.fs-hint { margin: 0; font-size: 13px; color: var(--color-text-muted); }
.fs-link { background: none; border: none; padding: 4px 0; color: var(--color-primary); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: underline; }

.fs-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 12px; }
.fs-seg { display: inline-flex; background: rgba(118,118,128,0.12); border-radius: 10px; padding: 2px; }
.fs-seg button { border: none; background: none; padding: 0 14px; height: 30px; border-radius: 8px; font: inherit; font-size: 13px; font-weight: 600; color: #3A3A3C; cursor: pointer; }
.fs-seg button.active { background: #fff; color: #1D1D1F; box-shadow: 0 1px 3px rgba(0,0,0,.12); }
.fs-nav { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.fs-range-label { font-weight: 600; font-size: 14px; margin-left: 4px; }
.fs-filters { display: flex; flex-wrap: wrap; gap: 6px; margin-left: auto; }

.fs-legend { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; margin: 0 4px 12px; font-size: 13px; }
.fs-legend span { display: inline-flex; align-items: center; gap: 6px; }
.fs-sw { width: 14px; height: 14px; border-radius: 4px; display: inline-block; }
.fs-sw-flag { background: #fff; box-shadow: inset 0 0 0 2px var(--color-danger); }

.fs-layout { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 16px; align-items: start; }
.fs-board-card { padding: 0; overflow: hidden; }
.fs-board-scroll { overflow: auto; max-height: calc(100vh - 290px); min-height: 240px; }
.fs-loading { padding: 40px; text-align: center; color: var(--color-text-muted); }

/* Board grid (day and week/month share the row structure) */
.fs-grid-day, .fs-grid-days { min-width: max-content; }
.fs-grid-days { min-width: 100%; }
.fs-row { display: grid; grid-template-columns: var(--fs-cols); border-bottom: 1px solid #EEECE8; min-height: 56px; }
.fs-head { position: sticky; top: 0; z-index: 3; background: #FAFAF8; min-height: 40px; }
.fs-label { position: sticky; left: 0; z-index: 2; background: #fff; border-right: 1px solid #EEECE8; padding: 8px 12px;
            display: flex; flex-wrap: wrap; align-content: center; gap: 2px 6px; }
.fs-head .fs-label { background: #FAFAF8; font-size: 12px; font-weight: 600; color: var(--color-text-muted); }
.fs-row-name { font-weight: 600; font-size: 13px; width: 100%; }
.fs-row-sub { font-size: 12px; color: var(--color-text-muted); }
.fs-row-status { font-size: 11px; padding: 1px 6px; border-radius: 999px; background: #FDF1D8; color: #8A5A00; text-transform: capitalize; }
.fs-vs-in_use { background: #E3F1FB; color: #0B5A8A; }
.fs-vs-out_of_service { background: #FBE4E2; color: var(--color-danger-ink); }
.fs-row-alert { width: 16px; height: 16px; border-radius: 50%; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; color: #fff; cursor: help; }
.fs-row-alert.fs-lv-danger { background: var(--color-danger); }
.fs-row-alert.fs-lv-warning { background: #E8A100; }
.fs-times { display: flex; }
.fs-slot-h { width: var(--fs-slot); flex: none; font-size: 11px; color: var(--color-text-muted); padding: 12px 0 0 4px; box-sizing: border-box; border-left: 1px solid #EEECE8; white-space: nowrap; }
.fs-slot-h.half { border-left-style: dashed; }
.fs-night-h { display: flex; align-items: center; padding: 0 10px; font-size: 12px; font-weight: 600; color: #fff; background: #2F3A4A; }
.fs-track { position: relative; cursor: cell;
            background-image: repeating-linear-gradient(to right, #EEECE8 0 1px, transparent 1px var(--fs-slot)); }
.fs-night { background: #F1F2F5; border-left: 1px solid #DADDE3; padding: 4px; display: flex; flex-direction: column; gap: 3px; cursor: cell; }
.fs-day-h { border: none; background: none; border-left: 1px solid #EEECE8; padding: 4px; font: inherit; cursor: pointer; display: flex; flex-direction: column; align-items: center; justify-content: center; color: var(--color-text-muted); font-size: 11px; }
.fs-day-h strong { font-size: 14px; color: #1D1D1F; }
.fs-day-h.today strong { background: var(--color-primary); color: #fff; border-radius: 999px; min-width: 24px; padding: 1px 4px; }
.fs-cell { border-left: 1px solid #EEECE8; padding: 3px; display: flex; flex-direction: column; gap: 3px; cursor: cell; min-width: 0; }
.fs-cell.today { background: #FBFAF6; }
.fs-compact .fs-cell { padding: 2px; gap: 2px; }

/* Trip and maintenance blocks */
.fs-block { position: absolute; top: 6px; bottom: 6px; border-radius: 8px; padding: 4px 8px; box-sizing: border-box; color: #fff; overflow: hidden;
            font-size: 12px; line-height: 1.25; display: flex; flex-direction: column; justify-content: center; user-select: none; touch-action: none; cursor: pointer; }
.fs-chip { position: relative; top: auto; bottom: auto; min-height: 22px; padding: 3px 6px; }
.fs-compact .fs-chip { min-height: 16px; padding: 1px 3px; font-size: 10px; border-radius: 4px; }
.fs-block.fs-editable { cursor: grab; }
.fs-block.fs-dragging { cursor: grabbing; z-index: 10; opacity: .9; box-shadow: 0 6px 18px rgba(0,0,0,.25); }
.fs-b-code { font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.fs-b-name { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; opacity: .92; }
.fs-t-pickup { background: #0F8B80; }
.fs-t-burial { background: #6E46AE; }
.fs-t-other { background: var(--color-text-muted); }
.fs-t-maintenance { background: repeating-linear-gradient(45deg, #F2B33D 0 8px, #F7CD74 8px 16px); color: #5A3B00; cursor: not-allowed; }
.fs-track > .fs-t-maintenance { z-index: 0; opacity: .85; }
.fs-cell-maint { background: repeating-linear-gradient(45deg, rgba(242,179,61,.16) 0 8px, transparent 8px 16px); }
.fs-s-dispatched, .fs-s-en_route, .fs-s-arrived { box-shadow: inset 4px 0 0 rgba(255,255,255,.8); }
.fs-s-completed { opacity: .55; }
.fs-s-cancelled { opacity: .4; text-decoration: line-through; }
.fs-block.fs-flag { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--color-danger); }
.fs-resize { position: absolute; top: 0; right: 0; bottom: 0; width: 8px; cursor: ew-resize; background: rgba(255,255,255,.25); }
.fs-block:focus-visible { outline: 3px solid #1D1D1F; outline-offset: 1px; }

/* Conflict panel */
.fs-conflicts h3 { margin: 0 0 10px; font-size: 16px; display: flex; align-items: center; gap: 8px; }
.fs-count { font-size: 12px; background: var(--color-danger); color: #fff; border-radius: 999px; padding: 1px 8px; }
.fs-conflict-list { display: flex; flex-direction: column; gap: 8px; max-height: calc(100vh - 340px); overflow: auto; }
.fs-conflict { text-align: left; border: none; border-left: 4px solid #E8A100; background: #FFF8E6; border-radius: 10px; padding: 8px 10px; font: inherit; font-size: 13px;
               display: flex; flex-direction: column; gap: 2px; cursor: pointer; color: #1D1D1F; }
.fs-conflict.fs-lv-danger { border-left-color: var(--color-danger); background: #FDEDEC; }
.fs-conflict-head { font-size: 12px; color: #3A3A3C; }

/* Modals */
.fs-modal { max-width: 560px; width: calc(100% - 32px); }
.fs-modal-sm { max-width: 440px; }
.fs-modal-lg { max-width: 820px; }
.fs-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 14px; }
.fs-span2 { grid-column: 1 / -1; }
.fs-field { display: flex; flex-direction: column; gap: 5px; font-size: 13px; color: var(--color-text-muted); border: none; padding: 0; margin: 0; min-width: 0; }
.fs-field > span, .fs-field legend { font-weight: 500; padding: 0; }
.fs-check { display: flex; align-items: center; gap: 8px; font-size: 14px; color: #1D1D1F; }
.fs-crew { display: flex; flex-wrap: wrap; gap: 6px 16px; }
.fs-crew small { color: var(--color-text-muted); }
.fs-stop { display: grid; grid-template-columns: 130px 1fr 190px 34px; gap: 6px; margin-bottom: 6px; }
.fs-stop .fs-input-sm { width: 100%; }
.fs-case { display: flex; align-items: center; justify-content: space-between; gap: 8px; background: #EEF5F3; border-radius: 10px; padding: 8px 12px; color: #1D1D1F; font-weight: 600; }
.fs-case-results { border: 1px solid #E5E3DE; border-radius: 10px; max-height: 220px; overflow: auto; background: #fff; }
.fs-case-opt { display: flex; flex-direction: column; gap: 2px; width: 100%; text-align: left; border: none; border-bottom: 1px solid #F0EEEA; background: none; padding: 8px 12px; font: inherit; font-size: 14px; cursor: pointer; color: #1D1D1F; }
.fs-case-opt:hover, .fs-case-opt:focus { background: #F6F5F1; outline: none; }
.fs-pad { padding: 10px 12px; margin: 0; }
.fs-errors { background: #FDEDEC; color: var(--color-danger-ink); border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; font-size: 14px; }
.fs-errors ul { margin: 6px 0 0; padding-left: 18px; }
.fs-dl { display: grid; grid-template-columns: 120px 1fr; gap: 6px 12px; margin: 0; font-size: 14px; }
.fs-dl dt { color: var(--color-text-muted); }
.fs-dl dd { margin: 0; }
.fs-warn { color: var(--color-danger-ink); font-weight: 600; }
.fs-flag-note { background: #FDEDEC; color: var(--color-danger-ink); border-radius: 10px; padding: 8px 12px; margin: 6px 0 12px; font-size: 13px; font-weight: 500; }
.fs-confirm-list { padding-left: 18px; margin: 8px 0; font-size: 14px; }

/* Driver "My Schedule" */
.fs-empty { text-align: center; color: var(--color-text-muted); padding: 40px; }
.fs-my-day h3 { font-size: 15px; margin: 20px 4px 10px; }
.fs-my-trip { display: flex; gap: 16px; margin-bottom: 10px; border-left: 6px solid var(--color-text-muted); }
.fs-my-pickup { border-left-color: #0F8B80; }
.fs-my-burial { border-left-color: #6E46AE; }
.fs-my-time { display: flex; flex-direction: column; min-width: 80px; }
.fs-my-time strong { font-size: 18px; }
.fs-my-time span { font-size: 13px; color: var(--color-text-muted); }
.fs-my-body { display: flex; flex-direction: column; gap: 4px; font-size: 14px; min-width: 0; }
.fs-my-title { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.fs-my-stops { margin: 2px 0; padding-left: 18px; font-size: 13px; }
.fs-pill { font-size: 12px; font-weight: 600; color: #fff; border-radius: 999px; padding: 2px 10px; background: var(--color-text-muted); }
.fs-pill-pickup { background: #0F8B80; }
.fs-pill-burial { background: #6E46AE; }
.fs-status { font-size: 12px; color: #3A3A3C; background: rgba(118,118,128,0.12); border-radius: 999px; padding: 2px 8px; }

@media (max-width: 1100px) {
    .fs-layout { grid-template-columns: minmax(0, 1fr); }
    .fs-filters { margin-left: 0; }
    .fs-board-scroll, .fs-conflict-list { max-height: none; }
    .fs-board-scroll { max-height: 70vh; }
}
@media (max-width: 640px) {
    .fs-header h2 { font-size: 28px; }
    .fs-grid { grid-template-columns: 1fr; }
    .fs-stop { grid-template-columns: 1fr 34px; }
    .fs-stop [data-k="location"], .fs-stop [data-k="planned_time"] { grid-column: 1 / 2; }
    .fs-label { max-width: 170px; }
    .fs-my-trip { flex-direction: column; gap: 6px; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
