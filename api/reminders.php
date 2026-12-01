<?php
// Floating Reminders bubble (includes/reminders_widget.php, assets/js/reminders.js).
// GET  ?date=YYYY-MM-DD       → the day's reminders (+ overdue one-time reminders when it's today)
// GET  ?action=staff          → active staff for "For: Select staff"
// POST JSON {action: toggle|save|delete, ...} with the X-CSRF-Token header.
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';

date_default_timezone_set('Asia/Manila');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function remindersRespond($status, array $payload) {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

$user = new User();
if (!$user->isLoggedIn()) {
    remindersRespond(401, ['success' => false, 'message' => 'Your session ended. Please log in again.']);
}
$userId = (int)$_SESSION['user_id'];
$isAdmin = $user->isAdmin();
$pdo = Database::getInstance()->getConnection();
$today = date('Y-m-d');

const REMINDERS_VISIBLE_SQL = "(r.assigned_to = 'everyone'
    OR r.created_by = :uid
    OR (r.assigned_to = 'user' AND r.assigned_user_id = :uid2))";

function remindersValidDate($value) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);
    return $d && $d->format('Y-m-d') === $value ? $value : null;
}

/** Does a reminder fall on $date (Y-m-d)? Monthly repeats on the same day, or the month's last day if shorter. */
function remindersOccursOn(array $r, $date) {
    if ($date < $r['reminder_date']) return false;
    switch ($r['repeat_type']) {
        case 'daily': return true;
        case 'weekly': return date('N', strtotime($date)) === date('N', strtotime($r['reminder_date']));
        case 'monthly':
            $day = (int)date('j', strtotime($r['reminder_date']));
            $lastDay = (int)date('t', strtotime($date));
            return (int)date('j', strtotime($date)) === min($day, $lastDay);
        default: return $date === $r['reminder_date'];
    }
}

