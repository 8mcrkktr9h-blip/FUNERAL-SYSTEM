<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Activity.php';
require_once __DIR__ . '/../includes/pickup_contract_schema.php';
require_once __DIR__ . '/../classes/ChapelTime.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
if (!$user->isAdmin() && !$user->isHeadManager()) {
    header('Location: reservations.php');
    exit;
}

$pdo = Database::getInstance()->getConnection();
ensurePickupContractSchema($pdo);
$canEdit = canBtn('pickup_contract_settings', 'edit');
$e = static function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };

$errors = [];
$formError = '';
$old = null; // submitted values to redisplay after a failed save

// ── Form handler (POST → validate → insert new version → redirect) ──────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) {
        http_response_code(403);
        $formError = 'You do not have permission to change these settings.';
    } elseif (!$user->validateCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $formError = 'Your session expired. Reload the page and try again.';
    } else {
        [$clean, $errors] = validatePickupContractInput($_POST);
        $grace = filter_var($_POST['chapel_grace_minutes'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 720]]);
        if ($grace === false) $errors['chapel_grace_minutes'] = 'Enter 0–720 minutes.';

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $versionNo = savePickupContractVersion($pdo, $clean, (int)$_SESSION['user_id']);
                $pdo->prepare("INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES ('chapel_grace_minutes', ?, ?)
                               ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)")
                    ->execute([(string)$grace, (int)$_SESSION['user_id']]);
                $pdo->commit();
                Activity::log('settings', 'Saved pick-up contract v' . $versionNo . ' (flat fee ' . formatPeso($clean['flat_fee'])
                    . ', ' . $clean['included_km'] . ' km included, ' . formatPeso($clean['excess_rate']) . '/km after)');
                $_SESSION['pcs_flash'] = 'Saved as version ' . $versionNo . '. New contracts use it; signed contracts keep their original terms.';
                header('Location: pickup_contract_settings.php');
                exit;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('pickup contract save failed: ' . $ex->getMessage());
                $formError = 'The settings could not be saved. Nothing was changed.';
            }
        } else {
            $formError = 'Please fix the highlighted fields.';
        }
    }
    $old = $_POST;
}

$settings = getPickupContractSettings($pdo);
$flash = $_SESSION['pcs_flash'] ?? '';
unset($_SESSION['pcs_flash']);
$csrfToken = $user->generateCSRFToken();

// Values shown in the form: the failed submission if any, else the active version.
$num = static function ($n) { return number_format((float)$n, 2, '.', ''); };
$val = [
    'flat_fee'       => $old['flat_fee']       ?? $num($settings['fee']),
    'included_km'    => $old['included_km']    ?? $num($settings['included_km']),
    'excess_rate'    => $old['excess_rate']    ?? $num($settings['rate_per_km']),
    'minimum_charge' => $old['minimum_charge'] ?? ($settings['min_charge'] > 0 ? $num($settings['min_charge']) : ''),
    'round_trip'     => $old !== null ? !empty($old['round_trip_default']) : $settings['round_trip_default'],
    'terms'          => $old['terms']          ?? $settings['terms'],
    'grace'          => $old['chapel_grace_minutes'] ?? (int)ChapelTime::graceMinutes(),
];
$peso = static function ($n) { return '₱' . number_format((float)$n, 2); };
$km = static function ($n) { return rtrim(rtrim(number_format((float)$n, 2), '0'), '.'); };

$fieldError = static function ($name) use ($errors, $e) {
    return isset($errors[$name])
        ? '<p class="pcs-error" id="' . $e($name) . '_error">' . $e($errors[$name]) . '</p>'
        : '';
};
$invalid = static function ($name) use ($errors, $e) {
    return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="' . $e($name) . '_error"' : '';
};

$currentPage = 'pickup_contract_settings';
include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/pickup_contract_settings.css?v=1">

