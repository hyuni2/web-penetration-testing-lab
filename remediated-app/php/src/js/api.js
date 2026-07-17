/* ══════════════════════════════
   NEOBANK — js/api.js
   공통: API 래퍼, 세션 타이머, 헬퍼, 테마
══════════════════════════════ */

// ── SESSION TIMER ──────────────────────────
const SESSION_SEC = 600;
let timerSeconds  = SESSION_SEC;
let timerInterval = null;

function startSessionTimer() {
    timerSeconds = SESSION_SEC;
    clearInterval(timerInterval);
    updateTimerDisplay();
    timerInterval = setInterval(() => {
        timerSeconds--;
        updateTimerDisplay();
        const el = document.getElementById('sessionTimer');
        if (timerSeconds <= 60 && el) {
            el.style.color       = 'var(--accent3)';
            el.style.background  = 'rgba(255,107,107,0.08)';
            el.style.borderColor = 'rgba(255,107,107,0.2)';
        }
        if (timerSeconds === 30) showToast('⚠️ 세션이 30초 후 만료됩니다.', 'error');
        if (timerSeconds <= 0) {
            clearInterval(timerInterval);
            alert('세션이 만료되었습니다. 다시 로그인해주세요.');
            doLogout();
        }
    }, 1000);
}

function updateTimerDisplay() {
    const m  = String(Math.floor(timerSeconds / 60)).padStart(2, '0');
    const s  = String(timerSeconds % 60).padStart(2, '0');
    const el = document.getElementById('timerDisplay');
    if (el) el.textContent = `${m}:${s}`;
}

function resetTimer() {
    timerSeconds = SESSION_SEC;
    const el = document.getElementById('sessionTimer');
    if (el) {
        el.style.color       = 'var(--accent)';
        el.style.background  = 'rgba(79,255,176,0.08)';
        el.style.borderColor = 'rgba(79,255,176,0.2)';
    }
}

// ── API ───────────────────────────────────
const API = {
    async call(url, options = {}) {
        try {
            const res  = await fetch(url, {
                headers:     { 'Content-Type': 'application/json' },
                credentials: 'include',
                ...options,
            });
            const data = await res.json();

            const skip = ['action=login', 'action=logout', 'action=me', 'action=register', 'action=reset_password'];
            if (res.status === 401 && !skip.some(s => url.includes(s))) {
                clearInterval(timerInterval);
                alert('세션이 만료되었습니다. 다시 로그인해주세요.');
                location.href = '/index.html';
                return;
            }

            if (timerInterval) resetTimer();
            return data;
        } catch (e) {
            return { ok: false, error: null, networkError: true };
        }
    },

    login:          (username, password) =>
        API.call('/api/auth.php?action=login',           { method:'POST', body: JSON.stringify({username, password}) }),
    register:       (body) =>
        API.call('/api/auth.php?action=register',        { method:'POST', body: JSON.stringify(body) }),
    logout:         () =>
        API.call('/api/auth.php?action=logout',          { method:'POST' }),
    me:             () =>
        API.call('/api/auth.php?action=me'),
    verifyPassword: (password) =>
        API.call('/api/auth.php?action=verify_password', { method:'POST', body: JSON.stringify({password}) }),
    openAccount:    () =>
        API.call('/api/account.php', { method: 'POST' }),
    resetPassword:  (body) =>
        API.call('/api/auth.php?action=reset_password',  { method:'POST', body: JSON.stringify(body) }),

    account:     () =>
        API.call('/api/account.php'),
    transfer:    (body) =>
        API.call('/api/transfer.php',  { method:'POST', body: JSON.stringify(body) }),
    history:     (filter = 'all', page = 1) =>
        API.call(`/api/history.php?filter=${filter}&page=${page}`),
    boardList:   (page = 1) =>
        API.call(`/api/board.php?page=${page}`),
    boardDetail: (id) =>
        API.call(`/api/board.php?id=${id}`),
    boardWrite:  (formData) =>
        fetch('/api/board.php', {
            method: 'POST',
            credentials: 'include',
            body: formData,
        }).then(r => r.json()).catch(() => ({ ok: false, error: null, networkError: true })),
};

// ── STATE ─────────────────────────────────
let currentUser = null;

// ── HELPERS ───────────────────────────────
function fmtMoney(n) { return '₩' + Number(n).toLocaleString('ko-KR'); }
function fmtAcc(s)   { return String(s).replace(/(\d{4})-(\d{4})/, '$1 - $2'); }

// ── TOAST ─────────────────────────────────
function showToast(msg, type = 'success') {
    const t = document.getElementById('toast');
    if (!t) return;
    t.textContent       = msg;
    t.style.borderColor = type === 'error' ? 'var(--accent3)' : 'var(--accent)';
    t.style.color       = type === 'error' ? 'var(--accent3)' : 'var(--accent)';
    t.classList.add('show');
    setTimeout(() => t.classList.remove('show'), 3000);
}

// ── THEME ─────────────────────────────────
function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('nb_theme', theme);
    document.querySelectorAll('.theme-icon').forEach(el => el.textContent = theme === 'dark' ? '🌙' : '☀️');
}
function toggleTheme() {
    applyTheme(localStorage.getItem('nb_theme') === 'light' ? 'dark' : 'light');
}

// ── LOGOUT ────────────────────────────────
async function doLogout() {
    clearInterval(timerInterval);
    await API.logout();
    currentUser = null;
    location.href = '/index.html';
}

// ── THEME INIT ────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    applyTheme(localStorage.getItem('nb_theme') || 'dark');
});