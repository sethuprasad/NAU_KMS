<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

Auth::require(['supervisor']);

$pageTitle  = 'My Approvals';
$activePage = 'my-approvals';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">My Approvals</div>
      <div class="page-subtitle" id="subTitle">Requests waiting on your approval</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><div class="card-title"><div class="card-title-icon"><i class="bi bi-person-check-fill"></i></div> Pending Your Approval</div></div>
    <div id="approvalList" style="padding:20px;">
      <p style="color:var(--text-muted);">Loading…</p>
    </div>
  </div>
</main>

<div id="commentModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:480px;box-shadow:var(--shadow-lg);">
    <h3 id="commentModalTitle" style="font-size:1.1rem;margin-bottom:14px;">Comment</h3>
    <div class="form-group"><textarea class="form-control" id="commentModalText" rows="4" placeholder="Comments"></textarea></div>
    <div style="display:flex;gap:10px;justify-content:flex-end;">
      <button class="btn btn-ghost" onclick="closeCommentModal()">Cancel</button>
      <button class="btn btn-primary" id="commentModalConfirm">Confirm</button>
    </div>
  </div>
</div>

<?php
$inlineScript = <<<'JS'
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

async function loadQueue() {
  const list = document.getElementById('approvalList');
  try {
    const res = await API.get(APP_URL + '/api/requests/index.php?per_page=50');
    const rows = res.data.filter(r => ['pending_supervisor', 'more_info_requested'].includes(r.status));
    document.getElementById('subTitle').textContent = `${rows.length} request(s) waiting on your approval`;
    if (!rows.length) {
      list.innerHTML = '<div class="empty-state"><i class="bi bi-check2-circle empty-state-icon"></i><div class="empty-state-title">Nothing pending — you\'re all caught up</div></div>';
      return;
    }
    list.innerHTML = rows.map(r => `
      <div class="approval-item">
        <div class="approval-meta">
          <div class="approval-req-num">${esc(r.request_number)} — ${esc(r.request_type)}</div>
          <div class="approval-desc">${esc(r.requester_name)} (${esc(r.requester_department || '—')})</div>
          <div class="approval-sub">${esc(r.reason || '')}</div>
        </div>
        <div class="approval-actions">
          <button class="btn btn-success btn-sm" onclick="decide('${r.id}','approve')"><i class="bi bi-check-lg"></i> Approve</button>
          <button class="btn btn-danger btn-sm" onclick="openCommentModal('${r.id}','reject')"><i class="bi bi-x-lg"></i> Reject</button>
          <button class="btn btn-ghost btn-sm" onclick="openCommentModal('${r.id}','more_info')"><i class="bi bi-question-circle"></i> More Info</button>
        </div>
      </div>`).join('');
  } catch (e) {
    list.innerHTML = `<p style="color:var(--status-danger);">${e.message}</p>`;
  }
}

let modalReqId = null, modalAction = null;
function openCommentModal(reqId, action) {
  modalReqId = reqId; modalAction = action;
  document.getElementById('commentModalTitle').textContent = action === 'reject' ? 'Reject Request' : 'Request More Information';
  document.getElementById('commentModalText').value = '';
  document.getElementById('commentModal').style.display = 'flex';
}
function closeCommentModal() { document.getElementById('commentModal').style.display = 'none'; }
document.getElementById('commentModalConfirm').addEventListener('click', () => {
  const comments = document.getElementById('commentModalText').value.trim();
  if (modalAction === 'reject' && !comments) { showToast('A reason is required to reject', 'warning'); return; }
  decide(modalReqId, modalAction, comments);
  closeCommentModal();
});

async function decide(requestId, action, comments = '') {
  try {
    await API.post(APP_URL + '/api/requests/supervisor-action.php', { request_id: requestId, action, comments });
    showToast('Decision recorded', 'success');
    loadQueue();
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

loadQueue();
JS;
require_once __DIR__ . '/../partials/footer.php';
