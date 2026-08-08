<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\Auth;

Auth::require(['system_admin']);

$pageTitle  = 'Notification History';
$activePage = 'notifications';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Notification History</div>
      <div class="page-subtitle">Queued, sent, and failed outbound emails — for troubleshooting delivery issues.</div>
    </div>
    <button class="btn btn-outline btn-sm" onclick="processQueueNow()"><i class="bi bi-send"></i> Process Queue Now</button>
  </div>

  <div class="stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:20px;">
    <div class="stat-card"><div class="stat-label">Queued</div><div class="stat-value" id="statQueued">—</div></div>
    <div class="stat-card"><div class="stat-label">Sent</div><div class="stat-value" id="statSent">—</div></div>
    <div class="stat-card"><div class="stat-label">Failed</div><div class="stat-value" id="statFailed">—</div></div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title"><i class="bi bi-envelope-fill"></i> Notifications <span id="notifCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <select class="form-control" id="filterStatus" style="width:auto;" onchange="loadNotifications(1)">
        <option value="">All Statuses</option>
        <option value="queued">Queued</option>
        <option value="sent">Sent</option>
        <option value="failed">Failed</option>
      </select>
    </div>
    <div style="overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Created</th><th>Event</th><th>Recipient</th><th>Subject</th><th>Status</th><th>Attempts</th><th>Sent At</th></tr></thead>
        <tbody id="notifBody"><tr><td colspan="7" style="text-align:center;padding:30px;color:var(--text-muted);">Loading…</td></tr></tbody>
      </table>
    </div>
    <div class="card-footer" style="display:flex;align-items:center;justify-content:space-between;">
      <span id="paginationInfo" style="font-size:.8rem;color:var(--text-secondary);"></span>
      <div id="paginationControls" style="display:flex;gap:6px;"></div>
    </div>
  </div>

  <div id="queueOutputPanel" class="card" style="display:none;margin-top:16px;">
    <div class="card-header"><div class="card-title"><i class="bi bi-terminal"></i> Queue Processor Output</div></div>
    <div class="card-body"><pre id="queueOutput" style="white-space:pre-wrap;font-size:.8rem;margin:0;"></pre></div>
  </div>
</main>

<?php
$inlineScript = <<<'JS'
let currentPage = 1;

async function loadNotifications(page = 1) {
  currentPage = page;
  const tbody = document.getElementById('notifBody');
  tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--text-muted);">Loading…</td></tr>';
  try {
    const params = new URLSearchParams({ page, per_page: 25, status: document.getElementById('filterStatus').value });
    const res = await API.get(APP_URL + '/api/notifications/index.php?' + params.toString());
    document.getElementById('statQueued').textContent = res.meta.counts.queued;
    document.getElementById('statSent').textContent = res.meta.counts.sent;
    document.getElementById('statFailed').textContent = res.meta.counts.failed;
    document.getElementById('notifCount').textContent = `(${res.meta.total})`;

    if (!res.data.length) {
      tbody.innerHTML = '<tr><td colspan="7"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No notifications found</div></div></td></tr>';
    } else {
      tbody.innerHTML = res.data.map(rowHtml).join('');
    }

    document.getElementById('paginationInfo').textContent =
      `Showing ${(res.meta.page - 1) * res.meta.per_page + 1}-${Math.min(res.meta.page * res.meta.per_page, res.meta.total)} of ${res.meta.total}`;
    document.getElementById('paginationControls').innerHTML =
      `<button class="btn btn-ghost btn-sm" ${res.meta.page <= 1 ? 'disabled' : ''} onclick="loadNotifications(${res.meta.page - 1})"><i class="bi bi-chevron-left"></i></button>
       <button class="btn btn-ghost btn-sm" ${res.meta.page >= res.meta.total_pages ? 'disabled' : ''} onclick="loadNotifications(${res.meta.page + 1})"><i class="bi bi-chevron-right"></i></button>`;
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--status-danger);">${esc(e.message)}</td></tr>`;
  }
}

function rowHtml(n) {
  const badgeClass = { queued: 'badge-info', sent: 'badge-active', failed: 'badge-danger' }[n.status] || 'badge-inactive';
  return `<tr>
    <td style="white-space:nowrap;">${esc((n.created_at || '').substring(0, 16).replace('T', ' '))}</td>
    <td>${esc(n.event_type)}</td>
    <td>${esc(n.recipient_email)}</td>
    <td>${esc(n.subject)}</td>
    <td><span class="badge ${badgeClass}">${esc(n.status)}</span></td>
    <td>${n.attempts}</td>
    <td>${esc((n.sent_at || '').substring(0, 16).replace('T', ' ') || '—')}</td>
  </tr>`;
}

async function processQueueNow() {
  const panel = document.getElementById('queueOutputPanel');
  const out = document.getElementById('queueOutput');
  panel.style.display = 'block';
  out.textContent = 'Processing…';
  try {
    const res = await fetch(APP_URL + '/api/notifications/process_queue.php', { method: 'GET', credentials: 'same-origin' });
    out.textContent = await res.text();
    loadNotifications(currentPage);
  } catch (e) {
    out.textContent = 'Failed to reach the queue processor: ' + e.message;
  }
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

document.addEventListener('DOMContentLoaded', () => loadNotifications(1));
JS;

require_once __DIR__ . '/../partials/footer.php';
