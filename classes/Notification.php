<?php
/**
 * Notification.php
 * Handles the "Admin-Controlled Reservation Notification" and
 * "New reservation alert and acknowledgment" features.
 *
 * Notifications can be broadcast to every staff member who has
 * notify_reservations = 1 (target_staff_id NULL), or sent to one
 * specific staff member (target_staff_id set).
 */
require_once __DIR__ . '/../config/database.php';

class Notification {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Create a broadcast notification for every staff member opted in
     * to reservation notifications (Admin controls this flag per staff
     * account on the Staff page).
     */
    public function broadcast($type, $title, $message = '', $reservationId = null) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO notifications (type, title, message, reservation_id, target_staff_id, created_at)
                VALUES (?, ?, ?, ?, NULL, NOW())
            ");
            $stmt->execute([$type, $title, $message, $reservationId]);
            return $this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('Notification::broadcast error: ' . $e->getMessage());
            return false;
        }
    }

    /** Send a notification to one specific staff member (e.g. approval result). */
    public function sendTo($staffId, $type, $title, $message = '', $reservationId = null) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO notifications (type, title, message, reservation_id, target_staff_id, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$type, $title, $message, $reservationId, $staffId]);
            return $this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('Notification::sendTo error: ' . $e->getMessage());
            return false;
        }
    }

    public function notifyRole($role, $type, $title, $message = '') {
        try {
            $stmt = $this->db->prepare("SELECT id FROM staff WHERE LOWER(role) = LOWER(?) AND status = 'active'");
            $stmt->execute([$role]);
            $count = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $staffId) {
                if ($this->sendTo((int)$staffId, $type, $title, $message)) $count++;
            }
            return $count;
        } catch (Throwable $e) {
            error_log('Notification::notifyRole error: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Extra WHERE filter for the kinds a user may see (User Permissions → Notifications).
     * user = targeted at one staff member; system = broadcast (target_staff_id IS NULL).
     */
    private function kindFilter($includeUser, $includeSystem) {
        if ($includeUser && $includeSystem) return '';
        if ($includeUser)   return ' AND n.target_staff_id IS NOT NULL';
        if ($includeSystem) return ' AND n.target_staff_id IS NULL';
        return ' AND 1 = 0';
    }

    /** 'user', 'system', or null when the notification doesn't exist. */
    public function kindOf($notificationId) {
        try {
            $stmt = $this->db->prepare("SELECT target_staff_id FROM notifications WHERE id = ?");
            $stmt->execute([(int)$notificationId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) return null;
            return $row['target_staff_id'] !== null ? 'user' : 'system';
        } catch (Throwable $e) {
            error_log('Notification::kindOf error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * List notifications visible to a staff member: their own targeted
     * notifications plus broadcasts, each flagged with is_read for that user.
     */
    public function listForStaff($staffId, $limit = 20, $unreadOnly = false, $includeUser = true, $includeSystem = true) {
        try {
            $sql = "
                SELECT n.*,
                       CASE
                           WHEN n.target_staff_id IS NOT NULL THEN n.is_read
                           ELSE IF(nr.staff_id IS NULL, 0, 1)
                       END AS read_state
                FROM notifications n
                LEFT JOIN notification_reads nr
                       ON nr.notification_id = n.id AND nr.staff_id = ?
                LEFT JOIN staff s ON s.id = ?
                WHERE (n.target_staff_id = ?
                   OR (n.target_staff_id IS NULL AND COALESCE(s.notify_reservations, 1) = 1))"
                . $this->kindFilter($includeUser, $includeSystem) . "
                ORDER BY n.created_at DESC
                LIMIT " . (int)$limit;
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$staffId, $staffId, $staffId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($unreadOnly) {
                $rows = array_values(array_filter($rows, function($r) { return (int)$r['read_state'] === 0; }));
            }
            return $rows;
        } catch (Throwable $e) {
            error_log('Notification::listForStaff error: ' . $e->getMessage());
            return [];
        }
    }

    public function getUnreadCount($staffId, $includeUser = true, $includeSystem = true) {
        try {
            $stmt = $this->db->prepare("
                SELECT COUNT(*) FROM notifications n
                LEFT JOIN notification_reads nr
                       ON nr.notification_id = n.id AND nr.staff_id = ?
                LEFT JOIN staff s ON s.id = ?
                WHERE ((n.target_staff_id = ? AND n.is_read = 0)
                   OR (n.target_staff_id IS NULL AND nr.staff_id IS NULL AND COALESCE(s.notify_reservations, 1) = 1))"
                . $this->kindFilter($includeUser, $includeSystem)
            );
            $stmt->execute([$staffId, $staffId, $staffId]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    public function markRead($notificationId, $staffId) {
        try {
            $stmt = $this->db->prepare("SELECT target_staff_id FROM notifications WHERE id = ?");
            $stmt->execute([$notificationId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) return false;

            if ($row['target_staff_id'] !== null) {
                // Only the person it was sent to may mark a user notification read.
                if ((int)$row['target_staff_id'] !== (int)$staffId) return false;
                $this->db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND target_staff_id = ?")
                         ->execute([$notificationId, $staffId]);
            } else {
                $this->db->prepare("
                    INSERT IGNORE INTO notification_reads (notification_id, staff_id, read_at)
                    VALUES (?, ?, NOW())
                ")->execute([$notificationId, $staffId]);
            }
            return true;
        } catch (Throwable $e) {
            error_log('Notification::markRead error: ' . $e->getMessage());
            return false;
        }
    }

    public function markAllRead($staffId, $includeUser = true, $includeSystem = true) {
        try {
            if ($includeUser) {
                $this->db->prepare("UPDATE notifications SET is_read = 1 WHERE target_staff_id = ? AND is_read = 0")
                         ->execute([$staffId]);
            }
            if ($includeSystem) {
                $stmt = $this->db->prepare("SELECT id FROM notifications WHERE target_staff_id IS NULL");
                $stmt->execute();
                $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
                $ins = $this->db->prepare("INSERT IGNORE INTO notification_reads (notification_id, staff_id, read_at) VALUES (?, ?, NOW())");
                foreach ($ids as $id) {
                    $ins->execute([$id, $staffId]);
                }
            }
            return true;
        } catch (Throwable $e) {
            error_log('Notification::markAllRead error: ' . $e->getMessage());
            return false;
        }
    }

    /** Acknowledge a brand-new reservation (distinct, lightweight receipt separate from read state). */
    public function acknowledgeReservation($reservationId, $staffId) {
        try {
            $this->db->prepare("
                INSERT IGNORE INTO reservation_acknowledgments (reservation_id, staff_id, acknowledged_at)
                VALUES (?, ?, NOW())
            ")->execute([$reservationId, $staffId]);
            return true;
        } catch (Throwable $e) {
            error_log('Notification::acknowledgeReservation error: ' . $e->getMessage());
            return false;
        }
    }

    public function isAcknowledged($reservationId, $staffId) {
        try {
            $stmt = $this->db->prepare("
                SELECT COUNT(*) FROM reservation_acknowledgments WHERE reservation_id = ? AND staff_id = ?
            ");
            $stmt->execute([$reservationId, $staffId]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Notify every staff member who has notify_reservations = 1
     * (Admin decides who is on this list — see Staff page).
     */
    public function notifyOptedInStaff($type, $title, $message = '', $reservationId = null) {
        return $this->broadcast($type, $title, $message, $reservationId);
    }
}
