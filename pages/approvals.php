<?php
session_start();
require_once __DIR__ . '/../includes/rbac_guard.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../classes/User.php';

$user = new User();
if (!$user->isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}
if (!$user->isAdmin() && !$user->isHeadManager()) {
    header('Location: ../dashboard.php');
    exit;
}

$currentPage = 'approvals';
include __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-container">
    <section class="approval-page">
        <header class="approval-heading">
            <div class="approval-heading-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none"><path d="M8 12.5l2.5 2.5L16.5 9M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <div class="approval-heading-copy">
                <div class="approval-eyebrow">MANAGEMENT</div>
                <h2>Change approvals</h2>
                <p>Review and decide on changes submitted by administrative staff.</p>
            </div>
            <div class="approval-count" id="approval-count"><span class="approval-count-dot"></span> Loading requests</div>
        </header>
        <div class="approval-toolbar">
            <div>
                <h3>Pending requests</h3>
                <p>Review the details before approving a change.</p>
            </div>
            <button type="button" class="approval-refresh" id="approval-refresh" aria-label="Refresh requests" title="Refresh requests">
                <svg viewBox="0 0 20 20" fill="none"><path d="M16.5 8A6.5 6.5 0 104.8 14M16.5 8V3.5M16.5 8H12" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Refresh
            </button>
        </div>
        <div id="approval-list" class="approval-list" aria-live="polite">
            <div class="approval-state"><span class="approval-spinner"></span><span>Loading pending requests...</span></div>
        </div>
    </section>
</div>

