<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Notification.php';
require_once __DIR__ . '/../classes/ChangeApprovalRequest.php';
require_once __DIR__ . '/../sql/create_package_equipment_tables.php';
require_once __DIR__ . '/../sql/create_deceased_service_equipment_table.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
$isAdmin   = $user->isAdmin();
$isHeadManager = $user->isHeadManager();
$canEditPackagesDirectly = $user->canEditServicesDirectly();
$canCreatePackages = $user->canCreateServicePackages() && canBtn('service_packages', 'create');
$canManagePackages = $canEditPackagesDirectly;
$csrfToken = $user->generateCSRFToken();

if (!$canManagePackages) {
    header('Location: ../dashboard.php');
    exit;
}

if (!isset($pdo)) {
    $pdo = new PDO('mysql:host=localhost;dbname=fis_main;charset=utf8mb4', 'root', '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}
ensurePackageEquipmentTables($pdo);
ensureChapelOnlyEquipmentSchema($pdo);

$error = '';
$success = '';
$categoryLabels = ['embalming'=>'Embalming','casket'=>'Casket','urn'=>'Urn','flowers'=>'Flowers','transport'=>'Transport','chapel'=>'Chapel Accommodation','memorial'=>'Memorial','other'=>'Other'];
// Categories added in Services → "+ Add Category" (the built-ins keep the labels above).
try {
    foreach ($pdo->query('SELECT slug, name FROM service_categories WHERE is_system = 0')->fetchAll(PDO::FETCH_KEY_PAIR) as $slug => $name) {
        $categoryLabels[$slug] = $name;
    }
} catch (Throwable $e) {
    // service_categories is created by pages/services.php on first visit
}
$pkgTierLabels  = ['basic'=>'Basic','standard'=>'Standard','premium'=>'Premium','deluxe'=>'Deluxe','custom'=>'Custom'];

// ---------------------------------------------------------------------
// POST handling
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManagePackages) {
    $token = $_POST['csrf_token'] ?? '';
    if (!$user->validateCSRFToken($token)) {
        $error = 'Invalid CSRF token.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            requirePermission('service_packages', 'delete');
        } elseif ($action === 'duplicate' || ($action === 'save_package' && (int)($_POST['id'] ?? 0) <= 0)) {
            requirePermission('service_packages', 'create');
        } else {
            requirePermission('service_packages', 'edit');
        }
        try {
            if ($action === 'request_change' && $isHeadManager) {
                $requestNote = trim($_POST['request_note'] ?? '');
                if ($requestNote === '') {
                    $error = 'Please describe the package change you want Admin to review.';
                } else {
                    (new Notification())->notifyRole('admin', 'approval', 'Service package change request', $_SESSION['full_name'] . ' requested a service package update: ' . $requestNote);
                    $success = 'Your service package update request was sent to Admin.';
                }
            } elseif ($action === 'save_package' && !$canCreatePackages && (int)($_POST['id'] ?? 0) <= 0) {
                $error = 'Only Admin can create service packages.';
            } elseif ($action === 'save_package') {
                $id           = (int)($_POST['id'] ?? 0);
                $name         = trim($_POST['name'] ?? '');
                $code         = trim($_POST['code'] ?? '');
                $description  = trim($_POST['description'] ?? '');
                $category     = $_POST['category'] ?? 'standard';
                $basePrice    = (float)($_POST['base_price'] ?? 0);
                $rawCasketInventoryId = $_POST['casket_inventory_id'] ?? '';
                if (is_array($rawCasketInventoryId)) {
                    throw new InvalidArgumentException('Only one casket may be selected per package.');
                }
                $casketInventoryId = filter_var($rawCasketInventoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
                if ($casketInventoryId !== null) {
                    $casketLookup = $pdo->prepare("SELECT id, casket_type FROM inventory_items WHERE id=? AND LOWER(TRIM(category))='casket' LIMIT 1");
                    $casketLookup->execute([$casketInventoryId]);
                    $linkedCasket = $casketLookup->fetch(PDO::FETCH_ASSOC);
                    if (!$linkedCasket) throw new InvalidArgumentException('Selected casket is not available in Inventory.');
                    $casketType = (string)($linkedCasket['casket_type'] ?? '');
                } else {
                    $casketType = trim((string)($_POST['casket_type'] ?? ''));
                }

                if (mb_strlen($casketType) > 150) throw new InvalidArgumentException('Casket type is too long.');
                $isActive     = isset($_POST['is_active']) ? 1 : 0;
                $isCustom     = isset($_POST['is_customizable']) ? 1 : 0;
                // Chapel Only equipment: offered, and optionally the one default (only valid when offered).
                $chapelOnlyOffered = !empty($_POST['chapel_only_equipment']) ? 1 : 0;
                $chapelOnlyDefault = $chapelOnlyOffered && !empty($_POST['is_chapel_only_default']) ? 1 : 0;
                $selectedServices = $_POST['service_ids'] ?? [];
                $chapelRulesInput = $_POST['chapel_rules'] ?? [];
                $addonNames   = $_POST['addon_name'] ?? [];
                $addonDescs   = $_POST['addon_desc'] ?? [];
                $addonPrices  = $_POST['addon_price'] ?? [];

                if (!$name || !$code) {
                    $error = 'Package name and code are required.';
                } else {
                    $equipmentIds = $_POST['equipment_ids'] ?? [];
                    $equipmentQuantities = $_POST['equipment_quantities'] ?? [];
                    if (!is_array($equipmentIds) || !is_array($equipmentQuantities)) {
                        throw new InvalidArgumentException('Invalid equipment selection.');
                    }
                    $equipmentRows = [];
                    $equipmentLookup = $pdo->prepare("SELECT id, unit_price, quantity FROM inventory_items WHERE id = ? AND item_type = 'equipment'");
                    foreach ($equipmentIds as $inventoryId) {
                        $inventoryId = filter_var($inventoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        $quantity = $inventoryId ? filter_var($equipmentQuantities[$inventoryId] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) : false;
                        if (!$inventoryId || !$quantity) {
                            throw new InvalidArgumentException('Equipment quantities must be positive whole numbers.');
                        }
                        $equipmentLookup->execute([$inventoryId]);
                        $item = $equipmentLookup->fetch(PDO::FETCH_ASSOC);
                        if (!$item || (int)$item['quantity'] <= 0 || $quantity > (int)$item['quantity']) {
                            throw new InvalidArgumentException('Selected equipment is no longer available. Reload the package builder.');
                        }
                        // Prices come from the catalog, never a browser-supplied price.
                        $equipmentRows[$inventoryId] = [$quantity, $item['unit_price']];
                    }
                    if (!$canEditPackagesDirectly) {
                        $addons = [];
                        for ($i = 0; $i < count($addonNames); $i++) {
                            $addons[] = [
                                'name' => trim((string)$addonNames[$i]),
                                'description' => trim((string)($addonDescs[$i] ?? '')),
                                'price' => (float)($addonPrices[$i] ?? 0),
                            ];
                        }
                        $equipment = [];
                        foreach ($equipmentRows as $inventoryId => $row) {
                            $equipment[] = ['inventory_id' => (int)$inventoryId, 'quantity' => (int)$row[0]];
                        }
                        if ($id < 1) {
                            throw new InvalidArgumentException('Invalid package.');
                        }
                        (new ChangeApprovalRequest())->create('service_packages', 'update', $id, [
                            'name' => $name,
                            'code' => $code,
                            'description' => $description,
                            'category' => $category,
                            'base_price' => $basePrice,
                            'casket_type' => $casketType,
                            'casket_inventory_id' => $casketInventoryId,
                            'is_active' => $isActive,
                            'is_customizable' => $isCustom,
                            'chapel_only_equipment' => $chapelOnlyOffered,
                            'is_chapel_only_default' => $chapelOnlyDefault,
                            'service_ids' => is_array($selectedServices) ? array_values($selectedServices) : [],
                            'equipment' => $equipment,
                            'addons' => $addons,
                        ], (int)$_SESSION['user_id']);
                        $success = 'Service package edit submitted for Admin or Head Manager approval.';
                    } else {
                    $pdo->beginTransaction();
                    if ($id > 0) {
                        $stmt = $pdo->prepare("UPDATE service_packages SET name=?, code=?, description=?, category=?, base_price=?, casket_type=?, casket_inventory_id=?, is_active=?, is_customizable=? WHERE id=?");
                        $stmt->execute([$name, $code, $description, $category, $basePrice, $casketType, $casketInventoryId, $isActive, $isCustom, $id]);
                        $pdo->prepare("DELETE FROM package_services WHERE package_id=?")->execute([$id]);
                        $pdo->prepare("DELETE FROM package_addons WHERE package_id=?")->execute([$id]);
                        $pdo->prepare("DELETE FROM package_equipment WHERE package_id=?")->execute([$id]);
                        $packageId = $id;
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO service_packages (name, code, description, category, base_price, casket_type, casket_inventory_id, is_active, is_customizable, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)");
                        $stmt->execute([$name, $code, $description, $category, $basePrice, $casketType, $casketInventoryId, $isActive, $isCustom, $_SESSION['user_id'] ?? null]);
                        $packageId = $pdo->lastInsertId();
                    }

                    if (!empty($selectedServices)) {
                        $ins = $pdo->prepare("INSERT INTO package_services (package_id, service_id) VALUES (?, ?)");
                        foreach ($selectedServices as $sid) { $ins->execute([$packageId, (int)$sid]); }
                    }
                    // Replace only the editable conditional chapel rules for this package.
                    $pdo->prepare('DELETE FROM package_chapel_rules WHERE package_id = ?')->execute([$packageId]);
                    $chapelRuleInsert = $pdo->prepare('INSERT INTO package_chapel_rules
                        (package_id, service_id, chapel_id, benefit_type, benefit_days, discounted_daily_rate, charge_mode)
                        VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $selectedIds = array_map('intval', is_array($selectedServices) ? $selectedServices : []);
                    $allowedChapelServiceIds = array_map('intval', $pdo->query("SELECT id FROM services WHERE category = 'chapel' AND is_active = 1")->fetchAll(PDO::FETCH_COLUMN));
                    $validChapelIds = array_map('intval', $pdo->query('SELECT id FROM chapels')->fetchAll(PDO::FETCH_COLUMN));
                    if (!is_array($chapelRulesInput)) throw new InvalidArgumentException('Invalid chapel configuration.');
                    foreach ($chapelRulesInput as $serviceId => $roomRules) {
                        $serviceId = (int)$serviceId;
                        if (!in_array($serviceId, $selectedIds, true) || !in_array($serviceId, $allowedChapelServiceIds, true)) continue;
                        if (!is_array($roomRules)) continue;
                        foreach ($roomRules as $chapelId => $rule) {
                            $chapelId = (int)$chapelId;
                            if (!is_array($rule) || empty($rule['enabled'])) continue;
                            if (!in_array($chapelId, $validChapelIds, true)) throw new InvalidArgumentException('Unknown chapel room.');
                            $benefit = (string)($rule['benefit_type'] ?? 'regular');
                            $mode = (string)($rule['charge_mode'] ?? 'additional');
                            $days = filter_var($rule['benefit_days'] ?? 0, FILTER_VALIDATE_INT);
                            $roomRateStmt = $pdo->prepare('SELECT discounted_rate, senior_rate, regular_rate FROM chapels WHERE id = ?');
                            $roomRateStmt->execute([$chapelId]);
                            $actualRoom = $roomRateStmt->fetch(PDO::FETCH_ASSOC);
                            if (!$actualRoom) throw new InvalidArgumentException('Invalid room.');
                            $rate = $benefit === 'discounted' ? (float)$actualRoom['discounted_rate'] :
                                ($benefit === 'senior' ? (float)$actualRoom['senior_rate'] : 0.0);
                            if (!in_array($benefit, ['regular','discounted','senior','free'], true) ||
                                !in_array($mode, ['additional','included'], true) ||
                                $days === false || $days < 0 || $days > 365 ||
                                $rate === false || $rate < 0) {
                                throw new InvalidArgumentException('Invalid chapel benefit settings.');
                            }
                            $chapelRuleInsert->execute([$packageId, $serviceId, $chapelId, $benefit, $days, $rate, $mode]);
                        }
                    }
                    $equipmentInsert = $pdo->prepare('INSERT INTO package_equipment (package_id, inventory_id, quantity, price) VALUES (?, ?, ?, ?)');
                    foreach ($equipmentRows as $inventoryId => [$quantity, $equipmentPrice]) {
                        $equipmentInsert->execute([$packageId, $inventoryId, $quantity, $equipmentPrice]);
                    }
                    for ($i = 0; $i < count($addonNames); $i++) {
                        if (trim($addonNames[$i]) === '') continue;
                        $pdo->prepare("INSERT INTO package_addons (package_id, addon_name, description, price, display_order) VALUES (?,?,?,?,?)")
                            ->execute([$packageId, trim($addonNames[$i]), trim($addonDescs[$i] ?? ''), (float)($addonPrices[$i] ?? 0), $i]);
                    }
                    // Ticked = this package is offered in the Chapel Only equipment dropdown on the registry.
                    // Saved in the same transaction, so it can't be left out of sync with the rest of the package.
                    // Only one package can be the Chapel Only default: setting it here clears the others.
                    if ($chapelOnlyDefault) {
                        $pdo->prepare('UPDATE service_packages SET is_chapel_only_default = 0 WHERE id <> ?')->execute([(int)$packageId]);
                    }
                    $pdo->prepare('UPDATE service_packages SET chapel_only_equipment = ?, is_chapel_only_default = ? WHERE id = ?')
                        ->execute([$chapelOnlyOffered, $chapelOnlyDefault, (int)$packageId]);
                    $pdo->commit();
                    $success = $id > 0 ? 'Package updated successfully.' : 'Package created successfully.';
                    }
                }
            } elseif ($action === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id < 1) {
                    $error = 'Invalid package.';
                } elseif (!$canEditPackagesDirectly) {
                    (new ChangeApprovalRequest())->create('service_packages', 'delete', $id, [], (int)$_SESSION['user_id']);
                    $success = 'Service package deletion submitted for Admin or Head Manager approval.';
                } else {
                    $pdo->prepare("DELETE FROM service_packages WHERE id=?")->execute([$id]);
                    $success = 'Package deleted.';
                }
            } elseif ($action === 'toggle') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id < 1) {
                    $error = 'Invalid package.';
                } elseif (!$canEditPackagesDirectly) {
                    (new ChangeApprovalRequest())->create('service_packages', 'update', $id, ['toggle_active' => true], (int)$_SESSION['user_id']);
                    $success = 'Service package status change submitted for Admin or Head Manager approval.';
                } else {
                    $pdo->prepare("UPDATE service_packages SET is_active = 1 - is_active WHERE id=?")->execute([$id]);
                    $success = 'Package status updated.';
                }
            } elseif ($action === 'duplicate') {
                if (!$isAdmin) {
                    $error = 'Only Admin can duplicate service packages.';
                } else {
                    $id = (int)($_POST['id'] ?? 0);
                    $orig = $pdo->prepare("SELECT * FROM service_packages WHERE id=?"); $orig->execute([$id]); $orig = $orig->fetch(PDO::FETCH_ASSOC);
                    if ($orig) {
                        $pdo->beginTransaction();
                        $newCode = 'CUS-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
                        $pdo->prepare("INSERT INTO service_packages (name, code, description, category, base_price, casket_type, is_active, is_customizable, created_by) VALUES (?,?,?,?,?,?,?,?,?)")
                            ->execute(['Custom: ' . $orig['name'], $newCode, 'Customized version of ' . $orig['name'], 'custom', $orig['base_price'], $orig['casket_type'] ?? '', 1, 1, $_SESSION['user_id'] ?? null]);
                        $newId = $pdo->lastInsertId();
                        $svcs = $pdo->prepare("SELECT service_id FROM package_services WHERE package_id=?"); $svcs->execute([$id]);
                        $insSvc = $pdo->prepare("INSERT INTO package_services (package_id, service_id) VALUES (?,?)");
                        foreach ($svcs->fetchAll(PDO::FETCH_COLUMN) as $sid) { $insSvc->execute([$newId, $sid]); }
                        $pdo->prepare('INSERT INTO package_equipment (package_id, inventory_id, quantity, price) SELECT ?, inventory_id, quantity, price FROM package_equipment WHERE package_id=?')->execute([$newId, $id]);
                        $pdo->prepare('INSERT INTO package_addons (package_id, addon_name, description, price, display_order) SELECT ?, addon_name, description, price, display_order FROM package_addons WHERE package_id=?')->execute([$newId, $id]);
                        $pdo->commit();
                        $success = 'Package duplicated as a custom package.';
                    }
                }
            }
        } catch (InvalidArgumentException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e->getMessage();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Service package change failed: ' . $e->getMessage());
            $error = 'A package with that code may already exist, or a database error occurred.';
        }
    }
}

