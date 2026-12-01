// Main JavaScript file

// Toggle sidebar show/hide
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const mainContent = document.querySelector('.main-content');
    
    if (sidebar) {
        // Toggle collapsed class (hidden state)
        sidebar.classList.toggle('collapsed');
        
        if (mainContent) {
            mainContent.classList.toggle('expanded');
        }
        
        // Save state to localStorage
        const isCollapsed = sidebar.classList.contains('collapsed');
        localStorage.setItem('sidebarCollapsed', isCollapsed);
    }
}

// Restore sidebar state on page load
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const mainContent = document.querySelector('.main-content');
    const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
    
    if (isCollapsed && sidebar) {
        sidebar.classList.add('collapsed');
        if (mainContent) {
            mainContent.classList.add('expanded');
        }
    }
});

// Toggle user menu dropdown
function toggleUserMenu() {
    const dropdown = document.getElementById('userMenuDropdown');
    if (dropdown) {
        dropdown.classList.toggle('show');
    }
}

// Close user menu when clicking outside
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('userMenuDropdown');
    const toggle = document.querySelector('.user-menu-toggle');
    
    if (dropdown && toggle && !dropdown.contains(event.target) && !toggle.contains(event.target)) {
        dropdown.classList.remove('show');
    }
});

// Modal management
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('show');
        document.body.style.overflow = '';
    }
    if (modalId === 'viewReservationModal' && window.reservationLockInterval) {
        clearInterval(window.reservationLockInterval);
        window.reservationLockInterval = null;
    }
    if (modalId === 'newReservationModal' && window.newResClockInterval) {
        clearInterval(window.newResClockInterval);
        window.newResClockInterval = null;
    }
}

// Close modal when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        closeModal(event.target.id);
    }
});

// Close modal on escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        const openModals = document.querySelectorAll('.modal.show');
        openModals.forEach(modal => {
            closeModal(modal.id);
        });
    }
});

// Form validation
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return false;

    const requiredFields = form.querySelectorAll('[required]');
    let isValid = true;

    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            isValid = false;
            field.classList.add('error');
            showFieldError(field, 'This field is required');
        } else {
            field.classList.remove('error');
            removeFieldError(field);
        }
    });

    return isValid;
}

function showFieldError(field, message) {
    const errorDiv = document.createElement('div');
    errorDiv.className = 'field-error';
    errorDiv.textContent = message;
    
    const existingError = field.parentElement.querySelector('.field-error');
    if (existingError) {
        existingError.remove();
    }
    
    field.parentElement.appendChild(errorDiv);
}

function removeFieldError(field) {
    const errorDiv = field.parentElement.querySelector('.field-error');
    if (errorDiv) {
        errorDiv.remove();
    }
}

