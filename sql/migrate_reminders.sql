-- Floating Reminders bubble (includes/reminders_widget.php, api/reminders.php).
-- Creates two new tables only; safe to run more than once.

CREATE TABLE IF NOT EXISTS reminders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    notes TEXT NULL,
    reminder_date DATE NOT NULL,
    reminder_time TIME NULL,
    priority ENUM('normal','urgent') NOT NULL DEFAULT 'normal',
    assigned_to ENUM('me','everyone','user') NOT NULL DEFAULT 'me',
    assigned_user_id INT NULL,
    repeat_type ENUM('none','daily','weekly','monthly') NOT NULL DEFAULT 'none',
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_reminders_date (reminder_date),
    KEY idx_reminders_created_by (created_by),
    KEY idx_reminders_assigned_user (assigned_user_id),
    CONSTRAINT fk_reminders_created_by FOREIGN KEY (created_by) REFERENCES staff(id) ON DELETE CASCADE,
    CONSTRAINT fk_reminders_assigned_user FOREIGN KEY (assigned_user_id) REFERENCES staff(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per reminder per day it was done (an "Everyone" reminder is done once anyone checks it).
CREATE TABLE IF NOT EXISTS reminder_completions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reminder_id INT NOT NULL,
    completion_date DATE NOT NULL,
    completed_by INT NULL,
    completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reminder_completion (reminder_id, completion_date),
    CONSTRAINT fk_reminder_completions_reminder FOREIGN KEY (reminder_id) REFERENCES reminders(id) ON DELETE CASCADE,
    CONSTRAINT fk_reminder_completions_staff FOREIGN KEY (completed_by) REFERENCES staff(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
