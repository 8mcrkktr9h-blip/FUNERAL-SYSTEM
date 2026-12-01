(function () {
    'use strict';

    const catalog = window.__deceasedServicePackageEquipment || {};
    const assignmentsByRecord = window.__deceasedServiceEquipmentByRecord || {};

    function packageFor(form) {
        const select = form.querySelector('[name="service_package_id"]');
        return select ? catalog[String(select.value || '')] : null;
    }

    function savedAssignmentsFor(form) {
        if (!form.dataset.editRecordId) return {};
        const saved = assignmentsByRecord[String(form.dataset.editRecordId)];
        const packageSelect = form.querySelector('[name="service_package_id"]');
        const selectedPackageId = packageSelect ? packageSelect.value : '';
        return saved && String(saved.package_id) === String(selectedPackageId)
            ? saved.items || {}
            : {};
    }

    function renderEquipment(form) {
        const container = form.querySelector('.dr-package-equipment-grid');
        if (!container) return;

        const packageData = packageFor(form);
        const items = packageData && Array.isArray(packageData.items) ? packageData.items : [];
        container.replaceChildren();

        if (!items.length) {
            const empty = document.createElement('p');
            empty.className = 'dr-equipment-empty';
            empty.textContent = packageData
                ? 'No equipment is assigned to this service package.'
                : 'Select a service package to load its equipment.';
            container.appendChild(empty);
            return;
        }

        const savedAssignments = savedAssignmentsFor(form);
        const list = document.createElement('ul');
        list.className = 'dr-package-equipment-list';
        items.forEach((item) => {
            const inventoryId = Number(item.inventory_id);
            const previousQuantity = Number(savedAssignments[String(inventoryId)] || 0);
            const packageQuantity = Math.max(1, Math.trunc(Number(item.package_quantity) || 1));
            const quantity = previousQuantity > 0 ? previousQuantity : packageQuantity;
            const row = document.createElement('li');
            row.className = 'dr-package-equipment-item';

            const name = document.createElement('span');
            name.className = 'dr-package-equipment-name';
            name.textContent = item.item_name || '';

            const quantityText = document.createElement('span');
            quantityText.textContent = `Qty: ${quantity}`;

            const inventoryInput = document.createElement('input');
            inventoryInput.type = 'hidden';
            inventoryInput.name = `equipment_items[${inventoryId}][inventory_id]`;
            inventoryInput.value = String(inventoryId);

            const selectedInput = document.createElement('input');
            selectedInput.type = 'hidden';
            selectedInput.name = `equipment_items[${inventoryId}][selected]`;
            selectedInput.value = '1';

            const quantityInput = document.createElement('input');
            quantityInput.type = 'hidden';
            quantityInput.name = `equipment_items[${inventoryId}][quantity]`;
            quantityInput.value = String(quantity);

            row.append(name, document.createTextNode(' – '), quantityText,
                inventoryInput, selectedInput, quantityInput);
            list.appendChild(row);
        });
        container.appendChild(list);
    }

    window.renderDeceasedPackageEquipment = renderEquipment;

    /* Chapel Only: equipment picked manually from the inventory. */
    const inventory = window.__deceasedEquipmentInventory || [];

    function wakeRangeReady(form) {
        const start = form.querySelector('[name="wake_start"]');
        const end = form.querySelector('[name="wake_end"]');
        return Boolean(start && end && start.value && end.value && end.value > start.value);
    }

    function savedManualAssignments(form) {
        if (!form.dataset.editRecordId) return {};
        const saved = assignmentsByRecord[String(form.dataset.editRecordId)];
        // Package-free rows belong to a Chapel Only record.
        return saved && !Number(saved.package_id) ? saved.items || {} : {};
    }

    function availableQuantity(form, item) {
        // Stock already excludes reserved equipment; add back what this record holds.
        const ownQuantity = Number(savedManualAssignments(form)[String(item.id)] || 0);
        return Math.max(0, Math.trunc(Number(item.quantity) || 0)) + ownQuantity;
    }

    function manualRows(form) {
        return form.querySelector('.dr-manual-equipment-rows');
    }

    function renderManualPicker(form) {
        const select = form.querySelector('.dr-manual-equipment-select');
        const quantity = form.querySelector('.dr-manual-equipment-qty');
        const addButton = form.querySelector('.dr-manual-equipment-add');
        const hint = form.querySelector('.dr-manual-equipment-hint');
        const rows = manualRows(form);
        if (!select || !rows) return;

        const ready = wakeRangeReady(form);
        const added = new Set(Array.from(rows.querySelectorAll('[data-inventory-id]'))
            .map(row => row.dataset.inventoryId));
        const options = inventory.filter(item => !added.has(String(item.id)) && availableQuantity(form, item) > 0);

        select.replaceChildren(new Option(ready ? 'Select equipment' : 'Select wake dates first', ''));
        options.forEach((item) => {
            select.add(new Option(`${item.item_name} (${availableQuantity(form, item)} available)`, String(item.id)));
        });
        const disabled = !ready || !options.length || !form.closest('.dr-modal.is-chapel-only');
        select.disabled = disabled;
        if (quantity) quantity.disabled = disabled;
        if (addButton) addButton.disabled = disabled;

        if (hint) {
            hint.textContent = !ready
                ? 'Select the wake start and end to see equipment available for those dates.'
                : (!options.length && !added.size ? 'No equipment is available for the selected wake dates.' : '');
            hint.hidden = hint.textContent === '';
        }
    }

    function addManualEquipment(form, inventoryId, requestedQuantity) {
        const rows = manualRows(form);
        const item = inventory.find(entry => String(entry.id) === String(inventoryId));
        if (!rows || !item || rows.querySelector(`[data-inventory-id="${item.id}"]`)) return;
        const available = availableQuantity(form, item);
        const quantity = Math.min(available, Math.max(1, Math.trunc(Number(requestedQuantity) || 1)));

        const row = document.createElement('div');
        row.className = 'dr-manual-equipment-row';
        row.dataset.inventoryId = String(item.id);

        const name = document.createElement('span');
        name.className = 'dr-package-equipment-name';
        name.textContent = item.item_name || '';
        const meta = document.createElement('span');
        meta.className = 'dr-sub';
        meta.textContent = ` ${available} available`;
        const label = document.createElement('span');
        label.append(name, meta);

        const inventoryInput = document.createElement('input');
        inventoryInput.type = 'hidden';
        inventoryInput.name = `equipment_items[${item.id}][inventory_id]`;
        inventoryInput.value = String(item.id);
        const selectedInput = document.createElement('input');
        selectedInput.type = 'hidden';
        selectedInput.name = `equipment_items[${item.id}][selected]`;
        selectedInput.value = '1';

        const quantityInput = document.createElement('input');
        quantityInput.type = 'number';
        quantityInput.className = 'dr-input';
        quantityInput.name = `equipment_items[${item.id}][quantity]`;
        quantityInput.min = '1';
        quantityInput.max = String(available);
        quantityInput.step = '1';
        quantityInput.value = String(quantity);
        quantityInput.required = true;
        quantityInput.setAttribute('aria-label', `${item.item_name} quantity`);

        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'dr-action-btn delete dr-manual-equipment-remove';
        removeButton.textContent = '×';
        removeButton.setAttribute('aria-label', `Remove ${item.item_name}`);

        row.append(label, quantityInput, removeButton, inventoryInput, selectedInput);
        rows.appendChild(row);
        renderManualPicker(form);
    }

    function clearManualEquipment(form) {
        const rows = manualRows(form);
        if (rows) rows.replaceChildren();
        renderManualPicker(form);
    }

    function loadManualEquipment(form) {
        clearManualEquipment(form);
        Object.entries(savedManualAssignments(form)).forEach(([inventoryId, quantity]) => {
            addManualEquipment(form, inventoryId, quantity);
        });
    }

    window.renderDeceasedManualEquipment = renderManualPicker;
    window.clearDeceasedManualEquipment = clearManualEquipment;
    window.loadDeceasedManualEquipment = loadManualEquipment;

    document.addEventListener('click', (event) => {
        const form = event.target.closest('form');
        if (!form) return;
        if (event.target.closest('.dr-manual-equipment-add')) {
            const select = form.querySelector('.dr-manual-equipment-select');
            const quantity = form.querySelector('.dr-manual-equipment-qty');
            if (!select || !select.value) return;
            addManualEquipment(form, select.value, quantity ? quantity.value : 1);
            if (quantity) quantity.value = '1';
        } else if (event.target.closest('.dr-manual-equipment-remove')) {
            event.target.closest('.dr-manual-equipment-row').remove();
            renderManualPicker(form);
        }
    });

    document.addEventListener('input', (event) => {
        const form = event.target.closest('form');
        if (form && event.target.matches('[name="wake_start"], [name="wake_end"]')) {
            renderManualPicker(form);
        }
    });

    document.addEventListener('change', (event) => {
        const form = event.target.closest('form');
        if (form && event.target.matches('[name="service_package_id"]')) {
            renderEquipment(form);
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('form').forEach((form) => {
            if (form.querySelector('.dr-package-equipment-grid')) renderEquipment(form);
        });
    });
})();
