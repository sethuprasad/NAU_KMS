<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';

use App\Helpers\Csrf;

// No Auth::require() — the signed token in the query string (validated
// entirely by api/portal/action-info.php / action.php) IS the
// authentication for this page, per Requirement 3 Step 2's "Approve
// link / Reject link" in the supervisor email.
$pageTitle = 'Approval Requested';
$token = (string) ($_GET['token'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= Csrf::metaTag() ?>
<title>Approval Requested — NAU KMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/kms.css">
<script>const APP_URL = <?= json_encode(APP_URL) ?>; const ACTION_TOKEN = <?= json_encode($token) ?>;</script>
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
    </div>

    <div class="portal-card" id="loadingCard">
      <p style="text-align:center;color:var(--text-secondary);padding:30px 0;"><i class="bi bi-hourglass-split"></i> Loading request…</p>
    </div>

    <div class="portal-card" id="errorCard" style="display:none;">
      <div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill alert-icon"></i><div id="errorText"></div></div>
    </div>

    <div class="portal-card" id="reqCard" style="display:none;">
      <div class="portal-step-pill">Supervisor Approval</div>
      <h2 style="font-size:1.3rem;margin-bottom:14px;">Request <span id="reqNumTitle"></span></h2>

      <div class="grid-2" style="margin-bottom:6px;">
        <div><strong>Requester:</strong> <span id="dReqName"></span></div>
        <div><strong>Type:</strong> <span id="dReqType"></span></div>
        <div><strong>Department:</strong> <span id="dDept"></span></div>
        <div><strong>Urgency:</strong> <span id="dUrgency"></span></div>
        <div><strong>Duration:</strong> <span id="dDuration"></span></div>
        <div><strong>Dates:</strong> <span id="dDates"></span></div>
      </div>
      <div style="margin:14px 0;"><strong>Reason:</strong> <span id="dReason"></span></div>
      <div style="margin:0 0 14px;"><strong>Business Justification:</strong> <span id="dJustification"></span></div>

      <div id="dKeyItems"></div>
      <div id="dAccessItems"></div>

      <hr style="border:none;border-top:1px solid var(--border-color);margin:20px 0;">

      <div class="form-group">
        <label class="form-label">Comments</label>
        <textarea class="form-control" id="comments" rows="3" placeholder="Optional for approval, required for rejection"></textarea>
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button class="btn btn-success" onclick="decide('approve')"><i class="bi bi-check-lg"></i> Approve</button>
        <button class="btn btn-danger" onclick="decide('reject')"><i class="bi bi-x-lg"></i> Reject</button>
        <button class="btn btn-ghost" onclick="decide('more_info')"><i class="bi bi-question-circle"></i> Request More Information</button>
      </div>
    </div>

    <div class="portal-card" id="doneCard" style="display:none;">
      <p style="text-align:center;padding:20px 0;"><i class="bi bi-check-circle-fill" style="font-size:2.4rem;color:var(--status-success,#10b981);"></i></p>
      <p style="text-align:center;" id="doneText"></p>
    </div>
  </div>
</div>
<div id="toastContainer"></div>
<script>
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

async function loadRequest() {
  if (!ACTION_TOKEN) {
    show('errorCard'); document.getElementById('errorText').textContent = 'Missing token in link.';
    return;
  }
  try {
    const res = await fetch(APP_URL + '/api/portal/action-info.php?token=' + encodeURIComponent(ACTION_TOKEN));
    const json = await res.json();
    if (!json.success) {
      show('errorCard'); document.getElementById('errorText').textContent = json.message;
      return;
    }
    const d = json.data;
    document.getElementById('reqNumTitle').textContent = d.request_number;
    document.getElementById('dReqName').textContent = d.requester_name + (d.requester_job_title ? ' (' + d.requester_job_title + ')' : '');
    document.getElementById('dReqType').textContent = d.request_type;
    document.getElementById('dDept').textContent = d.requester_department || '—';
    document.getElementById('dUrgency').textContent = d.urgency;
    document.getElementById('dDuration').textContent = d.duration_type;
    document.getElementById('dDates').textContent = (d.required_start_date || '—') + ' to ' + (d.required_end_date || '—');
    document.getElementById('dReason').textContent = d.reason || '—';
    document.getElementById('dJustification').textContent = d.business_justification || '—';

    document.getElementById('dKeyItems').innerHTML = d.key_items.length ? `<h4 style="font-size:.85rem;margin:14px 0 6px;color:var(--nau-blue);">Key Item(s)</h4>
      <table class="data-table"><thead><tr><th>Building</th><th>Room</th><th>Key Type</th></tr></thead>
      <tbody>${d.key_items.map(i => `<tr><td>${esc(i.building_name)||'—'}</td><td>${esc(i.room_number)||'—'}</td><td>${esc(i.key_type_name)||'—'}</td></tr>`).join('')}</tbody></table>` : '';
    document.getElementById('dAccessItems').innerHTML = d.access_items.length ? `<h4 style="font-size:.85rem;margin:14px 0 6px;color:var(--nau-blue);">Access Area(s)</h4>
      <table class="data-table"><thead><tr><th>Type</th><th>Building</th><th>Area</th></tr></thead>
      <tbody>${d.access_items.map(i => `<tr><td>${esc(i.permission_type_name)||'—'}</td><td>${esc(i.building_name)||'—'}</td><td>${esc(i.area_description||i.room_number)||'—'}</td></tr>`).join('')}</tbody></table>` : '';

    show('reqCard');
  } catch (e) {
    show('errorCard'); document.getElementById('errorText').textContent = 'Could not load this request.';
  }
}

function show(id) {
  ['loadingCard','errorCard','reqCard','doneCard'].forEach(c => document.getElementById(c).style.display = (c === id ? 'block' : 'none'));
}

async function decide(action) {
  const comments = document.getElementById('comments').value.trim();
  if (action === 'reject' && !comments) {
    alert('Please provide a reason for rejecting this request.');
    return;
  }
  try {
    const res = await fetch(APP_URL + '/api/portal/action.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
      body: JSON.stringify({ token: ACTION_TOKEN, action, comments }),
      credentials: 'same-origin',
    });
    const json = await res.json();
    show('doneCard');
    document.getElementById('doneText').textContent = json.message;
  } catch (e) {
    show('errorCard'); document.getElementById('errorText').textContent = 'Could not submit your decision. Please try again.';
  }
}

loadRequest();
</script>
</body>
</html>
