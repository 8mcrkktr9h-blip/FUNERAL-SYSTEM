<?php
require_once __DIR__ . '/../classes/ChapelTime.php';
/**
 * Chapel availability map (Scheduling): room identity colors, status sorting, legend and cards.
 * Rendered by pages/scheduling.php and re-rendered by api/chapel_monitor.php every 15 seconds,
 * so the cards always come from the same markup and the same Chapel::buildCard() status.
 */

const CHAPEL_CARD_ORDER = ['occupied' => 0, 'reserved' => 1, 'booked_later' => 2, 'available' => 3];
const CHAPEL_LEGEND = ['available' => 'Available', 'reserved' => 'Reserved', 'occupied' => 'Occupied'];

/** Calendar room classes/colors: "Room A" green, "Room B" blue, the rest from a fixed palette. */
function chapelRoomPalette(array $chapelList) {
    $extraPalette = ['#8b5cf6', '#db8b14', '#d9468f', '#0f9d8a', '#64748b', '#a85536', '#5b7c2a', '#6366f1'];
    $hexMap = ['room-a' => '#3ca23c', 'room-b' => '#2878c7'];
    foreach ($extraPalette as $i => $hex) $hexMap['room-extra-' . ($i + 1)] = $hex;

    $roomAId = $roomBId = null;
    foreach ($chapelList as $room) {
        $name = strtolower((string)($room['name'] ?? ''));
        if ($roomAId === null && preg_match('/\b(room|chapel)\s*a\b/', $name)) $roomAId = (int)$room['id'];
        if ($roomBId === null && preg_match('/\b(room|chapel)\s*b\b/', $name)) $roomBId = (int)$room['id'];
    }
    if ($roomAId === null && !empty($chapelList[0])) $roomAId = (int)$chapelList[0]['id'];
    if ($roomBId === null) {
        foreach ($chapelList as $room) {
            if ((int)$room['id'] !== $roomAId) { $roomBId = (int)$room['id']; break; }
        }
    }

    $classes = $colors = $names = [];
    $extraIndex = 0;
    foreach ($chapelList as $room) {
        $id = (int)$room['id'];
        if ($id === $roomAId) $class = 'room-a';
        elseif ($id === $roomBId) $class = 'room-b';
        else $class = 'room-extra-' . (($extraIndex++ % count($extraPalette)) + 1);
        $classes[$id] = $class;
        $colors[$id] = $hexMap[$class];
        $names[$id] = $room['name'] ?? 'Room';
    }
    return ['classes' => $classes, 'colors' => $colors, 'names' => $names];
}

/** Occupied → Reserved → Booked later → Available; stable inside each group. */
function sortChapelCards(array $chapels) {
    $indexed = array_values($chapels);
    $keys = array_keys($indexed);
    usort($keys, static function ($a, $b) use ($indexed) {
        $ra = CHAPEL_CARD_ORDER[$indexed[$a]['card']['status'] ?? 'available'] ?? 3;
        $rb = CHAPEL_CARD_ORDER[$indexed[$b]['card']['status'] ?? 'available'] ?? 3;
        return $ra === $rb ? $a <=> $b : $ra <=> $rb;
    });
    return array_map(static function ($k) use ($indexed) { return $indexed[$k]; }, $keys);
}

function chapelCardCounts(array $chapels) {
    $counts = array_fill_keys(array_keys(CHAPEL_LEGEND), 0);
    foreach ($chapels as $ch) {
        $status = $ch['card']['status'] ?? 'available';
        $counts[$status === 'booked_later' ? 'available' : $status]++;
    }
    return $counts;
}

/** "4d 9h", "2h 5m", "12m". */
function chapelShortDuration($seconds) {
    $seconds = max(0, (int)$seconds);
    $d = intdiv($seconds, 86400);
    $h = intdiv($seconds % 86400, 3600);
    $m = intdiv($seconds % 3600, 60);
    if ($d) return $d . 'd ' . $h . 'h';
    if ($h) return $h . 'h ' . $m . 'm';
    return $m . 'm';
}

function chapelCardField($label, $value, $extraClass = '') {
    $empty = $value === null || $value === '';
    echo '<div class="chap-field"><span class="chap-field-label">' . htmlspecialchars($label) . '</span>'
        . '<span class="chap-field-value' . ($empty ? ' chap-empty' : '') . ($extraClass ? ' ' . $extraClass : '') . '">'
        . htmlspecialchars($empty ? '—' : $value) . '</span></div>';
}

