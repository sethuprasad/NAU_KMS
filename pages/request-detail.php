<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};

Auth::require(['system_admin', 'key_admin']);

$pageTitle  = 'Request Detail';
$activePage = 'requests';
$currentRole = Auth::user()['role'] ?? '';
$requestId  = $_GET['id'] ?? '';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Request <span id="hdrReqNum">…</span></div>
      <div class="page-subtitle" id="hdrSubtitle">Loading…</div>
    </div>
    <a class="btn btn-ghost btn-sm" href="<?= APP_URL ?>/pages/requests.php"><i class="bi bi-arrow-left"></i> Back to Requests</a>
  </div>

  <div id="alertBox" class="alert alert-warning" style="display:none;margin-bottom:16px;">
    <i class="bi bi-exclamation-triangle-fill alert-icon"></i><div id="alertText"></div>
  </div>

  <div class="grid-2-1">
    <div>
      <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><div class="card-title"><div class="card-title-icon"><i class="bi bi-person-vcard-fill"></i></div> Requester &amp; Reporting Info</div></div>
        <div class="card-body" id="detailInfo" style="padding:20px;"></div>
      </div>

      <div class="card" style="margin-bottom:20px;" id="keyItemsCard">
        <div class="card-header"><div class="card-title"><div class="card-title-icon"><i class="bi bi-key-fill"></i></div> Key Item(s)</div></div>
        <div style="overflow-x:auto;"><table class="data-table" id="keyItemsTable"><thead><tr><th>Building</th><th>Room</th><th>Key Type</th><th>Duration</th><th>Status</th><th>Allocated Key</th><th>Action</th></tr></thead><tbody></tbody></table></div>
      </div>

      <div class="card" style="margin-bottom:20px;" id="accessItemsCard">
        <div class="card-header"><div class="card-title"><div class="card-title-icon"><i class="bi bi-door-open-fill"></i></div> Access Area(s)</div></div>
        <div style="overflow-x:auto;"><table class="data-table" id="accessItemsTable"><thead><tr><th>Type</th><th>Building</th><th>Area</th><th>Permanent</th><th>Status</th><th>Action</th></tr></thead><tbody></tbody></table></div>
      </div>

      <div class="card">
        <div class="card-header"><div class="card-title"><div class="card-title-icon"><i class="bi bi-clock-history"></i></div> Approval Timeline</div></div>
        <div class="card-body workflow-steps" id="timeline" style="padding:20px;"></div>
      </div>
    </div>

    <div>
      <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><div class="card-title"><div class="card-title-icon"><i class="bi bi-gear-fill"></i></div> Actions</div></div>
        <div class="card-body" style="padding:20px;display:flex;flex-direction:column;gap:10px;" id="actionsPanel">
          <p style="color:var(--text-muted);font-size:.85rem;">Loading available actions…</p>
        </div>
      </div>
    </div>
  </div>
</main>

<div id="commentModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:3000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:var(--radius-lg);padding:28px;width:100%;max-width:480px;box-shadow:var(--shadow-lg);">
    <h3 id="commentModalTitle" style="font-size:1.1rem;margin-bottom:14px;">Comment</h3>
    <div class="form-group"><label class="form-label" id="commentModalLabel">Comments</label><textarea class="form-control" id="commentModalText" rows="4"></textarea></div>
    <div style="display:flex;gap:10px;justify-content:flex-end;">
      <button class="btn btn-ghost" onclick="closeCommentModal()">Cancel</button>
      <button class="btn btn-primary" id="commentModalConfirm">Confirm</button>
    </div>
  </div>
</div>

<?php
$requestIdJson = json_encode($requestId);
$currentRoleJson = json_encode($currentRole);
$inlineScript = <<<JS
const REQUEST_ID = {$requestIdJson};
const CURRENT_USER_ROLE = {$currentRoleJson};
JS;
$inlineScript .= <<<'JS'

const STATUS_LABELS = {
  submitted: 'Submitted', pending_supervisor: 'Pending Supervisor', supervisor_approved: 'Supervisor Approved',
  rejected: 'Rejected', pending_admin: 'Pending Admin', more_info_requested: 'More Info Requested',
  approved: 'Approved', key_ready: 'Key Ready', card_ready: 'Card Ready', completed: 'Completed', closed: 'Closed',
};
let currentRequest = null;

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

async function loadDetail() {
  try {
    const res = await API.get(APP_URL + '/api/requests/detail.php?id=' + encodeURIComponent(REQUEST_ID));
    currentRequest = res.data;
    render(res.data);
  } catch (e) {
    document.getElementById('alertText').textContent = e.message;
    document.getElementById('alertBox').style.display = 'flex';
  }
}

