<?php
require_once __DIR__ . '/../classes/ChapelPricing.php';
require_once __DIR__ . '/../includes/chapel_room_schema.php';

function assertPrice($expected, $actual, $label) {
    if (abs($expected - $actual) > 0.001) {
        fwrite(STDERR, "{$label}: expected {$expected}, got {$actual}\n");
        exit(1);
    }
}

$room = ['discounted_rate' => 1500, 'regular_rate' => 8000, 'senior_rate' => 5715];
assertPrice(1500, ChapelPricing::calculateTotal($room, 1), 'First day discounted rate');
assertPrice(6000, ChapelPricing::calculateTotal($room, 4), 'First four days discounted rate');
assertPrice(14000, ChapelPricing::calculateTotal($room, 5), 'Additional day regular rate');
assertPrice(6000, ChapelPricing::calculateTotal($room, 4, 'senior'), 'Senior rate does not replace discounted benefit days');
assertPrice(22000, ChapelPricing::calculateTotal($room, 6), 'Regular rate applies only to days beyond the discounted allowance');
assertPrice(17430, ChapelPricing::calculateTotal($room, 6, 'senior'), 'Senior rate applies only to days beyond the discounted allowance');
assertPrice(11000, ChapelPricing::calculateTotal($room + ['discount_duration_days' => 2], 3), 'Configured duration limits discounted days');
assertPrice(8715, ChapelPricing::calculateTotal($room + ['discount_duration_days' => 2], 3, 'senior'), 'Senior rate applies after configured discounted allowance');
assertPrice(24000, ChapelPricing::calculateTotal($room + ['discount_duration_days' => 2, 'discount_enabled' => 0], 3), 'Disabled discounts use regular pricing for every day');
assertPrice(17145, ChapelPricing::calculateTotal($room + ['discount_duration_days' => 2, 'discount_enabled' => 0], 3, 'senior'), 'Disabled discounts use senior pricing for every day');
assertPrice(1500, ChapelPricing::calculateDiscountedRate(8000, true, 'percentage', 81.25), 'Percentage discount calculation');
assertPrice(1500, ChapelPricing::calculateDiscountedRate(8000, true, 'fixed', 6500), 'Fixed discount calculation');
assertPrice(8000, ChapelPricing::calculateDiscountedRate(8000, false, 'fixed', 6500), 'Disabled discount returns regular rate');

$defaults = chapelRoomDefaultCatalog();
$expectedRates = [
    'Room A' => [1500, 8000, 5715],
    'Room B' => [1000, 6000, 4286],
    'Room C' => [1000, 6000, 4286],
    'Extension Left' => [2000, 10000, 7143],
    'Extension Right' => [2000, 10000, 7143],
    'Common Viewing Area' => [500, 1500, 1071],
];
foreach ($expectedRates as $name => $expected) {
    $actual = $defaults[$name] ?? [];
    if ([(float)($actual['discounted_rate'] ?? -1), (float)($actual['regular_rate'] ?? -1), (float)($actual['senior_rate'] ?? -1)] !== array_map('floatval', $expected)) {
        fwrite(STDERR, "Default chapel room rates do not match the configured price list for {$name}.\n");
        exit(1);
    }
}

foreach ([0, -1, 'not-a-number'] as $invalidDays) {
    try {
        ChapelPricing::calculateTotal($room, $invalidDays);
        fwrite(STDERR, "Invalid day count was accepted.\n");
        exit(1);
    } catch (InvalidArgumentException $e) {
    }
}

foreach ([['percentage', 100.01], ['fixed', 8000.01], ['unknown', 1]] as [$type, $value]) {
    try {
        ChapelPricing::calculateDiscountedRate(8000, true, $type, $value);
        fwrite(STDERR, "Invalid discount configuration was accepted.\n");
        exit(1);
    } catch (InvalidArgumentException $e) {
    }
}

echo "Chapel pricing tests passed.\n";
