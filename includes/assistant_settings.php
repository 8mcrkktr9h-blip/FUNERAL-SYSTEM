<?php
// AI assistant on/off switch and role access, stored in app_settings
// (same key/value table the pick-up contract settings use).

const ASSISTANT_ROLE_CHOICES = ['admin', 'head_manager', 'administrative_staff', 'staff'];

function ensureAssistantSettingsSchema(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_by INT DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $seed = $pdo->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
    $seed->execute(['ai_assistant_enabled', '0']);
    $seed->execute(['ai_assistant_roles', implode(',', ASSISTANT_ROLE_CHOICES)]);
}

function getAssistantSettings(PDO $pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    try {
        ensureAssistantSettingsSchema($pdo);
        $rows = $pdo->query("
            SELECT setting_key, setting_value FROM app_settings
            WHERE setting_key IN ('ai_assistant_enabled', 'ai_assistant_roles')
        ")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable $e) {
        error_log('Assistant settings load failed: ' . $e->getMessage());
        $rows = [];
    }
    $roles = array_values(array_intersect(
        ASSISTANT_ROLE_CHOICES,
        array_map('trim', explode(',', (string)($rows['ai_assistant_roles'] ?? '')))
    ));
    return $cache = [
        'enabled' => ($rows['ai_assistant_enabled'] ?? '0') === '1',
        'roles' => $roles,
    ];
}

// $apiKey: null = keep the saved key, '' = remove it, otherwise the new key.
function saveAssistantSettings(PDO $pdo, bool $enabled, array $roles, $staffId, $apiKey = null) {
    ensureAssistantSettingsSchema($pdo);
    $roles = array_values(array_intersect(ASSISTANT_ROLE_CHOICES, $roles));
    $stmt = $pdo->prepare("
        INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
    ");
    $stmt->execute(['ai_assistant_enabled', $enabled ? '1' : '0', $staffId]);
    $stmt->execute(['ai_assistant_roles', implode(',', $roles), $staffId]);
    if ($apiKey !== null) {
        $stmt->execute(['ai_assistant_api_key', trim($apiKey), $staffId]);
    }
}

// Key from config/secrets.php or the environment wins; otherwise the one saved on the settings page.
function getAssistantApiKey(PDO $pdo) {
    if (GEMINI_API_KEY !== '') return GEMINI_API_KEY;
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'ai_assistant_api_key'");
        $stmt->execute();
        return trim((string)$stmt->fetchColumn());
    } catch (Throwable $e) {
        return '';
    }
}

// True when an API key is configured, the switch is on and the signed-in user's role is allowed.
function assistantAvailableFor(PDO $pdo, User $user) {
    if (getAssistantApiKey($pdo) === '') return false;
    $settings = getAssistantSettings($pdo);
    return $settings['enabled'] && in_array($user->getRole(), $settings['roles'], true);
}