// Toast notifications
function showToast(message, type = 'success') {
    const supportedTypes = ['success', 'error', 'warning', 'info'];
    const toastType = supportedTypes.includes(type) ? type : 'success';
    let container = document.querySelector('.fis-toast-container');

    if (!container) {
        container = document.createElement('div');
        container.className = 'fis-toast-container';
        container.setAttribute('aria-live', 'polite');
        container.setAttribute('aria-relevant', 'additions');
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `fis-toast fis-toast-${toastType}`;
    toast.setAttribute('role', toastType === 'error' ? 'alert' : 'status');

    const icon = document.createElement('span');
    icon.className = 'fis-toast-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = toastType === 'success' ? '\u2713' : (toastType === 'error' ? '!' : (toastType === 'warning' ? '\u26a0' : 'i'));

    const content = document.createElement('div');
    content.className = 'fis-toast-content';
    const title = document.createElement('strong');
    title.className = 'fis-toast-title';
    title.textContent = toastType.charAt(0).toUpperCase() + toastType.slice(1);
    const text = document.createElement('span');
    text.className = 'fis-toast-message';
    text.textContent = String(message ?? '');
    content.append(title, text);
    toast.append(icon, content);
    container.appendChild(toast);

    requestAnimationFrame(() => toast.classList.add('is-visible'));
    window.setTimeout(() => {
        toast.classList.remove('is-visible');
        window.setTimeout(() => {
            toast.remove();
            if (!container.childElementCount) container.remove();
        }, 220);
    }, 4200);
}

// Date picker initialization (basic)
function initDatePicker(inputId) {
    const input = document.getElementById(inputId);
    if (input) {
        input.type = 'date';
    }
}

// Time picker initialization (basic)
function initTimePicker(inputId) {
    const input = document.getElementById(inputId);
    if (input) {
        input.type = 'time';
    }
}

// AJAX helper
async function makeRequest(url, method = 'GET', data = null) {
    // Prefix relative URLs with server-provided base path so requests work
    // from pages that live in subdirectories.
    if (typeof window !== 'undefined' && window.BASE_PATH) {
        if (!url.startsWith('http') && !url.startsWith('/')) {
            url = window.BASE_PATH + url;
        }
    }
    const options = {
        method: method,
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        }
    };

    if (data) {
        if (method === 'GET') {
            url += '?' + new URLSearchParams(data);
        } else {
            options.body = new URLSearchParams(data);
        }
    }

    try {
        const response = await fetch(url, options);
        return await response.json();
    } catch (error) {
        console.error('Request failed:', error);
        showToast('Request failed. Please try again.', 'error');
        return { success: false, error: error.message };
    }
}

// Create reservation form handler
async function submitReservationForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return;

    if (!validateForm(formId)) {
        showToast('Please fill in all required fields', 'error');
        return;
    }

    const formData = new FormData(form);
    const data = Object.fromEntries(formData.entries());

    try {
        const response = await makeRequest('api/create_reservation.php', 'POST', data);
        
        if (response.success) {
            showToast('Reservation created successfully!', 'success');
            closeModal('newReservationModal');
            form.reset();
            
            // Reload page after short delay
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            showToast(response.message || 'Failed to create reservation', 'error');
        }
    } catch (error) {
        showToast('An error occurred. Please try again.', 'error');
    }
}

// Update reservation status
async function updateReservationStatus(id, status) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const data = {
        id: id,
        status: status,
        status_only: 'true',
        csrf_token: csrfToken
    };

    const response = await makeRequest('api/update_reservation.php', 'POST', data);

    if (response.success && response.pending_approval) {
        showToast(response.message || 'Submitted for Admin approval (30-minute lockout).', 'info');
        return;
    }

    if (response.success) {
        showToast('Status updated successfully!', 'success');
        setTimeout(() => {
            window.location.reload();
        }, 500);
    } else {
        showToast(response.message || 'Failed to update status', 'error');
    }
}

// Search with debounce
let searchTimeout;
function debounceSearch(callback, delay = 500) {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(callback, delay);
}

// Format currency
function formatCurrency(amount) {
    return '₱' + parseFloat(amount).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

// Format date
function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
}

// Format time
function formatTime(timeString) {
    const [hours, minutes] = timeString.split(':');
    const hour = parseInt(hours);
    const ampm = hour >= 12 ? 'PM' : 'AM';
    const hour12 = hour % 12 || 12;
    return `${hour12}:${minutes} ${ampm}`;
}

// Calendar navigation
function navigateCalendar(direction) {
    const currentMonth = document.getElementById('currentMonth');
    if (!currentMonth) return;

    const [monthName, year] = currentMonth.textContent.split(' ');
    const months = ['January', 'February', 'March', 'April', 'May', 'June', 
                   'July', 'August', 'September', 'October', 'November', 'December'];
    
    let monthIndex = months.indexOf(monthName);
    let yearNum = parseInt(year);

    if (direction === 'prev') {
        monthIndex--;
        if (monthIndex < 0) {
            monthIndex = 11;
            yearNum--;
        }
    } else {
        monthIndex++;
        if (monthIndex > 11) {
            monthIndex = 0;
            yearNum++;
        }
    }

    currentMonth.textContent = `${months[monthIndex]} ${yearNum}`;
    
    // Reload calendar data
    loadCalendarData(yearNum, monthIndex + 1);
}

