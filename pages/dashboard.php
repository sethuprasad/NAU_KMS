<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';

use App\Helpers\Auth;

Auth::requireLogin();

// Access Card Module addition: a Supervisor has no access to this page's
// underlying stats/activity APIs (Auth::apiGuard(['system_admin','key_admin'])
// on those endpoints) — send them to their own queue instead, whether they
// arrived via index.php's redirect or navigated here directly.
if ((Auth::user()['role'] ?? '') === 'supervisor') {
    header('Location: ' . APP_URL . '/pages/my-approvals.php');
    exit;
}

$pageTitle  = 'Dashboard';
$activePage = 'dashboard';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';

$user     = Auth::user();
$hour     = (int) date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Dashboard</div>
      <div class="page-subtitle">
        <?= htmlspecialchars($greeting) ?>, <?= htmlspecialchars($user['first_name'] ?? $user['display_name']) ?> —
        here's what's happening today.
      </div>
    </div>
    <div style="display:flex;gap:10px;">
      <button class="btn btn-primary btn-sm" onclick="window.location.href='<?= APP_URL ?>/pages/assignments.php'">
        <i class="bi bi-arrow-right-circle-fill"></i> Issue a Key
      </button>
    </div>
  </div>

  <div id="dashAlert" style="display:none;" class="alert alert-warning">
    <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
    <div id="dashAlertText"></div>
  </div>

  <div class="stats-grid" id="dashStats">
    <?php
    $skeletonCards = [
      ['label' => 'Total Keys',       'icon' => 'bi-key-fill',             'accent' => '#003865', 'bg' => '#e8f0f8'],
      ['label' => 'Available Keys',   'icon' => 'bi-check-circle-fill',    'accent' => '#10b981', 'bg' => '#dcfce7'],
      ['label' => 'Assigned Keys',    'icon' => 'bi-person-fill',          'accent' => '#3b82f6', 'bg' => '#dbeafe'],
      ['label' => 'Overdue Returns',  'icon' => 'bi-x-circle-fill',        'accent' => '#ef4444', 'bg' => '#fee2e2'],
      ['label' => 'Temporary Active', 'icon' => 'bi-hourglass-split',      'accent' => '#f59e0b', 'bg' => '#fef3c7'],
      ['label' => 'Lost Keys',        'icon' => 'bi-question-circle-fill', 'accent' => '#8b5cf6', 'bg' => '#ede9fe'],
      ['label' => 'Due Today',        'icon' => 'bi-calendar-event-fill',  'accent' => '#0891b2', 'bg' => '#cffafe'],
      ['label' => 'Key Holders',      'icon' => 'bi-person-badge-fill',    'accent' => '#64748b', 'bg' => '#f1f5f9'],
    ];
    foreach ($skeletonCards as $c): ?>
    <div class="stat-card" style="--stat-accent:<?= $c['accent'] ?>;--stat-icon-bg:<?= $c['bg'] ?>;">
      <div class="stat-icon-wrap"><i class="bi <?= $c['icon'] ?>"></i></div>
      <div>
        <div class="stat-value" data-stat="<?= htmlspecialchars($c['label']) ?>">…</div>
        <div class="stat-label"><?= $c['label'] ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="grid-2 dash-row">
    <div class="card">
      <div class="card-header">
        <div class="card-title"><div class="card-title-icon"><i class="bi bi-calendar-event-fill"></i></div> Due Today</div>
        <a href="<?= APP_URL ?>/pages/returns.php" style="font-size:.78rem;font-weight:600;color:var(--nau-blue);">View all</a>
      </div>
      <div id="dueTodayList" style="padding:6px 22px;">
        <div class="empty-state"><div class="empty-state-text">Loading…</div></div>
      </div>
    </div>
    <div class="card">
      <div class="card-header">
        <div class="card-title"><div class="card-title-icon"><i class="bi bi-bar-chart-fill"></i></div> Key Usage by Building</div>
      </div>
      <div class="card-body chart-scroll-wrap">
        <div class="chart-inner" id="buildingChartInner">
          <canvas id="buildingChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <!-- Access Card Module / Request Workflow widgets — moved above
       Overdue Assignments / Recent Activity per Change 1, and now list
       actual records (paginated, 6/page — Change 2) instead of a single
       aggregate summary line. -->
  <div class="grid-2 dash-row">
    <div class="card">
      <div class="card-header">
        <div class="card-title"><div class="card-title-icon"><i class="bi bi-inbox-fill"></i></div> Pending Key &amp; Access Requests</div>
        <a href="<?= APP_URL ?>/pages/requests.php" style="font-size:.78rem;font-weight:600;color:var(--nau-blue);">View all</a>
      </div>
      <div id="pendingRequestsSummary" style="padding:6px 22px;">
        <div class="empty-state"><div class="empty-state-text">Loading…</div></div>
      </div>
    </div>
    <div class="card">
      <div class="card-header">
        <div class="card-title"><div class="card-title-icon"><i class="bi bi-hourglass-split"></i></div> Access Permissions Expiring Soon</div>
        <a href="<?= APP_URL ?>/pages/access-permissions.php" style="font-size:.78rem;font-weight:600;color:var(--nau-blue);">View all</a>
      </div>
      <div id="expiringAccessSummary" style="padding:6px 22px;">
        <div class="empty-state"><div class="empty-state-text">Loading…</div></div>
      </div>
    </div>
  </div>

  <div class="grid-2 dash-row">
    <div class="card">
      <div class="card-header">
        <div class="card-title"><div class="card-title-icon"><i class="bi bi-clock-history"></i></div> Overdue Assignments</div>
        <a href="<?= APP_URL ?>/pages/assignments.php?status=overdue" style="font-size:.78rem;font-weight:600;color:var(--nau-blue);">View all</a>
      </div>
      <div id="overdueList" style="padding:6px 22px;">
        <div class="empty-state"><div class="empty-state-text">Loading…</div></div>
      </div>
    </div>
    <div class="card">
      <div class="card-header">
        <div class="card-title"><div class="card-title-icon"><i class="bi bi-activity"></i></div> Recent Activity</div>
        <?php if (Auth::hasRole(['system_admin'])): ?>
          <a href="<?= APP_URL ?>/pages/audit.php" style="font-size:.78rem;font-weight:600;color:var(--nau-blue);">View all</a>
        <?php endif; ?>
      </div>
      <ul class="activity-feed" id="activityFeed" style="padding:6px 22px;">
        <li class="activity-item"><div class="activity-text" style="color:var(--text-muted);">Loading…</div></li>
      </ul>
    </div>
  </div>
