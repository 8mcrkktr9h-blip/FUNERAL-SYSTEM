<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php'; // 'profile' isn't in the permission catalog, so every signed-in user may open it
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$pdo = Database::getInstance()->getConnection();
$myId = (int)$_SESSION['user_id']; // the ONLY account this page edits; never taken from the form
$csrfToken = $user->generateCSRFToken();

$tabs = ['profile' => 'Profile', 'password' => 'Password', 'activity' => 'Activity', 'preferences' => 'Preferences'];
$activeTab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'profile';
$roleLabels = [
    'admin' => 'Admin', 'head_manager' => 'Head Manager', 'administrative_staff' => 'Administrative Staff',
    'employee' => 'Administrative Staff', 'staff' => 'Staff',
    'driver' => 'Driver', 'helper' => 'Helper', 'embalmer' => 'Embalmer',
];
$errors = ['profile' => '', 'password' => '', 'preferences' => ''];
$toasts = [
    'profile' => 'Profile saved', 'password' => 'Password changed', 'preferences' => 'Preferences saved',
    'avatar' => 'Profile picture updated', 'avatar_color' => 'Avatar color saved', 'remove_avatar' => 'Photo removed',
];

// Avatar: a fixed palette (only these values are accepted) or an uploaded photo.
const AVATAR_PALETTE = [
    '#1F332E' => 'Forest', '#0F6E56' => 'Teal', '#185FA5' => 'Blue', '#534AB7' => 'Purple',
    '#993556' => 'Pink', '#993C1D' => 'Coral', '#854F0B' => 'Amber', '#5F5E5A' => 'Gray',
];
const AVATAR_DEFAULT_COLOR = '#1F332E';
const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
const AVATAR_SIZE = 256;
$avatarDir = __DIR__ . '/../uploads/avatars/';
$hasAvatarCols = (bool)$pdo->query("SHOW COLUMNS FROM staff LIKE 'avatar_color'")->fetchColumn();

function avatarDeleteFile($dir, $storedName) {
    $name = basename((string)$storedName); // never follow a path from the database
    if ($name !== '' && $name !== '.htaccess' && is_file($dir . $name)) @unlink($dir . $name);
}

/**
 * Checks an upload and saves it as a 256×256 square. Returns [fileName, error].
 * Re-drawing the image with GD keeps only the pixels, so hidden data (EXIF, scripts) is dropped.
 */
function avatarSaveUpload(array $file, $dir, $staffId) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, 'Choose an image first.'];
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return [null, 'The image must be 2 MB or smaller.'];
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) return [null, 'The upload failed. Please try again.'];
    if ($file['size'] > AVATAR_MAX_BYTES) return [null, 'The image must be 2 MB or smaller.'];

    // Real type from the file's bytes, not from its name or the browser.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $loaders = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'];
    if (!isset($loaders[$mime])) return [null, 'Use a JPG, PNG or WEBP image.'];
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info['mime'] !== $mime) return [null, 'Use a JPG, PNG or WEBP image.'];
    if ($info[0] * $info[1] > 40000000) return [null, 'That image is too large. Please use a smaller one.'];

    if (!function_exists('imagecreatetruecolor') || !function_exists($loaders[$mime])) {
        error_log('Avatar upload: GD (or its ' . $mime . ' support) is not enabled in php.ini');
        return [null, 'Photo uploads aren\'t available on this server yet. Ask the Admin to enable PHP GD.'];
    }
    $src = @$loaders[$mime]($file['tmp_name']);
    if (!$src) return [null, 'Use a JPG, PNG or WEBP image.'];

    // Center-crop to a square, then scale to 256×256.
    $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
    $dst = imagecreatetruecolor(AVATAR_SIZE, AVATAR_SIZE);
    $isPng = $mime === 'image/png';
    if ($isPng) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    }
    imagecopyresampled($dst, $src, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), AVATAR_SIZE, AVATAR_SIZE, $side, $side);

    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [null, 'The upload failed. Please try again.'];
    $name = 'u' . (int)$staffId . '_' . bin2hex(random_bytes(8)) . ($isPng ? '.png' : '.jpg');
    $ok = $isPng ? imagepng($dst, $dir . $name, 6) : imagejpeg($dst, $dir . $name, 88);
    imagedestroy($src);
    imagedestroy($dst);
    return $ok ? [$name, ''] : [null, 'The upload failed. Please try again.'];
}

function profileLog(PDO $pdo, $staffId, $description) {
    try {
        $pdo->prepare("INSERT INTO activities (staff_id, activity_type, description, created_at) VALUES (?, 'profile', ?, NOW())")
            ->execute([(int)$staffId, mb_substr($description, 0, 1000)]);
    } catch (Throwable $e) {
        error_log('Profile activity log failed: ' . $e->getMessage());
    }
}