function render(r) {
  document.getElementById('hdrReqNum').textContent = r.request_number;
  document.getElementById('hdrSubtitle').textContent = `${r.request_type.toUpperCase()} · ${STATUS_LABELS[r.status] || r.status} · submitted ${new Date(r.submitted_at).toLocaleString()}`;

  document.getElementById('detailInfo').innerHTML = `
    <div class="grid-2">
      <div><strong>Requester:</strong> ${esc(r.requester_name)}</div>
      <div><strong>Employee ID:</strong> ${esc(r.requester_employee_id)}</div>
      <div><strong>Email:</strong> ${esc(r.requester_email)}</div>
      <div><strong>Phone:</strong> ${esc(r.requester_phone || '—')}</div>
      <div><strong>Department:</strong> ${esc(r.requester_department || '—')}</div>
      <div><strong>Job Title:</strong> ${esc(r.requester_job_title || '—')}</div>
      <div><strong>Supervisor:</strong> ${esc(r.supervisor_name)}</div>
      <div><strong>Supervisor Email:</strong> ${esc(r.supervisor_email)}</div>
      <div><strong>Duration:</strong> ${esc(r.duration_type)}</div>
      <div><strong>Urgency:</strong> ${esc(r.urgency)}</div>
      <div><strong>Required Dates:</strong> ${esc(r.required_start_date || '—')} to ${esc(r.required_end_date || '—')}</div>
    </div>
    <div style="margin-top:12px;"><strong>Reason:</strong> ${esc(r.reason || '—')}</div>
    <div style="margin-top:6px;"><strong>Business Justification:</strong> ${esc(r.business_justification || '—')}</div>
    ${r.attachments.length ? `<div style="margin-top:12px;"><strong>Attachments:</strong> ${r.attachments.map(a => esc(a.original_name)).join(', ')}</div>` : ''}
  `;

  document.getElementById('keyItemsCard').style.display = r.key_items.length ? 'block' : 'none';
  document.querySelector('#keyItemsTable tbody').innerHTML = r.key_items.map(i => `
    <tr>
      <td>${esc(i.building_name || '—')}</td>
      <td>${esc(i.notes || i.room_number || '—')}</td>
      <td>${esc(i.key_type_name || '—')}</td>
      <td>${esc(i.duration_type)}</td>
      <td><span class="badge badge-${i.status === 'issued' ? 'issued' : (i.status === 'approved' ? 'approved' : 'pending')}">${esc(i.status)}</span></td>
      <td>${esc(i.allocated_key_number || '—')}</td>
      <td>${r.status === 'pending_admin' && i.status === 'pending' ? `<button class="btn btn-outline btn-sm" onclick="openKeyPicker('${i.id}', '${i.building_id || ''}')">Allocate Key</button>` : '—'}</td>
    </tr>`).join('') || '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">None</td></tr>';

  document.getElementById('accessItemsCard').style.display = r.access_items.length ? 'block' : 'none';
  document.querySelector('#accessItemsTable tbody').innerHTML = r.access_items.map(i => `
    <tr>
      <td>${esc(i.permission_type_name || '—')}</td>
      <td>${esc(i.building_name || '—')}</td>
      <td>${esc(i.area_description || i.room_number || '—')}</td>
      <td>${i.is_permanent ? 'Yes' : 'No (' + (i.end_date || '—') + ')'}</td>
      <td><span class="badge badge-${i.status === 'approved' ? 'approved' : (i.status === 'rejected' ? 'rejected' : 'pending')}">${esc(i.status)}</span></td>
      <td>${r.status === 'pending_admin' && i.status === 'pending' ? `<button class="btn btn-ghost btn-sm" onclick="removeAccessItem('${i.id}')"><i class="bi bi-x-lg"></i></button>` : '—'}</td>
    </tr>`).join('') || '<tr><td colspan="6" style="text-align:center;color:var(--text-muted);">None</td></tr>';

  document.getElementById('timeline').innerHTML = r.status_history.map(h => `
    <div class="wf-step">
      <div class="wf-dot"></div>
      <div class="wf-content">
        <div class="wf-title">${STATUS_LABELS[h.to_status] || h.to_status}</div>
        <div class="wf-meta">${new Date(h.created_at).toLocaleString()} · ${esc(h.changed_by_role || '')}${h.note ? ' — ' + esc(h.note) : ''}</div>
      </div>
    </div>`).join('') + r.approvals.map(a => `
    <div class="wf-step">
      <div class="wf-dot"></div>
      <div class="wf-content">
        <div class="wf-title">${esc(a.step)} · ${esc(a.action)}</div>
        <div class="wf-meta">${new Date(a.created_at).toLocaleString()} · ${esc(a.actor_display_name || a.actor_email)}${a.comments ? ' — ' + esc(a.comments) : ''}</div>
      </div>
    </div>`).join('');

  renderActions(r);
}