<div class="pcs-page">
    <header class="pcs-header">
        <div class="pcs-eyebrow">Management</div>
        <h2>Pick-up contract</h2>
        <p>The retrieval fee and terms used for new pick-up contracts. Signed contracts keep the fee and terms they were signed with.</p>
    </header>

    <?php if ($flash): ?><div class="pcs-alert pcs-alert--ok" role="status"><?php echo $e($flash); ?></div><?php endif; ?>
    <?php if ($formError): ?><div class="pcs-alert pcs-alert--err" role="alert"><?php echo $e($formError); ?></div><?php endif; ?>

    <form id="pcsForm" method="post" action="pickup_contract_settings.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
        <fieldset class="pcs-layout" <?php echo $canEdit ? '' : 'disabled'; ?>>
            <div class="pcs-main">
                <section class="pcs-card">
                    <div class="pcs-card-head">
                        <h3>Fee structure</h3>
                        <span class="pcs-muted">Version <?php echo (int)($settings['version_no'] ?? 1); ?> active</span>
                    </div>
                    <div class="pcs-grid">
                        <div class="pcs-field">
                            <label for="flat_fee">Flat fee</label>
                            <div class="pcs-affix pcs-affix--pre"><span>₱</span>
                                <input id="flat_fee" name="flat_fee" type="number" min="0" step="0.01" inputmode="decimal" required
                                       value="<?php echo $e($val['flat_fee']); ?>"<?php echo $invalid('flat_fee'); ?>></div>
                            <?php echo $fieldError('flat_fee'); ?>
                            <p class="pcs-help">Covers the pick-up up to the included distance.</p>
                        </div>
                        <div class="pcs-field">
                            <label for="included_km">Included distance</label>
                            <div class="pcs-affix pcs-affix--post">
                                <input id="included_km" name="included_km" type="number" min="0.01" step="0.01" inputmode="decimal" required
                                       value="<?php echo $e($val['included_km']); ?>"<?php echo $invalid('included_km'); ?>><span>km</span></div>
                            <?php echo $fieldError('included_km'); ?>
                            <p class="pcs-help">Kilometres covered by the flat fee.</p>
                        </div>
                        <div class="pcs-field">
                            <label for="excess_rate">Excess rate per km</label>
                            <div class="pcs-affix pcs-affix--pre"><span>₱</span>
                                <input id="excess_rate" name="excess_rate" type="number" min="0" step="0.01" inputmode="decimal" required
                                       value="<?php echo $e($val['excess_rate']); ?>"<?php echo $invalid('excess_rate'); ?>><span class="pcs-affix-tail">/ km</span></div>
                            <?php echo $fieldError('excess_rate'); ?>
                            <p class="pcs-help">Each started km beyond the included distance.</p>
                        </div>
                        <div class="pcs-field">
                            <label for="minimum_charge">Minimum charge <span class="pcs-optional">optional</span></label>
                            <div class="pcs-affix pcs-affix--pre"><span>₱</span>
                                <input id="minimum_charge" name="minimum_charge" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00"
                                       value="<?php echo $e($val['minimum_charge']); ?>"<?php echo $invalid('minimum_charge'); ?>></div>
                            <?php echo $fieldError('minimum_charge'); ?>
                            <p class="pcs-help">Used instead of the flat fee when higher.</p>
                        </div>
                    </div>
                    <label class="pcs-switch">
                        <input type="checkbox" id="round_trip_default" name="round_trip_default" value="1" role="switch" <?php echo $val['round_trip'] ? 'checked' : ''; ?>>
                        <span class="pcs-switch-track" aria-hidden="true"></span>
                        <span><strong>Round trip by default</strong><br><span class="pcs-muted">Doubles the distance on new reservations.</span></span>
                    </label>
                </section>

                <section class="pcs-card">
                    <div class="pcs-card-head">
                        <h3><label for="terms">Contract terms</label></h3>
                        <span class="pcs-muted" id="termsCount" aria-live="polite"></span>
                    </div>
                    <textarea id="terms" name="terms" rows="16" maxlength="20000" required class="pcs-textarea"<?php echo $invalid('terms'); ?>><?php echo $e($val['terms']); ?></textarea>
                    <?php echo $fieldError('terms'); ?>
                    <p class="pcs-help">Write <code>{fee}</code> where the amount should appear. It is replaced with the contract's total when the informant signs.</p>
                </section>

                <section class="pcs-card">
                    <div class="pcs-card-head"><h3>Chapel billing</h3></div>
                    <div class="pcs-field pcs-field--narrow">
                        <label for="chapel_grace_minutes">Grace period</label>
                        <div class="pcs-affix pcs-affix--post">
                            <input id="chapel_grace_minutes" name="chapel_grace_minutes" type="number" min="0" max="720" step="1" required
                                   value="<?php echo $e($val['grace']); ?>"<?php echo $invalid('chapel_grace_minutes'); ?>><span>min</span></div>
                        <?php echo $fieldError('chapel_grace_minutes'); ?>
                        <p class="pcs-help">Minutes past a 24-hour block allowed before another block is charged (0 = none). Not versioned.</p>
                    </div>
                </section>
            </div>

            <aside class="pcs-side">
                <section class="pcs-summary">
                    <div class="pcs-summary-label">Standard retrieval fee</div>
                    <div class="pcs-summary-fee" id="sumFee"><?php echo $e($peso($settings['retrieval_fee_amount'])); ?></div>
                    <div class="pcs-chips">
                        <span class="pcs-chip" id="chipKm"><?php echo $e($km($settings['included_km'])); ?> km included</span>
                        <span class="pcs-chip" id="chipRate"><?php echo $e($peso($settings['rate_per_km'])); ?>/km after</span>
                        <span class="pcs-chip" id="chipTrip"><?php echo $settings['round_trip_default'] ? 'Round trip' : 'One way'; ?></span>
                    </div>
                    <p class="pcs-summary-meta">
                        v<?php echo (int)($settings['version_no'] ?? 1); ?>
                        <?php if (!empty($settings['created_at'])): ?>· saved <?php echo $e(date('M j, Y g:i A', strtotime($settings['created_at']))); ?><?php endif; ?>
                        <?php if (!empty($settings['created_by_name'])): ?>by <?php echo $e($settings['created_by_name']); ?><?php endif; ?>
                    </p>
                </section>

                <section class="pcs-card pcs-calc">
                    <h3><label for="calcKm">Try a distance</label></h3>
                    <div class="pcs-affix pcs-affix--post">
                        <input id="calcKm" type="number" min="0" step="0.1" value="31.4" inputmode="decimal"><span>km</span>
                    </div>
                    <dl class="pcs-calc-rows" aria-live="polite">
                        <div><dt>Billable distance</dt><dd id="calcBillable">—</dd></div>
                        <div><dt>Base fee</dt><dd id="calcBase">—</dd></div>
                        <div><dt>Excess</dt><dd id="calcExcess">—</dd></div>
                        <div class="pcs-calc-total"><dt>Total</dt><dd id="calcTotal">—</dd></div>
                    </dl>
                    <p class="pcs-help">Preview only. The server recomputes the fee on save and when a reservation is billed.</p>
                </section>

                <div class="pcs-note">
                    <strong>Heads up:</strong> saving creates a new version. Contracts already signed keep their version's fee and terms.
                </div>
            </aside>
        </fieldset>

        <?php if ($canEdit): ?>
        <div class="pcs-savebar" id="pcsSavebar" <?php echo $old !== null ? '' : 'hidden'; ?>>
            <span class="pcs-savebar-msg"><span class="pcs-dot" aria-hidden="true"></span>Unsaved changes</span>
            <div class="pcs-savebar-actions">
                <button type="button" class="pcs-btn pcs-btn--ghost" id="pcsDiscard">Discard</button>
                <button type="submit" class="pcs-btn" id="pcsSave">Save as v<?php echo (int)($settings['version_no'] ?? 1) + 1; ?></button>
            </div>
        </div>
        <?php endif; ?>
    </form>
</div>

<script src="../assets/js/pickup_contract_settings.js?v=1" defer></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
