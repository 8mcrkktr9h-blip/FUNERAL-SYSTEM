<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../config/database.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
if (!$user->isAdmin() && !$user->isHeadManager()) {
    header('Location: ../dashboard.php');
    exit;
}

$pageSize = 100;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $page !== false && $page !== null ? max(1, $page) : 1;
$fromInput = isset($_GET['from']) && is_string($_GET['from']) ? trim($_GET['from']) : '';
$toInput = isset($_GET['to']) && is_string($_GET['to']) ? trim($_GET['to']) : '';
$fromDateTime = null;
$toDateTime = null;
$filterError = '';
foreach (['from' => $fromInput, 'to' => $toInput] as $label => $value) {
    if ($value === '') {
        continue;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$parsed || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count']))) {
        $filterError = 'Enter a valid start and end date/time.';
        break;
    }
    if ($label === 'from') {
        $fromDateTime = $parsed;
    } else {
        $toDateTime = $parsed;
    }
}
if ($filterError === '' && $fromDateTime && $toDateTime && $fromDateTime > $toDateTime) {
    $filterError = 'The start date/time must be before the end date/time.';
}
$offset = ($page - 1) * $pageSize;
$activities = [];
$activityError = $filterError !== '';

try {
    if (!$activityError) {
        $db = Database::getInstance()->getConnection();
    $dateConditions = [];
    $queryParams = [];
    if ($fromDateTime) {
        $dateConditions[] = 'activity_events.event_date >= ?';
        $queryParams[] = $fromDateTime->format('Y-m-d H:i:s');
    }
    if ($toDateTime) {
        $dateConditions[] = 'activity_events.event_date <= ?';
        $queryParams[] = $toDateTime->format('Y-m-d H:i:s');
    }
    $dateFilter = $dateConditions ? 'WHERE ' . implode(' AND ', $dateConditions) : '';
    $query = $db->prepare("
        SELECT * FROM (
        (
            SELECT 'activity' AS event_type, a.activity_type,
                   a.description,
                   COALESCE(st.full_name, st.username, 'system') AS username,
                   a.created_at AS event_date,
                   a.created_at AS sort_date,
                   0 AS is_future
            FROM activities a
            LEFT JOIN staff st ON st.id = a.staff_id
            WHERE a.created_at IS NOT NULL
        )
        UNION ALL
        (
            SELECT 'reservation' AS event_type, 'reservation' AS activity_type,
                   CONCAT(COALESCE(NULLIF(r.family_name, ''), 'Reservation'), ' — ',
                          COALESCE(NULLIF(svc.name, ''), 'Service'), ' (',
                          COALESCE(r.status, 'pending'), ')') AS description,
                   COALESCE(st.full_name, st.username, 'guest') AS username,
                   CONCAT(r.reservation_date, ' ', COALESCE(r.reservation_time, '00:00:00')) AS event_date,
                   CONCAT(r.reservation_date, ' ', COALESCE(r.reservation_time, '00:00:00')) AS sort_date,
                   IF(r.reservation_date >= CURDATE(), 1, 0) AS is_future
            FROM reservations r
            LEFT JOIN service_types svc ON svc.id = r.service_type_id
            LEFT JOIN staff st ON st.id = r.created_by
        )
        UNION ALL
        (
            SELECT 'schedule' AS event_type, 'schedule' AS activity_type,
                   CONCAT(COALESCE(NULLIF(s.client_name, ''), 'Client'), ' — Chapel #',
                          COALESCE(s.chapel_id, '—'), ' (', COALESCE(s.status, 'scheduled'), ')') AS description,
                   COALESCE(st.full_name, st.username, 'system') AS username,
                   CONCAT(s.date, ' 00:00:00') AS event_date,
                   CONCAT(s.date, ' 00:00:00') AS sort_date,
                   IF(s.date >= CURDATE(), 1, 0) AS is_future
            FROM schedules s
            LEFT JOIN staff st ON st.id = s.user_id
        )
        ) AS activity_events
        {$dateFilter}
        ORDER BY is_future ASC, sort_date DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($queryParams as $index => $value) {
        $query->bindValue($index + 1, $value, PDO::PARAM_STR);
    }
    $query->bindValue(':limit', $pageSize + 1, PDO::PARAM_INT);
    $query->bindValue(':offset', $offset, PDO::PARAM_INT);
    $query->execute();
    $activities = $query->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    error_log('Activity feed query failed: ' . $e->getMessage());
    $activityError = true;
}

$hasNextPage = count($activities) > $pageSize;
if ($hasNextPage) {
    array_pop($activities);
}
$filterQuery = array_filter(['from' => $fromInput, 'to' => $toInput], static fn($value) => $value !== '');
$previousPageUrl = '?' . http_build_query($filterQuery + ['page' => $page - 1]);
$nextPageUrl = '?' . http_build_query($filterQuery + ['page' => $page + 1]);

$typeStyles = [
    'login' => ['#22c55e', 'Login'],
    'logout' => ['#f59e0b', 'Logout'],
    'reservation' => ['#3b82f6', 'Reservation'],
    'schedule' => ['#8b5cf6', 'Schedule'],
    'inventory' => ['#f97316', 'Inventory'],
    'staff' => ['#06b6d4', 'Staff'],
    'billing' => ['#1d9e75', 'Billing'],
];

include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container activity-page">
    <div class="page-header">
        <div>
            <h2>Activity Feed</h2>
            <p>Recent system activity, reservations, and schedules</p>
        </div>
    </div>

    <section class="content-card" aria-label="Activity feed">
        <div class="card-header activity-feed-header">
            <h3>Latest activity</h3>
            <?php if (!$activityError): ?>
                <span class="activity-feed-count"><?php echo number_format(count($activities)); ?> shown</span>
            <?php endif; ?>
        </div>

        <form class="activity-range-filters" method="get">
            <div class="activity-range-heading">
                <span class="activity-range-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><rect x="3.5" y="5" width="17" height="15.5" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M7.5 3.5v3M16.5 3.5v3M4 9.5h16M8 13h2M14 13h2M8 16.5h2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                </span>
                <div>
                    <h4>Filter by date and time</h4>
                    <p>Choose a period to narrow the activity shown.</p>
                </div>
            </div>
            <div class="activity-range-controls">
                <div class="activity-range-field">
                    <label for="activity-from">START</label>
                    <input id="activity-from" type="datetime-local" name="from" value="<?php echo htmlspecialchars($fromInput, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <span class="activity-range-separator" aria-hidden="true">to</span>
                <div class="activity-range-field">
                    <label for="activity-to">END</label>
                    <input id="activity-to" type="datetime-local" name="to" value="<?php echo htmlspecialchars($toInput, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="activity-range-actions">
                    <button type="submit" class="activity-range-submit">Apply range</button>
                    <a href="activity.php" class="activity-range-clear">Reset</a>
                </div>
            </div>
        </form>

        <?php if ($filterError !== ''): ?>
            <div class="activity-feed-message activity-feed-error" role="alert">
                <?php echo htmlspecialchars($filterError, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php elseif ($activityError): ?>
            <div class="activity-feed-message activity-feed-error" role="alert">
                The activity feed could not be loaded. Please refresh the page to try again.
            </div>
        <?php elseif (empty($activities)): ?>
            <div class="activity-feed-message">No activity found for the selected date and time range.</div>
        <?php else: ?>
            <div class="activity-feed-list">
                <?php foreach ($activities as $activity):
                    $type = strtolower((string)($activity['activity_type'] ?? $activity['event_type'] ?? 'activity'));
                    [$color, $label] = $typeStyles[$type] ?? ['#1d322d', 'Activity'];
                    $eventDate = $activity['event_date'] ?? '';
                    $dateTimestamp = $eventDate !== '' ? strtotime((string)$eventDate) : false;
                    $isFuture = (int)($activity['is_future'] ?? 0) === 1;
                    ?>
                    <article class="activity-feed-row<?php echo $isFuture ? ' is-upcoming' : ''; ?>">
                        <div class="activity-feed-icon" style="--activity-color: <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>; background-color: <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>1a;">
                            <?php echo htmlspecialchars(substr($label, 0, 1), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div class="activity-feed-content">
                            <div class="activity-feed-description">
                                <?php echo htmlspecialchars((string)($activity['description'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div class="activity-feed-meta">
                                <span class="activity-feed-type" style="--activity-color: <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>; background-color: <?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>1a;">
                                    <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="activity-feed-user">
                                    <?php echo htmlspecialchars((string)($activity['username'] ?? 'system'), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <?php if ($dateTimestamp !== false): ?>
                                    <time class="activity-feed-date" datetime="<?php echo htmlspecialchars(date(DATE_ATOM, $dateTimestamp), ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars(date('M j, Y · g:i A', $dateTimestamp), ENT_QUOTES, 'UTF-8'); ?>
                                    </time>
                                <?php endif; ?>
                                <?php if ($isFuture): ?><span class="activity-feed-upcoming">Upcoming</span><?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$activityError && ($page > 1 || $hasNextPage)): ?>
            <nav class="activity-feed-pagination" aria-label="Activity feed pages">
                <?php if ($page > 1): ?>
                    <a href="<?php echo htmlspecialchars($previousPageUrl, ENT_QUOTES, 'UTF-8'); ?>" rel="prev">Previous</a>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>
                <span>Page <?php echo $page; ?></span>
                <?php if ($hasNextPage): ?>
                    <a href="<?php echo htmlspecialchars($nextPageUrl, ENT_QUOTES, 'UTF-8'); ?>" rel="next">Next</a>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>

<style>
    .activity-page .page-header { margin-bottom: 18px; }
    .activity-page .page-header h2 { margin: 0; }
    .activity-page .page-header p { color: var(--text-light); margin-top: 4px; }
    .activity-feed-header { justify-content: space-between; }
    .activity-feed-header h3 { margin: 0; }
    .activity-feed-count { color: var(--text-light); font-size: 0.8rem; font-weight: 600; }
    .activity-range-filters {
        display: flex; flex-direction: column; gap: 16px;
        padding: 20px 22px; border-bottom: 1px solid var(--border-color);
        background: linear-gradient(120deg, #f7faf8 0%, #f8fafc 100%);
    }
    .activity-range-heading { display: flex; align-items: center; gap: 11px; }
    .activity-range-icon {
        width: 38px; height: 38px; flex: 0 0 38px; display: grid; place-items: center;
        border: 1px solid #dce8e1; border-radius: 11px; background: #fff; color: var(--primary-green, var(--color-primary));
    }
    .activity-range-icon svg { width: 20px; height: 20px; }
    .activity-range-heading h4 { margin: 0; color: var(--text-dark); font-size: 0.88rem; font-weight: 750; }
    .activity-range-heading p { margin: 3px 0 0; color: var(--text-light); font-size: 0.75rem; }
    .activity-range-controls { display: flex; align-items: flex-end; flex-wrap: wrap; gap: 12px; }
    .activity-range-field { display: flex; flex-direction: column; gap: 6px; }
    .activity-range-field label { color: #65716e; font-size: 0.65rem; font-weight: 800; letter-spacing: 0.08em; }
    .activity-range-field input {
        width: 230px; min-height: 42px; box-sizing: border-box; padding: 8px 11px;
        border: 1px solid #d9e1de; border-radius: 9px; background: #fff;
        color: var(--text-dark); font: inherit; font-size: 0.8rem;
        box-shadow: 0 1px 2px rgba(20, 32, 46, 0.03); transition: border-color 0.15s, box-shadow 0.15s;
    }
    .activity-range-field input:hover { border-color: #aebeb7; }
    .activity-range-field input:focus { outline: none; border-color: var(--primary-green, var(--color-primary)); box-shadow: 0 0 0 3px rgba(29, 50, 45, 0.1); }
    .activity-range-separator { padding: 0 2px 12px; color: #8b9692; font-size: 0.75rem; }
    .activity-range-actions { display: flex; align-items: center; gap: 14px; padding-bottom: 2px; }
    .activity-range-submit {
        min-height: 42px; padding: 0 17px; border: 0; border-radius: 9px;
        background: linear-gradient(135deg, var(--primary-green, var(--color-primary)), #29463f); color: #fff;
        font: inherit; font-size: 0.78rem; font-weight: 700; cursor: pointer;
        box-shadow: 0 3px 8px rgba(29, 50, 45, 0.15); transition: transform 0.15s, box-shadow 0.15s, background 0.15s;
    }
    .activity-range-submit:hover { background: #124416; box-shadow: 0 5px 12px rgba(29, 50, 45, 0.2); transform: translateY(-1px); }
    .activity-range-clear { padding: 8px 2px; color: #5f6e69; font-size: 0.78rem; font-weight: 700; text-decoration: none; }
    .activity-range-clear:hover { color: var(--primary-green, var(--color-primary)); text-decoration: underline; }
    .activity-feed-list { max-height: calc(100vh - 250px); min-height: 140px; overflow-y: auto; }
    .activity-feed-row {
        display: flex; align-items: flex-start; gap: 12px; padding: 14px 18px;
        border-bottom: 1px solid var(--border-color); transition: background 0.15s;
    }
    .activity-feed-row:last-child { border-bottom: 0; }
    .activity-feed-row:hover { background: var(--bg-light); }
    .activity-feed-row.is-upcoming { background: #fffdf0; }
    .activity-feed-icon {
        display: flex; align-items: center; justify-content: center; flex: 0 0 32px; height: 32px;
        border-radius: 9px; color: var(--activity-color);
        font-size: 0.78rem; font-weight: 800;
    }
    .activity-feed-content { flex: 1; min-width: 0; }
    .activity-feed-description { color: var(--text-dark); font-size: 0.9rem; font-weight: 600; line-height: 1.4; }
    .activity-feed-meta { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 5px; }
    .activity-feed-type {
        padding: 2px 8px; border-radius: 20px; color: var(--activity-color);
        font-size: 0.7rem; font-weight: 700;
    }
    .activity-feed-user { color: var(--text-light); font-size: 0.78rem; font-weight: 600; }
    .activity-feed-date { color: #77817d; font-size: 0.76rem; }
    .activity-feed-upcoming { padding: 2px 8px; border-radius: 20px; background: #fef3cd; color: #856404; font-size: 0.68rem; font-weight: 700; }
    .activity-feed-message { padding: 28px 18px; color: var(--text-light); text-align: center; }
    .activity-feed-error { color: #b42318; }
    .activity-feed-pagination {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 12px 18px; border-top: 1px solid var(--border-color); color: var(--text-light); font-size: 0.82rem;
    }
    .activity-feed-pagination a { color: var(--primary-green); font-weight: 700; text-decoration: none; }
    .activity-feed-pagination a:hover { text-decoration: underline; }
    @media (max-width: 560px) {
        .activity-feed-list { max-height: none; }
        .activity-feed-row { padding: 12px; }
        .activity-range-controls { align-items: stretch; flex-direction: column; }
        .activity-range-field, .activity-range-field input { width: 100%; box-sizing: border-box; }
        .activity-range-separator { display: none; }
        .activity-range-actions { width: 100%; padding-top: 2px; }
    }
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