function remindersFetchVisible(PDO $pdo, $userId, $where = '', array $params = []) {
    $stmt = $pdo->prepare("
        SELECT r.*, au.full_name AS assigned_name
        FROM reminders r
        LEFT JOIN staff au ON au.id = r.assigned_user_id
        WHERE " . REMINDERS_VISIBLE_SQL . " {$where}
        ORDER BY r.reminder_time IS NULL, r.reminder_time, r.id");
    $stmt->execute(array_merge(['uid' => $userId, 'uid2' => $userId], $params));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Completion rows keyed "reminderId|date" for the given reminder ids. */
function remindersCompletions(PDO $pdo, array $ids) {
    if (!$ids) return [];
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT rc.reminder_id, rc.completion_date, s.full_name
        FROM reminder_completions rc LEFT JOIN staff s ON s.id = rc.completed_by
        WHERE rc.reminder_id IN ({$marks})");
    $stmt->execute(array_values($ids));
    $done = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $done[$row['reminder_id'] . '|' . $row['completion_date']] = (string)($row['full_name'] ?? '');
    }
    return $done;
}

function remindersItem(array $r, $date, $overdue, array $done, $userId, $isAdmin) {
    $key = $r['id'] . '|' . $date;
    $time = $r['reminder_time'] ? substr($r['reminder_time'], 0, 5) : null;
    return [
        'id' => (int)$r['id'],
        'title' => (string)$r['title'],
        'notes' => (string)($r['notes'] ?? ''),
        'date' => $date,
        'startDate' => $r['reminder_date'],
        'time' => $time,
        'dueAt' => $time ? strtotime("{$date} {$time}:00") * 1000 : null,
        'priority' => $r['priority'],
        'repeat' => $r['repeat_type'],
        'assignedTo' => $r['assigned_to'],
        'assignedUserId' => $r['assigned_user_id'] !== null ? (int)$r['assigned_user_id'] : null,
        'assignedName' => (string)($r['assigned_name'] ?? ''),
        'overdue' => $overdue,
        'done' => array_key_exists($key, $done),
        'doneBy' => $done[$key] ?? null,
        'canEdit' => $isAdmin || (int)$r['created_by'] === $userId,
    ];
}

/** Today's undone reminders plus overdue one-time reminders: the bubble's badge. */
function remindersBadge(PDO $pdo, $userId, $isAdmin, $today) {
    return count(array_filter(remindersDay($pdo, $userId, $isAdmin, $today, $today), static fn($i) => !$i['done']));
}

function remindersDay(PDO $pdo, $userId, $isAdmin, $date, $today) {
    $rows = remindersFetchVisible($pdo, $userId, 'AND r.reminder_date <= :d', ['d' => $date]);
    $done = remindersCompletions($pdo, array_column($rows, 'id'));
    $items = [];
    foreach ($rows as $r) {
        if (remindersOccursOn($r, $date)) {
            $items[] = remindersItem($r, $date, false, $done, $userId, $isAdmin);
        } elseif ($date === $today && $r['repeat_type'] === 'none' && $r['reminder_date'] < $today
            && !array_key_exists($r['id'] . '|' . $r['reminder_date'], $done)) {
            $items[] = remindersItem($r, $r['reminder_date'], true, $done, $userId, $isAdmin);
        }
    }
    return $items;
}

/** The reminder row when the user may see it, else null. */
function remindersFindVisible(PDO $pdo, $userId, $id) {
    $rows = remindersFetchVisible($pdo, $userId, 'AND r.id = :id', ['id' => (int)$id]);
    return $rows[0] ?? null;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (($_GET['action'] ?? '') === 'staff') {
            $stmt = $pdo->prepare("SELECT id, full_name FROM staff WHERE status = ? ORDER BY full_name");
            $stmt->execute(['active']);
            remindersRespond(200, ['success' => true, 'staff' => array_map(static fn($s) => ['id' => (int)$s['id'], 'name' => (string)$s['full_name']], $stmt->fetchAll(PDO::FETCH_ASSOC))]);
        }
        $date = remindersValidDate($_GET['date'] ?? $today) ?? $today;
        $items = remindersDay($pdo, $userId, $isAdmin, $date, $today);
        remindersRespond(200, [
            'success' => true,
            'date' => $date,
            'today' => $today,
            'serverNow' => time() * 1000,
            'items' => $items,
            'badge' => $date === $today
                ? count(array_filter($items, static fn($i) => !$i['done']))
                : remindersBadge($pdo, $userId, $isAdmin, $today),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        remindersRespond(405, ['success' => false, 'message' => 'Method not allowed.']);
    }
    if (!$user->validateCSRFToken((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        remindersRespond(403, ['success' => false, 'message' => 'Your session expired. Reload the page and try again.']);
    }
    $input = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($input)) $input = [];

    switch ((string)($input['action'] ?? '')) {
        case 'toggle':
            $reminder = remindersFindVisible($pdo, $userId, $input['id'] ?? 0);
            $date = remindersValidDate($input['date'] ?? '');
            if (!$reminder || !$date || !remindersOccursOn($reminder, $date)) {
                remindersRespond(404, ['success' => false, 'message' => 'This reminder is no longer available.']);
            }
            if (!empty($input['done'])) {
                $stmt = $pdo->prepare('INSERT IGNORE INTO reminder_completions (reminder_id, completion_date, completed_by, completed_at) VALUES (?, ?, ?, NOW())');
                $stmt->execute([(int)$reminder['id'], $date, $userId]);
            } else {
                $stmt = $pdo->prepare('DELETE FROM reminder_completions WHERE reminder_id = ? AND completion_date = ?');
                $stmt->execute([(int)$reminder['id'], $date]);
            }
            remindersRespond(200, ['success' => true, 'badge' => remindersBadge($pdo, $userId, $isAdmin, $today)]);

        case 'save':
            $id = (int)($input['id'] ?? 0);
            $existing = null;
            if ($id) {
                $existing = remindersFindVisible($pdo, $userId, $id);
                if (!$existing) remindersRespond(404, ['success' => false, 'message' => 'This reminder no longer exists.']);
                if (!$isAdmin && (int)$existing['created_by'] !== $userId) {
                    remindersRespond(403, ['success' => false, 'message' => 'Only the person who created this reminder or an admin can edit it.']);
                }
            }
            $errors = [];
            $title = trim(preg_replace('/\s+/', ' ', (string)($input['title'] ?? '')));
            if ($title === '') $errors['title'] = 'Enter a title.';
            elseif (mb_strlen($title) > 150) $errors['title'] = 'Title must be 150 characters or fewer.';
            $notes = trim((string)($input['notes'] ?? ''));
            if (mb_strlen($notes) > 1000) $errors['notes'] = 'Notes must be 1,000 characters or fewer.';
            $date = remindersValidDate($input['date'] ?? '');
            if (!$date) $errors['date'] = 'Choose a date.';
            $time = trim((string)($input['time'] ?? ''));
            if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) $errors['time'] = 'Enter a valid time.';
            $priority = ($input['priority'] ?? 'normal') === 'urgent' ? 'urgent' : 'normal';
            $assignedTo = (string)($input['assignedTo'] ?? 'me');
            if (!in_array($assignedTo, ['me', 'everyone', 'user'], true)) $errors['assignedTo'] = 'Choose who this is for.';
            $assignedUserId = null;
            if ($assignedTo === 'user') {
                $assignedUserId = (int)($input['assignedUserId'] ?? 0);
                $staffCheck = $pdo->prepare("SELECT 1 FROM staff WHERE id = ? AND status = 'active'");
                $staffCheck->execute([$assignedUserId]);
                if (!$staffCheck->fetchColumn()) $errors['assignedUserId'] = 'Choose a staff member.';
            }
            $repeat = (string)($input['repeat'] ?? 'none');
            if (!in_array($repeat, ['none', 'daily', 'weekly', 'monthly'], true)) $errors['repeat'] = 'Choose how often it repeats.';
            if ($errors) remindersRespond(422, ['success' => false, 'message' => reset($errors), 'errors' => $errors]);

            $values = [$title, $notes !== '' ? $notes : null, $date, $time !== '' ? $time . ':00' : null, $priority, $assignedTo, $assignedUserId, $repeat];
            if ($existing) {
                $stmt = $pdo->prepare('UPDATE reminders SET title = ?, notes = ?, reminder_date = ?, reminder_time = ?, priority = ?, assigned_to = ?, assigned_user_id = ?, repeat_type = ? WHERE id = ?');
                $stmt->execute(array_merge($values, [$id]));
            } else {
                $stmt = $pdo->prepare('INSERT INTO reminders (title, notes, reminder_date, reminder_time, priority, assigned_to, assigned_user_id, repeat_type, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute(array_merge($values, [$userId]));
            }
            remindersRespond(200, ['success' => true, 'message' => $existing ? 'Reminder updated' : 'Reminder added', 'badge' => remindersBadge($pdo, $userId, $isAdmin, $today)]);

        case 'delete':
            $existing = remindersFindVisible($pdo, $userId, $input['id'] ?? 0);
            if (!$existing) remindersRespond(404, ['success' => false, 'message' => 'This reminder no longer exists.']);
            if (!$isAdmin && (int)$existing['created_by'] !== $userId) {
                remindersRespond(403, ['success' => false, 'message' => 'Only the person who created this reminder or an admin can delete it.']);
            }
            $pdo->prepare('DELETE FROM reminders WHERE id = ?')->execute([(int)$existing['id']]);
            remindersRespond(200, ['success' => true, 'message' => 'Reminder deleted', 'badge' => remindersBadge($pdo, $userId, $isAdmin, $today)]);

        default:
            remindersRespond(400, ['success' => false, 'message' => 'Unknown action.']);
    }
} catch (Throwable $e) {
    error_log('Reminders request failed: ' . $e->getMessage());
    remindersRespond(500, ['success' => false, 'message' => 'Reminders could not be loaded. Please try again.']);
}
