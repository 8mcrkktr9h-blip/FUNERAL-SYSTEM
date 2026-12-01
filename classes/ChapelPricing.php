<?php

class ChapelPricing {
    public static function calculateDiscountedRate($regularRate, $enabled, $discountType, $discountValue) {
        $regularRate = filter_var($regularRate, FILTER_VALIDATE_FLOAT);
        $discountValue = filter_var($discountValue, FILTER_VALIDATE_FLOAT);
        if ($regularRate === false || $discountValue === false
            || !is_finite((float)$regularRate) || !is_finite((float)$discountValue)
            || $regularRate < 0 || $discountValue < 0) {
            throw new InvalidArgumentException('Room rates and discounts must be valid non-negative amounts.');
        }
        if (!in_array($discountType, ['percentage', 'fixed'], true)) {
            throw new InvalidArgumentException('Invalid room discount type.');
        }
        if (!$enabled) {
            return round((float)$regularRate, 2);
        }
        if ($discountType === 'percentage') {
            if ($discountValue > 100) {
                throw new InvalidArgumentException('Percentage discounts cannot exceed 100%.');
            }
            return round((float)$regularRate * (1 - (float)$discountValue / 100), 2);
        }
        if ($discountValue > $regularRate) {
            throw new InvalidArgumentException('Fixed discounts cannot exceed the regular room rate.');
        }
        return round((float)$regularRate - (float)$discountValue, 2);
    }

    public static function calculateTotal(array $room, $days, $rateType = 'standard') {
        return self::breakdown($room, $days, $rateType)['total'];
    }

    /**
     * The chapel charge split the way it's billed: discounted days at the discounted rate, then
     * excess days at the regular or senior rate. Billing lines and the registry "Final total" both use this.
     */
    public static function breakdown(array $room, $days, $rateType = 'standard') {
        $days = filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$days) {
            throw new InvalidArgumentException('Room days must be a positive whole number.');
        }
        if (!in_array($rateType, ['standard', 'senior'], true)) {
            throw new InvalidArgumentException('Invalid room rate type.');
        }

        $regularRate = (float)($room['regular_rate'] ?? 0);
        $discountedRate = (float)($room['discounted_rate'] ?? $regularRate);
        $seniorRate = (float)($room['senior_rate'] ?? $regularRate);
        $discountDuration = filter_var($room['discount_duration_days'] ?? 4, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$discountDuration) {
            throw new InvalidArgumentException('Discount duration must be a positive whole number.');
        }
        if ($regularRate < 0 || $discountedRate < 0 || $seniorRate < 0
            || !is_finite($regularRate) || !is_finite($discountedRate) || !is_finite($seniorRate)) {
            throw new InvalidArgumentException('Room rates cannot be negative.');
        }

        $discountEnabled = !array_key_exists('discount_enabled', $room) || (bool)$room['discount_enabled'];
        $discountedDays = $discountEnabled ? min($days, $discountDuration) : 0;
        $excessDays = $days - $discountedDays;
        $excessRate = $rateType === 'senior' ? $seniorRate : $regularRate;
        return [
            'discounted_days' => $discountedDays,
            'discounted_rate' => round($discountedRate, 2),
            'excess_days' => $excessDays,
            'excess_rate' => round($excessRate, 2),
            'rate_type' => $rateType,
            'total' => round($discountedRate * $discountedDays + $excessRate * $excessDays, 2),
        ];
    }
}
