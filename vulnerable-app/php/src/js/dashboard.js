/* ══════════════════════════════
   NEOBANK — js/dashboard.js
══════════════════════════════ */

async function renderDashboard(user) {
    document.getElementById('dashName').textContent    = user.username;
    document.getElementById('dashAccNum').textContent  = user.account_no || '-';
    document.getElementById('dashBalance').textContent = fmtMoney(user.balance);
    document.getElementById('dashAccName').textContent = user.username + ' 예금주';
    await loadRecentTx();
}

async function loadRecentTx() {
    const res = await API.history('all', 1);
    if (!res || !res.ok) return;
    const list  = res.transactions.slice(0, 5);
    const myAcc = currentUser.account_no;
    const icons = { '급여':'💼','스타벅스':'☕','이마트':'🛒','Netflix':'🎬','쿠팡':'📦' };

    const inc = res.transactions.filter(t => t.to_account === myAcc).reduce((a,t) => a + parseFloat(t.amount), 0);
    const exp = res.transactions.filter(t => t.from_account === myAcc).reduce((a,t) => a + parseFloat(t.amount), 0);
    document.getElementById('dashIncome').textContent  = fmtMoney(inc);
    document.getElementById('dashExpense').textContent = fmtMoney(exp);

    document.getElementById('recentTx').innerHTML = list.map(t => {
        const isIn = t.to_account === myAcc;
        const name = isIn ? t.from_account : t.to_account;
        return `
        <div class="tx-item">
            <div class="tx-icon">${icons[name] || (isIn ? '📥' : '📤')}</div>
            <div class="tx-info">
                <div class="tx-name">${isIn ? t.from_account : t.to_account}</div>
                <div class="tx-date">${t.created_at?.slice(0,10)}</div>
                ${t.memo ? `<div class="tx-memo">${t.memo}</div>` : ''}
            </div>
            <div class="tx-amount ${isIn ? 'in' : 'out'}">
                ${isIn ? '+' : '-'} ${fmtMoney(t.amount)}
            </div>
        </div>`;
    }).join('') || '<div style="color:var(--muted);font-size:13px;padding:12px 0">거래 내역이 없습니다.</div>';
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    requireLogin(user => {
        initNav('dashboard');
        renderDashboard(user);
    });
});