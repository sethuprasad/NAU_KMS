<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

Auth::require(['system_admin', 'key_admin']);

$pageTitle       = 'Assignments';
$activePage      = 'assignments';
$defaultDueDays  = (int) (\App\Models\Setting::get('default_due_days', '90') ?? '90');

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Assignments</div>
      <div class="page-subtitle" id="assignSubtitle">Loading assignments…</div>
    </div>
    <button class="btn btn-primary btn-sm" onclick="openIssueModal()">
      <i class="bi bi-arrow-right-circle-fill"></i> Issue Key
    </button>
  </div>

  <div class="stats-grid" id="statsGrid" style="grid-template-columns:repeat(5,1fr);">
    <div class="stat-card"><div class="stat-value">—</div><div class="stat-label">Loading…</div></div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-arrow-right-circle-fill"></i></div> All Assignments <span id="assignCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search key, holder…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterStatus" style="width:auto;" onchange="loadAssignments()">
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="overdue">Overdue</option>
          <option value="returned">Returned</option>
          <option value="lost">Lost</option>
          <option value="damaged">Damaged</option>
        </select>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead>
          <tr><th>Key</th><th>Holder</th><th>Type</th><th>Status</th><th>Issued</th><th>Due Date</th><th>Actions</th></tr>
        </thead>
        <tbody id="assignTableBody">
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

<!-- Issue Key Modal -->
<div id="issueModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 style="font-size:1.1rem;">Issue a Key</h3>
      <button onclick="closeIssueModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <?= Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Available Key <span class="required">*</span></label>
      <select class="form-control" id="iKey"><option value="">Loading keys…</option></select>
    </div>
    <div class="form-group">
      <label class="form-label">Key Holder <span class="required">*</span></label>
      <input class="form-control" type="text" id="iHolderSearch" placeholder="Search by name or NAU ID…" oninput="searchHolders()">
      <select class="form-control" id="iHolder" style="margin-top:8px;"><option value="">Type to search…</option></select>
      <button type="button" class="btn btn-ghost btn-sm" style="margin-top:6px;padding-left:0;" onclick="toggleNewHolderFields()">
        <i class="bi bi-plus-lg"></i> Add New Holder
      </button>
      <div id="newHolderFields" style="display:none;background:var(--bg-subtle,#f8f9fa);border-radius:var(--radius-md);padding:12px;margin-top:6px;">
        <div class="grid-2">
          <div class="form-group" style="margin-bottom:8px;"><label class="form-label">NAU ID <span class="required">*</span></label><input class="form-control" type="text" id="nhNauId"></div>
          <div class="form-group" style="margin-bottom:8px;"><label class="form-label">Name <span class="required">*</span></label><input class="form-control" type="text" id="nhName"></div>
        </div>
        <div class="grid-2">
          <div class="form-group" style="margin-bottom:8px;"><label class="form-label">Classification <span class="required">*</span></label>
            <select class="form-control" id="nhClassification"><option value="student">Student</option><option value="faculty">Faculty</option><option value="staff">Staff</option></select>
          </div>
          <div class="form-group" style="margin-bottom:8px;"><label class="form-label">Email</label><input class="form-control" type="email" id="nhEmail"></div>
        </div>
        <button type="button" class="btn btn-primary btn-sm" onclick="createAndSelectHolder()">Create &amp; Select</button>
      </div>
    </div>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Assignment Type <span class="required">*</span></label>
        <select class="form-control" id="iType" onchange="toggleDueDate()">
          <option value="temporary">Temporary</option>
          <option value="permanent">Permanent</option>
        </select>
      </div>
      <div class="form-group" id="iDueDateGroup">
        <label class="form-label">Due Date <span class="required">*</span></label>
        <input class="form-control" type="date" id="iDueDate" min="">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Condition at Issuance</label>
      <select class="form-control" id="iCondition">
        <option value="good">Good</option>
        <option value="fair">Fair</option>
        <option value="worn">Worn</option>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Notes</label>
      <textarea class="form-control" id="iNotes" rows="2"></textarea>
    </div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px;">
      <button class="btn btn-ghost" onclick="closeIssueModal()">Cancel</button>
      <button class="btn btn-primary" onclick="issueKey()"><i class="bi bi-check-lg"></i> Issue Key</button>
    </div>
  </div>
</div>