// Load calendar data
async function loadCalendarData(year, month) {
    // This would be implemented to fetch and display reservation data for the calendar
    console.log(`Loading calendar for ${year}-${month}`);
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    // Initialize date and time pickers
    const datePickers = document.querySelectorAll('input[data-type="date"]');
    datePickers.forEach(picker => {
        picker.type = 'date';
    });

    const timePickers = document.querySelectorAll('input[data-type="time"]');
    timePickers.forEach(picker => {
        picker.type = 'time';
    });

    // Add event listeners for forms
    const forms = document.querySelectorAll('form[data-ajax="true"]');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            // Handle AJAX form submission
        });
    });
});

// Export functions for use in other scripts
window.FIS = {
    toggleSidebar,
    toggleUserMenu,
    openModal,
    closeModal,
    validateForm,
    showToast,
    makeRequest,
    submitReservationForm,
    updateReservationStatus,
    formatCurrency,
    formatDate,
    formatTime,
    navigateCalendar
};

// Open reservation details modal and load data
// ── Real-time 30-Minute Schedule Lockout (creation grace period + near-service window) ──
const RESERVATION_LOCKOUT_MINUTES = 30;

function computeReservationLock(data) {
    const now = Date.now();
    let msUntilCreationLock = Infinity;
    let msUntilServiceLock = Infinity;

    if (data.created_at) {
        const createdAt = new Date(data.created_at.replace(' ', 'T')).getTime();
        if (!isNaN(createdAt)) {
            msUntilCreationLock = (createdAt + RESERVATION_LOCKOUT_MINUTES * 60000) - now;
        }
    }
    if (data.reservation_date) {
        const timePart = data.reservation_time || '00:00:00';
        const scheduledAt = new Date((data.reservation_date + 'T' + timePart.slice(0, 8)).replace(' ', 'T')).getTime();
        if (!isNaN(scheduledAt)) {
            msUntilServiceLock = (scheduledAt - RESERVATION_LOCKOUT_MINUTES * 60000) - now;
        }
    }

    const msUntilLock = Math.min(msUntilCreationLock, msUntilServiceLock);
    return { locked: msUntilLock <= 0, msUntilLock: msUntilLock };
}

function formatCountdown(ms) {
    const totalSec = Math.max(0, Math.floor(ms / 1000));
    const m = Math.floor(totalSec / 60);
    const s = totalSec % 60;
    return m + ':' + String(s).padStart(2, '0');
}

function updateReservationLockUI() {
    const data = window.currentReservationData;
    if (!data) return;

    const modal = document.getElementById('viewReservationModal');
    const { locked: rawLocked, msUntilLock } = computeReservationLock(data);
    const locked = rawLocked && !window.IS_ADMIN;

    const editBtn = document.getElementById('rvEditBtn');
    const cancelBtn = document.getElementById('rvCancelBtn');
    if (editBtn) editBtn.textContent = locked ? 'Request to Edit' : 'Edit';
    if (cancelBtn) {
        const isFinal = data.status === 'cancelled' || data.status === 'completed';
        cancelBtn.style.display = isFinal ? 'none' : 'inline-block';
        cancelBtn.textContent = locked ? 'Request Cancellation' : 'Cancel Reservation';
    }

    if (modal) {
        const lockNotice = modal.querySelector('.rv-lock-notice');
        const graceNotice = modal.querySelector('.rv-grace-notice');
        const graceCountdown = modal.querySelector('.rv-grace-countdown');

        if (lockNotice) lockNotice.style.display = (rawLocked && !window.IS_ADMIN) ? 'block' : 'none';
        if (graceNotice) {
            const showGrace = !rawLocked && !window.IS_ADMIN && msUntilLock < Infinity;
            graceNotice.style.display = showGrace ? 'block' : 'none';
            if (showGrace && graceCountdown) graceCountdown.textContent = formatCountdown(msUntilLock);
        }
    }

    // Stop ticking once locked — nothing left to count down
    if (rawLocked && window.reservationLockInterval) {
        clearInterval(window.reservationLockInterval);
        window.reservationLockInterval = null;
    }
}

