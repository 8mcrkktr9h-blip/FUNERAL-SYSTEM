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

$db = Database::getInstance()->getConnection();
try {
    $airconTypeColumn = $db->query("SHOW COLUMNS FROM chapels LIKE 'aircon_type'")->fetch(PDO::FETCH_ASSOC);
    if (!$airconTypeColumn) {
        $db->exec("ALTER TABLE chapels ADD COLUMN aircon_type VARCHAR(20) NULL AFTER capacity");
    }
} catch (Throwable $e) {
    error_log('Room aircon field check failed: ' . $e->getMessage());
}

// ── Date range ─────────────────────────────────────────────────────────
$dateFrom = $_GET['date_from'] ?? date('Y-01-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');
$period   = $_GET['period'] ?? 'monthly';
$normalizeDate = static function ($value, string $fallback): string {
    if (!is_string($value)) return $fallback;
    $parsedDate = DateTime::createFromFormat('!Y-m-d', $value);
    return $parsedDate && $parsedDate->format('Y-m-d') === $value ? $value : $fallback;
};
$dateFrom = $normalizeDate($dateFrom, date('Y-01-01'));
$dateTo = $normalizeDate($dateTo, date('Y-m-d'));
if (!is_string($period)) $period = 'monthly';
if (!in_array($period, ['weekly', 'monthly', 'yearly'], true)) $period = 'monthly';
if ($dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}
$report = $_GET['report'] ?? 'service-demand';
if (!is_string($report) || !in_array($report, ['all', 'service-demand', 'reservations', 'inventory', 'billing'], true)) {
    $report = 'service-demand';
}

$bucketExpression = [
    'weekly' => "DATE_FORMAT(DATE_SUB(%s, INTERVAL WEEKDAY(%s) DAY), '%%Y-%%m-%%d')",
    'monthly' => "DATE_FORMAT(%s, '%%Y-%%m')",
    'yearly' => "DATE_FORMAT(%s, '%%Y')",
][$period];
$reservationBucketExpression = sprintf($bucketExpression, 'reservation_date', 'reservation_date');
$supplyBucketExpression = sprintf($bucketExpression, 'il.created_at', 'il.created_at');

$rangeBuckets = [];
$bucketCursor = new DateTimeImmutable($dateFrom);
$bucketEnd = new DateTimeImmutable($dateTo);
if ($period === 'weekly') {
    $bucketCursor = $bucketCursor->modify('monday this week');
} elseif ($period === 'monthly') {
    $bucketCursor = $bucketCursor->modify('first day of this month');
} else {
    $bucketCursor = $bucketCursor->setDate((int)$bucketCursor->format('Y'), 1, 1);
}
while ($bucketCursor <= $bucketEnd) {
    if ($period === 'weekly') {
        $bucketKey = $bucketCursor->format('Y-m-d');
        $bucketLabel = $bucketCursor->format('M j') . ' - ' . $bucketCursor->modify('+6 days')->format('M j, Y');
        $bucketCursor = $bucketCursor->modify('+1 week');
    } elseif ($period === 'monthly') {
        $bucketKey = $bucketCursor->format('Y-m');
        $bucketLabel = $bucketCursor->format('M Y');
        $bucketCursor = $bucketCursor->modify('first day of next month');
    } else {
        $bucketKey = $bucketCursor->format('Y');
        $bucketLabel = $bucketKey;
        $bucketCursor = $bucketCursor->modify('+1 year');
    }
    $rangeBuckets[$bucketKey] = $bucketLabel;
}

// ── Defaults ────────────────────────────────────────────────────────────
$totalReservations = $completionRate = $totalSchedules = 0;
$totalStaff        = $totalItems = 0;
$lowStockCount     = $outOfStockCount = $totalCategories = $totalUnits = 0;
$statusCounts      = ['pending'=>0,'confirmed'=>0,'completed'=>0,'cancelled'=>0];
$monthlyRes = [];
$categoryDemand = [
    'caskets' => [],
    'rooms' => [],
    'packages' => [],
];
$categoryBreakdown = $lowStockItems = $recentlyRestocked = [];
$inventoryTypeBreakdown = [];
$staffByRole       = $resByStaff = [];
$ivReservationRecords = 0;
$ivUsageLogEntries = 0;
$supplyConsumedRange = 0;
$supplyTopConsumed = [];
$equipmentMovementTop = [];
$supplyUsageTrend = [];
$mostConsumedSupplyName = '—';
$mostConsumedSupplyUnits = 0;

