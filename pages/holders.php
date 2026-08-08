<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

Auth::require(['system_admin', 'key_admin']);

$pageTitle   = 'Key Holders';
$activePage  = 'holders';
$currentRole = Auth::user()['role'] ?? '';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Key Holders</div>
      <div class="page-subtitle" id="holdersSubtitle">Loading directory…</div>
    </div>
    <button class="btn btn-primary btn-sm" onclick="openAddHolderModal()">
      <i class="bi bi-plus-lg"></i> Add Key Holder
    </button>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-person-badge-fill"></i></div> Directory <span id="holderCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search name, NAU ID, email…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterClassification" style="width:auto;" onchange="loadHolders()">
          <option value="">All Types</option>
          <option value="student">Student</option>
          <option value="faculty">Faculty</option>
          <option value="staff">Staff</option>
        </select>
        <label style="display:flex;align-items:center;gap:6px;font-size:.8rem;color:var(--text-secondary);white-space:nowrap;">
          <input type="checkbox" id="filterArchived" onchange="loadHolders()"> Show Archived
        </label>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead>
          <tr><th>Name</th><th>NAU ID</th><th>Email</th><th>Department</th><th>Type</th><th>Active Keys</th><th>Actions</th></tr>
        </thead>
        <tbody id="holderTableBody">
          <tr><td colspan="7" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="card-footer" style="display:flex;align-items:center;justify-content:space-between;">
      <span id="paginationInfo" style="font-size:.8rem;color:var(--text-secondary);"></span>
      <div id="paginationControls" style="display:flex;gap:6px;"></div>
    </div>
  </div>
</main>

<!-- Assignment History Modal -->
<div id="historyModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:680px;max-height:80vh;overflow-y:auto;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 id="historyModalTitle" style="font-size:1.1rem;">Assignment History</h3>
      <button onclick="closeHistoryModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <div id="historyModalBody"></div>
  </div>
</div>

<div id="holderModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:520px;max-height:90vh;overflow-y:auto;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 id="modalTitle" style="font-size:1.1rem;">Add Key Holder</h3>
      <button onclick="closeHolderModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <?= Csrf::field() ?>
    <input type="hidden" id="holderId">
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">NAU ID <span class="required">*</span></label>
        <input class="form-control" type="text" id="fNauId">
      </div>
      <div class="form-group">
        <label class="form-label">Classification <span class="required">*</span></label>
        <select class="form-control" id="fClassification">
          <option value="student">Student</option>
          <option value="faculty">Faculty</option>
          <option value="staff">Staff</option>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Full Name <span class="required">*</span></label>
      <input class="form-control" type="text" id="fName">
    </div>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Email</label>
        <input class="form-control" type="email" id="fEmail">
      </div>
      <div class="form-group">
        <label class="form-label">Phone</label>
        <input class="form-control" type="text" id="fPhone">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Department</label>
      <input class="form-control" type="text" id="fDepartment">
    </div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px;">
      <button class="btn btn-ghost" onclick="closeHolderModal()">Cancel</button>
      <button class="btn btn-primary" onclick="saveHolder()"><i class="bi bi-check-lg"></i> Save</button>
    </div>
  </div>
</div>

<?php
?>
<script>const CURRENT_USER_ROLE = <?= json_encode($currentRole) ?>;</script>
<?php
$inlineScript = <<<'JS'
let currentPage = 1;
let debounceTimer;

function debounceLoad() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => loadHolders(1), 350);
}