<!-- Action Modal (Return / Renew / Lost / Damaged) -->
<div id="actionModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:480px;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 id="actionModalTitle" style="font-size:1.1rem;">Action</h3>
      <button onclick="closeActionModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <input type="hidden" id="actionAssignmentId">
    <input type="hidden" id="actionType">
    <div id="actionFields"></div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px;">
      <button class="btn btn-ghost" onclick="closeActionModal()">Cancel</button>
      <button class="btn btn-primary" onclick="submitAction()"><i class="bi bi-check-lg"></i> Confirm</button>
    </div>
  </div>
</div>

<?php
?>
<script>const DEFAULT_DUE_DAYS = <?= json_encode($defaultDueDays) ?>;</script>
<?php
$inlineScript = <<<'JS'
let currentPage = 1;
let debounceTimer;
let holderSearchTimer;

function debounceLoad() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => loadAssignments(1), 350);
}

async function loadStats() {
  try {
    const res = await API.get(APP_URL + '/api/assignments/index.php?per_page=1');
    const s = res.meta.stats || {};
    document.getElementById('statsGrid').innerHTML = `
      ${statCard('Active', s.active, 'bi-arrow-right-circle-fill', '#3b82f6', '#dbeafe')}
      ${statCard('Overdue', s.overdue, 'bi-exclamation-triangle-fill', '#ef4444', '#fee2e2')}
      ${statCard('Returned', s.returned, 'bi-arrow-return-left', '#10b981', '#dcfce7')}
      ${statCard('Lost', s.lost, 'bi-question-circle-fill', '#f59e0b', '#fef3c7')}
      ${statCard('Damaged', s.damaged, 'bi-tools', '#8b5cf6', '#ede9fe')}
    `;
  } catch (e) { /* non-fatal */ }
}
function statCard(label, value, icon, accent, bg) {
  return `<div class="stat-card" style="--stat-accent:${accent};--stat-icon-bg:${bg};">
    <div class="stat-icon-wrap"><i class="bi ${icon}"></i></div>
    <div><div class="stat-value">${value ?? 0}</div><div class="stat-label">${label}</div></div>
  </div>`;
}

