// Equipment Movements: "Change handler" and "Equipment location" modals.
// The location comes from the deceased's interment record (api/equipment_location.php). Fields are
// read-only until "Edit" is clicked; the server re-reads the record and logs any override.
(function () {
    'use strict';
    const $ = id => document.getElementById(id);

    document.querySelectorAll('dialog [data-close]').forEach(btn =>
        btn.addEventListener('click', () => btn.closest('dialog').close()));

    // ── Change handler ────────────────────────────────────────────────
    const handlerModal = $('em-handler-modal');
    document.querySelectorAll('.em-open-handler').forEach(button => {
        button.addEventListener('click', () => {
            $('em-handler-transaction').textContent = `Transaction #${button.dataset.registryId} — ${button.dataset.transactionName}`;
            $('em-handler-registry').value = button.dataset.registryId;
            const select = $('em-handler-select');
            select.value = button.dataset.handlerId !== '0' ? button.dataset.handlerId : '';
            if (select.value !== (button.dataset.handlerId !== '0' ? button.dataset.handlerId : '')) select.value = ''; // inactive
            handlerModal.showModal();
            select.focus();
        });
    });

    // ── Equipment location ────────────────────────────────────────────
    const locModal = $('em-location-modal');
    if (!locModal) return;
    const els = {
        status: $('em-location-status'), warning: $('em-location-warning'), link: $('em-location-registry-link'),
        fields: $('em-location-fields'), source: $('em-location-source'), unlock: $('em-location-unlock'),
        room: $('em-location-room'), place: $('em-location-place'), address: $('em-location-address'),
        mode: $('em-location-mode'), save: $('em-location-save'), reset: $('em-location-reset'), switcher: $('em-location-switch'),
    };
    const row = name => locModal.querySelector(`[data-row="${name}"]`);
    let current = null; // last API response
    let request = 0;

    // Chapel → room dropdown (+ address, read-only); residence/other → place name + address.
    function showMode(mode) {
        els.mode.value = mode === 'room' ? 'room' : 'other';
        row('room').hidden = mode !== 'room';
        row('place').hidden = mode === 'room';
        els.address.readOnly = mode === 'room'; // a room's address is the chapel's address
        if (mode === 'room') els.address.value = current ? (current.branch_address || '') : '';
    }

    function fill(data) {
        current = data;
        const loc = data.location;
        const src = loc.source;
        els.room.replaceChildren(...data.rooms.map(r => new Option(r.name, r.id)));
        els.link.href = data.registry_url;
        els.warning.hidden = !!src.type || !!loc.override;
        els.status.textContent = loc.is_set ? data.label : 'Not set';
        els.source.textContent = loc.from_record ? 'From interment record' : 'Changed by staff (record: ' + (src.type ? [src.name, src.address].filter(Boolean).join(', ') : 'not set') + ')';
        els.reset.hidden = loc.from_record || !src.type;

        // Show the effective values, in the layout of their venue type.
        const isRoom = loc.override
            ? data.rooms.some(r => r.name === loc.name)
            : src.type === 'chapel' && src.room_id !== null;
        const roomMatch = data.rooms.find(r => (loc.override ? r.name === loc.name : String(r.id) === String(src.room_id)));
        showMode(isRoom ? 'room' : 'other');
        if (roomMatch) els.room.value = roomMatch.id;
        els.place.value = isRoom ? '' : loc.name;
        els.address.value = loc.address;
        row('place').hidden = isRoom || (!els.place.value && src.type === 'residence' && loc.from_record);

        // Read-only until "Edit". With no venue on the record, staff must fix the record first.
        els.fields.disabled = true;
        els.save.disabled = true;
        els.unlock.hidden = !src.type && !loc.override;
        els.switcher.hidden = true;
    }

    document.querySelectorAll('.em-open-location').forEach(button => {
        button.addEventListener('click', async () => {
            const id = button.dataset.registryId;
            const mine = ++request;
            $('em-location-transaction').textContent = `Transaction #${id} — ${button.dataset.transactionName}`;
            $('em-location-registry').value = id;
            els.status.textContent = 'Loading…';
            els.warning.hidden = true;
            els.fields.disabled = true;
            els.save.disabled = true;
            els.reset.hidden = true;
            locModal.showModal();
            try {
                const res = await fetch('../api/equipment_location.php?registry_id=' + encodeURIComponent(id),
                    { credentials: 'same-origin', cache: 'no-store' });
                const data = await res.json();
                if (mine !== request) return; // another card was opened meanwhile
                if (!res.ok || !data.success) throw new Error(data.message || 'Could not load the location.');
                fill(data);
            } catch (e) {
                if (mine === request) els.status.textContent = e.message || 'Could not load the location.';
            }
        });
    });

    els.unlock.addEventListener('click', () => {
        els.fields.disabled = false;
        els.save.disabled = false;
        els.unlock.hidden = true;
        els.switcher.hidden = false;
        els.source.textContent = 'Override: this change is logged';
        (row('room').hidden ? els.address : els.room).focus();
    });
    els.switcher.addEventListener('click', e => {
        const target = e.target.closest('[data-switch]');
        if (!target) return;
        if (target.dataset.switch === 'other') { els.place.value = ''; els.address.value = ''; }
        showMode(target.dataset.switch);
        row('place').hidden = target.dataset.switch === 'room';
    });
    $('em-location-form').addEventListener('submit', e => {
        const resetting = e.submitter === els.reset;
        if (!resetting && els.mode.value === 'other' && !els.address.value.trim()) {
            e.preventDefault();
            els.address.focus();
            window.alert('Enter the address of the venue.');
            return;
        }
        if (!window.confirm(resetting ? 'Go back to the location from the interment record?' : 'Save this location? The change is recorded in the activity list.')) {
            e.preventDefault();
        }
    });
})();
