<?php
// Fleet Schedule rules: overlap check, buffer, slot snapping, night lane, resize limits and status transitions.
// Run: php tests/fleet_schedule.php  (no database needed)
require_once __DIR__ . '/../classes/FleetSchedule.php';

$failures = 0;
function check($label, $expected, $actual) {
    global $failures;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$label} — expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n");
        $failures++;
    }
}

// ── Overlap ──
check('same slot overlaps', true, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 09:00', '2026-10-22 11:00'));
check('partial overlap', true, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 10:30', '2026-10-22 12:00'));
check('contained trip overlaps', true, FleetSchedule::overlaps('2026-10-22 08:00', '2026-10-22 14:00', '2026-10-22 10:00', '2026-10-22 11:00'));
check('back-to-back without buffer is fine', false, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 11:00', '2026-10-22 13:00'));
check('separate trips', false, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 14:00', '2026-10-22 15:00'));
check('order does not matter', true, FleetSchedule::overlaps('2026-10-22 10:30', '2026-10-22 12:00', '2026-10-22 09:00', '2026-10-22 11:00'));
check('across midnight', true, FleetSchedule::overlaps('2026-10-22 23:00', '2026-10-23 01:00', '2026-10-23 00:30', '2026-10-23 02:00'));

// ── Buffer (cleaning / refuel time between trips) ──
check('back-to-back with 30-min buffer collides', true, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 11:00', '2026-10-22 13:00', 30));
check('20 min gap inside 30-min buffer collides', true, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 11:20', '2026-10-22 13:00', 30));
check('exactly 30 min gap clears 30-min buffer', false, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 11:30', '2026-10-22 13:00', 30));
check('buffer applies before a trip too', true, FleetSchedule::overlaps('2026-10-22 11:30', '2026-10-22 13:00', '2026-10-22 09:00', '2026-10-22 11:10', 30));
check('negative buffer treated as 0', false, FleetSchedule::overlaps('2026-10-22 09:00', '2026-10-22 11:00', '2026-10-22 11:00', '2026-10-22 13:00', -15));

// ── Slots, night lane, resize ──
check('snap down to slot', '2026-10-22 09:00:00', FleetSchedule::snap('2026-10-22 09:14:00'));
check('snap up to slot', '2026-10-22 09:30:00', FleetSchedule::snap('2026-10-22 09:16:00'));
check('before working hours is night', true, FleetSchedule::isNight('2026-10-22 03:00:00', '05:00', '22:00'));
check('at day start is day', false, FleetSchedule::isNight('2026-10-22 05:00:00', '05:00', '22:00'));
check('at day end is night', true, FleetSchedule::isNight('2026-10-22 22:00:00', '05:00', '22:00'));
check('30 min trip is valid', null, FleetSchedule::durationError('2026-10-22 09:00', '2026-10-22 09:30'));
check('shorter than a slot is rejected', true, FleetSchedule::durationError('2026-10-22 09:00', '2026-10-22 09:15') !== null);
check('end before start is rejected', true, FleetSchedule::durationError('2026-10-22 09:00', '2026-10-22 08:00') !== null);
check('over 24 h is rejected', true, FleetSchedule::durationError('2026-10-22 09:00', '2026-10-23 09:30') !== null);
check('parse datetime-local', '2026-10-22 09:30:00', FleetSchedule::parseDateTime('2026-10-22T09:30'));
check('reject impossible date', null, FleetSchedule::parseDateTime('2026-02-30 09:30:00'));

// ── Status transitions ──
$allowed = [
    ['scheduled', 'dispatched'], ['dispatched', 'en_route'], ['en_route', 'arrived'], ['arrived', 'completed'],
    ['scheduled', 'cancelled'], ['dispatched', 'cancelled'], ['en_route', 'cancelled'], ['arrived', 'cancelled'],
];
foreach ($allowed as [$from, $to]) check("{$from} → {$to} allowed", true, FleetSchedule::canTransition($from, $to));
$blocked = [
    ['scheduled', 'en_route'], ['scheduled', 'completed'], ['dispatched', 'arrived'], ['en_route', 'scheduled'],
    ['completed', 'scheduled'], ['completed', 'cancelled'], ['cancelled', 'scheduled'], ['arrived', 'dispatched'], ['scheduled', 'bogus'],
];
foreach ($blocked as [$from, $to]) check("{$from} → {$to} blocked", false, FleetSchedule::canTransition($from, $to));

// ── Odometer on completion ──
check('odometer end equal to start ok', null, FleetTrip::odometerError(1000, 1000));
check('odometer end lower than start rejected', true, FleetTrip::odometerError(1000, 990) !== null);
check('missing odometer end rejected', true, FleetTrip::odometerError(1000, '') !== null);

if ($failures) {
    fwrite(STDERR, "{$failures} fleet schedule test(s) failed.\n");
    exit(1);
}
echo "Fleet schedule tests passed.\n";