async function openReservationDetails(id) {
    if (!id) return;
    const url = `api/get_reservation.php?id=${encodeURIComponent(id)}`;
    const res = await makeRequest(url, 'GET');
    if (!res || !res.success) {
        showToast('Failed to load reservation details', 'error');
        return;
    }

    const data = res.data;
    // Populate modal fields (create elements if missing)
    let modal = document.getElementById('viewReservationModal');
    if (!modal) {
        console.error('viewReservationModal not found');
        return;
    }

    modal.querySelector('.rv-family').textContent = data.family_name || '';
    modal.querySelector('.rv-deceased').textContent = data.deceased_name || '';
    modal.querySelector('.rv-phone').textContent = data.phone_number || '';
    modal.querySelector('.rv-email').textContent = data.email || '';
    const pickupEl = modal.querySelector('.rv-pickup');
    if (pickupEl) pickupEl.textContent = data.pickup_location ? (data.pickup_location + ' — ' + (data.pickup_address || '')) : 'Not specified';
    modal.querySelector('.rv-service').textContent = data.service_name || '';
    modal.querySelector('.rv-status').textContent = data.status ? data.status.charAt(0).toUpperCase() + data.status.slice(1) : '';
    modal.querySelector('.rv-notes').textContent = data.additional_notes || '';
    const driverEl = modal.querySelector('.rv-driver');
    if (driverEl) driverEl.textContent = data.driver_name || 'Not assigned';
    const helperEl = modal.querySelector('.rv-helper');
    if (helperEl) helperEl.textContent = data.helper_name || 'Not assigned';

    // Format date/time
    if (data.reservation_date) {
        modal.querySelector('.rv-date').textContent = formatDate(data.reservation_date);
    }
    if (data.reservation_time) {
        modal.querySelector('.rv-time').textContent = formatTime(data.reservation_time);
    }

    // Store the full record for the Edit modal / Cancel action to reuse without refetching
    window.currentReservationData = data;

    // Real-time 30-Minute Schedule Lockout: re-evaluated client-side every
    // second so the Edit/Cancel buttons flip to "Request to..." live, without
    // needing to close and reopen the modal or refresh the page.
    if (window.reservationLockInterval) {
        clearInterval(window.reservationLockInterval);
        window.reservationLockInterval = null;
    }
    updateReservationLockUI();
    if (!window.IS_ADMIN) {
        window.reservationLockInterval = setInterval(updateReservationLockUI, 1000);
    }

    // Reservation activity log / change history
    const historyEl = modal.querySelector('.rv-history-list');
    if (historyEl) {
        if (data.history && data.history.length > 0) {
            historyEl.innerHTML = data.history.map(h => `
                <div class="rv-history-item">
                    <span class="rv-history-field">${escapeHtml(h.field_name)}</span>
                    changed from <em>${escapeHtml(h.old_value ?? '—')}</em> to <em>${escapeHtml(h.new_value ?? '—')}</em>
                    <div class="rv-history-meta">${escapeHtml(h.changed_by_name || 'System')} · ${timeAgo(h.created_at)}${h.change_note ? ' · ' + escapeHtml(h.change_note) : ''}</div>
                </div>
            `).join('');
        } else {
            historyEl.innerHTML = '<div class="rv-history-empty">No changes recorded yet.</div>';
        }
    }

    // Acknowledge new reservation alert on open (does not affect notification read-state)
    if (data.id && document.getElementById('notifBadge') && canEditNotifications('system')) {
        makeRequest('api/notifications.php', 'POST', {
            action: 'acknowledge_reservation',
            reservation_id: data.id,
            csrf_token: getCsrfToken()
        });
    }

    openModal('viewReservationModal');
}