<style>
.approval-page { --ap-forest:#173b34; --ap-deep:#102b27; --ap-gold:#c8a45d; --ap-ink:#1a2926; --ap-muted:#71807c; --ap-border:#e6e9e5; --ap-paper:#fff; max-width:1120px; margin:0 auto; padding:8px 0 40px; }
.approval-heading { display:flex; align-items:center; gap:16px; padding:24px 26px; background:linear-gradient(115deg,#fff 0%,#f8f8f4 100%); border:1px solid var(--ap-border); border-radius:16px; box-shadow:0 5px 18px rgba(18,43,38,.045); }
.approval-heading-icon { width:52px; height:52px; flex:0 0 52px; display:grid; place-items:center; color:var(--ap-forest); background:#edf3ef; border:1px solid #dce8e0; border-radius:14px; }
.approval-heading-icon svg { width:27px; height:27px; }
.approval-heading-copy { flex:1; min-width:0; }
.approval-eyebrow { color:#8a7550; font-size:.68rem; font-weight:800; letter-spacing:.14em; margin-bottom:3px; }
.approval-heading h2 { color:var(--ap-deep); font-size:1.65rem; letter-spacing:-.025em; line-height:1.2; margin:0; }
.approval-heading-copy p,.approval-toolbar p { color:var(--ap-muted); font-size:.88rem; margin:5px 0 0; }
.approval-count { display:inline-flex; align-items:center; gap:8px; padding:8px 12px; color:#425550; background:#f1f4f1; border:1px solid #e3e9e4; border-radius:999px; font-size:.76rem; font-weight:700; white-space:nowrap; }
.approval-count-dot { width:7px; height:7px; border-radius:50%; background:var(--ap-gold); box-shadow:0 0 0 3px rgba(200,164,93,.16); }
.approval-toolbar { display:flex; align-items:center; justify-content:space-between; gap:16px; margin:26px 2px 13px; }
.approval-toolbar h3 { color:var(--ap-ink); font-family:inherit; font-size:1rem; font-weight:750; letter-spacing:-.01em; margin:0; }
.approval-toolbar p { font-size:.79rem; margin-top:3px; }
.approval-refresh { display:inline-flex; align-items:center; gap:7px; padding:8px 12px; color:#41544f; background:#fff; border:1px solid var(--ap-border); border-radius:9px; cursor:pointer; font-family:inherit; font-size:.78rem; font-weight:600; transition:background .15s,border-color .15s; }
.approval-refresh:hover { background:#f5f7f5; border-color:#cbd7d0; }
.approval-refresh:disabled { opacity:.55; cursor:wait; }
.approval-refresh svg { width:16px; height:16px; }
.approval-list { display:grid; gap:12px; }
.approval-card { padding:0; overflow:hidden; background:var(--ap-paper); border:1px solid var(--ap-border); border-radius:13px; box-shadow:0 3px 12px rgba(20,42,37,.04); transition:box-shadow .18s,border-color .18s; }
.approval-card:hover { border-color:#d7dfd9; box-shadow:0 7px 20px rgba(20,42,37,.075); }
.approval-card-main { display:flex; align-items:flex-start; gap:14px; padding:18px 20px 15px; }
.approval-card-mark { width:40px; height:40px; flex:0 0 40px; display:grid; place-items:center; color:var(--ap-forest); background:#f0f4f1; border-radius:11px; }
.approval-card-mark svg { width:20px; height:20px; }
.approval-card-copy { flex:1; min-width:0; }
.approval-card-title-row { display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
.approval-card-title { margin:0; color:var(--ap-deep); font-family:inherit; font-size:.98rem; font-weight:750; }
.approval-type-badge { padding:4px 8px; color:#52645f; background:#f2f4f2; border:1px solid #e6e9e6; border-radius:6px; font-size:.65rem; font-weight:750; letter-spacing:.045em; text-transform:uppercase; }
.approval-type-badge.delete { color:#9c463d; background:#fbf1ef; border-color:#f2dfdc; }
.approval-meta { display:flex; flex-wrap:wrap; align-items:center; gap:7px 15px; margin-top:8px; color:var(--ap-muted); font-size:.75rem; }
.approval-meta-item { display:inline-flex; align-items:center; gap:6px; }
.approval-meta-item svg { width:14px; height:14px; color:#98a39f; }
.approval-record { color:#41544f; font-weight:700; }
.approval-actions { display:flex; align-items:center; gap:8px; flex:0 0 auto; margin-left:4px; }
.approval-button { min-width:88px; display:inline-flex; align-items:center; justify-content:center; gap:7px; padding:9px 13px; border:1px solid transparent; border-radius:8px; cursor:pointer; font-family:inherit; font-size:.75rem; font-weight:700; transition:transform .15s,background .15s,border-color .15s; }
.approval-button:hover { transform:translateY(-1px); }
.approval-button:disabled { opacity:.55; cursor:wait; transform:none; }
.approval-button svg { width:15px; height:15px; }
.approval-button.approve { color:#fff; background:var(--ap-forest); box-shadow:0 2px 5px rgba(23,59,52,.13); }
.approval-button.approve:hover { background:#214b42; }
.approval-button.reject { color:#74514c; background:#fff; border-color:#e9e3e1; }
.approval-button.reject:hover { color:#963e35; background:#fcf6f5; border-color:#e7c9c4; }
.approval-details { border-top:1px solid #eff1ef; }
.approval-details summary { display:flex; align-items:center; gap:8px; padding:11px 20px 11px 74px; color:#52635e; cursor:pointer; font-size:.76rem; font-weight:650; list-style:none; }
.approval-details summary::-webkit-details-marker { display:none; }
.approval-details summary::before { content:""; width:7px; height:7px; border-right:1.5px solid #7b8984; border-bottom:1.5px solid #7b8984; transform:rotate(-45deg); transition:transform .15s; }
.approval-details[open] summary::before { transform:rotate(45deg); }
.approval-detail-content { padding:2px 20px 18px 74px; }
.approval-detail-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
.approval-detail-item { min-width:0; padding:10px 12px; background:#f8f9f7; border:1px solid #edf0ed; border-radius:8px; }
.approval-detail-label { color:#7c8984; font-size:.66rem; font-weight:700; letter-spacing:.045em; text-transform:uppercase; }
.approval-detail-value { margin-top:3px; color:#273833; font-size:.77rem; overflow-wrap:anywhere; }
.approval-detail-value pre { margin:0; color:inherit; font:inherit; white-space:pre-wrap; }
.approval-state { display:flex; align-items:center; justify-content:center; gap:11px; min-height:150px; padding:24px; color:#71807c; background:#fff; border:1px dashed #dce2dd; border-radius:13px; font-size:.85rem; text-align:center; }
.approval-state.error { color:#a34037; border-color:#ead1cd; background:#fffafa; }
.approval-state.success { color:#49615a; border-style:solid; background:#fff; }
.approval-state-icon { width:36px; height:36px; display:grid; place-items:center; color:#55756a; background:#eef4ef; border-radius:50%; }
.approval-state-icon svg { width:19px; height:19px; }
.approval-spinner { width:17px; height:17px; border:2px solid #e2e8e3; border-top-color:var(--ap-forest); border-radius:50%; animation:approval-spin .75s linear infinite; }
@keyframes approval-spin { to { transform:rotate(360deg); } }
@media (max-width:700px) {
    .approval-page { padding-top:0; }
    .approval-heading { align-items:flex-start; flex-wrap:wrap; padding:19px; }
    .approval-heading-icon { width:44px; height:44px; flex-basis:44px; border-radius:12px; }
    .approval-heading h2 { font-size:1.35rem; }
    .approval-count { margin-left:60px; }
    .approval-card-main { flex-wrap:wrap; padding:16px; }
    .approval-card-copy { flex-basis:calc(100% - 56px); }
    .approval-actions { flex-basis:100%; margin:0 0 0 54px; }
    .approval-button { flex:1; }
    .approval-details summary { padding-left:16px; }
    .approval-detail-content { padding:2px 16px 16px; }
    .approval-detail-grid { grid-template-columns:1fr; }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const list = document.getElementById('approval-list');
    const count = document.getElementById('approval-count');
    const refreshButton = document.getElementById('approval-refresh');
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const labels = {
        deceased_registry: 'Deceased Registry',
        inventory: 'Inventory',
        services: 'Services',
        service_packages: 'Service Packages',
        equipment_groups: 'Equipment Groups'
    };
    const approvalSources = [
        {url: '../api/change_approval_requests.php', type: 'generic'},
        {url: '../api/reservation_change_requests.php', type: 'reservation'},
        {url: '../api/schedule_change_requests.php', type: 'schedule'}
    ];

    function toast(message, type) {
        if (window.FIS && typeof window.FIS.showToast === 'function') {
            window.FIS.showToast(message, type);
        } else {
            alert(message);
        }
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (char) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char];
        });
    }

    function formatValue(value) {
        if (value === null || value === undefined || value === '') return '—';
        if (typeof value === 'boolean') return value ? 'Yes' : 'No';
        if (Array.isArray(value)) return value.length ? value.map(formatValue).join(', ') : 'None';
        if (typeof value === 'object') return JSON.stringify(value, null, 2);
        return String(value);
    }

    function detailRows(details, parentKey) {
        if (Array.isArray(details)) {
            return details.map(function (value, index) {
                return {label: parentKey + ' ' + (index + 1), value: value};
            });
        }
        if (!details || typeof details !== 'object') {
            return [{label: parentKey || 'Details', value: details}];
        }
        const rows = [];
        Object.keys(details).forEach(function (key) {
            const value = details[key];
            const label = key.replace(/_/g, ' ').replace(/\b\w/g, function (letter) { return letter.toUpperCase(); });
            if (value && typeof value === 'object' && !Array.isArray(value)) {
                detailRows(value, label).forEach(function (row) { rows.push(row); });
            } else {
                rows.push({label: label, value: value});
            }
        });
        return rows;
    }

    function renderDetails(details) {
        const rows = detailRows(details, 'Change');
        if (!rows.length) return '<div class="approval-detail-item"><div class="approval-detail-value">No additional change details.</div></div>';
        return rows.map(function (row) {
            return '<div class="approval-detail-item"><div class="approval-detail-label">' + escapeHtml(row.label) +
                '</div><div class="approval-detail-value">' +
                (row.value && typeof row.value === 'object'
                    ? '<pre>' + escapeHtml(formatValue(row.value)) + '</pre>'
                    : escapeHtml(formatValue(row.value))) +
                '</div></div>';
        }).join('');
    }

    function state(message, type) {
        list.innerHTML = '<div class="approval-state ' + (type || '') + '">' + escapeHtml(message) + '</div>';
    }

    async function loadRequests() {
        refreshButton.disabled = true;
        refreshButton.querySelector('svg').style.animation = 'approval-spin .75s linear infinite';
        try {
            const results = await Promise.all(approvalSources.map(async function (source) {
                const response = await fetch(source.url, {headers: {'Accept': 'application/json'}});
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Unable to load pending requests.');
                return (result.requests || []).map(function (request) {
                    request.approval_source = source.type;
                    if (source.type === 'generic') {
                        request.approval_endpoint = source.url;
                        request.approval_id = request.id;
                        request.display_module = labels[request.module] || request.module;
                        request.display_action = request.action;
                        request.display_record = request.record_id;
                        request.display_requester = request.requester_name || 'Staff';
                        request.display_date = request.requested_at;
                        request.details = request.request_data;
                    } else {
                        request.approval_endpoint = source.url;
                        request.approval_id = request.id;
                        request.display_module = source.type === 'reservation' ? 'Reservation' : 'Schedule';
                        request.display_action = request.request_type || request.change_type || 'update';
                        request.display_record = source.type === 'reservation' ? request.reservation_id : request.schedule_id;
                        request.display_requester = request.requested_by_name || 'Staff';
                        request.display_date = request.created_at || '';
                        request.details = request.changes || request.request_data || {};
                        if (typeof request.details === 'string') {
                            try { request.details = JSON.parse(request.details); } catch (_) {}
                        }
                    }
                    return request;
                });
            }));
            const requests = results.flat().sort(function (a, b) {
                return String(b.display_date || '').localeCompare(String(a.display_date || ''));
            });
            count.innerHTML = '<span class="approval-count-dot"></span> ' + requests.length + ' pending ' + (requests.length === 1 ? 'request' : 'requests');
            if (!requests.length) {
                list.innerHTML = '<div class="approval-state success"><span class="approval-state-icon"><svg viewBox="0 0 20 20" fill="none"><path d="M5 10.5l3.2 3.2L15 7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>All caught up. There are no pending change requests.</span></div>';
                return;
            }
            list.innerHTML = requests.map(function (request) {
                const isDelete = String(request.display_action).toLowerCase().includes('delete');
                const moduleIcon = '<svg viewBox="0 0 20 20" fill="none"><path d="M4 5.5h12M7.5 5.5V4h5v1.5m-6.5 0 .7 10h6.6l.7-10M8.5 8v5m3-5v5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                return '<article class="approval-card">' +
                    '<div class="approval-card-main"><div class="approval-card-mark" aria-hidden="true">' + moduleIcon + '</div>' +
                    '<div class="approval-card-copy"><div class="approval-card-title-row">' +
                    '<h3 class="approval-card-title">' + escapeHtml(request.display_module) + '</h3>' +
                    '<span class="approval-type-badge ' + (isDelete ? 'delete' : '') + '">' + escapeHtml(request.display_action) + '</span></div>' +
                    '<div class="approval-meta"><span class="approval-meta-item approval-record">Record #' + escapeHtml(request.display_record) + '</span>' +
                    '<span class="approval-meta-item"><svg viewBox="0 0 20 20" fill="none"><path d="M10 10a3 3 0 100-6 3 3 0 000 6zm-5.5 6a5.5 5.5 0 0111 0" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>' + escapeHtml(request.display_requester) + '</span>' +
                    '<span class="approval-meta-item"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="6.5" stroke="currentColor" stroke-width="1.4"/><path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>' + escapeHtml(request.display_date) + '</span></div></div>' +
                    '<div class="approval-actions' + (window.userCan('approvals', 'approve') ? '' : ' perm-hidden') + '"><button class="approval-button approve" data-endpoint="' + escapeHtml(request.approval_endpoint) + '" data-id="' + escapeHtml(request.approval_id) + '" data-decision="approve" data-source="' + escapeHtml(request.approval_source) + '"><svg viewBox="0 0 20 20" fill="none"><path d="M4.5 10.5l3.5 3.5 7.5-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>Approve</button>' +
                    '<button class="approval-button reject" data-endpoint="' + escapeHtml(request.approval_endpoint) + '" data-id="' + escapeHtml(request.approval_id) + '" data-decision="reject" data-source="' + escapeHtml(request.approval_source) + '">Reject</button></div></div>' +
                    '<details class="approval-details"><summary>Review requested changes</summary><div class="approval-detail-content"><div class="approval-detail-grid">' + renderDetails(request.details) + '</div></div></details></article>';
            }).join('');
        } catch (error) {
            count.innerHTML = '<span class="approval-count-dot"></span> Could not load requests';
            state(error.message || 'Unable to load pending requests.', 'error');
        } finally {
            refreshButton.disabled = false;
            refreshButton.querySelector('svg').style.animation = '';
        }
    }

    list.addEventListener('click', async function (event) {
        const button = event.target.closest('button[data-decision]');
        if (!button) return;
        const confirmation = button.dataset.decision === 'approve'
            ? 'Approve and apply this requested change?'
            : 'Reject this change request?';
        if (!confirm(confirmation)) return;
        button.disabled = true;
        try {
            const source = button.dataset.source;
            const formData = new URLSearchParams({csrf_token: token, decision: button.dataset.decision});
            let body;
            let headers = {'Accept': 'application/json'};
            if (source === 'generic') {
                headers['Content-Type'] = 'application/json';
                body = JSON.stringify({csrf_token: token, request_id: Number(button.dataset.id), decision: button.dataset.decision});
            } else {
                formData.set('id', button.dataset.id);
                headers['Content-Type'] = 'application/x-www-form-urlencoded';
                body = formData;
            }
            const response = await fetch(button.dataset.endpoint, {
                method: 'POST',
                headers: headers,
                body: body
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Unable to review request.');
            toast(result.message, 'success');
            await loadRequests();
        } catch (error) {
            button.disabled = false;
            toast(error.message, 'error');
        }
    });

    refreshButton.addEventListener('click', loadRequests);
    loadRequests();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
