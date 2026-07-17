/* ══════════════════════════════
   NEOBANK — js/admin.js
   관리자 공통: API 헬퍼, 테마, 네비, 토스트, 페이지네이션
══════════════════════════════ */

let adminUser = null;

// ── API ───────────────────────────────────
async function api(url, options = {}) {
    try {
        const res = await fetch(url, {
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include', ...options
        });
        return await res.json();
    } catch(e) { return { ok: false, error: '서버 오류' }; }
}

// ── HELPERS ───────────────────────────────
function fmtMoney(n) { return '₩' + Number(n).toLocaleString('ko-KR'); }
function fmtDate(s)  { return s ? s.slice(0,16).replace('T',' ') : '-'; }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

// ── TOAST ─────────────────────────────────
function toast(msg, type='success') {
    const t = document.getElementById('toast');
    if (!t) return;
    t.textContent = msg;
    t.style.borderColor = type === 'error' ? 'var(--accent)' : 'var(--accent3)';
    t.style.color       = type === 'error' ? 'var(--accent)'  : 'var(--accent3)';
    t.classList.add('show');
    setTimeout(() => t.classList.remove('show'), 3000);
}

// ── THEME ─────────────────────────────────
function applyTheme(t) {
    document.documentElement.setAttribute('data-theme', t);
    localStorage.setItem('nb_theme', t);
    document.querySelectorAll('.theme-icon').forEach(el => el.textContent = t === 'dark' ? '🌙' : '☀️');
}
function toggleTheme() {
    applyTheme(localStorage.getItem('nb_theme') === 'light' ? 'dark' : 'light');
}

// ── LOGOUT ────────────────────────────────
async function doLogout() {
    await fetch('/api/auth.php?action=logout', { method:'POST', credentials:'include' });
    location.href = '/index.html';
}

// ── PAGINATION ────────────────────────────
function renderPagination(elId, total, perPage, current, loadFn) {
    const pages = Math.ceil(total / perPage);
    if (pages <= 1) { document.getElementById(elId).innerHTML = ''; return; }
    let html = '';
    for (let i = 1; i <= pages; i++) {
        html += `<div class="page-btn ${i===current?'active':''}" onclick="${loadFn.name}(${i})">${i}</div>`;
    }
    document.getElementById(elId).innerHTML = html;
}

// ── NAV 초기화 ────────────────────────────
function initAdminNav(active) {
    document.getElementById('navAdminName').textContent = adminUser.username;
    document.getElementById('navAvatar').textContent    = adminUser.username[0].toUpperCase();
    document.querySelectorAll('.sidebar-menu a').forEach(a => a.classList.remove('active'));
    const el = document.getElementById('menu-' + active);
    if (el) el.classList.add('active');
}

// ── 인증 체크 ─────────────────────────────
async function requireAdmin(onSuccess) {
    applyTheme(localStorage.getItem('nb_theme') || 'dark');
    const res = await api('/api/auth.php?action=me');
    if (!res.ok || res.user.role !== 'admin') {
        location.href = '/index.html'; return;
    }
    adminUser = res.user;
    onSuccess(adminUser);
}