<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};
use App\Models\{Building, KeyType};

Auth::require(['system_admin', 'key_admin']);

$pageTitle   = 'Key Inventory';
$activePage  = 'inventory';
$currentRole = Auth::user()['role'] ?? '';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';

$buildings       = Building::all();
$keyTypes        = KeyType::all();
$activeBuildings = Building::activeList();
$activeKeyTypes  = KeyType::activeList();
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Key Inventory</div>
      <div class="page-subtitle" id="inventorySubtitle">Loading inventory…</div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <div class="dropdown">
        <button class="btn btn-ghost btn-sm" onclick="toggleDrop('exportDrop')">
          <i class="bi bi-download"></i> Export <i class="bi bi-chevron-down" style="font-size:.65rem;"></i>
        </button>
        <div class="dropdown-menu" id="exportDrop">
          <button class="dropdown-item" onclick="exportInventory('csv')"><i class="bi bi-filetype-csv"></i> Export CSV</button>
          <button class="dropdown-item" onclick="exportInventory('excel')"><i class="bi bi-file-earmark-excel"></i> Export Excel</button>
          <button class="dropdown-item" onclick="exportInventory('pdf')"><i class="bi bi-file-earmark-pdf"></i> Export PDF Summary</button>
        </div>
      </div>
      <button class="btn btn-ghost btn-sm" onclick="window.open(APP_URL + '/api/keys/template.php', '_blank')">
        <i class="bi bi-file-earmark-arrow-down"></i> Download Template
      </button>
      <button class="btn btn-ghost btn-sm" onclick="document.getElementById('importFile').click()">
        <i class="bi bi-upload"></i> Import (CSV/Excel)
      </button>
      <input type="file" id="importFile" accept=".csv,.xlsx,.xls" style="display:none;" onchange="importInventory(this.files[0])">
      <button class="btn btn-primary btn-sm" onclick="openAddKeyModal()">
        <i class="bi bi-plus-lg"></i> Add Key
      </button>
    </div>
  </div>

  <div id="importResultsPanel" class="card" style="display:none;margin-bottom:16px;"></div>

  <div class="stats-grid" id="statsGrid" style="grid-template-columns:repeat(5,1fr);">
    <div class="stat-card"><div class="stat-value">—</div><div class="stat-label">Loading…</div></div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <div class="card-title-icon"><i class="bi bi-archive-fill"></i></div>
        All Keys <span id="keyCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span>
      </div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <div class="search-bar">
          <i class="bi bi-search"></i>
          <input type="text" id="searchInput" placeholder="Search keys, rooms, buildings…" oninput="debounceLoad()">
        </div>
        <select class="form-control" id="filterBuilding" style="width:auto;" onchange="loadKeys()">
          <option value="">All Buildings</option>
          <?php foreach ($buildings as $b): ?>
            <option value="<?= htmlspecialchars($b['id']) ?>"><?= htmlspecialchars($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="form-control" id="filterType" style="width:auto;" onchange="loadKeys()">
          <option value="">All Types</option>
          <?php foreach ($keyTypes as $t): ?>
            <option value="<?= htmlspecialchars($t['id']) ?>"><?= htmlspecialchars($t['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="form-control" id="filterStatus" style="width:auto;" onchange="loadKeys()">
          <option value="">All Statuses</option>
          <option value="available">Available</option>
          <option value="assigned">Assigned</option>
          <option value="lost">Lost</option>
          <option value="damaged">Damaged</option>
          <option value="retired">Retired</option>
        </select>
        <label style="display:flex;align-items:center;gap:6px;font-size:.8rem;color:var(--text-secondary);white-space:nowrap;">
          <input type="checkbox" id="filterArchived" onchange="loadKeys()"> Show Archived
        </label>
      </div>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead>
          <tr><th>Key No.</th><th>Type</th><th>Room</th><th>Building</th><th>Status</th><th>Current Holder</th><th>Actions</th></tr>
        </thead>
        <tbody id="keyTableBody">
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

<!-- Add/Edit Key Modal -->
<div id="keyModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;box-shadow:var(--shadow-lg);">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
      <h3 id="modalTitle" style="font-size:1.1rem;">Add Key</h3>
      <button onclick="closeKeyModal()" style="background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--text-secondary);"><i class="bi bi-x-lg"></i></button>
    </div>
    <?= Csrf::field() ?>
    <input type="hidden" id="keyId">
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Key Number <span class="required">*</span></label>
        <input class="form-control" type="text" id="fKeyNumber" placeholder="e.g. RK-214A">
      </div>
      <div class="form-group">
        <label class="form-label">Key Type <span class="required">*</span></label>
        <select class="form-control" id="fKeyType">
          <?php foreach ($activeKeyTypes as $t): ?>
            <option value="<?= htmlspecialchars($t['id']) ?>"><?= htmlspecialchars($t['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Building</label>
        <select class="form-control" id="fBuilding" onchange="loadRoomsForBuilding()">
          <option value="">None</option>
          <?php foreach ($activeBuildings as $b): ?>
            <option value="<?= htmlspecialchars($b['id']) ?>"><?= htmlspecialchars($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Room</label>
        <select class="form-control" id="fRoom"><option value="">None</option></select>
      </div>
    </div>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Barcode Value</label>
        <input class="form-control" type="text" id="fBarcode" placeholder="Optional">
      </div>
      <div class="form-group">
        <label class="form-label">Storage Cabinet</label>
        <input class="form-control" type="text" id="fCabinet" placeholder="e.g. Cabinet A-1">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Description</label>
      <input class="form-control" type="text" id="fDescription">
    </div>
    <div class="form-group">
      <label class="form-label">Notes</label>
      <textarea class="form-control" id="fNotes" rows="2"></textarea>
    </div>
    <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px;">
      <button class="btn btn-ghost" onclick="closeKeyModal()">Cancel</button>
      <button class="btn btn-primary" onclick="saveKey()"><i class="bi bi-check-lg"></i> Save Key</button>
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
  debounceTimer = setTimeout(() => loadKeys(1), 350);
}

async function loadStats() {
  try {
    const res = await API.get(APP_URL + '/api/keys/stats.php');
    const s = res.data;
    document.getElementById('statsGrid').innerHTML = `
      ${statCard('Total Keys', s.grand_total, 'bi-key-fill', '#003865', '#e8f0f8')}
      ${statCard('Available', s.total_available, 'bi-check-circle-fill', '#10b981', '#dcfce7')}
      ${statCard('Assigned', s.total_assigned, 'bi-person-fill', '#3b82f6', '#dbeafe')}
      ${statCard('Lost', s.total_lost, 'bi-question-circle-fill', '#ef4444', '#fee2e2')}
      ${statCard('Retired', s.total_retired, 'bi-archive-fill', '#94a3b8', '#f1f5f9')}
    `;
  } catch (e) { /* non-fatal */ }
}

function statCard(label, value, icon, accent, bg) {
  return `<div class="stat-card" style="--stat-accent:${accent};--stat-icon-bg:${bg};">
    <div class="stat-icon-wrap"><i class="bi ${icon}"></i></div>
    <div><div class="stat-value">${value ?? 0}</div><div class="stat-label">${label}</div></div>
  </div>`;
}

async function loadKeys(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    page, per_page: 25,
    search: document.getElementById('searchInput').value,
    building_id: document.getElementById('filterBuilding').value,
    key_type_id: document.getElementById('filterType').value,
    status: document.getElementById('filterStatus').value,
    include_archived: document.getElementById('filterArchived').checked ? '1' : '0',
  });
  const tbody = document.getElementById('keyTableBody');
  tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:40px;color:var(--text-muted);">Loading…</td></tr>';

  try {
    const res = await API.get(APP_URL + '/api/keys/index.php?' + params.toString());
    document.getElementById('inventorySubtitle').textContent = `${res.meta.total} key(s) in inventory`;
    document.getElementById('keyCount').textContent = `(${res.meta.total})`;

    if (!res.data.length) {
      tbody.innerHTML = '<tr><td colspan="7"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No keys found</div><div class="empty-state-text">Try adjusting your filters.</div></div></td></tr>';
    } else {
      tbody.innerHTML = res.data.map(rowHtml).join('');
    }
    renderPagination(res.meta);
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--status-danger);">${e.message}</td></tr>`;
  }
}

function rowHtml(k) {
  const badgeClass = { available: 'badge-active', assigned: 'badge-info', lost: 'badge-danger', damaged: 'badge-warning', retired: 'badge-retired' }[k.status] || 'badge-inactive';
  const archived = !!k.is_archived;
  const historyBtn = `<button class="btn btn-ghost btn-sm btn-icon" onclick="viewKeyHistory('${k.id}','${escAttr(k.key_number)}')" title="Assignment History"><i class="bi bi-clock-history"></i></button>`;
  let actions;
  if (archived) {
    actions = (CURRENT_USER_ROLE === 'system_admin'
      ? `<button class="btn btn-ghost btn-sm btn-icon" onclick="restoreKey('${k.id}','${escAttr(k.key_number)}')" title="Restore"><i class="bi bi-arrow-counterclockwise"></i></button>`
      : `<span style="color:var(--text-muted);font-size:.75rem;">Archived</span>`) + historyBtn;
  } else if (k.status === 'lost' || k.status === 'damaged') {
    actions = `<button class="btn btn-ghost btn-sm" onclick="restoreKeyAvailable('${k.id}','${escAttr(k.key_number)}')" title="Mark available again"><i class="bi bi-check2-circle"></i> Restore to Available</button>
       <button class="btn btn-ghost btn-sm btn-icon" onclick='editKey(${JSON.stringify(k)})' title="Edit"><i class="bi bi-pencil"></i></button>${historyBtn}`;
  } else {
    const pickupBtn = k.status === 'available'
      ? `<button class="btn btn-ghost btn-sm btn-icon" onclick="notifyPickup('${k.id}','${escAttr(k.key_number)}')" title="Notify Ready for Pickup"><i class="bi bi-envelope-fill"></i></button>`
      : '';
    actions = `<button class="btn btn-ghost btn-sm btn-icon" onclick='editKey(${JSON.stringify(k)})' title="Edit"><i class="bi bi-pencil"></i></button>
       <button class="btn btn-ghost btn-sm btn-icon" onclick="archiveKey('${k.id}','${escAttr(k.key_number)}')" title="Archive"><i class="bi bi-archive"></i></button>${pickupBtn}${historyBtn}`;
  }
  return `<tr${archived ? ' style="opacity:.6;"' : ''}>
    <td><strong>${esc(k.key_number)}</strong>${archived ? ' <span class="badge badge-inactive">Archived</span>' : ''}</td>
    <td>${esc(k.key_type_name || '—')}</td>
    <td>${esc(k.room_number || '—')}</td>
    <td>${esc(k.building_name || '—')}</td>
    <td><span class="badge ${badgeClass}">${esc(k.status)}</span></td>
    <td>${esc(k.current_holder_name || '—')}</td>
    <td>${actions}</td>
  </tr>`;
}

async function viewKeyHistory(id, keyNumber) {
  const modal = document.getElementById('historyModal');
  document.getElementById('historyModalTitle').textContent = `Assignment History — Key ${keyNumber}`;
  document.getElementById('historyModalBody').innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:20px;">Loading…</p>';
  modal.style.display = 'flex';
  try {
    const res = await API.get(APP_URL + `/api/assignments/index.php?key_id=${id}&per_page=100`);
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
  body.innerHTML = `<table class="data-table"><thead><tr><th>Holder</th><th>Type</th><th>Status</th><th>Issued</th><th>Due</th><th>Returned</th></tr></thead><tbody>
    ${rows.map(a => {
      const status = a.is_overdue ? 'overdue' : a.status;
      return `<tr>
        <td>${esc(a.holder_name)}</td>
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

async function notifyPickup(keyId, keyNumber) {
  const query = prompt(`Notify a key holder that ${keyNumber} is ready for pickup.\nEnter their name or NAU ID to search:`);
  if (!query) return;
  try {
    const res = await API.get(APP_URL + `/api/holders/index.php?search=${encodeURIComponent(query)}&per_page=5`);
    const matches = res.data;
    if (!matches.length) return showToast('No matching key holder found', 'warning');
    let holder = matches[0];
    if (matches.length > 1) {
      const pick = prompt('Multiple matches found:\n' + matches.map((h, i) => `${i + 1}. ${h.name} (${h.nau_id})`).join('\n') + '\nEnter a number:');
      const idx = parseInt(pick, 10) - 1;
      if (isNaN(idx) || !matches[idx]) return;
      holder = matches[idx];
    }
    await API.post(APP_URL + '/api/keys/notify-pickup.php', { key_id: keyId, key_holder_id: holder.id });
    showToast(`Pickup notification queued for ${holder.name}`, 'success');
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function restoreKeyAvailable(id, keyNumber) {
  if (!confirm(`Mark key ${keyNumber} as available again? Only do this once it's been recovered or repaired.`)) return;
  try {
    await API.post(APP_URL + `/api/keys/restore-available.php?id=${id}`, {});
    showToast('Key restored to available', 'success');
    loadStats();
    loadKeys(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function renderPagination(meta) {
  document.getElementById('paginationInfo').textContent =
    `Showing ${(meta.page - 1) * meta.per_page + 1}-${Math.min(meta.page * meta.per_page, meta.total)} of ${meta.total}`;
  const controls = document.getElementById('paginationControls');
  let html = '';
  html += `<button class="btn btn-ghost btn-sm" ${meta.page <= 1 ? 'disabled' : ''} onclick="loadKeys(${meta.page - 1})"><i class="bi bi-chevron-left"></i></button>`;
  html += `<button class="btn btn-ghost btn-sm" ${meta.page >= meta.total_pages ? 'disabled' : ''} onclick="loadKeys(${meta.page + 1})"><i class="bi bi-chevron-right"></i></button>`;
  controls.innerHTML = html;
}

async function loadRoomsForBuilding(preselectRoomId) {
  const buildingId = document.getElementById('fBuilding').value;
  const roomSelect = document.getElementById('fRoom');
  roomSelect.innerHTML = '<option value="">None</option>';
  if (!buildingId) return;
  try {
    const res = await API.get(APP_URL + `/api/rooms/index.php?building_id=${buildingId}&per_page=200`);
    res.data.forEach(r => {
      const opt = document.createElement('option');
      opt.value = r.id;
      opt.textContent = r.room_number + (r.room_description ? ' — ' + r.room_description : '');
      if (preselectRoomId && r.id === preselectRoomId) opt.selected = true;
      roomSelect.appendChild(opt);
    });
  } catch (e) { /* non-fatal */ }
}

function openAddKeyModal() {
  document.getElementById('modalTitle').textContent = 'Add Key';
  document.getElementById('keyId').value = '';
  document.querySelectorAll('#fKeyType option[data-temp], #fBuilding option[data-temp]').forEach(o => o.remove());
  ['fKeyNumber', 'fBarcode', 'fCabinet', 'fDescription', 'fNotes'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('fBuilding').value = '';
  document.getElementById('fRoom').innerHTML = '<option value="">None</option>';
  document.getElementById('keyModal').style.display = 'flex';
}

async function editKey(k) {
  document.getElementById('modalTitle').textContent = 'Edit Key';
  document.getElementById('keyId').value = k.id;
  document.getElementById('fKeyNumber').value = k.key_number || '';
  const typeSelect = document.getElementById('fKeyType');
  if (k.key_type_id && !typeSelect.querySelector(`option[value="${k.key_type_id}"]`)) {
    const opt = document.createElement('option');
    opt.value = k.key_type_id;
    opt.textContent = (k.key_type_name || 'Current type') + ' (inactive)';
    opt.setAttribute('data-temp', '1');
    typeSelect.appendChild(opt);
  }
  typeSelect.value = k.key_type_id || '';
  document.getElementById('fBarcode').value = k.barcode_value || '';
  document.getElementById('fCabinet').value = k.storage_cabinet || '';
  document.getElementById('fDescription').value = k.description || '';
  document.getElementById('fNotes').value = k.notes || '';
  const buildingSelect = document.getElementById('fBuilding');
  if (k.building_id && !buildingSelect.querySelector(`option[value="${k.building_id}"]`)) {
    const opt = document.createElement('option');
    opt.value = k.building_id;
    opt.textContent = (k.building_name || 'Current building') + ' (inactive)';
    opt.setAttribute('data-temp', '1');
    buildingSelect.appendChild(opt);
  }
  buildingSelect.value = k.building_id || '';
  await loadRoomsForBuilding(k.room_id);
  document.getElementById('keyModal').style.display = 'flex';
}

function closeKeyModal() {
  document.getElementById('keyModal').style.display = 'none';
}

async function saveKey() {
  const id = document.getElementById('keyId').value;
  const payload = {
    key_number: document.getElementById('fKeyNumber').value.trim(),
    key_type_id: document.getElementById('fKeyType').value,
    building_id: document.getElementById('fBuilding').value || null,
    room_id: document.getElementById('fRoom').value || null,
    barcode_value: document.getElementById('fBarcode').value.trim() || null,
    storage_cabinet: document.getElementById('fCabinet').value.trim() || null,
    description: document.getElementById('fDescription').value.trim() || null,
    notes: document.getElementById('fNotes').value.trim() || null,
  };
  try {
    if (id) {
      await API.put(APP_URL + `/api/keys/detail.php?id=${id}`, payload);
      showToast('Key updated', 'success');
    } else {
      await API.post(APP_URL + '/api/keys/index.php', payload);
      showToast('Key added to inventory', 'success');
    }
    closeKeyModal();
    loadStats();
    loadKeys(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function archiveKey(id, keyNumber) {
  if (!confirm(`Archive key ${keyNumber}? It can be restored later if needed.`)) return;
  try {
    await API.delete(APP_URL + `/api/keys/detail.php?id=${id}`);
    showToast('Key archived', 'success');
    loadStats();
    loadKeys(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function restoreKey(id, keyNumber) {
  if (!confirm(`Restore key ${keyNumber}?`)) return;
  try {
    await API.post(APP_URL + '/api/archive/restore.php', { entity: 'keys', id });
    showToast('Key restored', 'success');
    loadStats();
    loadKeys(currentPage);
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function exportInventory(format) {
  const params = new URLSearchParams({
    format,
    search: document.getElementById('searchInput').value,
    building_id: document.getElementById('filterBuilding').value,
    key_type_id: document.getElementById('filterType').value,
    status: document.getElementById('filterStatus').value,
  });
  window.open(`${APP_URL}/api/keys/export.php?${params.toString()}`, '_blank');
}

async function importInventory(file) {
  if (!file) return;
  const fd = new FormData();
  fd.append('file', file);
  fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
  const panel = document.getElementById('importResultsPanel');
  try {
    const res = await fetch(APP_URL + '/api/keys/import.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    const json = await res.json();
    if (!json.success) {
      renderImportResults(panel, false, json.message, json.errors || [], json.data);
      loadStats();
      loadKeys(1);
      return;
    }
    renderImportResults(panel, true, json.message, [], null);
    loadStats();
    loadKeys(1);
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
  loadStats();
  loadKeys(1);
});
JS;

require_once __DIR__ . '/../partials/footer.php';
