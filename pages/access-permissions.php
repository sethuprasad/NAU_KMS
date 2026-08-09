<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

Auth::require(['system_admin', 'key_admin']);

$pageTitle  = 'Access Permissions';
$activePage = 'access-permissions';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Access Permissions</div>
      <div class="page-subtitle" id="apSubtitle">Loading…</div>
    </div>
  </div>

  <div class="stats-grid" id="statsGrid" style="grid-template-columns:repeat(4,1fr);">
    <div class="stat-card"><div class="stat-value">—</div><div class="stat-label">Loading…</div></div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-door-open-fill"></i></div> Granted Access <span id="apCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search holder, employee ID…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterStatus" style="width:auto;" onchange="loadPermissions(1)">
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="expired">Expired</option>
          <option value="revoked">Revoked</option>
        </select>
        <label style="display:flex;align-items:center;gap:6px;font-size:.8rem;color:var(--text-secondary);white-space:nowrap;">
          <input type="checkbox" id="filterExpiringSoon" onchange="loadPermissions(1)"> Expiring in 14 days
        </label>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Holder</th><th>Employee ID</th><th>Department</th><th>Building</th><th>Room/Area</th><th>Type</th><th>Duration</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody id="apTableBody"><tr><td colspan="9" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr></tbody>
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
let currentPage = 1;
let debounceTimer;
function debounceLoad() { clearTimeout(debounceTimer); debounceTimer = setTimeout(() => loadPermissions(1), 350); }
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

async function loadPermissions(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    page, per_page: 20,
    search: document.getElementById('searchInput').value,
    status: document.getElementById('filterStatus').value,
    expiring_within_days: document.getElementById('filterExpiringSoon').checked ? '14' : '',
  });
  const tbody = document.getElementById('apTableBody');
  tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';
  try {
    const res = await API.get(APP_URL + '/api/access-permissions/index.php?' + params.toString());
    const s = res.meta.stats || {};
    document.getElementById('statsGrid').innerHTML = `
      ${statCard('Active', s.active_total, 'bi-check-circle-fill', '#10b981', '#dcfce7')}
      ${statCard('Expiring Soon', s.expiring_soon, 'bi-hourglass-split', '#f59e0b', '#fef3c7')}
      ${statCard('Revoked', s.revoked_total, 'bi-slash-circle-fill', '#ef4444', '#fee2e2')}
      ${statCard('Expired', s.expired_total, 'bi-calendar-x-fill', '#64748b', '#f1f5f9')}
    `;
    document.getElementById('apSubtitle').textContent = `${res.meta.total} permission(s)`;
    document.getElementById('apCount').textContent = `(${res.meta.total})`;
    tbody.innerHTML = res.data.length ? res.data.map(rowHtml).join('') :
      '<tr><td colspan="9"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No access permissions found</div></div></td></tr>';
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="9" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function statCard(label, value, icon, accent, bg) {
  return `<div class="stat-card" style="--stat-accent:${accent};--stat-icon-bg:${bg};">
    <div class="stat-icon-wrap"><i class="bi ${icon}"></i></div>
    <div><div class="stat-value">${value ?? 0}</div><div class="stat-label">${label}</div></div>
  </div>`;
}

function rowHtml(p) {
  const badge = p.status === 'active' ? 'badge-active' : (p.status === 'revoked' ? 'badge-danger' : 'badge-inactive');
  let actions = '—';
  if (p.status === 'active') {
    actions = `<div style="display:flex;gap:4px;">
      <button class="btn btn-outline btn-sm" onclick="extendPermission('${p.id}', '${p.end_date || ''}')" title="Extend"><i class="bi bi-calendar-plus"></i></button>
      <button class="btn btn-outline btn-sm" onclick="shortenPermission('${p.id}', '${p.end_date || ''}')" title="Shorten"><i class="bi bi-calendar-minus"></i></button>
      <button class="btn btn-danger btn-sm" onclick="revokePermission('${p.id}')" title="Revoke"><i class="bi bi-x-lg"></i></button>
    </div>`;
  }
  return `<tr>
    <td><strong>${esc(p.holder_name)}</strong><div style="font-size:.72rem;color:var(--text-muted);">${esc(p.holder_email)}</div></td>
    <td>${esc(p.holder_employee_id)}</td>
    <td>${esc(p.holder_department || '—')}</td>
    <td>${esc(p.building_name || '—')}</td>
    <td>${esc(p.room_number || p.area_description || '—')}</td>
    <td>${esc(p.permission_type_name || '—')}</td>
    <td>${p.is_permanent ? 'Permanent' : 'Temp (ends ' + (p.end_date || '—') + ')'}</td>
    <td><span class="badge ${badge}">${esc(p.status)}</span></td>
    <td>${actions}</td>
  </tr>`;
}

async function extendPermission(id, currentEnd) {
  const newEnd = prompt('New end date (YYYY-MM-DD), after ' + (currentEnd || 'current'), currentEnd || '');
  if (!newEnd) return;
  try {
    await API.post(APP_URL + '/api/access-permissions/action.php', { id, action: 'extend', end_date: newEnd });
    showToast('Access extended', 'success'); loadPermissions(currentPage);
  } catch (e) { showToast(e.message, 'warning'); }
}
async function shortenPermission(id, currentEnd) {
  const newEnd = prompt('New end date (YYYY-MM-DD), before ' + (currentEnd || 'current'), '');
  if (!newEnd) return;
  try {
    await API.post(APP_URL + '/api/access-permissions/action.php', { id, action: 'shorten', end_date: newEnd });
    showToast('Access shortened', 'success'); loadPermissions(currentPage);
  } catch (e) { showToast(e.message, 'warning'); }
}
async function revokePermission(id) {
  const reason = prompt('Reason for revoking this access:');
  if (!reason) return;
  try {
    await API.post(APP_URL + '/api/access-permissions/action.php', { id, action: 'revoke', reason });
    showToast('Access revoked', 'success'); loadPermissions(currentPage);
  } catch (e) { showToast(e.message, 'warning'); }
}

function renderPagination(meta) {
  const info = document.getElementById('paginationInfo');
  const controls = document.getElementById('paginationControls');
  info.textContent = `Page ${meta.page} of ${Math.max(1, meta.total_pages)}`;
  controls.innerHTML = '';
  const mkBtn = (label, page, disabled) => {
    const b = document.createElement('button');
    b.className = 'btn btn-ghost btn-sm'; b.textContent = label; b.disabled = disabled;
    b.onclick = () => loadPermissions(page);
    return b;
  };
  controls.appendChild(mkBtn('Prev', meta.page - 1, meta.page <= 1));
  controls.appendChild(mkBtn('Next', meta.page + 1, meta.page >= meta.total_pages));
}

loadPermissions(1);
JS;
require_once __DIR__ . '/../partials/footer.php';
