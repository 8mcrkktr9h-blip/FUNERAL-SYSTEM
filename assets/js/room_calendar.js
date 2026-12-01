// Room details modal with a month calendar (api/room_calendar.php). Used by Scheduling and the Dashboard.
// RoomCalendar.open(roomId, { renderDetails(container, data), onClose() })
// "Book these dates" opens the Deceased Registry as a Chapel Only registration with the room and wake dates filled in.
(function () {
    'use strict';
    const DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    const NOW_STATE = {
        occupied: ['Occupied now', 'is-occupied'],
        reserved: ['Reserved now', 'is-reserved'],
        reserved_today: ['Reserved today', 'is-reserved'],
        available: ['Available', 'is-free'],
        closed: ['Inactive', 'is-closed'],
    };
    let modal = null, els = {}, opts = {}, roomId = 0, month = '', cache = {}, room = null, today = '';
    let sel = { start: null, end: null }, error = '', loadSeq = 0, lastFocus = null, detailsDone = false;

    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);
    const peso = n => '₱' + Number(n || 0).toLocaleString('en-PH', { maximumFractionDigits: 2 });
    const addDays = (ymd, n) => { const d = new Date(ymd + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
    const shiftMonth = (ym, n) => { const d = new Date(ym + '-01T00:00:00Z'); d.setUTCMonth(d.getUTCMonth() + n); return d.toISOString().slice(0, 7); };
    const daysBetween = (a, b) => Math.round((Date.parse(b) - Date.parse(a)) / 86400000);
    const fmtDay = (ymd, extra) => new Date(ymd + 'T00:00:00Z').toLocaleDateString('en-US', Object.assign({ month: 'short', day: 'numeric', timeZone: 'UTC' }, extra || {}));
    const fmtDateTime = value => new Date(String(value).replace(' ', 'T') + '+08:00')
        .toLocaleString('en-US', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
    const manilaMonth = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit' }).format(new Date()).slice(0, 7);
    const basePath = () => (window.BASE_PATH ?? '');

    function build() {
        modal = document.createElement('div');
        modal.className = 'rc-overlay';
        modal.hidden = true;
        modal.innerHTML = `
            <div class="rc-dialog" role="dialog" aria-modal="true" aria-labelledby="rcTitle">
                <header class="rc-head">
                    <div class="rc-head-text">
                        <div class="rc-title-row"><h3 id="rcTitle">Room</h3><span class="rc-pill" id="rcNow"></span></div>
                        <p class="rc-meta" id="rcMeta"></p>
                    </div>
                    <button type="button" class="rc-close" data-rc="close" aria-label="Close">×</button>
                </header>
                <div class="rc-body">
                    <details class="rc-details" id="rcDetails">
                        <summary>Current occupant</summary>
                        <div class="rc-details-body" id="rcDetailsBody"></div>
                    </details>
                    <div class="rc-cal">
                        <div class="rc-cal-nav">
                            <button type="button" class="rc-nav" data-rc="prev" aria-label="Previous month">‹</button>
                            <h4 id="rcMonth" aria-live="polite"></h4>
                            <button type="button" class="rc-nav" data-rc="next" aria-label="Next month">›</button>
                        </div>
                        <div class="rc-grid rc-dow" aria-hidden="true">${DOW.map(d => `<span>${d}</span>`).join('')}</div>
                        <div class="rc-grid rc-days" id="rcDays"></div>
                        <div class="rc-legend" aria-hidden="true">
                            <span><i class="s-free"></i>Free</span><span><i class="s-occupied"></i>Occupied</span>
                            <span><i class="s-reserved"></i>Reserved</span><span><i class="s-closed"></i>Closed</span>
                            <span><i class="is-sel"></i>Selected</span>
                        </div>
                    </div>
                    <p class="rc-next" id="rcNext"></p>
                    <p class="rc-error" id="rcError" role="alert"></p>
                    <p class="rc-summary" id="rcSummary" aria-live="polite"></p>
                </div>
                <footer class="rc-foot">
                    <button type="button" class="rc-btn rc-btn-outline" data-rc="close">Close</button>
                    <span class="rc-no-book" id="rcNoBook" hidden>Ask an admin to book</span>
                    <button type="button" class="rc-btn rc-btn-primary" data-rc="book" id="rcBook" disabled>Book these dates</button>
                </footer>
            </div>`;
        document.body.appendChild(modal);
        ['rcTitle', 'rcNow', 'rcMeta', 'rcDetails', 'rcDetailsBody', 'rcMonth', 'rcDays', 'rcNext', 'rcError', 'rcSummary', 'rcBook', 'rcNoBook']
            .forEach(id => { els[id] = document.getElementById(id); });

        modal.addEventListener('click', event => {
            if (event.target === modal) return close();
            const day = event.target.closest('.rc-day[data-date]');
            if (day) return pick(day.dataset.date);
            const action = event.target.closest('[data-rc]')?.dataset.rc;
            if (action === 'close') close();
            else if (action === 'prev') load(shiftMonth(month, -1));
            else if (action === 'next') load(shiftMonth(month, 1));
            else if (action === 'book') book();
        });
        modal.addEventListener('keydown', event => {
            if (event.key === 'Escape') { event.stopPropagation(); close(); return; }
            if (event.key !== 'Tab') return;
            // Keep focus inside the dialog.
            const focusable = Array.from(modal.querySelectorAll('button:not([disabled]), summary, a[href], [tabindex]:not([tabindex="-1"])'))
                .filter(el => el.offsetParent !== null);
            if (!focusable.length) return;
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        });
    }

    async function load(targetMonth) {
        const seq = ++loadSeq;
        month = targetMonth;
        els.rcMonth.textContent = new Date(month + '-01T00:00:00Z').toLocaleDateString('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        if (!cache[month]) els.rcDays.innerHTML = '<p class="rc-loading">Loading…</p>';
        try {
            if (!cache[month]) {
                const response = await fetch(`${basePath()}api/room_calendar.php?room_id=${encodeURIComponent(roomId)}&month=${month}`, { cache: 'no-store', credentials: 'same-origin' });
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.success) throw new Error(data.message || 'The room calendar could not be loaded.');
                cache[month] = data;
            }
            if (seq !== loadSeq) return;
            apply(cache[month]);
        } catch (err) {
            if (seq === loadSeq) els.rcDays.innerHTML = `<p class="rc-loading">${esc(err.message)}</p>`;
        }
    }

    function apply(data) {
        room = data.room;
        today = data.today;
        const [label, cls] = NOW_STATE[data.nowState] || NOW_STATE.available;
        els.rcTitle.textContent = room.name;
        els.rcNow.textContent = label;
        els.rcNow.className = 'rc-pill ' + cls;
        els.rcMeta.textContent = [
            room.seats ? `${room.seats} seats` : null,
            `${room.slots} slot${room.slots === 1 ? '' : 's'}`,
            `${peso(room.rate)}/day`,
        ].filter(Boolean).join(' · ');
        els.rcNext.innerHTML = room.closed
            ? 'This room is inactive and can’t be booked.'
            : data.nextFree ? `Next free from: <strong>${esc(fmtDay(data.nextFree, { weekday: 'short', year: 'numeric' }))}</strong>` : 'No free day in the next 12 months.';
        if (!detailsDone) {
            detailsDone = true;
            els.rcDetails.open = data.current.length > 0;
            if (typeof opts.renderDetails === 'function') opts.renderDetails(els.rcDetailsBody, data);
            else renderDefaultDetails(data);
        }
        renderDays();
        renderSummary();
    }

    function renderDefaultDetails(data) {
        els.rcDetailsBody.innerHTML = data.current.length
            ? `<ul class="rc-occupants">${data.current.map(b => `<li>
                    <strong>${esc(b.deceased || b.who)}</strong>${b.deceased ? ` <span>· ${esc(b.who)}</span>` : ''}
                    <div>${b.status === 'occupied' ? 'Checked in' : 'Reserved'} · ${esc(fmtDateTime(b.start))} → ${esc(fmtDateTime(b.end))}</div>
                </li>`).join('')}</ul>`
            : '<p class="rc-muted">No one is in this room right now.</p>';
    }

    const findDay = date => (cache[date.slice(0, 7)]?.days || []).find(d => d.date === date) || null;
    const selectable = day => !!day && !day.past && (day.state === 'free' || day.state === 'partial');

    function renderDays() {
        const days = cache[month]?.days || [];
        if (!days.length) return;
        const lead = new Date(days[0].date + 'T00:00:00Z').getUTCDay();
        const rangeEnd = sel.end || sel.start;
        els.rcDays.innerHTML = '<span class="rc-blank"></span>'.repeat(lead) + days.map(day => {
            const inRange = sel.start && day.date >= sel.start && day.date <= rangeEnd;
            const full = day.state === 'occupied' || day.state === 'reserved';
            const first = day.bookings[0];
            const label = day.state === 'closed' ? 'Closed'
                : full && room.slots > 1 ? 'Full'
                : full && first ? (first.who.split(/\s+/)[0] || first.who) : '';
            const tip = day.state === 'closed' ? 'Room inactive' : day.bookings.map(b =>
                `${b.who}${b.deceased ? ' (' + b.deceased + ')' : ''}\n${fmtDateTime(b.start)} → ${fmtDateTime(b.end)}\n${b.status === 'occupied' ? 'Checked in' : 'Reserved, not checked in'}`).join('\n\n');
            const status = { free: 'free', partial: `${day.used} of ${room.slots} slots used`, occupied: 'occupied', reserved: 'reserved', closed: 'closed' }[day.state];
            const canPick = selectable(day);
            return `<button type="button" class="rc-day s-${day.state}${day.past ? ' is-past' : ''}${day.today ? ' is-today' : ''}${canPick ? '' : ' is-blocked'}${inRange ? ' is-sel' : ''}"
                    data-date="${day.date}" aria-disabled="${canPick ? 'false' : 'true'}" aria-pressed="${inRange ? 'true' : 'false'}"
                    aria-label="${esc(fmtDay(day.date, { weekday: 'long' }))}, ${esc(status)}${day.today ? ', today' : ''}"${tip ? ` title="${esc(tip)}"` : ''}>
                <span class="rc-num">${Number(day.date.slice(8))}</span>
                ${label ? `<span class="rc-label">${esc(label)}</span>` : ''}
                ${room.slots > 1 && day.used > 0 && day.state !== 'closed' ? `<span class="rc-count">${day.used}/${room.slots}</span>` : ''}
                ${day.state !== 'free' ? '<span class="rc-dot" aria-hidden="true"></span>' : ''}
            </button>`;
        }).join('');
    }

    // First click = check-in day; a later click = last day of the stay; clicking again starts over.
    function pick(date) {
        if (!selectable(findDay(date))) return;
        error = '';
        if (!sel.start || sel.end || date <= sel.start) {
            sel = { start: date, end: null };
        } else {
            for (let d = sel.start; d <= date; d = addDays(d, 1)) {
                if (!selectable(findDay(d))) { error = 'Those dates overlap a booking. Pick a shorter range.'; break; }
            }
            if (!error) sel.end = date;
        }
        renderDays();
        renderSummary();
    }

    // Booking happens in the Deceased Registry, so it needs that page's Add permission (canBtn('deceased_registry', 'create')).
    const canBookRoom = () => typeof window.userCan !== 'function' || window.userCan('deceased_registry', 'create');

    function renderSummary() {
        els.rcError.textContent = error;
        const canBook = canBookRoom();
        els.rcBook.hidden = !canBook;
        els.rcNoBook.hidden = canBook;
        if (!sel.start || !room) {
            els.rcSummary.innerHTML = room && !room.closed ? '<span class="rc-muted">Pick a check-in day, then the last day of the stay.</span>' : '';
            els.rcBook.disabled = true;
            return;
        }
        const last = sel.end || sel.start;
        const days = daysBetween(sel.start, last) + 1;
        els.rcSummary.innerHTML = `<strong>${esc(fmtDay(sel.start))}${last !== sel.start ? ' – ' + esc(fmtDay(last)) : ''} · ${days} day${days === 1 ? '' : 's'} · Estimated ${esc(peso(days * room.rate))}</strong>
            <span class="rc-muted">Next you'll enter the deceased and informant details (Chapel Only). You can adjust the times there.</span>`;
        els.rcBook.disabled = !canBook || room.closed;
    }

    // Chapel Only registration: first day 08:00 → the day after the last day 08:00, i.e. N × 24h (ChapelTime blocks).
    function book() {
        if (!sel.start || els.rcBook.disabled || !canBookRoom()) return;
        const days = daysBetween(sel.start, sel.end || sel.start) + 1;
        const params = new URLSearchParams({
            new: 'chapel_only',
            chapel_id: String(roomId),
            wake_start: `${sel.start}T08:00`,
            wake_end: `${addDays(sel.start, days)}T08:00`,
        });
        window.location.href = `${basePath()}pages/deceased_registry.php?${params}`;
    }

    function open(id, options) {
        if (!modal) build();
        opts = options || {};
        roomId = Number(id);
        cache = {};
        room = null;
        sel = { start: null, end: null };
        error = '';
        detailsDone = false;
        els.rcTitle.textContent = 'Loading…';
        els.rcNow.textContent = '';
        els.rcNow.className = 'rc-pill';
        els.rcMeta.textContent = '';
        els.rcNext.textContent = '';
        els.rcDetailsBody.innerHTML = '<p class="rc-muted">Loading…</p>';
        renderSummary();
        lastFocus = document.activeElement;
        modal.hidden = false;
        document.body.classList.add('rc-lock');
        modal.querySelector('.rc-close').focus();
        load(manilaMonth());
    }

    function close() {
        if (!modal || modal.hidden) return;
        modal.hidden = true;
        document.body.classList.remove('rc-lock');
        if (typeof opts.onClose === 'function') opts.onClose();
        if (lastFocus && lastFocus.isConnected) lastFocus.focus();
    }

    window.RoomCalendar = { open, close, isOpen: () => !!modal && !modal.hidden };
})();