window.openReservationDetails = openReservationDetails;

// ─────────────────────────────────────────────────────────────────────────
// Notification bell (New reservation alert / Admin-Controlled Notifications)
// ─────────────────────────────────────────────────────────────────────────
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

// User Permissions → Notifications → User / System → Edit (mark as read; acknowledge = system).
// kind: 'user' or 'system'. The API checks it again.
function canEditNotifications(kind) {
    if (typeof window.userCan !== 'function') return true;
    return window.userCan(kind === 'user' ? 'notifications_user' : 'notifications_system', 'edit');
}

function timeAgo(dateStr) {
    if (!dateStr) return '';
    const then = new Date(dateStr.replace(' ', 'T'));
    const diffSec = Math.floor((Date.now() - then.getTime()) / 1000);
    if (diffSec < 60) return 'Just now';
    if (diffSec < 3600) return Math.floor(diffSec / 60) + 'm ago';
    if (diffSec < 86400) return Math.floor(diffSec / 3600) + 'h ago';
    return Math.floor(diffSec / 86400) + 'd ago';
}

function toggleNotifDropdown() {
    const dd = document.getElementById('notifDropdown');
    const bell = document.getElementById('notifBellButton');
    if (!dd) return;
    const willShow = !dd.classList.contains('show');
    dd.classList.toggle('show', willShow);
    if (bell) bell.setAttribute('aria-expanded', willShow ? 'true' : 'false');
    if (willShow) loadNotifications();
}

document.addEventListener('click', function(e) {
    const wrap = document.querySelector('.notif-bell-wrap');
    const dd = document.getElementById('notifDropdown');
    if (dd && wrap && !wrap.contains(e.target)) {
        dd.classList.remove('show');
        const bell = document.getElementById('notifBellButton');
        if (bell) bell.setAttribute('aria-expanded', 'false');
    }
});

let notificationLoadInFlight = false;
let lastUnreadNotificationCount = null;

async function loadNotifications() {
    if (!document.getElementById('notifBadge')) return;
    if (notificationLoadInFlight) return;
    notificationLoadInFlight = true;

    try {
        const basePath = window.BASE_PATH || '';
        const limit = notificationsShowAll ? 100 : 15;
        const response = await fetch(`${basePath}api/notifications.php?limit=${limit}&_=${Date.now()}`, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'application/json' }
        });
        if (!response.ok) return;
        const res = await response.json();
        if (!res || !res.success) return;

        const unreadCount = Number(res.unread_count || 0);
        const badge = document.getElementById('notifBadge');
        const bell = document.getElementById('notifBellButton');
        if (badge) {
            if (unreadCount > 0) {
                badge.style.display = 'flex';
                badge.textContent = unreadCount > 9 ? '9+' : unreadCount;
            } else {
                badge.style.display = 'none';
            }
        }
        if (bell) {
            // The badge is a dot; the count lives in the tooltip and accessible name.
            const bellLabel = unreadCount > 0 ? `Notifications (${unreadCount} unread)` : 'Notifications';
            bell.setAttribute('aria-label', bellLabel);
            bell.title = bellLabel;
            bell.classList.toggle('has-unread', unreadCount > 0);
            if (lastUnreadNotificationCount !== null && unreadCount > lastUnreadNotificationCount) {
                bell.classList.remove('has-new-notification');
                void bell.offsetWidth;
                bell.classList.add('has-new-notification');
            }
        }
        lastUnreadNotificationCount = unreadCount;

        notificationCache = Array.isArray(res.notifications) ? res.notifications : [];
        notificationUnreadTotal = unreadCount;
        renderNotificationList();
    } catch (error) {
        console.warn('Notification refresh failed:', error);
    } finally {
        notificationLoadInFlight = false;
    }
}

// User = sent to this staff member (approvals, results); System = broadcast activity.
let notificationCache = [];
let notificationUnreadTotal = 0;
let notificationTab = 'all';
let notificationsShowAll = false;
let notificationRenderSignature = '';

