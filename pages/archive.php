<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\Auth;

Auth::require(['system_admin']);

$pageTitle  = 'Archive Manager';
$activePage = 'archive';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Archive Manager</div>
      <div class="page-subtitle">All archived rooms, keys, and key holders in one place. Restore is System Administrator only.</div>
    </div>
  </div>

  <div class="module-tabs">
    <button class="module-tab active" onclick="showArchiveTab('rooms', this)">Rooms <span id="countRooms" class="badge badge-inactive"></span></button>
    <button class="module-tab" onclick="showArchiveTab('keys', this)">Keys <span id="countKeys" class="badge badge-inactive"></span></button>
    <button class="module-tab" onclick="showArchiveTab('holders', this)">Key Holders <span id="countHolders" class="badge badge-inactive"></span></button>
  </div>

  <div id="tab-rooms" class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-building"></i> Archived Rooms</div></div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Room</th><th>Building</th><th>Department</th><th>Archived At</th><th></th></tr></thead>
        <tbody id="roomsBody"><tr><td colspan="5" style="text-align:center;padding:30px;color:var(--text-muted);">Loading…</td></tr></tbody>
      </table>
    </div>
  </div>

  <div id="tab-keys" class="card" style="display:none;">
    <div class="card-header"><div class="card-title"><i class="bi bi-key-fill"></i> Archived Keys</div></div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Key Number</th><th>Type</th><th>Building</th><th>Archived At</th><th></th></tr></thead>
        <tbody id="keysBody"><tr><td colspan="5" style="text-align:center;padding:30px;color:var(--text-muted);">Loading…</td></tr></tbody>
      </table>
    </div>
  </div>

  <div id="tab-holders" class="card" style="display:none;">
    <div class="card-header"><div class="card-title"><i class="bi bi-person-badge-fill"></i> Archived Key Holders</div></div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Name</th><th>NAU ID</th><th>Classification</th><th></th></tr></thead>
        <tbody id="holdersBody"><tr><td colspan="4" style="text-align:center;padding:30px;color:var(--text-muted);">Loading…</td></tr></tbody>
      </table>
    </div>
  </div>
</main>

<?php
$inlineScript = <<<'JS'
function showArchiveTab(name, btn) {
  document.querySelectorAll('.module-tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');
  ['rooms', 'keys', 'holders'].forEach(t => {
    document.getElementById('tab-' + t).style.display = t === name ? 'block' : 'none';
  });
}

async function loadArchive() {
  try {
    const res = await API.get(APP_URL + '/api/archive/index.php');
    const { rooms, keys, holders } = res.data;

    document.getElementById('countRooms').textContent = rooms.length;
    document.getElementById('countKeys').textContent = keys.length;
    document.getElementById('countHolders').textContent = holders.length;

    document.getElementById('roomsBody').innerHTML = rooms.length ? rooms.map(r => `<tr>
        <td><strong>${esc(r.room_number)}</strong>${r.room_description ? ' — ' + esc(r.room_description) : ''}</td>
        <td>${esc(r.building_name || '—')}</td>
        <td>${esc(r.department || '—')}</td>
        <td>${esc((r.archived_at || '').substring(0, 10))}</td>
        <td><button class="btn btn-ghost btn-sm" onclick="restoreRecord('rooms','${r.id}','${escAttr(r.room_number)}')"><i class="bi bi-arrow-counterclockwise"></i> Restore</button></td>
      </tr>`).join('') : emptyRow(5, 'No archived rooms.');

    document.getElementById('keysBody').innerHTML = keys.length ? keys.map(k => `<tr>
        <td><strong>${esc(k.key_number)}</strong></td>
        <td>${esc(k.key_type_name || '—')}</td>
        <td>${esc(k.building_name || '—')}</td>
        <td>${esc((k.archived_at || '').substring(0, 10))}</td>
        <td><button class="btn btn-ghost btn-sm" onclick="restoreRecord('keys','${k.id}','${escAttr(k.key_number)}')"><i class="bi bi-arrow-counterclockwise"></i> Restore</button></td>
      </tr>`).join('') : emptyRow(5, 'No archived keys.');

    document.getElementById('holdersBody').innerHTML = holders.length ? holders.map(h => `<tr>
        <td><strong>${esc(h.name)}</strong></td>
        <td>${esc(h.nau_id)}</td>
        <td><span class="badge badge-info">${esc(h.classification)}</span></td>
        <td><button class="btn btn-ghost btn-sm" onclick="restoreRecord('holders','${h.id}','${escAttr(h.name)}')"><i class="bi bi-arrow-counterclockwise"></i> Restore</button></td>
      </tr>`).join('') : emptyRow(4, 'No archived key holders.');
  } catch (e) {
    showToast('Failed to load archive: ' + e.message, 'warning');
  }
}

function emptyRow(colspan, text) {
  return `<tr><td colspan="${colspan}"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">${text}</div></div></td></tr>`;
}

async function restoreRecord(entity, id, label) {
  if (!confirm(`Restore ${label}? It will reappear in normal (non-archived) views.`)) return;
  try {
    await API.post(APP_URL + '/api/archive/restore.php', { entity, id });
    showToast('Restored', 'success');
    loadArchive();
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }
function escAttr(s) { return (s ?? '').replace(/'/g, "\\'"); }

document.addEventListener('DOMContentLoaded', loadArchive);
JS;

require_once __DIR__ . '/../partials/footer.php';