function loadMe(PDO $pdo, $id, $hasAvatarCols) {
    $hasReportsTo = (bool)$pdo->query("SHOW COLUMNS FROM staff LIKE 'reports_to'")->fetchColumn();
    // Never select the password hash for display.
    $stmt = $pdo->prepare("
        SELECT s.id, s.full_name, s.username, s.email, s.role, s.status, s.notify_reservations, s.created_at,
               " . ($hasAvatarCols ? "s.avatar_path, s.avatar_color" : "NULL AS avatar_path, NULL AS avatar_color") . ",
               " . ($hasReportsTo ? "sup.full_name" : "NULL") . " AS supervisor_name
        FROM staff s " . ($hasReportsTo ? "LEFT JOIN staff sup ON sup.id = s.reports_to" : "") . "
        WHERE s.id = ? LIMIT 1
    ");
    $stmt->execute([(int)$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$me = loadMe($pdo, $myId, $hasAvatarCols);
if (!$me) { // account was removed while signed in
    $user->logout();
    header('Location: ../index.php');
    exit;
}
$form = ['full_name' => $me['full_name'], 'email' => (string)$me['email']];
$avatarColor = isset(AVATAR_PALETTE[strtoupper((string)$me['avatar_color'])]) ? strtoupper($me['avatar_color']) : AVATAR_DEFAULT_COLOR;
$avatarFile = basename((string)$me['avatar_path']);
if ($avatarFile !== '' && !is_file($avatarDir . $avatarFile)) $avatarFile = ''; // file missing → color avatar
// Header reads these from the session (see includes/header.php).
$_SESSION['avatar_path'] = $avatarFile;
$_SESSION['avatar_color'] = $avatarColor;

$avatarAction = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($avatarAction, ['avatar', 'avatar_color', 'remove_avatar'], true)) {
    // All avatar errors show inside the Profile tab.
    $activeTab = 'profile';
    if (!$user->validateCSRFToken((string)($_POST['csrf_token'] ?? ''))) {
        $errors['profile'] = 'Your session expired. Please try again.';
    } elseif (!$hasAvatarCols) {
        $errors['profile'] = 'Run sql/migrate_staff_avatar.sql first.';

    } elseif ($avatarAction === 'avatar_color') {
        $color = strtoupper(trim((string)($_POST['avatar_color'] ?? '')));
        if (!isset(AVATAR_PALETTE[$color])) {
            $errors['profile'] = 'Please pick one of the listed colors.';
        } else {
            $pdo->prepare("UPDATE staff SET avatar_color = ?, updated_at = NOW() WHERE id = ?")->execute([$color, $myId]);
            $_SESSION['avatar_color'] = $color;
            profileLog($pdo, $myId, $me['full_name'] . ' changed their avatar color to ' . AVATAR_PALETTE[$color]);
            header('Location: profile.php?tab=profile&saved=avatar_color');
            exit;
        }

    } elseif ($avatarAction === 'avatar') {
        [$newFile, $uploadError] = avatarSaveUpload($_FILES['avatar'] ?? [], $avatarDir, $myId);
        if ($uploadError !== '') {
            $errors['profile'] = $uploadError;
        } else {
            $pdo->prepare("UPDATE staff SET avatar_path = ?, updated_at = NOW() WHERE id = ?")->execute([$newFile, $myId]);
            if ($avatarFile !== '' && $avatarFile !== $newFile) avatarDeleteFile($avatarDir, $avatarFile);
            $_SESSION['avatar_path'] = $newFile;
            profileLog($pdo, $myId, $me['full_name'] . ' updated their profile picture');
            header('Location: profile.php?tab=profile&saved=avatar');
            exit;
        }

    } else { // remove_avatar
        $pdo->prepare("UPDATE staff SET avatar_path = NULL, updated_at = NOW() WHERE id = ?")->execute([$myId]);
        avatarDeleteFile($avatarDir, $avatarFile);
        $_SESSION['avatar_path'] = '';
        profileLog($pdo, $myId, $me['full_name'] . ' removed their profile picture');
        header('Location: profile.php?tab=profile&saved=remove_avatar');
        exit;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // A file bigger than PHP's post_max_size arrives as an empty POST.
    $activeTab = 'profile';
    $errors['profile'] = 'The image must be 2 MB or smaller.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $section = $_POST['section'] ?? '';
    if (!isset($errors[$section])) $section = 'profile';
    $activeTab = $section;

    if (!$user->validateCSRFToken((string)($_POST['csrf_token'] ?? ''))) {
        $errors[$section] = 'Your session expired. Please try again.';

    } elseif ($section === 'profile') {
        $form['full_name'] = trim((string)($_POST['full_name'] ?? ''));
        $form['email'] = trim((string)($_POST['email'] ?? ''));
        if ($form['full_name'] === '' || $form['email'] === '') {
            $errors['profile'] = 'Full name and email are required.';
        } elseif (mb_strlen($form['full_name']) > 100) {
            $errors['profile'] = 'Full name is too long (100 characters max).';
        } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || strlen($form['email']) > 150) {
            $errors['profile'] = 'Please enter a valid email address.';
        } else {
            $dup = $pdo->prepare("SELECT COUNT(*) FROM staff WHERE LOWER(email) = LOWER(?) AND id <> ?");
            $dup->execute([$form['email'], $myId]);
            if ((int)$dup->fetchColumn() > 0) {
                $errors['profile'] = 'That email is already used by another account.';
            } else {
                // Only name and email: role and username are never read from the form.
                $pdo->prepare("UPDATE staff SET full_name = ?, email = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$form['full_name'], $form['email'], $myId]);
                $_SESSION['full_name'] = $form['full_name'];
                profileLog($pdo, $myId, $form['full_name'] . ' updated their profile');
                header('Location: profile.php?tab=profile&saved=profile');
                exit;
            }
        }

    } elseif ($section === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $hashStmt = $pdo->prepare("SELECT password FROM staff WHERE id = ?");
        $hashStmt->execute([$myId]);
        $hash = (string)$hashStmt->fetchColumn();

        if ($current === '' || $new === '' || $confirm === '') {
            $errors['password'] = 'Please fill in all three fields.';
        } elseif ($hash === '' || !password_verify($current, $hash)) {
            $errors['password'] = 'Your current password is incorrect.';
        } elseif (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $errors['password'] = 'New password must be at least 8 characters with at least one letter and one number.';
        } elseif (hash_equals($current, $new)) {
            $errors['password'] = 'New password must be different from your current password.';
        } elseif (!hash_equals($new, $confirm)) {
            $errors['password'] = 'The new passwords don\'t match.';
        } else {
            // Clearing remember_token makes old "remember me" cookies stop working.
            $pdo->prepare("UPDATE staff SET password = ?, remember_token = NULL, updated_at = NOW() WHERE id = ?")
                ->execute([password_hash($new, PASSWORD_BCRYPT), $myId]);
            if (isset($_COOKIE['remember_token'])) setcookie('remember_token', '', time() - 3600, '/');
            session_regenerate_id(true);
            profileLog($pdo, $myId, $me['full_name'] . ' changed their password');
            header('Location: profile.php?tab=password&saved=password');
            exit;
        }

    } elseif ($section === 'preferences') {
        $notify = !empty($_POST['notify_reservations']) ? 1 : 0;
        $pdo->prepare("UPDATE staff SET notify_reservations = ?, updated_at = NOW() WHERE id = ?")->execute([$notify, $myId]);
        profileLog($pdo, $myId, $me['full_name'] . ' turned reservation notifications ' . ($notify ? 'on' : 'off'));
        header('Location: profile.php?tab=preferences&saved=preferences');
        exit;
    }
}

$savedToast = $toasts[$_GET['saved'] ?? ''] ?? '';

$activityStmt = $pdo->prepare("SELECT description, created_at FROM activities WHERE staff_id = ? ORDER BY created_at DESC LIMIT 8");
$activityStmt->execute([$myId]);
$activities = $activityStmt->fetchAll(PDO::FETCH_ASSOC);

$role = strtolower((string)$me['role']);
$roleLabel = $roleLabels[$role] ?? ucfirst($role);
$parts = preg_split('/\s+/', trim((string)$me['full_name']), -1, PREG_SPLIT_NO_EMPTY);
$initials = mb_strtoupper(($parts ? mb_substr($parts[0], 0, 1) : '?') . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
$fmtDate = static function ($value, $format) {
    $ts = $value ? strtotime($value) : false;
    return $ts ? date($format, $ts) : '—';
};

$currentPage = 'profile';
include __DIR__ . '/../includes/header.php';
?>
<div class="acct-page">
    <header class="ac-header">
        <h2>Account settings</h2>
        <p>Manage your profile, password and preferences.</p>
    </header>

    <?php if ($savedToast !== ''): ?>
    <div class="ac-toast" id="acToast" role="status" aria-live="polite">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        <?php echo htmlspecialchars($savedToast); ?>
    </div>
    <?php endif; ?>

    <div class="ac-layout">
        <nav class="ac-menu" role="tablist" aria-label="Account settings" aria-orientation="vertical">
            <?php foreach ($tabs as $key => $label): ?>
            <a href="profile.php?tab=<?php echo $key; ?>" class="ac-tab<?php echo $key === $activeTab ? ' is-active' : ''; ?>"
               role="tab" id="tab-<?php echo $key; ?>" aria-controls="panel-<?php echo $key; ?>" data-tab="<?php echo $key; ?>"
               aria-selected="<?php echo $key === $activeTab ? 'true' : 'false'; ?>" tabindex="<?php echo $key === $activeTab ? '0' : '-1'; ?>">
                <?php echo htmlspecialchars($label); ?>
            </a>
            <?php endforeach; ?>
        </nav>

        <div class="ac-card">
            <!-- Profile -->
            <section class="ac-panel" role="tabpanel" id="panel-profile" aria-labelledby="tab-profile" <?php echo $activeTab === 'profile' ? '' : 'hidden'; ?>>
                <?php if ($errors['profile'] !== ''): ?><div class="ac-error ac-error-top" role="alert"><?php echo htmlspecialchars($errors['profile']); ?></div><?php endif; ?>

                <div class="ac-who">
                    <div class="ac-avatar-wrap">
                        <span class="ac-avatar" id="acAvatar" style="background: <?php echo htmlspecialchars($avatarColor); ?>;">
                            <?php if ($avatarFile !== ''): ?>
                            <img src="../uploads/avatars/<?php echo rawurlencode($avatarFile); ?>" alt="Your profile picture" id="acAvatarImg">
                            <?php else: ?>
                            <img src="" alt="" id="acAvatarImg" hidden>
                            <?php endif; ?>
                            <span id="acAvatarInitials" <?php echo $avatarFile !== '' ? 'hidden' : ''; ?> aria-hidden="true"><?php echo htmlspecialchars($initials); ?></span>
                        </span>
                        <?php if ($hasAvatarCols): ?>
                        <label for="acAvatarFile" class="ac-camera" title="Upload a photo">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>
                            <span class="ac-sr">Upload a photo</span>
                        </label>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h3 class="ac-name"><?php echo htmlspecialchars($me['full_name']); ?></h3>
                        <span class="ac-badge"><?php echo htmlspecialchars($roleLabel); ?></span>
                    </div>
                </div>

                <?php if ($hasAvatarCols): ?>
                <div class="ac-avatar-tools">
                    <!-- Photo: choose → preview → Save photo / Cancel -->
                    <form method="post" enctype="multipart/form-data" id="acPhotoForm" class="ac-photo-form">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="action" value="avatar">
                        <input type="hidden" name="MAX_FILE_SIZE" value="<?php echo AVATAR_MAX_BYTES; ?>">
                        <input type="file" name="avatar" id="acAvatarFile" accept="image/jpeg,image/png,image/webp" class="ac-sr">
                        <div class="ac-photo-actions" id="acPhotoIdle">
                            <label for="acAvatarFile" class="ac-btn-outline"><?php echo $avatarFile !== '' ? 'Change photo' : 'Upload photo instead'; ?></label>
                            <small>JPG, PNG or WEBP, up to 2 MB. Cropped to a square.</small>
                        </div>
                        <div class="ac-photo-actions" id="acPhotoPending" hidden>
                            <button type="submit" class="ac-btn">Save photo</button>
                            <button type="button" class="ac-btn-text" id="acPhotoCancel">Cancel</button>
                        </div>
                        <p class="ac-inline-error" id="acPhotoError" role="alert" hidden></p>
                    </form>

                    <?php if ($avatarFile !== ''): ?>
                    <form method="post" class="ac-photo-actions">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="action" value="remove_avatar">
                        <button type="submit" class="ac-btn-text">Use color avatar instead</button>
                    </form>
                    <?php else: ?>
                    <!-- Color: only shown while there's no photo -->
                    <form method="post" id="acColorForm">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="action" value="avatar_color">
                        <fieldset class="ac-colors">
                            <legend>Avatar color</legend>
                            <div class="ac-swatches">
                                <?php foreach (AVATAR_PALETTE as $hex => $name): ?>
                                <label class="ac-swatch" title="<?php echo htmlspecialchars($name); ?>">
                                    <input type="radio" name="avatar_color" value="<?php echo htmlspecialchars($hex); ?>" <?php echo $hex === $avatarColor ? 'checked' : ''; ?>>
                                    <span style="background: <?php echo htmlspecialchars($hex); ?>;" aria-hidden="true"></span>
                                    <span class="ac-sr"><?php echo htmlspecialchars($name); ?></span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="ac-photo-actions" id="acColorSave" hidden>
                            <button type="submit" class="ac-btn">Save color</button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <dl class="ac-tiles">
                    <div class="ac-tile"><dt>Username</dt><dd>@<?php echo htmlspecialchars((string)$me['username']); ?></dd></div>
                    <?php if (!empty($me['supervisor_name'])): ?>
                    <div class="ac-tile"><dt>Works under</dt><dd><?php echo htmlspecialchars($me['supervisor_name']); ?></dd></div>
                    <?php endif; ?>
                    <div class="ac-tile"><dt>Status</dt><dd><?php echo htmlspecialchars(ucfirst(strtolower((string)$me['status']))); ?></dd></div>
                    <div class="ac-tile"><dt>Member since</dt><dd><?php echo htmlspecialchars($fmtDate($me['created_at'], 'M j, Y')); ?></dd></div>
                </dl>

                <form method="post" class="ac-form" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="section" value="profile">
                    <div class="ac-row">
                        <label class="ac-field">
                            <span>Full name</span>
                            <input type="text" name="full_name" required maxlength="100" autocomplete="name" value="<?php echo htmlspecialchars($form['full_name']); ?>">
                        </label>
                        <label class="ac-field">
                            <span>Email</span>
                            <input type="email" name="email" required maxlength="150" autocomplete="email" value="<?php echo htmlspecialchars($form['email']); ?>">
                        </label>
                    </div>
                    <label class="ac-field">
                        <span>Username</span>
                        <input type="text" value="<?php echo htmlspecialchars((string)$me['username']); ?>" readonly aria-describedby="acUserHint">
                        <small id="acUserHint">Usernames can't be changed here. Ask an Admin.</small>
                    </label>
                    <div class="ac-actions"><button type="submit" class="ac-btn">Save profile</button></div>
                </form>
            </section>

            <!-- Password -->
            <section class="ac-panel" role="tabpanel" id="panel-password" aria-labelledby="tab-password" <?php echo $activeTab === 'password' ? '' : 'hidden'; ?>>
                <h3 class="ac-title">Change password</h3>
                <p class="ac-sub">You'll stay signed in here. "Remember me" on other devices stops working.</p>
                <form method="post" class="ac-form" id="acPasswordForm">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="section" value="password">
                    <?php if ($errors['password'] !== ''): ?><div class="ac-error" role="alert"><?php echo htmlspecialchars($errors['password']); ?></div><?php endif; ?>
                    <label class="ac-field">
                        <span>Current password</span>
                        <input type="password" name="current_password" required autocomplete="current-password">
                    </label>
                    <div class="ac-row">
                        <label class="ac-field">
                            <span>New password</span>
                            <input type="password" name="new_password" required minlength="8" autocomplete="new-password"
                                   pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" title="At least 8 characters, with a letter and a number">
                        </label>
                        <label class="ac-field">
                            <span>Confirm new password</span>
                            <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
                        </label>
                    </div>
                    <small class="ac-hint">At least 8 characters, with at least one letter and one number.</small>
                    <div class="ac-actions"><button type="submit" class="ac-btn">Change password</button></div>
                </form>
            </section>

            <!-- Activity -->
            <section class="ac-panel" role="tabpanel" id="panel-activity" aria-labelledby="tab-activity" <?php echo $activeTab === 'activity' ? '' : 'hidden'; ?>>
                <h3 class="ac-title">Recent activity</h3>
                <p class="ac-sub">Your last 8 actions in the system.</p>
                <?php if ($activities): ?>
                <ul class="ac-activity">
                    <?php foreach ($activities as $a): ?>
                    <li>
                        <span class="ac-activity-text"><?php echo htmlspecialchars((string)$a['description']); ?></span>
                        <time datetime="<?php echo htmlspecialchars((string)$a['created_at']); ?>"><?php echo htmlspecialchars($fmtDate($a['created_at'], 'M j, g:i A')); ?></time>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="ac-empty">No activity yet.</p>
                <?php endif; ?>
            </section>

            <!-- Preferences -->
            <section class="ac-panel" role="tabpanel" id="panel-preferences" aria-labelledby="tab-preferences" <?php echo $activeTab === 'preferences' ? '' : 'hidden'; ?>>
                <h3 class="ac-title">Preferences</h3>
                <p class="ac-sub">Choose what the system tells you about.</p>
                <form method="post" class="ac-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="section" value="preferences">
                    <?php if ($errors['preferences'] !== ''): ?><div class="ac-error" role="alert"><?php echo htmlspecialchars($errors['preferences']); ?></div><?php endif; ?>
                    <label class="ac-pref">
                        <span>
                            <strong>Reservation notifications</strong>
                            <small>Get notified when reservations are created or changed.</small>
                        </span>
                        <input type="checkbox" class="ac-switch" name="notify_reservations" value="1" <?php echo (int)$me['notify_reservations'] === 1 ? 'checked' : ''; ?>>
                    </label>
                    <div class="ac-actions"><button type="submit" class="ac-btn">Save preferences</button></div>
                </form>
            </section>
        </div>
    </div>
</div>

<script>
(function () {
    // Tabs: switch without reloading, keep ?tab= in the URL. Links still work without JavaScript.
    const tabs = Array.from(document.querySelectorAll('.ac-tab'));
    function show(tab, focus) {
        tabs.forEach(t => {
            const on = t === tab;
            t.classList.toggle('is-active', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
        });
        const url = new URL(location.href);
        url.searchParams.set('tab', tab.dataset.tab);
        url.searchParams.delete('saved');
        history.replaceState(null, '', url.pathname + url.search);
        if (focus) tab.focus();
        tab.scrollIntoView({ block: 'nearest', inline: 'nearest' }); // horizontal menu on phones
    }
    tabs.forEach((t, i) => {
        t.addEventListener('click', e => { e.preventDefault(); show(t, false); });
        // Arrow keys move between tabs (standard tablist keyboard behaviour).
        t.addEventListener('keydown', e => {
            const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[e.key];
            if (!step) return;
            e.preventDefault();
            show(tabs[(i + step + tabs.length) % tabs.length], true);
        });
    });

    // Browser-side match check; the server checks again.
    const pw = document.getElementById('acPasswordForm');
    const check = () => pw.confirm_password.setCustomValidity(
        pw.confirm_password.value && pw.confirm_password.value !== pw.new_password.value ? 'The new passwords don\'t match.' : '');
    pw.new_password.addEventListener('input', check);
    pw.confirm_password.addEventListener('input', check);

    // ── Avatar ──
    const avatar = document.getElementById('acAvatar');
    const avatarImg = document.getElementById('acAvatarImg');
    const initials = document.getElementById('acAvatarInitials');

    // Color: preview at once; "Save color" only when it differs from the saved one.
    const colorForm = document.getElementById('acColorForm');
    if (colorForm) {
        const saved = colorForm.querySelector('input[name="avatar_color"]:checked');
        const savedValue = saved ? saved.value : '';
        colorForm.addEventListener('change', e => {
            if (e.target.name !== 'avatar_color') return;
            avatar.style.background = e.target.value;
            document.getElementById('acColorSave').hidden = e.target.value === savedValue;
        });
    }

    // Photo: check type and size, preview, then Save photo / Cancel. The server checks again.
    const fileInput = document.getElementById('acAvatarFile');
    if (fileInput) {
        const idle = document.getElementById('acPhotoIdle');
        const pending = document.getElementById('acPhotoPending');
        const errorBox = document.getElementById('acPhotoError');
        const original = { src: avatarImg.getAttribute('src'), hidden: avatarImg.hidden, bg: avatar.style.background };
        let previewUrl = null;
        const showError = msg => { errorBox.textContent = msg; errorBox.hidden = !msg; };
        const reset = () => {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = null;
            fileInput.value = '';
            avatarImg.src = original.src || '';
            avatarImg.hidden = original.hidden;
            initials.hidden = !original.hidden;
            avatar.style.background = original.bg;
            idle.hidden = false;
            pending.hidden = true;
        };
        fileInput.addEventListener('change', () => {
            const file = fileInput.files[0];
            showError('');
            if (!file) return reset();
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { reset(); return showError('Use a JPG, PNG or WEBP image.'); }
            if (file.size > <?php echo AVATAR_MAX_BYTES; ?>) { reset(); return showError('The image must be 2 MB or smaller.'); }
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = URL.createObjectURL(file);
            avatarImg.src = previewUrl;
            avatarImg.alt = 'Preview of your new profile picture';
            avatarImg.hidden = false;
            initials.hidden = true;
            idle.hidden = true;
            pending.hidden = false;
        });
        document.getElementById('acPhotoCancel').addEventListener('click', () => { reset(); showError(''); });
    }

    const toast = document.getElementById('acToast');
    if (toast) {
        setTimeout(() => toast.classList.add('is-hiding'), 2500);
        setTimeout(() => toast.remove(), 3000);
        const url = new URL(location.href);
        url.searchParams.delete('saved');
        history.replaceState(null, '', url.pathname + url.search);
    }
})();
</script>

<style>
/* Account settings: same look as User Permissions (pages/rbac.php). Scoped to .acct-page. */
.main-content:has(.acct-page) { background: #F4F2EE; }
.acct-page {
    --ac-primary: #1F332E; --ac-primary-hover: #2B4740;
    --ac-text: #1D1D1F; --ac-text-2: #6E6E73; --ac-muted: #A1A1A6;
    --ac-border: #ECEAE5; --ac-line: #F0EEE9; --ac-danger: #B3261E; --ac-track: #E3E1DC;
    --ac-focus: 0 0 0 3px rgba(31,51,46,.25);
    max-width: 980px;
    font-family: -apple-system, "SF Pro Text", Inter, system-ui, sans-serif;
    color: var(--ac-text); -webkit-font-smoothing: antialiased;
}
.acct-page h2, .acct-page h3 { font-weight: 600; }
.acct-page .ac-header { margin-bottom: 24px; }
.acct-page .ac-header h2 { margin: 0 0 6px; font-size: 28px; letter-spacing: -0.01em; line-height: 1.2; color: var(--ac-text); }
.acct-page .ac-header p { margin: 0; font-size: 14px; color: var(--ac-text-2); }

/* Toast */
.acct-page .ac-toast {
    position: fixed; top: 24px; left: 50%; z-index: 6000; transform: translateX(-50%);
    display: flex; align-items: center; gap: 8px; padding: 10px 16px; border: 1px solid var(--ac-border); border-radius: 999px;
    background: #fff; font-size: 14px; font-weight: 600; color: var(--ac-text); box-shadow: 0 8px 24px rgba(0,0,0,.08);
    transition: opacity .4s, transform .4s;
}
.acct-page .ac-toast svg { width: 16px; height: 16px; color: var(--ac-primary); }
.acct-page .ac-toast.is-hiding { opacity: 0; transform: translate(-50%, -8px); }

/* Layout: menu left, one card right */
.acct-page .ac-layout { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 24px; align-items: start; }
.acct-page .ac-menu { position: sticky; top: 16px; display: flex; flex-direction: column; gap: 2px; padding: 8px; border: 1px solid var(--ac-border); border-radius: 16px; background: #fff; }
.acct-page .ac-tab { display: block; padding: 10px 12px; border-radius: 10px; color: var(--ac-text); font-size: 14px; font-weight: 600; text-decoration: none; white-space: nowrap; transition: background .2s; }
.acct-page .ac-tab:hover { background: #F7F6F3; }
.acct-page .ac-tab.is-active { background: var(--ac-primary); color: #fff; }
.acct-page .ac-tab:focus-visible { outline: none; box-shadow: var(--ac-focus); }
.acct-page .ac-card { min-width: 0; padding: 24px; border: 1px solid var(--ac-border); border-radius: 16px; background: #fff; }
.acct-page .ac-panel[hidden] { display: none; }
.acct-page .ac-title { margin: 0; font-size: 18px; color: var(--ac-text); }
.acct-page .ac-sub { margin: 4px 0 20px; font-size: 13px; color: var(--ac-text-2); }

/* Profile header + tiles */
.acct-page .ac-who { display: flex; align-items: center; gap: 14px; margin-bottom: 20px; }
.acct-page .ac-avatar-wrap { position: relative; flex: none; }
.acct-page .ac-avatar { width: 72px; height: 72px; border-radius: 50%; overflow: hidden; display: inline-flex; align-items: center; justify-content: center; background: #1F332E; color: #fff; font-size: 24px; font-weight: 600; transition: background .2s; }
.acct-page .ac-avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }
.acct-page .ac-avatar img[hidden], .acct-page .ac-avatar span[hidden] { display: none; }
.acct-page .ac-camera { position: absolute; right: -2px; bottom: -2px; width: 28px; height: 28px; border: 2px solid #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: var(--ac-primary); color: #fff; cursor: pointer; }
.acct-page .ac-camera svg { width: 14px; height: 14px; }
.acct-page .ac-camera:hover { background: var(--ac-primary-hover); }
.acct-page .ac-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }
.acct-page #acAvatarFile:focus-visible ~ #acPhotoIdle .ac-btn-outline { box-shadow: var(--ac-focus); }
.acct-page .ac-avatar-tools { display: flex; flex-direction: column; gap: 14px; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid var(--ac-line); }
.acct-page .ac-photo-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 12px; }
.acct-page .ac-photo-actions[hidden], .acct-page .ac-inline-error[hidden] { display: none; }
.acct-page .ac-photo-actions small { font-size: 12px; color: var(--ac-muted); }
.acct-page .ac-btn-outline { display: inline-flex; align-items: center; height: 36px; padding: 0 14px; border: 1px solid var(--ac-border); border-radius: 10px; background: #fff; color: var(--ac-text); font-size: 14px; font-weight: 600; cursor: pointer; }
.acct-page .ac-btn-outline:hover { background: #F7F6F3; }
.acct-page .ac-btn-text { height: 36px; padding: 0 12px; border: none; border-radius: 10px; background: none; color: var(--ac-text-2); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
.acct-page .ac-btn-text:hover { background: #F7F6F3; }
.acct-page .ac-btn-text:focus-visible, .acct-page .ac-camera:focus-visible { outline: none; box-shadow: var(--ac-focus); }
.acct-page .ac-inline-error { margin: 0; font-size: 13px; color: var(--ac-danger); }
.acct-page .ac-error-top { margin-bottom: 16px; }
.acct-page .ac-colors { margin: 0; padding: 0; border: none; }
.acct-page .ac-colors legend { padding: 0; margin-bottom: 8px; font-size: 13px; font-weight: 600; color: var(--ac-text-2); }
.acct-page .ac-swatches { display: flex; flex-wrap: wrap; gap: 10px; }
.acct-page .ac-swatch { position: relative; cursor: pointer; }
.acct-page .ac-swatch input { position: absolute; opacity: 0; width: 100%; height: 100%; margin: 0; cursor: pointer; }
.acct-page .ac-swatch span[aria-hidden] { display: block; width: 32px; height: 32px; border-radius: 50%; box-shadow: inset 0 0 0 1px rgba(0,0,0,.08); transition: transform .15s; }
.acct-page .ac-swatch input:checked + span { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--ac-text); }
.acct-page .ac-swatch input:focus-visible + span { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--ac-primary), 0 0 0 7px rgba(31,51,46,.25); }
.acct-page .ac-swatch:hover span[aria-hidden] { transform: scale(1.08); }
.acct-page .ac-name { margin: 0 0 4px; font-size: 20px; color: var(--ac-text); }
.acct-page .ac-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; background: #EEF1EF; color: var(--ac-primary); font-size: 12px; font-weight: 600; }
.acct-page .ac-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 0 0 24px; }
.acct-page .ac-tile { padding: 12px 14px; border: 1px solid var(--ac-border); border-radius: 12px; background: #FAFAF8; min-width: 0; }
.acct-page .ac-tile dt { font-size: 12px; color: var(--ac-text-2); }
.acct-page .ac-tile dd { margin: 2px 0 0; font-size: 14px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* Forms */
.acct-page .ac-form { display: flex; flex-direction: column; gap: 16px; }
.acct-page .ac-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.acct-page .ac-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.acct-page .ac-field > span { font-size: 13px; font-weight: 600; color: var(--ac-text-2); }
.acct-page .ac-field input { width: 100%; box-sizing: border-box; height: 40px; padding: 0 12px; border: 1px solid var(--ac-border); border-radius: 10px; background: #fff; font: inherit; font-size: 14px; color: var(--ac-text); }
.acct-page .ac-field input:focus { outline: none; border-color: var(--ac-primary); box-shadow: var(--ac-focus); }
.acct-page .ac-field input[readonly] { background: #F7F6F3; color: var(--ac-text-2); cursor: not-allowed; }
.acct-page .ac-field small, .acct-page .ac-hint { font-size: 12px; color: var(--ac-muted); }
.acct-page .ac-hint { margin-top: -8px; }
.acct-page .ac-error { padding: 10px 12px; border: 1px solid #F1D3D1; border-radius: 10px; background: #FDF4F3; color: var(--ac-danger); font-size: 13px; }
.acct-page .ac-actions { display: flex; justify-content: flex-end; }
.acct-page .ac-btn { height: 40px; padding: 0 18px; border: none; border-radius: 10px; background: var(--ac-primary); color: #fff; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; transition: background .2s; }
.acct-page .ac-btn:hover { background: var(--ac-primary-hover); }
.acct-page .ac-btn:focus-visible { outline: none; box-shadow: var(--ac-focus); }

/* Activity */
.acct-page .ac-activity { list-style: none; margin: 0; padding: 0; }
.acct-page .ac-activity li { display: flex; justify-content: space-between; gap: 16px; padding: 12px 0; border-top: 1px solid var(--ac-line); font-size: 14px; }
.acct-page .ac-activity li:first-child { border-top: none; }
.acct-page .ac-activity-text { min-width: 0; overflow-wrap: anywhere; }
.acct-page .ac-activity time { flex: none; font-size: 13px; color: var(--ac-text-2); font-variant-numeric: tabular-nums; }
.acct-page .ac-empty { margin: 0; font-size: 14px; color: var(--ac-text-2); }

/* Preference switch (real checkbox, so it posts) */
.acct-page .ac-pref { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 14px 16px; border: 1px solid var(--ac-border); border-radius: 12px; cursor: pointer; }
.acct-page .ac-pref strong { display: block; font-size: 14px; }
.acct-page .ac-pref small { display: block; margin-top: 2px; font-size: 13px; color: var(--ac-text-2); }
.acct-page .ac-switch { -webkit-appearance: none; appearance: none; flex: none; position: relative; width: 40px; height: 22px; margin: 0; border-radius: 999px; background: var(--ac-track); cursor: pointer; transition: background .2s; }
.acct-page .ac-switch::after { content: ''; position: absolute; top: 2px; left: 2px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.2); transition: transform .2s; }
.acct-page .ac-switch:checked { background: var(--ac-primary); }
.acct-page .ac-switch:checked::after { transform: translateX(18px); }
.acct-page .ac-switch:focus-visible { outline: none; box-shadow: var(--ac-focus); }

/* Phones: tabs across the top, fields stack */
@media (max-width: 759px) {
    .acct-page .ac-layout { grid-template-columns: 1fr; gap: 16px; }
    .acct-page .ac-menu { position: static; flex-direction: row; overflow-x: auto; scrollbar-width: none; }
    .acct-page .ac-menu::-webkit-scrollbar { display: none; }
    .acct-page .ac-tab { flex: none; }
    .acct-page .ac-card { padding: 20px 16px; }
    .acct-page .ac-row { grid-template-columns: 1fr; }
    .acct-page .ac-field input { height: 44px; font-size: 16px; } /* 16px stops iOS zoom */
    .acct-page .ac-btn { width: 100%; height: 44px; }
    .acct-page .ac-activity li { flex-direction: column; gap: 2px; }
    .acct-page .ac-swatch span[aria-hidden] { width: 36px; height: 36px; } /* bigger touch targets */
    .acct-page .ac-photo-actions .ac-btn { width: auto; }
}
@media (prefers-reduced-motion: reduce) {
    .acct-page *, .acct-page *::before, .acct-page *::after { transition: none !important; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