/** Legend + sorted grid (chapels) + holding rooms, wrapped so the live refresh can swap the whole block. */
function renderChapelMap(array $chapels, array $roomColors) {
    $holdingRooms = array_values(array_filter($chapels, static function ($ch) { return !empty($ch['is_holding']); }));
    $chapels = array_values(array_filter($chapels, static function ($ch) { return empty($ch['is_holding']); }));
    $counts = chapelCardCounts($chapels);
    echo '<div class="chapel-map" id="chapelMap">';
    echo '<div class="chapel-legend" aria-label="Chapel status legend">';
    foreach (CHAPEL_LEGEND as $key => $label) {
        echo '<span class="chapel-legend-chip status-' . $key . '"><span class="chapel-legend-swatch" aria-hidden="true"></span>'
            . htmlspecialchars($label) . ' <strong>' . (int)$counts[$key] . '</strong></span>';
    }
    echo '</div><div class="chapel-map-grid">';
    foreach (sortChapelCards($chapels) as $ch) {
        renderChapelCard($ch, $roomColors[(int)$ch['id']] ?? '#8b5cf6');
    }
    echo '</div>';
    if ($holdingRooms) renderHoldingPanel($holdingRooms);
    echo '</div>';
}

/**
 * Holding rooms: who waits, for which chapel, the expected transfer and whether that time is FINAL
 * (the current wake's end is locked / their chapel is booked) or TENTATIVE (it can still be extended).
 * Buttons call holdingAction() in pages/scheduling.php.
 */
