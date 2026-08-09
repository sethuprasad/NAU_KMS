<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';

use App\Helpers\Csrf;

// Public by design — no Auth::require() here. Anyone with the link may
// submit a request; the workflow's own approval steps (supervisor, then
// admin) are the gate, not a login wall.
$pageTitle = 'Submit a Request';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= Csrf::metaTag() ?>
<title>Submit a Request — NAU KMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/kms.css">
<script>const APP_URL = <?= json_encode(APP_URL) ?>;</script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script src="<?= APP_URL ?>/assets/js/api.js"></script>
</head>
<body>
<div class="portal-wrapper">
  <div class="portal-shell">
    <div class="portal-topbar">
      <div class="portal-brand">
        <div class="portal-brand-mark">KMS</div>
        <div class="portal-brand-text">NAU Key &amp; Access Request Portal</div>
      </div>
      <a class="portal-nav-link" href="<?= APP_URL ?>/portal/status.php"><i class="bi bi-search"></i> Check Request Status</a>
    </div>

    <div class="portal-card">
      <div class="portal-step-pill">Step 1 of 1</div>
      <h2 style="font-size:1.4rem;margin-bottom:4px;">Submit a Request</h2>
      <p style="color:var(--text-secondary);font-size:.875rem;margin-bottom:24px;">
        Use this form to request a physical key, building/room access permissions, or both. Your supervisor will
        be asked to approve the request before it reaches an administrator for final processing.
      </p>

      <div id="formAlert" class="alert alert-warning" style="display:none;margin-bottom:18px;">
        <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
        <div id="formAlertText"></div>
      </div>

      <form id="requestForm">
        <?= Csrf::field() ?>

        <h3 style="font-size:1rem;margin:0 0 12px;color:var(--nau-blue);">What are you requesting? <span class="required">*</span></h3>
        <div class="grid-3" style="margin-bottom:6px;">
          <label class="role-card" id="typeCard_key" style="cursor:pointer;">
            <input type="radio" name="request_type" value="key" style="margin-right:8px;"> Physical Key
          </label>
          <label class="role-card" id="typeCard_card" style="cursor:pointer;">
            <input type="radio" name="request_type" value="card" style="margin-right:8px;"> Access Card
          </label>
          <label class="role-card" id="typeCard_both" style="cursor:pointer;">
            <input type="radio" name="request_type" value="both" style="margin-right:8px;"> Both
          </label>
        </div>
        <p id="typePrompt" class="form-hint">Select an option above to continue.</p>

        <!--
          Fix 2: everything below is hidden until a request type is chosen,
          instead of showing every field all the time. The Key Item(s) /
          Access Area(s) subsections within this block additionally show
          only the one(s) relevant to the chosen type (existing behavior,
          preserved).
        -->
        <div id="restOfForm" style="display:none;">
          <hr style="border:none;border-top:1px solid var(--border-color);margin:24px 0;">

          <h3 style="font-size:1rem;margin:0 0 12px;color:var(--nau-blue);">Requester Information</h3>
          <div class="grid-2">
            <div class="form-group"><label class="form-label">Full Name <span class="required">*</span></label><input class="form-control" id="requester_name"></div>
            <div class="form-group"><label class="form-label">Employee ID <span class="required">*</span></label><input class="form-control" id="requester_employee_id"></div>
          </div>
          <div class="grid-2">
            <div class="form-group"><label class="form-label">Email <span class="required">*</span></label><input class="form-control" type="email" id="requester_email"></div>
            <div class="form-group"><label class="form-label">Phone</label><input class="form-control" id="requester_phone"></div>
          </div>
          <div class="grid-2">
            <div class="form-group"><label class="form-label">Department</label><input class="form-control" id="requester_department"></div>
            <div class="form-group"><label class="form-label">Job Title</label><input class="form-control" id="requester_job_title"></div>
          </div>

          <h3 style="font-size:1rem;margin:20px 0 12px;color:var(--nau-blue);">Reporting Information</h3>
          <div class="grid-2">
            <div class="form-group"><label class="form-label">Supervisor Name <span class="required">*</span></label><input class="form-control" id="supervisor_name"></div>
            <div class="form-group"><label class="form-label">Supervisor Email <span class="required">*</span></label><input class="form-control" type="email" id="supervisor_email"></div>
          </div>

          <h3 style="font-size:1rem;margin:20px 0 12px;color:var(--nau-blue);">Request Details</h3>
          <div class="grid-2">
            <div class="form-group"><label class="form-label">Temporary or Permanent</label>
              <select class="form-control" id="duration_type"><option value="permanent">Permanent</option><option value="temporary">Temporary</option></select>
            </div>
            <div class="form-group"><label class="form-label">Urgency</label>
              <select class="form-control" id="urgency">
                <option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="emergency">Emergency</option>
              </select>
            </div>
          </div>
          <div class="grid-2">
            <div class="form-group"><label class="form-label">Required Start Date</label><input class="form-control" type="date" id="required_start_date"></div>
            <div class="form-group"><label class="form-label">Required End Date</label><input class="form-control" type="date" id="required_end_date"></div>
          </div>
          <div class="form-group"><label class="form-label">Reason</label><input class="form-control" id="reason" placeholder="Brief reason for this request"></div>
          <div class="form-group"><label class="form-label">Business Justification</label><textarea class="form-control" id="business_justification" rows="3"></textarea></div>

          <div id="keySection" style="display:none;">
            <h3 style="font-size:1rem;margin:20px 0 4px;color:var(--nau-blue);">Physical Key(s) Requested</h3>
            <div id="keyItemsList"></div>
            <button type="button" class="btn btn-outline btn-sm" onclick="addKeyItem()"><i class="bi bi-plus-lg"></i> Add Key / Room</button>
          </div>

          <div id="accessSection" style="display:none;">
            <h3 style="font-size:1rem;margin:20px 0 4px;color:var(--nau-blue);">Access Area(s) Requested</h3>
            <p class="form-hint" style="margin-top:-6px;">e.g. Building A → Lab 101, Lab 102; Building B → Office 210</p>
            <div id="accessItemsList"></div>
            <button type="button" class="btn btn-outline btn-sm" onclick="addAccessItem()"><i class="bi bi-plus-lg"></i> Add Access Area</button>
          </div>

          <h3 style="font-size:1rem;margin:20px 0 12px;color:var(--nau-blue);">Attachments</h3>
          <div class="form-group">
            <input type="file" id="attachments" multiple accept=".pdf,.docx,.png,.jpg,.jpeg,.gif">
            <p class="form-hint">PDF, Word, or image files, up to 10MB each.</p>
          </div>

          <hr style="border:none;border-top:1px solid var(--border-color);margin:24px 0;">
          <div class="form-group" style="display:flex;align-items:flex-start;gap:10px;">
            <input type="checkbox" id="agreement_accepted" style="margin-top:4px;">
            <label class="form-label" style="margin:0;font-weight:400;" for="agreement_accepted">
              I acknowledge that the information provided is accurate, and that any issued key or access card must be
              used in accordance with university policy and returned/revoked as instructed. <span class="required">*</span>
            </label>
          </div>
          <div class="form-group">
            <label class="form-label">Digital Signature (type your full name — optional)</label>
            <input class="form-control" id="agreement_signature" placeholder="Type your name as your signature">
          </div>

          <button type="submit" class="btn btn-primary" style="width:100%;margin-top:8px;" id="submitBtn">
            <i class="bi bi-send-fill"></i> Submit Request
          </button>
        </div>
      </form>

      <div id="successPanel" style="display:none;text-align:center;padding:20px 0;">
        <i class="bi bi-check-circle-fill" style="font-size:2.6rem;color:var(--status-success,#10b981);"></i>
        <h3 style="margin:14px 0 6px;">Request Submitted</h3>
        <p style="color:var(--text-secondary);">Your request number is:</p>
        <p style="font-size:1.3rem;font-weight:800;color:var(--nau-blue);letter-spacing:.5px;" id="successReqNum"></p>
        <p style="color:var(--text-secondary);font-size:.85rem;">Save this number — you'll need it (with your email and employee ID) to check status.</p>
        <a class="btn btn-outline" href="<?= APP_URL ?>/portal/status.php" style="margin-top:10px;">Check Request Status</a>
      </div>
    </div>
  </div>
