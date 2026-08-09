<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

Auth::require(['system_admin']);

$pageTitle    = 'User Management';
$activePage   = 'users';
$currentUserId = Auth::user()['id'] ?? '';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">User Management</div>
      <div class="page-subtitle" id="usersSubtitle">Loading staff accounts…</div>
    </div>
    <button class="btn btn-primary btn-sm" onclick="openAddUserModal()"><i class="bi bi-plus-lg"></i> Add User</button>
  </div>

  <div class="stats-grid" id="statsGrid" style="grid-template-columns:repeat(4,1fr);">
    <div class="stat-card"><div class="stat-value">—</div><div class="stat-label">Loading…</div></div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-people-fill"></i></div> Staff Accounts <span id="userCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search name, email…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterRole" style="width:auto;" onchange="loadUsers()">
          <option value="">All Roles</option>
          <option value="system_admin">System Administrator</option>
          <option value="key_admin">Key Administrator</option>
          <option value="supervisor">Supervisor</option>
        </select>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last Login</th><th>Actions</th></tr></thead>
        <tbody id="userTableBody">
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

<div id="userModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:480px;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 style="font-size:1.1rem;">Add User</h3>
      <button onclick="closeUserModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <?= Csrf::field() ?>
    <div class="form-group">
      <label class="form-label">Display Name <span class="required">*</span></label>
      <input class="form-control" type="text" id="uName">
    </div>
    <div class="form-group">
      <label class="form-label">Email <span class="required">*</span></label>
      <input class="form-control" type="email" id="uEmail">
    </div>
    <div class="form-group">
      <label class="form-label">Role <span class="required">*</span></label>
      <select class="form-control" id="uRole">
        <option value="key_admin">Key Administrator</option>
        <option value="system_admin">System Administrator</option>
        <option value="supervisor">Supervisor (Access/Key Request approvals only)</option>
      </select>
    </div>
    <p class="form-hint">The person signs in with University SSO on their next visit; access takes effect immediately.</p>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px;">
      <button class="btn btn-ghost" onclick="closeUserModal()">Cancel</button>
      <button class="btn btn-primary" onclick="saveUser()"><i class="bi bi-check-lg"></i> Create User</button>
    </div>
  </div>
</div>

<?php
?>
<script>const CURRENT_USER_ID = <?= json_encode($currentUserId) ?>;</script>
<?php
$inlineScript = <<<'JS'
let currentPage = 1;
let debounceTimer;

function debounceLoad() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => loadUsers(1), 350);
}