</main>

<?php
$inlineScript = <<<'JS'
let buildingChart;

async function loadDashboard() {
  try {
    const stats = (await API.get(APP_URL + '/api/dashboard/stats.php')).data;

    setStat('Total Keys', stats.total_keys);
    setStat('Available Keys', stats.available_keys);
    setStat('Assigned Keys', stats.assigned_keys);
    setStat('Overdue Returns', stats.overdue_assignments);
    setStat('Temporary Active', stats.temporary_active);
    setStat('Lost Keys', stats.lost_keys);
    setStat('Due Today', stats.due_today);
    setStat('Key Holders', stats.key_holders);

    if (stats.overdue_assignments > 0) {
      document.getElementById('dashAlert').style.display = 'flex';
      document.getElementById('dashAlertText').textContent =
        `${stats.overdue_assignments} key assignment(s) are overdue for return.`;
    }

    renderBuildingChart(stats.by_building || []);
    loadDueToday();
    loadOverdue();
    loadActivity();
    loadPendingRequests();
    loadExpiringAccess();
  } catch (e) {
    showToast('Failed to load dashboard: ' + e.message, 'warning');
  }
}

function setStat(label, value) {
  const el = document.querySelector(`[data-stat="${label}"]`);
  if (el) el.textContent = value ?? 0;
}

function renderBuildingChart(rows) {
  _lastBuildingRows = rows;
  buildingChart = renderBuildingUsageChart('buildingChart', 'buildingChartInner', rows, buildingChart);
}

// Keep the chart's horizontal-scroll width in sync if the card's
// available width changes (sidebar collapse/expand, window resize, tablet
// rotation) — re-renders with the same last-known data rather than
// re-fetching from the server.
let _lastBuildingRows = [];
window.addEventListener('resize', () => debounceRecalcChartWidths(() => {
  if (_lastBuildingRows.length) renderBuildingChart(_lastBuildingRows);
}));

// Change 2: every list-based dashboard card below fetches up to 30 rows
// and hands them to the shared renderPaginatedCard() helper (assets/js/app.js),
// which slices them 6-per-page with Prev/Next arrows + page dots — same
// pagination style everywhere on this page.

async function loadDueToday() {
  const el = document.getElementById('dueTodayList');
  try {
    const res = await API.get(APP_URL + '/api/assignments/index.php?due_today=1&per_page=30');
    renderPaginatedCard('dueTodayList', res.data || [], (a) => `
      <div class="approval-item">
        <div class="approval-meta">
          <div class="approval-desc">${escapeHtml(a.key_number)} — ${escapeHtml(a.holder_name)}</div>
          <div class="approval-sub">Due today</div>
        </div>
        <span class="badge badge-info">Due Today</span>
      </div>`, { emptyText: 'Nothing due back today.' });
  } catch (e) {
    el.innerHTML = '<div class="empty-state"><div class="empty-state-text">Could not load due-today list.</div></div>';
  }
}

