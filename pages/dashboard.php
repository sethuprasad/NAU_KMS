<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';

use App\Helpers\Auth;

Auth::requireLogin();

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

  <div class="grid-2" style="margin-bottom:20px;">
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

  <div class="grid-2">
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

async function loadDueToday() {
  const el = document.getElementById('dueTodayList');
  try {
    const res = await API.get(APP_URL + '/api/assignments/index.php?due_today=1&per_page=10');
    if (!res.data.length) {
      el.innerHTML = '<div class="empty-state"><div class="empty-state-text">Nothing due back today.</div></div>';
      return;
    }
    el.innerHTML = res.data.map(a => `
      <div class="approval-item">
        <div class="approval-meta">
          <div class="approval-desc">${escapeHtml(a.key_number)} — ${escapeHtml(a.holder_name)}</div>
          <div class="approval-sub">Due today</div>
        </div>
        <span class="badge badge-info">Due Today</span>
      </div>`).join('');
  } catch (e) {
    el.innerHTML = '<div class="empty-state"><div class="empty-state-text">Could not load due-today list.</div></div>';
  }
}

async function loadOverdue() {
  const el = document.getElementById('overdueList');
  try {
    const res = await API.get(APP_URL + '/api/assignments/index.php?status=overdue&per_page=5');
    if (!res.data.length) {
      el.innerHTML = '<div class="empty-state"><div class="empty-state-text">No overdue assignments. Nice work!</div></div>';
      return;
    }
    el.innerHTML = res.data.map(a => `
      <div class="approval-item">
        <div class="approval-meta">
          <div class="approval-desc">${escapeHtml(a.key_number)} — ${escapeHtml(a.holder_name)}</div>
          <div class="approval-sub">Due ${escapeHtml(a.due_date)} · ${a.days_overdue} day(s) overdue</div>
        </div>
        <span class="badge badge-danger">Overdue</span>
      </div>`).join('');
  } catch (e) {
    el.innerHTML = '<div class="empty-state"><div class="empty-state-text">Could not load overdue assignments.</div></div>';
  }
}

async function loadActivity() {
  const el = document.getElementById('activityFeed');
  try {
    const res = await API.get(APP_URL + '/api/dashboard/recent-activity.php?limit=8');
    const rows = res.data || [];
    if (!rows.length) {
      el.innerHTML = '<li class="activity-item"><div class="activity-text" style="color:var(--text-muted);">No recent activity.</div></li>';
      return;
    }
    el.innerHTML = rows.map(r => `
      <li class="activity-item">
        <span class="activity-dot"></span>
        <div>
          <div class="activity-text"><strong>${escapeHtml(r.action)}</strong> — ${escapeHtml(r.description || r.module)}</div>
          <div class="activity-time">${escapeHtml(r.created_at)} · ${escapeHtml(r.user_email || 'system')}</div>
        </div>
      </li>`).join('');
  } catch (e) {
    el.innerHTML = '<li class="activity-item"><div class="activity-text" style="color:var(--text-muted);">Could not load activity.</div></li>';
  }
}

function escapeHtml(s) {
  const d = document.createElement('div');
  d.textContent = s ?? '';
  return d.innerHTML;
}

document.addEventListener('DOMContentLoaded', loadDashboard);
JS;

require_once __DIR__ . '/../partials/footer.php';
