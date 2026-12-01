// Pick-up contract settings: live preview, character count, unsaved-changes bar.
// The fee shown here is a PREVIEW. PHP (computePickupFee in includes/pickup_contract_schema.php)
// recomputes retrieval_fee on save and when a reservation is billed. Keep the formula identical:
//   base = max(flat_fee, minimum_charge)
//   billable_km = round_trip ? distance * 2 : distance
//   excess_km = max(0, ceil(billable_km - included_km))
//   total = base + excess_km * excess_rate
(function () {
    'use strict';
    const form = document.getElementById('pcsForm');
    if (!form) return;
    const $ = id => document.getElementById(id);
    const r2 = n => Math.round(n * 100) / 100;
    const num = id => { const v = parseFloat($(id).value); return isFinite(v) && v > 0 ? v : 0; };
    const peso = n => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const kmText = n => Number(n).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' km';

    function computeFee(s, distance, roundTrip) {
        distance = r2(Math.max(0, distance));
        const base = Math.max(s.flat, s.min);
        const billable = r2(roundTrip ? distance * 2 : distance);
        const excessKm = Math.max(0, Math.ceil(r2(billable - s.included))); // r2 first: no float-noise extra km
        const excess = r2(excessKm * s.rate);
        return { base, billable, excessKm, excess, total: r2(base + excess) };
    }

    function settings() {
        return { flat: num('flat_fee'), included: num('included_km'), rate: num('excess_rate'),
                 min: num('minimum_charge'), roundTrip: $('round_trip_default').checked };
    }

    function render() {
        const s = settings();
        $('sumFee').textContent = peso(Math.max(s.flat, s.min));
        $('chipKm').textContent = kmText(s.included) + ' included';
        $('chipRate').textContent = peso(s.rate) + '/km after';
        $('chipTrip').textContent = s.roundTrip ? 'Round trip' : 'One way';

        const f = computeFee(s, parseFloat($('calcKm').value) || 0, s.roundTrip);
        $('calcBillable').textContent = kmText(f.billable) + (s.roundTrip ? ' (×2)' : '');
        $('calcBase').textContent = peso(f.base) + (s.min > s.flat ? ' (minimum)' : '');
        $('calcExcess').textContent = f.excessKm + ' km × ' + peso(s.rate) + ' = ' + peso(f.excess);
        $('calcTotal').textContent = peso(f.total);

        const len = $('terms').value.length;
        $('termsCount').textContent = len.toLocaleString() + ' / 20,000 characters';
    }

    // ── Unsaved changes ────────────────────────────────────────────────
    const bar = $('pcsSavebar');
    const snapshot = () => JSON.stringify(Array.from(new FormData(form)).filter(([k]) => k !== 'csrf_token'));
    const initial = snapshot();
    const serverHadErrors = bar && !bar.hidden; // a failed save re-renders the submitted values
    let submitting = false;
    const isDirty = () => serverHadErrors || snapshot() !== initial;

    function onChange(e) {
        if (e && e.target && e.target.id !== 'calcKm') {
            e.target.removeAttribute('aria-invalid');
            const err = document.getElementById(e.target.id + '_error');
            if (err) err.remove();
        }
        render();
        if (bar) bar.hidden = !isDirty();
        document.body.classList.toggle('pcs-has-savebar', !!bar && !bar.hidden);
    }

    form.addEventListener('input', onChange);
    form.addEventListener('change', onChange);
    form.addEventListener('submit', () => { submitting = true; const b = $('pcsSave'); if (b) { b.disabled = true; b.textContent = 'Saving…'; } });
    window.addEventListener('beforeunload', e => { if (!submitting && bar && isDirty()) { e.preventDefault(); e.returnValue = ''; } });

    const discard = $('pcsDiscard');
    if (discard) discard.addEventListener('click', () => {
        submitting = true; // skip the leave-page prompt
        window.location.href = window.location.pathname; // reload the active version from the server
    });

    onChange();
})();
