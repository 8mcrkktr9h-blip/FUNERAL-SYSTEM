<?php
/**
 * tools/_deceased_form_fields.php
 *
 * Shared form fields for adding / editing a deceased registry record.
 * Apple-inspired, green + gold funeral-service branding.
 *
 * Preserves every field name so business logic stays unchanged.
 */

$prefix = $editMode ? 'edit_' : '';

$fieldId   = function ($name) use ($prefix) { return $prefix . $name; };
$fieldName = function ($name) { return $name; };
?>

<!-- ========== Registration Type (Full Service / Chapel Only) ========== -->
<div class="dr-form-section">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Registration Type</span>
    </div>
    <div class="dr-regtype-grid" role="radiogroup" aria-label="Registration type">
        <label class="dr-regtype-option">
            <input type="radio" name="registration_type" value="full_service" checked>
            <span class="dr-regtype-box">
                <span class="dr-regtype-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 12v8a2 2 0 01-2 2H6a2 2 0 01-2-2v-8"/>
                        <path d="M2 7h20v5H2z"/>
                        <path d="M12 22V7"/>
                        <path d="M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7z"/>
                        <path d="M12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z"/>
                    </svg>
                </span>
                <span class="dr-regtype-text">
                    <span class="dr-regtype-title">Full Service</span>
                    <span class="dr-regtype-desc">With package, equipment and requirements</span>
                </span>
            </span>
        </label>
        <label class="dr-regtype-option">
            <input type="radio" name="registration_type" value="chapel_only">
            <span class="dr-regtype-box">
                <span class="dr-regtype-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18M5 21V11l7-6 7 6v10M10 21v-6h4v6M12 2v5M10 4h4"/>
                    </svg>
                </span>
                <span class="dr-regtype-text">
                    <span class="dr-regtype-title">Chapel Only</span>
                    <span class="dr-regtype-desc">Chapel rental, no package or requirements</span>
                </span>
            </span>
        </label>
    </div>
</div>

<!-- ========== Linked Reservation (optional) ========== -->
<div class="dr-form-section">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Linked Reservation</span>
    </div>
    <div class="dr-combo-wrap dr-input-icon-wrap">
        <svg class="dr-input-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true">
            <circle cx="9" cy="9" r="6" stroke="currentColor" stroke-width="1.6"/>
            <path d="M13.5 13.5L17 17" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
        </svg>
        <input type="hidden" name="reservation_id" id="<?php echo $fieldId('reservation_id'); ?>" value="">
        <input
            type="text"
            id="<?php echo $fieldId('reservation_picker'); ?>"
            class="dr-input dr-combo-input"
            placeholder="Search reservation by family or deceased name…"
            autocomplete="off"
            oninput="filterReservationOptions('<?php echo $prefix; ?>')"
            onfocus="showReservationOptions('<?php echo $prefix; ?>')"
            onblur="setTimeout(() => hideReservationOptions('<?php echo $prefix; ?>'), 180)"
        >
        <div class="dr-combo-dropdown" id="<?php echo $fieldId('reservation_dropdown'); ?>"></div>
    </div>
    <div class="dr-linked-summary" id="<?php echo $fieldId('reservation_summary'); ?>" hidden></div>
</div>