async function loadUsers(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    page, per_page: 25,
    search: document.getElementById('searchInput').value,
    role: document.getElementById('filterRole').value,
  });
  const tbody = document.getElementById('userTableBody');
  tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';

  try {
    const res = await API.get(APP_URL + '/api/users/index.php?' + params.toString());
    const s = res.meta.stats || {};
    document.getElementById('statsGrid').innerHTML = `
      ${statCard('Total', s.total, 'bi-people-fill', '#003865', '#e8f0f8')}
      ${statCard('Active', s.active, 'bi-check-circle-fill', '#10b981', '#dcfce7')}
      ${statCard('System Admins', s.system_admins, 'bi-shield-fill', '#8b5cf6', '#ede9fe')}
      ${statCard('Key Admins', s.key_admins, 'bi-key-fill', '#3b82f6', '#dbeafe')}
      ${statCard('Supervisors', s.supervisors, 'bi-person-check-fill', '#f59e0b', '#fef3c7')}
    `;
    document.getElementById('usersSubtitle').textContent = `${res.meta.total} staff account(s)`;
    document.getElementById('userCount').textContent = `(${res.meta.total})`;

    if (!res.data.length) {
      tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No users found</div></div></td></tr>';
    } else {
      tbody.innerHTML = res.data.map(rowHtml).join('');
    }
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function statCard(label, value, icon, accent, bg) {
  return `<div class="stat-card" style="--stat-accent:${accent};--stat-icon-bg:${bg};">
    <div class="stat-icon-wrap"><i class="bi ${icon}"></i></div>
    <div><div class="stat-value">${value ?? 0}</div><div class="stat-label">${label}</div></div>
  </div>`;
}

function rowHtml(u) {
  const isSelf = u.id === CURRENT_USER_ID;
  return `<tr>
    <td><strong>${esc(u.display_name)}</strong>${isSelf ? ' <span class="badge badge-info" style="font-size:.65rem;">You</span>' : ''}</td>
    <td>${esc(u.email)}</td>
    <td>
      <select class="form-control" style="width:auto;padding:4px 8px;font-size:.78rem;" onchange="changeRole('${u.id}', this.value)" ${isSelf ? 'disabled title="You cannot change your own role"' : ''}>
        <option value="key_admin" ${u.role === 'key_admin' ? 'selected' : ''}>Key Administrator</option>
        <option value="system_admin" ${u.role === 'system_admin' ? 'selected' : ''}>System Administrator</option>
        <option value="supervisor" ${u.role === 'supervisor' ? 'selected' : ''}>Supervisor</option>
      </select>
    </td>
    <td><span class="badge ${u.is_active ? 'badge-active' : 'badge-inactive'}">${u.is_active ? 'Active' : 'Inactive'}</span></td>
    <td>${esc(u.last_login_at ? u.last_login_at.substring(0, 10) : 'Never')}</td>
    <td>
      <button class="btn btn-ghost btn-sm" onclick="toggleActive('${u.id}', ${u.is_active})" ${isSelf ? 'disabled title="You cannot deactivate your own account"' : ''}>${u.is_active ? 'Deactivate' : 'Activate'}</button>
    </td>
  </tr>`;
}

function renderPagination(meta) {
  document.getElementById('paginationInfo').textContent =
    `Showing ${(meta.page - 1) * meta.per_page + 1}-${Math.min(meta.page * meta.per_page, meta.total)} of ${meta.total}`;
  document.getElementById('paginationControls').innerHTML =
    `<button class="btn btn-ghost btn-sm" ${meta.page <= 1 ? 'disabled' : ''} onclick="loadUsers(${meta.page - 1})"><i class="bi bi-chevron-left"></i></button>
     <button class="btn btn-ghost btn-sm" ${meta.page >= meta.total_pages ? 'disabled' : ''} onclick="loadUsers(${meta.page + 1})"><i class="bi bi-chevron-right"></i></button>`;
}

async function changeRole(id, role) {
  try {
    await API.put(APP_URL + `/api/users/detail.php?id=${id}`, { action: 'set_role', role });
    showToast('Role updated', 'success');
    loadUsers(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
    loadUsers(currentPage);
  }
}

async function toggleActive(id, isActive) {
  const verb = isActive ? 'deactivate' : 'activate';
  if (!confirm(`Are you sure you want to ${verb} this user?`)) return;
  try {
    await API.put(APP_URL + `/api/users/detail.php?id=${id}`, { action: 'set_active', is_active: !isActive });
    showToast(`User ${verb}d`, 'success');
    loadUsers(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function openAddUserModal() {
  document.getElementById('uName').value = '';
  document.getElementById('uEmail').value = '';
  document.getElementById('uRole').value = 'key_admin';
  document.getElementById('userModal').style.display = 'flex';
}
function closeUserModal() { document.getElementById('userModal').style.display = 'none'; }

async function saveUser() {
  const payload = {
    display_name: document.getElementById('uName').value.trim(),
    email: document.getElementById('uEmail').value.trim(),
    role: document.getElementById('uRole').value,
  };
  try {
    await API.post(APP_URL + '/api/users/index.php', payload);
    showToast('User created', 'success');
    closeUserModal();
    loadUsers(1);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

document.addEventListener('DOMContentLoaded', () => loadUsers(1));
JS;

require_once __DIR__ . '/../partials/footer.php';
