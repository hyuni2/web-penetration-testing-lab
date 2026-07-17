/* ══════════════════════════════
   NEOBANK — js/app.js
   공통 앱 레이아웃: 네비, 세션 복구, 인증 체크
══════════════════════════════ */

// ── NAV 초기화 ────────────────────────────
function initNav(activeMenu) {
    const initial = currentUser.username[0].toUpperCase();
    const navAvatar = document.getElementById('navAvatar');
    const navName   = document.getElementById('navName');
    if (navAvatar) navAvatar.textContent = initial;
    if (navName)   navName.textContent   = currentUser.username;

    // 활성 메뉴 표시
    document.querySelectorAll('.sidebar-menu a').forEach(a => a.classList.remove('active'));
    const activeEl = document.getElementById('menu-' + activeMenu);
    if (activeEl) activeEl.classList.add('active');
}

// ── 인증 필수 페이지 진입 시 ───────────────
// 각 페이지 DOMContentLoaded에서 requireLogin() 호출
async function requireLogin(onSuccess) {
    const res = await API.me();
    if (!res || !res.ok) {
        location.href = '/index.html';
        return;
    }
    currentUser = res.user;
    onSuccess(currentUser);
    startSessionTimer();
}

// ── 마이페이지 본인확인 모달 ──────────────
function gotoMypage() {
    document.getElementById('verifyPw').value = '';
    document.getElementById('verifyError').style.display = 'none';
    document.getElementById('verifyModal').classList.add('show');
}
function closeVerifyModal() {
    document.getElementById('verifyModal').classList.remove('show');
}
async function doVerifyPassword() {
    const password = document.getElementById('verifyPw').value;
    const errEl    = document.getElementById('verifyError');
    errEl.style.display = 'none';
    if (!password) { errEl.style.display = ''; errEl.textContent = '비밀번호를 입력하세요.'; return; }
    const res = await API.verifyPassword(password);
    if (!res || !res.ok) { errEl.style.display = ''; errEl.textContent = res?.error || '오류 발생'; return; }
    closeVerifyModal();
    location.href = '/mypage.html';
}