<!-- ========== Service Details ========== -->
<div class="dr-form-section" id="<?php echo $prefix; ?>serviceDetailsSection" data-registration-mode="full_service">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Service Details</span>
    </div>
    <div class="dr-grid dr-grid-2">
        <div class="dr-field">
            <label for="<?php echo $fieldId('service_package_id'); ?>">Service Package <span class="req">*</span></label>
            <div class="dr-input-icon-wrap">
                <svg class="dr-input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 12v8a2 2 0 01-2 2H6a2 2 0 01-2-2v-8"/>
                    <path d="M2 7h20v5H2z"/>
                    <path d="M12 22V7"/>
                    <path d="M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7z"/>
                    <path d="M12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z"/>
                </svg>
                <select name="service_package_id" id="<?php echo $fieldId('service_package_id'); ?>" class="dr-input dr-select" onchange="updateChapelPricing('<?php echo $prefix; ?>'); updateContractPrice('<?php echo $prefix; ?>')" required>
                    <option value="">Select package</option>
                    <?php foreach ($servicePackages as $pkg): ?>
                        <option value="<?php echo (int)$pkg['id']; ?>" data-price="<?php echo (float)$pkg['base_price']; ?>" data-chapel-rules="<?php echo htmlspecialchars(json_encode($packageChapelRules[(int)$pkg['id']] ?? [], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>" data-casket-type="<?php echo htmlspecialchars((string)($pkg['casket_type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-category="<?php echo htmlspecialchars((string)($pkg['category'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-search="<?php echo htmlspecialchars(implode(' ', [(string)$pkg['name'], (string)($pkg['code'] ?? ''), (string)($pkg['category'] ?? '')]), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($pkg['name']); ?>
                            <?php if (!empty($pkg['code'])): ?> (<?php echo htmlspecialchars($pkg['code']); ?>)<?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('arrangement_type'); ?>">Arrangement Type <span class="req">*</span></label>
            <div class="dr-input-icon-wrap">
                <svg class="dr-input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 11l3 3L22 4"/>
                    <path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/>
                </svg>
                <select name="arrangement_type" id="<?php echo $fieldId('arrangement_type'); ?>" class="dr-input dr-select" onchange="toggleRegistryArrangement('<?php echo $prefix; ?>')">
                    <option value="">Select arrangement</option>
                    <option value="At-Need">At-Need</option>
                    <option value="LGU">LGU</option>
                    <option value="Pre-Need">Pre-Need</option>
                </select>
            </div>
        </div>
    </div>
</div>

<!-- ========== Chapel Details (Chapel Only) ========== -->
<div class="dr-form-section" data-registration-mode="chapel_only">
    <div class="dr-section-head dr-section-head-split">
        <span class="dr-section-eyebrow">Chapel Details <span class="dr-badge-chapel-only">Chapel Only</span></span>
        <button type="button" class="dr-cal-link" onclick="openChapelCalendar('<?php echo $prefix; ?>', 'co')">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
            View calendar
        </button>
    </div>
    <div class="dr-grid dr-grid-2">
        <div class="dr-field">
            <label for="<?php echo $fieldId('co_chapel_id'); ?>">Chapel <span class="req">*</span> <span class="dr-co-helper" id="<?php echo $fieldId('coChapelHelper'); ?>" hidden>· status for your wake dates</span></label>
            <select name="chapel_id" id="<?php echo $fieldId('co_chapel_id'); ?>" class="dr-input dr-select" onchange="checkChapelOnlyAvailability('<?php echo $prefix; ?>')" required>
                <option value="">Set wake dates to see which chapels are free</option>
                <?php foreach ($rooms as $room):
                    $isBookable = !array_key_exists('is_bookable', $room) || !empty($room['is_bookable']);
                    if (!$editMode && !$isBookable) continue;
                ?>
                <option value="<?php echo (int)$room['id']; ?>" data-name="<?php echo htmlspecialchars($room['name']); ?>" data-bookable="<?php echo $isBookable ? '1' : '0'; ?>" data-seats="<?php echo (int)($room['capacity'] ?? 0); ?>" data-regular-rate="<?php echo (float)$room['regular_rate']; ?>" <?php echo $isBookable ? '' : 'disabled hidden'; ?>><?php echo htmlspecialchars($room['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('co_arrangement_type'); ?>">Arrangement Type</label>
            <input type="text" id="<?php echo $fieldId('co_arrangement_type'); ?>" class="dr-input dr-input-readonly" value="Chapel Only" readonly>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('wake_start'); ?>">Wake Start <span class="req">*</span></label>
            <input type="datetime-local" name="wake_start" id="<?php echo $fieldId('wake_start'); ?>" class="dr-input" oninput="checkChapelOnlyAvailability('<?php echo $prefix; ?>')" required>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('wake_end'); ?>">Wake End <span class="req">*</span></label>
            <input type="datetime-local" name="wake_end" id="<?php echo $fieldId('wake_end'); ?>" class="dr-input" oninput="checkChapelOnlyAvailability('<?php echo $prefix; ?>')" required>
        </div>
    </div>
    <div class="dr-availability" id="<?php echo $fieldId('chapelAvailability'); ?>" role="status" aria-live="polite" hidden></div>
    <p class="dr-note-muted">Service package, package equipment and requirements checklist are not needed for Chapel Only.</p>
</div>

<!-- ========== Package Equipment (Full Service) / Equipment (Chapel Only) ========== -->
<div class="dr-form-section">
    <div class="dr-section-head dr-section-head-split">
        <span class="dr-section-eyebrow"><span class="dr-full-label">Package Equipment</span><span class="dr-co-label">Equipment</span></span>
        <?php if (!empty($chapelOnlyEquipmentPackages)): ?><span class="dr-co-label dr-co-eq-auto">⚡ Automatic for chapel bookings</span><?php endif; ?>
    </div>
    <div id="<?php echo $fieldId('packageEquipmentItems'); ?>" class="dr-package-equipment-grid" data-registration-mode="full_service">
        <p class="dr-equipment-empty">Select a service package to load its equipment.</p>
    </div>
    <!-- Chapel Only: the equipment set is picked automatically (default, or the only offered package) and shown
         as a card (renderChapelOnlyEquipment()). The choice still posts as equipment_package_id: a package id,
         "none" (don't include equipment) or "" (the server uses the default on create, resolveChapelOnlyEquipment()). -->
    <div class="dr-co-equipment" data-registration-mode="chapel_only">
        <select name="equipment_package_id" id="<?php echo $fieldId('equipment_package_id'); ?>" class="dr-co-equipment-select" hidden aria-hidden="true" tabindex="-1">
            <option value="">Automatic</option>
            <?php foreach (($chapelOnlyEquipmentPackages ?? []) as $coPackage): ?>
                <option value="<?php echo (int)$coPackage['id']; ?>"><?php echo htmlspecialchars($coPackage['name']); ?></option>
            <?php endforeach; ?>
            <option value="none">No equipment</option>
        </select>
        <?php if (empty($chapelOnlyEquipmentPackages)): ?>
            <p class="dr-note-muted dr-co-eq-none">
                No Chapel Only equipment set is enabled yet.
                <?php if (!empty($isAdmin)): ?><a href="service_packages.php">Enable one in Service Packages</a><?php endif; ?>
            </p>
        <?php else: ?>
            <div class="dr-co-eq" id="<?php echo $prefix; ?>coEquipBox" aria-live="polite"></div>
        <?php endif; ?>
    </div>

    <!-- Handled by = the staff who creates the record (set on the server); location = the interment record. -->
</div>

<!-- ========== Arrangement-specific sections ========== -->
<div id="<?php echo $prefix; ?>registry-atneed" class="arrangement-section" style="display:none;" data-registration-mode="full_service">
    <div class="dr-form-section">
        <div class="dr-section-head"><span class="dr-section-eyebrow">At-Need Details</span></div>
        <div class="dr-grid dr-grid-2">
            <div class="dr-field">
                <label for="<?php echo $fieldId('casket_type'); ?>">Casket Type <span class="req">*</span></label>
                <input type="text" name="casket_type" id="<?php echo $fieldId('casket_type'); ?>" class="dr-input" readonly placeholder="Automatically from selected package">
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('contract_number_atneed'); ?>">Contract Number <span class="req">*</span></label>
                <input type="text" name="contract_number_atneed" id="<?php echo $fieldId('contract_number_atneed'); ?>" class="dr-input" readonly placeholder="Generated when registration is saved">
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('contract_price_atneed'); ?>">Calculated Contract Price</label>
                <input type="text" id="<?php echo $fieldId('contract_price_atneed'); ?>" class="dr-input" value="₱0.00" readonly>
            </div>
        </div>
    </div>
</div>

<div id="<?php echo $prefix; ?>registry-lgu" class="arrangement-section" style="display:none;" data-registration-mode="full_service">
    <div class="dr-form-section">
        <div class="dr-section-head"><span class="dr-section-eyebrow">LGU Details</span></div>
        <div class="dr-grid dr-grid-2">
            <div class="dr-field">
                <label for="<?php echo $fieldId('lgu_type'); ?>">LGU Type <span class="req">*</span></label>
                <select name="lgu_type" id="<?php echo $fieldId('lgu_type'); ?>" class="dr-input dr-select" onchange="toggleRegistryArrangement('<?php echo $prefix; ?>')">
                    <option value="">Select LGU service</option>
                    <option value="LGU Opol Service">LGU Opol Service</option>
                    <option value="CSWD Service (Mayor Klarex Uy)">CSWD Service (Mayor Klarex Uy)</option>
                    <option value="LGU Service (Capitan Kikang Uy)">LGU Service (Capitan Kikang Uy)</option>
                </select>
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('contract_price_lgu'); ?>">Calculated Contract Price</label>
                <input type="text" id="<?php echo $fieldId('contract_price_lgu'); ?>" class="dr-input" value="₱0.00" readonly>
            </div>
            <div class="dr-field dr-field-full lgu-policy-card" id="<?php echo $fieldId('lguPolicyCard'); ?>" hidden>
                <label>Office requirements and terms</label>
                <div class="lgu-policy-summary" aria-live="polite">
                    <div><span>Deposit</span><strong id="<?php echo $fieldId('lguDeposit'); ?>">—</strong></div>
                    <div><span>Free viewing</span><strong id="<?php echo $fieldId('lguFreeViewing'); ?>">—</strong></div>
                    <div><span>Excess viewing</span><strong>₱1,500 per day</strong></div>
                </div>
                <p class="lgu-policy-note" id="<?php echo $fieldId('lguPolicyNote'); ?>"></p>
            </div>
            <div class="dr-field dr-field-full">
                <label for="<?php echo $fieldId('upgrade_to_lgu'); ?>">Upgrade To <span class="req">*</span></label>
                <input type="text" name="upgrade_to_lgu" id="<?php echo $fieldId('upgrade_to_lgu'); ?>" class="dr-input">
            </div>
        </div>
    </div>
</div>

<div id="<?php echo $prefix; ?>registry-preneed" class="arrangement-section" style="display:none;" data-registration-mode="full_service">
    <div class="dr-form-section">
        <div class="dr-section-head"><span class="dr-section-eyebrow">Pre-Need Details</span></div>
        <div class="dr-grid dr-grid-2">
            <div class="dr-field">
                <label for="<?php echo $fieldId('splpi_lpa_number'); ?>">SPLPI / LPA Number <span class="req">*</span></label>
                <input type="text" name="splpi_lpa_number" id="<?php echo $fieldId('splpi_lpa_number'); ?>" class="dr-input">
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('plan_holder_name'); ?>">Plan Holder Name <span class="req">*</span></label>
                <input type="text" name="plan_holder_name" id="<?php echo $fieldId('plan_holder_name'); ?>" class="dr-input">
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('plan_holder_dob'); ?>">Plan Holder DOB <span class="req">*</span></label>
                <input type="date" name="plan_holder_dob" id="<?php echo $fieldId('plan_holder_dob'); ?>" class="dr-input">
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('plan_type'); ?>">Plan Type <span class="req">*</span></label>
                <input type="text" name="plan_type" id="<?php echo $fieldId('plan_type'); ?>" class="dr-input">
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('contract_number_preneed'); ?>">Contract Number <span class="req">*</span></label>
                <input type="text" name="contract_number_preneed" id="<?php echo $fieldId('contract_number_preneed'); ?>" class="dr-input">
            </div>
            <div class="dr-field">
                <label for="<?php echo $fieldId('contract_price_preneed'); ?>">Calculated Contract Price</label>
                <input type="text" id="<?php echo $fieldId('contract_price_preneed'); ?>" class="dr-input" value="₱0.00" readonly>
            </div>
            <div class="dr-field dr-field-full">
                <label for="<?php echo $fieldId('upgrade_to_preneed'); ?>">Upgrade To <span class="req">*</span></label>
                <input type="text" name="upgrade_to_preneed" id="<?php echo $fieldId('upgrade_to_preneed'); ?>" class="dr-input">
            </div>
        </div>
    </div>
</div>

<!-- ========== Requirements Checklist ========== -->
<div class="dr-form-section" data-registration-mode="full_service">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow" id="<?php echo $fieldId('requirementsChecklistTitle'); ?>">Requirements Checklist</span>
    </div>
    <div class="checklist-grid" id="<?php echo $fieldId('requirementsChecklistGrid'); ?>">
        <?php
        $requirementItems = [
            'BHERT', 'Valid ID', 'Endo Letter', 'Indigency Certificate',
            'Death Cert', 'Cash Deposit', 'Cash Refund', 'Guarantee Letter',
        ];
        foreach ($requirementItems as $item):
        ?>
            <label class="chk">
                <input type="checkbox" name="requirements_checklist[]" value="<?php echo htmlspecialchars($item); ?>">
                <span><?php echo htmlspecialchars($item); ?></span>
            </label>
        <?php endforeach; ?>
    </div>
    <p class="dr-embalming-gate" id="<?php echo $fieldId('embalmingGateMessage'); ?>" role="status" hidden></p>
</div>

<!-- ========== Chapel Only: Deceased Information ==========
     The shared deceased fields below are moved into these slots by applyRegistrationType(). -->
<div class="dr-form-section" data-registration-mode="chapel_only">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Deceased Information</span>
    </div>
    <div class="dr-grid dr-grid-4">
        <?php foreach (['first_name', 'middle_name', 'last_name', 'suffix', 'gender', 'date_of_birth', 'date_of_death', 'age'] as $slot): ?>
        <div class="dr-co-slot" data-co-slot="<?php echo $slot; ?>"></div>
        <?php endforeach; ?>
    </div>
    <div class="dr-grid dr-grid-2 dr-grid-spaced">
        <div class="dr-co-slot" data-co-slot="cause_of_death"></div>
        <div class="dr-co-slot" data-co-slot="religion"></div>
    </div>
    <div class="dr-grid dr-grid-spaced">
        <div class="dr-co-slot" data-co-slot="address"></div>
    </div>
</div>

<!-- ========== Chapel Only: Informant / Family Contact ========== -->
<div class="dr-form-section" data-registration-mode="chapel_only">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Informant / Family Contact</span>
    </div>
    <div class="dr-grid dr-grid-3">
        <div class="dr-field">
            <label for="<?php echo $fieldId('informant_name'); ?>">Full Name <span class="req">*</span></label>
            <input type="text" name="informant_name" id="<?php echo $fieldId('informant_name'); ?>" class="dr-input" required>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('informant_relationship'); ?>">Relationship <span class="req">*</span></label>
            <select name="informant_relationship" id="<?php echo $fieldId('informant_relationship'); ?>" class="dr-input dr-select" required>
                <option value="">Select</option>
                <option value="Spouse">Spouse</option>
                <option value="Child">Child</option>
                <option value="Sibling">Sibling</option>
                <option value="Parent">Parent</option>
                <option value="Other">Other</option>
            </select>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('informant_contact'); ?>">Contact Number <span class="req">*</span></label>
            <input type="tel" name="informant_contact" id="<?php echo $fieldId('informant_contact'); ?>" class="dr-input" required>
        </div>
        <div class="dr-field dr-field-full">
            <label for="<?php echo $fieldId('informant_address'); ?>">Address</label>
            <input type="text" name="informant_address" id="<?php echo $fieldId('informant_address'); ?>" class="dr-input">
        </div>
    </div>
</div>

<!-- ========== Chapel Only: Interment ========== -->
<div class="dr-form-section" data-registration-mode="chapel_only">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Interment</span>
    </div>
    <div class="dr-grid dr-grid-2">
        <div class="dr-field">
            <label for="<?php echo $fieldId('burial_place'); ?>">Cemetery / Place of Burial</label>
            <input type="text" name="burial_place" id="<?php echo $fieldId('burial_place'); ?>" class="dr-input">
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('burial_datetime'); ?>">Burial Date &amp; Time</label>
            <input type="datetime-local" name="burial_datetime" id="<?php echo $fieldId('burial_datetime'); ?>" class="dr-input">
        </div>
        <div class="dr-field dr-field-full">
            <label for="<?php echo $fieldId('remarks'); ?>">Remarks</label>
            <textarea name="notes" id="<?php echo $fieldId('remarks'); ?>" class="dr-input dr-textarea" rows="3"></textarea>
        </div>
    </div>
</div>

<!-- ========== Deceased Information ========== -->
<div class="dr-form-section" data-registration-mode="full_service">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Deceased Information</span>
    </div>
    <div class="dr-grid dr-grid-2">
        <div class="dr-field">
            <label for="<?php echo $fieldId('first_name'); ?>">First Name <span class="req">*</span></label>
            <input type="text" name="first_name" id="<?php echo $fieldId('first_name'); ?>" class="dr-input" required>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('middle_name'); ?>">Middle Name</label>
            <input type="text" name="middle_name" id="<?php echo $fieldId('middle_name'); ?>" class="dr-input">
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('last_name'); ?>">Last Name <span class="req">*</span></label>
            <input type="text" name="last_name" id="<?php echo $fieldId('last_name'); ?>" class="dr-input" required>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('suffix'); ?>">Suffix</label>
            <input type="text" name="suffix" id="<?php echo $fieldId('suffix'); ?>" class="dr-input" placeholder="Jr., Sr., III">
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('gender'); ?>"><span class="dr-full-label">Gender</span><span class="dr-co-label">Sex</span> <span class="req">*</span></label>
            <select name="gender" id="<?php echo $fieldId('gender'); ?>" class="dr-input dr-select">
                <option value="">Select</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
            </select>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('age'); ?>">Age</label>
            <input type="number" name="age" id="<?php echo $fieldId('age'); ?>" class="dr-input" min="0" readonly aria-describedby="<?php echo $fieldId('ageHint'); ?>">
            <small id="<?php echo $fieldId('ageHint'); ?>" class="dr-field-hint">Calculated at the date of death.</small>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('date_of_birth'); ?>">Date of Birth <span class="req dr-full-label">*</span></label>
            <input type="date" name="date_of_birth" id="<?php echo $fieldId('date_of_birth'); ?>" class="dr-input" required>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('civil_status'); ?>">Civil Status <span class="req">*</span></label>
            <select name="civil_status" id="<?php echo $fieldId('civil_status'); ?>" class="dr-input dr-select" required>
                <option value="">Select civil status</option>
                <option value="Single">Single</option>
                <option value="Married">Married</option>
                <option value="Widowed">Widowed</option>
                <option value="Separated">Separated</option>
                <option value="Divorced">Divorced</option>
            </select>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('nationality'); ?>">Nationality <span class="req">*</span></label>
            <select name="nationality" id="<?php echo $fieldId('nationality'); ?>" class="dr-input dr-select" required>
                <option value="">Select nationality</option>
                <option value="Filipino">Filipino</option>
                <option value="American">American</option>
                <option value="Chinese">Chinese</option>
                <option value="Indian">Indian</option>
                <option value="Japanese">Japanese</option>
                <option value="Korean">Korean</option>
                <option value="Other">Other</option>
            </select>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('religion'); ?>">Religion <span class="req dr-full-label">*</span></label>
            <select name="religion" id="<?php echo $fieldId('religion'); ?>" class="dr-input dr-select" required>
                <option value="">Select religion</option>
                <option value="Roman Catholic">Roman Catholic</option>
                <option value="Islam">Islam</option>
                <option value="Iglesia ni Cristo">Iglesia ni Cristo</option>
                <option value="Protestant">Protestant</option>
                <option value="Seventh-day Adventist">Seventh-day Adventist</option>
                <option value="Jehovah's Witness">Jehovah's Witness</option>
                <option value="Buddhist">Buddhist</option>
                <option value="Other">Other</option>
                <option value="None">None</option>
            </select>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('occupation'); ?>">Occupation <span class="req">*</span></label>
            <input type="text" name="occupation" id="<?php echo $fieldId('occupation'); ?>" class="dr-input">
        </div>
        <div class="dr-field dr-field-full">
            <label for="<?php echo $fieldId('address'); ?>">Address <span class="req dr-full-label">*</span></label>
            <input type="text" name="address" id="<?php echo $fieldId('address'); ?>" class="dr-input">
        </div>
    </div>
</div>

<!-- ========== Death Details ========== -->
<div class="dr-form-section" data-registration-mode="full_service">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Death Details</span>
    </div>
    <div class="dr-grid dr-grid-2">
        <div class="dr-field">
            <label for="<?php echo $fieldId('date_of_death'); ?>">Date of Death <span class="req">*</span></label>
            <input type="date" name="date_of_death" id="<?php echo $fieldId('date_of_death'); ?>" class="dr-input" required>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('time_of_death'); ?>">Time of Death <span class="req">*</span></label>
            <input type="time" name="time_of_death" id="<?php echo $fieldId('time_of_death'); ?>" class="dr-input">
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('place_of_death'); ?>">Place of Death <span class="req">*</span></label>
            <input type="text" name="place_of_death" id="<?php echo $fieldId('place_of_death'); ?>" class="dr-input">
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('cause_of_death'); ?>">Cause of Death <span class="req dr-full-label">*</span></label>
            <input type="text" name="cause_of_death" id="<?php echo $fieldId('cause_of_death'); ?>" class="dr-input">
        </div>
    </div>
</div>

<!-- ========== Family Information ========== -->
<div class="dr-form-section" data-registration-mode="full_service">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Family Information</span>
    </div>
    <div class="dr-grid dr-grid-2">
        <div class="dr-field">
            <label for="<?php echo $fieldId('spouse_name'); ?>">Spouse Name</label>
            <input type="text" name="spouse_name" id="<?php echo $fieldId('spouse_name'); ?>" class="dr-input">
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('father_name'); ?>">Father's Name <span class="req">*</span></label>
            <input type="text" name="father_name" id="<?php echo $fieldId('father_name'); ?>" class="dr-input">
        </div>
        <div class="dr-field dr-field-full">
            <label for="<?php echo $fieldId('mother_maiden_name'); ?>">Mother's Maiden Name <span class="req">*</span></label>
            <input type="text" name="mother_maiden_name" id="<?php echo $fieldId('mother_maiden_name'); ?>" class="dr-input">
        </div>
    </div>
</div>

<!-- ========== Service Options (Travel / Chapel / Home) ========== -->
<div class="dr-form-section" data-registration-mode="full_service">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Service Options</span>
    </div>
    <div class="dr-section-title-row">
        <h4 class="dr-section-title">What does this client need?</h4>
    </div>
    <div class="svc-scope-grid">
                <label class="svc-option">
                    <input type="radio" name="service_scope" value="travel" checked>
                    <span class="svc-option-box">
                        <span class="svc-option-check" aria-hidden="true">
                            <svg viewBox="0 0 20 20" fill="currentColor"><path d="M8.3 14.6l-3.9-3.9 1.4-1.4 2.5 2.5 5.9-5.9 1.4 1.4-7.3 7.3z"/></svg>
                        </span>
                        <span class="svc-option-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 11l2-6h14l2 6v7h-3m-12 0H3v-7h18M8 18h8"/>
                                <circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>
                            </svg>
                        </span>
                        <span class="svc-option-title">Travel</span>
                        <span class="svc-option-desc">Travel service only. No equipment needed.</span>
                    </span>
                </label>
        <label class="svc-option">
            <input type="radio" name="service_scope" value="chapel">
            <span class="svc-option-box">
                <span class="svc-option-check" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="currentColor"><path d="M8.3 14.6l-3.9-3.9 1.4-1.4 2.5 2.5 5.9-5.9 1.4 1.4-7.3 7.3z"/></svg>
                </span>
                <span class="svc-option-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18M5 21V11l7-6 7 6v10M10 21v-6h4v6M12 2v5M10 4h4"/>
                    </svg>
                </span>
                <span class="svc-option-title">Chapel</span>
                <span class="svc-option-desc">Chapel service with equipment.</span>
            </span>
        </label>
        <label class="svc-option">
            <input type="radio" name="service_scope" value="home">
            <span class="svc-option-box">
                <span class="svc-option-check" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="currentColor"><path d="M8.3 14.6l-3.9-3.9 1.4-1.4 2.5 2.5 5.9-5.9 1.4 1.4-7.3 7.3z"/></svg>
                </span>
                <span class="svc-option-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18"/>
                        <path d="M5 21V10l7-6 7 6v11"/>
                        <path d="M10 21v-6h4v6"/>
                    </svg>
                </span>
                <span class="svc-option-title">Home</span>
                <span class="svc-option-desc">Home service with equipment.</span>
            </span>
        </label>
    </div>
</div>

<div class="dr-form-section" id="<?php echo $prefix; ?>travelDetails" style="display:none;" data-registration-mode="full_service">
    <div class="dr-grid">
        <div class="dr-field">
            <label for="<?php echo $fieldId('travel_location'); ?>">Travel Location / Destination <span class="req">*</span></label>
            <textarea name="travel_location" id="<?php echo $fieldId('travel_location'); ?>" class="dr-input dr-textarea" rows="2" placeholder="Enter the complete transport destination" disabled></textarea>
        </div>
    </div>
</div>

<div class="dr-form-section" id="<?php echo $prefix; ?>homeDetails" style="display:none;" data-registration-mode="full_service">
    <div class="dr-grid dr-grid-2">
        <div class="dr-field dr-field-full">
            <label for="<?php echo $fieldId('interment_location'); ?>">Location of Interment / Burial <span class="req">*</span></label>
            <textarea name="interment_location" id="<?php echo $fieldId('interment_location'); ?>" class="dr-input dr-textarea" rows="2" placeholder="Enter the complete burial location" disabled></textarea>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('interment_date'); ?>">Possible Date of Interment <span class="req">*</span></label>
            <input type="date" name="interment_date" id="<?php echo $fieldId('interment_date'); ?>" class="dr-input" disabled>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('interment_time'); ?>">Possible Time of Interment <span class="req">*</span></label>
            <input type="time" name="interment_time" id="<?php echo $fieldId('interment_time'); ?>" class="dr-input" disabled>
        </div>
    </div>
</div>

<div class="dr-form-section" id="<?php echo $prefix; ?>chapelDetails" style="display:none;" data-registration-mode="full_service">
    <div class="dr-section-head dr-section-head-split">
        <span class="dr-section-eyebrow">Chapel</span>
        <button type="button" class="dr-cal-link" onclick="openChapelCalendar('<?php echo $prefix; ?>')">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
            View calendar
        </button>
    </div>
    <div class="dr-grid dr-grid-2">
        <!-- Dates first: the room list depends on them (rooms are filtered by availability). -->
        <div class="dr-field">
            <label for="<?php echo $fieldId('chapel_start'); ?>">Chapel start <span class="req">*</span></label>
            <input type="datetime-local" name="chapel_start" id="<?php echo $fieldId('chapel_start'); ?>" class="dr-input" oninput="scheduleChapelRefresh('<?php echo $prefix; ?>')" disabled>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('chapel_days'); ?>">Days (24-hour blocks) <span class="req">*</span></label>
            <input type="number" name="chapel_days" id="<?php echo $fieldId('chapel_days'); ?>" class="dr-input" min="1" max="30" step="1" value="1" inputmode="numeric" aria-describedby="<?php echo $fieldId('chapel_days_hint'); ?>" oninput="updateChapelPricing('<?php echo $prefix; ?>'); updateContractPrice('<?php echo $prefix; ?>'); scheduleChapelRefresh('<?php echo $prefix; ?>')" disabled>
            <span class="dr-hint" id="<?php echo $fieldId('chapel_days_hint'); ?>">1 day = 24 hours from chapel start</span>
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('chapel_id'); ?>">Chapel <span class="req">*</span></label>
            <select name="chapel_id" id="<?php echo $fieldId('chapel_id'); ?>" class="dr-input dr-select" onchange="toggleOtherChapel('<?php echo $prefix; ?>'); updateChapelPricing('<?php echo $prefix; ?>'); updateContractPrice('<?php echo $prefix; ?>'); onChapelRoomChange('<?php echo $prefix; ?>')" disabled>
                <option value="">Select start date and days first</option>
                <?php foreach ($rooms as $room):
                    $isBookable = !array_key_exists('is_bookable', $room) || !empty($room['is_bookable']);
                    if (!$editMode && !$isBookable) continue;
                ?>
                <option value="<?php echo (int)$room['id']; ?>" data-name="<?php echo htmlspecialchars($room['name']); ?>" data-bookable="<?php echo $isBookable ? '1' : '0'; ?>" data-discounted-rate="<?php echo (float)$room['discounted_rate']; ?>" data-regular-rate="<?php echo (float)$room['regular_rate']; ?>" data-senior-rate="<?php echo (float)$room['senior_rate']; ?>" data-discount-enabled="<?php echo (int)($room['discount_enabled'] ?? 1); ?>" data-discount-duration="<?php echo (int)($room['discount_duration_days'] ?? 4); ?>" <?php echo $isBookable ? '' : 'disabled hidden'; ?>><?php echo htmlspecialchars($room['name']); ?></option>
                <?php endforeach; ?>
                <option value="other">Other Chapel</option>
            </select>
        </div>
        <div class="dr-field" id="<?php echo $prefix; ?>otherChapelField" style="display:none;">
            <label for="<?php echo $fieldId('chapel_other_name'); ?>">Other Chapel Name <span class="req">*</span></label>
            <input type="text" name="chapel_other_name" id="<?php echo $fieldId('chapel_other_name'); ?>" class="dr-input" placeholder="Enter chapel name" disabled oninput="updateChapelGate('<?php echo $prefix; ?>')">
        </div>
        <div class="dr-field">
            <label for="<?php echo $fieldId('room_rate_type'); ?>">Excess Days Rate</label>
            <select name="room_rate_type" id="<?php echo $fieldId('room_rate_type'); ?>" class="dr-input dr-select" onchange="updateChapelPricing('<?php echo $prefix; ?>'); updateContractPrice('<?php echo $prefix; ?>')" disabled>
                <option value="standard">Regular Rate</option>
                <option value="senior">Senior Citizen Rate</option>
            </select>
        </div>
    </div>
    <p class="dr-chapel-status" id="<?php echo $prefix; ?>chapelRoomStatus" role="status" aria-live="polite" hidden></p>
    <p class="dr-chapel-summary" id="<?php echo $prefix; ?>chapelBookingSummary" hidden></p>
    <div id="<?php echo $prefix; ?>chapelSummary" class="dr-section-desc" style="display:none;">
        <div id="<?php echo $prefix; ?>chapelAllowance"></div>
        <div id="<?php echo $prefix; ?>chapelDiscountedSubtotal"></div>
        <div id="<?php echo $prefix; ?>chapelExcessSubtotal"></div>
        <div style="margin-top:4px;">Final total: <strong id="<?php echo $prefix; ?>chapelTotal"></strong></div>
    </div>
</div>

<!-- ========== Custom Service Items ========== -->
<div class="dr-form-section" data-registration-mode="full_service">
    <div class="dr-section-head dr-custom-items-head">
        <span class="dr-section-eyebrow">Custom Items <span class="dr-hint">(items not in the services list)</span></span>
        <button type="button" class="dr-btn dr-btn-light dr-add-custom-item" onclick="addDeceasedCustomItemRow('<?php echo $prefix; ?>')">+ Add Item</button>
    </div>
    <div id="<?php echo $fieldId('customItemsContainer'); ?>" class="dr-custom-items-list"></div>
</div>

<!-- ========== Notes ========== -->
<div class="dr-form-section" data-registration-mode="full_service">
    <div class="dr-section-head">
        <span class="dr-section-eyebrow">Additional Notes</span>
    </div>
    <div class="dr-field dr-field-full">
        <label for="<?php echo $fieldId('notes'); ?>">Notes <span class="req">*</span></label>
        <textarea name="notes" id="<?php echo $fieldId('notes'); ?>" class="dr-input dr-textarea" rows="3" placeholder="Any extra information staff should know…"></textarea>
    </div>
</div>