try {

// ══════════════════════════════════════════════════════════════════════
// RESERVATION STATS  (table: reservations, services, staff)
// ══════════════════════════════════════════════════════════════════════

// Only reservations with a deceased registry record count (deleting the record removes it from reports).
$hasRegistrySql = "EXISTS (SELECT 1 FROM deceased_registry dr_link WHERE dr_link.reservation_id = reservations.id)";

// Total in selected date range
$s = $db->prepare("SELECT COUNT(*) FROM reservations WHERE reservation_date BETWEEN ? AND ? AND {$hasRegistrySql}");
$s->execute([$dateFrom, $dateTo]);
$totalReservations = (int)$s->fetchColumn();
$ivReservationRecords = $totalReservations;

// Status breakdown in the selected date range.
$s = $db->prepare("
    SELECT status, COUNT(*) AS cnt
    FROM reservations
    WHERE reservation_date BETWEEN ? AND ? AND {$hasRegistrySql}
    GROUP BY status
");
$s->execute([$dateFrom, $dateTo]);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
    if (array_key_exists($r['status'], $statusCounts))
        $statusCounts[$r['status']] = (int)$r['cnt'];
}

// Completion rate based on date range completed count
$s = $db->prepare("SELECT COUNT(*) FROM reservations WHERE reservation_date BETWEEN ? AND ? AND status = 'completed' AND {$hasRegistrySql}");
$s->execute([$dateFrom, $dateTo]);
$rangeCompleted = (int)$s->fetchColumn();
$completionRate = $totalReservations > 0
    ? round(($rangeCompleted / $totalReservations) * 100, 2) : 0;

// Reservation volume by selected period, limited to the selected date range.
$s = $db->prepare("
    SELECT {$reservationBucketExpression} AS bucket, COUNT(*) AS cnt
    FROM reservations
    WHERE reservation_date BETWEEN ? AND ? AND {$hasRegistrySql}
    GROUP BY bucket ORDER BY bucket ASC
");
$s->execute([$dateFrom, $dateTo]);
$rawM = [];
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $rawM[$r['bucket']] = (int)$r['cnt'];
foreach ($rangeBuckets as $bucket => $label) {
    $monthlyRes[] = ['label' => $label, 'count' => $rawM[$bucket] ?? 0];
}
$topReservationPeriodIndex = null;
$peakReservationCount = 0;
foreach ($monthlyRes as $index => $entry) {
    if ($entry['count'] > $peakReservationCount) {
        $peakReservationCount = (int)$entry['count'];
        $topReservationPeriodIndex = $index;
    }
}

// Service demand is grouped by the selected weekly, monthly, or yearly period.
// Every registry record counts, walk-ins (Chapel Only, no reservation) included: its service date is the
// reservation date, else the wake start, else when it was registered.
$serviceDateSql = "COALESCE(r.reservation_date, DATE(dr.wake_start), DATE(dr.created_at))";
$categoryDemandBucketExpression = sprintf($bucketExpression, $serviceDateSql, $serviceDateSql);
$casketCounts = [
    'Metal' => [],
    'Wood - Basic' => [],
    'Wood - Premium' => [],
];
$s = $db->prepare("
    SELECT dr.casket_type, {$categoryDemandBucketExpression} AS bucket, COUNT(DISTINCT dr.id) AS item_count
    FROM deceased_registry dr
    LEFT JOIN reservations r ON r.id = dr.reservation_id
    WHERE {$serviceDateSql} BETWEEN ? AND ?
      AND LOWER(COALESCE(r.status, '')) <> 'cancelled'
    GROUP BY dr.casket_type, bucket
");
$s->execute([$dateFrom, $dateTo]);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $rawType = trim((string)($row['casket_type'] ?? ''));
    if (preg_match('/\b(metal|metallic|steel|silver)\b/i', $rawType)) {
        $category = 'Metal';
    } elseif (preg_match('/\bwood(?:en)?\b/i', $rawType) && stripos($rawType, 'premium') !== false) {
        $category = 'Wood - Premium';
    } elseif (preg_match('/\bwood(?:en)?\b/i', $rawType)) {
        $category = 'Wood - Basic';
    } else {
        continue;
    }
    if ($row['bucket'] !== null) {
        $casketCounts[$category][$row['bucket']] =
            ($casketCounts[$category][$row['bucket']] ?? 0) + (int)$row['item_count'];
    }
}
foreach ($casketCounts as $name => $countsByBucket) {
    $categoryDemand['caskets'][] = [
        'name' => $name,
        'data' => array_map(static fn($bucket) => $countsByBucket[$bucket] ?? 0, array_keys($rangeBuckets)),
    ];
}
$casketTotals = [];
foreach ($categoryDemand['caskets'] as $item) {
    $casketTotals[$item['name']] = array_sum($item['data']);
}
$topCasketName = 'No recorded casket use';
$topCasketCount = 0;
if ($casketTotals && max($casketTotals) > 0) {
    arsort($casketTotals);
    $topCasketName = (string)array_key_first($casketTotals);
    $topCasketCount = (int)reset($casketTotals);
}
$categoryDemand['labels'] = array_values($rangeBuckets);

$roomProfileCounts = [];
$roomPerformance = [];
$s = $db->prepare("
    SELECT c.id, c.name, c.capacity, c.aircon_type, c.features,
           {$categoryDemandBucketExpression} AS bucket,
           COUNT(DISTINCT dr.id) AS item_count
    FROM chapels c
    LEFT JOIN (deceased_registry dr LEFT JOIN reservations r ON r.id = dr.reservation_id)
        ON c.id = COALESCE(NULLIF(dr.room_id, 0), dr.chapel_id)
       AND {$serviceDateSql} BETWEEN ? AND ?
       AND LOWER(COALESCE(r.status, '')) <> 'cancelled'
    GROUP BY c.id, c.name, c.capacity, c.aircon_type, c.features, bucket
");
$s->execute([$dateFrom, $dateTo]);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $capacity = (int)($row['capacity'] ?? 0);
    if ($capacity > 0 && $capacity <= 30) {
        $sizeLabel = 'Small (1-30 guests)';
    } elseif ($capacity <= 60 && $capacity > 0) {
        $sizeLabel = 'Medium (31-60 guests)';
    } elseif ($capacity > 60) {
        $sizeLabel = 'Large (61+ guests)';
    } else {
        $sizeLabel = 'Capacity not set';
    }
    $airconLabel = in_array($row['aircon_type'] ?? '', ['Aircon', 'Non-Aircon'], true)
        ? $row['aircon_type']
        : 'Aircon type not set';
    $profileName = $sizeLabel . ' · ' . $airconLabel;
    $roomId = (int)$row['id'];
    $count = (int)$row['item_count'];
    $roomProfileCounts[$profileName] = $roomProfileCounts[$profileName] ?? [];
    if ($row['bucket'] !== null) {
        $roomProfileCounts[$profileName][$row['bucket']] =
            ($roomProfileCounts[$profileName][$row['bucket']] ?? 0) + $count;
    }

    if (!isset($roomPerformance[$roomId])) {
        $amenities = preg_split('/[,;|\r\n]+/', (string)($row['features'] ?? '')) ?: [];
        $amenities = array_values(array_unique(array_filter(array_map(
            static function ($amenity) { return trim($amenity); },
            $amenities
        ), static function ($amenity) { return $amenity !== ''; })));
        $roomPerformance[$roomId] = [
            'name' => (string)$row['name'],
            'capacity' => $capacity,
            'size' => $sizeLabel,
            'aircon' => $airconLabel,
            'amenities' => $amenities,
            'count' => 0,
        ];
    }
    $roomPerformance[$roomId]['count'] += $count;
}
foreach ($roomProfileCounts as $name => $countsByBucket) {
    $categoryDemand['rooms'][] = [
        'name' => $name,
        'data' => array_map(static fn($bucket) => $countsByBucket[$bucket] ?? 0, array_keys($rangeBuckets)),
    ];
}
$roomProfileTotals = [];
foreach ($categoryDemand['rooms'] as $item) {
    $roomProfileTotals[$item['name']] = array_sum($item['data']);
}
$topRoomProfile = 'No room profile availments';
$topRoomProfileCount = 0;
if ($roomProfileTotals && max($roomProfileTotals) > 0) {
    arsort($roomProfileTotals);
    $topRoomProfile = (string)array_key_first($roomProfileTotals);
    $topRoomProfileCount = (int)reset($roomProfileTotals);
}
usort($roomPerformance, static function ($a, $b) {
    return $b['count'] <=> $a['count'] ?: strcasecmp($a['name'], $b['name']);
});


$s = $db->prepare("
    SELECT sp.name, {$categoryDemandBucketExpression} AS bucket,
           COUNT(DISTINCT dr.id) AS item_count
    FROM service_packages sp
    LEFT JOIN (deceased_registry dr LEFT JOIN reservations r ON r.id = dr.reservation_id)
        ON dr.service_package_id = sp.id
       AND {$serviceDateSql} BETWEEN ? AND ?
       AND LOWER(COALESCE(r.status, '')) <> 'cancelled'
    GROUP BY sp.id, sp.name, bucket
    ORDER BY sp.name, bucket
");
$s->execute([$dateFrom, $dateTo]);
$packageCounts = [];
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $packageCounts[$row['name']][$row['bucket']] = (int)$row['item_count'];
}
foreach ($packageCounts as $name => $countsByBucket) {
    $categoryDemand['packages'][] = [
        'name' => $name,
        'data' => array_map(static fn($bucket) => $countsByBucket[$bucket] ?? 0, array_keys($rangeBuckets)),
    ];
}

// Reservations per staff in range (created_by → staff.full_name)
$s = $db->prepare("
    SELECT COALESCE(st.full_name,'Unknown') AS staff_name, st.role, COUNT(r.id) AS cnt
    FROM reservations r
    JOIN staff st ON st.id = r.created_by
    WHERE r.reservation_date BETWEEN ? AND ?
      AND EXISTS (SELECT 1 FROM deceased_registry dr_link WHERE dr_link.reservation_id = r.id)
    GROUP BY r.created_by, st.full_name, st.role
    ORDER BY cnt DESC LIMIT 5
");
$s->execute([$dateFrom, $dateTo]);
$resByStaff = $s->fetchAll(PDO::FETCH_ASSOC);

// Schedules count in range (schedules.date column)
$s = $db->prepare("SELECT COUNT(*) FROM schedules WHERE date BETWEEN ? AND ?");
$s->execute([$dateFrom, $dateTo]);
$totalSchedules = (int)$s->fetchColumn();

// ══════════════════════════════════════════════════════════════════════
// INVENTORY STATS  (table: inventory_items)
// Columns: id, item_name, category, quantity, minimum_stock,
//          last_restocked, supplier   — NO unit_price column
// ══════════════════════════════════════════════════════════════════════

$s = $db->query("
    SELECT
        COUNT(*)                                                    AS total,
        COUNT(DISTINCT CASE WHEN category IS NOT NULL AND category != '' THEN category END) AS categories,
        SUM(COALESCE(quantity, 0))                                  AS total_units,
        SUM(CASE WHEN COALESCE(quantity, 0) = 0             THEN 1 ELSE 0 END)  AS out_of_stock,
        SUM(CASE WHEN COALESCE(quantity, 0) > 0
                  AND COALESCE(quantity, 0) <= COALESCE(minimum_stock, 0) THEN 1 ELSE 0 END) AS low_stock
    FROM inventory_items
");
$inv             = $s->fetch(PDO::FETCH_ASSOC);
$totalItems      = (int)($inv['total'] ?? 0);
$totalCategories = (int)($inv['categories'] ?? 0);
$totalUnits      = (int)($inv['total_units'] ?? 0);
$outOfStockCount = (int)($inv['out_of_stock'] ?? 0);
$lowStockCount   = (int)($inv['low_stock'] ?? 0);

// Category breakdown
$s = $db->query("
    SELECT category,
           COUNT(*)      AS item_count,
           SUM(COALESCE(quantity, 0)) AS total_qty,
           SUM(CASE WHEN COALESCE(quantity, 0) > 0 
                    AND COALESCE(quantity, 0) <= COALESCE(minimum_stock, 0) THEN 1 ELSE 0 END) AS low_cnt
    FROM inventory_items
    WHERE category IS NOT NULL AND category != ''
    GROUP BY category 
    ORDER BY item_count DESC
");
$categoryBreakdown = $s->fetchAll(PDO::FETCH_ASSOC);

$s = $db->query("
    SELECT item_type, COUNT(*) AS item_count, SUM(COALESCE(quantity, 0)) AS total_qty
    FROM inventory_items
    GROUP BY item_type
");
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $type = (string)($row['item_type'] ?? '');
    $inventoryTypeBreakdown[$type] = [
        'item_count' => (int)$row['item_count'],
        'total_qty' => (int)$row['total_qty'],
    ];
}

// Low / out of stock — quantity <= minimum_stock
$s = $db->query("
    SELECT item_name, category, quantity, minimum_stock, supplier
    FROM inventory_items
    WHERE COALESCE(quantity, 0) <= COALESCE(minimum_stock, 0)
    ORDER BY quantity ASC, item_name ASC
    LIMIT 15
");
$lowStockItems = $s->fetchAll(PDO::FETCH_ASSOC);

// Recently restocked — last_restocked DESC
$s = $db->query("
    SELECT item_name, category, quantity, minimum_stock, last_restocked, supplier
    FROM inventory_items
    WHERE last_restocked IS NOT NULL
    ORDER BY last_restocked DESC
    LIMIT 10
");
$recentlyRestocked = $s->fetchAll(PDO::FETCH_ASSOC);

// ══════════════════════════════════════════════════════════════════════
// MEMORIAL SUPPLY USAGE LOGS  (table: inventory_log + inventory_items)
// IV source: documented supply usage logs
// ══════════════════════════════════════════════════════════════════════
// Supply usage counts only stock issued for a case whose deceased registry record still exists
// (stock adjustments and usage of deleted records are left out).
require_once __DIR__ . '/../classes/Billing.php';
$usageLinkedSql = "(
    (il.reference_type = 'deceased_service' AND EXISTS (SELECT 1 FROM deceased_registry dr_u WHERE dr_u.id = il.reference_id))
    OR (il.reference_type = 'reservation' AND EXISTS (SELECT 1 FROM deceased_registry dr_u WHERE dr_u.reservation_id = il.reference_id))
    OR (il.reference_type = 'billing_transaction' AND EXISTS (SELECT 1 FROM billing_transactions bt
        WHERE bt.id = il.reference_id AND " . Billing::LINKED_TO_REGISTRY . ")))";
try {
    $s = $db->prepare("\n        SELECT COUNT(*)\n        FROM inventory_log\n        WHERE DATE(created_at) BETWEEN ? AND ?\n    ");
    $s->execute([$dateFrom, $dateTo]);
    $ivUsageLogEntries = (int)$s->fetchColumn();

    $s = $db->prepare("\n        SELECT COALESCE(SUM(CASE WHEN il.quantity_change < 0 THEN ABS(il.quantity_change) ELSE 0 END), 0)\n        FROM inventory_log il\n        JOIN inventory_items ii ON ii.id = il.inventory_id AND ii.item_type = 'consumable'\n        WHERE DATE(il.created_at) BETWEEN ? AND ? AND {$usageLinkedSql}\n    ");
    $s->execute([$dateFrom, $dateTo]);
    $supplyConsumedRange = (int)$s->fetchColumn();

    $s = $db->prepare("\n        SELECT ii.item_name, COALESCE(ii.category, 'Uncategorized') AS category, SUM(ABS(il.quantity_change)) AS used_units\n        FROM inventory_log il\n            JOIN inventory_items ii ON ii.id = il.inventory_id AND ii.item_type = 'consumable'\n        WHERE il.quantity_change < 0\n          AND DATE(il.created_at) BETWEEN ? AND ? AND {$usageLinkedSql}\n        GROUP BY il.inventory_id, ii.item_name, ii.category\n        ORDER BY used_units DESC\n        LIMIT 10\n    ");
    $s->execute([$dateFrom, $dateTo]);
    $supplyTopConsumed = $s->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($supplyTopConsumed)) {
        $mostConsumedSupplyName = $supplyTopConsumed[0]['item_name'];
        $mostConsumedSupplyUnits = (int)$supplyTopConsumed[0]['used_units'];
    }

    $s = $db->prepare("\n        SELECT {$supplyBucketExpression} AS bucket,\n               COALESCE(SUM(CASE WHEN il.quantity_change < 0 THEN ABS(il.quantity_change) ELSE 0 END), 0) AS used_units\n        FROM inventory_log il\n        JOIN inventory_items ii ON ii.id = il.inventory_id AND ii.item_type = 'consumable'\n        WHERE il.created_at >= ? AND il.created_at < DATE_ADD(?, INTERVAL 1 DAY) AND {$usageLinkedSql}\n        GROUP BY bucket\n        ORDER BY bucket ASC\n    ");
    $s->execute([$dateFrom, $dateTo]);
    $rawUsage = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rawUsage[$r['bucket']] = (int)$r['used_units'];
    }
    foreach ($rangeBuckets as $bucket => $label) {
        $supplyUsageTrend[] = ['label' => $label, 'used_units' => $rawUsage[$bucket] ?? 0];
    }
} catch (Throwable $e) {
    error_log('Reports supply usage log error: ' . $e->getMessage());
    foreach ($rangeBuckets as $label) {
        $supplyUsageTrend[] = ['label' => $label, 'used_units' => 0];
    }
}
$peakSupplyPeriod = null;
$peakSupplyUnits = 0;
foreach ($supplyUsageTrend as $entry) {
    if ((int)$entry['used_units'] > $peakSupplyUnits) {
        $peakSupplyUnits = (int)$entry['used_units'];
        $peakSupplyPeriod = $entry['label'];
    }
}

// ══════════════════════════════════════════════════════════════════════
// DESCRIPTIVE SERVICE DEMAND ANALYSIS
// Frequency counts and monthly summaries of recorded services only —
// no forecasting, no recommended quantities.
// ══════════════════════════════════════════════════════════════════════
$demandMonthly = [];     // one row per calendar month in the selected range
$demandByMonthOfYear = []; // 1..12 → recorded services across all years on file
$demandYearsOnFile = 0;
try {
    $monthKeys = [];
    $cursor = (new DateTimeImmutable($dateFrom))->modify('first day of this month');
    while ($cursor <= $bucketEnd) {
        $monthKeys[$cursor->format('Y-m')] = $cursor->format('M Y');
        $cursor = $cursor->modify('first day of next month');
    }
    foreach ($monthKeys as $key => $label) {
        $demandMonthly[$key] = ['label' => $label, 'services' => 0, 'completed' => 0, 'cancelled' => 0, 'supplies' => 0, 'top_package' => '—'];
    }

    // One service = one deceased registry record (walk-ins included); status comes from its reservation.
    $s = $db->prepare("
        SELECT DATE_FORMAT({$serviceDateSql}, '%Y-%m') AS ym,
               SUM(LOWER(COALESCE(r.status, '')) <> 'cancelled') AS services,
               SUM(r.status = 'completed') AS completed,
               SUM(r.status = 'cancelled') AS cancelled
        FROM deceased_registry dr
        LEFT JOIN reservations r ON r.id = dr.reservation_id
        WHERE {$serviceDateSql} BETWEEN ? AND ?
        GROUP BY ym
    ");
    $s->execute([$dateFrom, $dateTo]);
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (!isset($demandMonthly[$r['ym']])) continue;
        $demandMonthly[$r['ym']]['services'] = (int)$r['services'];
        $demandMonthly[$r['ym']]['completed'] = (int)$r['completed'];
        $demandMonthly[$r['ym']]['cancelled'] = (int)$r['cancelled'];
    }

    $s = $db->prepare("
        SELECT DATE_FORMAT(il.created_at, '%Y-%m') AS ym, SUM(ABS(il.quantity_change)) AS used_units
        FROM inventory_log il
        JOIN inventory_items ii ON ii.id = il.inventory_id AND ii.item_type = 'consumable'
        WHERE il.quantity_change < 0
          AND il.created_at >= ? AND il.created_at < DATE_ADD(?, INTERVAL 1 DAY)
          AND {$usageLinkedSql}
        GROUP BY ym
    ");
    $s->execute([$dateFrom, $dateTo]);
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (isset($demandMonthly[$r['ym']])) $demandMonthly[$r['ym']]['supplies'] = (int)$r['used_units'];
    }

    // Most availed package per month (ties resolved alphabetically).
    $s = $db->prepare("
        SELECT DATE_FORMAT({$serviceDateSql}, '%Y-%m') AS ym, sp.name, COUNT(DISTINCT dr.id) AS cnt
        FROM deceased_registry dr
        LEFT JOIN reservations r ON r.id = dr.reservation_id
        JOIN service_packages sp ON sp.id = dr.service_package_id
        WHERE {$serviceDateSql} BETWEEN ? AND ?
          AND LOWER(COALESCE(r.status, '')) <> 'cancelled'
        GROUP BY ym, sp.id, sp.name
        ORDER BY ym, cnt DESC, sp.name
    ");
    $s->execute([$dateFrom, $dateTo]);
    $seenMonth = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (isset($seenMonth[$r['ym']]) || !isset($demandMonthly[$r['ym']])) continue;
        $seenMonth[$r['ym']] = true;
        $demandMonthly[$r['ym']]['top_package'] = $r['name'] . ' (' . (int)$r['cnt'] . ')';
    }

    // Recurring pattern: every non-cancelled registry record on file, grouped by calendar month.
    $registryServicesSql = "
        FROM deceased_registry dr
        LEFT JOIN reservations r ON r.id = dr.reservation_id
        WHERE LOWER(COALESCE(r.status, '')) <> 'cancelled' AND {$serviceDateSql} IS NOT NULL";
    $s = $db->query("
        SELECT MONTH({$serviceDateSql}) AS m, COUNT(*) AS cnt, COUNT(DISTINCT YEAR({$serviceDateSql})) AS years
        {$registryServicesSql}
        GROUP BY m
    ");
    for ($m = 1; $m <= 12; $m++) {
        $demandByMonthOfYear[$m] = ['label' => date('F', mktime(0, 0, 0, $m, 1)), 'count' => 0, 'years' => 0];
    }
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $demandByMonthOfYear[(int)$r['m']]['count'] = (int)$r['cnt'];
        $demandByMonthOfYear[(int)$r['m']]['years'] = (int)$r['years'];
    }
    $demandYearsOnFile = (int)$db->query("SELECT COUNT(DISTINCT YEAR({$serviceDateSql})) {$registryServicesSql}")->fetchColumn();
} catch (Throwable $e) {
    error_log('Reports descriptive demand error: ' . $e->getMessage());
}
$demandMonthly = array_values($demandMonthly);
$demandTotalServices = array_sum(array_column($demandMonthly, 'services'));
$demandBusiestMonth = null;
$demandQuietestMonth = null;
foreach ($demandMonthly as $row) {
    if ($demandBusiestMonth === null || $row['services'] > $demandBusiestMonth['services']) $demandBusiestMonth = $row;
    if ($demandQuietestMonth === null || $row['services'] < $demandQuietestMonth['services']) $demandQuietestMonth = $row;
}
$demandMonthlyAverage = $demandMonthly ? round($demandTotalServices / count($demandMonthly), 1) : 0;
$demandOfYearMax = max(1, max(array_column($demandByMonthOfYear, 'count') ?: [0]));
$demandCsvRows = [['Monthly Service Summary', 'Month', 'Services', 'Completed', 'Cancelled', 'Supplies Used', 'Most Availed Package']];
foreach ($demandMonthly as $row) {
    $demandCsvRows[] = ['Monthly Service Summary', $row['label'], (string)$row['services'], (string)$row['completed'], (string)$row['cancelled'], (string)$row['supplies'], $row['top_package']];
}
$demandCsvRows[] = ['Recurring Pattern by Calendar Month (All Records)', 'Month', 'Services', 'Years on File'];
foreach ($demandByMonthOfYear as $entry) {
    $demandCsvRows[] = ['Recurring Pattern by Calendar Month (All Records)', $entry['label'], (string)$entry['count'], (string)$entry['years']];
}

try {
    $s = $db->prepare("
        SELECT ii.item_name, COALESCE(ii.category, 'Uncategorized') AS category,
               COUNT(DISTINCT em.deceased_registry_id) AS service_count,
               SUM(em.quantity) AS moved_units
        FROM equipment_movements em
        JOIN inventory_items ii ON ii.id = em.inventory_id AND ii.item_type = 'equipment'
        WHERE em.created_at >= ? AND em.created_at < DATE_ADD(?, INTERVAL 1 DAY)
          AND em.service_scope IN ('chapel', 'home')
        GROUP BY ii.id, ii.item_name, ii.category
        ORDER BY service_count DESC, moved_units DESC, ii.item_name ASC
        LIMIT 10
    ");
    $s->execute([$dateFrom, $dateTo]);
    $equipmentMovementTop = $s->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Reports equipment frequency error: ' . $e->getMessage());
}

// ══════════════════════════════════════════════════════════════════════
// STAFF  (table: staff, columns: role, status)
// ══════════════════════════════════════════════════════════════════════
$s = $db->query("
    SELECT role, COUNT(*) AS cnt 
    FROM staff 
    WHERE status = 'active'
    GROUP BY role 
    ORDER BY cnt DESC
");
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $staffByRole[$r['role']] = (int)$r['cnt'];
    $totalStaff += (int)$r['cnt'];
}

} catch (Throwable $e) {
    error_log('Reports DB error: ' . $e->getMessage());
}

if (isset($_GET['export']) && in_array($_GET['export'], ['csv', 'print'], true)) {
    requirePermission('reports', 'print');
    $exportMode = $_GET['export'];
    $rangeText = date('M j, Y', strtotime($dateFrom)) . ' — ' . date('M j, Y', strtotime($dateTo));

    if ($exportMode === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="reports-' . $report . '-' . $dateFrom . '-to-' . $dateTo . '.csv"');
        $out = fopen('php://output', 'w');
        if ($report !== 'all') {
            $rows = [
                ['Report Type', ucfirst(str_replace('-', ' ', $report))],
                ['Date Range', $rangeText],
                ['Grouping', ucfirst($period)],
                [],
            ];

            if ($report === 'service-demand') {
                array_push($rows, ...$demandCsvRows);
                $rows[] = ['Service Demand by Category', 'Category', 'Selection', 'Period', 'Availed'];
                foreach (['caskets' => 'Casket', 'rooms' => 'Room', 'packages' => 'Package'] as $key => $sectionName) {
                    foreach ($categoryDemand[$key] as $item) {
                        foreach ($rangeBuckets as $index => $bucketLabel) {
                            $rows[] = [$sectionName, $item['name'], $bucketLabel, (string)($item['data'][$index] ?? 0)];
                        }
                    }
                }
            } elseif ($report === 'reservations') {
                $rows[] = ['Reservation Report', 'Metric', 'Value'];
                $rows[] = ['Reservation Report', 'Total Reservations', (string)$totalReservations];
                foreach ($statusCounts as $status => $count) {
                    $rows[] = ['Reservation Report', ucfirst($status), (string)$count];
                }
                $rows[] = ['Reservation Report', 'Completion Rate', (string)$completionRate . '%'];
                $rows[] = ['Reservation Volume', 'Period', 'Reservations'];
                foreach ($monthlyRes as $entry) {
                    $rows[] = ['Reservation Volume', $entry['label'], (string)$entry['count']];
                }
            } elseif ($report === 'inventory') {
                $rows[] = ['Inventory Snapshot', 'Metric', 'Value'];
                $rows[] = ['Inventory Snapshot', 'Total Items', (string)$totalItems];
                $rows[] = ['Inventory Snapshot', 'Low Stock', (string)$lowStockCount];
                $rows[] = ['Inventory Snapshot', 'Out of Stock', (string)$outOfStockCount];
                $rows[] = ['Consumables', 'Item', 'Category', 'Consumed Units'];
                foreach ($supplyTopConsumed as $supply) {
                    $rows[] = ['Consumables', $supply['item_name'], $supply['category'], (string)$supply['used_units']];
                }
                $rows[] = ['Non-consumable Equipment', 'Item', 'Category', 'Services Used', 'Units Moved'];
                foreach ($equipmentMovementTop as $movement) {
                    $rows[] = ['Non-consumable Equipment', $movement['item_name'], $movement['category'], (string)$movement['service_count'], (string)$movement['moved_units']];
                }
                $rows[] = ['Inventory by Item Type', 'Type', 'Item Count', 'Total Units'];
                foreach (['consumable' => 'Consumables', 'equipment' => 'Non-consumables', 'casket' => 'Caskets', 'other' => 'Other inventory'] as $type => $label) {
                    $typeCounts = $inventoryTypeBreakdown[$type] ?? ['item_count' => 0, 'total_qty' => 0];
                    $rows[] = ['Inventory by Item Type', $label, (string)$typeCounts['item_count'], (string)$typeCounts['total_qty']];
                }
                $rows[] = ['Inventory Categories', 'Category', 'Item Count', 'Total Units', 'Low Stock'];
                foreach ($categoryBreakdown as $category) {
                    $rows[] = ['Inventory Categories', $category['category'], (string)$category['item_count'], (string)$category['total_qty'], (string)$category['low_cnt']];
                }
            } elseif ($report === 'billing') {
                require_once __DIR__ . '/../classes/Billing.php';
                $billingGroupBy = $period === 'weekly' ? 'week' : ($period === 'yearly' ? 'year' : 'month');
                $billingReport = (new Billing())->getCollectionsReport($dateFrom, $dateTo, $billingGroupBy);
                $rows[] = ['Billing Summary', 'Total Billed', (string)$billingReport['totals']['total_billed']];
                $rows[] = ['Billing Summary', 'Total Collected', (string)$billingReport['totals']['total_collected']];
                $rows[] = ['Billing Summary', 'Total Unpaid', (string)$billingReport['totals']['total_unpaid']];
                $rows[] = ['Billing by Period', 'Period', 'Billed', 'Collected'];
                $billedByPeriod = [];
                foreach ($billingReport['billed_by_period'] as $entry) {
                    $billedByPeriod[$entry['period']] = (float)$entry['billed'];
                }
                $collectedByPeriod = [];
                foreach ($billingReport['collected_by_period'] as $entry) {
                    $collectedByPeriod[$entry['period']] = (float)$entry['collected'];
                }
                foreach (array_unique(array_merge(array_keys($billedByPeriod), array_keys($collectedByPeriod))) as $bucket) {
                    $rows[] = ['Billing by Period', $bucket, (string)($billedByPeriod[$bucket] ?? 0), (string)($collectedByPeriod[$bucket] ?? 0)];
                }
            }

            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
            exit;
        }
        $rows = [
            ['Report Type', 'Reports & Analytics'],
            ['Date Range', $rangeText],
            ['Chart Grouping', ucfirst($period)],
            [],
            ['Section', 'Metric', 'Value'],
            ['Reservation Report', 'Total Reservations', (string)$totalReservations],
            ['Reservation Report', 'Completed', (string)$statusCounts['completed']],
            ['Reservation Report', 'Confirmed', (string)$statusCounts['confirmed']],
            ['Reservation Report', 'Pending', (string)$statusCounts['pending']],
            ['Reservation Report', 'Cancelled', (string)$statusCounts['cancelled']],
            ['Reservation Report', 'Completion Rate', (string)$completionRate . '%'],
            ['Reservation Report', 'Total Schedules', (string)$totalSchedules],
            ['Current Inventory Snapshot', 'Total Items', (string)$totalItems],
            ['Current Inventory Snapshot', 'Low Stock', (string)$lowStockCount],
            ['Current Inventory Snapshot', 'Out of Stock', (string)$outOfStockCount],
            ['Inventory Report', 'Consumed Units (Logs)', (string)$supplyConsumedRange],
            ['Inventory Report', 'Most Consumed Supply', $mostConsumedSupplyName . ' (' . (string)$mostConsumedSupplyUnits . ' units)'],
        ];
        array_push($rows, ...$demandCsvRows);
        $rows[] = ['Service Demand by Category', 'Category', 'Selection', 'Period', 'Availed'];
        foreach (['caskets' => 'Casket', 'rooms' => 'Room', 'packages' => 'Package'] as $key => $sectionName) {
            foreach ($categoryDemand[$key] as $item) {
                foreach ($rangeBuckets as $index => $bucketLabel) {
                    $rows[] = ['Service Demand by Category', $sectionName, $item['name'], $bucketLabel, (string)($item['data'][$index] ?? 0)];
                }
            }
        }
        $rows[] = [];
        $rows[] = ['Top Consumed Supplies', 'Item Name', 'Category', 'Consumed Units'];
        foreach ($supplyTopConsumed as $supply) {
            $rows[] = ['Top Consumed Supplies', $supply['item_name'], $supply['category'], (string)$supply['used_units']];
        }
        $rows[] = [];
        $rows[] = ['Non-consumable Equipment Use', 'Item Name', 'Category', 'Services Used', 'Units Moved'];
        foreach ($equipmentMovementTop as $movement) {
            $rows[] = ['Non-consumable Equipment Use', $movement['item_name'], $movement['category'], (string)$movement['service_count'], (string)$movement['moved_units']];
        }
        $rows[] = [];
        $rows[] = ['Inventory by Item Type', 'Type', 'Item Count', 'Total Units'];
        foreach (['consumable' => 'Consumables', 'equipment' => 'Non-consumables', 'casket' => 'Caskets', 'other' => 'Other inventory'] as $type => $label) {
            $typeCounts = $inventoryTypeBreakdown[$type] ?? ['item_count' => 0, 'total_qty' => 0];
            $rows[] = ['Inventory by Item Type', $label, (string)$typeCounts['item_count'], (string)$typeCounts['total_qty']];
        }
        $rows[] = [];
        $rows[] = ['Inventory Categories', 'Category', 'Item Count', 'Total Units', 'Low Stock'];
        foreach ($categoryBreakdown as $cat) {
            $rows[] = ['Inventory Categories', $cat['category'], (string)$cat['item_count'], (string)$cat['total_qty'], (string)$cat['low_cnt']];
        }
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    $printRows = [];
    $printRows[] = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Reports & Analytics</title>';
    $printRows[] = '<style>body{font-family:Arial,sans-serif;color:#1a2535;max-width:900px;margin:32px auto;padding:0 24px;}h1{font-size:28px;margin:0 0 8px;}h2{font-size:18px;margin:22px 0 10px;border-bottom:1px solid #e5e7eb;padding-bottom:6px;}table{width:100%;border-collapse:collapse;font-size:13px;margin-top:8px;}th,td{padding:8px 10px;border-bottom:1px solid #eef2f4;text-align:left;}th{background:#f8fafc;}small{color:#6b7280;} .kv{display:grid;grid-template-columns:1fr 1fr;gap:8px 18px;margin:12px 0 20px;} .kv div{padding:8px 12px;border:1px solid #edf0f3;border-radius:8px;background:#fff;}</style>';
    $printRows[] = '</head><body>';
    $printRows[] = '<h1>Reports & Analytics</h1>';
    $printRows[] = '<div class="kv"><div><strong>Range</strong><br><small>' . htmlspecialchars($rangeText) . '</small></div><div><strong>Generated</strong><br><small>' . date('F j, Y, g:i A') . '</small></div></div>';
    $printRows[] = '<h2>Reservation Report</h2>';
    $printRows[] = '<table><tr><th>Metric</th><th>Value</th></tr><tr><td>Total Reservations</td><td>' . (int)$totalReservations . '</td></tr><tr><td>Completed</td><td>' . (int)$statusCounts['completed'] . '</td></tr><tr><td>Confirmed</td><td>' . (int)$statusCounts['confirmed'] . '</td></tr><tr><td>Pending</td><td>' . (int)$statusCounts['pending'] . '</td></tr><tr><td>Cancelled</td><td>' . (int)$statusCounts['cancelled'] . '</td></tr><tr><td>Completion Rate</td><td>' . (int)$completionRate . '%</td></tr><tr><td>Total Schedules</td><td>' . (int)$totalSchedules . '</td></tr></table>';
    $printRows[] = '<h2>Inventory Snapshot and Selected-Range Usage</h2>';
    $printRows[] = '<table><tr><th>Metric</th><th>Value</th></tr><tr><td>Total Items</td><td>' . (int)$totalItems . '</td></tr><tr><td>Low Stock</td><td>' . (int)$lowStockCount . '</td></tr><tr><td>Out of Stock</td><td>' . (int)$outOfStockCount . '</td></tr><tr><td>Consumed Units (Logs)</td><td>' . (int)$supplyConsumedRange . '</td></tr><tr><td>Most Consumed Supply</td><td>' . htmlspecialchars($mostConsumedSupplyName) . ' (' . (int)$mostConsumedSupplyUnits . ' units)</td></tr></table>';
    $printRows[] = '<h2>Monthly Service Summary</h2><table><tr><th>Month</th><th>Services</th><th>Completed</th><th>Cancelled</th><th>Supplies Used</th><th>Most Availed Package</th></tr>';
    foreach ($demandMonthly as $row) {
        $printRows[] = '<tr><td>' . htmlspecialchars($row['label']) . '</td><td>' . (int)$row['services'] . '</td><td>' . (int)$row['completed'] . '</td><td>' . (int)$row['cancelled'] . '</td><td>' . (int)$row['supplies'] . '</td><td>' . htmlspecialchars($row['top_package']) . '</td></tr>';
    }
    $printRows[] = '</table><h2>Recurring Pattern by Calendar Month (All Records)</h2><table><tr><th>Month</th><th>Services</th><th>Years on File</th></tr>';
    foreach ($demandByMonthOfYear as $entry) {
        $printRows[] = '<tr><td>' . htmlspecialchars($entry['label']) . '</td><td>' . (int)$entry['count'] . '</td><td>' . (int)$entry['years'] . '</td></tr>';
    }
    $printRows[] = '</table><p>Historical records only. This report does not forecast future demand or recommend inventory quantities.</p>';
    $printRows[] = '<h2>Service Demand by Category</h2><table><tr><th>Category</th><th>Selection</th><th>Period</th><th>Availed</th></tr>';
    foreach (['caskets' => 'Casket', 'rooms' => 'Room', 'packages' => 'Package'] as $key => $sectionName) {
        foreach ($categoryDemand[$key] as $item) {
            foreach ($rangeBuckets as $index => $bucketLabel) {
                $printRows[] = '<tr><td>' . htmlspecialchars($sectionName) . '</td><td>' . htmlspecialchars($item['name']) . '</td><td>' . htmlspecialchars($bucketLabel) . '</td><td>' . (int)($item['data'][$index] ?? 0) . '</td></tr>';
            }
        }
    }
    $printRows[] = '</table>';
    $printRows[] = '<h2>Top Consumables</h2><table><tr><th>Item</th><th>Category</th><th>Units</th></tr>';
    foreach ($supplyTopConsumed as $supply) { $printRows[] = '<tr><td>' . htmlspecialchars($supply['item_name']) . '</td><td>' . htmlspecialchars($supply['category']) . '</td><td>' . (int)$supply['used_units'] . '</td></tr>'; }
    $printRows[] = '</table>';
    $printRows[] = '<h2>Non-consumable Equipment Use</h2><table><tr><th>Equipment</th><th>Category</th><th>Services Used</th><th>Units Moved</th></tr>';
    foreach ($equipmentMovementTop as $movement) { $printRows[] = '<tr><td>' . htmlspecialchars($movement['item_name']) . '</td><td>' . htmlspecialchars($movement['category']) . '</td><td>' . (int)$movement['service_count'] . '</td><td>' . (int)$movement['moved_units'] . '</td></tr>'; }
    $printRows[] = '</table>';
    $printRows[] = '<h2>Inventory by Item Type</h2><table><tr><th>Type</th><th>Items</th><th>Total Units</th></tr>';
    foreach (['consumable' => 'Consumables', 'equipment' => 'Non-consumables', 'casket' => 'Caskets', 'other' => 'Other inventory'] as $type => $label) {
        $typeCounts = $inventoryTypeBreakdown[$type] ?? ['item_count' => 0, 'total_qty' => 0];
        $printRows[] = '<tr><td>' . htmlspecialchars($label) . '</td><td>' . (int)$typeCounts['item_count'] . '</td><td>' . (int)$typeCounts['total_qty'] . '</td></tr>';
    }
    $printRows[] = '</table>';
    $printRows[] = '<h2>Inventory Categories</h2><table><tr><th>Category</th><th>Items</th><th>Total Units</th><th>Low Stock</th></tr>';
    foreach ($categoryBreakdown as $cat) { $printRows[] = '<tr><td>' . htmlspecialchars($cat['category']) . '</td><td>' . (int)$cat['item_count'] . '</td><td>' . (int)$cat['total_qty'] . '</td><td>' . (int)$cat['low_cnt'] . '</td></tr>'; }
    $printRows[] = '</table>';
    $printRows[] = '<script>window.onload = function(){window.print();};</script>';
    $printRows[] = '</body></html>';
    echo implode("\n", $printRows);
    exit;
}

$currentPage = 'reports';
include __DIR__ . '/../includes/header.php';
?>


<?php
// Display only: which range preset is active and the range as a short chip ("Jan 1 – Nov 3, 2026").
$rptToday = date('Y-m-d');
$rptPreset = $dateTo !== $rptToday ? 'custom' : ($dateFrom === date('Y-m-01') ? 'month' : ($dateFrom === date('Y-01-01') ? 'year' : 'custom'));
$rptFromTs = strtotime($dateFrom);
$rptToTs = strtotime($dateTo);
$rptRangeLabel = (date('Y', $rptFromTs) === date('Y', $rptToTs) ? date('M j', $rptFromTs) : date('M j, Y', $rptFromTs))
    . ' – ' . date('M j, Y', $rptToTs);
?>
<div class="dashboard-container rpt-page">

<header class="rpt-banner">
    <div class="rpt-banner-text">
        <div class="rpt-banner-eyebrow">Analytics</div>
        <h2 class="rpt-banner-title">Reports &amp; Analytics</h2>
        <p class="rpt-banner-sub">Trend outputs from historical reservation records and memorial supply usage logs</p>
        <p class="rpt-print-range">Range: <?php echo htmlspecialchars($rptRangeLabel); ?></p>
    </div>
    <?php if (canBtn('reports', 'print')): ?>
    <div class="rpt-banner-actions">
        <button type="submit" form="rptFilterForm" name="export" value="csv" class="rpt-btn rpt-btn-outline">Export CSV</button>
        <button type="button" class="rpt-btn rpt-btn-gold" onclick="window.print()">Print / PDF</button>
    </div>
    <?php endif; ?>
</header>

<!-- Date Filter -->
<div class="rpt-filter-card">
    <form method="GET" id="rptFilterForm" class="rpt-filter-bar">
        <div class="rpt-seg" role="group" aria-label="Date range">
            <button type="button" data-preset="month" data-from="<?php echo date('Y-m-01'); ?>" data-to="<?php echo $rptToday; ?>" aria-pressed="<?php echo $rptPreset === 'month' ? 'true' : 'false'; ?>">This month</button>
            <button type="button" data-preset="year" data-from="<?php echo date('Y-01-01'); ?>" data-to="<?php echo $rptToday; ?>" aria-pressed="<?php echo $rptPreset === 'year' ? 'true' : 'false'; ?>">This year</button>
            <button type="button" data-preset="custom" aria-pressed="<?php echo $rptPreset === 'custom' ? 'true' : 'false'; ?>">Custom</button>
        </div>
        <span class="rpt-range-chip" id="rptRangeChip" <?php echo $rptPreset === 'custom' ? 'hidden' : ''; ?>><?php echo htmlspecialchars($rptRangeLabel); ?></span>
        <div class="rpt-custom-dates" id="rptCustomDates" <?php echo $rptPreset === 'custom' ? '' : 'hidden'; ?>>
            <label class="rpt-chip-field"><span>From</span><input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>"></label>
            <label class="rpt-chip-field"><span>To</span><input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>"></label>
        </div>
        <label class="rpt-chip-field">
            <span>Period</span>
            <select name="period">
                <option value="weekly" <?php echo $period === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                <option value="monthly" <?php echo $period === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                <option value="yearly" <?php echo $period === 'yearly' ? 'selected' : ''; ?>>Yearly</option>
            </select>
        </label>
        <label class="rpt-chip-field">
            <span>Report</span>
            <select name="report" id="reportSelector" onchange="this.form.requestSubmit()">
                <option value="service-demand" <?php echo $report === 'service-demand' ? 'selected' : ''; ?>>Service Demand</option>
                <option value="reservations" <?php echo $report === 'reservations' ? 'selected' : ''; ?>>Reservations</option>
                <option value="inventory" <?php echo $report === 'inventory' ? 'selected' : ''; ?>>Inventory</option>
                <option value="billing" <?php echo $report === 'billing' ? 'selected' : ''; ?>>Billing</option>
                <option value="all" <?php echo $report === 'all' ? 'selected' : ''; ?>>All Reports</option>
            </select>
        </label>
        <button type="submit" class="rpt-btn rpt-btn-primary rpt-apply">Apply</button>
    </form>
</div>

<section id="billingReportSection" <?php echo $report !== 'all' && $report !== 'billing' ? 'hidden' : ''; ?>>
<!-- ══ BILLING & PAYMENT REPORT ═══════════════════════════════════════════ -->
<div class="rpt-section-title">
    <svg width="18" height="18" fill="currentColor" viewBox="0 0 20 20"><path d="M3 3h14a1 1 0 011 1v12a1 1 0 01-1 1H3a1 1 0 01-1-1V4a1 1 0 011-1zm2 3v2h3V6H5zm0 4v2h3v-2H5zm5-4v2h5V6h-5zm0 4v2h5v-2h-5z"/></svg>
    Billing &amp; Payment Report
</div>
<div class="rpt-card" style="margin-bottom:20px;">
    <div id="billingReportBody" aria-live="polite" style="min-height:40px;">
        <div style="color:#888;">Loading billing report…</div>
    </div>
</div>
 </section>

<section id="reservationReportSection" <?php echo $report !== 'all' && $report !== 'reservations' ? 'hidden' : ''; ?>>
<!-- ══ RESERVATION REPORT ═════════════════════════════════════════════════ -->
<div class="rpt-section-title">
    <svg width="18" height="18" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"/></svg>
    Reservation Report
</div>

<!-- Reservation KPI cards -->
<div class="rpt-kpi-grid">
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Total Reservations</div>
        <div class="rpt-kpi-val"><?php echo $totalReservations; ?></div>
        <div class="rpt-kpi-sub neutral">In selected range</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Completed</div>
        <div class="rpt-kpi-val" style="color:#22c55e;"><?php echo $statusCounts['completed']; ?></div>
        <div class="rpt-kpi-sub positive">↑ <?php echo $completionRate; ?>% completion rate</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Confirmed</div>
        <div class="rpt-kpi-val" style="color:#3b82f6;"><?php echo $statusCounts['confirmed']; ?></div>
        <div class="rpt-kpi-sub neutral">Scheduled &amp; ready</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Pending</div>
        <div class="rpt-kpi-val" style="color:#f59e0b;"><?php echo $statusCounts['pending']; ?></div>
        <div class="rpt-kpi-sub negative">Awaiting scheduling</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Cancelled</div>
        <div class="rpt-kpi-val" style="color:#ef4444;"><?php echo $statusCounts['cancelled']; ?></div>
        <div class="rpt-kpi-sub neutral">In selected range</div>
    </div>
</div>

<div class="rpt-two-col">
    <!-- Monthly Reservation Trend Chart -->
    <div class="rpt-card">
        <div class="rpt-card-title">Reservation Volume (<?php echo htmlspecialchars(ucfirst($period)); ?>, Selected Range)</div>
        <div class="rpt-insight-highlight">Peak period: <strong><?php echo $topReservationPeriodIndex !== null ? htmlspecialchars($monthlyRes[$topReservationPeriodIndex]['label']) . ' (' . $peakReservationCount . ' reservations)' : 'No reservations'; ?></strong></div>
        <div style="position:relative;height:240px;">
            <canvas id="monthlyResChart"></canvas>
        </div>
    </div>

    <!-- Status Breakdown -->
    <div class="rpt-card">
        <div class="rpt-card-title">Status Breakdown (Selected Range)</div>
        <?php
        $statusMeta = [
            'completed'  => ['#22c55e','Completed'],
            'confirmed'  => ['#3b82f6','Confirmed'],
            'pending'    => ['#f59e0b','Pending'],
            'cancelled'  => ['#ef4444','Cancelled'],
        ];
        $maxCount = max(1, max($statusCounts));
        foreach ($statusMeta as $key => [$clr, $label]):
            $cnt = $statusCounts[$key];
            $pct = round($cnt / $maxCount * 100);
        ?>
        <div class="rpt-bar-row">
            <div class="rpt-bar-label">
                <span style="display:flex;align-items:center;gap:6px;">
                    <span style="width:10px;height:10px;border-radius:50%;background:<?php echo $clr; ?>;display:inline-block;"></span>
                    <?php echo $label; ?>
                </span>
                <strong><?php echo $cnt; ?></strong>
            </div>
            <div class="rpt-bar-track">
                <div class="rpt-bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $clr; ?>;"></div>
            </div>
        </div>
        <?php endforeach; ?>

        <div style="margin-top:20px;">
            <div class="rpt-card-title" style="margin-bottom:12px;">Status Distribution</div>
            <div style="position:relative;height:180px;">
                <canvas id="statusDonut"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Service Demand Trend -->
 </section>
<section id="serviceDemandSection" <?php echo $report !== 'all' && $report !== 'service-demand' ? 'hidden' : ''; ?>>
<?php
// Display only: package totals for the range (from $packageCounts) and the busiest rows to highlight.
$rptPackageTotals = [];
foreach ($packageCounts as $packageName => $countsByBucket) {
    $packageTotal = array_sum($countsByBucket);
    if ($packageTotal > 0) $rptPackageTotals[$packageName] = $packageTotal;
}
arsort($rptPackageTotals);
$rptPackageMax = max(1, max($rptPackageTotals ?: [0]));
$rptBusiestLabel = $demandBusiestMonth && $demandBusiestMonth['services'] > 0 ? $demandBusiestMonth['label'] : null;
$rptOfYearTop = max(array_column($demandByMonthOfYear, 'count') ?: [0]);
$rptNum = static function ($value, $suffix = '') {
    return '<td class="rpt-num' . ((int)$value === 0 ? ' is-zero' : '') . '">' . (int)$value . $suffix . '</td>';
};
?>
<div class="rpt-section-title" style="margin-top:16px;">Descriptive service demand analysis</div>

<div class="rpt-kpi-grid rpt-kpi-grid-4">
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Services recorded <span class="rpt-info" tabindex="0" title="Σ reservations in range − cancelled" aria-label="How it's calculated: reservations in range minus cancelled">ⓘ</span></div>
        <div class="rpt-kpi-val"><?php echo (int)$demandTotalServices; ?></div>
        <div class="rpt-kpi-sub neutral">Selected range, excl. cancelled</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Monthly average <span class="rpt-info" tabindex="0" title="Services recorded ÷ months in range = <?php echo (int)$demandTotalServices; ?> ÷ <?php echo count($demandMonthly); ?>" aria-label="How it's calculated: services recorded divided by months in range">ⓘ</span></div>
        <div class="rpt-kpi-val"><?php echo number_format((float)$demandMonthlyAverage, 1); ?></div>
        <div class="rpt-kpi-sub neutral">Over <?php echo count($demandMonthly); ?> month<?php echo count($demandMonthly) === 1 ? '' : 's'; ?></div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Busiest month <span class="rpt-info" tabindex="0" title="max(services per month)" aria-label="How it's calculated: the month with the most services">ⓘ</span></div>
        <div class="rpt-kpi-val"><?php echo $rptBusiestLabel !== null ? htmlspecialchars($rptBusiestLabel) : '—'; ?></div>
        <div class="rpt-kpi-sub neutral"><?php echo $demandBusiestMonth ? (int)$demandBusiestMonth['services'] . ' services' : 'No records'; ?></div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Quietest month <span class="rpt-info" tabindex="0" title="min(services per month)" aria-label="How it's calculated: the month with the fewest services">ⓘ</span></div>
        <div class="rpt-kpi-val"><?php echo $demandQuietestMonth ? htmlspecialchars($demandQuietestMonth['label']) : '—'; ?></div>
        <div class="rpt-kpi-sub neutral"><?php echo $demandQuietestMonth ? (int)$demandQuietestMonth['services'] . ' services' : 'No records'; ?></div>
    </div>
</div>
<p class="rpt-disclaimer">
    <span class="rpt-info" tabindex="0" title="Frequency counts and monthly summaries of funeral services recorded in the system, to help review past demand and prepare supplies and materials. This report does not forecast future demand, recommend inventory quantities, or make scheduling decisions.">ⓘ</span>
    Based on historical records only. Not a forecast.
</p>

<div class="rpt-two-col rpt-charts-row">
    <div class="rpt-card">
        <div class="rpt-card-title">Services per month</div>
        <div class="rpt-demand-chart"><canvas id="demandMonthlyChart" aria-label="Services per month bar chart" role="img"></canvas></div>
    </div>
    <div class="rpt-card">
        <div class="rpt-card-title">By service package</div>
        <?php if (!$rptPackageTotals): ?>
            <p class="rpt-empty-line">No packages recorded in this range.</p>
        <?php else: $rptBarColors = ['#1f6b3a', '#8cc49a', '#d6b46d']; $i = 0; foreach ($rptPackageTotals as $packageName => $packageTotal): ?>
        <div class="rpt-bar-row">
            <div class="rpt-bar-label">
                <span><?php echo htmlspecialchars($packageName); ?></span>
                <strong><?php echo (int)$packageTotal; ?></strong>
            </div>
            <div class="rpt-bar-track">
                <div class="rpt-bar-fill" style="width:<?php echo round($packageTotal / $rptPackageMax * 100); ?>%;background:<?php echo $rptBarColors[$i++ % 3]; ?>;"></div>
            </div>
        </div>
        <?php endforeach; endif; ?>
    </div>
</div>

<div class="rpt-two-col">
    <div class="rpt-card">
        <div class="rpt-card-title">Monthly service summary</div>
        <div class="rpt-table-wrap">
            <table class="rpt-table rpt-clean-table">
                <thead>
                    <tr><th>Month</th><th class="rpt-num">Services</th><th class="rpt-num">Completed</th><th class="rpt-num">Cancelled</th><th class="rpt-num">Supplies used</th><th>Most availed package</th></tr>
                </thead>
                <tbody>
                <?php if (!$demandMonthly): ?>
                    <tr><td colspan="6">No records in this range.</td></tr>
                <?php else: foreach ($demandMonthly as $row): ?>
                    <tr class="<?php echo $rptBusiestLabel !== null && $row['label'] === $rptBusiestLabel ? 'rpt-busiest' : ''; ?>">
                        <td class="rpt-svc-name"><?php echo htmlspecialchars($row['label']); ?></td>
                        <?php echo $rptNum($row['services']), $rptNum($row['completed']), $rptNum($row['cancelled']), $rptNum($row['supplies'], ' units'); ?>
                        <td><?php echo htmlspecialchars($row['top_package']); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="rpt-card">
        <div class="rpt-card-title">Recurring pattern by calendar month <span class="rpt-muted">(all records)</span></div>
        <p class="rpt-room-insight-note">Total services recorded in each calendar month across <?php echo (int)$demandYearsOnFile; ?> year<?php echo $demandYearsOnFile === 1 ? '' : 's'; ?> on file. Shows which months have historically been busier; it is not a prediction.</p>
        <div class="rpt-table-wrap">
            <table class="rpt-table rpt-clean-table">
                <thead>
                    <tr><th>Month</th><th class="rpt-num">Services</th><th class="rpt-num">Years on file</th><th class="rpt-bar-col"><span class="sr-only">Share</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($demandByMonthOfYear as $entry): ?>
                    <tr class="<?php echo $rptOfYearTop > 0 && $entry['count'] === $rptOfYearTop ? 'rpt-busiest' : ''; ?>">
                        <td class="rpt-svc-name"><?php echo htmlspecialchars($entry['label']); ?></td>
                        <?php echo $rptNum($entry['count']), $rptNum($entry['years']); ?>
                        <td class="rpt-bar-col"><div class="rpt-bar-track"><div class="rpt-bar-fill" style="width:<?php echo round($entry['count'] / $demandOfYearMax * 100); ?>%;background:#1f6b3a;"></div></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="rpt-section-title rpt-section-title-split" style="margin-top:16px;">
    <span>Service Demand by Category</span>
    <label class="rpt-category-picker">
        <span>Show</span>
        <select id="categoryChartSelect" class="form-control" onchange="showCategoryChart(this.value)">
            <option value="all">All categories</option>
            <option value="caskets">Casket Type</option>
            <option value="rooms">Room Type</option>
            <option value="packages">Service Package</option>
        </select>
    </label>
</div>
<p class="rpt-category-note">
    <?php echo htmlspecialchars(ucfirst($period)); ?> breakdown for
    <?php echo htmlspecialchars(date('M j, Y', strtotime($dateFrom)) . ' — ' . date('M j, Y', strtotime($dateTo))); ?>.
    Cancelled reservations are excluded. Caskets are grouped as Metal, Wood - Basic, or Wood - Premium and compared only with other casket types; rooms are compared by capacity and aircon profile.
</p>
<div class="rpt-category-grid" id="categoryChartGrid">
    <div class="rpt-card" data-category="caskets">
        <div class="rpt-card-title">Casket Type</div>
        <div class="rpt-insight-highlight">Most availed: <strong><?php echo htmlspecialchars($topCasketName); ?></strong> (<?php echo $topCasketCount; ?>)</div>
        <div class="rpt-category-chart"><canvas id="categoryCasketsChart"></canvas></div>
    </div>
    <div class="rpt-card" data-category="rooms">
        <div class="rpt-card-title">Room Type by Capacity &amp; Aircon</div>
        <div class="rpt-insight-highlight">Most availed room profile: <strong><?php echo htmlspecialchars($topRoomProfile); ?></strong> (<?php echo $topRoomProfileCount; ?>)</div>
        <div class="rpt-category-chart"><canvas id="categoryRoomsChart"></canvas></div>
    </div>
    <div class="rpt-card" data-category="packages">
        <div class="rpt-card-title">Service Package</div>
        <div class="rpt-category-chart"><canvas id="categoryPackagesChart"></canvas></div>
    </div>
</div>
<div class="rpt-card rpt-room-performance">
    <div class="rpt-card-title">Room Performance &amp; Amenities</div>
    <p class="rpt-room-insight-note">Compare rooms with similar capacity and aircon type. Amenities are shown beside each room’s availments to help identify patterns; the report shows association, not proof that an amenity caused demand.</p>
    <div class="rpt-table-wrap">
        <table class="rpt-table">
            <thead>
                <tr><th>Room</th><th>Capacity</th><th>Aircon</th><th>Amenities</th><th>Availments</th></tr>
            </thead>
            <tbody>
            <?php if (!$roomPerformance): ?>
                <tr><td colspan="5">No rooms found.</td></tr>
            <?php else: ?>
                <?php foreach ($roomPerformance as $room): ?>
                    <tr>
                        <td class="rpt-svc-name"><?php echo htmlspecialchars($room['name']); ?></td>
                        <td><?php echo $room['capacity'] > 0 ? (int)$room['capacity'] . ' guests · ' . htmlspecialchars($room['size']) : htmlspecialchars($room['size']); ?></td>
                        <td><?php echo htmlspecialchars($room['aircon']); ?></td>
                        <td><?php echo $room['amenities'] ? htmlspecialchars(implode(', ', $room['amenities'])) : 'Not listed'; ?></td>
                        <td><strong><?php echo (int)$room['count']; ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</section>

<section id="inventoryReportSection" <?php echo $report !== 'all' && $report !== 'inventory' ? 'hidden' : ''; ?>>
<div id="inventoryUsageReport">
<div class="rpt-two-col" style="margin-top:16px;">
    <div class="rpt-card">
        <div class="rpt-card-title">Consumable Usage Trend (<?php echo htmlspecialchars(ucfirst($period)); ?>)</div>
        <div class="rpt-insight-highlight">Peak period: <strong><?php echo $peakSupplyPeriod !== null ? htmlspecialchars($peakSupplyPeriod) . ' (' . $peakSupplyUnits . ' units)' : 'No consumable use'; ?></strong></div>
        <p class="rpt-category-note">Only consumable inventory issues are included. The peak period is highlighted.</p>
        <div style="position:relative;height:240px;">
            <canvas id="supplyUsageChart"></canvas>
        </div>
    </div>

    <div class="rpt-card">
        <div class="rpt-card-title">Most Used Consumables (Selected Range)</div>
        <?php if (empty($supplyTopConsumed)): ?>
            <p style="color:#888;font-size:0.88rem;padding:12px 0;">No consumable usage logs found for the selected range.</p>
        <?php else: ?>
        <div class="rpt-table-wrap">
        <table class="rpt-table">
            <thead>
                <tr>
                    <th>Item Name</th>
                    <th>Category</th>
                    <th>Consumed Units</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($supplyTopConsumed as $su): ?>
                <?php $isTopConsumable = (int)$su['used_units'] === (int)$supplyTopConsumed[0]['used_units']; ?>
                <tr class="<?php echo $isTopConsumable ? 'rpt-top-row' : ''; ?>">
                    <td class="rpt-svc-name"><?php echo htmlspecialchars($su['item_name']); ?></td>
                    <td><?php echo htmlspecialchars($su['category']); ?></td>
                    <td><strong><?php echo (int)$su['used_units']; ?><?php echo $isTopConsumable ? ' · Highest' : ''; ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<div class="rpt-card" style="margin-top:14px;">
    <div class="rpt-card-title">Non-consumable Equipment Used in Services</div>
    <p class="rpt-category-note">Ranked by distinct deceased services that used each equipment item.</p>
    <?php if (empty($equipmentMovementTop)): ?>
        <p style="color:#888;font-size:0.88rem;padding:12px 0;">No equipment movement records found for the selected range.</p>
    <?php else: ?>
    <div class="rpt-table-wrap">
        <table class="rpt-table">
            <thead><tr><th>Equipment</th><th>Category</th><th>Services Used</th><th>Units Moved</th></tr></thead>
            <tbody>
            <?php foreach ($equipmentMovementTop as $movement): ?>
                <?php $isTopEquipment = (int)$movement['service_count'] === (int)$equipmentMovementTop[0]['service_count']; ?>
                <tr class="<?php echo $isTopEquipment ? 'rpt-top-row' : ''; ?>">
                    <td class="rpt-svc-name"><?php echo htmlspecialchars($movement['item_name']); ?></td>
                    <td><?php echo htmlspecialchars($movement['category']); ?></td>
                    <td><strong><?php echo (int)$movement['service_count']; ?><?php echo $isTopEquipment ? ' · Highest' : ''; ?></strong></td>
                    <td><?php echo (int)$movement['moved_units']; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
</div>
</section>

<!-- ══ SECTION 2: INVENTORY REPORT ════════════════════════════════════════ -->
<section id="inventorySnapshotReport">
<div class="rpt-section-title" style="margin-top:32px;">
    <svg width="18" height="18" fill="currentColor" viewBox="0 0 20 20"><path d="M4 3a2 2 0 100 4h12a2 2 0 100-4H4zM3 8h14v7a2 2 0 01-2 2H5a2 2 0 01-2-2V8zm5 3a1 1 0 011-1h2a1 1 0 110 2H9a1 1 0 01-1-1z"/></svg>
    Inventory Report
</div>

<!-- Inventory KPI cards -->
<div class="rpt-kpi-grid rpt-kpi-grid-4">
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Total Items (Current)</div>
        <div class="rpt-kpi-val"><?php echo $totalItems; ?></div>
        <div class="rpt-kpi-sub neutral">Current inventory snapshot</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Low Stock</div>
        <div class="rpt-kpi-val" style="color:#f59e0b;"><?php echo $lowStockCount; ?></div>
        <div class="rpt-kpi-sub negative">Current stock snapshot</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Out of Stock</div>
        <div class="rpt-kpi-val" style="color:#ef4444;"><?php echo $outOfStockCount; ?></div>
        <div class="rpt-kpi-sub negative">Current stock snapshot</div>
    </div>
    <div class="rpt-kpi">
        <div class="rpt-kpi-lbl">Consumable Units Used</div>
        <div class="rpt-kpi-val" style="color:#0ea5e9;"><?php echo $supplyConsumedRange; ?></div>
        <div class="rpt-kpi-sub neutral">Documented consumable issues</div>
    </div>
</div>

<div class="rpt-section-title rpt-subsection-title">Inventory Breakdown by Item Type</div>
<div class="rpt-item-type-grid">
    <?php
    $inventoryTypeLabels = [
        'consumable' => 'Consumables',
        'equipment' => 'Non-consumables',
        'casket' => 'Caskets',
        'other' => 'Other inventory',
    ];
    foreach ($inventoryTypeLabels as $type => $label):
        $typeCounts = $inventoryTypeBreakdown[$type] ?? ['item_count' => 0, 'total_qty' => 0];
    ?>
    <div class="rpt-card rpt-item-type-card">
        <div class="rpt-card-title"><?php echo htmlspecialchars($label); ?></div>
        <div class="rpt-item-type-count"><?php echo (int)$typeCounts['item_count']; ?> items</div>
        <div class="rpt-kpi-sub neutral"><?php echo (int)$typeCounts['total_qty']; ?> units in current stock</div>
    </div>
    <?php endforeach; ?>
</div>

<div class="rpt-two-col">
    <!-- Category Distribution -->
    <div class="rpt-card">
        <div class="rpt-card-title">Inventory by Category</div>
        <?php
        $maxCat = max(1, !empty($categoryBreakdown) ? max(array_column($categoryBreakdown, 'item_count')) : 1);
        $catColors = ['#3b82f6','#22c55e','#a855f7','#f59e0b','#ef4444','#06b6d4','#ec4899','#8b5cf6','#64748b','#f97316'];
        foreach ($categoryBreakdown as $ci => $cat):
            $clr = $catColors[$ci % count($catColors)];
            $pct = round((int)$cat['item_count'] / $maxCat * 100);
        ?>
        <div class="rpt-bar-row">
            <div class="rpt-bar-label">
                <span style="display:flex;align-items:center;gap:6px;">
                    <span style="width:10px;height:10px;border-radius:50%;background:<?php echo $clr; ?>;display:inline-block;"></span>
                    <?php echo htmlspecialchars($cat['category']); ?>
                </span>
                <span style="font-size:0.78rem;color:#888;"><?php echo $cat['item_count']; ?> items · <?php echo (int)$cat['total_qty']; ?> units</span>
            </div>
            <div class="rpt-bar-track">
                <div class="rpt-bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $clr; ?>;"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Low Stock Alert List -->
    <div class="rpt-card">
        <div class="rpt-card-title" style="color:#ef4444;">⚠ Low / Out of Stock Items</div>
        <?php if (empty($lowStockItems)): ?>
            <p style="color:#22c55e;font-size:0.88rem;padding:12px 0;">✓ All items are well stocked.</p>
        <?php else: ?>
        <div style="max-height:320px;overflow-y:auto;">
        <?php foreach ($lowStockItems as $li):
            $qty    = (int)$li['quantity'];
            $min    = (int)$li['minimum_stock'];
            $isOut  = $qty === 0;
            $urgClr = $isOut ? '#ef4444' : '#f59e0b';
            $urgLbl = $isOut ? 'OUT' : 'LOW';
        ?>
        <div class="rpt-alert-row">
            <div style="flex:1;min-width:0;overflow:hidden;">
                <div class="rpt-alert-name"><?php echo htmlspecialchars($li['item_name']); ?></div>
                <div class="rpt-alert-meta"><?php echo htmlspecialchars($li['category']); ?> · <?php echo htmlspecialchars($li['supplier'] ?? '—'); ?></div>
            </div>
            <div style="text-align:right;flex-shrink:0;margin-left:8px;">
                <span style="font-size:0.68rem;font-weight:700;padding:2px 8px;border-radius:20px;background:<?php echo $urgClr; ?>22;color:<?php echo $urgClr; ?>;"><?php echo $urgLbl; ?></span>
                <div style="font-size:0.75rem;color:#555;margin-top:2px;white-space:nowrap;"><?php echo $qty; ?> / <?php echo $min; ?> min</div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Recently Restocked -->
<div class="rpt-card" style="margin-top:16px;">
    <div class="rpt-card-title">Most Recently Restocked (Current Inventory Snapshot)</div>
    <div class="rpt-table-wrap">
    <table class="rpt-table">
        <thead>
            <tr><th>Item Name</th><th>Category</th><th>Stock</th><th>Min</th><th>Last Restocked</th></tr>
        </thead>
        <tbody>
        <?php foreach ($recentlyRestocked as $ri): ?>
        <tr>
            <td class="rpt-svc-name"><?php echo htmlspecialchars($ri['item_name']); ?></td>
            <td><?php echo htmlspecialchars($ri['category']); ?></td>
            <td><span class="rpt-qty-badge"><?php echo (int)$ri['quantity']; ?></span></td>
            <td style="color:#888;font-size:0.78rem;"><?php echo (int)$ri['minimum_stock']; ?></td>
            <td><?php echo $ri['last_restocked'] ? date('M j, Y', strtotime($ri['last_restocked'])) : '—'; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</section>

</div><!-- end dashboard-container -->

<!-- Charts JS -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
// Range presets: This month / This year submit right away; Custom shows the From/To inputs.
(function () {
    const form = document.getElementById('rptFilterForm');
    if (!form) return;
    const chip = document.getElementById('rptRangeChip');
    const custom = document.getElementById('rptCustomDates');
    form.querySelectorAll('.rpt-seg button').forEach(button => {
        button.addEventListener('click', () => {
            form.querySelectorAll('.rpt-seg button').forEach(b => b.setAttribute('aria-pressed', b === button ? 'true' : 'false'));
            if (button.dataset.preset === 'custom') {
                chip.hidden = true;
                custom.hidden = false;
                form.elements.date_from.focus();
                return;
            }
            form.elements.date_from.value = button.dataset.from;
            form.elements.date_to.value = button.dataset.to;
            form.requestSubmit();
        });
    });
})();

// Services per month: dark green bars, busiest month in gold, value labels on top.
(function () {
    const canvas = document.getElementById('demandMonthlyChart');
    if (!canvas || typeof Chart === 'undefined') return;
    const rows = <?php echo json_encode(array_map(static fn($r) => ['label' => $r['label'], 'services' => (int)$r['services']], $demandMonthly)); ?>;
    const busiest = <?php echo json_encode($rptBusiestLabel); ?>;
    const valueLabels = {
        id: 'rptValueLabels',
        afterDatasetsDraw(chart) {
            const { ctx } = chart;
            ctx.save();
            ctx.font = '600 11px system-ui, sans-serif';
            ctx.fillStyle = '#4a5a53';
            ctx.textAlign = 'center';
            chart.getDatasetMeta(0).data.forEach((bar, i) => {
                const value = chart.data.datasets[0].data[i];
                if (value > 0) ctx.fillText(value, bar.x, bar.y - 6);
            });
            ctx.restore();
        }
    };
    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: rows.map(r => r.label),
            datasets: [{
                data: rows.map(r => r.services),
                backgroundColor: rows.map(r => r.label === busiest ? '#d6b46d' : '#1f6b3a'),
                borderRadius: 6,
                maxBarThickness: 36
            }]
        },
        options: {
            maintainAspectRatio: false,
            layout: { padding: { top: 18 } },
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => `${c.parsed.y} services` } } },
            scales: {
                x: { grid: { display: false }, ticks: { color: '#6e7a74', font: { size: 11 } } },
                y: { beginAtZero: true, ticks: { precision: 0, color: '#6e7a74', font: { size: 11 } }, grid: { color: '#efece5' } }
            }
        },
        plugins: [valueLabels]
    });
})();
</script>
<script>
const reportSelection = <?php echo json_encode($report); ?>;

function escapeBillingReportHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[character]);
}

function formatBillingReportMoney(value) {
    const amount = Number(value) || 0;
    return '₱' + amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function arrangeReportSections() {
    const container = document.querySelector('.dashboard-container');
    const filterCard = container && container.querySelector('.rpt-filter-card');
    const serviceSection = document.getElementById('serviceDemandSection');
    const reservationSection = document.getElementById('reservationReportSection');
    const billingSection = document.getElementById('billingReportSection');
    const inventorySection = document.getElementById('inventoryReportSection');
    const inventoryUsage = document.getElementById('inventoryUsageReport');
    const inventorySnapshot = document.getElementById('inventorySnapshotReport');

    if (!container || !filterCard || !serviceSection || !reservationSection ||
        !billingSection || !inventorySection || !inventoryUsage || !inventorySnapshot) {
        throw new Error('Unable to arrange report sections.');
    }

    inventorySection.append(inventoryUsage, inventorySnapshot);
    filterCard.after(serviceSection, reservationSection, inventorySection, billingSection);
}

function applyReportSelection() {
    const sectionByReport = {
        'service-demand': 'serviceDemandSection',
        reservations: 'reservationReportSection',
        inventory: 'inventoryReportSection',
        billing: 'billingReportSection'
    };
    const reportSections = Object.values(sectionByReport);
    reportSections.forEach(id => {
        const section = document.getElementById(id);
        if (section) section.hidden = reportSelection !== 'all' && sectionByReport[reportSelection] !== id;
    });
    if (reportSelection !== 'all' && reportSelection !== 'billing') {
        const billingBody = document.getElementById('billingReportBody');
        if (billingBody) billingBody.textContent = '';
    }
}

async function loadBillingCollectionReport() {
    const body = document.getElementById('billingReportBody');
    const start = <?php echo json_encode($dateFrom); ?>;
    const end = <?php echo json_encode($dateTo); ?>;
    const period = <?php echo json_encode($period); ?>;
    const groupBy = period === 'weekly' ? 'week' : (period === 'yearly' ? 'year' : 'month');

    body.textContent = 'Loading billing report…';
    try {
        const query = new URLSearchParams({ start, end, group_by: groupBy });
        const response = await fetch('../api/billing_report.php?' + query.toString());
        if (!response.ok) throw new Error('Billing report request failed.');
        const result = await response.json();
        if (!result.success || !result.report) throw new Error(result.message || 'Failed to load billing report.');

        const report = result.report;
        const renderRows = (rows, key) => rows.length
            ? rows.map(row => `<tr><td>${escapeBillingReportHtml(row.period)}</td><td style="text-align:right;">${formatBillingReportMoney(row[key])}</td></tr>`).join('')
            : '<tr><td colspan="2" style="color:#9aa4ad;">No data for this period.</td></tr>';

        body.innerHTML = `
            <div class="rpt-kpi-grid" style="margin-bottom:14px;">
                <div class="rpt-kpi"><div class="rpt-kpi-lbl">Total Billed</div><div class="rpt-kpi-val">${formatBillingReportMoney(report.totals.total_billed)}</div><div class="rpt-kpi-sub neutral">All accounts</div></div>
                <div class="rpt-kpi"><div class="rpt-kpi-lbl">Total Collected</div><div class="rpt-kpi-val" style="color:#22c55e;">${formatBillingReportMoney(report.totals.total_collected)}</div><div class="rpt-kpi-sub positive">All accounts</div></div>
                <div class="rpt-kpi"><div class="rpt-kpi-lbl">Total Unpaid</div><div class="rpt-kpi-val" style="color:#ef4444;">${formatBillingReportMoney(report.totals.total_unpaid)}</div><div class="rpt-kpi-sub negative">For accounts billed in range</div></div>
            </div>
            <div class="rpt-two-col">
                <div class="rpt-card"><div class="rpt-card-title">Billed by ${escapeBillingReportHtml(groupBy)}</div><div class="rpt-table-wrap"><table class="rpt-table"><thead><tr><th>Period</th><th style="text-align:right;">Amount</th></tr></thead><tbody>${renderRows(report.billed_by_period, 'billed')}</tbody></table></div></div>
                <div class="rpt-card"><div class="rpt-card-title">Collected by ${escapeBillingReportHtml(groupBy)}</div><div class="rpt-table-wrap"><table class="rpt-table"><thead><tr><th>Period</th><th style="text-align:right;">Amount</th></tr></thead><tbody>${renderRows(report.collected_by_period, 'collected')}</tbody></table></div></div>
            </div>`;
    } catch (error) {
        console.error('Billing report error:', error);
        body.textContent = 'Unable to load the billing report. Please try again.';
    }
}

arrangeReportSections();
applyReportSelection();
if (reportSelection === 'all' || reportSelection === 'billing') loadBillingCollectionReport();

// Monthly Reservation Volume Bar Chart
const monthlyLabels = <?php echo json_encode(array_column($monthlyRes, 'label')); ?>;
const monthlyData   = <?php echo json_encode(array_column($monthlyRes, 'count')); ?>;
const maxReservationCount = Math.max(0, ...monthlyData);
new Chart(document.getElementById('monthlyResChart'), {
    type: 'bar',
    data: {
        labels: monthlyLabels,
        datasets: [{
            label: 'Reservations',
            data: monthlyData,
            backgroundColor: monthlyData.map(value => value > 0 && value === maxReservationCount ? '#d2a84f' : 'rgba(59,130,246,0.5)'),
            borderColor: monthlyData.map(value => value > 0 && value === maxReservationCount ? '#9a7430' : '#3b82f6'),
            borderWidth: 1.5,
            borderRadius: 4,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#888', font: { size: 11 }, maxRotation: 45 } },
            y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#888', font: { size: 11 }, precision: 0 } }
        }
    }
});

// Status Donut Chart
const donutLabels = ['Pending','Confirmed','Completed','Cancelled'];
const donutData   = [<?php echo $statusCounts['pending']; ?>, <?php echo $statusCounts['confirmed']; ?>, <?php echo $statusCounts['completed']; ?>, <?php echo $statusCounts['cancelled']; ?>];
const donutColors = ['#f59e0b','#3b82f6','#22c55e','#ef4444'];
new Chart(document.getElementById('statusDonut'), {
    type: 'doughnut',
    data: {
        labels: donutLabels,
        datasets: [{ data: donutData, backgroundColor: donutColors, borderWidth: 2, borderColor: '#fff' }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { font: { size: 11 }, padding: 10 } }
        }
    }
});

function showCategoryChart(value) {
    const grid = document.getElementById('categoryChartGrid');
    if (!grid) return;
    grid.classList.toggle('is-single', value !== 'all');
    grid.querySelectorAll('[data-category]').forEach(card => {
        card.hidden = value !== 'all' && card.dataset.category !== value;
    });
    try { localStorage.setItem('rptCategoryChart', value); } catch (e) {}
}
document.addEventListener('DOMContentLoaded', () => {
    let saved = 'all';
    try { saved = localStorage.getItem('rptCategoryChart') || 'all'; } catch (e) {}
    const select = document.getElementById('categoryChartSelect');
    if (select && select.querySelector(`option[value="${saved}"]`)) {
        select.value = saved;
        showCategoryChart(saved);
    }
});
const categoryDemand = <?php echo json_encode($categoryDemand, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
[
    ['caskets', 'categoryCasketsChart'],
    ['rooms', 'categoryRoomsChart'],
    ['packages', 'categoryPackagesChart']
].forEach(([key, canvasId]) => {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const items = Array.isArray(categoryDemand[key]) ? categoryDemand[key] : [];
    const labels = Array.isArray(categoryDemand.labels) ? categoryDemand.labels : [];
    const palette = ['#b89a5b', '#3b82f6', '#1d9e75', '#8b5cf6', '#ef4444', '#0ea5e9', '#f97316', '#64748b'];
    const datasets = items.map((item, index) => {
        const seriesColor = palette[index % palette.length];
        return {
            label: String(item.name || 'Other'),
            data: Array.isArray(item.data) ? item.data.map(value => Number(value) || 0) : [],
            borderColor: seriesColor,
            backgroundColor: seriesColor + '22',
            tension: 0.3,
            fill: false,
            pointRadius: 3,
            borderWidth: 2
        };
    });
    canvas.parentElement.style.height = `${Math.max(220, labels.length * 42)}px`;

    new Chart(canvas, {
        type: 'line',
        data: {labels, datasets},
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {position: 'bottom', labels: {boxWidth: 10, font: {size: 10}, padding: 10}},
                tooltip: {mode: 'index', intersect: false, callbacks: {label: context => `${context.dataset.label}: ${context.parsed.y} availed`}}
            },
            scales: {
                x: {ticks: {color: '#77817d', autoSkip: true, maxRotation: 45}, grid: {color: 'rgba(128,128,128,0.08)'}},
                y: {beginAtZero: true, ticks: {precision: 0, stepSize: 1, color: '#77817d'}, grid: {color: 'rgba(128,128,128,0.12)'}}
            }
        }
    });
});