async function loadAssignments(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    page, per_page: 25,
    search: document.getElementById('searchInput').value,
    status: document.getElementById('filterStatus').value,
  });
  const tbody = document.getElementById('assignTableBody');
  tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';

  try {
    const res = await API.get(APP_URL + '/api/assignments/index.php?' + params.toString());
    document.getElementById('assignSubtitle').textContent = `${res.meta.total} assignment(s)`;
    document.getElementById('assignCount').textContent = `(${res.meta.total})`;
    if (!res.data.length) {
      tbody.innerHTML = '<tr><td colspan="7"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No assignments found</div></div></td></tr>';
    } else {
      tbody.innerHTML = res.data.map(rowHtml).join('');
    }
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function rowHtml(a) {
  const status = a.is_overdue ? 'overdue' : a.status;
  const badgeClass = { active: 'badge-info', overdue: 'badge-danger', returned: 'badge-active', lost: 'badge-warning', damaged: 'badge-purple' }[status] || 'badge-inactive';
  const canAct = a.status === 'active' || a.status === 'overdue';
  const canRenew = canAct && a.assignment_type === 'temporary';
  return `<tr>
    <td><strong>${esc(a.key_number)}</strong></td>
    <td>${esc(a.holder_name)}<br><span style="color:var(--text-muted);font-size:.75rem;">${esc(a.holder_nau_id)}</span></td>
    <td>${esc(a.assignment_type)}</td>
    <td><span class="badge ${badgeClass}">${esc(status)}</span></td>
    <td>${esc((a.issued_at || '').substring(0, 10))}</td>
    <td>${esc(a.due_date || '—')}</td>
    <td>
      ${canAct ? `
        <button class="btn btn-ghost btn-sm" onclick="openAction('${a.id}','return')">Return</button>
        ${canRenew ? `<button class="btn btn-ghost btn-sm" onclick="openAction('${a.id}','renew','${a.due_date || ''}')">Renew</button>` : ''}
        <div class="dropdown" style="display:inline-block;">
          <button class="btn btn-ghost btn-sm btn-icon" onclick="toggleDrop('drop-${a.id}')"><i class="bi bi-three-dots"></i></button>
          <div class="dropdown-menu" id="drop-${a.id}">
            <button class="dropdown-item" onclick="openAction('${a.id}','lost')"><i class="bi bi-exclamation-triangle"></i> Report Lost</button>
            <button class="dropdown-item" onclick="openAction('${a.id}','damaged')"><i class="bi bi-tools"></i> Report Damaged</button>
          </div>
        </div>` : '<span style="color:var(--text-muted);font-size:.8rem;">—</span>'}
    </td>
  </tr>`;
}

function renderPagination(meta) {
  document.getElementById('paginationInfo').textContent =
    `Showing ${(meta.page - 1) * meta.per_page + 1}-${Math.min(meta.page * meta.per_page, meta.total)} of ${meta.total}`;
  document.getElementById('paginationControls').innerHTML =
    `<button class="btn btn-ghost btn-sm" ${meta.page <= 1 ? 'disabled' : ''} onclick="loadAssignments(${meta.page - 1})"><i class="bi bi-chevron-left"></i></button>
     <button class="btn btn-ghost btn-sm" ${meta.page >= meta.total_pages ? 'disabled' : ''} onclick="loadAssignments(${meta.page + 1})"><i class="bi bi-chevron-right"></i></button>`;
}

// ── Issue modal ──────────────────────────────────────────────────────
async function openIssueModal() {
  document.getElementById('issueModal').style.display = 'flex';
  document.getElementById('iHolderSearch').value = '';
  document.getElementById('iHolder').innerHTML = '<option value="">Type to search…</option>';
  document.getElementById('iNotes').value = '';
  document.getElementById('iDueDate').value = '';
  document.getElementById('iDueDate').min = nextDay(new Date().toISOString().substring(0, 10));
  document.getElementById('newHolderFields').style.display = 'none';
  toggleDueDate();
  try {
    const res = await API.get(APP_URL + '/api/keys/index.php?status=available&per_page=200');
    const sel = document.getElementById('iKey');
    sel.innerHTML = res.data.length
      ? res.data.map(k => `<option value="${k.id}">${esc(k.key_number)} — ${esc(k.key_type_name || '')} ${k.room_number ? '(' + esc(k.room_number) + ')' : ''}</option>`).join('')
      : '<option value="">No available keys</option>';
  } catch (e) {
    showToast('Failed to load keys: ' + e.message, 'warning');
  }
}
function closeIssueModal() { document.getElementById('issueModal').style.display = 'none'; }
function toggleDueDate() {
  const isTemp = document.getElementById('iType').value === 'temporary';
  document.getElementById('iDueDateGroup').style.display = isTemp ? 'block' : 'none';
  const dueDateInput = document.getElementById('iDueDate');
  if (isTemp && !dueDateInput.value) {
    const d = new Date();
    d.setDate(d.getDate() + (DEFAULT_DUE_DAYS || 90));
    dueDateInput.value = d.toISOString().substring(0, 10);
  }
}
function searchHolders() {
  clearTimeout(holderSearchTimer);
  holderSearchTimer = setTimeout(async () => {
    const q = document.getElementById('iHolderSearch').value;
    if (q.length < 2) return;
    try {
      const res = await API.get(APP_URL + `/api/holders/index.php?quick=1&search=${encodeURIComponent(q)}`);
      const sel = document.getElementById('iHolder');
      sel.innerHTML = res.data.length
        ? res.data.map(h => `<option value="${h.id}">${esc(h.name)} (${esc(h.nau_id)}) — ${esc(h.classification)}</option>`).join('')
        : '<option value="">No matches</option>';
    } catch (e) { /* non-fatal */ }
  }, 300);
}
function toggleNewHolderFields() {
  const el = document.getElementById('newHolderFields');
  el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

async function createAndSelectHolder() {
  const nau_id = document.getElementById('nhNauId').value.trim();
  const name = document.getElementById('nhName').value.trim();
  const classification = document.getElementById('nhClassification').value;
  const email = document.getElementById('nhEmail').value.trim() || null;
  if (!nau_id || !name) { showToast('NAU ID and name are required', 'warning'); return; }
  try {
    const res = await API.post(APP_URL + '/api/holders/index.php', { nau_id, name, classification, email });
    const holder = res.data;
    const sel = document.getElementById('iHolder');
    sel.innerHTML = `<option value="${holder.id}" selected>${esc(name)} (${esc(nau_id)}) — ${esc(classification)}</option>`;
    document.getElementById('newHolderFields').style.display = 'none';
    document.getElementById('nhNauId').value = '';
    document.getElementById('nhName').value = '';
    document.getElementById('nhEmail').value = '';
    showToast('Key holder created and selected', 'success');
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function issueKey() {
  const payload = {
    key_id: document.getElementById('iKey').value,
    key_holder_id: document.getElementById('iHolder').value,
    assignment_type: document.getElementById('iType').value,
    due_date: document.getElementById('iType').value === 'temporary' ? document.getElementById('iDueDate').value : null,
    condition_out: document.getElementById('iCondition').value,
    notes: document.getElementById('iNotes').value.trim() || null,
  };
  try {
    await API.post(APP_URL + '/api/assignments/issue.php', payload);
    showToast('Key issued successfully', 'success');
    closeIssueModal();
    loadStats();
    loadAssignments(1);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

// ── Action modal (return / renew / lost / damaged) ──────────────────
function openAction(id, type, currentDueDate) {
  document.getElementById('actionAssignmentId').value = id;
  document.getElementById('actionType').value = type;
  const titles = { return: 'Process Return', renew: 'Renew Assignment', lost: 'Report Lost Key', damaged: 'Report Damaged Key' };
  document.getElementById('actionModalTitle').textContent = titles[type];

  const fields = document.getElementById('actionFields');
  if (type === 'return') {
    fields.innerHTML = `
      <div class="form-group"><label class="form-label">Condition at Return</label>
        <select class="form-control" id="aCondition"><option value="good">Good</option><option value="fair">Fair</option><option value="worn">Worn</option></select></div>
      <div class="form-group"><label class="form-label">Return Notes</label><textarea class="form-control" id="aNotes" rows="2"></textarea></div>`;
  } else if (type === 'renew') {
    const minDate = currentDueDate ? nextDay(currentDueDate) : '';
    fields.innerHTML = `
      <div class="form-group"><label class="form-label">Current Due Date</label><input class="form-control" type="text" value="${esc(currentDueDate || '—')}" disabled></div>
      <div class="form-group"><label class="form-label">New Due Date <span class="required">*</span></label><input class="form-control" type="date" id="aDueDate" min="${minDate}"></div>`;
  } else if (type === 'lost') {
    fields.innerHTML = `<div class="form-group"><label class="form-label">Notes <span class="required">*</span></label><textarea class="form-control" id="aNotes" rows="3" placeholder="Describe the circumstances"></textarea></div>`;
  } else if (type === 'damaged') {
    fields.innerHTML = `
      <div class="form-group"><label class="form-label">Notes <span class="required">*</span></label><textarea class="form-control" id="aNotes" rows="3" placeholder="Describe the damage"></textarea></div>
      <div class="form-group"><label class="form-label"><input type="checkbox" id="aReturnedToService"> Returned to service (key remains usable)</label></div>`;
  }
  document.getElementById('actionModal').style.display = 'flex';
}
function closeActionModal() { document.getElementById('actionModal').style.display = 'none'; }

async function submitAction() {
  const id = document.getElementById('actionAssignmentId').value;
  const type = document.getElementById('actionType').value;
  try {
    if (type === 'return') {
      await API.post(APP_URL + '/api/assignments/return.php', {
        assignment_id: id,
        condition_in: document.getElementById('aCondition').value,
        return_notes: document.getElementById('aNotes').value.trim() || null,
      });
      showToast('Return processed', 'success');
    } else if (type === 'renew') {
      const dueDate = document.getElementById('aDueDate').value;
      if (!dueDate) { showToast('A new due date is required', 'warning'); return; }
      await API.post(APP_URL + '/api/assignments/renew.php', { assignment_id: id, due_date: dueDate });
      showToast('Assignment renewed', 'success');
    } else if (type === 'lost') {
      const notes = document.getElementById('aNotes').value.trim();
      if (!notes) { showToast('Notes are required', 'warning'); return; }
      await API.post(APP_URL + '/api/assignments/lost.php', { assignment_id: id, notes });
      showToast('Key marked as lost', 'success');
    } else if (type === 'damaged') {
      const notes = document.getElementById('aNotes').value.trim();
      if (!notes) { showToast('Notes are required', 'warning'); return; }
      await API.post(APP_URL + '/api/assignments/damaged.php', { assignment_id: id, notes, returned_to_service: document.getElementById('aReturnedToService').checked });
      showToast('Key marked as damaged', 'success');
    }
    closeActionModal();
    loadStats();
    loadAssignments(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function nextDay(dateStr) {
  const d = new Date(dateStr + 'T00:00:00');
  d.setDate(d.getDate() + 1);
  return d.toISOString().substring(0, 10);
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

document.addEventListener('DOMContentLoaded', () => {
  const params = new URLSearchParams(window.location.search);
  const initialStatus = params.get('status');
  const initialSearch = params.get('search');
  if (initialStatus) document.getElementById('filterStatus').value = initialStatus;
  if (initialSearch) document.getElementById('searchInput').value = initialSearch;
  loadStats();
  loadAssignments(1);
});
JS;

require_once __DIR__ . '/../partials/footer.php';
