<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

// Supervisors get their own simplified queue page instead (pages/my-approvals.php).
Auth::require(['system_admin', 'key_admin']);

$pageTitle  = 'Key & Access Requests';
$activePage = 'requests';
$currentRole = Auth::user()['role'] ?? '';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Key &amp; Access Requests</div>
      <div class="page-subtitle" id="reqSubtitle">Loading requests…</div>
    </div>
  </div>

  <div class="stats-grid" id="statsGrid" style="grid-template-columns:repeat(5,1fr);">
    <div class="stat-card"><div class="stat-value">—</div><div class="stat-label">Loading…</div></div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-inbox-fill"></i></div> Requests <span id="reqCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search request #, name, email…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterStatus" style="width:auto;" onchange="loadRequests(1)">
          <option value="">All Statuses</option>
          <option value="submitted">Submitted</option>
          <option value="pending_supervisor">Pending Supervisor</option>
          <option value="supervisor_approved">Supervisor Approved</option>
          <option value="pending_admin">Pending Admin</option>
          <option value="more_info_requested">More Info Requested</option>
          <option value="approved">Approved</option>
          <option value="completed">Completed</option>
          <option value="rejected">Rejected</option>
        </select>
        <select class="form-control" id="filterType" style="width:auto;" onchange="loadRequests(1)">
          <option value="">All Types</option>
          <option value="key">Physical Key</option>
          <option value="card">Access Card</option>
          <option value="both">Both</option>
        </select>
        <label style="display:flex;align-items:center;gap:6px;font-size:.8rem;color:var(--text-secondary);white-space:nowrap;">
          <input type="checkbox" id="filterPendingOnly" onchange="loadRequests(1)"> Pending Only
        </label>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Request #</th><th>Type</th><th>Requester</th><th>Department</th><th>Status</th><th>Urgency</th><th>Submitted</th><th>Actions</th></tr></thead>
        <tbody id="reqTableBody">
          <tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>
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
$STATUS_LABELS_JSON = json_encode([
    'submitted' => 'Submitted', 'pending_supervisor' => 'Pending Supervisor', 'supervisor_approved' => 'Supervisor Approved',
    'rejected' => 'Rejected', 'pending_admin' => 'Pending Admin', 'more_info_requested' => 'More Info Requested',
    'approved' => 'Approved', 'key_ready' => 'Key Ready', 'card_ready' => 'Card Ready', 'completed' => 'Completed', 'closed' => 'Closed',
]);
$STATUS_BADGE_JSON = json_encode([
    'submitted' => 'badge-submitted', 'pending_supervisor' => 'badge-pending', 'supervisor_approved' => 'badge-info',
    'rejected' => 'badge-rejected', 'pending_admin' => 'badge-pending', 'more_info_requested' => 'badge-warning',
    'approved' => 'badge-approved', 'key_ready' => 'badge-issued', 'card_ready' => 'badge-issued',
    'completed' => 'badge-returned', 'closed' => 'badge-inactive',
]);
$inlineScript = <<<JS
let currentPage = 1;
let debounceTimer;
const STATUS_LABELS = {$STATUS_LABELS_JSON};
const STATUS_BADGE = {$STATUS_BADGE_JSON};

function debounceLoad() { clearTimeout(debounceTimer); debounceTimer = setTimeout(() => loadRequests(1), 350); }
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

async function loadRequests(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    page, per_page: 20,
    search: document.getElementById('searchInput').value,
    status: document.getElementById('filterStatus').value,
    request_type: document.getElementById('filterType').value,
    pending_only: document.getElementById('filterPendingOnly').checked ? '1' : '',
  });
  const tbody = document.getElementById('reqTableBody');
  tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';
  try {
    const res = await API.get(APP_URL + '/api/requests/index.php?' + params.toString());
    const s = res.meta.stats || {};
    document.getElementById('statsGrid').innerHTML = `
      \${statCard('Supervisor Pending', s.supervisor_pending, 'bi-person-check-fill', '#f59e0b', '#fef3c7')}
      \${statCard('Admin Pending', s.admin_pending, 'bi-clipboard-check-fill', '#6366f1', '#ede9fe')}
      \${statCard('Open Total', s.open_total, 'bi-hourglass-split', '#3b82f6', '#dbeafe')}
      \${statCard('Rejected', s.rejected_total, 'bi-x-circle-fill', '#ef4444', '#fee2e2')}
      \${statCard('Emergency Open', s.emergency_open, 'bi-exclamation-triangle-fill', '#dc2626', '#fee2e2')}
    `;
    document.getElementById('reqSubtitle').textContent = `\${res.meta.total} request(s)`;
    document.getElementById('reqCount').textContent = `(\${res.meta.total})`;
    if (!res.data.length) {
      tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No requests found</div></div></td></tr>';
    } else {
      tbody.innerHTML = res.data.map(rowHtml).join('');
    }
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="8" style="text-align:center;padding:30px;color:var(--status-danger);">\${e.message}</td></tr>`;
  }
}

function statCard(label, value, icon, accent, bg) {
  return `<div class="stat-card" style="--stat-accent:\${accent};--stat-icon-bg:\${bg};">
    <div class="stat-icon-wrap"><i class="bi \${icon}"></i></div>
    <div><div class="stat-value">\${value ?? 0}</div><div class="stat-label">\${label}</div></div>
  </div>`;
}

function rowHtml(r) {
  const badge = STATUS_BADGE[r.status] || 'badge-info';
  const urgencyBadge = r.urgency === 'emergency' ? 'badge-danger' : (r.urgency === 'high' ? 'badge-warning' : 'badge-inactive');
  return `<tr>
    <td><strong>\${esc(r.request_number)}</strong></td>
    <td>\${esc(r.request_type)}</td>
    <td>\${esc(r.requester_name)}<div style="font-size:.72rem;color:var(--text-muted);">\${esc(r.requester_email)}</div></td>
    <td>\${esc(r.requester_department || '—')}</td>
    <td><span class="badge \${badge}">\${STATUS_LABELS[r.status] || r.status}</span></td>
    <td><span class="badge \${urgencyBadge}">\${esc(r.urgency)}</span></td>
    <td>\${new Date(r.submitted_at).toLocaleDateString()}</td>
    <td><a class="btn btn-outline btn-sm" href="\${APP_URL}/pages/request-detail.php?id=\${r.id}"><i class="bi bi-eye"></i> Review</a></td>
  </tr>`;
}

function renderPagination(meta) {
  const info = document.getElementById('paginationInfo');
  const controls = document.getElementById('paginationControls');
  info.textContent = `Page \${meta.page} of \${Math.max(1, meta.total_pages)}`;
  controls.innerHTML = '';
  const mkBtn = (label, page, disabled) => {
    const b = document.createElement('button');
    b.className = 'btn btn-ghost btn-sm';
    b.textContent = label;
    b.disabled = disabled;
    b.onclick = () => loadRequests(page);
    return b;
  };
  controls.appendChild(mkBtn('Prev', meta.page - 1, meta.page <= 1));
  controls.appendChild(mkBtn('Next', meta.page + 1, meta.page >= meta.total_pages));
}

loadRequests(1);
JS;
require_once __DIR__ . '/../partials/footer.php';