</div>
<div id="toastContainer"></div>

<script>
let buildingsCache = [];
let keyTypesCache = [];
let accessTypesCache = [];
let keyItemSeq = 0;
let accessItemSeq = 0;

document.querySelectorAll('input[name="request_type"]').forEach(r => r.addEventListener('change', updateSections));

function updateSections() {
  const val = document.querySelector('input[name="request_type"]:checked')?.value;

  // Fix 2: reveal the rest of the form only once a type is chosen, and
  // visually mark which card is selected.
  document.getElementById('restOfForm').style.display = val ? 'block' : 'none';
  document.getElementById('typePrompt').style.display = val ? 'none' : 'block';
  ['key', 'card', 'both'].forEach(v => document.getElementById('typeCard_' + v).classList.toggle('selected', v === val));

  document.getElementById('keySection').style.display = (val === 'key' || val === 'both') ? 'block' : 'none';
  document.getElementById('accessSection').style.display = (val === 'card' || val === 'both') ? 'block' : 'none';
  if ((val === 'key' || val === 'both') && !document.getElementById('keyItemsList').children.length) addKeyItem();
  if ((val === 'card' || val === 'both') && !document.getElementById('accessItemsList').children.length) addAccessItem();
}

async function loadLookups() {
  try {
    const res = await fetch(APP_URL + '/api/portal/lookups.php');
    const json = await res.json();
    buildingsCache = json.data.buildings || [];
    keyTypesCache = json.data.key_types || [];
    accessTypesCache = json.data.access_permission_types || [];
  } catch (e) { /* form still usable without dropdown data */ }
}