function renderHoldingPanel(array $holdingRooms) {
    echo '<div class="holding-panel" aria-label="Holding rooms"><div class="holding-panel-title">Holding rooms</div><div class="holding-grid">';
    foreach ($holdingRooms as $room) {
        $h = $room['holding'] ?? null;
        echo '<div class="holding-card' . ($h ? ' is-occupied' : '') . '" data-holding-room-id="' . (int)$room['id'] . '">';
        echo '<div class="holding-card-head"><span class="holding-room-name">' . htmlspecialchars($room['name']) . '</span>';
        echo '<span class="holding-state">' . ($h ? 'Occupied' : 'Free') . '</span></div>';
        if ($h) {
            $final = (int)($h['blocking_end_finalized'] ?? 0) === 1 || $h['status'] === 'confirmed';
            $transfer = $h['expected_transfer_at'] ? date('M j, g:i A', strtotime($h['expected_transfer_at'])) : '—';
            chapelCardField('Family', $h['family_name'] ?? null);
            chapelCardField('Deceased', $h['deceased_name'] ?? null);
            chapelCardField('Waiting for', ($h['preferred_chapel_id'] ? ($h['preferred_chapel_name'] ?? '') : 'Any chapel → ' . ($h['target_chapel_name'] ?? '')));
            chapelCardField('Reason', $h['reason'] === 'all_full' ? 'All chapels full' : 'Preferred chapel occupied');
            chapelCardField('In holding since', date('M j, g:i A', strtotime($h['hold_start'])));
            echo '<div class="chap-field"><span class="chap-field-label">Expected transfer</span><span class="chap-field-value">'
                . htmlspecialchars($transfer) . ' <span class="holding-badge ' . ($final ? 'is-final' : 'is-tentative') . '">'
                . ($final ? 'FINAL' : 'TENTATIVE') . '</span></span></div>';
            echo '<div class="holding-actions">';
            if ($h['status'] === 'confirmed') {
                echo '<button type="button" class="sched-time-btn sched-time-btn-in" onclick="holdingAction(' . (int)$h['id'] . ', \'transfer\')">Mark transferred</button>';
            }
            echo '<button type="button" class="sched-time-btn" onclick="holdingSwitch(' . (int)$h['id'] . ', ' . (int)$h['duration_minutes'] . ')">Switch to available chapel</button>';
            echo '<button type="button" class="sched-time-btn" onclick="holdingAction(' . (int)$h['id'] . ', \'cancel\')">Cancel hold</button>';
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</div></div>';
}

function renderChapelCard(array $ch, $roomColor) {
    $card = $ch['card'] ?? ['status' => 'available', 'label' => 'Available', 'note' => null, 'schedule' => null, 'next' => null];
    $status = $card['status'];
    $s = $card['schedule'];
    $now = time();
    $cap = (int)($ch['capacity'] ?? 0);
    $features = !empty($ch['features']) ? $ch['features'] : null;
    $badgeText = $card['label'] . (($status === 'reserved' && $card['note']) ? ' · ' . $card['note'] : '');
    ?>
    <div class="chapel-map-card status-<?php echo htmlspecialchars($status === 'booked_later' ? 'booked-later' : $status); ?>"
         data-chapel-id="<?php echo (int)$ch['id']; ?>"
         data-card-status="<?php echo htmlspecialchars($status); ?>"
         role="button" tabindex="0"
         aria-label="<?php echo htmlspecialchars($ch['name'] . ' details, ' . $badgeText, ENT_QUOTES); ?>">
        <svg class="chap-icon" width="26" height="26" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M12 2L2 7v2h2v11h4v-6h4v6h4V9h2V7L12 2zm0 2.4L20 9v1h-1v10h-3v-6H8v6H5V10H4V9l8-4.6z"/>
        </svg>
        <div class="chap-name">
            <span class="chap-room-dot" style="--room: <?php echo htmlspecialchars($roomColor, ENT_QUOTES); ?>" aria-hidden="true"></span>
            <?php echo htmlspecialchars($ch['name']); ?>
        </div>
        <?php /* Status badge removed by request; the status is still in the card's aria-label and color. */ ?>

        <?php if ($cap || $features): ?>
            <div class="chap-capacity"><?php echo $cap ? 'Capacity: ' . $cap : ''; ?><?php echo ($cap && $features) ? ' · ' : ''; ?><?php echo htmlspecialchars((string)$features); ?></div>
        <?php endif; ?>

        <?php if ($status === 'booked_later' && $card['next']):
            $n = $card['next']; ?>
            <div class="chap-next">Next: <?php echo htmlspecialchars(
                date('M j', strtotime($n['scheduled_start'])) . ' – ' . date('M j', strtotime($n['scheduled_end'] ?: $n['scheduled_start']))
                . ' · ' . ($n['family_name'] ?: 'Family')); ?></div>
        <?php endif; ?>

        <?php if ($s):
            $start = !empty($s['scheduled_start']) ? strtotime($s['scheduled_start']) : null;
            $end = !empty($s['scheduled_end']) ? strtotime($s['scheduled_end']) : null;
            $timeIn = !empty($s['time_in']) ? strtotime($s['time_in']) : null;
            $remaining = $end ? $end - $now : null;
            $overdue = $remaining !== null && $remaining < 0 && $timeIn;
            ?>
            <div class="chap-divider" aria-hidden="true"></div>
            <div class="chap-two-col">
                <div class="chap-col chap-col-left">
                    <?php chapelCardField('Family', $s['family_name'] ?? $s['client_name'] ?? null); ?>
                    <?php chapelCardField('Deceased', $s['deceased_name'] ?? null); ?>
                    <?php chapelCardField('Service package', $s['service_package'] ?? null); ?>
                    <?php chapelCardField('Registered by', $s['registered_by'] ?? null); ?>
                </div>
                <div class="chap-col chap-col-right">
                    <?php chapelCardField('Scheduled', $start ? date('M j, g:i A', $start) . ' → ' . ($end ? date('M j, g:i A', $end) : '—') : null); ?>
                    <?php chapelCardField('Booked', $start && $end ? ChapelTime::durationLabel(ChapelTime::blocksBetween($s['scheduled_start'], $s['scheduled_end'])) : null); ?>
                    <?php chapelCardField('Check-in', $timeIn ? date('M j, g:i A', $timeIn) : 'Not yet'); ?>
                    <?php chapelCardField('Elapsed', $timeIn ? chapelShortDuration($now - $timeIn) : null); ?>
                    <?php if ($overdue): ?>
                        <?php chapelCardField('Overdue', chapelShortDuration(-$remaining) . ' · next 24h block starts charging at '
                            . ChapelTime::nextChargeAt($s['time_in'])->format('M j, g:i A'), 'chap-overdue'); ?>
                    <?php else: ?>
                        <?php chapelCardField('Remaining', $remaining !== null ? chapelShortDuration($remaining) . ' left' : null); ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
