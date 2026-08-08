<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};
use App\Models\Building;

Auth::require(['system_admin', 'key_admin']);

$pageTitle     = 'Rooms';
$activePage    = 'rooms';
$currentRole   = Auth::user()['role'] ?? '';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';

$buildings       = Building::all();
$activeBuildings = Building::activeList();
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Rooms</div>
      <div class="page-subtitle" id="roomsSubtitle">Loading rooms…</div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <div class="dropdown">
        <button class="btn btn-ghost btn-sm" onclick="toggleDrop('exportDrop')">
          <i class="bi bi-download"></i> Export <i class="bi bi-chevron-down" style="font-size:.65rem;"></i>
        </button>
        <div class="dropdown-menu" id="exportDrop">
          <button class="dropdown-item" onclick="exportRooms('csv')"><i class="bi bi-filetype-csv"></i> Export CSV</button>
          <button class="dropdown-item" onclick="exportRooms('excel')"><i class="bi bi-file-earmark-excel"></i> Export Excel</button>
        </div>
      </div>
      <button class="btn btn-ghost btn-sm" onclick="window.open(APP_URL + '/api/rooms/template.php', '_blank')">
        <i class="bi bi-file-earmark-arrow-down"></i> Download Template
      </button>
      <button class="btn btn-ghost btn-sm" onclick="document.getElementById('importFile').click()">
        <i class="bi bi-upload"></i> Import (CSV/Excel)
      </button>
      <input type="file" id="importFile" accept=".csv,.xlsx,.xls" style="display:none;" onchange="importRooms(this.files[0])">
      <button class="btn btn-primary btn-sm" onclick="openAddRoomModal()">
        <i class="bi bi-plus-lg"></i> Add Room
      </button>
    </div>
  </div>

  <div id="importResultsPanel" class="card" style="display:none;margin-bottom:16px;"></div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><div class="card-title-icon"><i class="bi bi-building"></i></div> All Rooms <span id="roomCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search rooms, buildings…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterBuilding" style="width:auto;" onchange="loadRooms()">
          <option value="">All Buildings</option>
          <?php foreach ($buildings as $b): ?>
            <option value="<?= htmlspecialchars($b['id']) ?>"><?= htmlspecialchars($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <label style="display:flex;align-items:center;gap:6px;font-size:.8rem;color:var(--text-secondary);white-space:nowrap;">
          <input type="checkbox" id="filterArchived" onchange="loadRooms()"> Show Archived
        </label>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead>
          <tr><th>Room</th><th>Building</th><th>Floor</th><th>Department</th><th>Owner Contact</th><th>Keys</th><th>Actions</th></tr>
        </thead>
        <tbody id="roomTableBody">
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

<div id="roomModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 id="modalTitle" style="font-size:1.1rem;">Add Room</h3>
      <button onclick="closeRoomModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <?= Csrf::field() ?>
    <input type="hidden" id="roomId">
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Building <span class="required">*</span></label>
        <select class="form-control" id="fBuilding2">
          <?php foreach ($activeBuildings as $b): ?>
            <option value="<?= htmlspecialchars($b['id']) ?>"><?= htmlspecialchars($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Room Number <span class="required">*</span></label>
        <input class="form-control" type="text" id="fRoomNumber" placeholder="e.g. 214">
      </div>
    </div>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Floor</label>
        <input class="form-control" type="text" id="fFloor">
      </div>
      <div class="form-group">
        <label class="form-label">Department</label>
        <input class="form-control" type="text" id="fDepartment">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Room Description</label>
      <input class="form-control" type="text" id="fRoomDescription" placeholder="e.g. Chemistry Lab">
    </div>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Room Owner Name</label>
        <input class="form-control" type="text" id="fOwnerName" placeholder="Descriptive contact only">
      </div>
      <div class="form-group">
        <label class="form-label">Room Owner Contact</label>
        <input class="form-control" type="text" id="fOwnerContact" placeholder="Email or phone">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Notes</label>
      <textarea class="form-control" id="fNotes" rows="2"></textarea>
    </div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px;">
      <button class="btn btn-ghost" onclick="closeRoomModal()">Cancel</button>
      <button class="btn btn-primary" onclick="saveRoom()"><i class="bi bi-check-lg"></i> Save Room</button>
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
  debounceTimer = setTimeout(() => loadRooms(1), 350);
}

async function loadRooms(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    page, per_page: 25,
    search: document.getElementById('searchInput').value,
    building_id: document.getElementById('filterBuilding').value,
    include_archived: document.getElementById('filterArchived').checked ? '1' : '0',
  });
  const tbody = document.getElementById('roomTableBody');
  tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';

  try {
    const res = await API.get(APP_URL + '/api/rooms/index.php?' + params.toString());
    document.getElementById('roomsSubtitle').textContent = `${res.meta.total} room(s)`;
    document.getElementById('roomCount').textContent = `(${res.meta.total})`;

    if (!res.data.length) {
      tbody.innerHTML = '<tr><td colspan="7"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No rooms found</div></div></td></tr>';
    } else {
      tbody.innerHTML = res.data.map(rowHtml).join('');
    }
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function rowHtml(r) {
  const archived = !!r.is_archived;
  const actions = archived
    ? (CURRENT_USER_ROLE === 'system_admin'
        ? `<button class="btn btn-ghost btn-sm btn-icon" onclick="restoreRoom('${r.id}','${escAttr(r.room_number)}')" title="Restore"><i class="bi bi-arrow-counterclockwise"></i></button>`
        : `<span style="color:var(--text-muted);font-size:.75rem;">Archived</span>`)
    : `<button class="btn btn-ghost btn-sm btn-icon" onclick='editRoom(${JSON.stringify(r)})' title="Edit"><i class="bi bi-pencil"></i></button>
       <button class="btn btn-ghost btn-sm btn-icon" onclick="archiveRoom('${r.id}','${escAttr(r.room_number)}')" title="Archive"><i class="bi bi-archive"></i></button>`;
  return `<tr${archived ? ' style="opacity:.6;"' : ''}>
    <td><strong>${esc(r.room_number)}</strong>${r.room_description ? ' — ' + esc(r.room_description) : ''}${archived ? ' <span class="badge badge-inactive">Archived</span>' : ''}</td>
    <td>${esc(r.building_name || '—')}</td>
    <td>${esc(r.floor || '—')}</td>
    <td>${esc(r.department || '—')}</td>
    <td>${esc(r.room_owner_name || '—')}${r.room_owner_contact ? '<br><span style="color:var(--text-muted);font-size:.75rem;">' + esc(r.room_owner_contact) + '</span>' : ''}</td>
    <td>${r.key_count ?? 0}</td>
    <td>${actions}</td>
  </tr>`;
}

function renderPagination(meta) {
  document.getElementById('paginationInfo').textContent =
    `Showing ${(meta.page - 1) * meta.per_page + 1}-${Math.min(meta.page * meta.per_page, meta.total)} of ${meta.total}`;
  const controls = document.getElementById('paginationControls');
  controls.innerHTML =
    `<button class="btn btn-ghost btn-sm" ${meta.page <= 1 ? 'disabled' : ''} onclick="loadRooms(${meta.page - 1})"><i class="bi bi-chevron-left"></i></button>
     <button class="btn btn-ghost btn-sm" ${meta.page >= meta.total_pages ? 'disabled' : ''} onclick="loadRooms(${meta.page + 1})"><i class="bi bi-chevron-right"></i></button>`;
}

function openAddRoomModal() {
  document.getElementById('modalTitle').textContent = 'Add Room';
  document.getElementById('roomId').value = '';
  document.querySelectorAll('#fBuilding2 option[data-temp]').forEach(o => o.remove());
  ['fRoomNumber', 'fFloor', 'fDepartment', 'fRoomDescription', 'fOwnerName', 'fOwnerContact', 'fNotes'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('roomModal').style.display = 'flex';
}

function editRoom(r) {
  document.getElementById('modalTitle').textContent = 'Edit Room';
  document.getElementById('roomId').value = r.id;
  const buildingSelect = document.getElementById('fBuilding2');
  if (r.building_id && !buildingSelect.querySelector(`option[value="${r.building_id}"]`)) {
    // Building was deactivated after this room was created — keep it selectable so saving doesn't silently reassign the room.
    const opt = document.createElement('option');
    opt.value = r.building_id;
    opt.textContent = (r.building_name || 'Current building') + ' (inactive)';
    opt.setAttribute('data-temp', '1');
    buildingSelect.appendChild(opt);
  }
  buildingSelect.value = r.building_id || '';
  document.getElementById('fRoomNumber').value = r.room_number || '';
  document.getElementById('fFloor').value = r.floor || '';
  document.getElementById('fDepartment').value = r.department || '';
  document.getElementById('fRoomDescription').value = r.room_description || '';
  document.getElementById('fOwnerName').value = r.room_owner_name || '';
  document.getElementById('fOwnerContact').value = r.room_owner_contact || '';
  document.getElementById('fNotes').value = r.notes || '';
  document.getElementById('roomModal').style.display = 'flex';
}

function closeRoomModal() {
  document.getElementById('roomModal').style.display = 'none';
}

async function saveRoom() {
  const id = document.getElementById('roomId').value;
  const payload = {
    building_id: document.getElementById('fBuilding2').value,
    room_number: document.getElementById('fRoomNumber').value.trim(),
    floor: document.getElementById('fFloor').value.trim() || null,
    department: document.getElementById('fDepartment').value.trim() || null,
    room_description: document.getElementById('fRoomDescription').value.trim() || null,
    room_owner_name: document.getElementById('fOwnerName').value.trim() || null,
    room_owner_contact: document.getElementById('fOwnerContact').value.trim() || null,
    notes: document.getElementById('fNotes').value.trim() || null,
  };
  try {
    if (id) {
      await API.put(APP_URL + `/api/rooms/detail.php?id=${id}`, payload);
      showToast('Room updated', 'success');
    } else {
      await API.post(APP_URL + '/api/rooms/index.php', payload);
      showToast('Room created', 'success');
    }
    closeRoomModal();
    loadRooms(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function archiveRoom(id, roomNumber) {
  if (!confirm(`Archive room ${roomNumber}?`)) return;
  try {
    await API.delete(APP_URL + `/api/rooms/detail.php?id=${id}`);
    showToast('Room archived', 'success');
    loadRooms(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function restoreRoom(id, roomNumber) {
  if (!confirm(`Restore room ${roomNumber}?`)) return;
  try {
    await API.post(APP_URL + '/api/archive/restore.php', { entity: 'rooms', id });
    showToast('Room restored', 'success');
    loadRooms(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function exportRooms(format) {
  const params = new URLSearchParams({ format, search: document.getElementById('searchInput').value });
  window.open(`${APP_URL}/api/reports/rooms.php?${params.toString()}`, '_blank');
}

async function importRooms(file) {
  if (!file) return;
  const fd = new FormData();
  fd.append('file', file);
  fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
  const panel = document.getElementById('importResultsPanel');
  try {
    const res = await fetch(APP_URL + '/api/rooms/import.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    const json = await res.json();
    if (!json.success) {
      renderImportResults(panel, false, json.message, json.errors || [], json.data);
      loadRooms(1);
      return;
    }
    renderImportResults(panel, true, json.message, [], null);
    loadRooms(1);
  } catch (e) {
    renderImportResults(panel, false, e.message, [], null);
  }
  document.getElementById('importFile').value = '';
}

function renderImportResults(panel, success, message, errors, headerInfo) {
  let html = `<div class="card-header"><div class="card-title" style="color:${success ? 'var(--status-active)' : 'var(--status-danger)'};">
    <i class="bi ${success ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'}"></i> ${esc(message)}
  </div><button class="btn btn-ghost btn-sm btn-icon" onclick="document.getElementById('importResultsPanel').style.display='none'"><i class="bi bi-x-lg"></i></button></div>`;
  if (headerInfo) {
    html += `<div class="card-body" style="font-size:.8rem;">
      <div><strong>Expected headers:</strong> ${esc(headerInfo.expected.join(', '))}</div>
      <div><strong>Received headers:</strong> ${esc((headerInfo.received || []).join(', '))}</div>
    </div>`;
  } else if (errors.length) {
    html += `<div class="card-body" style="max-height:220px;overflow-y:auto;font-size:.8rem;">
      <ul style="margin:0;padding-left:18px;">${errors.map(e => `<li>${esc(e)}</li>`).join('')}</ul>
    </div>`;
  }
  panel.innerHTML = html;
  panel.style.display = 'block';
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }
function escAttr(s) { return (s ?? '').replace(/'/g, "\\'"); }

document.addEventListener('DOMContentLoaded', () => {
  const params = new URLSearchParams(window.location.search);
  const search = params.get('search');
  const buildingId = params.get('building_id');
  if (search) document.getElementById('searchInput').value = search;
  if (buildingId) document.getElementById('filterBuilding').value = buildingId;
  loadRooms(1);
});
JS;

require_once __DIR__ . '/../partials/footer.php';