// ---------------------------------------------------------------------
// Fetch data
// ---------------------------------------------------------------------
$servicesCatalog = $pdo->query("SELECT * FROM services WHERE is_active = 1 ORDER BY category, display_order, name")->fetchAll(PDO::FETCH_ASSOC);
$chapels = [];
try { $chapels = $pdo->query("SELECT id, name, daily_rate, regular_rate, discounted_rate, senior_rate FROM chapels ORDER BY name")->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) { $chapels = []; }

$servicesByCategory = [];
foreach ($servicesCatalog as $s) {
    $roomId = isset($s['default_room_id']) && $s['default_room_id'] !== '' ? (int)$s['default_room_id'] : 0;
    $room = $roomId ? ($chapels ? current(array_filter($chapels, fn($c) => (int)$c['id'] === $roomId)) : null) : null;
    $s['default_room_name'] = $room['name'] ?? '';
    $s['default_room_rate'] = ($s['category'] === 'chapel') ? (float)$s['price'] : 0;
    $servicesByCategory[$s['category']][] = $s;
}

$packages = $pdo->query("SELECT * FROM service_packages ORDER BY FIELD(category,'basic','standard','premium','deluxe','custom'), name")->fetchAll(PDO::FETCH_ASSOC);
foreach ($packages as &$pkg) {
    $c1 = $pdo->prepare("SELECT COUNT(*) FROM package_services WHERE package_id=?"); $c1->execute([$pkg['id']]);
    $c3 = $pdo->prepare("SELECT COUNT(*) FROM package_equipment WHERE package_id=?"); $c3->execute([$pkg['id']]);
    $pkg['item_count'] = (int)$c1->fetchColumn() + (int)$c3->fetchColumn();
}
unset($pkg);

// Grid display only: inclusion names per package, and each package's equipment with quantities.
$pkgServiceNames = [];
foreach ($pdo->query('SELECT ps.package_id, s.name FROM package_services ps JOIN services s ON s.id = ps.service_id ORDER BY s.display_order, s.name')->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $pkgServiceNames[(int)$row['package_id']][] = (string)$row['name'];
}
$pkgEquipmentItems = [];
foreach ($pdo->query('SELECT pe.package_id, ii.item_name, pe.quantity FROM package_equipment pe JOIN inventory_items ii ON ii.id = pe.inventory_id ORDER BY ii.item_name')->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $pkgEquipmentItems[(int)$row['package_id']][] = ['name' => (string)$row['item_name'], 'qty' => (int)$row['quantity']];
}
// Package type from the code prefix (there is no arrangement column): AT- At-need, LG- LGU, PN-/PRE- Pre-need, EP- equipment set.
$pkgTypeLabels = ['atneed' => 'At-need', 'lgu' => 'LGU', 'preneed' => 'Pre-need', 'equipment' => 'Equipment', 'other' => 'Other'];
$pkgTypeOf = static function (array $pkg) {
    $code = strtoupper(trim((string)$pkg['code']));
    if (str_starts_with($code, 'LG-')) return 'lgu';
    if (str_starts_with($code, 'PN-') || str_starts_with($code, 'PRE-')) return 'preneed';
    if (str_starts_with($code, 'EP-')) return 'equipment';
    if (str_starts_with($code, 'AT-')) return 'atneed';
    return 'other';
};
$packageCount = count($packages);
$activePackageCount = count(array_filter($packages, static fn($p) => (int)$p['is_active'] === 1));
$equipmentSetPackages = array_values(array_filter($packages, static fn($p) => !empty($p['chapel_only_equipment']) || $pkgTypeOf($p) === 'equipment'));
$anyChapelOnlyEquipment = (bool)array_filter($packages, static fn($p) => !empty($p['chapel_only_equipment']));
$canEditPackageCards = $canManagePackages && canBtn('service_packages', 'edit');

// For customize/edit prefill
$editId = (int)($_GET['edit'] ?? 0);
$editPkg = null; $editServiceIds = []; $editAddons = []; $editEquipment = []; $editChapelRules = [];
if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM service_packages WHERE id=?"); $stmt->execute([$editId]);
    $editPkg = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($editPkg) {
        $s = $pdo->prepare("SELECT service_id FROM package_services WHERE package_id=?"); $s->execute([$editId]);
        $editServiceIds = $s->fetchAll(PDO::FETCH_COLUMN);
        $cr = $pdo->prepare('SELECT * FROM package_chapel_rules WHERE package_id = ?');
        $cr->execute([$editId]);
        foreach ($cr->fetchAll(PDO::FETCH_ASSOC) as $r) $editChapelRules[$r['service_id']][$r['chapel_id']] = $r;
        $ad = $pdo->prepare("SELECT * FROM package_addons WHERE package_id=?"); $ad->execute([$editId]);
        $editAddons = $ad->fetchAll(PDO::FETCH_ASSOC);
        $eq = $pdo->prepare('SELECT inventory_id, quantity, price FROM package_equipment WHERE package_id=?');
        $eq->execute([$editId]);
        $editEquipment = $eq->fetchAll(PDO::FETCH_ASSOC);
    }
}

