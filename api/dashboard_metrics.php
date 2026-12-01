<?php
session_start();
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

function dashboardTableExists(PDO $db, string $table): bool
{
    $stmt = $db->prepare('
        SELECT COUNT(*)
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = ?
    ');
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

try {
    $db = Database::getInstance()->getConnection();
    $monthStart = new DateTimeImmutable('first day of this month 00:00:00');
    $nextMonth = $monthStart->modify('+1 month');

    $summaryQuery = $db->prepare("
        SELECT
            SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('pending', 'confirmed') THEN 1 ELSE 0 END) AS active_reservations,
            SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'pending' THEN 1 ELSE 0 END) AS pending_reservations,
            SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'completed'
                      AND reservation_date >= ? AND reservation_date < ? THEN 1 ELSE 0 END) AS completed_this_month
        FROM reservations
    ");
    $summaryQuery->execute([
        $monthStart->format('Y-m-d'), $nextMonth->format('Y-m-d'),
    ]);
    $counts = $summaryQuery->fetch(PDO::FETCH_ASSOC) ?: [];

    $inventoryQuery = $db->query("
        SELECT COUNT(*) AS total_items,
               COALESCE(SUM(CASE
                   WHEN quantity IS NOT NULL AND minimum_stock IS NOT NULL AND quantity <= minimum_stock
                   THEN 1 ELSE 0
               END), 0) AS low_stock_items
        FROM inventory_items
    ");
    $inventoryCounts = $inventoryQuery->fetch(PDO::FETCH_ASSOC) ?: [];

    $pendingApprovalCount = 0;
    foreach (['change_approval_requests', 'reservation_change_requests', 'schedule_change_requests'] as $table) {
        if (dashboardTableExists($db, $table)) {
            $stmt = $db->query("SELECT COUNT(*) FROM `{$table}` WHERE status = 'pending'");
            $pendingApprovalCount += (int)$stmt->fetchColumn();
        }
    }

    $chapelQuery = $db->query("
        SELECT c.id, c.name,
               s.id AS schedule_id, s.date AS schedule_date, s.time_in, s.scheduled_end,
               s.is_extended, s.status AS schedule_status,
               r.reservation_date, r.family_name, r.deceased_name,
               s.client_name,
               DATE_ADD(
                   COALESCE(DATE(s.time_in), s.date, r.reservation_date),
                   INTERVAL (GREATEST(COALESCE(NULLIF(dr.chapel_days, 0), NULLIF(dr.room_days, 0), 1), 1) - 1) DAY
               ) AS planned_end_date
        FROM chapels c
        LEFT JOIN schedules s ON s.id = (
            SELECT s2.id
            FROM schedules s2
            LEFT JOIN reservations r2 ON r2.id = s2.reservation_id
            WHERE s2.chapel_id = c.id
              AND s2.status IN ('pending', 'confirmed')
              AND COALESCE(s2.scheduled_end, DATE_ADD(s2.date, INTERVAL 1 DAY)) > NOW()
              AND (r2.status IS NULL OR LOWER(r2.status) NOT IN ('cancelled', 'completed'))
              AND (
                  (s2.time_in IS NOT NULL)
                  OR s2.date = CURDATE()
              )
            ORDER BY
                CASE WHEN s2.time_in IS NOT NULL THEN 0 ELSE 1 END,
                s2.date ASC, s2.id DESC
            LIMIT 1
        )
        LEFT JOIN reservations r ON r.id = s.reservation_id
        LEFT JOIN deceased_registry dr ON dr.id = (
            SELECT dr2.id
            FROM deceased_registry dr2
            WHERE dr2.reservation_id = r.id
            ORDER BY (dr2.chapel_id = c.id OR dr2.room_id = c.id) DESC, dr2.id DESC
            LIMIT 1
        )
        WHERE LOWER(c.room_status) = 'active' AND c.room_type = 'chapel'
        ORDER BY c.id ASC
    ");
    $chapelRows = $chapelQuery->fetchAll(PDO::FETCH_ASSOC);
    $today = new DateTimeImmutable('today');
    $chapels = [];
    foreach ($chapelRows as $chapelRow) {
        $isOccupied = !empty($chapelRow['schedule_id']) && !empty($chapelRow['time_in']);
        $isReservedToday = !empty($chapelRow['schedule_id']) && !$isOccupied;
        $status = $isOccupied ? (!empty($chapelRow['is_extended']) ? 'extended' : 'occupied') : ($isReservedToday ? 'reserved' : 'available');

        // Checkout is based on the schedule's end time (same as Scheduling). Older schedules without
        // one fall back to the registry's chapel days.
        $endDate = null;
        $endAt = null;
        $daysRemaining = null;
        if (!empty($chapelRow['scheduled_end'])) {
            $endAt = new DateTimeImmutable($chapelRow['scheduled_end']);
            // An end at exactly midnight closes the previous day (so it's that day's "last day").
            $endDate = $endAt->modify('-1 second')->setTime(0, 0);
            $daysRemaining = (int)$today->diff($endDate)->format('%r%a');
            // Past the end time = overdue, even when the end was earlier today.
            if ($endAt < new DateTimeImmutable('now')) $daysRemaining = min(-1, $daysRemaining);
        } elseif (!empty($chapelRow['planned_end_date'])) {
            $endDate = new DateTimeImmutable($chapelRow['planned_end_date']);
            $daysRemaining = (int)$today->diff($endDate)->format('%r%a');
        }

        $occupantName = trim((string)($chapelRow['deceased_name'] ?? ''));
        if ($occupantName === '') {
            $occupantName = trim((string)($chapelRow['family_name'] ?? ''));
        }
        if ($occupantName === '') {
            $occupantName = trim((string)($chapelRow['client_name'] ?? ''));
        }

        $stayLabel = 'No current stay';
        if ($isOccupied) {
            if (!empty($chapelRow['is_extended'])) {
                $stayLabel = 'Extended';
            } elseif ($daysRemaining === null) {
                $stayLabel = 'Stay duration not recorded';
            } elseif ($daysRemaining < 0) {
                $stayLabel = 'Stay ended';
            } elseif ($daysRemaining === 0) {
                $stayLabel = 'Last day today';
            } elseif ($daysRemaining === 1) {
                $stayLabel = '1 day left';
            } else {
                $stayLabel = $daysRemaining . ' days left';
            }
        } elseif ($isReservedToday) {
            $stayLabel = 'Scheduled today';
        }

        $chapels[] = [
            'id' => (int)$chapelRow['id'],
            'name' => (string)($chapelRow['name'] ?? 'Chapel'),
            'status' => $status,
            'occupantName' => $occupantName,
            'stayLabel' => $stayLabel,
            'daysRemaining' => $daysRemaining,
            'endDate' => $endDate ? $endDate->format('Y-m-d') : null,
            'endAt' => $endAt ? $endAt->format('Y-m-d H:i:s') : null,
        ];
    }

    echo json_encode([
        'success' => true,
        'updatedAt' => date(DATE_ATOM),
        'summary' => [
            'activeReservations' => (int)($counts['active_reservations'] ?? 0),
            'totalInventory' => (int)($inventoryCounts['total_items'] ?? 0),
            'lowStockCount' => (int)($inventoryCounts['low_stock_items'] ?? 0),
            'pendingCount' => (int)($counts['pending_reservations'] ?? 0),
            'pendingApprovalCount' => $pendingApprovalCount,
            'completedCount' => (int)($counts['completed_this_month'] ?? 0),
        ],
        'chapels' => $chapels,
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Dashboard metrics request failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to load dashboard data. Please refresh the page or try again shortly.',
    ]);
}
