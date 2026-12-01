<?php
// Fixed, read-only lookups the AI assistant may call. The model only picks a tool
// name and arguments; every query here is written by us and uses prepared statements.
// Nothing in this file writes to the database.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/DeceasedRegistry.php';

const ASSISTANT_ROW_CAP = 50;

function assistantToolDefinitions() {
    $noArgs = ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false];
    return [
        [
            'name' => 'list_packages',
            'description' => 'List funeral service packages with price, category, inclusions and whether each is active (available). Use for questions about packages, prices or what a package includes.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'active_only' => ['type' => 'boolean', 'description' => 'true = only active/available packages. Default true.'],
                ],
                'additionalProperties' => false,
            ],
        ],
        [
            'name' => 'count_packages',
            'description' => 'Count service packages: total, active (available) and inactive.',
            'input_schema' => $noArgs,
        ],
        [
            'name' => 'list_chapels',
            'description' => 'List chapels/viewing rooms with their status on a date (available, reserved, occupied, extended) and who is using them. Defaults to today.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'date' => ['type' => 'string', 'description' => 'Date to check, YYYY-MM-DD. Omit for today.'],
                ],
                'additionalProperties' => false,
            ],
        ],
        [
            'name' => 'find_deceased',
            'description' => 'Find deceased registry records by name (any part of first/middle/last name). Returns basic details, service, chapel, interment/burial, payment, equipment and the checklist of steps with what is still missing.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string', 'description' => 'Name or part of the name of the deceased.'],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
        ],
        [
            'name' => 'list_with_balance',
            'description' => 'List billing accounts that still have an unpaid balance, with total, paid and balance per account and the overall balance.',
            'input_schema' => $noArgs,
        ],
        [
            'name' => 'list_needs_action',
            'description' => 'List deceased records whose checklist is not complete, with the next step to do for each.',
            'input_schema' => $noArgs,
        ],
        [
            'name' => 'upcoming_schedule',
            'description' => 'Upcoming interments, burials, body pick-ups and equipment pick-ups from today through the next N days.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'days' => ['type' => 'integer', 'description' => 'How many days ahead, 1-60. Default 7.'],
                ],
                'additionalProperties' => false,
            ],
        ],
        [
            'name' => 'equipment_out',
            'description' => 'Equipment delivered to families/chapels that has not been retrieved yet, with pick-up schedule and whether it is overdue.',
            'input_schema' => $noArgs,
        ],
    ];
}

function runAssistantTool($name, array $input) {
    switch ($name) {
        case 'list_packages':     return assistantListPackages(!array_key_exists('active_only', $input) || !empty($input['active_only']));
        case 'count_packages':    return assistantCountPackages();
        case 'list_chapels':      return assistantListChapels($input['date'] ?? null);
        case 'find_deceased':     return assistantFindDeceased((string)($input['name'] ?? ''));
        case 'list_with_balance': return assistantListWithBalance();
        case 'list_needs_action': return assistantListNeedsAction();
        case 'upcoming_schedule': return assistantUpcomingSchedule((int)($input['days'] ?? 7));
        case 'equipment_out':     return assistantEquipmentOut();
    }
    throw new InvalidArgumentException('Unknown tool: ' . $name);
}

function assistantDb() {
    return Database::getInstance()->getConnection();
}

function assistantCapped(array $rows) {
    return [
        'rows' => array_slice($rows, 0, ASSISTANT_ROW_CAP),
        'total_matches' => count($rows),
        'truncated' => count($rows) > ASSISTANT_ROW_CAP,
    ];
}

// One registry load per request; each record already carries computeProgress().
function assistantRegistryRecords() {
    static $records = null;
    if ($records === null) {
        $records = (new DeceasedRegistry())->getAll();
    }
    return $records;
}