async function loadOverdue() {
  const el = document.getElementById('overdueList');
  try {
    const res = await API.get(APP_URL + '/api/assignments/index.php?status=overdue&per_page=30');
    renderPaginatedCard('overdueList', res.data || [], (a) => `
      <div class="approval-item">
        <div class="approval-meta">
          <div class="approval-desc">${escapeHtml(a.key_number)} — ${escapeHtml(a.holder_name)}</div>
          <div class="approval-sub">Due ${escapeHtml(a.due_date)} · ${a.days_overdue} day(s) overdue</div>
        </div>
        <span class="badge badge-danger">Overdue</span>
      </div>`, { emptyText: 'No overdue assignments. Nice work!' });
  } catch (e) {
    el.innerHTML = '<div class="empty-state"><div class="empty-state-text">Could not load overdue assignments.</div></div>';
  }
}

async function loadActivity() {
  const el = document.getElementById('activityFeed');
  try {
    const res = await API.get(APP_URL + '/api/dashboard/recent-activity.php?limit=30');
    renderPaginatedCard('activityFeed', res.data || [], (r) => `
      <li class="activity-item">
        <span class="activity-dot"></span>
        <div>
          <div class="activity-text"><strong>${escapeHtml(r.action)}</strong> — ${escapeHtml(r.description || r.module)}</div>
          <div class="activity-time">${escapeHtml(r.created_at)} · ${escapeHtml(r.user_email || 'system')}</div>
        </div>
      </li>`, { emptyText: 'No recent activity.', wrapTag: 'li' });
  } catch (e) {
    el.innerHTML = '<li class="activity-item"><div class="activity-text" style="color:var(--text-muted);">Could not load activity.</div></li>';
  }
}

// Access Card Module / Request Workflow widgets (Change 1: moved above
// Overdue/Recent Activity; Change 2: real record lists, paginated).
async function loadPendingRequests() {
  const el = document.getElementById('pendingRequestsSummary');
  try {
    const res = await API.get(APP_URL + '/api/requests/index.php?pending_only=1&per_page=30');
    renderPaginatedCard('pendingRequestsSummary', res.data || [], (r) => `
      <div class="approval-item">
        <div class="approval-meta">
          <div class="approval-desc">${escapeHtml(r.request_number)} — ${escapeHtml(r.requester_name)}</div>
          <div class="approval-sub">${escapeHtml(r.request_type)} · ${escapeHtml(r.requester_department || 'No department listed')}</div>
        </div>
        <span class="badge badge-pending">${escapeHtml(STATUS_LABELS[r.status] || r.status)}</span>
      </div>`, { emptyText: 'No pending requests right now.' });
  } catch (e) {
    el.innerHTML = '<div class="empty-state"><div class="empty-state-text">Could not load pending requests.</div></div>';
  }
}

async function loadExpiringAccess() {
  const el = document.getElementById('expiringAccessSummary');
  try {
    const res = await API.get(APP_URL + '/api/access-permissions/index.php?expiring_within_days=14&per_page=30');
    renderPaginatedCard('expiringAccessSummary', res.data || [], (p) => `
      <div class="approval-item">
        <div class="approval-meta">
          <div class="approval-desc">${escapeHtml(p.holder_name)} — ${escapeHtml(p.building_name || p.area_description || 'Unspecified area')}</div>
          <div class="approval-sub">${escapeHtml(p.room_number || '')} Ends ${escapeHtml(p.end_date || '—')}</div>
        </div>
        <span class="badge badge-warning">Expiring</span>
      </div>`, { emptyText: 'Nothing expiring in the next 14 days.' });
  } catch (e) {
    el.innerHTML = '<div class="empty-state"><div class="empty-state-text">Could not load expiring access.</div></div>';
  }
}

const STATUS_LABELS = {
  submitted: 'Submitted', pending_supervisor: 'Pending Supervisor', supervisor_approved: 'Supervisor Approved',
  rejected: 'Rejected', pending_admin: 'Pending Admin', more_info_requested: 'More Info Requested',
  approved: 'Approved', key_ready: 'Key Ready', card_ready: 'Card Ready', completed: 'Completed', closed: 'Closed',
};

function escapeHtml(s) {
  const d = document.createElement('div');
  d.textContent = s ?? '';
  return d.innerHTML;
}

document.addEventListener('DOMContentLoaded', loadDashboard);
JS;

require_once __DIR__ . '/../partials/footer.php';