function buildingOptions() {
  return '<option value="">Select Building…</option>' + buildingsCache.map(b => `<option value="${b.id}">${escapeHtml(b.name)}</option>`).join('');
}

function addKeyItem() {
  const id = 'ki' + (++keyItemSeq);
  const div = document.createElement('div');
  div.className = 'portal-item-card';
  div.id = id;
  div.innerHTML = `
    <button type="button" class="portal-item-remove" onclick="document.getElementById('${id}').remove()"><i class="bi bi-x-lg"></i></button>
    <div class="grid-2">
      <div class="form-group"><label class="form-label">Building</label><select class="form-control ki-building">${buildingOptions()}</select></div>
      <div class="form-group"><label class="form-label">Room / Location</label><input class="form-control ki-room" placeholder="e.g. Room 204"></div>
    </div>
    <div class="grid-2">
      <div class="form-group"><label class="form-label">Key Type</label>
        <select class="form-control ki-type"><option value="">Select…</option>${keyTypesCache.map(t => `<option value="${t.id}">${escapeHtml(t.name)}</option>`).join('')}</select>
      </div>
      <div class="form-group"><label class="form-label">Temporary or Permanent</label>
        <select class="form-control ki-duration"><option value="permanent">Permanent</option><option value="temporary">Temporary</option></select>
      </div>
    </div>
    <div class="grid-2">
      <div class="form-group"><label class="form-label">Start Date</label><input class="form-control ki-start" type="date"></div>
      <div class="form-group"><label class="form-label">End Date</label><input class="form-control ki-end" type="date"></div>
    </div>`;
  document.getElementById('keyItemsList').appendChild(div);
}

function addAccessItem() {
  const id = 'ai' + (++accessItemSeq);
  const div = document.createElement('div');
  div.className = 'portal-item-card';
  div.id = id;
  div.innerHTML = `
    <button type="button" class="portal-item-remove" onclick="document.getElementById('${id}').remove()"><i class="bi bi-x-lg"></i></button>
    <div class="grid-2">
      <div class="form-group"><label class="form-label">Area Type</label>
        <select class="form-control ai-type"><option value="">Select…</option>${accessTypesCache.map(t => `<option value="${t.id}">${escapeHtml(t.name)}</option>`).join('')}</select>
      </div>
      <div class="form-group"><label class="form-label">Building</label><select class="form-control ai-building">${buildingOptions()}</select></div>
    </div>
    <div class="grid-2">
      <div class="form-group"><label class="form-label">Room / Area Description</label><input class="form-control ai-room" placeholder="e.g. Lab 101, or 'Server Room'"></div>
      <div class="form-group"><label class="form-label">Permanent or Temporary</label>
        <select class="form-control ai-permanent"><option value="1">Permanent</option><option value="0">Temporary</option></select>
      </div>
    </div>
    <div class="grid-2">
      <div class="form-group"><label class="form-label">Start Date</label><input class="form-control ai-start" type="date"></div>
      <div class="form-group"><label class="form-label">End Date</label><input class="form-control ai-end" type="date"></div>
    </div>
    <div class="grid-2">
      <div class="form-group"><label class="form-label">Time Restriction (optional)</label>
        <div style="display:flex;gap:6px;"><input class="form-control ai-time-start" type="time"><input class="form-control ai-time-end" type="time"></div>
      </div>
      <div class="form-group"><label class="form-label">Weekday Restriction (optional)</label>
        <div style="display:flex;gap:4px;flex-wrap:wrap;">
          ${['Su','Mo','Tu','We','Th','Fr','Sa'].map((d,i)=>`<label style="font-size:.72rem;"><input type="checkbox" class="ai-weekday" value="${i}"> ${d}</label>`).join('')}
        </div>
      </div>
    </div>`;
  document.getElementById('accessItemsList').appendChild(div);
}

function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