function assistantListPackages($activeOnly) {
    $db = assistantDb();
    $sql = "SELECT id, name, code, category, description, base_price, is_active FROM service_packages"
         . ($activeOnly ? " WHERE is_active = 1" : "") . " ORDER BY base_price ASC, name ASC LIMIT " . ASSISTANT_ROW_CAP;
    $packages = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    if (!$packages) return ['packages' => [], 'active_only' => $activeOnly];

    $ids = array_map('intval', array_column($packages, 'id'));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $inclusions = [];
    $stmt = $db->prepare("SELECT ps.package_id, s.name FROM package_services ps JOIN services s ON s.id = ps.service_id WHERE ps.package_id IN ($in) ORDER BY s.display_order, s.name");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $inclusions[(int)$row['package_id']][] = $row['name'];
    try {
        $stmt = $db->prepare("SELECT package_id, item_name, quantity, unit FROM package_custom_items WHERE package_id IN ($in) ORDER BY id");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $qty = (float)$row['quantity'] > 1 ? rtrim(rtrim((string)$row['quantity'], '0'), '.') . ' ' . trim((string)$row['unit']) . ' ' : '';
            $inclusions[(int)$row['package_id']][] = trim($qty . $row['item_name']);
        }
    } catch (Throwable $e) {
        error_log('Assistant package items: ' . $e->getMessage());
    }

    return [
        'active_only' => $activeOnly,
        'packages' => array_map(static function ($p) use ($inclusions) {
            return [
                'name' => $p['name'],
                'code' => $p['code'],
                'category' => $p['category'],
                'price' => round((float)$p['base_price'], 2),
                'available' => (int)$p['is_active'] === 1,
                'description' => mb_substr((string)$p['description'], 0, 300),
                'inclusions' => $inclusions[(int)$p['id']] ?? [],
            ];
        }, $packages),
    ];
}

