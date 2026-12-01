// AI assistant chat widget. Mounted by includes/footer.php when the assistant is on.
(function () {
    const root = document.getElementById('fisAssistant');
    if (!root) return;

    const STORAGE_PREFIX = 'fisAssistantChat:';
    const storageKey = STORAGE_PREFIX + root.dataset.chatKey;
    const HISTORY_SENT = 10;
    const CHIPS = ['Available packages', 'Who has a balance?', 'Schedule this week', 'Equipment still out'];

    // Drop chats from earlier logins in this tab.
    try {
        Object.keys(sessionStorage)
            .filter(k => k.startsWith(STORAGE_PREFIX) && k !== storageKey)
            .forEach(k => sessionStorage.removeItem(k));
    } catch (e) { /* storage blocked: chat just won't persist */ }

    let history = [];
    try { history = JSON.parse(sessionStorage.getItem(storageKey) || '[]'); } catch (e) { history = []; }
    let busy = false;

    root.innerHTML = `
        <button type="button" class="fa-launcher" aria-label="Open assistant" aria-expanded="false" aria-controls="faPanel">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/>
            </svg>
        </button>
        <section class="fa-panel" id="faPanel" role="dialog" aria-label="Assistant" hidden>
            <header class="fa-header">
                <div>
                    <h2 class="fa-title">Assistant</h2>
                    <p class="fa-sub">View-only · English, Tagalog, Bisaya</p>
                </div>
                <button type="button" class="fa-icon-btn fa-clear" title="Clear chat" aria-label="Clear chat">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>
                </button>
                <button type="button" class="fa-icon-btn fa-close" aria-label="Close assistant">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </header>
            <div class="fa-messages" aria-live="polite"></div>
            <div class="fa-chips"></div>
            <form class="fa-form">
                <input type="text" class="fa-input" maxlength="1000" placeholder="Ask about packages, chapels, balances…" aria-label="Message" autocomplete="off">
                <button type="submit" class="fa-send" aria-label="Send">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
            </form>
        </section>`;

    const launcher = root.querySelector('.fa-launcher');
    const panel = root.querySelector('.fa-panel');
    const list = root.querySelector('.fa-messages');
    const chips = root.querySelector('.fa-chips');
    const form = root.querySelector('.fa-form');
    const input = root.querySelector('.fa-input');

    CHIPS.forEach(text => {
        const chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'fa-chip';
        chip.textContent = text;
        chip.addEventListener('click', () => send(text));
        chips.appendChild(chip);
    });

    function escapeHtml(s) {
        return s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    // Escaped text with line breaks and "-"/"•"/"*" bullets only; no other markup survives.
    function renderText(text) {
        let html = '', inList = false;
        escapeHtml(text).split('\n').forEach(line => {
            const bullet = line.match(/^\s*[-•*]\s+(.*)$/);
            if (bullet) {
                if (!inList) { html += '<ul>'; inList = true; }
                html += '<li>' + bullet[1] + '</li>';
                return;
            }
            if (inList) { html += '</ul>'; inList = false; }
            html += line.trim() === '' ? '<br>' : line + '<br>';
        });
        if (inList) html += '</ul>';
        return html.replace(/(<br>)+$/, '');
    }

    function addBubble(role, text, isError) {
        const div = document.createElement('div');
        div.className = 'fa-msg fa-' + role + (isError ? ' fa-error' : '');
        div.innerHTML = renderText(text);
        list.appendChild(div);
        list.scrollTop = list.scrollHeight;
        return div;
    }

    function save() {
        try { sessionStorage.setItem(storageKey, JSON.stringify(history.slice(-40))); } catch (e) { /* ignore */ }
    }

    function renderAll() {
        list.innerHTML = '';
        if (!history.length) addBubble('assistant', 'Hello! I can look up packages, chapels, balances, schedules, equipment and deceased records. What do you need?');
        history.forEach(m => addBubble(m.role, m.content));
        chips.hidden = history.length > 0;
    }

    function setOpen(open) {
        panel.hidden = !open;
        root.classList.toggle('is-open', open);
        launcher.setAttribute('aria-expanded', String(open));
        document.documentElement.classList.toggle('fa-lock', open && window.matchMedia('(max-width: 640px)').matches);
        if (open) { list.scrollTop = list.scrollHeight; input.focus(); }
    }

    async function send(text) {
        text = text.trim();
        if (!text || busy) return;
        busy = true;
        chips.hidden = true;
        const prior = history.slice(-HISTORY_SENT);
        history.push({ role: 'user', content: text });
        save();
        addBubble('user', text);
        input.value = '';

        const loading = document.createElement('div');
        loading.className = 'fa-msg fa-assistant fa-loading';
        loading.setAttribute('aria-label', 'Assistant is typing');
        loading.innerHTML = '<span></span><span></span><span></span>';
        list.appendChild(loading);
        list.scrollTop = list.scrollHeight;

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]');
            const res = await fetch(root.dataset.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf ? csrf.content : '' },
                body: JSON.stringify({ message: text, history: prior }),
            });
            const data = await res.json().catch(() => ({}));
            loading.remove();
            if (res.ok && data.reply) {
                history.push({ role: 'assistant', content: data.reply });
                save();
                addBubble('assistant', data.reply);
            } else {
                addBubble('assistant', data.error || 'Sorry, something went wrong. Please try again.', true);
            }
        } catch (e) {
            loading.remove();
            addBubble('assistant', 'Network problem. Please check your connection and try again.', true);
        } finally {
            busy = false;
            input.focus();
        }
    }

    launcher.addEventListener('click', () => setOpen(panel.hidden));
    root.querySelector('.fa-close').addEventListener('click', () => { setOpen(false); launcher.focus(); });
    root.querySelector('.fa-clear').addEventListener('click', () => { history = []; save(); renderAll(); });
    form.addEventListener('submit', e => { e.preventDefault(); send(input.value); });
    panel.addEventListener('keydown', e => { if (e.key === 'Escape') { setOpen(false); launcher.focus(); } });

    // Clear the chat when logging out.
    document.addEventListener('click', e => {
        const link = e.target.closest && e.target.closest('a[href*="logout.php"]');
        if (link) { try { sessionStorage.removeItem(storageKey); } catch (err) { /* ignore */ } }
    });

    renderAll();
})();
