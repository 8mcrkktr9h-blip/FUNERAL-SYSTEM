<?php
require_once __DIR__ . '/../includes/chapel_schedule_schema.php';

function assertScheduleDateTime($expected, $value) {
    $actual = parseChapelScheduleDateTime($value);
    if ($expected === null ? $actual !== null : (!$actual || $actual->format('Y-m-d\TH:i') !== $expected)) {
        fwrite(STDERR, "Unexpected schedule datetime parsing result for {$value}.\n");
        exit(1);
    }
}

assertScheduleDateTime('2026-10-22T09:30', '2026-10-22T09:30');
assertScheduleDateTime(null, '');
assertScheduleDateTime(null, '2026-02-30T09:30');
assertScheduleDateTime(null, '2026-10-22 09:30');

$start = parseChapelScheduleDateTime('2026-10-22T09:30');
$end = parseChapelScheduleDateTime('2026-10-22T10:30');
if (!$start || !$end || $end <= $start) {
    fwrite(STDERR, "Valid schedule interval was rejected.\n");
    exit(1);
}

echo "Chapel schedule validation tests passed.\n";
