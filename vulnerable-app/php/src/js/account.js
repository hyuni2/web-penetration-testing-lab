/* ══════════════════════════════
   NEOBANK — js/account.js
══════════════════════════════ */

async function loadAccount() {
    const res = await API.account();
    if (!res || !res.ok) { showToast(res?.error || '오류', 'error'); return; }
    const { account, stats } = res;
    document.getElementById('accNum1').textContent     = account.account_number;
    document.getElementById('accBal1').textContent     = fmtMoney(account.balance);
    document.getElementById('accName1').textContent    = currentUser.username;
    document.getElementById('accTotalIn').textContent  = fmtMoney(stats.total_in);
    document.getElementById('accTotalOut').textContent = fmtMoney(stats.total_out);
    document.getElementById('accTxCount').textContent  = stats.tx_count + '건';
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    requireLogin(user => {
        initNav('account');
        loadAccount();
    });
});