function collectKeyItems() {
  return Array.from(document.querySelectorAll('#keyItemsList .portal-item-card')).map(c => ({
    building_id: c.querySelector('.ki-building').value,
    room_id: '', // free-text room name is stored in notes; room_id linkage is an admin-side refinement
    key_type_id: c.querySelector('.ki-type').value,
    duration_type: c.querySelector('.ki-duration').value,
    start_date: c.querySelector('.ki-start').value,
    end_date: c.querySelector('.ki-end').value,
    notes: c.querySelector('.ki-room').value,
  }));
}

function collectAccessItems() {
  return Array.from(document.querySelectorAll('#accessItemsList .portal-item-card')).map(c => {
    const weekdays = Array.from(c.querySelectorAll('.ai-weekday:checked')).map(cb => parseInt(cb.value, 10));
    const mask = weekdays.length ? weekdays.reduce((m, d) => m | (1 << d), 0) : null;
    return {
      permission_type_id: c.querySelector('.ai-type').value,
      building_id: c.querySelector('.ai-building').value,
      room_id: '',
      area_description: c.querySelector('.ai-room').value,
      is_permanent: c.querySelector('.ai-permanent').value === '1',
      start_date: c.querySelector('.ai-start').value,
      end_date: c.querySelector('.ai-end').value,
      time_restriction_start: c.querySelector('.ai-time-start').value,
      time_restriction_end: c.querySelector('.ai-time-end').value,
      weekday_mask: mask,
    };
  });
}

document.getElementById('requestForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = document.getElementById('formAlert');
  const alertText = document.getElementById('formAlertText');
  alertBox.style.display = 'none';

  const fd = new FormData();
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  fd.append('_csrf', csrf);
  const reqType = document.querySelector('input[name="request_type"]:checked')?.value || '';
  fd.append('request_type', reqType);
  ['requester_name','requester_employee_id','requester_email','requester_phone','requester_department','requester_job_title',
   'supervisor_name','supervisor_email','duration_type','urgency','required_start_date','required_end_date',
   'reason','business_justification','agreement_signature'].forEach(id => fd.append(id, document.getElementById(id).value));
  fd.append('agreement_accepted', document.getElementById('agreement_accepted').checked ? '1' : '');
  fd.append('key_items', JSON.stringify(collectKeyItems()));
  fd.append('access_items', JSON.stringify(collectAccessItems()));

  const files = document.getElementById('attachments').files;
  for (let i = 0; i < files.length; i++) fd.append('attachments[]', files[i]);

  const btn = document.getElementById('submitBtn');
  btn.disabled = true;
  btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Submitting…';

  // Fix 1: every failure path below now (a) shows a fixed-position toast
  // in addition to the in-form alert, since the alert can render off-
  // screen if the person has scrolled down a long form, and (b) scrolls
  // back to the top so the alert itself is actually visible — previously
  // only the validation-error path did this, so a network/server error
  // could silently reset the button with no visible feedback at all.
  function showFailure(message) {
    alertText.innerHTML = message;
    alertBox.style.display = 'flex';
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-send-fill"></i> Submit Request';
    window.scrollTo({ top: 0, behavior: 'smooth' });
    if (typeof showToast === 'function') showToast(message.replace(/<br>/g, ' '), 'warning', 6000);
  }

  let res;
  try {
    res = await fetch(APP_URL + '/api/portal/submit.php', { method: 'POST', body: fd, credentials: 'same-origin' });
  } catch (networkErr) {
    console.error('Request submission network error:', networkErr);
    showFailure('Could not reach the server. Please check your connection and try again.');
    return;
  }

  let json;
  const rawText = await res.text();
  try {
    json = JSON.parse(rawText);
  } catch (parseErr) {
    // The server returned something that isn't JSON (e.g. a PHP error
    // page) — surface that plainly instead of a generic message, and log
    // the raw response so it can be diagnosed from the browser console.
    console.error('Non-JSON response from submit.php (HTTP ' + res.status + '):', rawText);
    showFailure('The server returned an unexpected response (HTTP ' + res.status + '). Please contact your administrator and mention this in your report — check the browser console for details.');
    return;
  }

  if (!res.ok || !json.success) {
    console.error('Request submission failed:', json);
    showFailure(json.errors && json.errors.length ? json.errors.join('<br>') : (json.message || 'The request could not be submitted.'));
    return;
  }

  document.getElementById('requestForm').style.display = 'none';
  document.getElementById('successPanel').style.display = 'block';
  document.getElementById('successReqNum').textContent = json.data.request_number;
  window.scrollTo({ top: 0, behavior: 'smooth' });
});

loadLookups();
</script>
</body>
</html>
