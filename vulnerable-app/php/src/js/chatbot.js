/* ══════════════════════════════
   NEOBANK — js/chatbot.js
══════════════════════════════ */

function initChat() {
    document.getElementById('chatMessages').innerHTML = '';
    appendMsg('bot', '안녕하세요! NeoBank 챗봇입니다. 무엇이든 물어보세요 😊');
}

function appendMsg(who, text) {
    const msgs = document.getElementById('chatMessages');
    const d  = document.createElement('div'); d.className = `msg ${who}`;
    const av = document.createElement('div'); av.className = 'msg-avatar';
    av.textContent = who === 'bot' ? 'N' : (currentUser?.username[0].toUpperCase() || 'U');
    const b  = document.createElement('div'); b.className = 'msg-bubble';
    b.textContent = text;
    if (who === 'bot') { d.appendChild(av); d.appendChild(b); }
    else               { d.appendChild(b);  d.appendChild(av); }
    msgs.appendChild(d);
    msgs.scrollTop = msgs.scrollHeight;
}

function sendChat() {
    const inp  = document.getElementById('chatInput');
    const text = inp.value.trim();
    if (!text) return;
    inp.value = '';
    appendMsg('user', text);
    const msgs = document.getElementById('chatMessages');
    const dot  = document.createElement('div');
    dot.className = 'msg bot';
    dot.innerHTML = `<div class="msg-avatar">N</div><div class="msg-bubble"><span class="typing-dots"><span></span><span></span><span></span></span></div>`;
    msgs.appendChild(dot);
    msgs.scrollTop = msgs.scrollHeight;
    fetch('/api/chat.php', {
        method:  'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body:    'q=' + encodeURIComponent(text)
    })
    .then(res => res.text())
    .then(data => { msgs.removeChild(dot); appendMsg('bot', data || '응답이 비어있습니다'); })
    .catch(() => { msgs.removeChild(dot); appendMsg('bot', '서버 오류가 발생했습니다.'); });
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    requireLogin(user => {
        initNav('chatbot');
        initChat();
        document.getElementById('chatInput')?.addEventListener('keydown', e => {
            if (e.key === 'Enter') sendChat();
        });
    });
});