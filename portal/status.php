<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';

use App\Helpers\Csrf;

$pageTitle = 'Request Status';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= Csrf::metaTag() ?>
<title>Request Status — NAU KMS</title>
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
      <a class="portal-nav-link" href="<?= APP_URL ?>/portal/index.php"><i class="bi bi-plus-lg"></i> Submit a New Request</a>
    </div>

    <div class="portal-card">
      <h2 style="font-size:1.4rem;margin-bottom:4px;">Check Request Status</h2>
      <p style="color:var(--text-secondary);font-size:.875rem;margin-bottom:22px;">
        Enter your Request Number along with your email and Employee ID exactly as submitted — all three must match.
      </p>

      <div id="lookupAlert" class="alert alert-warning" style="display:none;margin-bottom:16px;">
        <i class="bi bi-exclamation-triangle-fill alert-icon"></i><div id="lookupAlertText"></div>
      </div>

      <form id="lookupForm">
        <?= Csrf::field() ?>
        <div class="form-group"><label class="form-label">Request Number <span class="required">*</span></label><input class="form-control" id="lk_request_number" placeholder="REQ-2026-000123"></div>
        <div class="grid-2">
          <div class="form-group"><label class="form-label">Email <span class="required">*</span></label><input class="form-control" type="email" id="lk_email"></div>
          <div class="form-group"><label class="form-label">Employee ID <span class="required">*</span></label><input class="form-control" id="lk_employee_id"></div>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;" id="lookupBtn"><i class="bi bi-search"></i> Check Status</button>
      </form>

      <div id="resultPanel" style="display:none;margin-top:26px;">
        <hr style="border:none;border-top:1px solid var(--border-color);margin-bottom:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
          <div>
            <div style="font-size:1.1rem;font-weight:700;" id="resReqNum"></div>
            <div style="font-size:.8rem;color:var(--text-secondary);" id="resSubmitted"></div>
          </div>
          <span class="badge" id="resStatusBadge"></span>
        </div>

        <div id="resKeyItems"></div>
        <div id="resAccessItems"></div>

        <h4 style="font-size:.9rem;margin:18px 0 10px;color:var(--nau-blue);">Status Timeline</h4>
        <div class="workflow-steps" id="resTimeline"></div>
      </div>
    </div>
  </div>
</div>
<div id="toastContainer"></div>
<script>
const STATUS_LABELS = {
  submitted: 'Submitted', pending_supervisor: 'Pending Supervisor Approval', supervisor_approved: 'Supervisor Approved',
  rejected: 'Rejected', pending_admin: 'Pending Administrator Approval', more_info_requested: 'More Info Requested',
  approved: 'Approved', key_ready: 'Key Ready', card_ready: 'Card Ready', completed: 'Completed', closed: 'Closed',
};
const STATUS_BADGE_CLASS = {
  submitted: 'badge-submitted', pending_supervisor: 'badge-pending', supervisor_approved: 'badge-info',
  rejected: 'badge-rejected', pending_admin: 'badge-pending', more_info_requested: 'badge-warning',
  approved: 'badge-approved', key_ready: 'badge-issued', card_ready: 'badge-issued',
  completed: 'badge-returned', closed: 'badge-inactive',
};

document.getElementById('lookupForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = document.getElementById('lookupAlert');
  const btn = document.getElementById('lookupBtn');
  alertBox.style.display = 'none';
  btn.disabled = true;
  btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Checking…';

  try {
    const res = await fetch(APP_URL + '/api/portal/status.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
      body: JSON.stringify({
        request_number: document.getElementById('lk_request_number').value.trim(),
        email: document.getElementById('lk_email').value.trim(),
        employee_id: document.getElementById('lk_employee_id').value.trim(),
      }),
      credentials: 'same-origin',
    });
    const json = await res.json();
    if (!json.success) {
      document.getElementById('lookupAlertText').textContent = json.message;
      alertBox.style.display = 'flex';
      document.getElementById('resultPanel').style.display = 'none';
      return;
    }
    renderResult(json.data);
  } catch (err) {
    document.getElementById('lookupAlertText').textContent = 'Something went wrong. Please try again.';
    alertBox.style.display = 'flex';
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-search"></i> Check Status';
  }
});

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

function renderResult(data) {
  document.getElementById('resultPanel').style.display = 'block';
  document.getElementById('resReqNum').textContent = data.request_number;
  document.getElementById('resSubmitted').textContent = 'Submitted ' + new Date(data.submitted_at).toLocaleString();
  const badge = document.getElementById('resStatusBadge');
  badge.className = 'badge ' + (STATUS_BADGE_CLASS[data.status] || 'badge-info');
  badge.textContent = STATUS_LABELS[data.status] || data.status;

  document.getElementById('resKeyItems').innerHTML = data.key_items.length ? `
    <h4 style="font-size:.9rem;margin:10px 0;color:var(--nau-blue);">Key Item(s)</h4>
    <table class="data-table"><thead><tr><th>Building</th><th>Room</th><th>Key Type</th><th>Status</th></tr></thead>
    <tbody>${data.key_items.map(i => `<tr><td>${esc(i.building_name)||'—'}</td><td>${esc(i.room_number)||'—'}</td><td>${esc(i.key_type_name)||'—'}</td><td>${esc(i.status)}</td></tr>`).join('')}</tbody></table>` : '';

  document.getElementById('resAccessItems').innerHTML = data.access_items.length ? `
    <h4 style="font-size:.9rem;margin:10px 0;color:var(--nau-blue);">Access Area(s)</h4>
    <table class="data-table"><thead><tr><th>Type</th><th>Building</th><th>Area</th><th>Status</th></tr></thead>
    <tbody>${data.access_items.map(i => `<tr><td>${esc(i.permission_type_name)||'—'}</td><td>${esc(i.building_name)||'—'}</td><td>${esc(i.area_description||i.room_number)||'—'}</td><td>${esc(i.status)}</td></tr>`).join('')}</tbody></table>` : '';

  document.getElementById('resTimeline').innerHTML = data.status_history.map(h => `
    <div class="wf-step">
      <div class="wf-dot"></div>
      <div class="wf-content">
        <div class="wf-title">${STATUS_LABELS[h.to_status] || h.to_status}</div>
        <div class="wf-meta">${new Date(h.created_at).toLocaleString()}${h.note ? ' · ' + esc(h.note) : ''}</div>
      </div>
    </div>`).join('');
}
</script>
</body>
</html>
