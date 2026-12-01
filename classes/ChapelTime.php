<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Chapel time rule — the ONE place chapel durations are computed.
 *
 * Chapel use is billed per 24-HOUR BLOCK counted from the scheduled start (bookings) or the
 * check-in time (actual use) — never per calendar day. A booking from Oct 27 8:00 AM that
 * crosses midnight five times but lasts 96 hours is 4 blocks.
 *
 * A grace period (app setting `chapel_grace_minutes`, default 0) applies to ACTUAL use only:
 * that many minutes past a block's end before another block is charged.
 *
 * All math is on Asia/Manila DateTimeImmutable timestamps; no calendar-day comparisons.
 */
final class ChapelTime {
    const BLOCK_SECONDS = 86400;
    const TZ = 'Asia/Manila';

    private static $grace = null;

    private static function at($value) {
        if ($value instanceof DateTimeInterface) return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone(self::TZ));
        return new DateTimeImmutable((string)$value, new DateTimeZone(self::TZ));
    }

    /** $start + ($days × 24h). Oct 27 8:00 AM + 4 → Oct 31 8:00 AM. */
    public static function endFromBlocks($start, $days) {
        $days = (int)$days;
        if ($days < 1) throw new InvalidArgumentException('Chapel days must be at least 1 (24-hour block).');
        return self::at($start)->modify('+' . ($days * 24) . ' hours');
    }

    /**
     * Number of 24-hour blocks in [start, end): ceil(seconds / 86400), minimum 1.
     * $graceMinutes: null = none (bookings); pass self::graceMinutes() for actual use.
     * 24h → 1; 24h 1m → 2; 72h → 3; 5h → 1; with 60 min grace, 24h 45m → 1.
     */
    public static function blocksBetween($start, $end, $graceMinutes = null) {
        $seconds = self::at($end)->getTimestamp() - self::at($start)->getTimestamp();
        if ($seconds <= 0) return 1;
        $grace = max(0, (int)$graceMinutes) * 60;
        $full = intdiv($seconds, self::BLOCK_SECONDS);
        $over = $seconds % self::BLOCK_SECONDS;
        // The time past the last full block only starts a new block once it exceeds the grace.
        $blocks = $full + ($over > $grace ? 1 : 0);
        return max(1, $blocks);
    }

    /** Actual blocks used between check-in and check-out (grace applied). */
    public static function actualBlocks($timeIn, $timeOut) {
        return self::blocksBetween($timeIn, $timeOut, self::graceMinutes());
    }

    /** While occupied past its booking: when the next 24-hour block starts charging (after grace). */
    public static function nextChargeAt($timeIn, $now = 'now') {
        $in = self::at($timeIn);
        $used = self::blocksBetween($in, self::at($now), self::graceMinutes());
        return $in->modify('+' . ($used * 24) . ' hours')->modify('+' . self::graceMinutes() . ' minutes');
    }

    /** Grace period in minutes (app_settings.chapel_grace_minutes; 0 when unset). */
    public static function graceMinutes() {
        if (self::$grace === null) {
            self::$grace = 0;
            try {
                $stmt = Database::getInstance()->getConnection()
                    ->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'chapel_grace_minutes'");
                $stmt->execute();
                self::$grace = max(0, min(720, (int)$stmt->fetchColumn()));
            } catch (Throwable $e) {
                self::$grace = 0; // settings table not created yet
            }
        }
        return self::$grace;
    }

    /** For tests / after the setting changes within a request. */
    public static function setGraceMinutes($minutes) {
        self::$grace = max(0, (int)$minutes);
    }

    /** "4 days (96 hrs)" */
    public static function durationLabel($blocks) {
        $blocks = (int)$blocks;
        return $blocks . ' day' . ($blocks === 1 ? '' : 's') . ' (' . ($blocks * 24) . ' hrs)';
    }

    /** "Oct 27 8:00 AM → Oct 31 8:00 AM" */
    public static function rangeLabel($start, $end) {
        return self::at($start)->format('M j g:i A') . ' → ' . self::at($end)->format('M j g:i A');
    }
}