$casketCatalog = $pdo->query("SELECT id, item_name, casket_type, quantity FROM inventory_items WHERE LOWER(TRIM(category))='casket' ORDER BY item_name, id")->fetchAll(PDO::FETCH_ASSOC);
$equipmentCatalog = $pdo->query("SELECT id, item_name, category, unit_price, quantity FROM inventory_items WHERE item_type = 'equipment' AND quantity > 0 ORDER BY item_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$currentPage = 'service_packages';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container">
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

    <?php
    // Shared by the package cards and the Chapel Only equipment cards.
    $pkgMenu = static function (array $pkg) use ($canManagePackages, $isAdmin) {
        if (!$canManagePackages) return;
        $id = (int)$pkg['id']; ?>
        <div class="pkg-menu-wrap">
            <button type="button" class="pkg-menu-btn" onclick="toggleMenu(<?php echo $id; ?>)" aria-label="More actions for <?php echo htmlspecialchars($pkg['name'], ENT_QUOTES, 'UTF-8'); ?>">⋮</button>
            <div class="pkg-menu" id="menu-<?php echo $id; ?>">
                <?php if ($isAdmin && canBtn('service_packages', 'create')): ?><a href="#" onclick="duplicatePkg(<?php echo $id; ?>);return false;">Duplicate</a><?php endif; ?>
                <?php if (canBtn('service_packages', 'edit')): ?><a href="#" onclick="togglePkg(<?php echo $id; ?>);return false;"><?php echo $pkg['is_active'] ? 'Deactivate' : 'Activate'; ?></a><?php endif; ?>
                <?php if (canBtn('service_packages', 'delete')): ?><a href="#" class="danger" onclick="deletePkg(<?php echo $id; ?>);return false;">Delete</a><?php endif; ?>
            </div>
        </div>
    <?php };
    $pkgSearchText = static function (array $pkg) use ($pkgTypeOf, $pkgTypeLabels, $pkgTierLabels) {
        return implode(' ', [(string)$pkg['name'], (string)$pkg['code'], (string)$pkg['description'],
            $pkgTypeLabels[$pkgTypeOf($pkg)], $pkgTierLabels[(string)$pkg['category']] ?? (string)$pkg['category']]);
    };
    ?>
    <header class="pk-header">
        <div>
            <div class="pk-eyebrow">Management</div>
            <h2 class="pk-title">Service packages</h2>
            <p class="pk-subtitle"><?php echo $packageCount; ?> package<?php echo $packageCount === 1 ? '' : 's'; ?> · <?php echo $activePackageCount; ?> active</p>
        </div>
        <div class="pk-header-actions">
            <a href="services.php" class="pk-btn pk-btn-outline">Services</a>
            <?php if ($canCreatePackages): ?><button type="button" class="pk-btn pk-btn-primary" onclick="openBuilder()">+ New package</button><?php endif; ?>
        </div>
    </header>

    <section class="pk-toolbar" aria-label="Browse service packages">
        <div class="pk-tabs" role="group" aria-label="Package type">
            <button type="button" data-type="all" aria-pressed="true">All</button>
            <button type="button" data-type="atneed" aria-pressed="false">At-need</button>
            <button type="button" data-type="lgu" aria-pressed="false">LGU</button>
            <button type="button" data-type="preneed" aria-pressed="false">Pre-need</button>
            <button type="button" data-type="equipment" aria-pressed="false">Chapel Only equipment</button>
        </div>
        <label class="pk-search">
            <span class="sr-only">Search packages</span>
            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.7"/><path d="m12.5 12.5 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            <input id="packageSearch" type="search" placeholder="Search name, code, or description" autocomplete="off">
        </label>
        <span class="pk-count" id="packageBrowserCount" aria-live="polite"></span>
    </section>

    <!-- Package Grid -->
    <div class="pk-grid" id="pkgGrid">
        <?php foreach ($packages as $pkg):
            $type = $pkgTypeOf($pkg);
            if ($type === 'equipment') continue; // shown in the Chapel Only equipment section below
            $id = (int)$pkg['id'];
            $chips = $pkgServiceNames[$id] ?? [];
            if (!empty($pkgEquipmentItems[$id])) $chips[] = 'Equipment';
            if (!empty($pkg['casket_inventory_id'])) $chips[] = 'Casket';
            $inactive = (int)$pkg['is_active'] !== 1;
            $tier = $pkgTierLabels[(string)$pkg['category']] ?? ucfirst((string)$pkg['category']);
        ?>
        <article class="pk-card<?php echo $inactive ? ' is-inactive' : ''; ?>" data-type="<?php echo $type; ?>" data-view-id="<?php echo $id; ?>"
                 data-search="<?php echo htmlspecialchars($pkgSearchText($pkg), ENT_QUOTES, 'UTF-8'); ?>">
            <div class="pk-top">
                <span class="pk-pill pk-type-<?php echo $type; ?>"><?php echo htmlspecialchars($pkgTypeLabels[$type] . ' · ' . $tier); ?></span>
                <?php if (!empty($pkg['is_chapel_only_default'])): ?><span class="pk-pill pk-pill-default">Default for Chapel Only</span><?php endif; ?>
                <?php if ($inactive): ?><span class="pk-pill pk-pill-inactive">Inactive</span><?php endif; ?>
                <?php if ($pkg['is_customizable']): ?><span class="pk-cust" title="Customizable" aria-label="Customizable">✎</span><?php endif; ?>
                <?php $pkgMenu($pkg); ?>
            </div>
            <button type="button" class="pk-open" data-view-id="<?php echo $id; ?>">
                <span class="pk-name"><?php echo htmlspecialchars($pkg['name']); ?></span>
                <span class="pk-code"><?php echo htmlspecialchars($pkg['code']); ?></span>
            </button>
            <?php if ($chips): ?>
            <ul class="pk-chips" aria-label="Inclusions">
                <?php foreach (array_slice($chips, 0, 4) as $chip): ?><li><?php echo htmlspecialchars($chip); ?></li><?php endforeach; ?>
                <?php if (count($chips) > 4): ?><li class="pk-chip-more">+<?php echo count($chips) - 4; ?> more</li><?php endif; ?>
            </ul>
            <?php endif; ?>
            <p class="pk-desc"><?php echo htmlspecialchars((string)$pkg['description']); ?></p>
            <div class="pk-foot">
                <div>
                    <div class="pk-price"><?php echo $type === 'lgu' && (float)$pkg['base_price'] <= 0 ? 'Covered by LGU' : '₱' . number_format((float)$pkg['base_price'], 2); ?></div>
                    <div class="pk-items"><?php echo (int)$pkg['item_count']; ?> items</div>
                </div>
                <?php if ($canEditPackageCards): ?><button type="button" class="pk-btn pk-btn-outline pk-btn-sm" onclick="openBuilder(<?php echo $id; ?>)">Customize</button><?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
        <?php if (empty($packages)): ?><div class="no-data" id="packageNoResults"><?php echo $canCreatePackages ? 'No packages yet. Create your first one.' : 'No service packages are available yet.'; ?></div><?php else: ?><div class="no-data" id="packageNoResults" hidden>No packages match your filter and search.</div><?php endif; ?>
    </div>

    <!-- Chapel Only equipment sets -->
    <section class="pk-equipment" id="pkgEquipmentSection" aria-labelledby="pkgEquipmentTitle">
        <h3 class="pk-section-title" id="pkgEquipmentTitle">Chapel Only equipment sets <span>· used when registering Chapel Only</span></h3>
        <?php if (!$anyChapelOnlyEquipment): ?>
        <div class="pk-banner" role="note">
            <strong>No equipment set is offered for Chapel Only yet.</strong>
            Chapel Only registrations will have no equipment to choose until a package has “Offer this package's equipment for Chapel Only registrations” turned on in Customize.
        </div>
        <?php endif; ?>
        <div class="pk-grid" id="pkgEquipmentGrid">
            <?php foreach ($equipmentSetPackages as $pkg):
                $id = (int)$pkg['id'];
                $offered = !empty($pkg['chapel_only_equipment']);
                $items = $pkgEquipmentItems[$id] ?? [];
            ?>
            <article class="pk-card<?php echo (int)$pkg['is_active'] !== 1 ? ' is-inactive' : ''; ?>" data-type="equipment" data-view-id="<?php echo $id; ?>"
                     data-search="<?php echo htmlspecialchars($pkgSearchText($pkg), ENT_QUOTES, 'UTF-8'); ?>">
                <div class="pk-top">
                    <span class="pk-pill pk-type-equipment">Equipment set</span>
                    <?php if (!empty($pkg['is_chapel_only_default'])): ?><span class="pk-pill pk-pill-default">Default for Chapel Only</span><?php endif; ?>
                    <?php if ((int)$pkg['is_active'] !== 1): ?><span class="pk-pill pk-pill-inactive">Inactive</span><?php endif; ?>
                    <?php $pkgMenu($pkg); ?>
                </div>
                <button type="button" class="pk-open" data-view-id="<?php echo $id; ?>">
                    <span class="pk-name"><?php echo htmlspecialchars($pkg['name']); ?></span>
                    <span class="pk-code"><?php echo htmlspecialchars($pkg['code']); ?></span>
                </button>
                <?php if ($items): ?>
                <ul class="pk-chips" aria-label="Equipment">
                    <?php foreach ($items as $item): ?><li><?php echo htmlspecialchars($item['name']); ?> ×<?php echo (int)$item['qty']; ?></li><?php endforeach; ?>
                </ul>
                <?php else: ?><p class="pk-desc">No equipment in this package yet.</p><?php endif; ?>
                <div class="pk-foot pk-foot-status">
                    <?php if ($offered): ?>
                        <p class="pk-status is-on">✓ Offered in Chapel Only registration</p>
                    <?php else: ?>
                        <p class="pk-status is-off">Not offered yet. Turn on in Customize.</p>
                        <?php if ($canEditPackageCards): ?><button type="button" class="pk-btn pk-btn-outline pk-btn-sm" onclick="openBuilder(<?php echo $id; ?>)">Customize</button><?php endif; ?>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
            <?php if (!$equipmentSetPackages): ?><p class="pk-empty">No equipment sets yet. Create a package with equipment and turn on the Chapel Only option.</p><?php endif; ?>
        </div>
    </section>
</div>

<!-- Read-only package details (opened from a card) -->
<div class="pk-view-overlay" id="pkgViewOverlay" hidden>
    <div class="pk-view" role="dialog" aria-modal="true" aria-labelledby="pkgViewTitle">
        <div class="pk-view-head">
            <div>
                <span class="pk-pill" id="pkgViewType"></span>
                <h3 id="pkgViewTitle"></h3>
                <p class="pk-code" id="pkgViewCode"></p>
            </div>
            <button type="button" class="pk-view-close" data-view-close aria-label="Close">×</button>
        </div>
        <div class="pk-view-body" id="pkgViewBody"></div>
        <div class="pk-view-foot">
            <button type="button" class="pk-btn pk-btn-outline" data-view-close>Close</button>
            <?php if ($canEditPackageCards): ?><button type="button" class="pk-btn pk-btn-primary" id="pkgViewCustomize">Customize</button><?php endif; ?>
        </div>
    </div>
</div>

<?php if ($isHeadManager): ?>
<form method="POST" id="packageChangeRequestForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="request_change">
    <input type="hidden" name="request_note" id="packageRequestNote">
</form>
<?php endif; ?>

<!-- ===================== Package Builder (full overlay) ===================== -->
<div id="builderOverlay" class="builder-overlay" style="display:none;">
    <div class="builder-panel">
        <div class="builder-header dr-modal-hero">
            <div class="dr-modal-hero-inner">
                <div class="dr-modal-hero-icon" aria-hidden="true">+</div>
                <div class="dr-modal-hero-text">
                    <h3 id="builderTitle" class="dr-modal-title"><?php echo $canCreatePackages ? 'Create Service Package' : 'Customize Service Package'; ?></h3>
                    <p class="dr-modal-subtitle">Build a complete package and include the exact services your client needs.</p>
                </div>
                <button type="button" class="dr-modal-close" onclick="closeBuilder()" aria-label="Close">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="dr-modal-hero-accent" aria-hidden="true"></div>
        </div>
        <form method="POST" id="builderForm">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="save_package">
            <input type="hidden" name="id" id="pkgId" value="0">

            <div class="builder-grid">
                <div class="builder-main">
                    <div class="form-row">
                        <div class="form-group"><label>Package Name <span style="color:red;">*</span></label><input type="text" name="name" id="pkgName" class="form-control" required placeholder="e.g. Premium Funeral Package"></div>
                        <div class="form-group"><label>Package Code <span style="color:red;">*</span></label><input type="text" name="code" id="pkgCode" class="form-control" required placeholder="e.g. PRE-001"></div>
                    </div>
                    <div class="form-group"><label>Description</label><textarea name="description" id="pkgDesc" class="form-control" rows="2" placeholder="Describe what this package includes"></textarea></div>

                    <div class="form-section-title">Select Services</div>
                    <p class="hint">Choose services to include in this package</p>
                    <?php foreach ($categoryLabels as $catKey => $catLabel): if (empty($servicesByCategory[$catKey])) continue; ?>
                        <div class="svc-pick-cat"><?php echo $catLabel; ?></div>
                        <div class="svc-pick-grid" id="svcPickGrid-<?php echo $catKey; ?>">
                            <?php foreach ($servicesByCategory[$catKey] as $s): ?>
                            <label class="svc-pick-item">
                                <input type="checkbox" name="service_ids[]" value="<?php echo $s['id']; ?>" class="svc-pick-cb" data-price="<?php echo (float)$s['price']; ?>" data-room-service="<?php echo ($s['category'] === 'chapel') ? '1' : '0'; ?>" data-room-id="<?php echo (int)($s['default_room_id'] ?? 0); ?>" data-room-name="<?php echo htmlspecialchars($s['default_room_name'] ?? ''); ?>" data-room-rate="<?php echo ($s['category'] === 'chapel') ? (float)$s['price'] : 0; ?>">
                                <span class="svc-pick-name"><?php echo htmlspecialchars($s['name']); ?></span> <span class="svc-pick-price">₱<?php echo number_format($s['price'],2); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="svc-pick-cat">CASKET <span style="font-weight:normal;font-size:12px;">(Select one only)</span></div>
                    <div class="svc-pick-grid" id="pkgCasketCards">
                        <?php foreach ($casketCatalog as $casket): ?>
                        <label class="svc-pick-item" style="cursor:pointer;">
                            <input type="radio" name="casket_choice_ui" value="<?php echo (int)$casket['id']; ?>" class="pkg-casket-radio" data-type="<?php echo htmlspecialchars((string)$casket['casket_type'], ENT_QUOTES, 'UTF-8'); ?>" onchange="selectPackageCasket(this)">
                            <span class="svc-pick-name"><?php echo htmlspecialchars($casket['item_name'], ENT_QUOTES, 'UTF-8'); ?> <small style="font-weight:normal;opacity:.8;">— <?php echo htmlspecialchars($casket['casket_type'] ?: 'Unspecified', ENT_QUOTES, 'UTF-8'); ?> (<?php echo (int)$casket['quantity']; ?> units)</small></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="hint">Only one casket can be linked to each package. Caskets are sourced from Inventory Management; selecting one does not deduct stock.</p>
                    <div style="margin-bottom:12px;"><button type="button" class="svc-btn svc-btn-outline" onclick="clearPackageCasket()">Clear Casket Selection</button></div>

                    <div class="form-section-title">Conditional Chapel Accommodation</div>
                    <p class="hint">Optional service rules. Select the chapel service above, then configure eligible rooms. Rules activate only when the client selects a chapel during registration. Rates for days after the benefit come from the Rooms module.</p>
                    <?php foreach ($servicesCatalog as $chapelSvc): if ($chapelSvc['category'] !== 'chapel') continue; ?>
                    <div class="chapel-config" data-chapel-service="<?php echo (int)$chapelSvc['id']; ?>">
                        <strong><?php echo htmlspecialchars($chapelSvc['name']); ?> — Eligible Rooms</strong>
                        <p class="hint">Choose a room, configure its benefit, then add it to the list. You may configure multiple rooms independently.</p>
                        <div class="form-group" style="margin-top:12px;">
                            <label>Select Chapel Room</label>
                            <select class="form-control chapel-room-select">
                                <option value="">Select a room...</option>
                                <?php foreach ($chapels as $chapel): ?>
                                <option value="<?php echo (int)$chapel['id']; ?>"><?php echo htmlspecialchars($chapel['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="chapel-editor" hidden>
                            <p class="hint chapel-regular-rate"></p>
                            <div class="form-row">
                                <div class="form-group"><label>Benefit</label>
                                    <select class="form-control chapel-benefit-type">
                                        <option value="regular">Regular</option>
                                        <option value="discounted" selected>Discounted</option>
                                        <option value="senior">Senior Citizen</option>
                                        <option value="free">Free</option>
                                    </select>
                                </div>
                                <div class="form-group"><label>Benefit Days</label>
                                    <input class="form-control chapel-benefit-days" type="number" min="0" max="365" value="4">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group chapel-rate-field"><label>Discounted Rate / Day</label>
                                    <input class="form-control chapel-discounted-rate" type="number" min="0" step="0.01" value="0" readonly>
                                    <small class="hint">Automatically retrieved from Rooms Management.</small>
                                </div>
                                <div class="form-group"><label>Charge Mode</label>
                                    <select class="form-control chapel-charge-mode">
                                        <option value="additional">Additional Charge</option>
                                        <option value="included">Included in Package</option>
                                    </select>
                                </div>
                            </div>
                            <div style="display:flex;gap:8px;justify-content:flex-end;margin:10px 0;">
                                <button type="button" class="svc-btn svc-btn-outline chapel-cancel">Clear</button>
                                <button type="button" class="svc-btn svc-btn-gold chapel-add-rule">Save Room Configuration</button>
                            </div>
                        </div>
                        <div class="form-section-title" style="margin-top:14px;">Configured Chapel Rooms</div>
                        <div class="chapel-table-wrap">
                            <table class="chapel-rule-table">
                                <thead><tr><th>Room</th><th>Benefit</th><th>Days</th><th>Rate / Day</th><th>Charge Mode</th><th>Actions</th></tr></thead>
                                <tbody class="chapel-rule-rows"></tbody>
                            </table>
                        </div>
                        <p class="hint chapel-empty">No rooms configured yet.</p>
                        <div class="chapel-rule-hidden"></div>
                    </div>
                    <?php endforeach; ?>

                    <div class="form-section-title">Equipment</div>
                    <p class="hint">Select included inventory equipment and quantities. Current inventory prices apply when saving.</p>
                    <div class="svc-pick-grid" id="equipmentPickGrid">
                        <?php foreach ($equipmentCatalog as $item): ?>
                        <div class="svc-pick-item equipment-pick-item" data-active="<?php echo (int)$item['quantity'] > 0 ? '1' : '0'; ?>" data-stock="<?php echo (int)$item['quantity']; ?>">
                            <label class="equipment-pick-label" for="equipment-<?php echo (int)$item['id']; ?>">
                                <input type="checkbox" name="equipment_ids[]" id="equipment-<?php echo (int)$item['id']; ?>" value="<?php echo (int)$item['id']; ?>" class="equipment-pick-cb" data-name="<?php echo htmlspecialchars($item['item_name']); ?>" data-price="<?php echo (float)$item['unit_price']; ?>" data-unit="<?php echo htmlspecialchars($item['category']); ?>">
                                <span><?php echo htmlspecialchars($item['item_name']); ?><?php if ((int)$item['quantity'] <= 0): ?> <small>(out of stock; already included)</small><?php endif; ?></span>
                                <span class="svc-pick-price">₱<?php echo number_format($item['unit_price'], 2); ?> / <?php echo htmlspecialchars($item['category']); ?></span>
                            </label>
                            <span class="hint"><?php echo (int)$item['quantity'] > 0 ? 'Available: ' . (int)$item['quantity'] : 'No stock available'; ?></span>
                            <div class="equipment-quantity">
                                <button type="button" class="svc-btn svc-btn-outline sm" data-equipment-step="-1" aria-label="Decrease <?php echo htmlspecialchars($item['item_name']); ?> quantity" disabled>−</button>
                                <input type="number" name="equipment_quantities[<?php echo (int)$item['id']; ?>]" class="form-control equipment-qty" min="0" max="<?php echo (int)$item['quantity']; ?>" step="1" value="1" aria-label="<?php echo htmlspecialchars($item['item_name']); ?> quantity" disabled>
                                <button type="button" class="svc-btn svc-btn-outline sm" data-equipment-step="1" aria-label="Increase <?php echo htmlspecialchars($item['item_name']); ?> quantity" disabled>+</button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php if (!$equipmentCatalog): ?><p class="hint">No equipment inventory items are currently in stock.</p><?php endif; ?>
                    </div>

                    <div class="form-section-title" style="display:flex;justify-content:space-between;align-items:center;">
                        <span>Add-ons <span class="hint" style="font-weight:400;">(optional extras clients can add)</span></span>
                        <button type="button" class="svc-btn svc-btn-gold sm" onclick="addAddonRow()">+ Add Add-on</button>
                    </div>
                    <div id="addonsContainer"></div>
                </div>

                <div class="builder-side">
                    <div class="form-section-title">Settings</div>
                    <div class="form-group"><label>Category</label>
                        <select name="category" id="pkgCategory" class="form-control">
                            <?php foreach ($pkgTierLabels as $k=>$l): ?><option value="<?php echo $k; ?>"><?php echo $l; ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group"><label>Base Price <span style="color:red;">*</span></label><input type="number" step="0.01" name="base_price" id="pkgBasePrice" class="form-control" required></div>

                    <select name="casket_inventory_id" id="pkgCasketInventory" hidden aria-hidden="true" tabindex="-1">
                        <option value="">No casket</option>
                        <?php foreach ($casketCatalog as $casket): ?>
                        <option value="<?php echo (int)$casket['id']; ?>" data-type="<?php echo htmlspecialchars((string)$casket['casket_type'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($casket['item_name'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-group"><label>Casket Type (used in Registration)</label><input type="text" name="casket_type" id="pkgCasketType" class="form-control" maxlength="150" placeholder="e.g. Wood or Metal Casket"></div>
                    <div class="form-section-title">Package Inclusions Summary</div>
                    <p class="hint" id="packageInclusionsEmpty">No inclusions selected yet.</p>
                    <ul id="packageInclusionsSummary" class="package-inclusions" aria-live="polite"></ul>

                    <label class="chk"><input type="checkbox" name="is_customizable" id="pkgCustomizable" checked> Customizable</label>
                    <?php if ($canEditPackagesDirectly): ?>
                    <label class="pk-co-option" for="pkgChapelOnlyEquipment">
                        <input type="checkbox" name="chapel_only_equipment" value="1" id="pkgChapelOnlyEquipment">
                        <span>
                            <strong>Offer this package's equipment for Chapel Only registrations</strong>
                            <small>When on, staff can pick this package's equipment set when registering a Chapel Only record. Only the equipment is used, not the services or price.</small>
                        </span>
                    </label>
                    <label class="pk-co-option pk-co-sub" for="pkgChapelOnlyDefault">
                        <input type="checkbox" name="is_chapel_only_default" value="1" id="pkgChapelOnlyDefault" disabled>
                        <span>
                            <strong>Use as the default equipment for Chapel Only</strong>
                            <small>Picked automatically for new Chapel Only records. Only one package can be the default; choosing this one replaces the current default.</small>
                        </span>
                    </label>
                    <?php endif; ?>
                    <label class="chk"><input type="checkbox" name="is_active" id="pkgActive" checked> Active</label>
                </div>
            </div>

            <div class="builder-footer">
                <button type="button" class="svc-btn svc-btn-outline" onclick="closeBuilder()">Back</button>
                <button type="submit" class="svc-btn svc-btn-gold" id="builderSubmitBtn">Create Package</button>
            </div>
        </form>
    </div>
</div>

<!-- Hidden action forms -->
<form method="POST" id="deletePkgForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" id="deletePkgId">
</form>
<form method="POST" id="togglePkgForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" id="togglePkgId">
</form>
<form method="POST" id="duplicatePkgForm" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
    <input type="hidden" name="action" value="duplicate"><input type="hidden" name="id" id="duplicatePkgId">
</form>

<script>
const packagesData = <?php echo json_encode($packages); ?>;
const chapelsData = <?php echo json_encode($chapels); ?>;
const editData = <?php echo json_encode([
    'pkg' => $editPkg, 'serviceIds' => $editServiceIds,
    'addons' => $editAddons, 'equipment' => $editEquipment, 'chapelRules' => $editChapelRules
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
const canCreatePackages = <?php echo $canCreatePackages ? 'true' : 'false'; ?>;

// Read-only details for the View dialog (display data only).
const packageViewData = <?php
    $viewData = [];
    foreach ($packages as $p) {
        $pid = (int)$p['id'];
        $ptype = $pkgTypeOf($p);
        $viewData[$pid] = [
            'name' => $p['name'], 'code' => $p['code'], 'description' => (string)$p['description'],
            'type' => $ptype, 'label' => $ptype === 'equipment' ? 'Equipment set' : $pkgTypeLabels[$ptype] . ' · ' . ($pkgTierLabels[(string)$p['category']] ?? ucfirst((string)$p['category'])),
            'price' => (float)$p['base_price'], 'active' => (int)$p['is_active'] === 1,
            'services' => $pkgServiceNames[$pid] ?? [], 'equipment' => $pkgEquipmentItems[$pid] ?? [],
            'casket' => (string)($p['casket_type'] ?? ''), 'chapelOnly' => !empty($p['chapel_only_equipment']),
        ];
    }
    echo json_encode($viewData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>;
let packageTypeFilter = 'all';

function filterPackageCards() {
    const grid = document.getElementById('pkgGrid');
    const equipmentSection = document.getElementById('pkgEquipmentSection');
    const searchInput = document.getElementById('packageSearch');
    const count = document.getElementById('packageBrowserCount');
    const emptyMessage = document.getElementById('packageNoResults');
    if (!grid || !searchInput || !count || !emptyMessage) return;

    const searchTerm = searchInput.value.trim().toLocaleLowerCase();
    const matchesSearch = card => !searchTerm || (card.dataset.search || '').toLocaleLowerCase().includes(searchTerm);
    const cards = Array.from(grid.querySelectorAll('.pk-card'));
    const equipmentCards = Array.from(equipmentSection?.querySelectorAll('.pk-card') || []);
    let visibleCount = 0;

    // "Chapel Only equipment" shows only the equipment sets; the other tabs filter the package grid.
    const showGrid = packageTypeFilter !== 'equipment';
    grid.hidden = !showGrid;
    cards.forEach(card => {
        const isVisible = showGrid && (packageTypeFilter === 'all' || card.dataset.type === packageTypeFilter) && matchesSearch(card);
        card.hidden = !isVisible;
        if (isVisible) visibleCount++;
    });
    const showEquipment = packageTypeFilter === 'all' || packageTypeFilter === 'equipment';
    if (equipmentSection) equipmentSection.hidden = !showEquipment;
    equipmentCards.forEach(card => {
        const isVisible = showEquipment && matchesSearch(card);
        card.hidden = !isVisible;
        if (isVisible) visibleCount++;
    });

    const total = cards.length + equipmentCards.length;
    count.textContent = total ? `Showing ${visibleCount} of ${total}` : '';
    if (cards.length) emptyMessage.hidden = !showGrid || cards.some(card => !card.hidden);
}

document.querySelectorAll('.pk-tabs [data-type]').forEach(tab => {
    tab.addEventListener('click', () => {
        packageTypeFilter = tab.dataset.type;
        document.querySelectorAll('.pk-tabs [data-type]').forEach(t => t.setAttribute('aria-pressed', t === tab ? 'true' : 'false'));
        filterPackageCards();
    });
});
const packageSearch = document.getElementById('packageSearch');
if (packageSearch) packageSearch.addEventListener('input', filterPackageCards);
filterPackageCards();

// Clicking a card (not its menu or buttons) opens the read-only View dialog.
let packageViewLastFocus = null;
function openPackageView(id) {
    const pkg = packageViewData[id];
    const overlay = document.getElementById('pkgViewOverlay');
    if (!pkg || !overlay) return;
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);
    const type = document.getElementById('pkgViewType');
    type.className = 'pk-pill pk-type-' + pkg.type;
    type.textContent = pkg.label + (pkg.active ? '' : ' · Inactive');
    document.getElementById('pkgViewTitle').textContent = pkg.name;
    document.getElementById('pkgViewCode').textContent = pkg.code;
    const price = pkg.type === 'lgu' && pkg.price <= 0 ? 'Covered by LGU' : '₱' + Number(pkg.price).toLocaleString('en-PH', { minimumFractionDigits: 2 });
    const list = items => items.length ? `<ul class="pk-chips">${items.map(i => `<li>${esc(i)}</li>`).join('')}</ul>` : '<p class="pk-muted">None</p>';
    document.getElementById('pkgViewBody').innerHTML = `
        ${pkg.description ? `<p class="pk-view-desc">${esc(pkg.description)}</p>` : ''}
        <dl class="pk-view-list">
            <div><dt>Price</dt><dd>${esc(price)}</dd></div>
            ${pkg.casket ? `<div><dt>Casket</dt><dd>${esc(pkg.casket)}</dd></div>` : ''}
            <div><dt>Chapel Only equipment</dt><dd>${pkg.chapelOnly ? 'Offered' : 'Not offered'}</dd></div>
        </dl>
        <h4>Services</h4>${list(pkg.services)}
        <h4>Equipment</h4>${list(pkg.equipment.map(e => `${e.name} ×${e.qty}`))}`;
    const customize = document.getElementById('pkgViewCustomize');
    if (customize) customize.onclick = () => { closePackageView(); openBuilder(Number(id)); };
    packageViewLastFocus = document.activeElement;
    overlay.hidden = false;
    overlay.querySelector('.pk-view-close').focus();
}
function closePackageView() {
    const overlay = document.getElementById('pkgViewOverlay');
    if (!overlay || overlay.hidden) return;
    overlay.hidden = true;
    if (packageViewLastFocus && packageViewLastFocus.isConnected) packageViewLastFocus.focus();
}
document.addEventListener('click', event => {
    if (event.target.closest('[data-view-close]') || event.target.id === 'pkgViewOverlay') { closePackageView(); return; }
    const card = event.target.closest('.pk-card[data-view-id]');
    if (!card) return;
    const control = event.target.closest('button, a, .pkg-menu-wrap');
    if (control && !control.classList.contains('pk-open')) return;
    openPackageView(card.dataset.viewId);
});
document.addEventListener('keydown', event => { if (event.key === 'Escape') closePackageView(); });

function toggleMenu(id) {
    document.querySelectorAll('.pkg-menu').forEach(m => { if (m.id !== 'menu-'+id) m.style.display = 'none'; });
    const m = document.getElementById('menu-'+id);
    m.style.display = m.style.display === 'block' ? 'none' : 'block';
}
function requestPackageChange() {
    const note = prompt('Describe the service package update you want Admin to review:');
    if (!note || !note.trim()) return;
    document.getElementById('packageRequestNote').value = note.trim();
    document.getElementById('packageChangeRequestForm').submit();
}
document.addEventListener('click', e => {
    if (!e.target.closest('.pkg-menu-wrap')) document.querySelectorAll('.pkg-menu').forEach(m => m.style.display = 'none');
});

function deletePkg(id) { if (!confirm('Delete this package?')) return; document.getElementById('deletePkgId').value = id; document.getElementById('deletePkgForm').submit(); }
function togglePkg(id) { document.getElementById('togglePkgId').value = id; document.getElementById('togglePkgForm').submit(); }
function duplicatePkg(id) { document.getElementById('duplicatePkgId').value = id; document.getElementById('duplicatePkgForm').submit(); }

function addAddonRow(prefill) {
    prefill = prefill || {};
    const row = document.createElement('div');
    row.className = 'item-row addon';
    row.innerHTML = `
        <input type="text" name="addon_name[]" class="form-control" placeholder="Add-on name" value="${prefill.addon_name||''}">
        <input type="text" name="addon_desc[]" class="form-control" placeholder="Description" value="${prefill.description||''}">
        <input type="number" step="0.01" name="addon_price[]" class="form-control price" placeholder="Price" value="${prefill.price||''}">
        <button type="button" class="row-del" onclick="this.parentElement.remove(); recalculatePackageTotal();">🗑</button>`;
    row.querySelectorAll('input').forEach(el => el.addEventListener('input', recalculatePackageTotal));
    document.getElementById('addonsContainer').appendChild(row);
}

function getSelectedRoomMeta() {
    const checkedService = document.querySelector('.svc-pick-cb[data-room-service="1"]:checked');
    if (!checkedService) return { roomName: '', roomRate: 0 };

    const roomName = checkedService.dataset.roomName || 'Selected room';
    const roomRate = parseFloat(checkedService.dataset.roomRate || '0');
    return { roomName, roomRate };
}

function getRoomSubtotal() {
    const roomDaysInput = document.getElementById('packageRoomDays');
    const roomMeta = getSelectedRoomMeta();
    if (!roomMeta.roomRate) return 0;

    const rawDays = parseInt(roomDaysInput?.value ?? '1', 10);
    const days = Number.isFinite(rawDays) && rawDays > 0 ? rawDays : 1;
    return roomMeta.roomRate * days;
}

function updateRoomSelectionVisibility() {
    const roomMeta = getSelectedRoomMeta();
    const hasRoomService = !!document.querySelector('.svc-pick-cb[data-room-service="1"]:checked');
    const panel = document.getElementById('packageRoomSelection');
    const roomNameField = document.getElementById('packageRoomName');
    const summary = document.getElementById('packageRoomSummary');

    if (panel) {
        panel.style.display = hasRoomService ? 'block' : 'none';
    }
    if (roomNameField) {
        roomNameField.textContent = hasRoomService ? roomMeta.roomName : '—';
    }
    if (summary) {
        const subtotal = getRoomSubtotal();
        summary.textContent = hasRoomService ? 'Room subtotal: ₱' + subtotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '₱0.00';
    }
}

function equipmentQuantity(input) {
    const quantity = Number(input.value);
    const stock = Number(input.closest('.equipment-pick-item').dataset.stock);
    return Number.isInteger(quantity) && quantity >= 0 ? Math.min(quantity, stock) : 0;
}

function syncPackageEquipment() {
    document.querySelectorAll('.equipment-pick-item').forEach(row => {
        const checked = row.querySelector('.equipment-pick-cb').checked;
        row.querySelectorAll('.equipment-qty, [data-equipment-step]').forEach(control => { control.disabled = !checked; });
        row.querySelector('.equipment-qty').required = checked;
    });
}

function updatePackageInclusionsSummary() {
    const summary = document.getElementById('packageInclusionsSummary');
    if (!summary) return;
    const inclusions = [];
    document.querySelectorAll('.svc-pick-cb:checked').forEach(cb => {
        inclusions.push(cb.closest('.svc-pick-item').querySelector('.svc-pick-name').textContent);
    });
    document.querySelectorAll('.equipment-pick-cb:checked').forEach(cb => {
        const quantity = equipmentQuantity(cb.closest('.equipment-pick-item').querySelector('.equipment-qty'));
        inclusions.push(`${cb.dataset.name} (${quantity} ${cb.dataset.unit})`);
    });
    document.querySelectorAll('#addonsContainer .item-row').forEach(row => {
        const name = row.querySelector('[name="addon_name[]"]').value.trim();
        if (name) inclusions.push(name);
    });
    summary.replaceChildren();
    inclusions.forEach(name => {
        const li = document.createElement('li');
        li.textContent = name;
        summary.appendChild(li);
    });
    document.getElementById('packageInclusionsEmpty').hidden = inclusions.length > 0;
}

function recalculatePackageTotal() {
    let total = 0;
    document.querySelectorAll('.svc-pick-cb:checked').forEach(cb => {
        const isRoomService = cb.dataset.roomService === '1';
        if (!isRoomService) {
            total += parseFloat(cb.dataset.price || 0);
        }
    });

    document.querySelectorAll('#addonsContainer .item-row').forEach(row => {
        const priceInput = row.querySelector('[name="addon_price[]"]');
        const price = parseFloat(priceInput?.value || '0');
        total += Number.isFinite(price) ? price : 0;
    });

    total += getRoomSubtotal();
    document.querySelectorAll('.equipment-pick-cb:checked').forEach(cb => {
        const quantity = equipmentQuantity(cb.closest('.equipment-pick-item').querySelector('.equipment-qty'));
        total += Number(cb.dataset.price) * quantity;
    });

    const basePriceInput = document.getElementById('pkgBasePrice');
    if (basePriceInput) {
        basePriceInput.value = total.toFixed(2);
    }
    updateRoomSelectionVisibility();
    updatePackageInclusionsSummary();
}


const chapelRuleState = new Map();
function chapelMoney(value) {
    return '₱' + Number(value || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2});
}
function chapelServiceSelected(serviceId) {
    return !!document.querySelector('.svc-pick-cb[data-room-service="1"][value="' + serviceId + '"]:checked');
}
function renderChapelRules(panel) {
    const serviceId = panel.dataset.chapelService;
    const rules = chapelRuleState.get(serviceId) || {};
    const tbody = panel.querySelector('.chapel-rule-rows');
    tbody.replaceChildren();
    const hidden = panel.querySelector('.chapel-rule-hidden');
    hidden.replaceChildren();
    Object.entries(rules).forEach(([roomId, rule]) => {
        const room = chapelsData.find(c => String(c.id) === String(roomId));
        if (!room) return;
        const tr = document.createElement('tr');
        [room.name, rule.benefit_type, rule.benefit_days,
         rule.benefit_type === 'free' ? chapelMoney(0) :
         rule.benefit_type === 'regular' ? chapelMoney(room.regular_rate || room.daily_rate) :
         rule.benefit_type === 'senior' ? chapelMoney(room.senior_rate) : chapelMoney(room.discounted_rate),
         rule.charge_mode === 'included' ? 'Included in Package' : 'Additional Charge'].forEach(value => {
            const td = document.createElement('td');
            td.textContent = value;
            tr.appendChild(td);
        });
        const actions = document.createElement('td');
        const edit = document.createElement('button');
        edit.type = 'button'; edit.className = 'svc-btn svc-btn-outline sm';
        edit.textContent = 'Edit';
        edit.addEventListener('click', () => {
            panel.querySelector('.chapel-room-select').value = roomId;
            panel.querySelector('.chapel-room-select').dispatchEvent(new Event('change'));
        });
        const remove = document.createElement('button');
        remove.type = 'button'; remove.className = 'svc-btn svc-btn-outline sm';
        remove.textContent = 'Remove'; remove.style.marginLeft = '5px';
        remove.addEventListener('click', () => {
            delete rules[roomId];
            chapelRuleState.set(serviceId, rules);
            renderChapelRules(panel);
            if (panel.querySelector('.chapel-room-select').value === roomId) clearChapelEditor(panel);
        });
        actions.append(edit, remove);
        tr.appendChild(actions); tbody.appendChild(tr);
        // Preserve the original PHP POST format and server-side validation.
        const prefix = `chapel_rules[${serviceId}][${roomId}]`;
        Object.entries({...rule, enabled: '1'}).forEach(([field, value]) => {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = `${prefix}[${field}]`; input.value = String(value);
            hidden.appendChild(input);
        });
    });
    panel.querySelector('.chapel-empty').hidden = Object.keys(rules).length > 0;
}
function clearChapelEditor(panel) {
    panel.querySelector('.chapel-room-select').value = '';
    panel.querySelector('.chapel-editor').hidden = true;
}
function initChapelPanels(savedRules = {}) {
    document.querySelectorAll('.chapel-config').forEach(panel => {
        const serviceId = panel.dataset.chapelService;
        const saved = savedRules[serviceId] || {};
        const rules = {};
        Object.entries(saved).forEach(([id, r]) => {
            rules[id] = {
                benefit_type: r.benefit_type || 'discounted',
                benefit_days: Number(r.benefit_days ?? 4),
                discounted_daily_rate: Number(r.discounted_daily_rate ?? 0),
                charge_mode: r.charge_mode || 'additional'
            };
        });
        chapelRuleState.set(serviceId, rules);
        clearChapelEditor(panel);
        renderChapelRules(panel);
        panel.hidden = !chapelServiceSelected(serviceId);
    });
}
document.querySelectorAll('.chapel-config').forEach(panel => {
    const select = panel.querySelector('.chapel-room-select');
    const benefit = panel.querySelector('.chapel-benefit-type');
    const rateField = panel.querySelector('.chapel-rate-field');
    const editor = panel.querySelector('.chapel-editor');
    const updateRateField = () => {
        rateField.hidden = benefit.value !== 'discounted' && benefit.value !== 'senior';
        const room = chapelsData.find(c => String(c.id) === select.value);
        const rateInput = panel.querySelector('.chapel-discounted-rate');
        if (room) rateInput.value = benefit.value === 'senior' ? room.senior_rate : room.discounted_rate;
    };
    benefit.addEventListener('change', updateRateField);
    select.addEventListener('change', () => {
        const room = chapelsData.find(c => String(c.id) === select.value);
        editor.hidden = !room;
        if (!room) return;
        panel.querySelector('.chapel-regular-rate').textContent =
            'Room rates — Regular: ' + chapelMoney(room.regular_rate || room.daily_rate) +
            ' | Discounted: ' + chapelMoney(room.discounted_rate) +
            ' | Senior: ' + chapelMoney(room.senior_rate) + ' / day';
        const rule = (chapelRuleState.get(panel.dataset.chapelService) || {})[select.value] || {};
        benefit.value = rule.benefit_type || 'discounted';
        panel.querySelector('.chapel-benefit-days').value = rule.benefit_days ?? 4;
        panel.querySelector('.chapel-discounted-rate').value = rule.discounted_daily_rate ?? 0;
        panel.querySelector('.chapel-charge-mode').value = rule.charge_mode || 'additional';
        updateRateField();
    });
    panel.querySelector('.chapel-cancel').addEventListener('click', () => clearChapelEditor(panel));
    panel.querySelector('.chapel-add-rule').addEventListener('click', () => {
        const roomId = select.value;
        const days = Number(panel.querySelector('.chapel-benefit-days').value);
        const rate = Number(panel.querySelector('.chapel-discounted-rate').value);
        if (!roomId || !Number.isInteger(days) || days < 0 || days > 365 ||
            !Number.isFinite(rate) || rate < 0) {
            alert('Please select a room and enter valid benefit days and rate.');
            return;
        }
        const rules = chapelRuleState.get(panel.dataset.chapelService) || {};
        rules[roomId] = {
            benefit_type: benefit.value,
            benefit_days: days,
            discounted_daily_rate: benefit.value === 'discounted' || benefit.value === 'senior' ? rate : 0,
            charge_mode: panel.querySelector('.chapel-charge-mode').value
        };
        chapelRuleState.set(panel.dataset.chapelService, rules);
        renderChapelRules(panel);
        clearChapelEditor(panel);
    });
});

function syncPackageCasket() {
    const sel = document.getElementById('pkgCasketInventory');
    const type = document.getElementById('pkgCasketType');
    if (!sel || !type) return;
    const selected = sel.options[sel.selectedIndex];
    if (sel.value && selected) type.value = selected.dataset.type || '';
    type.readOnly = !!sel.value;
    document.querySelectorAll('.pkg-casket-radio').forEach(radio => {
        radio.checked = radio.value === sel.value;
    });
}
function selectPackageCasket(radio) {
    const sel = document.getElementById('pkgCasketInventory');
    if (!sel || !radio) return;
    sel.value = radio.value;
    syncPackageCasket();
}
function clearPackageCasket() {
    const sel = document.getElementById('pkgCasketInventory');
    const type = document.getElementById('pkgCasketType');
    if (!sel) return;
    sel.value = '';
    if (type) type.value = '';
    syncPackageCasket();
}
function openBuilder(id) {
    if (!id && !canCreatePackages) return;

    document.getElementById('builderForm').reset();
    document.getElementById('addonsContainer').innerHTML = '';
    document.querySelectorAll('.svc-pick-cb').forEach(cb => cb.checked = false);
    clearPackageCasket();
    document.querySelectorAll('.equipment-pick-item').forEach(row => {
        const cb = row.querySelector('.equipment-pick-cb');
        cb.checked = false;
        cb.disabled = row.dataset.active !== '1';
        row.hidden = cb.disabled;
        row.querySelector('.equipment-qty').value = 1;
    });

    if (id) {
        // Fetch prefill via inline PHP data if it matches the ?edit= id already rendered,
        // otherwise just navigate so PHP can prefill server-side.
        if (!editData.pkg || parseInt(editData.pkg.id) !== id) {
            window.location.href = '?edit=' + id;
            return;
        }
        const p = editData.pkg;
        document.getElementById('builderTitle').textContent = 'Customize Package';
        document.getElementById('builderSubmitBtn').textContent = 'Save Changes';
        document.getElementById('pkgId').value = p.id;
        document.getElementById('pkgName').value = p.name;
        document.getElementById('pkgCode').value = p.code;
        document.getElementById('pkgDesc').value = p.description || '';
        document.getElementById('pkgCategory').value = p.category;
        document.getElementById('pkgBasePrice').value = p.base_price;
        document.getElementById('pkgCasketInventory').value = p.casket_inventory_id || '';
        document.getElementById('pkgCasketType').value = p.casket_type || '';
        syncPackageCasket();
        document.getElementById('pkgCustomizable').checked = parseInt(p.is_customizable) === 1;
        const chapelOnlyBox = document.getElementById('pkgChapelOnlyEquipment');
        if (chapelOnlyBox) chapelOnlyBox.checked = parseInt(p.chapel_only_equipment) === 1;
        const chapelOnlyDefaultBox = document.getElementById('pkgChapelOnlyDefault');
        if (chapelOnlyDefaultBox) chapelOnlyDefaultBox.checked = parseInt(p.is_chapel_only_default) === 1;
        document.getElementById('pkgActive').checked = parseInt(p.is_active) === 1;
        (editData.serviceIds || []).forEach(sid => {
            const cb = document.querySelector(`.svc-pick-cb[value="${sid}"]`);
            if (cb) cb.checked = true;
        });
        (editData.addons || []).forEach(a => addAddonRow(a));
        (editData.equipment || []).forEach(item => {
            const cb = document.getElementById('equipment-' + item.inventory_id);
            if (!cb) return;
            cb.disabled = false;
            cb.checked = true;
            const row = cb.closest('.equipment-pick-item');
            row.hidden = false;
            const quantityInput = row.querySelector('.equipment-qty');
            quantityInput.value = Math.min(Number(item.quantity), Number(row.dataset.stock));
        });
    } else {
        document.getElementById('builderTitle').textContent = 'Create Service Package';
        document.getElementById('builderSubmitBtn').textContent = 'Create Package';
    }
    initChapelPanels(id ? (editData.chapelRules || {}) : {});
    syncChapelOnlyDefault();
    syncPackageEquipment();
    recalculatePackageTotal();
    document.getElementById('builderOverlay').style.display = 'flex';
}
// "Use as the default" only makes sense for a package that is offered for Chapel Only.
function syncChapelOnlyDefault() {
    const offer = document.getElementById('pkgChapelOnlyEquipment');
    const def = document.getElementById('pkgChapelOnlyDefault');
    if (!offer || !def) return;
    def.disabled = !offer.checked;
    if (!offer.checked) def.checked = false;
    def.closest('.pk-co-option')?.classList.toggle('is-disabled', !offer.checked);
}
document.getElementById('pkgChapelOnlyEquipment')?.addEventListener('change', syncChapelOnlyDefault);

function closeBuilder() {
    document.getElementById('builderOverlay').style.display = 'none';
    if (window.location.search.includes('edit=')) window.location.href = window.location.pathname;
}

document.addEventListener('change', (event) => {
    if (event.target.matches('.equipment-pick-cb, .equipment-qty')) {
        syncPackageEquipment();
        recalculatePackageTotal();
    }
    if (event.target.matches('.svc-pick-cb')) {
        if (event.target.dataset.roomService === '1') {
            document.querySelectorAll('.chapel-config').forEach(panel => {
                panel.hidden = !chapelServiceSelected(panel.dataset.chapelService);
            });
        }
        recalculatePackageTotal();
    }
    if (event.target.id === 'packageRoomDays') {
        recalculatePackageTotal();
    }
});

document.addEventListener('input', (event) => {
    if (event.target.matches('.equipment-qty')) {
        const input = event.target;
        const stock = Number(input.closest('.equipment-pick-item').dataset.stock);
        if (input.value !== '') {
            const quantity = Number(input.value);
            if (quantity < 0) input.value = '0';
            else if (quantity > stock) input.value = String(stock);
        }
        recalculatePackageTotal();
    }
    if (event.target && (event.target.id === 'packageRoomDays' || event.target.matches('.svc-pick-cb'))) {
        recalculatePackageTotal();
    }
});

document.addEventListener('click', event => {
    const button = event.target.closest('[data-equipment-step]');
    if (!button) return;
    const row = button.closest('.equipment-pick-item');
    const input = row.querySelector('.equipment-qty');
    const stock = Number(row.dataset.stock);
    const step = Number(button.dataset.equipmentStep);
    const currentQuantity = equipmentQuantity(input);
    if (step > 0 && currentQuantity >= stock) {
        alert('Maximum available stock reached');
        return;
    }
    input.value = Math.max(0, Math.min(stock, currentQuantity + step));
    recalculatePackageTotal();
});

const packageRoomDays = document.getElementById('packageRoomDays');
if (packageRoomDays) {
    packageRoomDays.addEventListener('input', recalculatePackageTotal);
}

<?php if ($editPkg): ?>
window.addEventListener('DOMContentLoaded', () => openBuilder(<?php echo (int)$editPkg['id']; ?>));
<?php endif; ?>
</script>

<style>

/* Chapel room editor: inherits existing FIS form controls and buttons. */
.chapel-config { margin:12px 0; padding:14px; border:1px solid #ddd; border-radius:8px; background:#fff; }
.chapel-config[hidden], .chapel-editor[hidden], .chapel-rate-field[hidden], .chapel-empty[hidden] { display:none !important; }
.chapel-table-wrap { width:100%; overflow-x:auto; }
.chapel-rule-table { width:100%; border-collapse:collapse; font-size:.8rem; }
.chapel-rule-table th, .chapel-rule-table td { text-align:left; padding:9px 7px; border-bottom:1px solid #e5e7eb; }
.chapel-rule-table th { color:#1a2535; font-weight:700; }
.chapel-rule-table td:last-child { white-space:nowrap; }
.chapel-editor { padding:12px 0 4px; }

/* ── Package grid redesign (theme: #1b2f2a / #d6b46d / #f5f2ec; builder styles below are unchanged) ── */
.main-content:has(.pk-header) { background: #f5f2ec; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.pk-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin: 0 0 18px; }
.pk-eyebrow { font-size: 13px; color: #6e7a74; }
.pk-title { margin: 2px 0 4px; font-size: 28px; font-weight: 700; color: #1b2f2a; line-height: 1.2; }
.pk-subtitle { margin: 0; font-size: 14px; color: #6e7a74; }
.pk-header-actions { display: flex; gap: 10px; flex-wrap: wrap; }
.pk-btn { display: inline-flex; align-items: center; justify-content: center; height: 38px; padding: 0 18px; border-radius: 999px; font: inherit; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; white-space: nowrap; }
.pk-btn-sm { height: 32px; padding: 0 14px; font-size: 13px; }
.pk-btn-outline { border: 1px solid #e7e2d8; background: #fff; color: #1b2f2a; }
.pk-btn-outline:hover { background: #faf9f6; }
.pk-btn-primary { border: 1px solid #1b2f2a; background: #1b2f2a; color: #fff; }
.pk-btn-primary:hover { background: #26413a; }
.pk-btn:focus-visible, .pk-tabs button:focus-visible, .pk-open:focus-visible { outline: 2px solid #d6b46d; outline-offset: 2px; }

.pk-toolbar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin: 0 0 18px; }
.pk-tabs { display: inline-flex; flex-wrap: wrap; gap: 2px; padding: 3px; border-radius: 999px; background: #ebe6db; }
.pk-tabs button { height: 32px; padding: 0 14px; border: 0; border-radius: 999px; background: transparent; color: #4a5a53; font: inherit; font-size: 13px; font-weight: 500; cursor: pointer; }
.pk-tabs button[aria-pressed="true"] { background: #fff; color: #1b2f2a; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.08); }
.pk-search { position: relative; flex: 1 1 240px; max-width: 380px; margin: 0; }
.pk-search svg { position: absolute; left: 12px; top: 50%; width: 16px; height: 16px; color: #7b8783; transform: translateY(-50%); pointer-events: none; }
.pk-search input { width: 100%; height: 38px; box-sizing: border-box; padding: 0 14px 0 36px; border: 1px solid #e7e2d8; border-radius: 999px; background: #fff; color: #1b2f2a; font: inherit; font-size: 14px; }
.pk-search input:focus { outline: none; border-color: #d6b46d; box-shadow: 0 0 0 3px rgba(214,180,109,.22); }
.pk-count { margin-left: auto; color: #6e7a74; font-size: 13px; white-space: nowrap; }

.pk-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
.pk-grid[hidden], .pk-card[hidden], .pk-equipment[hidden] { display: none; }
.pk-card { display: flex; flex-direction: column; gap: 8px; min-width: 0; padding: 16px; border: 1px solid #e7e2d8; border-radius: 12px; background: #fff; cursor: pointer; transition: border-color .15s ease; }
.pk-card:hover { border-color: #cfc6b3; }
.pk-card.is-inactive { background: #faf9f6; }
.pk-card.is-inactive .pk-name, .pk-card.is-inactive .pk-price, .pk-card.is-inactive .pk-chips li { color: #9aa59f; }
.pk-top { display: flex; align-items: center; gap: 6px; min-height: 26px; }
.pk-top .pkg-menu-wrap { margin-left: auto; }
.pk-pill { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.pk-type-lgu { background: #e6f1fb; color: #0c447c; }
.pk-type-atneed { background: #e3f2e6; color: #1f6b3a; }
.pk-type-preneed { background: #ecebfd; color: #3c3489; }
.pk-type-equipment { background: #fbefd7; color: #854f0b; }
.pk-type-other { background: #efeee9; color: #444441; }
.pk-pill-inactive { background: #efeee9; color: #6b6a64; }
.pk-cust { color: #8a6a24; font-size: 14px; cursor: help; }
.pk-open { display: block; width: 100%; padding: 0; border: 0; background: none; text-align: left; font: inherit; cursor: pointer; }
.pk-name { font-size: 15px; font-weight: 700; color: #1b2f2a; overflow-wrap: anywhere; }
.pk-code { margin-left: 6px; font-size: 12px; font-weight: 500; color: #8a9591; }
.pk-chips { display: flex; flex-wrap: wrap; gap: 4px; margin: 0; padding: 0; list-style: none; }
.pk-chips li { padding: 2px 8px; border-radius: 999px; background: #f4f1ea; color: #4a5a53; font-size: 11.5px; }
.pk-chips .pk-chip-more { background: transparent; color: #8a9591; }
.pk-desc { margin: 0; overflow: hidden; color: #6e7a74; font-size: 13px; text-overflow: ellipsis; white-space: nowrap; }
.pk-foot { display: flex; align-items: flex-end; justify-content: space-between; gap: 10px; margin-top: auto; padding-top: 10px; border-top: 1px solid #f1eee7; }
.pk-price { font-size: 16px; font-weight: 700; color: #1b2f2a; }
.pk-items { font-size: 12px; color: #8a9591; }
.pk-foot-status { align-items: center; flex-wrap: wrap; }
.pk-status { margin: 0; font-size: 13px; font-weight: 600; }
.pk-status.is-on { color: #1f6b3a; }
.pk-status.is-off { color: #854f0b; }

.pk-equipment { margin-top: 28px; }
.pk-section-title { margin: 0 0 12px; font-size: 17px; font-weight: 700; color: #1b2f2a; }
.pk-section-title span { font-size: 13px; font-weight: 400; color: #6e7a74; }
.pk-banner { margin: 0 0 14px; padding: 12px 14px; border: 1px solid #f0dcae; border-radius: 12px; background: #fbefd7; color: #854f0b; font-size: 13px; line-height: 1.5; }
.pk-banner strong { display: block; }
.pk-empty { grid-column: 1 / -1; margin: 10px 0; color: #8a9591; font-size: 13px; }
.pk-muted { margin: 0; color: #8a9591; font-size: 13px; }

/* View dialog (above the page, below the builder overlay) */
.pk-view-overlay { position: fixed; inset: 0; z-index: 2900; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(15,23,20,.42); }
.pk-view-overlay[hidden] { display: none; }
.pk-view { display: flex; flex-direction: column; width: min(520px, 100%); max-height: calc(100vh - 32px); border: 1px solid #e7e2d8; border-radius: 12px; background: #fff; overflow: hidden; }
.pk-view-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 16px 18px 12px; border-bottom: 2px solid #d6b46d; }
.pk-view-head h3 { margin: 6px 0 0; font-size: 18px; color: #1b2f2a; }
.pk-view-head .pk-code { margin: 2px 0 0; }
.pk-view-close { width: 32px; height: 32px; border: 0; border-radius: 50%; background: transparent; color: #6e7a74; font-size: 22px; line-height: 1; cursor: pointer; }
.pk-view-close:hover { background: #f1eee7; }
.pk-view-body { padding: 14px 18px; overflow-y: auto; font-size: 14px; color: #2f3d37; }
.pk-view-body h4 { margin: 14px 0 6px; font-size: 13px; color: #1b2f2a; }
.pk-view-desc { margin: 0 0 12px; line-height: 1.5; white-space: pre-line; }
.pk-view-list { display: grid; gap: 6px; margin: 0; }
.pk-view-list div { display: flex; justify-content: space-between; gap: 12px; }
.pk-view-list dt { color: #6e7a74; }
.pk-view-list dd { margin: 0; font-weight: 600; text-align: right; }
.pk-view-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 12px 18px; border-top: 1px solid #e7e2d8; }

/* Builder: the Chapel Only equipment option, shown more prominently */
.pk-co-option { display: flex; align-items: flex-start; gap: 10px; margin: 0 0 12px; padding: 10px 12px; border: 1px solid #f0dcae; border-radius: 10px; background: #fdf8ec; cursor: pointer; }
.pk-co-option input { width: auto; margin-top: 3px; accent-color: #1b2f2a; }
.pk-co-option strong { display: block; font-size: .84rem; color: #1b2f2a; }
.pk-co-option small { display: block; margin-top: 2px; font-size: .76rem; font-weight: 400; color: #6e7a74; line-height: 1.4; }
.pk-co-sub { margin-left: 18px; background: #fff; }
.pk-co-option.is-disabled { opacity: .55; cursor: not-allowed; }
.pk-pill-default { background: #1b2f2a; color: #fff; }

@media (max-width: 1199px) { .pk-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 640px) {
    .pk-grid { grid-template-columns: minmax(0, 1fr); }
    .pk-tabs { width: 100%; }
    .pk-search { max-width: none; }
    .pk-count { margin-left: 0; }
}
.pkg-menu-wrap { position: relative; }
.pkg-menu-btn { background: none; border: none; font-size: 1.2rem; cursor: pointer; color: #888; padding: 0 6px; }
.pkg-menu { display: none; position: absolute; right: 0; top: 24px; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; box-shadow: 0 4px 14px rgba(0,0,0,0.12); z-index: 20; min-width: 130px; overflow: hidden; }
.pkg-menu a { display: block; padding: 8px 14px; font-size: 0.82rem; color: #333; text-decoration: none; }
.pkg-menu a:hover { background: #f3f4f6; }
.pkg-menu a.danger { color: #ef4444; }

.svc-btn { padding: 8px 16px; border-radius: 10px; font-size: 0.83rem; font-weight: 700; border: none; cursor: pointer; text-decoration: none; display: inline-block; letter-spacing: 0.02em; }
.svc-btn.sm { padding: 5px 10px; font-size: 0.76rem; }
.svc-btn:hover { filter: brightness(0.93); }
.svc-btn-outline { background: #f3f4f6; color: #333; border: 1px solid #ddd; }
.svc-btn-gold { background: linear-gradient(135deg, var(--color-primary) 0%, var(--color-primary) 100%); color: #fff; }
.no-data { grid-column: 1/-1; text-align: center; color: #888; padding: 40px 0; }

/* Builder overlay */
.builder-overlay { position: fixed; inset: 0; background: rgba(15, 23, 20, 0.42); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); z-index: 3000; display: flex; align-items: flex-start; justify-content: center; overflow-y: auto; padding: 28px 16px; }
.builder-panel { background: #ffffff; border-radius: 22px; width: min(100%, 940px); max-height: 82vh; box-shadow: 0 24px 60px -20px rgba(15, 23, 20, 0.35), 0 8px 24px -12px rgba(15, 23, 20, 0.2); overflow: hidden; border: 1px solid rgba(148, 163, 184, 0.12); display: flex; flex-direction: column; }
.builder-panel > form { display: flex; flex-direction: column; min-height: 0; flex: 1 1 auto; }
.builder-header { display: block; padding: 0; border-bottom: 1px solid #eef2ee; background: linear-gradient(180deg, #f8faf8 0%, #ffffff 100%); position: relative; border-top-left-radius: 22px; border-top-right-radius: 22px; flex-shrink: 0; }
.builder-header::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 3px; background: linear-gradient(90deg, var(--color-primary) 0%, var(--color-primary) 35%, var(--color-accent) 65%, var(--color-accent) 100%); }
.builder-header .dr-modal-hero-inner {
    display: flex; align-items: flex-start; gap: 14px; padding: 22px 24px 18px;
}
.builder-header .dr-modal-hero-icon {
    width: 44px; height: 44px; flex-shrink: 0; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; color: var(--color-primary); background: #edf6f2; border: 1px solid #cfe2d7; font-size: 1.8rem; line-height: 1; font-weight: 700;
}
.builder-header .dr-modal-hero-text { flex: 1; min-width: 0; }
.builder-header .dr-modal-title { margin: 0 0 2px; font-size: 1.15rem; font-weight: 800; color: var(--color-text-primary); letter-spacing: -0.01em; }
.builder-header .dr-modal-subtitle { margin: 0; font-size: .84rem; color: var(--color-text-muted); line-height: 1.4; }
.builder-header .dr-modal-close {
    width: 36px; height: 36px; border-radius: 10px; border: 1px solid transparent; background: transparent; color: var(--color-text-muted); cursor: pointer; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.builder-header .dr-modal-close svg { width: 16px; height: 16px; }
.builder-header .dr-modal-close:hover { background: #f3f4f6; color: #111827; border-color: #e5e7eb; }
.builder-header .dr-modal-hero-accent { height: 3px; background: linear-gradient(90deg, var(--color-primary) 0%, var(--color-primary) 35%, var(--color-accent) 65%, var(--color-accent) 100%); }
.builder-grid { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(250px, 0.8fr); gap: 18px; padding: 20px 24px; background: #fff; overflow-y: auto; flex: 1 1 auto; min-height: 0; max-height: calc(82vh - 136px); }
.builder-main, .builder-side { min-width: 0; }
.builder-side { background: #f9fafb; border: 1px solid #eef2ee; border-radius: 14px; padding: 16px; align-self: start; }
.builder-footer { display: flex; justify-content: flex-end; gap: 12px; padding: 14px 24px 18px; background: #fff; border-top: 1px solid #eef2ee; box-shadow: 0 -6px 20px -12px rgba(15, 23, 20, 0.12); flex-shrink: 0; }

.form-section-title { font-weight: 700; font-size: 0.9rem; color: #1a2535; margin: 18px 0 8px; padding-bottom: 6px; border-bottom: 2px solid var(--color-accent); }
.hint { font-size: 0.76rem; color: var(--color-text-muted); margin: -4px 0 8px; }
.svc-pick-cat { font-weight: 700; font-size: 0.77rem; letter-spacing: 0.08em; text-transform: uppercase; color: var(--color-primary); margin: 12px 0 6px; }
.svc-pick-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 12px; margin-bottom: 6px; }
.svc-pick-item { display: flex; align-items: center; gap: 8px; font-size: 0.84rem; background: #fff; padding: 8px 10px; border-radius: 10px; border: 1px solid #e5e7eb; color: #1f2937; }
.svc-pick-item input { width: auto; accent-color: var(--color-primary); }
.svc-pick-price { margin-left: auto; color: var(--color-accent); font-weight: 700; font-size: 0.78rem; }
.equipment-pick-item { flex-direction: column; align-items: stretch; }
.equipment-pick-item[hidden] { display: none; }
.equipment-pick-label { display: flex; align-items: center; gap: 8px; margin: 0; }
.equipment-pick-label span { overflow-wrap: anywhere; }
.equipment-quantity { display: flex; align-items: center; gap: 6px; padding-left: 22px; }
.builder-main .equipment-qty { width: 84px; min-height: 32px; padding: 4px 8px; text-align: center; }
.equipment-quantity button { min-width: 32px; }
.equipment-quantity :disabled { opacity: .5; cursor: default; }
.package-inclusions { margin: 0; padding-left: 18px; color: #374151; font-size: .82rem; line-height: 1.6; overflow-wrap: anywhere; }

.item-row.addon { grid-template-columns: 2fr 2fr 100px 34px; }
.item-row .form-control { padding: 8px 10px; font-size: 0.8rem; height: 38px; border-radius: 10px; }
.row-del { background: #fef2f2; color: #ef4444; border: none; border-radius: 8px; height: 34px; cursor: pointer; }

.chk { display: flex; align-items: center; gap: 8px; font-weight: 500; font-size: 0.85rem; margin-bottom: 12px; color: #374151; }
.chk input { width: auto; accent-color: var(--color-primary); }

.builder-main .form-group,
.builder-side .form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 12px;
}
.builder-main label,
.builder-side label {
    font-size: 0.78rem;
    font-weight: 600;
    color: #374151;
}
.builder-main .form-control,
.builder-side .form-control,
.builder-main textarea,
.builder-side textarea,
.builder-main select,
.builder-side select {
    width: 100%;
    min-height: 42px;
    padding: 0 14px;
    border-radius: 12px;
    border: 1px solid #e5e7eb;
    background: #fff;
    font-size: 0.88rem;
    color: #111827;
    font-family: inherit;
}
.builder-main textarea { min-height: 96px; padding: 12px 14px; resize: vertical; }
.builder-main .form-control:focus,
.builder-side .form-control:focus,
.builder-main textarea:focus,
.builder-side textarea:focus,
.builder-main select:focus,
.builder-side select:focus {
    outline: none;
    border-color: var(--color-primary);
    box-shadow: 0 0 0 4px rgba(27, 94, 32, 0.10);
}

@media (max-width: 780px) {
    .package-browser-controls { align-items: stretch; flex-direction: column; }
    .package-browser-field { min-width: 0; width: 100%; }
    .package-browser-count { padding: 0; }
    .builder-grid { grid-template-columns: 1fr; }
    .svc-pick-grid { grid-template-columns: 1fr; }
    .item-row.addon { grid-template-columns: 1fr; }
}
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
