// Floating Reminders bubble (includes/footer.php → #fisReminders, api/reminders.php).
// Drag with Pointer Events (mouse + touch), snap to the nearest side, tap (< 5px) toggles the panel.
(function () {
    'use strict';
    const root = document.getElementById('fisReminders');
    if (!root) return;

    const endpoint = root.dataset.endpoint;
    const SIZE = 56, EDGE = 12, HEADER = 56, TAP_SLOP = 5;
    const POS_KEY = 'fisReminderBubblePos', NOTIFIED_KEY = 'fisRemindersNotified';
    const state = { date: null, today: null, items: [], todayItems: [], badge: 0, offset: 0, open: false, editing: null, staff: null };

    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);
    const toast = (message, type) => {
        const fn = (window.FIS && window.FIS.showToast) || window.showToast;
        if (typeof fn === 'function') fn(message, type || 'success');
    };
    const storage = (area, key, value) => {
        try {
            if (value === undefined) return JSON.parse(window[area].getItem(key) || 'null');
            window[area].setItem(key, JSON.stringify(value));
        } catch (e) { /* private mode / blocked storage: works without saving */ }
        return null;
    };
    const clamp = (n, min, max) => Math.min(Math.max(n, min), Math.max(min, max));
    const shiftDate = (ymd, days) => {
        const d = new Date(ymd + 'T00:00:00Z');
        d.setUTCDate(d.getUTCDate() + days);
        return d.toISOString().slice(0, 10);
    };
    const shortDate = (ymd, withDay) => new Date(ymd + 'T00:00:00Z').toLocaleDateString('en-US',
        withDay ? { weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC' } : { month: 'short', day: 'numeric', timeZone: 'UTC' });
    const formatTime = hhmm => {
        if (!hhmm) return '';
        const [h, m] = hhmm.split(':').map(Number);
        return `${(h % 12) || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
    };
    const REPEAT_LABEL = { daily: 'Daily', weekly: 'Weekly', monthly: 'Monthly' };

    root.innerHTML = `
        <button type="button" class="frm-bubble" id="frmBubble" aria-haspopup="dialog" aria-expanded="false" aria-controls="frmPanel" aria-label="Reminders">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M9 6h11M9 12h11M9 18h11"/><path d="M3.5 6l1.2 1.2L7 5"/><path d="M3.5 12l1.2 1.2L7 11"/><path d="M3.5 18l1.2 1.2L7 17"/>
            </svg>
            <span class="frm-badge" id="frmBadge" hidden>0</span>
        </button>
        <div class="frm-panel" id="frmPanel" role="dialog" aria-labelledby="frmTitle" hidden>
            <div class="frm-view" data-view="list">
                <div class="frm-head">
                    <h2 id="frmTitle" tabindex="-1">Reminders today</h2>
                    <button type="button" class="frm-link" data-act="add">+ Add</button>
                </div>
                <div class="frm-days">
                    <button type="button" class="frm-day-btn" data-act="prev" aria-label="Previous day">‹</button>
                    <button type="button" class="frm-day-label" data-act="today" id="frmDayLabel" title="Back to today">Today</button>
                    <button type="button" class="frm-day-btn" data-act="next" aria-label="Next day">›</button>
                </div>
                <ul class="frm-list" id="frmList" aria-live="polite"></ul>
                <div class="frm-foot">
                    <span id="frmProgressText">0 of 0 done</span>
                    <div class="frm-progress" aria-hidden="true"><span id="frmProgressBar"></span></div>
                </div>
            </div>
            <form class="frm-view" data-view="form" id="frmForm" novalidate hidden>
                <div class="frm-head">
                    <h2 id="frmFormTitle" tabindex="-1">Add reminder</h2>
                    <button type="button" class="frm-link" data-act="back">‹ Back</button>
                </div>
                <div class="frm-form-body">
                    <div class="frm-field">
                        <label for="frmFieldTitle">Title</label>
                        <input class="frm-input" id="frmFieldTitle" name="title" maxlength="150" autocomplete="off" required>
                        <p class="frm-error" data-error="title"></p>
                    </div>
                    <div class="frm-row">
                        <div class="frm-field">
                            <label for="frmFieldDate">Date</label>
                            <input class="frm-input" id="frmFieldDate" name="date" type="date" required>
                            <p class="frm-error" data-error="date"></p>
                        </div>
                        <div class="frm-field">
                            <label for="frmFieldTime">Time <span style="font-weight:400">(optional)</span></label>
                            <input class="frm-input" id="frmFieldTime" name="time" type="time">
                            <p class="frm-error" data-error="time"></p>
                        </div>
                    </div>
                    <div class="frm-field" role="radiogroup" aria-labelledby="frmPriorityLabel">
                        <span class="frm-label" id="frmPriorityLabel">Priority</span>
                        <div class="frm-seg">
                            <label><input type="radio" name="priority" value="normal" checked><span>Normal</span></label>
                            <label><input type="radio" name="priority" value="urgent"><span>Urgent</span></label>
                        </div>
                    </div>
                    <div class="frm-row">
                        <div class="frm-field">
                            <label for="frmFieldFor">For</label>
                            <select class="frm-input" id="frmFieldFor" name="assignedTo">
                                <option value="me">Me</option>
                                <option value="everyone">Everyone</option>
                                <option value="user">Select staff…</option>
                            </select>
                        </div>
                        <div class="frm-field">
                            <label for="frmFieldRepeat">Repeat</label>
                            <select class="frm-input" id="frmFieldRepeat" name="repeat">
                                <option value="none">None</option>
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </div>
                    </div>
                    <div class="frm-field" id="frmStaffField" hidden>
                        <label for="frmFieldStaff">Staff member</label>
                        <select class="frm-input" id="frmFieldStaff" name="assignedUserId"><option value="">Loading…</option></select>
                        <p class="frm-error" data-error="assignedUserId"></p>
                    </div>
                    <div class="frm-field">
                        <label for="frmFieldNotes">Notes <span style="font-weight:400">(optional)</span></label>
                        <textarea class="frm-input" id="frmFieldNotes" name="notes" maxlength="1000" rows="2"></textarea>
                        <p class="frm-error" data-error="notes"></p>
                    </div>
                    <p class="frm-error" data-error="form"></p>
                </div>
                <div class="frm-form-foot">
                    <button type="button" class="frm-delete" data-act="delete" hidden>Delete</button>
                    <button type="button" class="frm-btn frm-btn-outline" data-act="back">Cancel</button>
                    <button type="submit" class="frm-btn frm-btn-primary">Save</button>
                </div>
            </form>
        </div>`;

    const bubble = document.getElementById('frmBubble');
    const badge = document.getElementById('frmBadge');
    const panel = document.getElementById('frmPanel');
    const listView = panel.querySelector('[data-view="list"]');
    const form = document.getElementById('frmForm');
    const list = document.getElementById('frmList');

    // ── Server ────────────────────────────────────────────────────────────
    async function request(method, query, body) {
        const options = { method, headers: { 'Accept': 'application/json' }, cache: 'no-store' };
        if (body) {
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
            options.body = JSON.stringify(body);
        }
        const response = await fetch(endpoint + (query || ''), options);
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) {
            throw Object.assign(new Error(data.message || 'Something went wrong. Please try again.'), { errors: data.errors || {} });
        }
        return data;
    }

    async function load(date) {
        const data = await request('GET', '?date=' + encodeURIComponent(date || ''));
        state.offset = data.serverNow - Date.now();
        state.today = data.today;
        state.date = data.date;
        state.items = data.items;
        if (data.date === data.today) state.todayItems = data.items;
        setBadge(data.badge);
        renderList();
        checkDue();
    }

    async function refreshToday() {
        if (document.hidden) return;
        try {
            if (state.open && state.date && state.date !== state.today) {
                const data = await request('GET', '?date=' + encodeURIComponent(state.today || ''));
                state.todayItems = data.items;
                state.offset = data.serverNow - Date.now();
                setBadge(data.badge);
                checkDue();
            } else {
                await load(state.open ? state.date : null);
            }
        } catch (e) { /* keep the last list; try again on the next tick */ }
    }

    // ── Badge + due reminders ─────────────────────────────────────────────
    function setBadge(count) {
        state.badge = Number(count) || 0;
        badge.hidden = state.badge === 0;
        badge.textContent = state.badge > 9 ? '9+' : String(state.badge);
        bubble.setAttribute('aria-label', state.badge ? `Reminders, ${state.badge} not done today` : 'Reminders');
    }

    function checkDue() {
        const now = Date.now() + state.offset;
        const notified = storage('sessionStorage', NOTIFIED_KEY) || {};
        let anyDue = false;
        state.todayItems.forEach(item => {
            if (item.done || !item.dueAt || item.dueAt > now) return;
            anyDue = true;
            const key = item.id + '|' + item.date;
            if (!notified[key]) {
                notified[key] = 1;
                toast(`Reminder: ${item.title}`, item.priority === 'urgent' ? 'warning' : 'info');
            }
        });
        storage('sessionStorage', NOTIFIED_KEY, notified);
        bubble.classList.toggle('is-due', anyDue);
    }

    // ── List ──────────────────────────────────────────────────────────────
    function sortItems(items) {
        const rank = item => (item.done ? 2 : item.overdue ? 0 : 1);
        return items.slice().sort((a, b) => rank(a) - rank(b)
            || (a.overdue && b.overdue ? a.date.localeCompare(b.date) : 0)
            || (a.time === null) - (b.time === null)
            || String(a.time).localeCompare(String(b.time))
            || a.id - b.id);
    }

    function renderList() {
        const isToday = state.date === state.today;
        const diff = Math.round((Date.parse(state.date) - Date.parse(state.today)) / 86400000);
        document.getElementById('frmTitle').textContent = isToday ? 'Reminders today' : 'Reminders · ' + shortDate(state.date);
        document.getElementById('frmDayLabel').textContent = isToday ? 'Today' : diff === 1 ? 'Tomorrow' : diff === -1 ? 'Yesterday' : shortDate(state.date, true);

        const items = sortItems(state.items);
        list.innerHTML = items.length ? items.map(item => {
            const id = `frmItem${item.id}_${item.date}`;
            const forLabel = item.assignedTo === 'everyone' ? 'Everyone' : item.assignedTo === 'user' && item.assignedName ? 'For ' + item.assignedName : '';
            const meta = [
                item.overdue ? `<span class="frm-overdue">Overdue · ${esc(shortDate(item.date))}</span>` : '',
                item.time ? `<span>${esc(formatTime(item.time))}</span>` : '',
                item.priority === 'urgent' ? '<span class="frm-pill frm-pill-urgent">Urgent</span>' : '',
                REPEAT_LABEL[item.repeat] ? `<span>🔁 ${REPEAT_LABEL[item.repeat]}</span>` : '',
                forLabel ? `<span>${esc(forLabel)}</span>` : '',
                item.done && item.doneBy ? `<span>Done by ${esc(item.doneBy)}</span>` : '',
            ].filter(Boolean).join('');
            return `<li class="frm-item${item.done ? ' is-done' : ''}${item.overdue && !item.done ? ' is-overdue' : ''}">
                <input type="checkbox" id="${id}" data-id="${item.id}" data-date="${esc(item.date)}" ${item.done ? 'checked' : ''}>
                <label for="${id}">
                    <span class="frm-item-title">${esc(item.title)}</span>
                    ${meta ? `<span class="frm-item-meta">${meta}</span>` : ''}
                </label>
                ${item.canEdit ? `<button type="button" class="frm-icon-btn" data-act="edit" data-id="${item.id}" aria-label="Edit ${esc(item.title)}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/></svg>
                </button>` : ''}
            </li>`;
        }).join('') : `<li class="frm-empty">${isToday ? 'Nothing for today. Tap “+ Add” to create one.' : 'No reminders on this day.'}</li>`;

        const done = state.items.filter(i => i.done).length;
        document.getElementById('frmProgressText').textContent = `${done} of ${state.items.length} done`;
        document.getElementById('frmProgressBar').style.width = state.items.length ? (done / state.items.length * 100) + '%' : '0';
        if (state.open) positionPanel();
    }

    list.addEventListener('change', async event => {
        const box = event.target.closest('input[type="checkbox"][data-id]');
        if (!box) return;
        const item = state.items.find(i => i.id === Number(box.dataset.id) && i.date === box.dataset.date);
        if (!item) return;
        const done = box.checked;
        item.done = done;
        renderList();
        document.getElementById(`frmItem${item.id}_${item.date}`)?.focus();
        try {
            const data = await request('POST', '', { action: 'toggle', id: item.id, date: item.date, done });
            setBadge(data.badge);
            checkDue();
        } catch (error) {
            item.done = !done;
            renderList();
            toast(error.message, 'error');
        }
    });

    // ── Bubble position + drag ────────────────────────────────────────────
    const hasRightLauncher = () => !!document.getElementById('fisAssistant');
    let pos = storage('localStorage', POS_KEY);
    if (!pos || (pos.side !== 'left' && pos.side !== 'right') || typeof pos.y !== 'number') {
        pos = { side: 'right', y: window.innerHeight - SIZE - 110 };
    }

    function clampY(y, side) {
        // The AI assistant launcher sits at the bottom-right; keep clear of it on that side.
        const bottomGap = side === 'right' && hasRightLauncher() ? 96 : EDGE;
        return clamp(y, HEADER + EDGE, window.innerHeight - SIZE - bottomGap);
    }

    function place(animate) {
        pos.y = clampY(pos.y, pos.side);
        bubble.classList.toggle('is-snapping', !!animate);
        bubble.style.right = 'auto';
        bubble.style.bottom = 'auto';
        bubble.style.left = (pos.side === 'left' ? EDGE : window.innerWidth - SIZE - EDGE) + 'px';
        bubble.style.top = pos.y + 'px';
        if (state.open) positionPanel();
    }

    let drag = null;
    let suppressClick = false;
    bubble.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        const rect = bubble.getBoundingClientRect();
        drag = { id: event.pointerId, sx: event.clientX, sy: event.clientY, dx: event.clientX - rect.left, dy: event.clientY - rect.top, moved: false };
        bubble.setPointerCapture(event.pointerId);
    });
    bubble.addEventListener('pointermove', event => {
        if (!drag || event.pointerId !== drag.id) return;
        if (!drag.moved && Math.hypot(event.clientX - drag.sx, event.clientY - drag.sy) < TAP_SLOP) return;
        drag.moved = true;
        bubble.classList.remove('is-snapping');
        bubble.classList.add('is-dragging');
        bubble.style.left = clamp(event.clientX - drag.dx, 0, window.innerWidth - SIZE) + 'px';
        bubble.style.top = clamp(event.clientY - drag.dy, HEADER, window.innerHeight - SIZE) + 'px';
        if (state.open) positionPanel();
    });
    function endDrag(event) {
        if (!drag || event.pointerId !== drag.id) return;
        const moved = drag.moved;
        drag = null;
        bubble.classList.remove('is-dragging');
        if (!moved) return;
        suppressClick = true;
        setTimeout(() => { suppressClick = false; }, 0);
        const rect = bubble.getBoundingClientRect();
        pos = { side: rect.left + SIZE / 2 < window.innerWidth / 2 ? 'left' : 'right', y: rect.top };
        place(true);
        storage('localStorage', POS_KEY, pos);
    }
    bubble.addEventListener('pointerup', endDrag);
    bubble.addEventListener('pointercancel', endDrag);
    bubble.addEventListener('click', event => {
        if (suppressClick) { event.preventDefault(); return; }
        state.open ? close(true) : open(); // Enter / Space arrive here too
    });

    // ── Panel ─────────────────────────────────────────────────────────────
    function positionPanel() {
        if (window.matchMedia('(max-width: 600px)').matches) {
            panel.classList.add('is-sheet');
            panel.style.left = panel.style.top = '';
            return;
        }
        panel.classList.remove('is-sheet');
        const rect = bubble.getBoundingClientRect();
        const width = panel.offsetWidth, height = panel.offsetHeight;
        const roomRight = window.innerWidth - rect.right, roomLeft = rect.left;
        const left = roomRight >= roomLeft ? rect.right + 10 : rect.left - width - 10;
        panel.style.left = clamp(left, 8, window.innerWidth - width - 8) + 'px';
        panel.style.top = clamp(rect.top + SIZE / 2 - 40, HEADER + 8, window.innerHeight - height - 8) + 'px';
    }

    async function open() {
        state.open = true;
        showView('list');
        panel.hidden = false;
        bubble.setAttribute('aria-expanded', 'true');
        positionPanel();
        document.getElementById('frmTitle').focus();
        try {
            await load(state.today && state.date ? state.date : null);
        } catch (error) {
            list.innerHTML = `<li class="frm-empty">${esc(error.message)}</li>`;
        }
    }

    function close(returnFocus) {
        if (!state.open) return;
        state.open = false;
        panel.hidden = true;
        bubble.setAttribute('aria-expanded', 'false');
        if (returnFocus) bubble.focus();
    }

    function showView(view) {
        listView.hidden = view !== 'list';
        form.hidden = view !== 'form';
        if (state.open) positionPanel();
    }

    panel.addEventListener('click', event => {
        const button = event.target.closest('[data-act]');
        if (!button) return;
        const act = button.dataset.act;
        if (act === 'prev' || act === 'next') load(shiftDate(state.date, act === 'prev' ? -1 : 1)).catch(e => toast(e.message, 'error'));
        else if (act === 'today') load(state.today).catch(e => toast(e.message, 'error'));
        else if (act === 'add') openForm(null);
        else if (act === 'edit') openForm(state.items.find(i => i.id === Number(button.dataset.id)) || null);
        else if (act === 'back') { showView('list'); document.getElementById('frmTitle').focus(); }
        else if (act === 'delete') deleteReminder(button);
    });

    document.addEventListener('pointerdown', event => {
        if (state.open && !panel.contains(event.target) && !bubble.contains(event.target)) close(false);
    }, true);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && state.open) close(true);
    });
    window.addEventListener('resize', () => place(false));

    // ── Add / edit form ───────────────────────────────────────────────────
    const field = name => form.elements[name];
    const staffField = document.getElementById('frmStaffField');

    async function loadStaff(selectedId) {
        const select = field('assignedUserId');
        if (!state.staff) {
            try {
                state.staff = (await request('GET', '?action=staff')).staff;
            } catch (error) {
                select.innerHTML = '<option value="">Could not load staff</option>';
                return;
            }
        }
        select.innerHTML = '<option value="">Choose…</option>' + state.staff.map(s => `<option value="${s.id}">${esc(s.name)}</option>`).join('');
        if (selectedId) select.value = String(selectedId);
    }

    function syncStaffField() {
        const isUser = field('assignedTo').value === 'user';
        staffField.hidden = !isUser;
        if (isUser) loadStaff(state.editing && state.editing.assignedUserId);
        positionPanel();
    }
    field('assignedTo').addEventListener('change', syncStaffField);

    function clearErrors() {
        form.querySelectorAll('[data-error]').forEach(el => { el.textContent = ''; });
        form.querySelectorAll('[aria-invalid]').forEach(el => el.removeAttribute('aria-invalid'));
    }
    function showErrors(errors) {
        let first = null;
        Object.entries(errors).forEach(([name, message]) => {
            const slot = form.querySelector(`[data-error="${name}"]`) || form.querySelector('[data-error="form"]');
            slot.textContent = message;
            const input = field(name);
            if (input && input.setAttribute) {
                input.setAttribute('aria-invalid', 'true');
                first = first || input;
            }
        });
        (first || field('title')).focus();
    }

    function openForm(item) {
        state.editing = item;
        form.reset();
        clearErrors();
        document.getElementById('frmFormTitle').textContent = item ? 'Edit reminder' : 'Add reminder';
        form.querySelector('[data-act="delete"]').hidden = !item;
        form.querySelector('[data-act="delete"]').textContent = 'Delete';
        field('title').value = item ? item.title : '';
        field('date').value = item ? item.startDate : (state.date || state.today);
        field('time').value = item && item.time ? item.time : '';
        form.querySelector(`input[name="priority"][value="${item ? item.priority : 'normal'}"]`).checked = true;
        field('assignedTo').value = item ? item.assignedTo : 'me';
        field('repeat').value = item ? item.repeat : 'none';
        field('notes').value = item ? item.notes : '';
        showView('form');
        syncStaffField();
        document.getElementById('frmFormTitle').focus();
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        clearErrors();
        const values = {
            action: 'save',
            id: state.editing ? state.editing.id : 0,
            title: field('title').value.trim(),
            date: field('date').value,
            time: field('time').value,
            priority: form.querySelector('input[name="priority"]:checked').value,
            assignedTo: field('assignedTo').value,
            assignedUserId: field('assignedUserId').value,
            repeat: field('repeat').value,
            notes: field('notes').value.trim(),
        };
        const errors = {};
        if (!values.title) errors.title = 'Enter a title.';
        if (!values.date) errors.date = 'Choose a date.';
        if (values.assignedTo === 'user' && !values.assignedUserId) errors.assignedUserId = 'Choose a staff member.';
        if (Object.keys(errors).length) { showErrors(errors); return; }

        const save = form.querySelector('button[type="submit"]');
        save.disabled = true;
        try {
            const data = await request('POST', '', values);
            toast(data.message);
            showView('list');
            await load(state.date);
            document.getElementById('frmTitle').focus();
        } catch (error) {
            showErrors(Object.keys(error.errors).length ? error.errors : { form: error.message });
        } finally {
            save.disabled = false;
        }
    });

    async function deleteReminder(button) {
        if (!state.editing) return;
        if (button.textContent !== 'Confirm delete?') {
            button.textContent = 'Confirm delete?';
            return;
        }
        try {
            const data = await request('POST', '', { action: 'delete', id: state.editing.id });
            toast(data.message);
            showView('list');
            await load(state.date);
        } catch (error) {
            showErrors({ form: error.message });
        }
    }

    // ── Start ─────────────────────────────────────────────────────────────
    place(false);
    load(null).catch(() => {});
    setInterval(refreshToday, 60000);
    setInterval(checkDue, 30000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshToday(); });
})();
