/* ══════════════════════════════
   NEOBANK — js/auth.js
   로그인 / 회원가입 / 계좌 개설 / 비밀번호 찾기
══════════════════════════════ */

// ── 화면 전환 헬퍼 ──────────────────────────
const BOXES = ['loginBox', 'registerBox', 'findPwBox', 'openAccountBox'];

function showOnly(id) {
    BOXES.forEach(b => {
        document.getElementById(b).style.display = (b === id) ? '' : 'none';
    });
}

function showRegister()      { showOnly('registerBox'); }
function showLogin()         { showOnly('loginBox'); }
function showFindPassword()  { showOnly('findPwBox'); clearFindPwForm(); }

function showOpenAccount(userId) {
    showOnly('openAccountBox');
    const preview = '1000-' + String(userId).padStart(4, '0');
    document.getElementById('previewAccNo').textContent = preview;
}

// 비밀번호 찾기 폼 초기화
function clearFindPwForm() {
    ['fpId', 'fpEmail', 'fpNewPw', 'fpNewPwConfirm'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    const errEl = document.getElementById('findPwError');
    if (errEl) errEl.style.display = 'none';
}

// 카카오 우편번호 검색
function searchAddress() {
    new daum.Postcode({
        oncomplete: function(data) {
            const addr = data.roadAddress || data.jibunAddress;
            document.getElementById('regPostcode').value = data.zonecode;
            document.getElementById('regAddress').value  = addr;
            document.getElementById('regAddressDetail').focus();
        }
    }).open();
}

// ── 로그인 ──────────────────────────────────
async function doLogin() {
    const username = document.getElementById('loginId').value.trim();
    const password = document.getElementById('loginPw').value;
    const errEl    = document.getElementById('loginError');
    errEl.style.display = 'none';

    const res = await API.login(username, password);
    if (!res || !res.ok) { errEl.style.display = ''; errEl.textContent = res?.error || '오류 발생'; return; }
    currentUser = res.user;
    await new Promise(resolve => setTimeout(resolve, 300));
    location.href = '/dashboard.html';
}

// ── 회원가입 ────────────────────────────────
async function doRegister() {
    const body = {
        username:       document.getElementById('regId').value.trim(),
        password:       document.getElementById('regPw').value,
        email:          document.getElementById('regEmail').value.trim(),
        phone:          document.getElementById('regPhone').value.trim(),
        postcode:       document.getElementById('regPostcode').value.trim(),
        address:        document.getElementById('regAddress').value.trim(),
        address_detail: document.getElementById('regAddressDetail').value.trim(),
    };
    const errEl = document.getElementById('regError');
    errEl.style.display = 'none';

    if (!body.username || !body.password || !body.email) {
        errEl.style.display = ''; errEl.textContent = '모든 항목을 입력해주세요.'; return;
    }
    if (!body.postcode || !body.address) {
        errEl.style.display = ''; errEl.textContent = '주소를 검색해서 입력해주세요.'; return;
    }

    const res = await API.register(body);
    console.log('res:', JSON.stringify(res));
    if (!res || !res.ok) {
        if (!res || res.error === 'REDIRECT_ERROR') {
            location.href = '/error.html';
            return;
        }
        errEl.style.display = ''; errEl.textContent = res.error; return;
    }

    const loginRes = await API.login(body.username, body.password);
    if (!loginRes || !loginRes.ok) { showToast('가입 완료! 로그인해주세요.'); showLogin(); return; }
    currentUser = loginRes.user;
    showToast('✅ 회원가입 완료!');
    showOpenAccount(currentUser.id);
}

// ── 계좌 개설 ───────────────────────────────
async function doOpenAccount() {
    const errEl = document.getElementById('openAccountError');
    errEl.style.display = 'none';
    const res = await API.openAccount();
    if (!res || !res.ok) {
        errEl.style.display = ''; errEl.textContent = res?.error || '오류 발생'; return;
    }
    showToast('✅ 계좌가 개설되었습니다!');
    location.href = '/dashboard.html';
}

// ── 비밀번호 재설정 ─────────────────────────
async function doResetPassword() {
    const username  = document.getElementById('fpId').value.trim();
    const email     = document.getElementById('fpEmail').value.trim();
    const newPw     = document.getElementById('fpNewPw').value;
    const newPwConf = document.getElementById('fpNewPwConfirm').value;
    const errEl     = document.getElementById('findPwError');
    errEl.style.display = 'none';

    if (!username || !email || !newPw || !newPwConf) {
        errEl.style.display = ''; errEl.textContent = '모든 항목을 입력해주세요.'; return;
    }
    if (newPw !== newPwConf) {
        errEl.style.display = ''; errEl.textContent = '새 비밀번호가 일치하지 않습니다.'; return;
    }
    if (newPw.length < 6) {
        errEl.style.display = ''; errEl.textContent = '비밀번호는 6자 이상이어야 합니다.'; return;
    }

    const res = await API.resetPassword({ username, email, new_password: newPw });
    if (!res || !res.ok) {
        errEl.style.display = ''; errEl.textContent = res?.error || '오류 발생'; return;
    }

    showToast('✅ 비밀번호가 변경되었습니다! 새 비밀번호로 로그인해주세요.');
    clearFindPwForm();
    showLogin();
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', async () => {
    document.getElementById('loginPw')?.addEventListener('keydown', e => {
        if (e.key === 'Enter') doLogin();
    });
    document.getElementById('fpNewPwConfirm')?.addEventListener('keydown', e => {
        if (e.key === 'Enter') doResetPassword();
    });

    const res = await API.me();
    if (res && res.ok) {
        location.href = '/dashboard.html';
    }
});