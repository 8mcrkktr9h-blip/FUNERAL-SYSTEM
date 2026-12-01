<?php
/**
 * Activity.php
 * Central helper to log any staff action to the activities table.
 * Usage: Activity::log('reservation', 'Created reservation for Santos Family');
 */
class Activity {

    /**
     * Log an action performed by the currently logged-in staff member.
     *
     * @param string $type        activity_type value (login, logout, reservation, inventory, schedule, staff, etc.)
     * @param string $description Human-readable description of what was done
     * @param int|null $staffId   Override staff ID (defaults to session user_id)
     */
    public static function log($type, $description, $staffId = null, $notify = true) {
        // Resolve staff ID
        if ($staffId === null) {
            $staffId = $_SESSION['user_id'] ?? $_SESSION['staff_id'] ?? null;
        }

        if (!$staffId) return; // Not logged in — skip silently

        try {
            require_once __DIR__ . '/../config/database.php';
            $db = Database::getInstance()->getConnection();

            $stmt = $db->prepare("
                INSERT INTO activities (staff_id, activity_type, description, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([(int)$staffId, $type, $description]);

            // Every successful operational activity is also shown in the live
            // notification bell. Login/logout activity is intentionally excluded
            // to prevent notification noise on every session change.
            if ($notify && !in_array(strtolower((string)$type), ['login', 'logout'], true)) {
                require_once __DIR__ . '/Notification.php';
                $module = ucwords(str_replace(['_', '-'], ' ', (string)$type));
                (new Notification())->notifyOptedInStaff(
                    (string)$type,
                    $module . ' updated',
                    (string)$description
                );
            }
        } catch (Throwable $e) {
            // Never crash the app over a logging failure
            error_log('Activity::log error: ' . $e->getMessage());
        }
    }
}
