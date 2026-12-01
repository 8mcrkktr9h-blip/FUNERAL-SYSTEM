            </main>
            </div>
        </div>
    </div>
    
    <script>
        window.BASE_PATH = '<?php echo $basePath; ?>';
    </script>
    <?php $mainJsPath = __DIR__ . '/../assets/js/main.js'; ?>
    <script src="<?php echo $basePath; ?>assets/js/main.js?v=<?php echo file_exists($mainJsPath) ? filemtime($mainJsPath) : time(); ?>"></script>
    <?php
    // AI assistant widget: only when switched on and allowed for this role.
    require_once __DIR__ . '/assistant_settings.php';
    $assistantUser = (isset($user) && $user instanceof User) ? $user : new User();
    if (assistantAvailableFor(Database::getInstance()->getConnection(), $assistantUser)):
        // New key per login, so a previous user's chat in this tab is never shown.
        if (empty($_SESSION['assistant_chat_key'])) $_SESSION['assistant_chat_key'] = bin2hex(random_bytes(8));
        $assistantCss = __DIR__ . '/../assets/css/assistant.css';
        $assistantJs = __DIR__ . '/../assets/js/assistant.js';
    ?>
    <link rel="stylesheet" href="<?php echo $basePath; ?>assets/css/assistant.css?v=<?php echo file_exists($assistantCss) ? filemtime($assistantCss) : time(); ?>">
    <div id="fisAssistant" data-endpoint="<?php echo $basePath; ?>api/assistant.php" data-chat-key="<?php echo $_SESSION['assistant_chat_key']; ?>"></div>
    <script src="<?php echo $basePath; ?>assets/js/assistant.js?v=<?php echo file_exists($assistantJs) ? filemtime($assistantJs) : time(); ?>"></script>
    <?php endif; ?>
    <?php if (!empty($_SESSION['user_id'])):
        // Floating Reminders bubble on every logged-in page (assets/js/reminders.js, api/reminders.php).
        $remindersCss = __DIR__ . '/../assets/css/reminders.css';
        $remindersJs = __DIR__ . '/../assets/js/reminders.js';
    ?>
    <link rel="stylesheet" href="<?php echo $basePath; ?>assets/css/reminders.css?v=<?php echo file_exists($remindersCss) ? filemtime($remindersCss) : time(); ?>">
    <div id="fisReminders" class="frm-root" data-endpoint="<?php echo $basePath; ?>api/reminders.php"></div>
    <script src="<?php echo $basePath; ?>assets/js/reminders.js?v=<?php echo file_exists($remindersJs) ? filemtime($remindersJs) : time(); ?>"></script>
    <?php endif; ?>
    <?php if (!empty($error) || !empty($success)): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const message = <?php echo json_encode($success ?: $error, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            const type = <?php echo json_encode($success ? 'success' : 'error'); ?>;
            if (message && <?php echo json_encode(($currentPage ?? '') === 'deceased_registry'); ?> && typeof window.showRegistryResultModal === 'function') {
                window.showRegistryResultModal(message, type);
            } else if (message && window.FIS) {
                window.FIS.showToast(message, type);
            }
        });
    </script>
    <?php endif; ?>
</body>
</html>
