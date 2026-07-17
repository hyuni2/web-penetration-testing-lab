/* ══════════════════════════════
   NEOBANK — js/mypage.js
══════════════════════════════ */

function renderMypage(user) {
    const initial = user.username[0].toUpperCase();
    document.getElementById('profileAvatar').textContent = initial;
    document.getElementById('profileName').textContent   = user.username;
    document.getElementById('profileId').textContent     = `@${user.username} · NeoBank 회원`;
    document.getElementById('profileGrid').innerHTML = `
        <div class="info-item"><div class="info-label">아이디</div><div class="info-value">${user.username}</div></div>
        <div class="info-item"><div class="info-label">이메일</div><div class="info-value">${user.email || '-'}</div></div>
        <div class="info-item"><div class="info-label">전화번호</div><div class="info-value">${user.phone || '-'}</div></div>
        <div class="info-item">
            <div class="info-label">계좌번호</div>
            <div class="info-value" style="font-family:'DM Mono',monospace">${user.account_no || '-'}</div>
        </div>
        <div class="info-item">
            <div class="info-label">잔액</div>
            <div class="info-value" style="color:var(--accent)">${fmtMoney(user.balance)}</div>
        </div>
        <div class="info-item">
            <div class="info-label">가입일</div>
            <div class="info-value">${user.joined?.slice(0,10) || '-'}</div>
        </div>
        <div class="info-item" style="grid-column:1/-1">
            <div class="info-label">주소</div>
            <div class="info-value">
                ${user.postcode ? `[${user.postcode}] ` : ''}${user.address || '-'}
                ${user.address_detail ? ` ${user.address_detail}` : ''}
            </div>
        </div>
    `;
}

async function testWebhook() {
    const url = document.getElementById('webhookUrl').value;
    const statusDiv = document.getElementById('webhookStatus');
    const btn = document.getElementById('btnTestWebhook');
    
    if (!url) {
        showToast('Webhook URL을 입력해주세요.', 'error');
        return;
    }

    btn.disabled = true;
    btn.textContent = '테스트 중...';
    statusDiv.style.display = 'block';
    statusDiv.style.background = 'rgba(255, 255, 255, 0.05)';
    statusDiv.style.borderColor = 'rgba(255, 255, 255, 0.1)';
    statusDiv.style.color = 'var(--muted)';
    statusDiv.innerHTML = `[${new Date().toLocaleTimeString()}] Pinging ${url}...<br><span class="spinner" style="display:inline-block; margin-top:8px;">⏳</span> 연결을 시도하고 있습니다.`;

    try {
        const res = await fetch('/api/auth.php?action=test_webhook', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ webhook_url: url })
        });
        const data = await res.json();
        
        btn.disabled = false;
        btn.textContent = '연결 테스트';

        if (data.ok) {
            statusDiv.style.background = 'rgba(79, 255, 176, 0.05)';
            statusDiv.style.borderColor = 'rgba(79, 255, 176, 0.2)';
            statusDiv.style.color = 'var(--accent)';
            let debugStr = '';
            if (data.debug_info) {
               debugStr = `<br><br><span style="color:var(--muted)">HTTP Status:</span> ${data.debug_info.http_code}<br><span style="color:var(--muted)">Response:</span><br><pre id="ssrfr" style="background:rgba(0,0,0,0.3); padding:10px; border-radius:4px; margin-top:5px; color:#fff; overflow:auto; white-space:pre-wrap; word-break:break-all; min-height:40px;"></pre>`;
            }
            statusDiv.innerHTML = `[${new Date().toLocaleTimeString()}] 🟢 테스트 성공<br>${data.message}${debugStr}`;
            if (data.debug_info && data.debug_info.response) {
                document.getElementById('ssrfr').textContent = data.debug_info.response;
            }
        } else {
            statusDiv.style.background = 'rgba(255, 85, 85, 0.05)';
            statusDiv.style.borderColor = 'rgba(255, 85, 85, 0.2)';
            statusDiv.style.color = '#ff5555';
            statusDiv.innerHTML = `[${new Date().toLocaleTimeString()}] 🔴 연결 실패<br>${data.error}`;
        }
    } catch (e) {
        btn.disabled = false;
        btn.textContent = '연결 테스트';
        statusDiv.style.background = 'rgba(255, 85, 85, 0.05)';
        statusDiv.style.borderColor = 'rgba(255, 85, 85, 0.2)';
        statusDiv.style.color = '#ff5555';
        statusDiv.innerHTML = `[${new Date().toLocaleTimeString()}] 🔴 통신 오류<br>서버와 통신할 수 없습니다.`;
    }
}

function saveWebhook() {
    const url = document.getElementById('webhookUrl').value;
    if (!url) {
        showToast('Webhook URL을 입력해주세요.', 'error');
        return;
    }
    // 프론트엔드 모의 저장
    showToast('Webhook이 저장되었습니다. (테스트용)', 'success');
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    requireLogin(user => {
        initNav('mypage');
        renderMypage(user);
    });
});