// Memorial Supply Consumption Trend Chart
const supplyUsageLabels = <?php echo json_encode(array_column($supplyUsageTrend, 'label')); ?>;
const supplyUsageData = <?php echo json_encode(array_column($supplyUsageTrend, 'used_units')); ?>;
const maxSupplyUsage = Math.max(0, ...supplyUsageData);
const supplyUsageCanvas = document.getElementById('supplyUsageChart');
if (supplyUsageCanvas) {
    new Chart(supplyUsageCanvas, {
        type: 'line',
        data: {
            labels: supplyUsageLabels,
            datasets: [{
                label: 'Consumed Units',
                data: supplyUsageData,
                borderColor: '#0ea5e9',
                backgroundColor: 'rgba(14,165,233,0.18)',
                tension: 0.35,
                fill: true,
                pointRadius: supplyUsageData.map(value => value > 0 && value === maxSupplyUsage ? 6 : 3),
                pointBackgroundColor: supplyUsageData.map(value => value > 0 && value === maxSupplyUsage ? '#d2a84f' : '#0ea5e9'),
                pointBorderColor: supplyUsageData.map(value => value > 0 && value === maxSupplyUsage ? '#9a7430' : '#0ea5e9'),
                pointBorderWidth: supplyUsageData.map(value => value > 0 && value === maxSupplyUsage ? 2 : 1),
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                x: { grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#888', font: { size: 11 } } },
                y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#888', font: { size: 11 }, precision: 0 } }
            }
        }
    });
}
</script>

<style>
/* ── Constrain everything inside dashboard-container ── */
.dashboard-container {
    max-width: 100%;
    overflow-x: hidden;
}

/* ── Filter card ── */
.rpt-filter-card {
    background: #fff;
    border-radius: 10px;
    padding: 14px 18px;
    box-shadow: 0 1px 6px rgba(0,0,0,0.06);
    margin-bottom: 18px;
    display: flex;
    align-items: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    justify-content: space-between;
}

/* ── IV / DV card ── */
.rpt-ivdv-card {
    background: #fff;
    border-radius: 10px;
    padding: 16px 18px;
    box-shadow: 0 1px 6px rgba(0,0,0,0.06);
    margin-bottom: 16px;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.rpt-ivdv-col {
    min-width: 0;
}
.rpt-ivdv-title {
    font-size: 0.86rem;
    font-weight: 800;
    color: #1a2535;
    margin-bottom: 8px;
}
.rpt-ivdv-col p {
    margin: 0;
    font-size: 0.8rem;
    line-height: 1.55;
    color: #4b5563;
}
.rpt-ivdv-meta {
    margin-top: 8px;
    font-size: 0.75rem;
    color: #0f172a;
    font-weight: 600;
}

/* ── Section title ── */
.rpt-section-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.95rem;
    font-weight: 800;
    color: #1a2535;
    margin: 20px 0 12px;
    padding-bottom: 8px;
    border-bottom: 2px solid #f0f0f0;
}

/* ── KPI grid — responsive, no overflow ── */
.rpt-kpi-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 16px;
    width: 100%;
    box-sizing: border-box;
}
.rpt-kpi-grid-3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}
.rpt-kpi-grid-4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}
.rpt-kpi {
    background: #fff;
    border-radius: 10px;
    padding: 13px 14px;
    box-shadow: 0 1px 6px rgba(0,0,0,0.06);
    min-width: 0;
    box-sizing: border-box;
}
.rpt-kpi-lbl { font-size: 0.70rem; color: #888; margin-bottom: 3px; line-height: 1.3; }
.rpt-kpi-val { font-size: 1.5rem; font-weight: 800; color: #1a2535; line-height: 1.1; }
.rpt-kpi-sub { font-size: 0.68rem; margin-top: 3px; line-height: 1.3; }
.rpt-kpi-sub.positive { color: #22c55e; }
.rpt-kpi-sub.negative { color: #ef4444; }
.rpt-kpi-sub.neutral  { color: #888; }

.rpt-formula-box {
    background: #f7faf8;
    border: 1px solid #dfe9e3;
    border-left: 4px solid var(--color-primary);
    border-radius: 10px;
    padding: 10px 12px;
    margin-top: 12px;
    color: #1f2937;
    font-size: 0.8rem;
    line-height: 1.5;
}
.rpt-breakdown {
    margin-top: 10px;
    color: #475569;
    font-size: 0.76rem;
    line-height: 1.6;
    display: grid;
    gap: 4px;
}
.rpt-mini-table {
    overflow-x: auto;
    margin-top: 10px;
}
.rpt-mini-table table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.82rem;
}
.rpt-mini-table th,
.rpt-mini-table td {
    padding: 8px 10px;
    border-bottom: 1px solid #edf0f4;
    text-align: left;
}
.rpt-mini-table th {
    background: #f8fafc;
    color: #607089;
    font-size: 0.7rem;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

/* ── Two column layout ── */
.rpt-two-col {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 14px;
    width: 100%;
    box-sizing: border-box;
}

/* ── Cards ── */
.rpt-card {
    background: #fff;
    border-radius: 10px;
    padding: 16px 18px;
    box-shadow: 0 1px 6px rgba(0,0,0,0.06);
    min-width: 0;
    box-sizing: border-box;
    overflow: hidden;
}
.rpt-card-title {
    font-size: 0.85rem;
    font-weight: 700;
    color: #1a2535;
    margin-bottom: 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid #f0f0f0;
}

/* ── Progress bars ── */
.rpt-bar-row { margin-bottom: 10px; }
.rpt-bar-label {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.78rem;
    color: #1a2535;
    margin-bottom: 3px;
    gap: 8px;
    min-width: 0;
}
.rpt-bar-label > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rpt-bar-track {
    height: 6px;
    background: #f0f0f0;
    border-radius: 4px;
    overflow: hidden;
    width: 100%;
}
.rpt-bar-fill { height: 100%; border-radius: 4px; transition: width 0.4s; }

/* ── Table ── */
.rpt-table-wrap { overflow-x: auto; width: 100%; }
.rpt-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.82rem;
    min-width: 0;
}
.rpt-table th {
    text-align: left;
    padding: 7px 10px;
    font-size: 0.72rem;
    font-weight: 700;
    color: #888;
    border-bottom: 1px solid #eee;
    background: #fafafa;
    white-space: nowrap;
}
.rpt-table td {
    padding: 9px 10px;
    border-bottom: 1px solid #f3f4f6;
    color: #333;
    vertical-align: middle;
}
.rpt-table tr:last-child td { border-bottom: none; }
.rpt-table tr:hover td { background: #fafbff; }
.rpt-rank {
    display: inline-flex;
    width: 20px; height: 20px;
    border-radius: 50%;
    background: #f3f4f6;
    color: #555;
    font-size: 0.72rem;
    font-weight: 700;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.rpt-svc-name { font-weight: 600; color: #1a2535; }

/* ── Alert rows ── */
.rpt-alert-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    border-bottom: 1px solid #f3f4f6;
}
.rpt-alert-row:last-child { border-bottom: none; }
.rpt-alert-row > div:first-child { min-width: 0; overflow: hidden; }
.rpt-alert-row .rpt-alert-name {
    font-size: 0.83rem;
    font-weight: 600;
    color: #1a2535;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.rpt-alert-row .rpt-alert-meta {
    font-size: 0.72rem;
    color: #888;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* ── Qty badge ── */
.rpt-qty-badge {
    display: inline-block;
    padding: 2px 9px;
    border-radius: 20px;
    background: #dbeafe;
    color: #1d4ed8;
    font-size: 0.72rem;
    font-weight: 700;
    white-space: nowrap;
}

/* ── Chart height constraints ── */
#monthlyResChart, #supplyUsageChart { max-height: 220px; }
#statusDonut { max-height: 160px; }

/* ── Analytics page finish ── */
.dashboard-container {
    padding-bottom: 28px;
}
.rpt-filter-card,
.rpt-ivdv-card,
.rpt-kpi,
.rpt-card {
    border: 1px solid #e2e8e2;
    border-radius: 8px;
    box-shadow: 0 4px 14px rgba(16, 40, 36, 0.055);
}
.rpt-filter-card {
    padding: 16px 18px;
    background: #fff;
    gap: 14px 20px;
}
.rpt-section-title {
    color: var(--color-primary);
    gap: 10px;
    margin-top: 26px;
    padding: 0 0 9px;
    border-bottom: 1px solid #d5ded7;
    font-size: 0.88rem;
    letter-spacing: 0.055em;
    text-transform: uppercase;
}
.rpt-section-title svg {
    color: #a47e39;
}
.rpt-kpi-grid,
.rpt-two-col {
    gap: 12px;
}
.rpt-kpi {
    position: relative;
    padding: 16px;
    background: linear-gradient(180deg, #fff 0%, #fcfdfb 100%);
}
.rpt-kpi::before {
    content: "";
    position: absolute;
    inset: 0 auto 0 0;
    width: 3px;
    border-radius: 8px 0 0 8px;
    background: #b89a5b;
}
.rpt-kpi-lbl {
    color: #61716a;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.045em;
    text-transform: uppercase;
}
.rpt-kpi-val {
    margin-top: 5px;
    color: var(--color-primary);
    font-size: 1.65rem;
    font-variant-numeric: tabular-nums;
}
.rpt-kpi-sub {
    margin-top: 6px;
    color: #75817b;
    font-size: 0.7rem;
}
.rpt-kpi-sub.positive { color: #39745e; }
.rpt-kpi-sub.negative { color: #a75a4b; }
.rpt-kpi-sub.neutral { color: #75817b; }
.rpt-card {
    padding: 18px 20px;
    background: #fff;
}
.rpt-card-title {
    color: var(--color-primary);
    font-size: 0.82rem;
    font-weight: 750;
    letter-spacing: 0.015em;
    border-bottom-color: #e7ece7;
}
.rpt-formula-box {
    border-color: #dce6de;
    border-left-color: #b08d4e;
    border-radius: 6px;
    background: #f6f8f5;
    color: #43564f;
}
.rpt-breakdown {
    color: #68766f;
}
.rpt-breakdown strong {
    color: #29433a;
}
.rpt-mini-table th {
    background: #f4f7f3;
    color: #61716a;
    letter-spacing: 0.055em;
}
.rpt-mini-table td {
    color: #344740;
}
.rpt-mini-table tbody tr:hover td,
.rpt-table tr:hover td {
    background: #f7f9f6;
}
.rpt-table th {
    color: #61716a;
    background: #f4f7f3;
}
.rpt-table td {
    color: #344740;
}
.rpt-table tr:last-child td { border-bottom: 0; }
.rpt-bar-track {
    background: #e9eeea;
}
.rpt-rank {
    background: #edf2ed;
    color: #29433a;
}
.rpt-qty-badge {
    background: #edf2ed;
    color: #29433a;
}
.rpt-category-note {
    margin: 10px 0 14px;
    color: #68766f;
    font-size: 0.78rem;
}
.rpt-category-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}
.rpt-category-grid.is-single { grid-template-columns: minmax(0, 1fr); }
.rpt-category-grid .rpt-card[hidden] { display: none; }
.rpt-section-title-split { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.rpt-category-picker { display: inline-flex; align-items: center; gap: 8px; font-size: .78rem; font-weight: 600; letter-spacing: normal; text-transform: none; color: #6B7280; }
.rpt-category-picker select { width: auto; min-width: 180px; height: 36px; padding: 0 10px; font-size: .82rem; }
.rpt-category-chart {
    position: relative;
    width: 100%;
    min-height: 190px;
}
.rpt-insight-highlight {
    margin: 8px 0 4px;
    padding: 8px 10px;
    border-radius: 8px;
    background: #f5f7f4;
    color: #68766f;
    font-size: 0.76rem;
}
.rpt-insight-highlight strong {
    color: var(--color-primary);
}
.rpt-top-row td {
    background: #fff8e7 !important;
    color: #614a1d;
}
.rpt-top-row td:first-child {
    border-left: 3px solid #d2a84f;
}
.rpt-subsection-title {
    margin-top: 18px;
    margin-bottom: 10px;
    font-size: 0.78rem;
}
.rpt-item-type-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}
.rpt-item-type-card {
    padding: 14px 16px;
}
.rpt-item-type-card .rpt-card-title {
    margin-bottom: 8px;
}
.rpt-item-type-count {
    color: var(--color-primary);
    font-size: 1.25rem;
    font-weight: 750;
}
.rpt-room-performance {
    margin-top: 12px;
}
.rpt-room-insight-note {
    margin: 10px 0;
    color: #68766f;
    font-size: 0.76rem;
    line-height: 1.5;
}
.rpt-muted { color: #9AA1A9; font-weight: 500; font-size: .85em; }
#serviceDemandSection[hidden],
#reservationReportSection[hidden],
#inventoryReportSection[hidden],
#billingReportSection[hidden] {
    display: none !important;
}
@media (max-width: 980px) {
    .rpt-kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .rpt-kpi-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .rpt-item-type-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 680px) {
    .rpt-category-grid { grid-template-columns: minmax(0, 1fr); }
    .rpt-item-type-grid { grid-template-columns: minmax(0, 1fr); }
    .rpt-kpi-grid,
    .rpt-kpi-grid-3,
    .rpt-kpi-grid-4,
    .rpt-two-col,
    .rpt-ivdv-card {
        grid-template-columns: minmax(0, 1fr);
    }
    .rpt-card {
        padding: 15px;
    }
    .rpt-mini-table table {
        min-width: 440px;
    }
}
/* ── Redesign: banner, filter bar, stat cards, charts, tables (theme: #1b2f2a / #d6b46d / #f5f2ec) ── */
.main-content:has(.rpt-page) { background: #f5f2ec; }
.rpt-page { --rpt-green: #1b2f2a; --rpt-gold: #d6b46d; --rpt-border: #e7e2d8; --rpt-muted: #6e7a74; }

.rpt-banner {
    display: flex; align-items: center; justify-content: space-between; gap: 16px 24px; flex-wrap: wrap;
    margin-bottom: 16px; padding: 22px 26px;
    background: var(--rpt-green); border-left: 4px solid var(--rpt-gold); border-radius: 12px;
}
.rpt-banner-text { min-width: 0; }
.rpt-banner-eyebrow { color: var(--rpt-gold); font-size: 12px; font-weight: 600; letter-spacing: .04em; }
.rpt-banner .rpt-banner-title { margin: 2px 0 4px; color: #fff; font-size: 27px; font-weight: 700; line-height: 1.2; }
.rpt-banner-sub { margin: 0; color: #cfd8d3; font-size: 14px; }
.rpt-print-range { display: none; }
.rpt-banner-actions { display: flex; gap: 10px; flex-wrap: wrap; }

.rpt-btn {
    display: inline-flex; align-items: center; justify-content: center; height: 38px; padding: 0 18px;
    border: 1px solid transparent; border-radius: 999px; font: inherit; font-size: 14px; font-weight: 600;
    cursor: pointer; white-space: nowrap; transition: background .15s, color .15s;
}
.rpt-btn:focus-visible { outline: 3px solid rgba(214, 180, 109, .45); outline-offset: 2px; }
.rpt-btn-outline { background: transparent; border-color: var(--rpt-gold); color: var(--rpt-gold); }
.rpt-btn-outline:hover { background: rgba(214, 180, 109, .14); }
.rpt-btn-gold { background: var(--rpt-gold); color: var(--rpt-green); }
.rpt-btn-gold:hover { background: #e2c487; }
.rpt-btn-primary { background: var(--rpt-green); color: #fff; }
.rpt-btn-primary:hover { background: #26413a; }

.rpt-page .rpt-filter-card {
    display: block; margin-bottom: 18px; padding: 12px 14px;
    background: #fff; border: 1px solid var(--rpt-border); border-radius: 12px; box-shadow: none;
}
.rpt-filter-bar { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; }
.rpt-seg { display: inline-flex; padding: 3px; border-radius: 999px; background: #f1eee7; }
.rpt-seg button {
    height: 32px; padding: 0 14px; border: 0; border-radius: 999px; background: transparent;
    color: #4a5a53; font: inherit; font-size: 13px; font-weight: 500; cursor: pointer;
}
.rpt-seg button[aria-pressed="true"] { background: #fff; color: var(--rpt-green); font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.08); }
.rpt-seg button:focus-visible { outline: 2px solid var(--rpt-gold); outline-offset: 1px; }
.rpt-range-chip {
    display: inline-flex; align-items: center; height: 32px; padding: 0 12px; border-radius: 999px;
    background: #faf9f6; border: 1px solid var(--rpt-border); color: var(--rpt-green); font-size: 13px; font-weight: 500;
}
.rpt-range-chip[hidden], .rpt-custom-dates[hidden] { display: none; }
.rpt-custom-dates { display: flex; gap: 8px; flex-wrap: wrap; }
.rpt-chip-field {
    display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 4px 0 12px;
    border: 1px solid var(--rpt-border); border-radius: 999px; background: #faf9f6; margin: 0;
}
.rpt-chip-field > span { color: var(--rpt-muted); font-size: 12px; font-weight: 500; }
.rpt-chip-field select, .rpt-chip-field input {
    height: 30px; padding: 0 8px; border: 0; border-radius: 999px; background: transparent;
    color: var(--rpt-green); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer;
}
.rpt-chip-field:focus-within { border-color: var(--rpt-gold); }
.rpt-chip-field select:focus, .rpt-chip-field input:focus { outline: none; }
.rpt-apply { margin-left: auto; }

.rpt-page .rpt-section-title { text-transform: none; letter-spacing: 0; font-size: 1rem; font-weight: 700; color: var(--rpt-green); border-bottom-color: var(--rpt-border); }
.rpt-page .rpt-kpi, .rpt-page .rpt-card { border: 1px solid var(--rpt-border); border-radius: 12px; box-shadow: none; background: #fff; }
.rpt-page .rpt-kpi { padding: 16px 18px; }
.rpt-page .rpt-kpi::before { display: none; }
.rpt-page .rpt-kpi-lbl { display: flex; align-items: center; gap: 6px; color: var(--rpt-muted); font-size: 13px; font-weight: 500; letter-spacing: 0; text-transform: none; }
.rpt-page .rpt-kpi-val { margin-top: 6px; color: var(--rpt-green); font-size: 28px; font-weight: 600; line-height: 1.15; overflow-wrap: anywhere; }
.rpt-page .rpt-kpi-sub { margin-top: 4px; font-size: 12px; }
.rpt-page .rpt-card-title { color: var(--rpt-green); font-size: 15px; font-weight: 600; letter-spacing: 0; border-bottom-color: #efece5; }
.rpt-info {
    display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;
    color: #9aa59f; font-size: 13px; line-height: 1; cursor: help; border-radius: 50%;
}
.rpt-info:hover, .rpt-info:focus-visible { color: var(--rpt-green); outline: none; }
.rpt-disclaimer { display: flex; align-items: center; gap: 6px; margin: -4px 0 16px; color: var(--rpt-muted); font-size: 13px; }

.rpt-charts-row { margin-bottom: 12px; }
.rpt-demand-chart { position: relative; height: 240px; }
.rpt-empty-line { margin: 24px 0; text-align: center; color: #9aa59f; font-size: 13px; }
.rpt-page .rpt-bar-track { height: 8px; background: #efece5; border-radius: 999px; }
.rpt-page .rpt-bar-fill { border-radius: 999px; }

.rpt-clean-table { min-width: 460px; }
.rpt-page .rpt-clean-table th { background: transparent; color: var(--rpt-muted); font-size: 12px; font-weight: 500; border-bottom: 1px solid var(--rpt-border); }
.rpt-page .rpt-clean-table td { border-bottom: 1px solid #f1eee7; color: #2f3d37; }
.rpt-clean-table .rpt-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.rpt-clean-table td.is-zero { color: #b9c0bc; }
.rpt-page .rpt-clean-table tr.rpt-busiest td { background: #fbf4e4; }
.rpt-clean-table .rpt-bar-col { width: 30%; min-width: 90px; }
.rpt-page .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

@media (max-width: 680px) {
    .rpt-banner { padding: 18px; }
    .rpt-banner .rpt-banner-title { font-size: 24px; }
    .rpt-banner-actions, .rpt-banner-actions .rpt-btn { width: 100%; }
    .rpt-banner-actions .rpt-btn { flex: 1; }
    .rpt-seg { width: 100%; }
    .rpt-seg button { flex: 1; }
    .rpt-chip-field { flex: 1 1 100%; }
    .rpt-chip-field select, .rpt-chip-field input { flex: 1; min-width: 0; }
    .rpt-apply { width: 100%; margin-left: 0; }
}

@media print {
    .sidebar,
    .top-header,
    .rpt-filter-card,
    .rpt-banner-actions,
    .rpt-banner-sub,
    .rpt-info,
    .menu-toggle,
    .notif-bell-wrap {
        display: none !important;
    }
    body, .main-content, .main-content:has(.rpt-page) { background: #fff !important; }
    .dashboard-layout,
    .dashboard-container,
    .page-content {
        display: block !important;
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
        box-shadow: none !important;
    }
    .rpt-banner { display: block; padding: 0 0 10px; margin-bottom: 14px; background: none; border: 0; border-bottom: 2px solid var(--rpt-gold); border-radius: 0; }
    .rpt-banner-eyebrow { color: #7a6331; }
    .rpt-banner .rpt-banner-title { color: #111; font-size: 22px; }
    .rpt-print-range { display: block; margin: 0; color: #444; font-size: 13px; }
    .rpt-page .rpt-kpi, .rpt-page .rpt-card { border-color: #ddd; break-inside: avoid; box-shadow: none !important; }
    .rpt-table-wrap { overflow: visible; }
    .rpt-page .rpt-clean-table tr.rpt-busiest td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>