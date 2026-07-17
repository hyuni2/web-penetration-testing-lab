/* ══════════════════════════════
   NEOBANK — js/transfer.js
══════════════════════════════ */

async function loadTransfer() {
    const fromAccEl = document.getElementById('txFromAcc');
    if (fromAccEl && currentUser) {
        fromAccEl.innerHTML = `<option>${currentUser.account_no} (${fmtMoney(currentUser.balance)})</option>`;
    }

    // 최근 송금한 계좌 동적 로드
    const res = await API.history('out', 1);
    if (!res || !res.ok) return;

    const seen = new Set();
    const recent = [];
    for (const t of res.transactions) {
        if (!seen.has(t.to_account)) {
            seen.add(t.to_account);
            recent.push(t);
            if (recent.length >= 3) break;
        }
    }

    const recentCards = document.querySelectorAll('#transferPage .card');
    const lastCard = recentCards[recentCards.length - 1];
    const innerDiv = lastCard?.querySelector('div[style*="margin-top"]');
    if (!innerDiv) return;

    if (recent.length === 0) {
        innerDiv.innerHTML = `<div style="text-align:center;color:var(--muted);font-size:13px;padding:16px">최근 송금 내역이 없습니다.</div>`;
        return;
    }

    innerDiv.innerHTML = recent.map(t => `
        <div class="tx-item" style="cursor:pointer" onclick="fillTransfer('NeoBank','${t.to_account}','${t.to_name || '-'}')">
            <div class="tx-icon">👤</div>
            <div class="tx-info">
                <div class="tx-name">${t.to_name || '-'}</div>
                <div class="tx-date">NeoBank · ${t.to_account}</div>
            </div>
            <span style="font-size:12px;color:var(--accent)">선택 ▶</span>
        </div>
    `).join('');
}

function updateSummary() {
    const bankEl = document.getElementById('txBank');
    const accEl  = document.getElementById('txToAcc');
    const nameEl = document.getElementById('txToName');
    const amtEl  = document.getElementById('txAmount');
    const memoEl = document.getElementById('txMemo');

    if (!bankEl || !accEl || !nameEl || !amtEl || !memoEl) return;

    document.getElementById('sumBank').textContent = bankEl.value || '-';
    document.getElementById('sumAcc').textContent  = accEl.value || '-';
    document.getElementById('sumName').textContent = nameEl.value || '-';
    document.getElementById('sumAmt').textContent  = fmtMoney(parseInt(amtEl.value) || 0);
    document.getElementById('sumMemo').textContent = memoEl.value || '없음';
}

async function doTransfer() {
    const amountVal = parseInt(document.getElementById('txAmount').value) || 0;
    const currentBalance = Number(currentUser.balance);

    // ──────────────────────────────────────────────────────────
    // [보안 검증 1] 웹 브라우저상의 잔액 부족 차단 (상식적인 로직)
    // ──────────────────────────────────────────────────────────
    if (amountVal > currentBalance) {
        alert(`잔액이 부족하여 송금할 수 없습니다.\n\n현재 잔액: ${fmtMoney(currentBalance)}\n송금 금액: ${fmtMoney(amountVal)}`);
        return; // 서버 API 호출을 원천 차단
    }

    if (amountVal <= 0) {
        showToast('송금 금액은 1원 이상이어야 합니다.', 'error');
        return;
    }

    const body = {
        to_account: document.getElementById('txToAcc').value.trim(),
        to_name:    document.getElementById('txToName').value.trim(),
        amount:     amountVal,
        memo:       document.getElementById('txMemo').value.trim(),
        bank:       document.getElementById('txBank').value,
    };

    if (!body.to_account || !body.to_name || !body.amount) {
        showToast('수취 계좌, 이름, 금액을 입력하세요.', 'error'); 
        return;
    }

    // 모든 검증을 통과했을 때만 서버 API 호출
    const res = await API.transfer(body);
    
    if (!res || !res.ok) { 
        showToast(res?.error || '송금 처리 중 오류가 발생했습니다.', 'error'); 
        return; 
    }

    currentUser.balance = res.new_balance;
    ['txToAcc','txToName','txAmount','txMemo'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    updateSummary();
    loadTransfer();
    showToast('✅ ' + res.message);
}

function fillTransfer(bank, acc, name) {
    document.getElementById('txBank').value   = bank;
    document.getElementById('txToAcc').value  = acc;
    document.getElementById('txToName').value = name;
    updateSummary();
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    requireLogin(user => {
        initNav('transfer');
        loadTransfer();

        const urlParams = new URLSearchParams(window.location.search);
        const autoName = urlParams.get('to_name');
        if (autoName) {
            const nameInput = document.getElementById('txToName');
            if (nameInput) {
                nameInput.value = autoName;
                updateSummary();
            }
        }
    });
});