async function loadHolders(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    page, per_page: 25,
    search: document.getElementById('searchInput').value,
    classification: document.getElementById('filterClassification').value,
    include_archived: document.getElementById('filterArchived').checked ? '1' : '0',
  });
  const tbody = document.getElementById('holderTableBody');
  tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';

  try {
    const res = await API.get(APP_URL + '/api/holders/index.php?' + params.toString());
    document.getElementById('holdersSubtitle').textContent = `${res.meta.total} key holder(s)`;
    document.getElementById('holderCount').textContent = `(${res.meta.total})`;

    if (!res.data.length) {
      tbody.innerHTML = '<tr><td colspan="7"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No key holders found</div></div></td></tr>';
    } else {
      tbody.innerHTML = res.data.map(rowHtml).join('');
    }
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function rowHtml(h) {
  const archived = !!h.is_archived;
  const historyBtn = `<button class="btn btn-ghost btn-sm btn-icon" onclick="viewHolderHistory('${h.id}','${escAttr(h.name)}')" title="Assignment History"><i class="bi bi-clock-history"></i></button>`;
  const actions = (archived
    ? (CURRENT_USER_ROLE === 'system_admin'
        ? `<button class="btn btn-ghost btn-sm btn-icon" onclick="restoreHolder('${h.id}','${escAttr(h.name)}')" title="Restore"><i class="bi bi-arrow-counterclockwise"></i></button>`
        : `<span style="color:var(--text-muted);font-size:.75rem;">Archived</span>`)
    : `<button class="btn btn-ghost btn-sm btn-icon" onclick='editHolder(${JSON.stringify(h)})' title="Edit"><i class="bi bi-pencil"></i></button>
       <button class="btn btn-ghost btn-sm btn-icon" onclick="archiveHolder('${h.id}','${escAttr(h.name)}')" title="Archive"><i class="bi bi-archive"></i></button>`) + historyBtn;
  return `<tr${archived ? ' style="opacity:.6;"' : ''}>
    <td><strong>${esc(h.name)}</strong>${archived ? ' <span class="badge badge-inactive">Archived</span>' : ''}</td>
    <td>${esc(h.nau_id)}</td>
    <td>${esc(h.email || '—')}</td>
    <td>${esc(h.department || '—')}</td>
    <td><span class="badge badge-info">${esc(h.classification)}</span></td>
    <td>${h.active_key_count ?? 0}</td>
    <td>${actions}</td>
  </tr>`;
}

async function viewHolderHistory(id, name) {
  const modal = document.getElementById('historyModal');
  document.getElementById('historyModalTitle').textContent = `Assignment History — ${name}`;
  document.getElementById('historyModalBody').innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:20px;">Loading…</p>';
  modal.style.display = 'flex';
  try {
    const res = await API.get(APP_URL + `/api/assignments/index.php?key_holder_id=${id}&per_page=100`);
    renderHistory(res.data);
  } catch (e) {
    document.getElementById('historyModalBody').innerHTML = `<p style="color:var(--status-danger);">${esc(e.message)}</p>`;
  }
}

function renderHistory(rows) {
  const badgeClass = { active: 'badge-info', overdue: 'badge-danger', returned: 'badge-active', lost: 'badge-warning', damaged: 'badge-purple' };
  const body = document.getElementById('historyModalBody');
  if (!rows.length) {
    body.innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:20px;">No assignment history yet.</p>';
    return;
  }
  body.innerHTML = `<table class="data-table"><thead><tr><th>Key</th><th>Type</th><th>Status</th><th>Issued</th><th>Due</th><th>Returned</th></tr></thead><tbody>
    ${rows.map(a => {
      const status = a.is_overdue ? 'overdue' : a.status;
      return `<tr>
        <td>${esc(a.key_number)}</td>
        <td>${esc(a.assignment_type)}</td>
        <td><span class="badge ${badgeClass[status] || 'badge-inactive'}">${esc(status)}</span></td>
        <td>${esc((a.issued_at || '').substring(0, 10))}</td>
        <td>${esc(a.due_date || '—')}</td>
        <td>${esc((a.returned_at || '').substring(0, 10) || '—')}</td>
      </tr>`;
    }).join('')}
  </tbody></table>`;
}

function closeHistoryModal() { document.getElementById('historyModal').style.display = 'none'; }

function renderPagination(meta) {
  document.getElementById('paginationInfo').textContent =
    `Showing ${(meta.page - 1) * meta.per_page + 1}-${Math.min(meta.page * meta.per_page, meta.total)} of ${meta.total}`;
  document.getElementById('paginationControls').innerHTML =
    `<button class="btn btn-ghost btn-sm" ${meta.page <= 1 ? 'disabled' : ''} onclick="loadHolders(${meta.page - 1})"><i class="bi bi-chevron-left"></i></button>
     <button class="btn btn-ghost btn-sm" ${meta.page >= meta.total_pages ? 'disabled' : ''} onclick="loadHolders(${meta.page + 1})"><i class="bi bi-chevron-right"></i></button>`;
}

function openAddHolderModal() {
  document.getElementById('modalTitle').textContent = 'Add Key Holder';
  document.getElementById('holderId').value = '';
  ['fNauId', 'fName', 'fEmail', 'fPhone', 'fDepartment'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('holderModal').style.display = 'flex';
}

function editHolder(h) {
  document.getElementById('modalTitle').textContent = 'Edit Key Holder';
  document.getElementById('holderId').value = h.id;
  document.getElementById('fNauId').value = h.nau_id || '';
  document.getElementById('fClassification').value = h.classification || 'student';
  document.getElementById('fName').value = h.name || '';
  document.getElementById('fEmail').value = h.email || '';
  document.getElementById('fPhone').value = h.phone || '';
  document.getElementById('fDepartment').value = h.department || '';
  document.getElementById('holderModal').style.display = 'flex';
}

function closeHolderModal() {
  document.getElementById('holderModal').style.display = 'none';
}

async function saveHolder() {
  const id = document.getElementById('holderId').value;
  const payload = {
    nau_id: document.getElementById('fNauId').value.trim(),
    classification: document.getElementById('fClassification').value,
    name: document.getElementById('fName').value.trim(),
    email: document.getElementById('fEmail').value.trim() || null,
    phone: document.getElementById('fPhone').value.trim() || null,
    department: document.getElementById('fDepartment').value.trim() || null,
  };
  try {
    if (id) {
      await API.put(APP_URL + `/api/holders/detail.php?id=${id}`, payload);
      showToast('Key holder updated', 'success');
    } else {
      await API.post(APP_URL + '/api/holders/index.php', payload);
      showToast('Key holder added', 'success');
    }
    closeHolderModal();
    loadHolders(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function archiveHolder(id, name) {
  if (!confirm(`Archive key holder ${name}?`)) return;
  try {
    await API.delete(APP_URL + `/api/holders/detail.php?id=${id}`);
    showToast('Key holder archived', 'success');
    loadHolders(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function restoreHolder(id, name) {
  if (!confirm(`Restore key holder ${name}?`)) return;
  try {
    await API.post(APP_URL + '/api/archive/restore.php', { entity: 'holders', id });
    showToast('Key holder restored', 'success');
    loadHolders(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }
function escAttr(s) { return (s ?? '').replace(/'/g, "\\'"); }

document.addEventListener('DOMContentLoaded', () => {
  const search = new URLSearchParams(window.location.search).get('search');
  if (search) document.getElementById('searchInput').value = search;
  loadHolders(1);
});
JS;

require_once __DIR__ . '/../partials/footer.php';