function notificationCategory(n) {
    return n.target_staff_id ? 'user' : 'system';
}

function notificationIcon(type) {
    const t = String(type || '').toLowerCase();
    const icons = {
        calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
        card: '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        box: '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
        doc: '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
        check: '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/>'
    };
    let key = 'edit';
    if (t.includes('reservation')) key = 'calendar';
    else if (t.includes('schedule') || t.includes('chapel')) key = 'clock';
    else if (t.includes('billing') || t.includes('payment')) key = 'card';
    else if (t.includes('inventory') || t.includes('stock') || t.includes('equipment')) key = 'box';
    else if (t.includes('registry') || t.includes('deceased')) key = 'doc';
    else if (t.includes('approval')) key = 'check';
    return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${icons[key]}</svg>`;
}

function notificationTimeShort(dateStr) {
    if (!dateStr) return '';
    const then = new Date(String(dateStr).replace(' ', 'T'));
    const diffSec = Math.max(0, Math.floor((Date.now() - then.getTime()) / 1000));
    if (diffSec < 60) return 'Just now';
    if (diffSec < 3600) return Math.floor(diffSec / 60) + 'm ago';
    if (diffSec < 86400) return Math.floor(diffSec / 3600) + 'h ago';
    const days = Math.floor(diffSec / 86400);
    return days === 1 ? 'Yesterday' : days + 'd ago';
}

// Icon tint: read → muted, schedule → gold, everything new/created → powder green.
function notificationIconVariant(n, unread) {
    if (!unread) return 'is-read';
    return /schedule|chapel/i.test(String(n.type || '')) ? 'is-schedule' : 'is-new';
}

function renderNotificationList(force) {
    const list = document.getElementById('notifList');
    if (!list) return;
    const isUnread = n => parseInt(n.read_state, 10) === 0;
    const counts = { all: notificationUnreadTotal, user: 0, system: 0 };
    notificationCache.forEach(n => { if (isUnread(n)) counts[notificationCategory(n)]++; });
    ['all', 'user', 'system'].forEach(tab => {
        const el = document.getElementById('notifCount' + tab.charAt(0).toUpperCase() + tab.slice(1));
        if (el) {
            el.textContent = counts[tab] > 99 ? '99+' : String(counts[tab]);
            el.classList.toggle('is-zero', counts[tab] === 0);
        }
    });
    document.querySelectorAll('[data-notif-tab]').forEach(tab => {
        const selected = tab.dataset.notifTab === notificationTab;
        tab.setAttribute('aria-selected', selected ? 'true' : 'false');
        tab.tabIndex = selected ? 0 : -1;
    });
    const viewAll = document.getElementById('notifViewAllBtn');
    if (viewAll) viewAll.textContent = notificationsShowAll ? 'Show recent' : 'View all';

    const items = notificationCache.filter(n => notificationTab === 'all' || notificationCategory(n) === notificationTab);
    // Polling runs every few seconds; skip re-rendering when nothing changed so focus is kept.
    const signature = notificationTab + '|' + items.map(n => `${n.id}:${n.read_state}`).join(',') + '|' + Math.floor(Date.now() / 60000);
    if (!force && signature === notificationRenderSignature) return;
    notificationRenderSignature = signature;

    if (!items.length) {
        list.innerHTML = '<div class="notif-empty">You\'re all caught up</div>';
        return;
    }
    list.innerHTML = items.map(n => {
        const unread = isUnread(n);
        const id = Number(n.id);
        const type = escapeHtml(n.type);
        const reservationId = Number(n.reservation_id || 0);
        return `
            <div class="notif-item ${unread ? 'unread' : ''}">
                <button type="button" class="notif-item-main" onclick="handleNotificationClick(${id}, '${type}', ${reservationId}, '${notificationCategory(n)}')">
                    <span class="notif-item-icon ${notificationIconVariant(n, unread)}">${notificationIcon(n.type)}</span>
                    <span class="notif-item-body">
                        <span class="notif-item-head">
                            <span class="notif-item-title">${escapeHtml(n.title)}${unread ? '<span class="notif-unread-dot" aria-hidden="true"></span><span class="ui-visually-hidden">(unread)</span>' : ''}</span>
                            <span class="notif-item-time">${notificationTimeShort(n.created_at)}</span>
                        </span>
                        <span class="notif-item-msg">${escapeHtml(n.message || '')}</span>
                    </span>
                </button>
                ${unread && canEditNotifications(notificationCategory(n)) ? `<button type="button" class="notif-item-check" onclick="markNotificationRead(${id})" aria-label="Mark as read" title="Mark as read">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                </button>` : ''}
            </div>`;
    }).join('');
}

function setNotificationTab(tab) {
    notificationTab = tab;
    renderNotificationList(true);
}

function refreshNotifications(button) {
    if (button) {
        button.classList.remove('is-spinning');
        void button.offsetWidth;
        button.classList.add('is-spinning');
    }
    loadNotifications();
}

function toggleAllNotifications() {
    notificationsShowAll = !notificationsShowAll;
    loadNotifications();
}

document.addEventListener('click', function (event) {
    const tab = event.target.closest && event.target.closest('[data-notif-tab]');
    if (tab) setNotificationTab(tab.dataset.notifTab);
});
document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        const dropdown = document.getElementById('notifDropdown');
        if (dropdown && dropdown.classList.contains('show')) {
            dropdown.classList.remove('show');
            const bell = document.getElementById('notifBellButton');
            if (bell) {
                bell.setAttribute('aria-expanded', 'false');
                bell.focus();
            }
            return;
        }
    }
    const tab = event.target.closest && event.target.closest('[data-notif-tab]');
    if (!tab || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    const tabs = Array.from(document.querySelectorAll('[data-notif-tab]'));
    const step = event.key === 'ArrowRight' ? 1 : tabs.length - 1;
    const next = tabs[(tabs.indexOf(tab) + step) % tabs.length];
    setNotificationTab(next.dataset.notifTab);
    next.focus();
});

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : str;
    return div.innerHTML;
}

async function markNotificationRead(id) {
    await makeRequest('api/notifications.php', 'POST', {
        action: 'mark_read',
        id: id,
        csrf_token: getCsrfToken()
    });
    loadNotifications();
}

async function handleNotificationClick(id, type, reservationId, kind) {
    if (canEditNotifications(kind)) await markNotificationRead(id); // view-only: just open the page

    const basePath = window.BASE_PATH || '';
    let destination = basePath + 'pages/reservations.php';
    if (type === 'schedule' || type === 'schedule_change_request') {
        destination = basePath + 'pages/scheduling.php';
    } else if (type === 'billing' || type === 'payment') {
        destination = basePath + 'pages/billing.php';
    } else if (type === 'inventory' || type === 'stock') {
        destination = basePath + 'pages/inventory.php';
    } else if (type === 'registry' || type === 'deceased_registry') {
        destination = basePath + 'pages/deceased_registry.php';
    }

    if (reservationId && (type === 'reservation' || type === 'reservation_change_request' || type === 'schedule' || type === 'schedule_change_request')) {
        destination += '?reservation_id=' + encodeURIComponent(reservationId);
    }
    window.location.href = destination;
}

async function markAllNotificationsRead() {
    await makeRequest('api/notifications.php', 'POST', {
        action: 'mark_all_read',
        csrf_token: getCsrfToken()
    });
    loadNotifications();
}

// Poll without caching so new notifications reach staff without a page refresh.
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('notifBadge')) {
        loadNotifications();
        setInterval(loadNotifications, 5000);
    }
});

window.addEventListener('focus', loadNotifications); // loadNotifications() returns early without the bell
document.addEventListener('visibilitychange', function() {
    if (!document.hidden) loadNotifications();
});
