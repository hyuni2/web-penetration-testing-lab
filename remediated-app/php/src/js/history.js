/* ══════════════════════════════
   NEOBANK — js/history.js
══════════════════════════════ */

let txFilter = 'all';

async function loadHistory(filter = txFilter) {
    txFilter = filter;
    const res = await API.history(filter);
    if (!res || !res.ok) { showToast(res?.error || '오류', 'error'); return; }
    const myAcc = currentUser.account_no;
    document.getElementById('txTableBody').innerHTML = res.transactions.map(t => {
        const isIn = t.to_account === myAcc;
        return `
        <tr>
            <td>${t.created_at?.slice(0,10)}</td>
            <td>${t.to_name || '-'}</td>
            <td><b>${isIn ? t.from_account : t.to_account}</b></td>
            <td style="font-size:12px;color:var(--muted);font-style:italic">${t.memo || '-'}</td>
            <td><span class="tx-tag ${isIn ? 'tag-deposit' : 'tag-payment'}">${isIn ? '입금' : '출금'}</span></td>
            <td style="text-align:right" class="tx-amount ${isIn ? 'in' : 'out'}">
                ${isIn ? '+' : '-'} ${fmtMoney(t.amount)}
            </td>
            <td style="text-align:right;font-family:'DM Mono',monospace;font-size:13px;color:var(--muted)">
                ${t.balance_after !== undefined ? fmtMoney(t.balance_after) : '-'}
            </td>
        </tr>`;
    }).join('') || '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:24px">거래 내역이 없습니다.</td></tr>';

    // 🚨 [보안 취약점 고의 생성] innerHTML로 삽입된 스크립트를 강제로 실행시킵니다.
    document.getElementById('txTableBody').querySelectorAll('script').forEach(oldScript => {
        const newScript = document.createElement('script');
        Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
        newScript.appendChild(document.createTextNode(oldScript.innerHTML));
        oldScript.parentNode.replaceChild(newScript, oldScript);
    });
}

function filterTx(btn, f) {
    document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    loadHistory(f);
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    requireLogin(user => {
        initNav('history');
        loadHistory();
    });
});