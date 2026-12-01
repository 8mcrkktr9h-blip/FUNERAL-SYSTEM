<?php
/** Calculates chapel package rules from the actual Rooms Management prices. */
function resolveDynamicChapelBenefit(PDO $pdo, int $packageId, int $chapelId, int $days, string $customerRateType = 'standard'): ?array {
    if ($packageId <= 0 || $chapelId <= 0 || $days <= 0 || $days > 365) throw new InvalidArgumentException('Invalid chapel selection or duration.');
    $stmt = $pdo->prepare("SELECT r.*, c.name AS room_name, c.regular_rate, c.daily_rate, c.discounted_rate, c.senior_rate,
                                  s.name AS service_name
        FROM package_chapel_rules r
        JOIN chapels c ON c.id = r.chapel_id
        JOIN services s ON s.id = r.service_id AND s.category = 'chapel' AND s.is_active = 1
        WHERE r.package_id = ? AND r.chapel_id = ? AND r.activation_condition = 'chapel_selected'
        ORDER BY r.id LIMIT 1");
    $stmt->execute([$packageId, $chapelId]);
    $rule = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$rule) return null;
    $regular = (float)$rule['regular_rate'] > 0 ? (float)$rule['regular_rate'] : (float)$rule['daily_rate'];
    $senior = (float)$rule['senior_rate'] > 0 ? (float)$rule['senior_rate'] : $regular;
    $isSenior = $customerRateType === 'senior';
    $extensionRate = $isSenior && $senior > 0 ? $senior : $regular;
    $type = $rule['benefit_type'];
    $benefitDays = $type === 'regular' ? 0 : min($days, max(0, (int)$rule['benefit_days']));
    $benefitRate = match ($type) {
        'free' => 0.0,
        'discounted' => (float)$rule['discounted_rate'],
        'senior' => $senior > 0 ? $senior : $regular,
        default => $extensionRate,
    };
    $extensionDays = $days - $benefitDays;
    $subtotal = round($benefitDays * $benefitRate + $extensionDays * $extensionRate, 2);
    return [
        'service_id' => (int)$rule['service_id'], 'service_name' => $rule['service_name'],
        'room_id' => $chapelId, 'room_name' => $rule['room_name'], 'days' => $days,
        'benefit_days' => $benefitDays, 'extension_days' => $extensionDays,
        'regular_daily_rate' => $regular, 'senior_daily_rate' => $senior,
        'extension_daily_rate' => $extensionRate, 'benefit_daily_rate' => $benefitRate,
        'subtotal' => $subtotal,
        'additional_charge' => $rule['charge_mode'] === 'additional' ? $subtotal : 0.0,
        'charge_mode' => $rule['charge_mode'],
    ];
}
