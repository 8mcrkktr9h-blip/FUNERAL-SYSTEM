<?php
/**
 * User.php
 * Authenticates against the `staff` table.
 * Logs login and logout to `activities`.
 */

require_once __DIR__ . '/../config/database.php';

class User {

    private $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function login($username, $password, $remember = false) {
        try {
            $stmt = $this->db->prepare("
                SELECT id, full_name, username, password, role, status
                FROM staff
                WHERE username = ?
                LIMIT 1
            ");
            $stmt->execute([trim($username)]);
            $staff = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$staff || strtolower($staff['status']) !== 'active') {
                return false;
            }

            if (!password_verify($password, $staff['password'])) {
                return false;
            }

            // Give every login its own session ID; other users remain logged in.
            session_regenerate_id(true);

            // Set session
            $_SESSION['user_id']    = $staff['id'];
            $_SESSION['staff_id']   = $staff['id'];
            $_SESSION['username']   = $staff['username'];
            $_SESSION['full_name']  = $staff['full_name'];
            $_SESSION['role']       = $staff['role'];
            $_SESSION['logged_in']  = true;

            // Remember me cookie
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                $this->db->prepare("UPDATE staff SET remember_token = ? WHERE id = ?")
                         ->execute([$token, $staff['id']]);
                setcookie('remember_token', $token, time() + (86400 * 30), '/', '', false, true);
            }

            // Log login to activities
            $this->logActivity('login', $staff['full_name'] . ' (' . $staff['role'] . ') logged in', $staff['id']);

            return true;

        } catch (Throwable $e) {
            error_log('User::login error: ' . $e->getMessage());
            return false;
        }
    }

    public function logout() {
        if (isset($_SESSION['user_id'])) {
            $name = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff';
            $role = $_SESSION['role'] ?? '';
            $id   = $_SESSION['user_id'];

            // Log logout
            $this->logActivity('logout', $name . ' (' . $role . ') logged out', $id);

            // Clear remember me token
            try {
                $this->db->prepare("UPDATE staff SET remember_token = NULL WHERE id = ?")
                         ->execute([$id]);
            } catch (Throwable $e) {}

            // Clear cookie
            if (isset($_COOKIE['remember_token'])) {
                setcookie('remember_token', '', time() - 3600, '/');
            }
        }

        // Destroy session
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public function checkRememberMe() {
        if (!isset($_COOKIE['remember_token'])) return false;

        try {
            $stmt = $this->db->prepare("
                SELECT id, full_name, username, role, status
                FROM staff
                WHERE remember_token = ?
                LIMIT 1
            ");
            $stmt->execute([$_COOKIE['remember_token']]);
            $staff = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$staff || strtolower($staff['status']) !== 'active') return false;

            $_SESSION['user_id']   = $staff['id'];
            $_SESSION['staff_id']  = $staff['id'];
            $_SESSION['username']  = $staff['username'];
            $_SESSION['full_name'] = $staff['full_name'];
            $_SESSION['role']      = $staff['role'];
            $_SESSION['logged_in'] = true;

            return true;

        } catch (Throwable $e) {
            error_log('User::checkRememberMe error: ' . $e->getMessage());
            return false;
        }
    }

    // ── Session checks ────────────────────────────────────────────────────────

    public function isLoggedIn() {
        return !empty($_SESSION['logged_in']) && !empty($_SESSION['user_id']);
    }

    public function isAdmin() {
        return $this->hasRole('admin');
    }

    public function getRole() {
        $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
        return $role === 'employee' ? 'administrative_staff' : $role;
    }

    public function hasRole($role) {
        return $this->getRole() === strtolower(trim($role));
    }

    public function isHeadManager() {
        return $this->hasRole('head_manager');
    }

    public function isAdministrativeStaff() {
        return $this->hasRole('administrative_staff');
    }

    // Staff: login role under Administrative Staff; what they may do comes from User Permissions.
    public function isStaff() {
        return $this->hasRole('staff');
    }

    // Office roles whose edits go through approval: Administrative Staff and Staff.
    public function isOfficeStaff() {
        return $this->isAdministrativeStaff() || $this->isStaff();
    }

    public function canApproveChangeRequests() {
        return $this->isAdmin() || $this->isHeadManager();
    }

    public function canManageReservations() {
        if ($this->isAdmin() || $this->isHeadManager() || $this->isOfficeStaff()) return true;
        return false;
    }

    public function canDeleteRecords() {
        return $this->canApproveChangeRequests();
    }

    public function canManagePeople() {
        return $this->isAdmin();
    }

    public function canEditServicesDirectly() {
        return $this->isAdmin() || $this->isHeadManager();
    }

    public function canCreateServices() {
        return $this->isAdmin();
    }

    public function canCreateServicePackages() {
        return $this->isAdmin();
    }

    public function canRequestServiceChanges() {
        return $this->isHeadManager();
    }

    public function getCurrentUser() {
        if (!$this->isLoggedIn()) return null;
        return [
            'id'        => $_SESSION['user_id'],
            'username'  => $_SESSION['username']  ?? '',
            'full_name' => $_SESSION['full_name'] ?? '',
            'role'      => $_SESSION['role']      ?? '',
        ];
    }

    // ── CRUD (admin only) ─────────────────────────────────────────────────────

    public function getAllUsers() {
        try {
            return $this->db->query("SELECT id, full_name, username, email, role, status, can_manage_reservations, notify_reservations, created_at, updated_at FROM staff ORDER BY id ASC")
                            ->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            // Columns may not exist yet if the migration hasn't been run
            try {
                return $this->db->query("SELECT id, full_name, username, email, role, status, created_at, updated_at FROM staff ORDER BY id ASC")
                                ->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
                return [];
            }
        }
    }

    public function createUser($username, $email, $password, $role = 'administrative_staff', $fullName = '', $canManageReservations = null, $notifyReservations = null) {
        try {
            $role = strtolower(trim($role));
            if ($role === 'employee') $role = 'administrative_staff';
            if (!in_array($role, ['admin', 'head_manager', 'administrative_staff', 'staff', 'driver', 'embalmer', 'helper'], true)) {
                return false;
            }
            $isAssignmentOnly = in_array($role, ['driver', 'helper', 'embalmer'], true);
            $fullName = trim((string)$fullName);
            if ($fullName === '') {
                return false;
            }
            if ($isAssignmentOnly) {
                $username = $email = $password = null;
            } elseif (trim((string)$username) === '' || trim((string)$email) === '' || (string)$password === '') {
                return false;
            }
            // Default: admin/employee can manage + get notified; embalmer/driver are read-only by default
            if ($canManageReservations === null) $canManageReservations = in_array($role, ['admin', 'head_manager', 'administrative_staff']) ? 1 : 0;
            if ($notifyReservations === null) $notifyReservations = $canManageReservations;

            $hash = $isAssignmentOnly ? null : password_hash($password, PASSWORD_BCRYPT);
            $stmt = $this->db->prepare("
                INSERT INTO staff (full_name, username, email, password, role, status, can_manage_reservations, notify_reservations, created_at)
                VALUES (?, ?, ?, ?, ?, 'active', ?, ?, NOW())
            ");
            $stmt->execute([$fullName, $username, $email, $hash, $role, (int)$canManageReservations, (int)$notifyReservations]);
            $newId = $this->db->lastInsertId();

            $actor = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
            $this->logActivity('staff', $actor . ' added staff member: ' . $fullName . ' (' . $role . ')');

            return $newId;
        } catch (Throwable $e) {
            error_log('User::createUser error: ' . $e->getMessage());
            return false;
        }
    }

    public function updateUser($id, $data) {
        try {
            $fields = [];
            $values = [];
            $role = strtolower(trim((string)($data['role'] ?? '')));
            $isAssignmentOnly = in_array($role, ['driver', 'helper', 'embalmer'], true);

            if ($isAssignmentOnly) {
                $fields[] = 'username = NULL';
                $fields[] = 'email = NULL';
                $fields[] = 'password = NULL';
            } else {
                if (!empty($data['username']))  { $fields[] = 'username = ?';  $values[] = $data['username']; }
                if (!empty($data['email']))     { $fields[] = 'email = ?';     $values[] = $data['email']; }
                if (!empty($data['password']))  { $fields[] = 'password = ?';  $values[] = password_hash($data['password'], PASSWORD_BCRYPT); }
            }
            if (!empty($data['role']))      { $fields[] = 'role = ?';      $values[] = $data['role']; }
            if (!empty($data['full_name'])) { $fields[] = 'full_name = ?'; $values[] = $data['full_name']; }
            if (isset($data['can_manage_reservations'])) { $fields[] = 'can_manage_reservations = ?'; $values[] = (int)(bool)$data['can_manage_reservations']; }
            if (isset($data['notify_reservations']))     { $fields[] = 'notify_reservations = ?';     $values[] = (int)(bool)$data['notify_reservations']; }

            if (empty($fields)) return false;

            $values[] = (int)$id;
            $this->db->prepare("UPDATE staff SET " . implode(', ', $fields) . " WHERE id = ?")
                     ->execute($values);

            $actor = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
            $this->logActivity('staff', $actor . ' updated staff member ID: ' . $id);

            return true;
        } catch (Throwable $e) {
            error_log('User::updateUser error: ' . $e->getMessage());
            return false;
        }
    }

    public function deleteUser($id) {
        try {
            $stmt = $this->db->prepare("SELECT username FROM staff WHERE id = ?");
            $stmt->execute([(int)$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $this->db->prepare("DELETE FROM staff WHERE id = ?")->execute([(int)$id]);

            $actor = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
            $this->logActivity('staff', $actor . ' deleted staff account: ' . ($row['username'] ?? $id));

            return true;
        } catch (Throwable $e) {
            error_log('User::deleteUser error: ' . $e->getMessage());
            return false;
        }
    }

    public function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public function validateCSRFToken($token) {
        return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    // ── Internal activity logger ──────────────────────────────────────────────

    private function logActivity($type, $description, $staffId = null) {
        $id = $staffId ?? $_SESSION['user_id'] ?? $_SESSION['staff_id'] ?? null;
        if (!$id) return;
        try {
            $this->db->prepare("
                INSERT INTO activities (staff_id, activity_type, description, created_at)
                VALUES (?, ?, ?, NOW())
            ")->execute([(int)$id, $type, $description]);
        } catch (Throwable $e) {
            error_log('logActivity error: ' . $e->getMessage());
        }
    }
}