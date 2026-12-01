<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Notification.php';
require_once __DIR__ . '/../classes/ChangeApprovalRequest.php';
require_once __DIR__ . '/../classes/Activity.php';
require_once __DIR__ . '/../classes/ChapelPricing.php';
require_once __DIR__ . '/../includes/chapel_room_schema.php';
require_once __DIR__ . '/../includes/holding_schema.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
$isAdmin   = $user->isAdmin();
$isHeadManager = $user->isHeadManager();
$canEditServicesDirectly = $user->canEditServicesDirectly();
$canCreateServices = $user->canCreateServices() && canBtn('services', 'create');
$canEditServices = $canEditServicesDirectly;
$csrfToken = $user->generateCSRFToken();

if (!$canEditServices) {
    header('Location: ../dashboard.php');
    exit;
}

// NOTE: this page talks directly to the new `services` catalog table via PDO.
// If your config.php already exposes a PDO connection under a different
// variable name (e.g. $conn), just point $pdo at it instead of this fallback.
if (!isset($pdo)) {
    $pdo = new PDO('mysql:host=localhost;dbname=fis_main;charset=utf8mb4', 'root', '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

$error = '';
$success = '';
$roomSchemaReady = false;

try {
    $airconTypeColumn = $pdo->query("SHOW COLUMNS FROM chapels LIKE 'aircon_type'")->fetch(PDO::FETCH_ASSOC);
    if (!$airconTypeColumn) {
        $pdo->exec("ALTER TABLE chapels ADD COLUMN aircon_type VARCHAR(20) NULL AFTER capacity");
    }

    $serviceRoomColumn = $pdo->query("SHOW COLUMNS FROM services LIKE 'default_room_id'")->fetch(PDO::FETCH_ASSOC);
    if (!$serviceRoomColumn) {
        $pdo->exec("ALTER TABLE services ADD COLUMN default_room_id INT NULL AFTER category");
    }

    $serviceRoomDaysColumn = $pdo->query("SHOW COLUMNS FROM services LIKE 'default_room_days'")->fetch(PDO::FETCH_ASSOC);
    if (!$serviceRoomDaysColumn) {
        $pdo->exec("ALTER TABLE services ADD COLUMN default_room_days INT UNSIGNED NULL AFTER default_room_price");
    }
} catch (Throwable $e) {
    error_log('Service room column check failed: ' . $e->getMessage());
}

try {
    ensureChapelRoomSchema($pdo);
    $roomSchemaReady = true;
} catch (Throwable $e) {
    error_log('Chapel room setup failed: ' . $e->getMessage());
    $error = 'Chapel room setup failed: ' . $e->getMessage();
}

$roomDefaults = chapelRoomDefaultCatalog();
// Service categories: the built-in ones plus any added with "+ Add Category" (table service_categories).
// 'chapel' is special: the room pricing and chapel package rules depend on it, so built-ins cannot be deleted.
const SERVICE_CATEGORY_PALETTE = ['#ef4444', '#3b82f6', '#d97706', '#0ea5e9', '#22c55e', '#6b7280', '#a855f7', '#db2777', '#1F332E', '#8A6D0B'];
const SERVICE_CATEGORY_BUILT_INS = [
    'embalming' => ['Embalming', '#ef4444'], 'chapel' => ['Room', '#3b82f6'], 'casket' => ['Casket', '#d97706'],
    'urn' => ['Urn', '#0ea5e9'], 'flowers' => ['Flowers', '#22c55e'], 'transport' => ['Transport', '#6b7280'],
    'memorial' => ['Memorial', '#a855f7'], 'other' => ['Other', '#6b7280'],
];

function ensureServiceCategorySchema(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS service_categories (
            slug VARCHAR(50) NOT NULL PRIMARY KEY,
            name VARCHAR(60) NOT NULL,
            color CHAR(7) NOT NULL DEFAULT '#6b7280',
            is_system TINYINT(1) NOT NULL DEFAULT 0,
            display_order INT NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $seed = $pdo->prepare('INSERT IGNORE INTO service_categories (slug, name, color, is_system, display_order) VALUES (?, ?, ?, 1, ?)');
    $order = 0;
    foreach (SERVICE_CATEGORY_BUILT_INS as $slug => [$name, $color]) {
        $seed->execute([$slug, $name, $color, $order++]);
    }
    // services.category was an ENUM of the built-ins; a plain string lets new categories be saved.
    $column = $pdo->query("SHOW COLUMNS FROM services LIKE 'category'")->fetch(PDO::FETCH_ASSOC);
    if ($column && stripos((string)$column['Type'], 'enum') === 0) {
        $pdo->exec("ALTER TABLE services MODIFY category VARCHAR(50) NOT NULL DEFAULT 'other'");
    }
}

/** [slug => ['name', 'color', 'is_system']] in display order; falls back to the built-ins. */
function loadServiceCategories(PDO $pdo) {
    try {
        $rows = $pdo->query('SELECT slug, name, color, is_system FROM service_categories ORDER BY is_system DESC, display_order, name')->fetchAll(PDO::FETCH_ASSOC);
        $categories = [];
        foreach ($rows as $row) {
            $categories[$row['slug']] = ['name' => $row['name'], 'color' => $row['color'], 'is_system' => (int)$row['is_system'] === 1];
        }
        if ($categories) return $categories;
    } catch (Throwable $e) {
        error_log('Service categories lookup failed: ' . $e->getMessage());
    }
    $categories = [];
    foreach (SERVICE_CATEGORY_BUILT_INS as $slug => [$name, $color]) {
        $categories[$slug] = ['name' => $name, 'color' => $color, 'is_system' => true];
    }
    return $categories;
}

try {
    ensureServiceCategorySchema($pdo);
} catch (Throwable $e) {
    error_log('Service category setup failed: ' . $e->getMessage());
}
$serviceCategories = loadServiceCategories($pdo);
$categoryLabels = array_map(static function ($c) { return $c['name']; }, $serviceCategories);

function updateServiceRoomPricing(PDO $pdo, $roomId, $capacity, $airconType, $features, $regularRate, $discountedRate, $discountEnabled, $discountType, $discountValue, $discountDuration, $seniorRateMode, $seniorRate) {
    $stmt = $pdo->prepare("
        UPDATE chapels
        SET capacity = ?, aircon_type = ?, features = ?, regular_rate = ?, discounted_rate = ?,
            daily_rate = ?, discount_enabled = ?, discount_type = ?, discount_value = ?,
            discount_duration_days = ?, senior_rate_mode = ?, senior_rate = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $capacity,
        $airconType,
        $features !== '' ? $features : null,
        (float)$regularRate,
        (float)$discountedRate,
        (float)$regularRate,
        $discountEnabled ? 1 : 0,
        $discountType,
        (float)$discountValue,
        (int)$discountDuration,
        $seniorRateMode,
        (float)$seniorRate,
        (int)$roomId,
    ]);
    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM chapels WHERE id = ?');
        $check->execute([(int)$roomId]);
        if (!$check->fetchColumn()) {
            throw new RuntimeException('The selected room no longer exists.');
        }
    }
}

// ---------------------------------------------------------------------
// POST handling: create / update / delete / toggle
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEditServices && $roomSchemaReady) {
    $token = $_POST['csrf_token'] ?? '';
    if (!$user->validateCSRFToken($token)) {
        $error = 'Invalid CSRF token.';
    } else {
        $action = $_POST['action'] ?? '';
        requirePermission('services', [
            'create' => 'create', 'room_create' => 'create', 'add_category' => 'create',
            'delete' => 'delete', 'delete_category' => 'delete',
        ][$action] ?? 'edit');
        try {
            if (in_array($action, ['room_create', 'room_update', 'room_toggle'], true)) {
                $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($action !== 'room_create' && !$roomId) {
                    $error = 'Select a valid chapel room.';
                } elseif ($action === 'room_toggle') {
                    $toggleStmt = $pdo->prepare("UPDATE chapels SET room_status = IF(LOWER(room_status) = 'active', 'Inactive', 'Active') WHERE id = ?");
                    $toggleStmt->execute([$roomId]);
                    if ($toggleStmt->rowCount() !== 1) {
                        $error = 'Chapel room not found.';
                    } else {
                        $success = 'Chapel room status updated.';
                        Activity::log('service', 'Updated chapel room status for room #' . $roomId, $_SESSION['user_id'] ?? null);
                    }
                } else {
                    $roomCode = strtoupper(trim((string)($_POST['room_code'] ?? '')));
                    $roomName = trim((string)($_POST['room_name'] ?? ''));
                    $roomDescription = trim((string)($_POST['room_description'] ?? ''));
                    $roomStatus = $_POST['room_status'] ?? '';
                    // 'holding' = temporary wait room, never booked as a chapel (classes/HoldingAssignment.php).
                    $roomType = ($_POST['room_type'] ?? 'chapel') === 'holding' ? 'holding' : 'chapel';
                    $discountedRate = filter_var($_POST['discounted_rate'] ?? null, FILTER_VALIDATE_FLOAT);
                    $regularRate = filter_var($_POST['regular_rate'] ?? null, FILTER_VALIDATE_FLOAT);
                    $seniorRate = filter_var($_POST['senior_rate'] ?? null, FILTER_VALIDATE_FLOAT);
                    $roomExists = true;
                    if ($action === 'room_update' && $roomId) {
                        $existingNameStmt = $pdo->prepare('SELECT name FROM chapels WHERE id = ?');
                        $existingNameStmt->execute([$roomId]);
                        $roomExists = $existingNameStmt->fetchColumn() !== false;
                    }
                    if (!$roomExists) {
                        $error = 'Chapel room not found.';
                    } elseif (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,29}$/', $roomCode)) {
                        $error = 'Enter a valid room code (letters, numbers, hyphens, or underscores).';
                    } elseif ($roomName === '' || mb_strlen($roomName) > 100 || preg_match('/[\x00-\x1F\x7F]/', $roomName)) {
                        // Any room name is allowed (not only the default catalog); duplicates are rejected below.
                        $error = 'Enter a room name (100 characters or fewer).';
                    } elseif (strlen($roomDescription) > 2000) {
                        $error = 'Room description must be 2,000 characters or fewer.';
                    } elseif (!in_array($roomStatus, ['Active', 'Inactive'], true)) {
                        $error = 'Select a valid room status.';
                    } elseif ($action === 'room_update' && $roomType === 'chapel' && holdingRoomInUse($pdo, $roomId)) {
                        $error = 'A family is waiting in this holding room. Transfer or cancel the hold before changing its type.';
                    } elseif ($action === 'room_update' && $roomType === 'holding' && chapelRoomHasBookings($pdo, $roomId)) {
                        $error = 'This chapel has active or upcoming bookings. Move them before making it a holding room.';
                    } elseif ($discountedRate === false || $regularRate === false || $seniorRate === false
                        || !is_finite((float)$discountedRate) || !is_finite((float)$regularRate) || !is_finite((float)$seniorRate)
                        || min((float)$discountedRate, (float)$regularRate, (float)$seniorRate) < 0) {
                        $error = 'Enter valid non-negative room rates.';
                    } else {
                        $duplicateStmt = $pdo->prepare("
                            SELECT id FROM chapels
                            WHERE (LOWER(TRIM(room_code)) = LOWER(TRIM(?)) OR LOWER(TRIM(name)) = LOWER(TRIM(?)))
                              AND (? IS NULL OR id <> ?)
                            LIMIT 1
                        ");
                        $duplicateStmt->execute([$roomCode, $roomName, $roomId, $roomId]);
                        if ($duplicateStmt->fetchColumn()) {
                            $error = 'A room with that code or name already exists.';
                        } elseif ($action === 'room_create') {
                            $insertRoom = $pdo->prepare("
                                INSERT INTO chapels
                                    (room_code, name, room_description, discounted_rate, regular_rate, senior_rate, daily_rate,
                                     discount_enabled, discount_type, discount_value, discount_duration_days, senior_rate_mode,
                                     room_status, status, items_allocated, room_type)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'fixed', ?, 4, 'manual', ?, 'available', 0, ?)
                            ");
                            $insertRoom->execute([
                                $roomCode, $roomName, $roomDescription, $discountedRate, $regularRate,
                                $seniorRate, $regularRate, (float)$discountedRate < (float)$regularRate ? 1 : 0,
                                max(0, (float)$regularRate - (float)$discountedRate), $roomStatus, $roomType
                            ]);
                            $success = 'Chapel room added successfully.';
                            Activity::log('service', 'Added chapel room ' . $roomName, $_SESSION['user_id'] ?? null);
                        } else {
                            $updateRoom = $pdo->prepare("
                                UPDATE chapels
                                SET room_code = ?, name = ?, room_description = ?, discounted_rate = ?,
                                    regular_rate = ?, senior_rate = ?, daily_rate = ?, discount_enabled = ?,
                                    discount_type = 'fixed', discount_value = ?, senior_rate_mode = 'manual', room_status = ?,
                                    room_type = ?
                                WHERE id = ?
                            ");
                            $updateRoom->execute([
                                $roomCode, $roomName, $roomDescription, $discountedRate, $regularRate,
                                $seniorRate, $regularRate, (float)$discountedRate < (float)$regularRate ? 1 : 0,
                                max(0, (float)$regularRate - (float)$discountedRate), $roomStatus, $roomType, $roomId
                            ]);
                            $success = 'Chapel room updated successfully.';
                            Activity::log('service', 'Updated chapel room ' . $roomName, $_SESSION['user_id'] ?? null);
                        }
                    }
                }
            } elseif ($action === 'add_category' || $action === 'delete_category') {
                if (!$canCreateServices) {
                    $error = 'Only Admin can manage service categories.';
                } elseif ($action === 'add_category') {
                    $categoryName = trim((string)($_POST['category_name'] ?? ''));
                    $categoryColor = (string)($_POST['category_color'] ?? '');
                    $nameTaken = false;
                    foreach ($serviceCategories as $existing) {
                        if (mb_strtolower($existing['name']) === mb_strtolower($categoryName)) $nameTaken = true;
                    }
                    if ($categoryName === '' || mb_strlen($categoryName) > 60) {
                        $error = 'Enter a category name (60 characters or fewer).';
                    } elseif ($nameTaken) {
                        $error = 'A category named "' . $categoryName . '" already exists.';
                    } elseif (!in_array($categoryColor, SERVICE_CATEGORY_PALETTE, true)) {
                        $error = 'Choose a colour for the category.';
                    } else {
                        // Stored key: lowercase letters, numbers and underscores, made unique.
                        $baseSlug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($categoryName)), '_');
                        $baseSlug = substr($baseSlug !== '' ? $baseSlug : 'category', 0, 45);
                        $slug = $baseSlug;
                        for ($n = 2; isset($serviceCategories[$slug]); $n++) $slug = $baseSlug . '_' . $n;
                        $pdo->prepare('INSERT INTO service_categories (slug, name, color, is_system, display_order, created_by) VALUES (?, ?, ?, 0, 100, ?)')
                            ->execute([$slug, $categoryName, $categoryColor, $_SESSION['user_id'] ?? null]);
                        $success = 'Category "' . $categoryName . '" added. You can now choose it for a service.';
                        Activity::log('service', 'Added service category ' . $categoryName, $_SESSION['user_id'] ?? null);
                    }
                } else {
                    $slug = (string)($_POST['category_slug'] ?? '');
                    $inUse = $pdo->prepare('SELECT COUNT(*) FROM services WHERE category = ?');
                    $inUse->execute([$slug]);
                    if (!isset($serviceCategories[$slug]) || $serviceCategories[$slug]['is_system']) {
                        $error = 'Built-in categories cannot be deleted.';
                    } elseif ((int)$inUse->fetchColumn() > 0) {
                        $error = 'This category is still used by a service. Move those services to another category first.';
                    } else {
                        $pdo->prepare('DELETE FROM service_categories WHERE slug = ? AND is_system = 0')->execute([$slug]);
                        $success = 'Category "' . $serviceCategories[$slug]['name'] . '" deleted.';
                        Activity::log('service', 'Deleted service category ' . $serviceCategories[$slug]['name'], $_SESSION['user_id'] ?? null);
                    }
                }
                $serviceCategories = loadServiceCategories($pdo);
                $categoryLabels = array_map(static function ($c) { return $c['name']; }, $serviceCategories);
            } elseif ($action === 'request_change' && $isHeadManager) {
                $requestNote = trim($_POST['request_note'] ?? '');
                if ($requestNote === '') {
                    $error = 'Please describe the service change you want Admin to review.';
                } else {
                    (new Notification())->notifyRole('admin', 'approval', 'Service change request', $_SESSION['full_name'] . ' requested a service update: ' . $requestNote);
                    $success = 'Your service update request was sent to Admin.';
                }
            } elseif ($action === 'create' && !$canCreateServices) {
                $error = 'Only Admin can create services.';
            } elseif ($action === 'create' || $action === 'update') {
                $name        = trim($_POST['name'] ?? '');
                $code        = trim($_POST['code'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $category    = $_POST['category'] ?? 'other';
                $price       = (float)($_POST['price'] ?? 0);
                $unit        = trim($_POST['unit'] ?? 'service');
                $duration    = (int)($_POST['duration_hours'] ?? 0);
                $displayOrder = (int)($_POST['display_order'] ?? 0);
                $defaultRoomId = isset($_POST['default_room_id']) && $_POST['default_room_id'] !== '' ? (int)$_POST['default_room_id'] : null;
                $defaultRoomDays = isset($_POST['default_room_days']) && $_POST['default_room_days'] !== '' ? max(1, (int)$_POST['default_room_days']) : null;
                $roomCapacity = filter_var($_POST['room_capacity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
                $roomAirconType = $_POST['room_aircon_type'] ?? '';
                $roomFeaturesInput = $_POST['room_features'] ?? '';
                $roomFeatures = is_string($roomFeaturesInput) ? trim($roomFeaturesInput) : '';
                $regularRateInput = filter_var($_POST['regular_rate'] ?? null, FILTER_VALIDATE_FLOAT);
                $discountEnabled = isset($_POST['discount_enabled']);
                $discountType = $_POST['discount_type'] ?? '';
                $discountValueInput = filter_var($_POST['discount_value'] ?? null, FILTER_VALIDATE_FLOAT);
                $discountDuration = filter_var($_POST['discount_duration_days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
                $seniorRateMode = $_POST['senior_rate_mode'] ?? '';
                $seniorRateInput = filter_var($_POST['senior_rate'] ?? null, FILTER_VALIDATE_FLOAT);
                $discountedRate = null;
                $seniorRate = null;
                $roomPricingError = '';
                $isActive    = isset($_POST['is_active']) ? 1 : 0;
                $isCustom    = isset($_POST['is_customizable']) ? 1 : 0;
                $roomSelectionValid = true;
                if ($category === 'chapel' && $defaultRoomId) {
                    $roomCheck = $pdo->prepare('SELECT id, room_status, senior_rate FROM chapels WHERE id = ?');
                    $roomCheck->execute([$defaultRoomId]);
                    $selectedRoom = $roomCheck->fetch(PDO::FETCH_ASSOC);
                    $roomSelectionValid = (bool)$selectedRoom
                        && (strtolower((string)$selectedRoom['room_status']) === 'active');
                    if (!$roomSelectionValid && $action === 'update') {
                        $currentServiceStmt = $pdo->prepare('SELECT default_room_id FROM services WHERE id = ?');
                        $currentServiceStmt->execute([(int)($_POST['id'] ?? 0)]);
                        $roomSelectionValid = (int)$currentServiceStmt->fetchColumn() === $defaultRoomId;
                    }
                    if ($roomSelectionValid && $selectedRoom) {
                        $seniorRate = $seniorRateMode === 'automatic'
                            ? (float)$selectedRoom['senior_rate']
                            : $seniorRateInput;
                    }
                }

                if ($category === 'chapel') {
                    $unit = 'day';
                    $price = $regularRateInput === false ? -1 : (float)$regularRateInput;
                    if ($regularRateInput !== false && $discountValueInput !== false
                        && $discountDuration !== false && in_array($seniorRateMode, ['automatic', 'manual'], true)
                        && ($seniorRateMode === 'automatic' || ($seniorRateInput !== false && is_finite((float)$seniorRateInput) && $seniorRateInput >= 0))) {
                        try {
                            $discountedRate = ChapelPricing::calculateDiscountedRate(
                                (float)$regularRateInput,
                                $discountEnabled,
                                $discountType,
                                (float)$discountValueInput
                            );
                        } catch (InvalidArgumentException $e) {
                            $roomPricingError = $e->getMessage();
                        }
                    }
                }

                if ($roomPricingError !== '') {
                    $error = $roomPricingError;
                } elseif (!$name || !$code) {
                    $error = 'Service name and code are required.';
                } elseif (!is_string($category) || !isset($categoryLabels[$category])) {
                    $error = 'Choose a valid category.';
                } elseif ($category === 'chapel' && (
                    !$defaultRoomId || !$roomCapacity ||
                    !is_string($roomAirconType) ||
                    !in_array($roomAirconType, ['Aircon', 'Non-Aircon'], true) ||
                    !is_string($roomFeaturesInput) ||
                    strlen($roomFeatures) > 1000
                )) {
                    $error = 'Select a room and enter its capacity, aircon type, and valid amenities (1,000 characters or fewer).';
                } elseif ($category === 'chapel' && !$roomSelectionValid) {
                    $error = 'Select a valid room.';
                } elseif ($category === 'chapel' && $error === '' && (
                    $regularRateInput === false || !is_finite((float)$regularRateInput) || $regularRateInput < 0
                    || $discountValueInput === false || !is_finite((float)$discountValueInput) || $discountValueInput < 0
                    || $discountDuration === false
                    || !in_array($discountType, ['percentage', 'fixed'], true)
                    || !in_array($seniorRateMode, ['automatic', 'manual'], true)
                    || $seniorRate === null || !is_finite((float)$seniorRate) || $seniorRate < 0
                )) {
                    $error = 'Enter valid room pricing values and a discount duration from 1 to 365 days.';
                } elseif ($category === 'chapel' && $error === '' && $discountedRate === null) {
                    $error = 'Enter a valid room discount configuration.';
                } elseif ($action === 'create') {
                    $roomColumn = $pdo->query("SHOW COLUMNS FROM services LIKE 'default_room_id'")->fetch(PDO::FETCH_ASSOC);
                    $roomDaysColumn = $pdo->query("SHOW COLUMNS FROM services LIKE 'default_room_days'")->fetch(PDO::FETCH_ASSOC);
                    if ($category === 'chapel') $pdo->beginTransaction();
                    if ($roomColumn && $roomDaysColumn) {
                        $stmt = $pdo->prepare("INSERT INTO services
                            (name, code, description, category, price, unit, duration_hours, display_order, default_room_id, default_room_days, is_active, is_customizable, created_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$name, $code, $description, $category, $price, $unit, $duration, $displayOrder, $defaultRoomId, $defaultRoomDays, $isActive, $isCustom, $_SESSION['user_id'] ?? null]);
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO services
                            (name, code, description, category, price, unit, duration_hours, display_order, is_active, is_customizable, created_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$name, $code, $description, $category, $price, $unit, $duration, $displayOrder, $isActive, $isCustom, $_SESSION['user_id'] ?? null]);
                    }
                    if ($category === 'chapel') {
                        updateServiceRoomPricing($pdo, $defaultRoomId, $roomCapacity, $roomAirconType, $roomFeatures, $regularRateInput, $discountedRate, $discountEnabled, $discountType, $discountValueInput, $discountDuration, $seniorRateMode, $seniorRate);
                        if ($pdo->inTransaction()) $pdo->commit();
                    }
                    $success = 'Service created successfully.';
                } else {
                    $id = (int)($_POST['id'] ?? 0);
                    $serviceData = [
                        'name' => $name, 'code' => $code, 'description' => $description,
                        'category' => $category, 'price' => $price, 'unit' => $unit,
                        'duration_hours' => $duration, 'display_order' => $displayOrder,
                        'default_room_id' => $defaultRoomId, 'default_room_days' => $defaultRoomDays,
                        'is_active' => $isActive, 'is_customizable' => $isCustom,
                    ];
                    if ($category === 'chapel') {
                        $serviceData += [
                            'room_capacity' => $roomCapacity,
                            'room_aircon_type' => $roomAirconType,
                            'room_features' => $roomFeatures,
                            'regular_rate' => $regularRateInput,
                            'discounted_rate' => $discountedRate,
                            'discount_enabled' => $discountEnabled ? 1 : 0,
                            'discount_type' => $discountType,
                            'discount_value' => $discountValueInput,
                            'discount_duration_days' => $discountDuration,
                            'senior_rate_mode' => $seniorRateMode,
                            'senior_rate' => $seniorRate,
                        ];
                    }
                    if ($id < 1) {
                        $error = 'Invalid service.';
                    } elseif (!$canEditServicesDirectly) {
                        (new ChangeApprovalRequest())->create('services', 'update', $id, $serviceData, (int)$_SESSION['user_id']);
                        $success = 'Service edit submitted for Admin or Head Manager approval.';
                    } else {
                        $roomColumn = $pdo->query("SHOW COLUMNS FROM services LIKE 'default_room_id'")->fetch(PDO::FETCH_ASSOC);
                        $roomDaysColumn = $pdo->query("SHOW COLUMNS FROM services LIKE 'default_room_days'")->fetch(PDO::FETCH_ASSOC);
                        if ($category === 'chapel') $pdo->beginTransaction();
                        if ($roomColumn && $roomDaysColumn) {
                            $stmt = $pdo->prepare("UPDATE services SET name=?, code=?, description=?, category=?, price=?, unit=?, duration_hours=?, display_order=?, default_room_id=?, default_room_days=?, is_active=?, is_customizable=? WHERE id=?");
                            $stmt->execute([$name, $code, $description, $category, $price, $unit, $duration, $displayOrder, $defaultRoomId, $defaultRoomDays, $isActive, $isCustom, $id]);
                        } else {
                            $stmt = $pdo->prepare("UPDATE services SET name=?, code=?, description=?, category=?, price=?, unit=?, duration_hours=?, display_order=?, is_active=?, is_customizable=? WHERE id=?");
                            $stmt->execute([$name, $code, $description, $category, $price, $unit, $duration, $displayOrder, $isActive, $isCustom, $id]);
                        }
                        if ($category === 'chapel') {
                            updateServiceRoomPricing($pdo, $defaultRoomId, $roomCapacity, $roomAirconType, $roomFeatures, $regularRateInput, $discountedRate, $discountEnabled, $discountType, $discountValueInput, $discountDuration, $seniorRateMode, $seniorRate);
                            if ($pdo->inTransaction()) $pdo->commit();
                        }
                        $success = 'Service updated successfully.';
                    }
                }
            } elseif ($action === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id < 1) {
                    $error = 'Invalid service.';
                } elseif (!$canEditServicesDirectly) {
                    (new ChangeApprovalRequest())->create('services', 'delete', $id, [], (int)$_SESSION['user_id']);
                    $success = 'Service deletion submitted for Admin or Head Manager approval.';
                } else {
                    $stmt = $pdo->prepare("DELETE FROM services WHERE id=?");
                    $stmt->execute([$id]);
                    $success = 'Service deleted.';
                }
            } elseif ($action === 'toggle') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id < 1) {
                    $error = 'Invalid service.';
                } elseif (!$canEditServicesDirectly) {
                    $stmt = $pdo->prepare('SELECT * FROM services WHERE id=?');
                    $stmt->execute([$id]);
                    $serviceData = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (!$serviceData) {
                        $error = 'Service not found.';
                    } else {
                        $serviceData['is_active'] = 1 - (int)$serviceData['is_active'];
                        unset($serviceData['id'], $serviceData['created_at'], $serviceData['updated_at'], $serviceData['created_by']);
                        (new ChangeApprovalRequest())->create('services', 'update', $id, $serviceData, (int)$_SESSION['user_id']);
                        $success = 'Service status change submitted for Admin or Head Manager approval.';
                    }
                } else {
                    $stmt = $pdo->prepare("UPDATE services SET is_active = 1 - is_active WHERE id=?");
                    $stmt->execute([$id]);
                    $success = 'Service status updated.';
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = in_array($action, ['room_create', 'room_update'], true)
                ? 'A room with that code or name may already exist, or a database error occurred.'
                : 'A service with that code may already exist, or a database error occurred.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Service change failed: ' . $e->getMessage());
            $error = 'Unable to process the service change.';
        }
    }
}

// ---------------------------------------------------------------------
// Fetch data
// ---------------------------------------------------------------------
$rooms = [];
if ($roomSchemaReady) {
    try {
        $rooms = $pdo->query("SELECT id, room_code, name, room_description, capacity, aircon_type, features, daily_rate, discounted_rate, regular_rate, senior_rate, discount_enabled, discount_type, discount_value, discount_duration_days, senior_rate_mode, room_status, room_type FROM chapels ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Chapel room lookup failed: ' . $e->getMessage());
        $error = 'Unable to load chapel rooms.';
    }
}

$services = $pdo->query("SELECT * FROM services ORDER BY category, display_order, name")->fetchAll(PDO::FETCH_ASSOC);

$totalServices  = count($services);
$activeServices = count(array_filter($services, fn($s) => (int)$s['is_active'] === 1));
$inactiveServices = $totalServices - $activeServices;
$categoriesCount = count(array_unique(array_column($services, 'category')));
$activeTab = ($_POST['tab'] ?? $_GET['tab'] ?? '') === 'rooms' ? 'rooms' : 'services';

$currentPage = 'services';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container">

    <div class="page-header">
        <div style="display:flex;align-items:center;justify-content:space-between;width:100%">
            <div>
                <h2>Service Management</h2>
                <p class="text-light">Manage funeral services and chapel room accommodation</p>
            </div>
            <?php if ($canCreateServices && $activeTab === 'services'): ?>
            <button class="svc-btn svc-btn-gold" onclick="openModal('addServiceModal')">+ Add New Service</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($error !== ''): ?><div class="svc-message svc-message-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
    <?php if ($success !== ''): ?><div class="svc-message svc-message-success" role="status"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>

    <div class="svc-tabs" role="tablist" aria-label="Service management sections">
        <button type="button" class="svc-tab <?php echo $activeTab === 'services' ? 'active' : ''; ?>" role="tab" aria-selected="<?php echo $activeTab === 'services' ? 'true' : 'false'; ?>" onclick="selectServiceTab('services')">Funeral Services</button>
        <button type="button" class="svc-tab <?php echo $activeTab === 'rooms' ? 'active' : ''; ?>" role="tab" aria-selected="<?php echo $activeTab === 'rooms' ? 'true' : 'false'; ?>" onclick="selectServiceTab('rooms')">Chapel Rooms</button>
    </div>

    <section id="funeralServicesPanel" class="svc-tab-panel" role="tabpanel" <?php echo $activeTab === 'services' ? '' : 'hidden'; ?>>
    <!-- Stats Row -->
    <div class="svc-stats-row">
        <div class="svc-stat">
            <div><div class="svc-stat-lbl">Total Services</div><div class="svc-stat-val"><?php echo $totalServices; ?></div></div>
        </div>
        <div class="svc-stat">
            <div><div class="svc-stat-lbl">Active Services</div><div class="svc-stat-val" style="color:#22c55e;"><?php echo $activeServices; ?></div></div>
        </div>
        <div class="svc-stat">
            <div><div class="svc-stat-lbl">Inactive Services</div><div class="svc-stat-val" style="color:#ef4444;"><?php echo $inactiveServices; ?></div></div>
        </div>
        <div class="svc-stat">
            <div><div class="svc-stat-lbl">Categories</div><div class="svc-stat-val"><?php echo $categoriesCount; ?></div></div>
        </div>
    </div>

    <!-- Service List -->
    <div class="svc-card">
        <div class="svc-card-header">
            <div class="svc-card-title">Service List</div>
            <div style="display:flex;gap:8px;">
                <?php if ($canCreateServices): ?><button class="svc-btn svc-btn-outline" type="button" onclick="openModal('addCategoryModal')">+ Add Category</button><?php endif; ?>
                <?php if ($canCreateServices): ?><button class="svc-btn svc-btn-gold" onclick="openModal('addServiceModal')">+ Add Service</button><?php endif; ?>
                <button class="svc-sm-btn" onclick="window.location.reload()">↻ Refresh</button>
            </div>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <div style="font-size:0.82rem;color:#666;">Show
                <select id="pageSizeSelect" class="svc-select" onchange="renderTable()"><option>10</option><option>25</option><option>50</option><option>All</option></select>
                entries
            </div>
            <div class="svc-filter-search">
                <input type="text" id="svcSearch" class="svc-search-input" placeholder="Search services..." oninput="renderTable()">
            </div>
        </div>

        <div style="overflow-x:auto;">
            <table class="svc-table" id="svcTable">
                <thead>
                    <tr>
                        <th>#</th><th>Service Name</th><th>Code</th><th>Category</th>
                        <th>Price</th><th>Unit</th><th>Status</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="svcTableBody"></tbody>
            </table>
        </div>
        <div class="no-data" id="svcNoData" style="display:none;">No services found.</div>
    </div>
    </section>

    <section id="chapelRoomsPanel" class="svc-tab-panel" role="tabpanel" <?php echo $activeTab === 'rooms' ? '' : 'hidden'; ?>>
        <div class="svc-card">
            <div class="svc-card-header">
                <div>
                    <div class="svc-card-title">Chapel Rooms</div>
                    <div class="svc-room-note">Rates configured for each room are used for new accommodation charges; saved reservation totals are retained.</div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                    <?php if ($roomSchemaReady && canBtn('services', 'create')): ?><button type="button" class="svc-btn svc-btn-gold" onclick="openRoomModal()">+ Add Room</button><?php endif; ?>
                    <button type="button" class="svc-sm-btn" onclick="window.location.reload()">↻ Refresh</button>
                </div>
            </div>
            <div class="svc-room-filters">
                <input type="search" id="roomSearch" class="svc-search-input" placeholder="Search room code, name, or description" oninput="renderRoomTable()">
                <select id="roomStatusFilter" class="svc-select" onchange="renderRoomTable()">
                    <option value="">All statuses</option>
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </div>
            <div style="overflow-x:auto;">
                <table class="svc-table">
                    <thead>
                        <tr><th>Room Code</th><th>Room Name</th><th>Description</th><th>Discounted / Day</th><th>Regular / Day</th><th>Senior / Day</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody id="roomTableBody"></tbody>
                </table>
            </div>
            <div class="no-data" id="roomNoData" style="display:none;">No chapel rooms found.</div>
        </div>
    </section>
</div>

<?php if ($canEditServices && $roomSchemaReady): ?>
<div class="modal" id="addRoomModal" role="dialog" aria-modal="true" aria-labelledby="addRoomTitle">
    <div class="modal-content dr-modal-content service-modal-content">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="action" value="room_create">
            <input type="hidden" name="tab" value="rooms">
            <div class="dr-modal-hero">
                <div class="dr-modal-hero-inner">
                    <div class="dr-modal-hero-icon" aria-hidden="true">+</div>
                    <div class="dr-modal-hero-text">
                        <h3 class="dr-modal-title" id="addRoomTitle">Add Chapel Room</h3>
                        <p class="dr-modal-subtitle">Add a room and configure its daily accommodation rates.</p>
                    </div>
                    <button type="button" class="dr-modal-close" onclick="closeModal('addRoomModal')" aria-label="Close">&times;</button>
                </div>
                <div class="dr-modal-hero-accent" aria-hidden="true"></div>
            </div>
            <div class="dr-modal-body service-modal-body">
                <div class="dr-grid dr-grid-2">
                    <div class="dr-field">
                        <label for="addRoomCode">Room Code <span class="req">*</span></label>
                        <input type="text" name="room_code" id="addRoomCode" class="dr-input" maxlength="30" pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,29}" required>
                    </div>
                    <div class="dr-field">
                        <label for="addRoomName">Room Name <span class="req">*</span></label>
                        <!-- Any new name; the unused default names are offered as suggestions and prefill their rates. -->
                        <input type="text" name="room_name" id="addRoomName" class="dr-input" required maxlength="100" list="roomNameSuggestions" placeholder="e.g., Room H" autocomplete="off" oninput="applyRoomDefaults()">
                        <datalist id="roomNameSuggestions">
                            <?php foreach (array_keys($roomDefaults) as $name): ?>
                                <?php if (!in_array($name, array_column($rooms, 'name'), true)): ?>
                                    <option value="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>"></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="dr-field dr-field-full">
                        <label for="addRoomDescription">Description</label>
                        <textarea name="room_description" id="addRoomDescription" class="dr-input dr-textarea" rows="2" maxlength="2000"></textarea>
                    </div>
                    <div class="dr-field"><label for="addDiscountedRate">Discounted Rate / Day</label><div class="svc-money-input"><span>₱</span><input type="number" name="discounted_rate" id="addDiscountedRate" min="0" step="0.01" required></div></div>
                    <div class="dr-field"><label for="addRegularRate">Regular Rate / Day</label><div class="svc-money-input"><span>₱</span><input type="number" name="regular_rate" id="addRegularRate" min="0" step="0.01" required></div></div>
                    <div class="dr-field"><label for="addSeniorRate">Senior Citizen Rate / Day</label><div class="svc-money-input"><span>₱</span><input type="number" name="senior_rate" id="addSeniorRate" min="0" step="0.01" required></div></div>
                    <div class="dr-field">
                        <label for="addRoomStatus">Room Status</label>
                        <select name="room_status" id="addRoomStatus" class="dr-input dr-select"><option>Active</option><option>Inactive</option></select>
                    </div>
                    <div class="dr-field">
                        <label for="addRoomType">Room Type</label>
                        <select name="room_type" id="addRoomType" class="dr-input dr-select">
                            <option value="chapel">Chapel (bookable)</option>
                            <option value="holding">Holding room (temporary wait, not bookable)</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="dr-modal-footer">
                <button type="button" class="svc-btn svc-btn-outline" onclick="closeModal('addRoomModal')">Cancel</button>
                <button type="submit" class="svc-btn svc-btn-gold">Add Room</button>
            </div>
        </form>
    </div>
</div>

<div class="modal" id="editRoomModal" role="dialog" aria-modal="true" aria-labelledby="editRoomTitle">
    <div class="modal-content dr-modal-content service-modal-content">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="action" value="room_update">
            <input type="hidden" name="tab" value="rooms">
            <input type="hidden" name="room_id" id="editRoomId">
            <div class="dr-modal-hero">
                <div class="dr-modal-hero-inner">
                    <div class="dr-modal-hero-icon" aria-hidden="true">&#9998;</div>
                    <div class="dr-modal-hero-text">
                        <h3 class="dr-modal-title" id="editRoomTitle">Edit Chapel Room</h3>
                        <p class="dr-modal-subtitle">Changes affect new room selections and charges; saved reservation totals are retained.</p>
                    </div>
                    <button type="button" class="dr-modal-close" onclick="closeModal('editRoomModal')" aria-label="Close">&times;</button>
                </div>
                <div class="dr-modal-hero-accent" aria-hidden="true"></div>
            </div>
            <div class="dr-modal-body service-modal-body">
                <div class="dr-grid dr-grid-2">
                    <div class="dr-field"><label for="editRoomCode">Room Code <span class="req">*</span></label><input type="text" name="room_code" id="editRoomCode" class="dr-input" maxlength="30" pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,29}" required></div>
                    <div class="dr-field">
                        <label for="editRoomName">Room Name <span class="req">*</span></label>
                        <input type="text" name="room_name" id="editRoomName" class="dr-input" required maxlength="100" autocomplete="off">
                    </div>
                    <div class="dr-field dr-field-full"><label for="editRoomDescription">Description</label><textarea name="room_description" id="editRoomDescription" class="dr-input dr-textarea" rows="2" maxlength="2000"></textarea></div>
                    <div class="dr-field"><label for="editDiscountedRate">Discounted Rate / Day</label><div class="svc-money-input"><span>₱</span><input type="number" name="discounted_rate" id="editDiscountedRate" min="0" step="0.01" required></div></div>
                    <div class="dr-field"><label for="editRegularRate">Regular Rate / Day</label><div class="svc-money-input"><span>₱</span><input type="number" name="regular_rate" id="editRegularRate" min="0" step="0.01" required></div></div>
                    <div class="dr-field"><label for="editSeniorRate">Senior Citizen Rate / Day</label><div class="svc-money-input"><span>₱</span><input type="number" name="senior_rate" id="editSeniorRate" min="0" step="0.01" required></div></div>
                    <div class="dr-field"><label for="editRoomStatus">Room Status</label><select name="room_status" id="editRoomStatus" class="dr-input dr-select"><option>Active</option><option>Inactive</option></select></div>
                    <div class="dr-field"><label for="editRoomType">Room Type</label><select name="room_type" id="editRoomType" class="dr-input dr-select"><option value="chapel">Chapel (bookable)</option><option value="holding">Holding room (temporary wait, not bookable)</option></select></div>
                </div>
            </div>
            <div class="dr-modal-footer">
                <button type="button" class="svc-btn svc-btn-outline" onclick="closeModal('editRoomModal')">Cancel</button>
                <button type="submit" class="svc-btn svc-btn-gold">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="modal" id="viewRoomModal" role="dialog" aria-modal="true" aria-labelledby="viewRoomTitle">
    <div class="modal-content dr-modal-content service-modal-content">
        <div class="dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">&#9432;</div>
                <div class="dr-modal-hero-text"><h3 class="dr-modal-title" id="viewRoomTitle">Chapel Room</h3><p class="dr-modal-subtitle" id="viewRoomCode"></p></div>
                <button type="button" class="dr-modal-close" onclick="closeModal('viewRoomModal')" aria-label="Close">&times;</button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>
        <div class="dr-modal-body service-modal-body">
            <p id="viewRoomDescription"></p>
            <div class="svc-room-detail-rates" id="viewRoomRates"></div>
            <p id="viewRoomStatus"></p>
        </div>
        <div class="dr-modal-footer"><button type="button" class="svc-btn svc-btn-outline" onclick="closeModal('viewRoomModal')">Close</button></div>
    </div>
</div>

<form method="POST" id="toggleRoomForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="action" value="room_toggle">
    <input type="hidden" name="tab" value="rooms">
    <input type="hidden" name="room_id" id="toggleRoomId">
</form>
<?php endif; ?>

<?php if ($isHeadManager): ?>
<form method="POST" id="serviceChangeRequestForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="request_change">
    <input type="hidden" name="request_note" id="serviceRequestNote">
</form>
<?php endif; ?>

<?php if ($canCreateServices): ?>
<!-- Add Service Modal -->
<?php if ($canCreateServices): ?>
<?php $categoryUsage = array_count_values(array_map('strval', array_column($services, 'category'))); ?>
<div class="modal" id="addCategoryModal">
    <div class="modal-content dr-modal-content service-modal-content svc-category-modal">
        <div class="dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">+</div>
                <div class="dr-modal-hero-text">
                    <h3 class="dr-modal-title">Service Categories</h3>
                    <p class="dr-modal-subtitle">Add a category, then choose it when adding or editing a service.</p>
                </div>
                <button type="button" class="dr-modal-close" onclick="closeModal('addCategoryModal')" aria-label="Close">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>

        <div class="dr-modal-body service-modal-body">
            <form method="POST" id="addCategoryForm">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <input type="hidden" name="action" value="add_category">
                <div class="dr-field">
                    <label for="newCategoryName">Category Name <span class="req">*</span></label>
                    <input type="text" name="category_name" id="newCategoryName" class="dr-input" required maxlength="60" placeholder="e.g., Cremation">
                </div>
                <fieldset class="dr-field svc-color-field">
                    <legend>Badge Colour <span class="req">*</span></legend>
                    <div class="svc-color-options">
                        <?php foreach (SERVICE_CATEGORY_PALETTE as $i => $paletteColor): ?>
                            <label class="svc-color-swatch" style="--swatch: <?php echo htmlspecialchars($paletteColor); ?>">
                                <input type="radio" name="category_color" value="<?php echo htmlspecialchars($paletteColor); ?>" <?php echo $i === 0 ? 'checked' : ''; ?> required>
                                <span aria-hidden="true"></span>
                                <span class="svc-sr-only">Colour <?php echo htmlspecialchars($paletteColor); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <div class="svc-category-preview">Preview: <span class="cat-badge" id="newCategoryPreview">New category</span></div>
                <div class="svc-category-actions">
                    <button type="submit" class="svc-btn svc-btn-gold">Add Category</button>
                </div>
            </form>

            <div class="svc-category-list-title">Current categories</div>
            <ul class="svc-category-list">
                <?php foreach ($serviceCategories as $slug => $cat): ?>
                    <?php $used = (int)($categoryUsage[(string)$slug] ?? 0); ?>
                    <li>
                        <span class="cat-badge" style="background:<?php echo htmlspecialchars($cat['color']); ?>1a;color:<?php echo htmlspecialchars($cat['color']); ?>;"><?php echo htmlspecialchars($cat['name']); ?></span>
                        <span class="svc-category-meta"><?php echo $used; ?> service<?php echo $used === 1 ? '' : 's'; ?><?php echo $cat['is_system'] ? ' · built-in' : ''; ?></span>
                        <?php if (!$cat['is_system'] && canBtn('services', 'delete')): ?>
                            <form method="POST" onsubmit="return confirm('Delete the category &quot;<?php echo htmlspecialchars($cat['name'], ENT_QUOTES); ?>&quot;?');">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                <input type="hidden" name="action" value="delete_category">
                                <input type="hidden" name="category_slug" value="<?php echo htmlspecialchars($slug); ?>">
                                <button type="submit" class="svc-sm-btn" <?php echo $used > 0 ? 'disabled title="Still used by a service"' : ''; ?>>Delete</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal" id="addServiceModal">
    <div class="modal-content dr-modal-content service-modal-content">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="create">

            <div class="dr-modal-hero">
                <div class="dr-modal-hero-inner">
                    <div class="dr-modal-hero-icon" aria-hidden="true">+</div>
                    <div class="dr-modal-hero-text">
                        <h3 class="dr-modal-title">Add New Service</h3>
                        <p class="dr-modal-subtitle">Create a service item and assign its details.</p>
                    </div>
                    <button type="button" class="dr-modal-close" onclick="closeModal('addServiceModal')" aria-label="Close">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                </div>
                <div class="dr-modal-hero-accent" aria-hidden="true"></div>
            </div>

            <div class="dr-modal-body service-modal-body">
                <div class="dr-grid dr-grid-2">
                    <div class="dr-field">
                        <label>Service Name <span class="req">*</span></label>
                        <input type="text" name="name" class="dr-input" required placeholder="e.g., Standard Embalming">
                    </div>
                    <div class="dr-field">
                        <label>Service Code <span class="req">*</span></label>
                        <input type="text" name="code" class="dr-input" required placeholder="e.g., EMB-001">
                    </div>
                </div>

                <div class="dr-field" style="margin-top:12px;">
                    <label>Description</label>
                    <textarea name="description" class="dr-input dr-textarea" rows="3" placeholder="Describe the service in detail"></textarea>
                </div>

                <div class="dr-grid dr-grid-2" style="margin-top:12px;">
                    <div class="dr-field">
                        <label>Category <span class="req">*</span></label>
                        <select name="category" id="addServiceCategory" class="dr-input dr-select" required>
                            <?php foreach ($categoryLabels as $key => $label): ?>
                                <option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="dr-field">
                        <label id="addSvcPriceLabel">Base Price <span class="req">*</span></label>
                        <input type="number" step="0.01" name="price" id="addSvcPrice" class="dr-input" required placeholder="0.00">
                    </div>
                    <div class="dr-field">
                        <label>Unit</label>
                        <input type="text" name="unit" id="addSvcUnit" class="dr-input" value="service">
                    </div>
                    <div class="dr-field service-room-field" id="addServiceRoomField" style="display:none;">
                        <label>Room <span class="req">*</span></label>
                        <select name="default_room_id" id="addServiceRoom" class="dr-input dr-select" onchange="loadServiceRoomProfile('add_'); loadServiceRoomPricing('add_')" disabled>
                            <option value="">Select room</option>
                            <?php foreach ($rooms as $room): if (strtolower((string)$room['room_status']) !== 'active' || ($room['room_type'] ?? '') === 'holding') continue; ?>
                                <option value="<?php echo (int)$room['id']; ?>" data-capacity="<?php echo (int)($room['capacity'] ?? 0); ?>" data-aircon="<?php echo htmlspecialchars((string)($room['aircon_type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-features="<?php echo htmlspecialchars((string)($room['features'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($room['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="dr-grid dr-grid-2 service-room-profile" id="addServiceRoomProfile" style="display:none;margin-top:12px;">
                    <div class="dr-field">
                        <label>Capacity (guests) <span class="req">*</span></label>
                        <input type="number" name="room_capacity" id="addServiceRoomCapacity" class="dr-input" min="1" max="10000" disabled>
                    </div>
                    <div class="dr-field">
                        <label>Aircon Type <span class="req">*</span></label>
                        <select name="room_aircon_type" id="addServiceRoomAircon" class="dr-input dr-select" disabled>
                            <option value="">Select type</option>
                            <option value="Aircon">Aircon</option>
                            <option value="Non-Aircon">Non-Aircon</option>
                        </select>
                    </div>
                    <div class="dr-field" style="grid-column:1/-1;">
                        <label>Amenities</label>
                        <textarea name="room_features" id="addServiceRoomFeatures" class="dr-input dr-textarea" rows="2" maxlength="1000" placeholder="Comma-separated, e.g., viewing area, sound system" disabled></textarea>
                    </div>
                </div>

                <section class="service-room-pricing" id="addRoomPricing" style="display:none;margin-top:16px;">
                    <h4>Room Pricing Configuration</h4>
                    <div class="dr-grid dr-grid-2">
                        <div class="dr-field">
                            <label>Regular Rate / Day (₱) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" name="regular_rate" id="addRoomRegularRate" class="dr-input" required disabled>
                        </div>
                        <div class="dr-field">
                            <label>Enable Discount</label>
                            <label class="service-discount-toggle">
                                <input type="checkbox" name="discount_enabled" id="addRoomDiscountEnabled" checked disabled>
                                <span aria-hidden="true"></span><span>Enable discounted rate</span>
                            </label>
                        </div>
                        <div class="dr-field">
                            <label>Discount Type <span class="req">*</span></label>
                            <select name="discount_type" id="addRoomDiscountType" class="dr-input dr-select" required disabled>
                                <option value="percentage">Percentage (%)</option>
                                <option value="fixed">Fixed Amount (₱)</option>
                            </select>
                        </div>
                        <div class="dr-field">
                            <label>Discount Value <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" name="discount_value" id="addRoomDiscountValue" class="dr-input" required disabled>
                        </div>
                        <div class="dr-field">
                            <label>Discount Duration (Days) <span class="req">*</span></label>
                            <input type="number" min="1" max="365" step="1" name="discount_duration_days" id="addRoomDiscountDuration" class="dr-input" value="4" required disabled>
                        </div>
                        <div class="dr-field">
                            <label>Discounted Rate / Day (₱)</label>
                            <input type="number" step="0.01" id="addRoomDiscountedRate" class="dr-input" readonly disabled>
                        </div>
                        <div class="dr-field">
                            <label>Senior Citizen Rate / Day (₱) <span class="req">*</span></label>
                            <select name="senior_rate_mode" id="addRoomSeniorMode" class="dr-input dr-select" required disabled>
                                <option value="automatic">Automatic (use room senior rate)</option>
                                <option value="manual">Manual</option>
                            </select>
                        </div>
                        <div class="dr-field">
                            <label>Senior Rate / Day (₱) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" name="senior_rate" id="addRoomSeniorRate" class="dr-input" required disabled>
                        </div>
                    </div>
                </section>

                <div class="dr-grid dr-grid-2" style="margin-top:12px;">
                    <div class="dr-field">
                        <label>Duration (hours)</label>
                        <input type="number" name="duration_hours" class="dr-input" value="0">
                    </div>
                    <div class="dr-field">
                        <label>Display Order</label>
                        <input type="number" name="display_order" class="dr-input" value="0">
                    </div>
                </div>

                <div class="dr-grid dr-grid-2" style="margin-top:12px;">
                    <label class="chk"><input type="checkbox" name="is_active" checked> Active (available for use)</label>
                    <label class="chk"><input type="checkbox" name="is_customizable"> Customizable in packages</label>
                </div>
            </div>

            <div class="dr-modal-footer">
                <button type="button" class="svc-btn svc-btn-outline" onclick="closeModal('addServiceModal')">Cancel</button>
                <button type="submit" class="svc-btn svc-btn-gold">Create Service</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Edit Service Modal -->
<div class="modal" id="editServiceModal">
    <div class="modal-content dr-modal-content service-modal-content">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editSvcId">

            <div class="dr-modal-hero">
                <div class="dr-modal-hero-inner">
                    <div class="dr-modal-hero-icon" aria-hidden="true">✎</div>
                    <div class="dr-modal-hero-text">
                        <h3 class="dr-modal-title">Edit Service</h3>
                        <p class="dr-modal-subtitle">Update the selected service item.</p>
                    </div>
                    <button type="button" class="dr-modal-close" onclick="closeModal('editServiceModal')" aria-label="Close">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                </div>
                <div class="dr-modal-hero-accent" aria-hidden="true"></div>
            </div>

            <div class="dr-modal-body service-modal-body">
                <div class="dr-grid dr-grid-2">
                    <div class="dr-field"><label>Service Name</label><input type="text" name="name" id="editSvcName" class="dr-input" required></div>
                    <div class="dr-field"><label>Service Code</label><input type="text" name="code" id="editSvcCode" class="dr-input" required></div>
                </div>

                <div class="dr-field" style="margin-top:12px;"><label>Description</label><textarea name="description" id="editSvcDesc" class="dr-input dr-textarea" rows="3"></textarea></div>

                <div class="dr-grid dr-grid-2" style="margin-top:12px;">
                    <div class="dr-field">
                        <label>Category</label>
                        <select name="category" id="editSvcCategory" class="dr-input dr-select">
                            <?php foreach ($categoryLabels as $key => $label): ?>
                                <option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="dr-field"><label id="editSvcPriceLabel">Price</label><input type="number" step="0.01" name="price" id="editSvcPrice" class="dr-input" required></div>
                    <div class="dr-field"><label>Unit</label><input type="text" name="unit" id="editSvcUnit" class="dr-input"></div>
                    <div class="dr-field service-room-field" id="editServiceRoomField" style="display:none;">
                        <label>Room <span class="req">*</span></label>
                        <select name="default_room_id" id="editServiceRoom" class="dr-input dr-select" onchange="loadServiceRoomProfile('edit_'); loadServiceRoomPricing('edit_')" disabled>
                            <option value="">Select room</option>
                            <?php foreach ($rooms as $room): ?>
                                <option value="<?php echo (int)$room['id']; ?>" data-capacity="<?php echo (int)($room['capacity'] ?? 0); ?>" data-aircon="<?php echo htmlspecialchars((string)($room['aircon_type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-features="<?php echo htmlspecialchars((string)($room['features'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($room['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="dr-grid dr-grid-2 service-room-profile" id="editServiceRoomProfile" style="display:none;margin-top:12px;">
                    <div class="dr-field">
                        <label>Capacity (guests) <span class="req">*</span></label>
                        <input type="number" name="room_capacity" id="editServiceRoomCapacity" class="dr-input" min="1" max="10000" disabled>
                    </div>
                    <div class="dr-field">
                        <label>Aircon Type <span class="req">*</span></label>
                        <select name="room_aircon_type" id="editServiceRoomAircon" class="dr-input dr-select" disabled>
                            <option value="">Select type</option>
                            <option value="Aircon">Aircon</option>
                            <option value="Non-Aircon">Non-Aircon</option>
                        </select>
                    </div>
                    <div class="dr-field" style="grid-column:1/-1;">
                        <label>Amenities</label>
                        <textarea name="room_features" id="editServiceRoomFeatures" class="dr-input dr-textarea" rows="2" maxlength="1000" placeholder="Comma-separated, e.g., viewing area, sound system" disabled></textarea>
                    </div>
                </div>

                <section class="service-room-pricing" id="editRoomPricing" style="display:none;margin-top:16px;">
                    <h4>Room Pricing Configuration</h4>
                    <div class="dr-grid dr-grid-2">
                        <div class="dr-field">
                            <label>Regular Rate / Day (₱) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" name="regular_rate" id="editRoomRegularRate" class="dr-input" required disabled>
                        </div>
                        <div class="dr-field">
                            <label>Enable Discount</label>
                            <label class="service-discount-toggle">
                                <input type="checkbox" name="discount_enabled" id="editRoomDiscountEnabled" checked disabled>
                                <span aria-hidden="true"></span><span>Enable discounted rate</span>
                            </label>
                        </div>
                        <div class="dr-field">
                            <label>Discount Type <span class="req">*</span></label>
                            <select name="discount_type" id="editRoomDiscountType" class="dr-input dr-select" required disabled>
                                <option value="percentage">Percentage (%)</option>
                                <option value="fixed">Fixed Amount (₱)</option>
                            </select>
                        </div>
                        <div class="dr-field">
                            <label>Discount Value <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" name="discount_value" id="editRoomDiscountValue" class="dr-input" required disabled>
                        </div>
                        <div class="dr-field">
                            <label>Discount Duration (Days) <span class="req">*</span></label>
                            <input type="number" min="1" max="365" step="1" name="discount_duration_days" id="editRoomDiscountDuration" class="dr-input" value="4" required disabled>
                        </div>
                        <div class="dr-field">
                            <label>Discounted Rate / Day (₱)</label>
                            <input type="number" step="0.01" id="editRoomDiscountedRate" class="dr-input" readonly disabled>
                        </div>
                        <div class="dr-field">
                            <label>Senior Citizen Rate / Day (₱) <span class="req">*</span></label>
                            <select name="senior_rate_mode" id="editRoomSeniorMode" class="dr-input dr-select" required disabled>
                                <option value="automatic">Automatic (use room senior rate)</option>
                                <option value="manual">Manual</option>
                            </select>
                        </div>
                        <div class="dr-field">
                            <label>Senior Rate / Day (₱) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" name="senior_rate" id="editRoomSeniorRate" class="dr-input" required disabled>
                        </div>
                    </div>
                </section>

                <div class="dr-grid dr-grid-2" style="margin-top:12px;">
                    <div class="dr-field"><label>Duration (hours)</label><input type="number" name="duration_hours" id="editSvcDuration" class="dr-input"></div>
                    <div class="dr-field"><label>Display Order</label><input type="number" name="display_order" id="editSvcOrder" class="dr-input"></div>
                </div>

                <div class="dr-grid dr-grid-2" style="margin-top:12px;">
                    <label class="chk"><input type="checkbox" name="is_active" id="editSvcActive"> Active</label>
                    <label class="chk"><input type="checkbox" name="is_customizable" id="editSvcCustom"> Customizable in packages</label>
                </div>
            </div>

            <div class="dr-modal-footer">
                <button type="button" class="svc-btn svc-btn-outline" onclick="closeModal('editServiceModal')">Cancel</button>
                <button type="submit" class="svc-btn svc-btn-gold">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete form (hidden) -->
<form method="POST" id="deleteSvcForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" id="deleteSvcId">
</form>

<!-- Toggle form (hidden) -->
<form method="POST" id="toggleSvcForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="toggle">
    <input type="hidden" name="id" id="toggleSvcId">
</form>

<script>
const svcData = <?php echo json_encode($services); ?>;
const roomData = <?php echo json_encode($rooms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
const roomDefaults = <?php echo json_encode($roomDefaults, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
const activeTab = <?php echo json_encode($activeTab); ?>;
const categoryLabels = <?php echo json_encode($categoryLabels); ?>;
const categoryColors = <?php echo json_encode(array_map(static function ($c) { return $c['color']; }, $serviceCategories), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

// Add Category: live badge preview (name + chosen colour).
(function initCategoryPreview() {
    const form = document.getElementById('addCategoryForm');
    const preview = document.getElementById('newCategoryPreview');
    if (!form || !preview) return;
    const update = () => {
        const name = form.querySelector('[name="category_name"]').value.trim();
        const color = (form.querySelector('[name="category_color"]:checked') || {}).value || '#6b7280';
        preview.textContent = name || 'New category';
        preview.style.background = color + '1a';
        preview.style.color = color;
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
})();
const isAdmin = <?php echo $isAdmin ? 'true' : 'false'; ?>;
const canEditServices = <?php echo $canEditServices ? 'true' : 'false'; ?>;
const isHeadManager = <?php echo $isHeadManager ? 'true' : 'false'; ?>;

function requestServiceChange() {
    const note = prompt('Describe the service update you want Admin to review:');
    if (!note || !note.trim()) return;
    document.getElementById('serviceRequestNote').value = note.trim();
    document.getElementById('serviceChangeRequestForm').submit();
}

function toggleServiceRoomField(selectId, fieldId, profileId, prefix) {
    const categorySelect = document.getElementById(selectId);
    const roomField = document.getElementById(fieldId);
    if (!categorySelect || !roomField) return;
    const showRoom = (categorySelect.value === 'chapel');
    const roomSelect = roomField.querySelector('select');
    const profile = document.getElementById(profileId);
    const idPrefix = prefix === 'edit_' ? 'edit' : 'add';
    const priceLabel = document.getElementById(idPrefix + 'SvcPriceLabel');
    roomField.style.display = showRoom ? 'block' : 'none';
    if (priceLabel) {
        priceLabel.textContent = showRoom
            ? (idPrefix === 'edit' ? 'Regular Rate / Day *' : 'Regular Price / Day *')
            : (idPrefix === 'edit' ? 'Price' : 'Base Price *');
    }
    if (roomSelect) {
        roomSelect.disabled = !showRoom;
        roomSelect.required = showRoom;
    }
    if (profile) {
        profile.style.display = showRoom ? 'grid' : 'none';
        profile.querySelectorAll('input, select, textarea').forEach(field => {
            field.disabled = !showRoom;
            field.required = showRoom && field.name !== 'room_features';
        });
    }
    if (!showRoom && roomSelect) roomSelect.value = '';
    if (showRoom && prefix) {
        loadServiceRoomProfile(prefix);
        loadServiceRoomPricing(prefix);
    } else if (prefix) {
        loadServiceRoomPricing(prefix);
    }
}

function loadServiceRoomProfile(prefix) {
    const idPrefix = prefix === 'edit_' ? 'edit' : 'add';
    const roomSelect = document.getElementById(idPrefix + 'ServiceRoom');
    if (!roomSelect) return;
    const option = roomSelect.options[roomSelect.selectedIndex];
    const capacity = document.getElementById(idPrefix + 'ServiceRoomCapacity');
    const aircon = document.getElementById(idPrefix + 'ServiceRoomAircon');
    const features = document.getElementById(idPrefix + 'ServiceRoomFeatures');
    if (!option || !option.value) {
        if (capacity) capacity.value = '';
        if (aircon) aircon.value = '';
        if (features) features.value = '';
        return;
    }
    if (capacity) capacity.value = option.dataset.capacity || '';
    if (aircon) aircon.value = option.dataset.aircon || '';
    if (features) features.value = option.dataset.features || '';
}

function openModal(id) { document.getElementById(id).style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }

function money(n) { return '\u20b1' + (Number(n) || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2}); }
function escapeRoomHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
}

function selectServiceTab(tab) {
    const showRooms = tab === 'rooms';
    document.getElementById('funeralServicesPanel').hidden = showRooms;
    document.getElementById('chapelRoomsPanel').hidden = !showRooms;
    document.querySelectorAll('.svc-tab').forEach(button => {
        const selected = button.textContent.trim() === (showRooms ? 'Chapel Rooms' : 'Funeral Services');
        button.classList.toggle('active', selected);
        button.setAttribute('aria-selected', selected ? 'true' : 'false');
    });
    const url = new URL(window.location.href);
    url.searchParams.set('tab', showRooms ? 'rooms' : 'services');
    window.history.replaceState({}, '', url);
}

function getNextRoomCode() {
    const highest = roomData.reduce((max, room) => {
        const match = String(room.room_code || '').match(/^CHP-(\d+)$/i);
        return match ? Math.max(max, parseInt(match[1], 10)) : max;
    }, 0);
    return 'CHP-' + String(highest + 1).padStart(3, '0');
}

function openRoomModal() {
    document.getElementById('addRoomCode').value = getNextRoomCode();
    document.getElementById('addRoomName').value = '';
    document.getElementById('addRoomDescription').value = '';
    document.getElementById('addDiscountedRate').value = '';
    document.getElementById('addRegularRate').value = '';
    document.getElementById('addSeniorRate').value = '';
    document.getElementById('addRoomStatus').value = 'Active';
    document.getElementById('addRoomType').value = 'chapel';
    openModal('addRoomModal');
}

function applyRoomDefaults() {
    // Only a default room name (from the suggestions) prefills rates; a new name keeps what was typed.
    const defaults = roomDefaults[document.getElementById('addRoomName').value.trim()];
    if (!defaults) return;
    document.getElementById('addDiscountedRate').value = defaults.discounted_rate ?? '';
    document.getElementById('addRegularRate').value = defaults.regular_rate ?? '';
    document.getElementById('addSeniorRate').value = defaults.senior_rate ?? '';
    document.getElementById('addRoomDescription').value = defaults.description || '';
}

function renderRoomTable() {
    const query = (document.getElementById('roomSearch').value || '').trim().toLowerCase();
    const status = document.getElementById('roomStatusFilter').value;
    const rows = roomData.filter(room => {
        const searchable = [room.room_code, room.name, room.room_description].join(' ').toLowerCase();
        return (!query || searchable.includes(query)) && (!status || room.room_status === status);
    });
    const tbody = document.getElementById('roomTableBody');
    tbody.innerHTML = '';
    document.getElementById('roomNoData').style.display = rows.length ? 'none' : 'block';
    rows.forEach(room => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="room-code">${escapeRoomHtml(room.room_code)}</td>
            <td><div class="svc-name">${escapeRoomHtml(room.name)}</div>${room.room_type === 'holding' ? '<span class="svc-status-badge inactive">Holding room</span>' : ''}</td>
            <td>${escapeRoomHtml(room.room_description || '—')}</td>
            <td>${money(room.discounted_rate)}</td>
            <td>${money(room.regular_rate)}</td>
            <td>${money(room.senior_rate)}</td>
            <td><span class="svc-status-badge ${room.room_status === 'Active' ? 'active' : 'inactive'}">${escapeRoomHtml(room.room_status)}</span></td>
            <td class="room-actions">
                <button type="button" class="svc-action view" onclick="viewRoom(${Number(room.id)})" title="View room">View</button>
                ${window.userCan('services', 'edit') ? `<button type="button" class="svc-action record-action-btn edit" onclick="editRoom(${Number(room.id)})" title="Edit room">Edit</button>` : ''}
                <button type="button" class="svc-action view${window.userCan('services', 'edit') ? '' : ' perm-hidden'}" onclick="toggleRoom(${Number(room.id)}, '${room.room_status === 'Active' ? 'deactivate' : 'activate'}')" title="${room.room_status === 'Active' ? 'Deactivate' : 'Activate'} room">${room.room_status === 'Active' ? 'Deactivate' : 'Activate'}</button>
            </td>`;
        tbody.appendChild(tr);
    });
}

function viewRoom(id) {
    const room = roomData.find(item => Number(item.id) === id);
    if (!room) return;
    const discountDays = Math.max(1, Number(room.discount_duration_days) || 4);
    document.getElementById('viewRoomTitle').textContent = room.name;
    document.getElementById('viewRoomCode').textContent = room.room_code;
    document.getElementById('viewRoomDescription').textContent = room.room_description || 'No description provided.';
    document.getElementById('viewRoomRates').innerHTML = `
        <div><span>${Number(room.discount_enabled) === 1 ? `Discounted / day (first ${discountDays} days)` : 'Discounted rate (disabled)'}</span><strong>${money(room.discounted_rate)}</strong></div>
        <div><span>${Number(room.discount_enabled) === 1 ? `Regular / day (from day ${discountDays + 1})` : 'Regular / day'}</span><strong>${money(room.regular_rate)}</strong></div>
        <div><span>Senior citizen / day</span><strong>${money(room.senior_rate)}</strong></div>`;
    document.getElementById('viewRoomStatus').textContent = 'Status: ' + room.room_status;
    openModal('viewRoomModal');
}

function editRoom(id) {
    const room = roomData.find(item => Number(item.id) === id);
    if (!room) return;
    document.getElementById('editRoomId').value = room.id;
    document.getElementById('editRoomCode').value = room.room_code || '';
    document.getElementById('editRoomName').value = room.name || '';
    document.getElementById('editRoomDescription').value = room.room_description || '';
    document.getElementById('editDiscountedRate').value = room.discounted_rate;
    document.getElementById('editRegularRate').value = room.regular_rate;
    document.getElementById('editSeniorRate').value = room.senior_rate;
    document.getElementById('editRoomStatus').value = room.room_status;
    document.getElementById('editRoomType').value = room.room_type === 'holding' ? 'holding' : 'chapel';
    openModal('editRoomModal');
}

function toggleRoom(id, action) {
    const verb = action === 'deactivate' ? 'deactivate' : 'activate';
    if (!confirm(`Are you sure you want to ${verb} this room? Existing reservations will remain unchanged.`)) return;
    document.getElementById('toggleRoomId').value = id;
    document.getElementById('toggleRoomForm').submit();
}

function renderTable() {
    const q = (document.getElementById('svcSearch').value || '').toLowerCase();
    const sizeSel = document.getElementById('pageSizeSelect').value;
    let rows = svcData.filter(s => !q || s.name.toLowerCase().includes(q) || (s.description||'').toLowerCase().includes(q) || s.code.toLowerCase().includes(q));
    if (sizeSel !== 'All') rows = rows.slice(0, parseInt(sizeSel));

    const tbody = document.getElementById('svcTableBody');
    tbody.innerHTML = '';
    document.getElementById('svcNoData').style.display = rows.length ? 'none' : 'block';

    rows.forEach((s, idx) => {
        const catColor = categoryColors[s.category] || '#6b7280';
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${idx+1}</td>
            <td><div class="svc-name">${s.name}</div>${s.description ? `<div class="svc-desc">${s.description.substring(0,60)}</div>` : ''}</td>
            <td style="color:#d4a90a;font-weight:600;">${s.code}</td>
            <td><span class="cat-badge" style="background:${catColor}1a;color:${catColor};">${categoryLabels[s.category]||s.category}</span></td>
            <td class="svc-price">${money(s.price)}</td>
            <td>${s.unit}</td>
            <td><span class="svc-status-badge ${parseInt(s.is_active) ? 'active':'inactive'}">${parseInt(s.is_active) ? 'Active':'Inactive'}</span></td>
            <td>
                ${canEditServices && window.userCan('services', 'edit') ? `
                <button type="button" class="svc-action record-action-btn edit" onclick="openEditModal(${s.id})" title="Edit">Edit</button>
                <button class="svc-action view" onclick="toggleSvc(${s.id})" title="Toggle status">⇄</button>` : ''}
                ${canEditServices && window.userCan('services', 'delete') ? `
                <button type="button" class="svc-action record-action-btn delete" onclick="deleteSvc(${s.id})" title="Delete">Delete</button>` : ''}
            </td>`;
        tbody.appendChild(tr);
    });
}

function openEditModal(id) {
    const s = svcData.find(x => parseInt(x.id) === id);
    if (!s) return;
    document.getElementById('editSvcId').value = s.id;
    document.getElementById('editSvcName').value = s.name;
    document.getElementById('editSvcCode').value = s.code;
    document.getElementById('editSvcDesc').value = s.description || '';
    document.getElementById('editSvcCategory').value = s.category;
    document.getElementById('editSvcPrice').value = s.price;
    document.getElementById('editSvcUnit').value = s.unit;
    document.getElementById('editSvcDuration').value = s.duration_hours;
    document.getElementById('editSvcOrder').value = s.display_order;
    document.getElementById('editSvcActive').checked = parseInt(s.is_active) === 1;
    document.getElementById('editSvcCustom').checked = parseInt(s.is_customizable) === 1;
    document.getElementById('editServiceRoom').value = s.default_room_id || '';
    toggleServiceRoomField('editSvcCategory', 'editServiceRoomField', 'editServiceRoomProfile', 'edit_');
    loadServiceRoomPricing('edit_');
    openModal('editServiceModal');
}

function deleteSvc(id) {
    if (!confirm('Delete this service? This cannot be undone.')) return;
    document.getElementById('deleteSvcId').value = id;
    document.getElementById('deleteSvcForm').submit();
}
function toggleSvc(id) {
    document.getElementById('toggleSvcId').value = id;
    document.getElementById('toggleSvcForm').submit();
}

document.getElementById('addServiceCategory')?.addEventListener('change', function() {
    toggleServiceRoomField('addServiceCategory', 'addServiceRoomField', 'addServiceRoomProfile', 'add_');
});
document.getElementById('editSvcCategory')?.addEventListener('change', function() {
    toggleServiceRoomField('editSvcCategory', 'editServiceRoomField', 'editServiceRoomProfile', 'edit_');
});

function setRoomSeniorMode(prefix) {
    const idPrefix = prefix === 'edit_' ? 'edit' : 'add';
    const mode = document.getElementById(idPrefix + 'RoomSeniorMode');
    const rate = document.getElementById(idPrefix + 'RoomSeniorRate');
    if (!mode || !rate) return;
    rate.readOnly = mode.value === 'automatic';
    if (mode.value === 'automatic') {
        const roomSelect = document.getElementById(idPrefix + 'ServiceRoom');
        const room = roomSelect && roomData.find(item => Number(item.id) === Number(roomSelect.value));
        if (room) rate.value = Number(room.senior_rate || 0).toFixed(2);
    }
}

function calculateRoomDiscount(prefix) {
    const idPrefix = prefix === 'edit_' ? 'edit' : 'add';
    const regular = document.getElementById(idPrefix + 'RoomRegularRate');
    const enabled = document.getElementById(idPrefix + 'RoomDiscountEnabled');
    const type = document.getElementById(idPrefix + 'RoomDiscountType');
    const value = document.getElementById(idPrefix + 'RoomDiscountValue');
    const output = document.getElementById(idPrefix + 'RoomDiscountedRate');
    const price = document.getElementById(idPrefix + 'SvcPrice');
    const unit = document.getElementById(idPrefix + 'SvcUnit');
    if (!regular || !enabled || !type || !value || !output) return;
    const regularRate = Number(regular.value);
    const discountValue = Number(value.value);
    let discountedRate = regularRate;
    let valid = Number.isFinite(regularRate) && regularRate >= 0
        && Number.isFinite(discountValue) && discountValue >= 0;
    if (enabled.checked && type.value === 'percentage') {
        valid = valid && discountValue <= 100;
        discountedRate = regularRate * (1 - discountValue / 100);
    } else if (enabled.checked && type.value === 'fixed') {
        valid = valid && discountValue <= regularRate;
        discountedRate = regularRate - discountValue;
    }
    regular.setCustomValidity(Number.isFinite(regularRate) && regularRate >= 0 ? '' : 'Enter a valid non-negative regular rate.');
    value.setCustomValidity(valid ? '' : (type.value === 'percentage'
        ? 'Enter a discount between 0 and 100 percent.'
        : 'Enter a fixed discount no greater than the regular rate.'));
    output.value = valid ? Math.max(0, discountedRate).toFixed(2) : '';
    if (price) price.value = Number.isFinite(regularRate) && regularRate >= 0 ? regularRate.toFixed(2) : '';
    if (unit) unit.value = 'day';
}

function loadServiceRoomPricing(prefix) {
    const idPrefix = prefix === 'edit_' ? 'edit' : 'add';
    const roomSelect = document.getElementById(idPrefix + 'ServiceRoom');
    const section = document.getElementById(idPrefix + 'RoomPricing');
    const isRoomCategory = document.getElementById(idPrefix === 'edit' ? 'editSvcCategory' : 'addServiceCategory')?.value === 'chapel';
    if (!section || !roomSelect) return;
    const show = isRoomCategory;
    section.style.display = show ? 'block' : 'none';
    section.querySelectorAll('input, select').forEach(field => { field.disabled = !show; });
    const room = roomData.find(item => Number(item.id) === Number(roomSelect.value));
    const price = document.getElementById(idPrefix + 'SvcPrice');
    const unit = document.getElementById(idPrefix + 'SvcUnit');
    if (!room || !show) {
        if (price) {
            price.readOnly = show;
            if (show) price.value = '';
        }
        if (unit) {
            unit.readOnly = show;
            if (show) unit.value = 'day';
        }
        return;
    }

    document.getElementById(idPrefix + 'RoomRegularRate').value = Number(room.regular_rate || 0).toFixed(2);
    document.getElementById(idPrefix + 'RoomDiscountEnabled').checked = Number(room.discount_enabled) === 1;
    document.getElementById(idPrefix + 'RoomDiscountType').value = room.discount_type === 'percentage' ? 'percentage' : 'fixed';
    document.getElementById(idPrefix + 'RoomDiscountValue').value = Number(room.discount_value || 0).toFixed(2);
    document.getElementById(idPrefix + 'RoomDiscountDuration').value = Number(room.discount_duration_days || 4);
    document.getElementById(idPrefix + 'RoomSeniorMode').value = room.senior_rate_mode === 'automatic' ? 'automatic' : 'manual';
    document.getElementById(idPrefix + 'RoomSeniorRate').value = Number(room.senior_rate || 0).toFixed(2);
    if (price) price.readOnly = true;
    if (unit) {
        unit.value = 'day';
        unit.readOnly = true;
    }
    setRoomSeniorMode(prefix);
    calculateRoomDiscount(prefix);
}

['add', 'edit'].forEach(idPrefix => {
    const prefix = idPrefix === 'edit' ? 'edit_' : 'add_';
    ['RoomRegularRate', 'RoomDiscountEnabled', 'RoomDiscountType', 'RoomDiscountValue'].forEach(suffix => {
        const field = document.getElementById(idPrefix + suffix);
        field?.addEventListener('input', () => calculateRoomDiscount(prefix));
        field?.addEventListener('change', () => calculateRoomDiscount(prefix));
    });
    document.getElementById(idPrefix + 'RoomSeniorMode')?.addEventListener('change', () => setRoomSeniorMode(prefix));
});

toggleServiceRoomField('addServiceCategory', 'addServiceRoomField', 'addServiceRoomProfile', 'add_');
loadServiceRoomPricing('add_');
renderTable();
renderRoomTable();
selectServiceTab(activeTab);
</script>

<style>
.svc-stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 16px; }
.svc-tabs { display: flex; gap: 8px; border-bottom: 1px solid #e5e7eb; margin: 0 0 16px; overflow-x: auto; }
.svc-tab { appearance: none; border: 0; border-bottom: 3px solid transparent; background: transparent; color: #4b5563; cursor: pointer; padding: 11px 16px; font-size: .88rem; font-weight: 700; white-space: nowrap; }
.svc-tab:hover { color: var(--color-primary); background: #f5f8f6; }
.svc-tab.active { border-bottom-color: var(--color-primary); color: var(--color-primary); }
.svc-tab-panel[hidden] { display: none !important; }
.svc-message { margin-bottom: 14px; border-radius: 8px; padding: 10px 14px; font-size: .84rem; }
.svc-message-error { background: #fef2f2; color: var(--color-danger-ink); border: 1px solid #fecaca; }
.svc-message-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
.service-room-pricing { padding: 14px; border: 1px solid #e5e7eb; border-radius: 10px; background: #f9fafb; }
.service-room-pricing h4 { margin: 0 0 12px; color: var(--color-primary); font-size: .95rem; }
.service-discount-toggle { display: inline-flex; align-items: center; gap: 9px; min-height: 38px; color: #374151; font-size: .84rem; font-weight: 600; cursor: pointer; }
.service-discount-toggle input { position: absolute; width: 1px; height: 1px; opacity: 0; }
.service-discount-toggle span:first-of-type { position: relative; width: 38px; height: 22px; border-radius: 99px; background: #cbd5e1; transition: background .18s ease; }
.service-discount-toggle span:first-of-type::after { content: ""; position: absolute; top: 3px; left: 3px; width: 16px; height: 16px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.2); transition: transform .18s ease; }
.service-discount-toggle input:checked + span { background: var(--color-primary); }
.service-discount-toggle input:checked + span::after { transform: translateX(16px); }
.service-discount-toggle input:focus-visible + span { outline: 2px solid var(--color-accent); outline-offset: 2px; }
.svc-stat { background: #fff; border-radius: 10px; padding: 14px 16px; box-shadow: 0 1px 5px rgba(0,0,0,0.06); }
.svc-stat-lbl { font-size: 0.75rem; color: #666; margin-bottom: 3px; }
.svc-stat-val { font-size: 1.6rem; font-weight: 800; color: #1a2535; line-height: 1.1; }

.svc-btn { padding: 8px 16px; border-radius: 10px; font-size: 0.83rem; font-weight: 700; border: none; cursor: pointer; letter-spacing: 0.02em; }
.svc-btn:hover { filter: brightness(0.93); }
.svc-btn-outline { background: #f3f4f6; color: #333; border: 1px solid #ddd; }
.svc-btn-gold { background: linear-gradient(135deg, var(--color-primary) 0%, var(--color-primary) 100%); color: #fff; }
.svc-sm-btn { padding: 7px 14px; border-radius: 7px; border: 1px solid #ddd; background: #f3f4f6; color: #444; font-size: 0.82rem; cursor: pointer; }
.svc-room-note { color: var(--color-text-muted); font-size: .76rem; margin-top: 4px; }
.svc-room-filters { display: flex; justify-content: space-between; gap: 10px; margin: 12px 0; }
.svc-room-filters .svc-search-input { flex: 1; max-width: 440px; }
.room-code { color: #8a6b18; font-weight: 700; white-space: nowrap; }
.room-actions { min-width: 190px; white-space: nowrap; }
.room-actions .svc-action { padding: 5px 7px; font-size: .72rem; }
.svc-money-input { display: flex; align-items: center; overflow: hidden; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; }
.svc-money-input span { padding: 8px 10px; background: #f9fafb; color: #374151; border-right: 1px solid #e5e7eb; }
.svc-money-input input { min-width: 0; width: 100%; padding: 8px 10px; border: 0; outline: none; color: #111827; }
.svc-room-detail-rates { display: grid; gap: 10px; }
.svc-room-detail-rates > div { display: flex; justify-content: space-between; gap: 12px; border-bottom: 1px solid #eef0f2; padding-bottom: 8px; }
.svc-room-detail-rates span { color: var(--color-text-muted); font-size: .82rem; }
.svc-room-detail-rates strong { color: var(--color-primary); }

.dr-modal-hero {
    position: relative;
    background: linear-gradient(180deg, #f8faf8 0%, #ffffff 100%);
    border-bottom: 1px solid #eef2ee;
    flex-shrink: 0;
}

.dr-modal-hero-inner {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 18px 22px 16px;
}

.dr-modal-hero-icon {
    width: 42px; height: 42px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; color: var(--color-primary); background: #edf6f2; border: 1px solid #cfe2d7; font-size: 1.7rem; line-height: 1; font-weight: 700; flex-shrink: 0;
}

.dr-modal-hero-text { flex: 1; min-width: 0; }
.dr-modal-title { margin: 0 0 2px; font-size: 1.05rem; font-weight: 800; color: var(--color-text-primary); letter-spacing: -0.01em; }
.dr-modal-subtitle { margin: 0; font-size: .80rem; color: var(--color-text-muted); line-height: 1.4; }
.dr-modal-close {
    width: 36px; height: 36px; border-radius: 10px; border: 1px solid transparent; background: transparent; color: var(--color-text-muted); cursor: pointer; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.dr-modal-close:hover { background: #f3f4f6; color: #111827; border-color: #e5e7eb; }
.dr-modal-close svg { width: 16px; height: 16px; }
.dr-modal-hero-accent { height: 3px; background: linear-gradient(90deg, var(--color-primary) 0%, var(--color-primary) 35%, var(--color-accent) 65%, var(--color-accent) 100%); }

.service-modal-content {
    width: min(100%, 760px);
    max-height: 82vh;
    border-radius: 22px;
    overflow: hidden;
    border: 1px solid rgba(148, 163, 184, 0.12);
    box-shadow: 0 24px 60px -20px rgba(15, 23, 20, 0.35), 0 8px 24px -12px rgba(15, 23, 20, 0.2);
    display: flex;
    flex-direction: column;
    background: #ffffff;
}
.service-modal-body {
    flex: 1 1 auto;
    min-height: 0;
    max-height: calc(82vh - 150px);
    overflow-y: auto;
    padding: 18px 24px 12px;
    background: #ffffff;
}
.service-modal-body .dr-grid {
    display: grid;
    gap: 12px 14px;
}
.service-modal-body .dr-grid-2 {
    grid-template-columns: 1fr;
    gap: 12px 14px;
    margin-top: 0;
}
.service-modal-body .dr-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
    margin: 0;
}
.service-modal-body .dr-field + .dr-field {
    margin-top: 0;
}
.service-modal-body .dr-field label {
    margin-bottom: 0;
    font-size: 0.78rem;
    font-weight: 600;
    color: #374151;
    letter-spacing: 0.005em;
}
.service-modal-body .req {
    color: var(--color-danger);
    font-weight: 700;
}
.service-modal-body .chk {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 8px 0 0;
    padding: 0;
    font-size: 0.9rem;
    color: #1f2937;
    font-weight: 500;
}
.service-modal-body .chk input {
    width: 16px;
    height: 16px;
    accent-color: var(--color-primary);
}
.service-modal-body .dr-input,
.service-modal-body .dr-select,
.service-modal-body .dr-textarea {
    width: 100%;
    min-height: 44px;
    padding: 0 14px;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    background: #ffffff;
    color: #111827;
    font-size: 0.88rem;
    font-family: inherit;
    box-sizing: border-box;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.service-modal-body .dr-textarea {
    min-height: 88px;
    padding: 12px 14px;
    resize: vertical;
}
.service-modal-body .dr-input::placeholder,
.service-modal-body .dr-textarea::placeholder {
    color: #9ca3af;
}
.service-modal-body .dr-input:hover,
.service-modal-body .dr-select:hover,
.service-modal-body .dr-textarea:hover {
    border-color: #d1d5db;
}
.service-modal-body .dr-input:focus,
.service-modal-body .dr-select:focus,
.service-modal-body .dr-textarea:focus {
    outline: none;
    border-color: var(--color-primary);
    box-shadow: 0 0 0 4px rgba(29, 50, 45, 0.10);
}

.svc-card { background: #fff; border-radius: 10px; padding: 16px; box-shadow: 0 1px 6px rgba(0,0,0,0.06); }
.svc-card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0; }
.svc-card-title { font-weight: 700; font-size: 0.95rem; color: #1a2535; }

.svc-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
.svc-table th { text-align: left; padding: 8px 12px; font-size: 0.75rem; font-weight: 700; color: #888; border-bottom: 1px solid #eee; background: #fafafa; }
.svc-table td { padding: 11px 12px; border-bottom: 1px solid #f3f4f6; color: #333; vertical-align: middle; }
.svc-table tr:hover td { background: #fafbff; }
.svc-name { font-weight: 700; font-size: 0.88rem; color: #1a2535; }
.svc-desc { font-size: 0.74rem; color: #888; margin-top: 1px; }
.svc-price { font-weight: 800; color: var(--color-accent); font-size: 0.92rem; }
.svc-status-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 700; }
.svc-status-badge.active { background: #dcfce7; color: #166534; }
.svc-status-badge.inactive { background: #f3f4f6; color: var(--color-text-muted); }
.cat-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 700; }

/* Service Categories modal */
.svc-category-modal { max-width: 560px; }
.svc-color-field { border: none; padding: 0; margin: 14px 0 0; }
.svc-color-field legend { padding: 0; margin-bottom: 8px; }
.svc-color-options { display: flex; flex-wrap: wrap; gap: 10px; }
.svc-color-swatch { position: relative; cursor: pointer; }
.svc-color-swatch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.svc-color-swatch span[aria-hidden] { display: block; width: 30px; height: 30px; border-radius: 50%; background: var(--swatch); box-shadow: inset 0 0 0 2px rgba(255,255,255,.6); transition: transform .12s ease; }
.svc-color-swatch input:checked + span { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--swatch); transform: scale(1.05); }
.svc-color-swatch input:focus-visible + span { outline: 3px solid var(--color-focus-ring); outline-offset: 3px; }
.svc-sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.svc-category-preview { margin-top: 14px; font-size: 0.85rem; color: var(--color-text-muted); display: flex; align-items: center; gap: 8px; }
.svc-category-actions { display: flex; justify-content: flex-end; margin-top: 14px; }
.svc-category-list-title { margin: 22px 0 8px; padding-bottom: 6px; border-bottom: 2px solid var(--color-accent); font-size: 0.78rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--color-text-primary); }
.svc-category-list { list-style: none; margin: 0 0 12px; padding: 0; display: grid; gap: 6px; }
.svc-category-list li { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border: 1px solid var(--color-border); border-radius: 10px; }
.svc-category-list form { margin: 0 0 0 auto; }
.svc-category-meta { font-size: 0.8rem; color: var(--color-text-muted); }
.svc-category-list .svc-sm-btn:disabled { opacity: .45; cursor: not-allowed; }

.svc-action { border-radius: 6px; border: none; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; margin-right: 3px; }
.svc-action.view { background: #fefce8; color: #ca8a04; }
.svc-action:hover { filter: brightness(0.9); }

.svc-filter-search { position: relative; min-width: 220px; }
.svc-search-input { width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #ddd; background: #f9fafb; font-size: 0.84rem; box-sizing: border-box; }
.svc-select { padding: 4px 8px; border-radius: 6px; border: 1px solid #ddd; }
.no-data { color: #888; text-align: center; padding: 32px 0; }
.chk { display:flex; align-items:center; gap:6px; font-weight:400; font-size:0.85rem; margin-right: 20px; }
.chk input { width:auto; }
@media (max-width: 640px) {
    .svc-room-filters { flex-direction: column; }
    .svc-room-filters .svc-search-input { max-width: none; }
    .svc-card-header { align-items: flex-start; flex-wrap: wrap; }
    .svc-tab { padding: 10px 12px; }
    .svc-stats-row { grid-template-columns: repeat(2, 1fr); }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>