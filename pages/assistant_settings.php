<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../includes/assistant_settings.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
if (!$user->isAdmin()) {
    header('Location: ../dashboard.php');
    exit;
}

$pdo = Database::getInstance()->getConnection();
$csrfToken = $user->generateCSRFToken();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user->validateCSRFToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Please try again.';
    } else {
        try {
            $newKey = trim((string)($_POST['api_key'] ?? ''));
            $apiKey = !empty($_POST['remove_api_key']) ? '' : ($newKey !== '' ? $newKey : null);
            if ($apiKey !== null && $apiKey !== '' && !preg_match('/^[A-Za-z0-9_.\-]{20,}$/', $apiKey)) {
                $error = 'That doesn\'t look like a Gemini API key. Copy it again from aistudio.google.com → Get API key.';
            } else {
                saveAssistantSettings($pdo, !empty($_POST['enabled']), (array)($_POST['roles'] ?? []), (int)$_SESSION['user_id'], $apiKey);
                header('Location: assistant_settings.php?saved=1');
                exit;
            }
        } catch (Throwable $e) {
            error_log('Assistant settings save failed: ' . $e->getMessage());
            $error = 'Settings could not be saved.';
        }
    }
}
if (isset($_GET['saved'])) $success = 'Assistant settings saved.';

$settings = getAssistantSettings($pdo);
$roleLabels = ['admin' => 'Admin', 'head_manager' => 'Head Manager', 'administrative_staff' => 'Administrative Staff', 'staff' => 'Staff'];
$keyFromConfig = GEMINI_API_KEY !== '';
$savedKey = getAssistantApiKey($pdo);
// Only the last 4 characters are ever shown back.
$keyHint = $savedKey !== '' ? '…' . substr($savedKey, -4) : '';

$currentPage = 'assistant_settings';
include __DIR__ . '/../includes/header.php';
?>
<div class="pcs-page">
    <div class="pcs-header">
        <div class="pcs-eyebrow">Management</div>
        <h2>AI Assistant</h2>
        <p>A chat helper staff can open from any page to look up packages, chapels, balances, schedules and records. It can only view information, never change it.</p>
    </div>

    <form method="post" class="pcs-card">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
        <label class="pcs-check">
            <input type="checkbox" name="enabled" value="1" <?php echo $settings['enabled'] ? 'checked' : ''; ?>>
            <span>Turn on the assistant</span>
        </label>
        <p class="pcs-hint">When off, the chat button is hidden for everyone.</p>

        <div class="pcs-label">Who can use it</div>
        <?php foreach ($roleLabels as $role => $label): ?>
        <label class="pcs-check">
            <input type="checkbox" name="roles[]" value="<?php echo $role; ?>" <?php echo in_array($role, $settings['roles'], true) ? 'checked' : ''; ?>>
            <span><?php echo $label; ?></span>
        </label>
        <?php endforeach; ?>

        <label class="pcs-label" for="api_key">Gemini API key</label>
        <?php if ($keyFromConfig): ?>
        <p class="pcs-hint">Set in config/secrets.php or the server environment (ends in <?php echo htmlspecialchars($keyHint); ?>).</p>
        <?php else: ?>
        <div class="pcs-key-wrap">
            <input id="api_key" name="api_key" type="password" class="pcs-input" autocomplete="off" spellcheck="false"
                   placeholder="<?php echo $keyHint !== '' ? 'Saved (ends in ' . htmlspecialchars($keyHint) . ') — paste a new key to replace' : 'Paste your Google AI Studio key'; ?>">
            <button type="button" class="pcs-eye" id="apiKeyEye" aria-label="Show API key" aria-pressed="false" title="Show key">
                <svg class="pcs-eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="pcs-eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M3 3l18 18"/><path d="M10.6 5.1A10.5 10.5 0 0112 5c6.5 0 10 7 10 7a17 17 0 01-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.5 7 10 7c1.8 0 3.4-.5 4.7-1.3"/><path d="M9.9 9.9a3 3 0 004.2 4.2"/></svg>
            </button>
        </div>
        <?php if ($keyHint !== ''): ?>
        <label class="pcs-check">
            <input type="checkbox" name="remove_api_key" value="1">
            <span>Remove saved key</span>
        </label>
        <?php else: ?>
        <p class="pcs-hint pcs-warn">No API key yet, so the chat button stays hidden. Get one at aistudio.google.com → Get API key and paste it here.</p>
        <?php endif; ?>
        <?php endif; ?>
        <p class="pcs-hint">Model: <?php echo htmlspecialchars(AI_ASSISTANT_MODEL); ?> · limit <?php echo (int)AI_ASSISTANT_RATE_LIMIT; ?> questions per user per minute.</p>

        <div class="pcs-actions">
            <button type="submit" class="pcs-btn">Save settings</button>
        </div>
    </form>