function assistantCountPackages() {
    $row = assistantDb()->query("
        SELECT COUNT(*) AS total, COALESCE(SUM(is_active = 1), 0) AS active FROM service_packages
    ")->fetch(PDO::FETCH_ASSOC);
    return ['total' => (int)$row['total'], 'active' => (int)$row['active'], 'inactive' => (int)$row['total'] - (int)$row['active']];
}

// Same occupancy rules as api/dashboard_metrics.php, extended to any date:
// a stay covers check-in (or scheduled) date + chapel_days - 1; a checked-in room
// that was not checked out still counts as occupied today.
function assistantListChapels($date) {
    $today = new DateTimeImmutable('today');
    $day = $today;
    if ($date) {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$date);
        if (!$parsed) return ['error' => 'Invalid date. Use YYYY-MM-DD.'];
        $day = $parsed;
    }
    $db = assistantDb();
    $chapels = $db->query("SELECT id, name, capacity FROM chapels WHERE LOWER(room_status) = 'active' AND room_type = 'chapel' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $stays = $db->query("
        SELECT s.chapel_id, s.date, s.time_in, s.is_extended, s.client_name,
               r.deceased_name, r.family_name,
               (SELECT GREATEST(COALESCE(NULLIF(dr.chapel_days, 0), NULLIF(dr.room_days, 0), 1), 1)
                  FROM deceased_registry dr WHERE dr.reservation_id = r.id ORDER BY dr.id DESC LIMIT 1) AS stay_days
        FROM schedules s
        LEFT JOIN reservations r ON r.id = s.reservation_id
        WHERE s.chapel_id IS NOT NULL
          AND s.status IN ('pending', 'confirmed')
          AND COALESCE(s.scheduled_end, DATE_ADD(s.date, INTERVAL 1 DAY)) > NOW()
          AND (r.status IS NULL OR LOWER(r.status) NOT IN ('cancelled', 'completed'))
    ")->fetchAll(PDO::FETCH_ASSOC);

    $byChapel = [];
    foreach ($stays as $s) {
        $start = new DateTimeImmutable(substr((string)($s['time_in'] ?: $s['date']), 0, 10));
        $end = $start->modify('+' . (max(1, (int)$s['stay_days']) - 1) . ' days');
        $checkedIn = !empty($s['time_in']);
        $covers = ($day >= $start && $day <= $end) || ($checkedIn && $day == $today && $start <= $today);
        if (!$covers) continue;
        $byChapel[(int)$s['chapel_id']] = [
            'status' => $checkedIn ? (!empty($s['is_extended']) ? 'extended' : 'occupied') : 'reserved',
            'occupant' => trim((string)($s['deceased_name'] ?: $s['family_name'] ?: $s['client_name'])),
            'stay_end' => $end->format('Y-m-d'),
        ];
    }

    $rows = [];
    foreach ($chapels as $c) {
        $stay = $byChapel[(int)$c['id']] ?? null;
        $rows[] = [
            'name' => $c['name'],
            'capacity' => $c['capacity'] !== null ? (int)$c['capacity'] : null,
            'status' => $stay['status'] ?? 'available',
            'occupant' => $stay['occupant'] ?? null,
            'stay_end' => $stay['stay_end'] ?? null,
        ];
    }
    return [
        'date' => $day->format('Y-m-d'),
        'available_count' => count(array_filter($rows, static function ($r) { return $r['status'] === 'available'; })),
        'chapels' => $rows,
    ];
}

function assistantRecordSummary(array $r) {
    $p = $r['progress'];
    $isChapelOnly = ($r['registration_type'] ?? '') === 'chapel_only';
    return [
        'name' => $r['full_name'],
        'registration' => $isChapelOnly ? 'Chapel only' : 'Full service',
        'date_of_death' => $r['date_of_death'] ?? null,
        'age' => $r['age'] ?? null,
        'package' => $r['service_package_name'] ?? null,
        'chapel' => $r['chapel_name'] ?? null,
        'interment' => $isChapelOnly
            ? ['datetime' => $r['burial_datetime'] ?? null, 'place' => $r['burial_place'] ?? null]
            : ['date' => $r['interment_date'] ?? null, 'time' => $r['interment_time'] ?? null, 'place' => $r['interment_location'] ?? null],
        'informant' => $r['reservation_family_name'] ?? ($r['informant_name'] ?? null),
        'progress' => $p['done_count'] . ' of ' . $p['total'] . ' steps done',
        'next_step' => $p['next_step'] ? $p['next_step']['label'] . ' — ' . $p['next_step']['detail'] : null,
        'incomplete_steps' => array_values(array_map(static function ($s) {
            return array_filter([
                'step' => $s['label'],
                'detail' => $s['detail'],
                'missing_documents' => $s['missing'] ?? null,
            ]);
        }, array_filter($p['steps'], static function ($s) { return !$s['done']; }))),
        'payment' => $p['payment'],
        'equipment_still_out' => $p['equipment']['out'] ?? 0,
    ];
}

function assistantFindDeceased($name) {
    $tokens = preg_split('/\s+/', mb_strtolower(trim($name)), -1, PREG_SPLIT_NO_EMPTY);
    if (!$tokens) return ['error' => 'Please give a name to search.'];
    $matches = array_values(array_filter(assistantRegistryRecords(), static function ($r) use ($tokens) {
        $haystack = mb_strtolower((string)$r['full_name']);
        foreach ($tokens as $t) if (mb_strpos($haystack, $t) === false) return false;
        return true;
    }));
    return [
        'query' => $name,
        'match_count' => count($matches),
        // Full detail is bulky, so only the first few; ask for a more specific name if there are more.
        'records' => array_map('assistantRecordSummary', array_slice($matches, 0, 5)),
    ];
}

function assistantListWithBalance() {
    $rows = assistantDb()->query("
        SELECT bt.id, bt.total_amount - bt.discount_amount AS total, bt.amount_paid, bt.balance, bt.payor_name,
               TRIM(CONCAT_WS(' ', dr.first_name, dr.middle_name, dr.last_name, dr.suffix)) AS registry_name,
               r.deceased_name, r.family_name
        FROM billing_transactions bt
        LEFT JOIN deceased_registry dr ON dr.id = bt.deceased_registry_id
        LEFT JOIN reservations r ON r.id = bt.reservation_id
        WHERE bt.balance > 0.009
        ORDER BY bt.balance DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $out = array_map(static function ($r) {
        $name = trim(preg_replace('/\s+/', ' ', (string)$r['registry_name']));
        return [
            'deceased' => $name !== '' ? $name : ($r['deceased_name'] ?: null),
            'payor' => $r['payor_name'] ?: $r['family_name'] ?: null,
            'total' => round((float)$r['total'], 2),
            'paid' => round((float)$r['amount_paid'], 2),
            'balance' => round((float)$r['balance'], 2),
        ];
    }, $rows);
    return [
        'account_count' => count($out),
        'total_balance' => round(array_sum(array_column($out, 'balance')), 2),
    ] + assistantCapped($out);
}

function assistantListNeedsAction() {
    $out = [];
    foreach (assistantRegistryRecords() as $r) {
        $next = $r['progress']['next_step'];
        if (!$next) continue;
        $out[] = [
            'name' => $r['full_name'],
            'progress' => $r['progress']['done_count'] . '/' . $r['progress']['total'],
            'next_step' => $next['label'],
            'detail' => $next['detail'],
            'overdue' => !empty($next['overdue']),
        ];
    }
    return assistantCapped($out);
}

function assistantUpcomingSchedule($days) {
    $days = max(1, min(60, $days ?: 7));
    $from = new DateTimeImmutable('today');
    $to = $from->modify('+' . $days . ' days')->setTime(23, 59, 59);
    $inRange = static function ($value) use ($from, $to) {
        if (!$value) return false;
        $ts = strtotime((string)$value);
        return $ts !== false && $ts >= $from->getTimestamp() && $ts <= $to->getTimestamp();
    };

    $events = [];
    foreach (assistantRegistryRecords() as $r) {
        if (($r['registration_type'] ?? '') === 'chapel_only') {
            if ($inRange($r['burial_datetime'] ?? null)) {
                $events[] = ['when' => $r['burial_datetime'], 'type' => 'Burial', 'name' => $r['full_name'], 'place' => $r['burial_place'] ?? null];
            }
        } elseif ($inRange($r['interment_date'] ?? null)) {
            $events[] = ['when' => trim($r['interment_date'] . ' ' . ($r['interment_time'] ?? '')), 'type' => 'Interment', 'name' => $r['full_name'], 'place' => $r['interment_location'] ?? null];
        }
        $pickupAt = $r['progress']['equipment']['items'][0]['pickup_scheduled_at'] ?? null;
        if (!empty($r['progress']['equipment']['out']) && $inRange($pickupAt)) {
            $events[] = ['when' => $pickupAt, 'type' => 'Equipment pick-up', 'name' => $r['full_name'], 'place' => null];
        }
    }

    $stmt = assistantDb()->prepare("
        SELECT reservation_date, reservation_time, deceased_name, family_name, pickup_location
        FROM reservations
        WHERE reservation_date BETWEEN ? AND ?
          AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'completed')
    ");
    $stmt->execute([$from->format('Y-m-d'), $to->format('Y-m-d')]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $events[] = [
            'when' => trim($r['reservation_date'] . ' ' . ($r['reservation_time'] ?? '')),
            'type' => 'Body pick-up',
            'name' => $r['deceased_name'] ?: $r['family_name'],
            'place' => $r['pickup_location'] ?: null,
        ];
    }

    usort($events, static function ($a, $b) { return strcmp($a['when'], $b['when']); });
    return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')] + assistantCapped($events);
}

function assistantEquipmentOut() {
    $out = [];
    foreach (assistantRegistryRecords() as $r) {
        $equipment = $r['progress']['equipment'];
        if (empty($equipment['out'])) continue;
        $overdue = false;
        foreach ($r['progress']['steps'] as $s) {
            if ($s['key'] === 'equipment_retrieved') $overdue = !empty($s['overdue']);
        }
        foreach ($equipment['items'] as $item) {
            if ($item['status'] !== 'delivered') continue;
            $out[] = [
                'deceased' => $r['full_name'],
                'item' => $item['name'],
                'quantity' => $item['quantity'],
                'delivered_at' => $item['delivered_at'],
                'pickup_scheduled_at' => $item['pickup_scheduled_at'],
                'overdue' => $overdue,
            ];
        }
    }
    return assistantCapped($out);
}
