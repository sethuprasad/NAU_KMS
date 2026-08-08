<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

Auth::require(['system_admin', 'key_admin']);

$pageTitle  = 'Returns';
$activePage = 'returns';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Returns</div>
      <div class="page-subtitle" id="returnsSubtitle">Keys currently checked out, awaiting return.</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-arrow-return-left"></i></div> Outstanding Keys <span id="returnsCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search key, holder…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterStatus" style="width:auto;" onchange="loadReturns()">
          <option value="">Active + Overdue</option>
          <option value="active">Active only</option>
          <option value="overdue">Overdue only</option>
        </select>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead>
          <tr><th>Key</th><th>Holder</th><th>Issued</th><th>Due Date</th><th>Status</th><th>Action</th></tr>
        </thead>
        <tbody id="returnsTableBody">
          <tr><td colspan="6" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="card-footer" style="display:flex;align-items:center;justify-content:space-between;">
      <span id="paginationInfo" style="font-size:.8rem;color:var(--text-secondary);"></span>
      <div id="paginationControls" style="display:flex;gap:6px;"></div>
    </div>
  </div>
</main>

<div id="returnModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:480px;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 style="font-size:1.1rem;">Process Return</h3>
      <button onclick="closeReturnModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <?= Csrf::field() ?>
    <input type="hidden" id="rAssignmentId">
    <div class="form-group"><label class="form-label">Condition at Return</label>
      <select class="form-control" id="rCondition"><option value="good">Good</option><option value="fair">Fair</option><option value="worn">Worn</option></select></div>
    <div class="form-group"><label class="form-label">Return Notes</label><textarea class="form-control" id="rNotes" rows="2"></textarea></div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px;">
      <button class="btn btn-ghost" onclick="closeReturnModal()">Cancel</button>
      <button class="btn btn-primary" onclick="submitReturn()"><i class="bi bi-check-lg"></i> Confirm Return</button>
    </div>
  </div>
</div>

<?php
$inlineScript = <<<'JS'
let currentPage = 1;
let debounceTimer;

function debounceLoad() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => loadReturns(1), 350);
}

async function loadReturns(page = 1) {
  currentPage = page;
  const statusFilter = document.getElementById('filterStatus').value;
  const params = new URLSearchParams({
    page, per_page: 25,
    search: document.getElementById('searchInput').value,
    status: statusFilter || 'active',
  });
  const tbody = document.getElementById('returnsTableBody');
  tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';

  try {
    const res = await API.get(APP_URL + '/api/assignments/index.php?' + params.toString());
    let rows = res.data;
    if (!statusFilter) {
      // "Active + Overdue" default view — active already includes overdue rows server-side.
    } else if (statusFilter === 'overdue') {
      rows = rows.filter(a => a.is_overdue);
    }
    document.getElementById('returnsCount').textContent = `(${rows.length})`;

    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><i class="bi bi-check-circle empty-state-icon"></i><div class="empty-state-title">Nothing outstanding</div><div class="empty-state-text">All keys are accounted for.</div></div></td></tr>';
    } else {
      tbody.innerHTML = rows.map(rowHtml).join('');
    }
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function rowHtml(a) {
  const badgeClass = a.is_overdue ? 'badge-danger' : 'badge-info';
  const label = a.is_overdue ? `Overdue (${a.days_overdue}d)` : 'Active';
  return `<tr>
    <td><strong>${esc(a.key_number)}</strong></td>
    <td>${esc(a.holder_name)}<br><span style="color:var(--text-muted);font-size:.75rem;">${esc(a.holder_nau_id)}</span></td>
    <td>${esc((a.issued_at || '').substring(0, 10))}</td>
    <td>${esc(a.due_date || '—')}</td>
    <td><span class="badge ${badgeClass}">${label}</span></td>
    <td><button class="btn btn-primary btn-sm" onclick="openReturnModal('${a.id}')"><i class="bi bi-arrow-return-left"></i> Return</button></td>
  </tr>`;
}

function renderPagination(meta) {
  document.getElementById('paginationInfo').textContent =
    `Showing ${(meta.page - 1) * meta.per_page + 1}-${Math.min(meta.page * meta.per_page, meta.total)} of ${meta.total}`;
  document.getElementById('paginationControls').innerHTML =
    `<button class="btn btn-ghost btn-sm" ${meta.page <= 1 ? 'disabled' : ''} onclick="loadReturns(${meta.page - 1})"><i class="bi bi-chevron-left"></i></button>
     <button class="btn btn-ghost btn-sm" ${meta.page >= meta.total_pages ? 'disabled' : ''} onclick="loadReturns(${meta.page + 1})"><i class="bi bi-chevron-right"></i></button>`;
}

function openReturnModal(id) {
  document.getElementById('rAssignmentId').value = id;
  document.getElementById('rNotes').value = '';
  document.getElementById('returnModal').style.display = 'flex';
}
function closeReturnModal() { document.getElementById('returnModal').style.display = 'none'; }

async function submitReturn() {
  const id = document.getElementById('rAssignmentId').value;
  try {
    await API.post(APP_URL + '/api/assignments/return.php', {
      assignment_id: id,
      condition_in: document.getElementById('rCondition').value,
      return_notes: document.getElementById('rNotes').value.trim() || null,
    });
    showToast('Return processed. Key is available again.', 'success');
    closeReturnModal();
    loadReturns(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

document.addEventListener('DOMContentLoaded', () => loadReturns(1));
JS;

require_once __DIR__ . '/../partials/footer.php';