</div>

<?php if (!$keyFromConfig): ?>
<script>
// Eye button: shows/hides the key. With the field empty it reveals the saved key (admin-only page).
(function () {
    const input = document.getElementById('api_key');
    const eye = document.getElementById('apiKeyEye');
    const savedKey = <?php echo json_encode($savedKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    let filledFromSaved = false;
    eye.addEventListener('click', () => {
        const show = input.type === 'password';
        if (show && input.value === '' && savedKey) { input.value = savedKey; filledFromSaved = true; }
        if (!show && filledFromSaved && input.value === savedKey) { input.value = ''; filledFromSaved = false; }
        input.type = show ? 'text' : 'password';
        eye.setAttribute('aria-pressed', String(show));
        eye.setAttribute('aria-label', show ? 'Hide API key' : 'Show API key');
        eye.title = show ? 'Hide key' : 'Show key';
        eye.querySelector('.pcs-eye-open').hidden = show;
        eye.querySelector('.pcs-eye-closed').hidden = !show;
    });
})();
</script>
<?php endif; ?>

<style>
.pcs-key-wrap { position: relative; }
.pcs-key-wrap .pcs-input { padding-right: 48px; }
.pcs-eye { position: absolute; top: 4px; right: 4px; width: 36px; height: 36px; border: none; border-radius: 10px; background: transparent; color: var(--color-text-muted); cursor: pointer; display: flex; align-items: center; justify-content: center; }
.pcs-eye:hover { color: var(--color-primary); background: rgba(118,118,128,0.12); }
.pcs-eye:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(31,51,46,.3); }
.pcs-eye svg { width: 20px; height: 20px; }
.pcs-eye svg[hidden] { display: none; }
.main-content:has(.pcs-page) { background: #F4F2EE; }
.pcs-page { max-width: 760px; font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", Inter, system-ui, sans-serif; color: #1D1D1F; }
.pcs-header { margin-bottom: 24px; }
.pcs-eyebrow { font-size: 13px; font-weight: 600; color: var(--color-accent-ink); }
.pcs-header h2 { margin: 4px 0 6px; font-size: 34px; font-weight: 700; letter-spacing: -0.025em; }
.pcs-header p { margin: 0; font-size: 15px; color: var(--color-text-muted); }
.pcs-card { background: #fff; border-radius: 20px; padding: 24px; box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.04); }
.pcs-label { display: block; margin: 8px 0 8px; font-size: 13px; font-weight: 500; color: var(--color-text-muted); }
.pcs-input { width: 100%; box-sizing: border-box; height: 44px; padding: 0 14px; margin-bottom: 12px; border: none; border-radius: 12px; background: rgba(118,118,128,0.12); font: inherit; font-size: 15px; color: #1D1D1F; }
.pcs-input:focus { outline: none; box-shadow: 0 0 0 3px rgba(31,51,46,.3); }
.pcs-hint { margin: 0 0 16px; font-size: 13px; color: var(--color-text-muted); }
.pcs-warn { color: var(--color-danger-ink); }
.pcs-check { display: flex; align-items: center; gap: 10px; margin: 0 0 10px; font-size: 15px; }
.pcs-check input { width: 18px; height: 18px; accent-color: var(--color-primary); }
.pcs-actions { display: flex; justify-content: flex-end; }
.pcs-btn { height: 44px; padding: 0 22px; border: none; border-radius: 999px; background: var(--color-primary); color: #fff; font: inherit; font-size: 15px; font-weight: 600; cursor: pointer; }
.pcs-btn:hover { background: var(--color-primary-hover); }
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
