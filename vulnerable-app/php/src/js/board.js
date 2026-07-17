/* ══════════════════════════════
   NEOBANK — js/board.js
══════════════════════════════ */

async function loadBoard(page = 1) {
    const res = await API.boardList(page);
    if (!res || !res.ok) { showToast(res?.error || '오류', 'error'); return; }
    document.getElementById('postCount').textContent = res.pagination.total;
    document.getElementById('postList').innerHTML = res.posts.map((p, i) => `
        <div class="post-item" onclick="viewPost(${p.id})">
            <span class="post-num">${String(res.pagination.total - i).padStart(3,'0')}</span>
            <span class="post-title">${p.title}</span>
            <span class="post-author">${p.username || '-'}</span>
            <span class="post-date">${p.created_at?.slice(0,10)}</span>
            <span class="post-badge closed">등록됨</span>
        </div>
    `).join('') || '<div style="color:var(--muted);font-size:13px;padding:20px 0">문의 내역이 없습니다.</div>';
}

async function viewPost(id) {
    const res = await API.boardDetail(id);
    if (!res || !res.ok) { showToast(res?.error || '오류', 'error'); return; }
    const p = res.post;
    document.getElementById('viewTitle').innerHTML    = p.title;
    document.getElementById('viewMeta').innerHTML     = `${p.username} · ${p.created_at?.slice(0,10)}`;
    document.getElementById('viewContent').innerHTML  = p.content;
    document.getElementById('viewAnswer').style.display = 'none';

    const fileArea = document.getElementById('viewFile');
    if (fileArea) {
        if (p.file_path) {
            const ext = p.file_path.split('.').pop().toLowerCase();
            const isImage = ['jpg','jpeg','png','gif','webp'].includes(ext);

            let html = '';
            if (isImage) {
                html += `<img src="/${p.file_path}" style="max-width:100%;margin-top:10px;border-radius:8px;display:block;margin-bottom:10px;">`;
            }
            html += `<a href="/api/download.php?file=${p.file_path}" target="_blank" class="btn-primary" style="display:inline-block;width:auto;padding:8px 16px;text-decoration:none;font-size:13px;">💾 첨부파일 다운로드</a>`;

            fileArea.innerHTML = html;
        } else {
            fileArea.innerHTML = '';
        }
    }

    document.getElementById('viewModal').classList.add('show');
}

function openPostModal()  { document.getElementById('postModal').classList.add('show'); }
function closePostModal() { document.getElementById('postModal').classList.remove('show'); }

async function submitPost() {
    const title   = document.getElementById('postTitle').value.trim();
    const content = document.getElementById('postContent').value.trim();
    const fileEl  = document.getElementById('postFile');
    if (!title || !content) { showToast('제목과 내용을 입력하세요.', 'error'); return; }

    const formData = new FormData();
    formData.append('title', title);
    formData.append('content', content);
    if (fileEl?.files[0]) formData.append('file', fileEl.files[0]);

    const res = await API.boardWrite(formData);
    if (!res || !res.ok) { showToast(res?.error || '오류', 'error'); return; }
    closePostModal();
    document.getElementById('postTitle').value   = '';
    document.getElementById('postContent').value = '';
    if (fileEl) fileEl.value = '';
    showToast('✅ 문의가 등록되었습니다.');
    loadBoard();
}

// ── INIT ──────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    requireLogin(user => {
        initNav('board');
        loadBoard();
    });
});