function renderActions(r) {
  const panel = document.getElementById('actionsPanel');
  let html = '';

  if (r.status === 'pending_admin') {
    const allItemsResolved = r.key_items.every(i => i.status !== 'pending') && r.access_items.every(i => i.status !== 'pending');
    html += `<button class="btn btn-success" onclick="approveRequest()" ${allItemsResolved || !r.key_items.length ? '' : 'title="Allocate a key for each pending key item first"'}><i class="bi bi-check-lg"></i> Finalize Approval</button>`;
    html += `<button class="btn btn-danger" onclick="openCommentModal('Reject Request', 'Reason for rejection', doReject)"><i class="bi bi-x-lg"></i> Reject</button>`;
    html += `<button class="btn btn-ghost" onclick="openCommentModal('Request More Information', 'What is needed?', doMoreInfo)"><i class="bi bi-question-circle"></i> Request More Info</button>`;
  }

  if (['submitted','pending_supervisor','more_info_requested'].includes(r.status) && CURRENT_USER_ROLE === 'system_admin') {
    html += `<hr style="border:none;border-top:1px solid var(--border-color);margin:6px 0;">`;
    html += `<button class="btn btn-gold" onclick="openCommentModal('Emergency Override', 'Justification (required)', doOverride)"><i class="bi bi-lightning-fill"></i> Emergency Override (Skip Supervisor)</button>`;
  }

  if (!['completed','closed','rejected'].includes(r.status)) {
    html += `<hr style="border:none;border-top:1px solid var(--border-color);margin:6px 0;">`;
    html += `<button class="btn btn-outline btn-sm" onclick="openAddAccessItemModal()"><i class="bi bi-plus-lg"></i> Grant Additional Access Area</button>`;
  }

  if (!html) html = '<p style="color:var(--text-muted);font-size:.85rem;">No actions available at this stage.</p>';
  panel.innerHTML = html;
}

let commentCallback = null;
function openCommentModal(title, label, cb) {
  document.getElementById('commentModalTitle').textContent = title;
  document.getElementById('commentModalLabel').textContent = label;
  document.getElementById('commentModalText').value = '';
  commentCallback = cb;
  document.getElementById('commentModal').style.display = 'flex';
}
function closeCommentModal() { document.getElementById('commentModal').style.display = 'none'; }
document.getElementById('commentModalConfirm').addEventListener('click', () => { if (commentCallback) commentCallback(document.getElementById('commentModalText').value.trim()); });

async function doReject(comments) {
  try {
    await API.post(APP_URL + '/api/requests/reject.php', { request_id: REQUEST_ID, comments });
    closeCommentModal(); showToast('Request rejected', 'success'); loadDetail();
  } catch (e) { showToast(e.message, 'warning'); }
}
async function doMoreInfo(comments) {
  try {
    await API.post(APP_URL + '/api/requests/more-info.php', { request_id: REQUEST_ID, comments });
    closeCommentModal(); showToast('Requester notified', 'success'); loadDetail();
  } catch (e) { showToast(e.message, 'warning'); }
}
async function doOverride(comments) {
  if (!comments) { showToast('A justification is required', 'warning'); return; }
  try {
    await API.post(APP_URL + '/api/requests/override.php', { request_id: REQUEST_ID, comments, key_allocations: [], access_item_ids: [] });
    closeCommentModal(); showToast('Override applied', 'success'); loadDetail();
  } catch (e) { showToast(e.message, 'warning'); }
}

async function approveRequest() {
  try {
    await API.post(APP_URL + '/api/requests/approve.php', { request_id: REQUEST_ID, key_allocations: [], access_item_ids: [] });
    showToast('Request approved', 'success'); loadDetail();
  } catch (e) { showToast(e.message, 'warning'); }
}

async function removeAccessItem(itemId) {
  if (!confirm('Remove this access area from the request?')) return;
  try {
    await API.post(APP_URL + '/api/requests/modify.php', { request_id: REQUEST_ID, action: 'remove_access_item', item_id: itemId });
    showToast('Access area removed', 'success'); loadDetail();
  } catch (e) { showToast(e.message, 'warning'); }
}

async function openKeyPicker(itemId, buildingId) {
  try {
    const params = new URLSearchParams({ status: 'available', per_page: 50 });
    if (buildingId) params.set('building_id', buildingId);
    const res = await API.get(APP_URL + '/api/keys/index.php?' + params.toString());
    const keys = res.data || [];
    if (!keys.length) { showToast('No available keys found for this building', 'warning'); return; }
    const choice = prompt('Available keys:\n' + keys.map((k, i) => `${i + 1}. ${k.key_number}${k.description ? ' — ' + k.description : ''}`).join('\n') + '\n\nEnter the number of the key to allocate:');
    const idx = parseInt(choice, 10) - 1;
    if (isNaN(idx) || !keys[idx]) return;
    await API.post(APP_URL + '/api/requests/approve.php', { request_id: REQUEST_ID, key_allocations: [{ item_id: itemId, key_id: keys[idx].id }], access_item_ids: [] });
    showToast('Key allocated and issued', 'success'); loadDetail();
  } catch (e) { showToast(e.message, 'warning'); }
}

function openAddAccessItemModal() {
  const buildingName = prompt('Building name (as currently spelled in the system) for the additional access area:');
  if (!buildingName) return;
  const area = prompt('Room / area description:') || '';
  API.post(APP_URL + '/api/requests/modify.php', {
    request_id: REQUEST_ID, action: 'add_access_item',
    item: { area_description: (buildingName + ' — ' + area).trim(), is_permanent: true },
  }).then(() => { showToast('Access area added', 'success'); loadDetail(); }).catch(e => showToast(e.message, 'warning'));
}

loadDetail();
JS;
require_once __DIR__ . '/../partials/footer.php';
