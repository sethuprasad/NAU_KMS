<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\Auth;

Auth::require(['system_admin']);

$pageTitle  = 'Audit Trail';
$activePage = 'audit';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Audit Trail</div>
      <div class="page-subtitle" id="auditSubtitle">Immutable log of every action taken in the system.</div>
    </div>
    <div class="dropdown">
      <button class="btn btn-ghost btn-sm" onclick="toggleDrop('exportDrop')"><i class="bi bi-download"></i> Export <i class="bi bi-chevron-down" style="font-size:.65rem;"></i></button>
      <div class="dropdown-menu" id="exportDrop">
        <button class="dropdown-item" onclick="exportAudit('csv')"><i class="bi bi-filetype-csv"></i> Export CSV</button>
        <button class="dropdown-item" onclick="exportAudit('excel')"><i class="bi bi-file-earmark-excel"></i> Export Excel</button>
        <button class="dropdown-item" onclick="exportAudit('pdf')"><i class="bi bi-file-earmark-pdf"></i> Export PDF</button>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-shield-check"></i></div> Log Entries <span id="auditCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search user, description…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterModule" style="width:auto;" onchange="loadAudit()">
          <option value="">All Modules</option>
          <option value="auth">Auth</option>
          <option value="users">Users</option>
          <option value="rooms">Rooms</option>
          <option value="keys">Keys</option>
          <option value="holders">Holders</option>
          <option value="assignments">Assignments</option>
          <option value="settings">Settings</option>
          <option value="reports">Reports</option>
        </select>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Date</th><th>User</th><th>Action</th><th>Module</th><th>Description</th></tr></thead>
        <tbody id="auditTableBody">
          <tr><td colspan="5" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="card-footer" style="display:flex;align-items:center;justify-content:space-between;">
      <span id="paginationInfo" style="font-size:.8rem;color:var(--text-secondary);"></span>
      <div id="paginationControls" style="display:flex;gap:6px;"></div>
    </div>
  </div>
</main>

<?php
$inlineScript = <<<'JS'
let allLogs = [];
let currentPage = 1;
const PER_PAGE = 25;
let debounceTimer;

function debounceLoad() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => loadAudit(), 350);
}

async function loadAudit() {
  const tbody = document.getElementById('auditTableBody');
  tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';
  try {
    const params = new URLSearchParams({
      format: 'json',
      search: document.getElementById('searchInput').value,
      module: document.getElementById('filterModule').value,
    });
    const res = await API.get(APP_URL + '/api/reports/audit.php?' + params.toString());
    allLogs = res.data;
    document.getElementById('auditCount').textContent = `(${allLogs.length})`;
    currentPage = 1;
    renderPage();
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="5" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function renderPage() {
  const tbody = document.getElementById('auditTableBody');
  const start = (currentPage - 1) * PER_PAGE;
  const rows = allLogs.slice(start, start + PER_PAGE);
  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="5"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No log entries found</div></div></td></tr>';
  } else {
    tbody.innerHTML = rows.map(rowHtml).join('');
  }
  const totalPages = Math.max(1, Math.ceil(allLogs.length / PER_PAGE));
  document.getElementById('paginationInfo').textContent =
    `Showing ${start + 1}-${Math.min(start + PER_PAGE, allLogs.length)} of ${allLogs.length}`;
  document.getElementById('paginationControls').innerHTML =
    `<button class="btn btn-ghost btn-sm" ${currentPage <= 1 ? 'disabled' : ''} onclick="currentPage--;renderPage()"><i class="bi bi-chevron-left"></i></button>
     <button class="btn btn-ghost btn-sm" ${currentPage >= totalPages ? 'disabled' : ''} onclick="currentPage++;renderPage()"><i class="bi bi-chevron-right"></i></button>`;
}

function rowHtml(l) {
  const actionClass = { LOGIN: 'audit-login', LOGOUT: 'audit-login', ISSUE: 'audit-issue', RETURN: 'audit-return', CREATE: 'audit-create', UPDATE: 'audit-create' }[l.action] || 'audit-create';
  return `<tr>
    <td style="white-space:nowrap;">${esc(l.created_at)}</td>
    <td>${esc(l.user_email || 'system')}</td>
    <td><span class="audit-action ${actionClass}">${esc(l.action)}</span></td>
    <td>${esc(l.module)}</td>
    <td>${esc(l.description || '—')}</td>
  </tr>`;
}

function exportAudit(format) {
  const params = new URLSearchParams({
    format,
    search: document.getElementById('searchInput').value,
    module: document.getElementById('filterModule').value,
  });
  window.open(`${APP_URL}/api/reports/audit.php?${params.toString()}`, '_blank');
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

document.addEventListener('DOMContentLoaded', loadAudit);
JS;

require_once __DIR__ . '/../partials/footer.php';
