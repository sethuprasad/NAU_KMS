<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\Auth;

Auth::require(['system_admin', 'key_admin']);

$pageTitle   = 'Reports & Analytics';
$activePage  = 'reports';
$isSysAdmin  = Auth::hasRole(['system_admin']);

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';

// Module 04 §2/§11: at minimum these 11 reports. Several share an
// underlying endpoint with a different default filter (e.g. "Active
// Assignments" and "Returned Keys" both hit assignments.php) — per §2's
// own guidance ("no custom report builder... add it as a named report
// rather than a generic query designer"), each is still its own card
// with sensible defaults, backed by one generic filter/table/export UI.
$reports = [
    ['key' => 'active-assignments', 'title' => 'Active Assignments',   'desc' => 'Keys currently checked out.',                          'icon' => 'bi-arrow-right-circle-fill', 'color' => '#3b82f6', 'bg' => '#dbeafe', 'endpoint' => 'assignments',   'preset' => ['status' => 'active']],
    ['key' => 'overdue-keys',       'title' => 'Overdue Keys',         'desc' => 'Temporary assignments past their due date.',           'icon' => 'bi-exclamation-triangle-fill', 'color' => '#ef4444', 'bg' => '#fee2e2', 'endpoint' => 'overdue',       'preset' => []],
    ['key' => 'returned-keys',      'title' => 'Returned Keys',        'desc' => 'Full history of completed returns.',                   'icon' => 'bi-arrow-return-left',       'color' => '#10b981', 'bg' => '#dcfce7', 'endpoint' => 'assignments',   'preset' => ['status' => 'returned']],
    ['key' => 'lost-keys',          'title' => 'Lost Keys',            'desc' => 'Keys reported lost and retired from circulation.',     'icon' => 'bi-question-circle-fill',    'color' => '#f59e0b', 'bg' => '#fef3c7', 'endpoint' => 'lost',          'preset' => []],
    ['key' => 'temporary',          'title' => 'Temporary Assignments','desc' => 'All temporary (non-permanent) assignments.',           'icon' => 'bi-hourglass-split',         'color' => '#8b5cf6', 'bg' => '#ede9fe', 'endpoint' => 'assignments',   'preset' => ['assignment_type' => 'temporary']],
    ['key' => 'rooms',              'title' => 'Room-wise Report',     'desc' => 'All rooms with building, department, and key counts.','icon' => 'bi-door-open-fill',          'color' => '#0891b2', 'bg' => '#cffafe', 'endpoint' => 'rooms',         'preset' => []],
    ['key' => 'buildings',          'title' => 'Building-wise Report', 'desc' => 'Key usage totals per building.',                       'icon' => 'bi-building',                'color' => '#003865', 'bg' => '#e8f0f8', 'endpoint' => 'buildings',     'preset' => []],
    ['key' => 'inventory',          'title' => 'Inventory Report',     'desc' => 'Every key, its status, location, and current holder.','icon' => 'bi-archive-fill',            'color' => '#64748b', 'bg' => '#f1f5f9', 'endpoint' => 'inventory',     'preset' => []],
    ['key' => 'history',            'title' => 'Assignment History',   'desc' => 'Full issue/return/renew/lost/damaged history.',        'icon' => 'bi-clock-history',           'color' => '#3b82f6', 'bg' => '#dbeafe', 'endpoint' => 'assignments',   'preset' => []],
    ['key' => 'monthly',            'title' => 'Monthly Statistics',   'desc' => 'Issued/returned/lost/damaged counts by month.',        'icon' => 'bi-graph-up',                'color' => '#10b981', 'bg' => '#dcfce7', 'endpoint' => 'monthly-stats', 'preset' => []],
];
if ($isSysAdmin) {
    $reports[] = ['key' => 'audit', 'title' => 'Audit Trail Report', 'desc' => 'Complete action log across the whole system.', 'icon' => 'bi-shield-check', 'color' => '#ef4444', 'bg' => '#fee2e2', 'endpoint' => 'audit', 'preset' => []];
}

// Access Card Module (Requirement 1 §5) — additive report cards.
$reports[] = ['key' => 'access-pending',       'title' => 'Pending Access Requests',        'desc' => 'Key/access requests not yet finalized.',            'icon' => 'bi-inbox-fill',           'color' => '#f59e0b', 'bg' => '#fef3c7', 'endpoint' => 'access-pending',       'preset' => []];
$reports[] = ['key' => 'access-approved',      'title' => 'Approved Requests',               'desc' => 'Requests fully approved and completed.',             'icon' => 'bi-check-circle-fill',    'color' => '#10b981', 'bg' => '#dcfce7', 'endpoint' => 'access-approved',      'preset' => []];
$reports[] = ['key' => 'access-rejected',      'title' => 'Rejected Requests',               'desc' => 'Requests rejected by a supervisor or administrator.', 'icon' => 'bi-x-circle-fill',       'color' => '#ef4444', 'bg' => '#fee2e2', 'endpoint' => 'access-rejected',      'preset' => []];
$reports[] = ['key' => 'access-active',        'title' => 'Active Access Permissions',      'desc' => 'Currently granted building/room access.',            'icon' => 'bi-door-open-fill',       'color' => '#3b82f6', 'bg' => '#dbeafe', 'endpoint' => 'access-active',        'preset' => []];
$reports[] = ['key' => 'access-expiring',      'title' => 'Temporary Access Expiring Soon', 'desc' => 'Temporary access ending within 14 days.',            'icon' => 'bi-hourglass-split',      'color' => '#f59e0b', 'bg' => '#fef3c7', 'endpoint' => 'access-expiring',      'preset' => []];
$reports[] = ['key' => 'access-by-department', 'title' => 'Access by Department',           'desc' => 'Active permission counts grouped by department.',   'icon' => 'bi-diagram-3-fill',       'color' => '#8b5cf6', 'bg' => '#ede9fe', 'endpoint' => 'access-by-department', 'preset' => []];
$reports[] = ['key' => 'access-by-building',   'title' => 'Access by Building',              'desc' => 'Active permission counts grouped by building.',      'icon' => 'bi-building',             'color' => '#003865', 'bg' => '#e8f0f8', 'endpoint' => 'access-by-building',   'preset' => []];
$reports[] = ['key' => 'access-by-room',       'title' => 'Access by Room',                  'desc' => 'Every active permission with its room/area.',        'icon' => 'bi-door-closed-fill',     'color' => '#0891b2', 'bg' => '#cffafe', 'endpoint' => 'access-by-room',       'preset' => []];
$reports[] = ['key' => 'access-user-activity', 'title' => 'Requester Activity',             'desc' => 'All requests grouped by requester.',                 'icon' => 'bi-person-lines-fill',    'color' => '#64748b', 'bg' => '#f1f5f9', 'endpoint' => 'access-user-activity', 'preset' => []];
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Reports &amp; Analytics</div>
      <div class="page-subtitle">View a filtered table for any report, then export as CSV, Excel, or PDF.</div>
    </div>
  </div>

  <div class="grid-2" style="margin-bottom:24px;" id="reportCards">
    <?php foreach ($reports as $r): ?>
    <div class="report-card" onclick="openReport('<?= $r['key'] ?>')">
      <div class="report-icon" style="background:<?= $r['bg'] ?>;color:<?= $r['color'] ?>;"><i class="bi <?= $r['icon'] ?>"></i></div>
      <div style="flex:1;">
        <div style="font-weight:700;font-size:.92rem;"><?= htmlspecialchars($r['title']) ?></div>
        <div style="font-size:.8rem;color:var(--text-secondary);margin-top:2px;"><?= htmlspecialchars($r['desc']) ?></div>
      </div>
      <i class="bi bi-chevron-right" style="color:var(--text-muted);"></i>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Report viewer: filter bar + results table + export, per §3 -->
  <div class="card" id="reportViewer" style="display:none;">
    <div class="card-header">
      <div class="card-title"><i class="bi bi-table"></i> <span id="reportViewerTitle">Report</span> <span id="reportViewerCount" style="font-size:.78rem;color:var(--text-muted);margin-left:6px;"></span></div>
      <button class="btn btn-ghost btn-sm btn-icon" onclick="closeReport()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div id="reportFilterBar" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;padding:14px 22px;border-bottom:1px solid var(--border-color);"></div>
    <div id="reportError" style="display:none;padding:12px 22px;color:var(--status-danger);font-size:.85rem;"></div>
    <div style="overflow-x:auto;">
      <table class="data-table" id="reportTable">
        <thead><tr id="reportTableHead"></tr></thead>
        <tbody id="reportTableBody"><tr><td style="text-align:center;padding:30px;color:var(--text-muted);">Choose filters above and results will appear here.</td></tr></tbody>
      </table>
    </div>
    <div class="card-footer" style="display:flex;align-items:center;justify-content:space-between;">
      <span id="reportRowNote" style="font-size:.78rem;color:var(--text-muted);"></span>
      <div style="display:flex;gap:8px;">
        <button class="btn btn-outline btn-sm" onclick="exportCurrentReport('csv')"><i class="bi bi-filetype-csv"></i> CSV</button>
        <button class="btn btn-outline btn-sm" onclick="exportCurrentReport('xlsx')"><i class="bi bi-file-earmark-excel"></i> Excel</button>
        <button class="btn btn-outline btn-sm" onclick="exportCurrentReport('pdf')"><i class="bi bi-file-earmark-pdf"></i> PDF Summary</button>
      </div>
    </div>
  </div>

  <div class="grid-2-1" id="chartsRow">
    <div class="card">
      <div class="card-header"><div class="card-title"><i class="bi bi-bar-chart-fill"></i> Key Usage by Building</div></div>
      <div class="card-body chart-scroll-wrap">
        <div class="chart-inner" id="buildingChartInner">
          <canvas id="buildingChart"></canvas>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><div class="card-title"><i class="bi bi-pie-chart-fill"></i> Assignment Status</div></div>
      <div class="card-body"><canvas id="statusChart" height="220"></canvas></div>
    </div>
  </div>
</main>

<?php
$reportsJson = json_encode($reports);
?>
<script>const REPORT_CARDS = <?= $reportsJson ?>;</script>
<?php
$inlineScript = <<<'JS'
// ── Report configs: filter fields + table columns per report key ──────────
const REPORT_FILTERS = {
  'active-assignments': ['assignment_type', 'date_range'],
  'overdue-keys': [],
  'returned-keys': ['assignment_type', 'date_range'],
  'lost-keys': [],
  'temporary': ['status', 'date_range'],
  'rooms': ['building', 'include_archived'],
  'buildings': [],
  'inventory': ['building', 'key_type', 'status', 'include_archived'],
  'history': ['status', 'assignment_type', 'date_range'],
  'monthly': ['months'],
  'audit': ['module', 'action', 'date_range'],
  // Access Card Module (Requirement 1 §5) — additive.
  'access-pending': ['date_range'],
  'access-approved': ['date_range'],
  'access-rejected': ['date_range'],
  'access-active': [],
  'access-expiring': [],
  'access-by-department': [],
  'access-by-building': [],
  'access-by-room': [],
  'access-user-activity': ['date_range'],
};

const REPORT_COLUMNS = {
  assignmentsLike: [
    { key: 'key_number', label: 'Key Number' },
    { key: 'holder_name', label: 'Holder' },
    { key: 'holder_nau_id', label: 'NAU ID' },
    { key: 'assignment_type', label: 'Type' },
    { key: 'status', label: 'Status' },
    { key: 'issued_at', label: 'Issued' },
    { key: 'due_date', label: 'Due Date' },
    { key: 'returned_at', label: 'Returned' },
  ],
  rooms: [
    { key: 'building_name', label: 'Building' },
    { key: 'room_number', label: 'Room' },
    { key: 'room_description', label: 'Description' },
    { key: 'department', label: 'Department' },
    { key: 'key_count', label: 'Keys' },
  ],
  buildings: [
    { key: 'building', label: 'Building' },
    { key: 'assigned', label: 'Assigned' },
    { key: 'available', label: 'Available' },
  ],
  inventory: [
    { key: 'key_number', label: 'Key Number' },
    { key: 'key_type_name', label: 'Type' },
    { key: 'building_name', label: 'Building' },
    { key: 'room_number', label: 'Room' },
    { key: 'status', label: 'Status' },
    { key: 'current_holder_name', label: 'Current Holder' },
  ],
  monthly: [
    { key: 'month', label: 'Month' },
    { key: 'issued', label: 'Issued' },
    { key: 'returned', label: 'Returned' },
    { key: 'lost', label: 'Lost' },
    { key: 'damaged', label: 'Damaged' },
  ],
  audit: [
    { key: 'created_at', label: 'Date' },
    { key: 'user_email', label: 'User' },
    { key: 'action', label: 'Action' },
    { key: 'module', label: 'Module' },
    { key: 'description', label: 'Description' },
  ],
  // Access Card Module (Requirement 1 §5) — additive.
  requests: [
    { key: 'request_number', label: 'Request #' },
    { key: 'request_type', label: 'Type' },
    { key: 'status', label: 'Status' },
    { key: 'requester_name', label: 'Requester' },
    { key: 'requester_employee_id', label: 'Employee ID' },
    { key: 'requester_department', label: 'Department' },
    { key: 'submitted_at', label: 'Submitted' },
  ],
  accessPermissions: [
    { key: 'holder_name', label: 'Holder' },
    { key: 'holder_employee_id', label: 'Employee ID' },
    { key: 'holder_department', label: 'Department' },
    { key: 'building_name', label: 'Building' },
    { key: 'room_number', label: 'Room/Area' },
    { key: 'permission_type_name', label: 'Type' },
    { key: 'end_date', label: 'End Date' },
    { key: 'status', label: 'Status' },
  ],
  accessGroupByDepartment: [
    { key: 'department', label: 'Department' },
    { key: 'count', label: 'Active Permissions' },
  ],
  accessGroupByBuilding: [
    { key: 'building', label: 'Building' },
    { key: 'count', label: 'Active Permissions' },
  ],
};

function columnsFor(key, endpoint) {
  if (endpoint === 'rooms') return REPORT_COLUMNS.rooms;
  if (endpoint === 'buildings') return REPORT_COLUMNS.buildings;
  if (endpoint === 'inventory') return REPORT_COLUMNS.inventory;
  if (endpoint === 'monthly-stats') return REPORT_COLUMNS.monthly;
  if (endpoint === 'audit') return REPORT_COLUMNS.audit;
  // Access Card Module (Requirement 1 §5) — additive.
  if (['access-pending', 'access-approved', 'access-rejected', 'access-user-activity'].includes(endpoint)) return REPORT_COLUMNS.requests;
  if (['access-active', 'access-expiring', 'access-by-room'].includes(endpoint)) return REPORT_COLUMNS.accessPermissions;
  if (endpoint === 'access-by-department') return REPORT_COLUMNS.accessGroupByDepartment;
  if (endpoint === 'access-by-building') return REPORT_COLUMNS.accessGroupByBuilding;
  return REPORT_COLUMNS.assignmentsLike;
}

let currentReport = null;

function findReport(key) { return REPORT_CARDS.find(r => r.key === key); }

function openReport(key) {
  currentReport = findReport(key);
  if (!currentReport) return;
  document.getElementById('reportViewer').style.display = 'block';
  document.getElementById('chartsRow').style.display = 'none';
  document.getElementById('reportViewerTitle').textContent = currentReport.title;
  renderFilterBar(currentReport);
  runReport();
  document.getElementById('reportViewer').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function closeReport() {
  document.getElementById('reportViewer').style.display = 'none';
  document.getElementById('chartsRow').style.display = 'grid';
  currentReport = null;
}

function renderFilterBar(report) {
  const fields = REPORT_FILTERS[report.key] || [];
  const bar = document.getElementById('reportFilterBar');
  const preset = report.preset || {};
  let html = '';

  if (fields.includes('status')) {
    const isKeyStatus = report.endpoint === 'inventory';
    const options = isKeyStatus
      ? `<option value="">All</option>
         <option value="available">Available</option>
         <option value="assigned">Assigned</option>
         <option value="lost">Lost</option>
         <option value="damaged">Damaged</option>
         <option value="retired">Retired</option>`
      : `<option value="">All</option>
         <option value="active"${preset.status === 'active' ? ' selected' : ''}>Active</option>
         <option value="overdue">Overdue</option>
         <option value="returned"${preset.status === 'returned' ? ' selected' : ''}>Returned</option>
         <option value="lost">Lost</option>
         <option value="damaged">Damaged</option>`;
    html += fieldWrap('Status', `<select class="form-control" id="rf_status" onchange="runReport()">${options}</select>`);
  }
  if (fields.includes('assignment_type')) {
    html += fieldWrap('Assignment Type', `<select class="form-control" id="rf_assignment_type" onchange="runReport()">
      <option value="">All</option>
      <option value="permanent">Permanent</option>
      <option value="temporary"${preset.assignment_type === 'temporary' ? ' selected' : ''}>Temporary</option>
    </select>`);
  }
  if (fields.includes('building')) {
    html += fieldWrap('Building', `<select class="form-control" id="rf_building" onchange="runReport()"><option value="">All</option></select>`);
    loadBuildingOptions();
  }
  if (fields.includes('key_type')) {
    html += fieldWrap('Key Type', `<select class="form-control" id="rf_key_type" onchange="runReport()"><option value="">All</option></select>`);
    loadKeyTypeOptions();
  }
  if (fields.includes('include_archived')) {
    html += `<label style="display:flex;align-items:center;gap:6px;font-size:.8rem;color:var(--text-secondary);padding-bottom:8px;">
      <input type="checkbox" id="rf_include_archived" onchange="runReport()"> Include Archived</label>`;
  }
  if (fields.includes('date_range')) {
    html += fieldWrap('From', `<input class="form-control" type="date" id="rf_date_from" onchange="runReport()">`);
    html += fieldWrap('To', `<input class="form-control" type="date" id="rf_date_to" onchange="runReport()">`);
  }
  if (fields.includes('months')) {
    html += fieldWrap('Months', `<select class="form-control" id="rf_months" onchange="runReport()">
      <option value="3">Last 3</option><option value="6">Last 6</option><option value="12" selected>Last 12</option><option value="24">Last 24</option>
    </select>`);
  }
  if (fields.includes('module')) {
    html += fieldWrap('Module', `<input class="form-control" type="text" id="rf_module" placeholder="e.g. keys" oninput="debounceRunReport()">`);
  }
  if (fields.includes('action')) {
    html += fieldWrap('Action', `<input class="form-control" type="text" id="rf_action" placeholder="e.g. CREATE" oninput="debounceRunReport()">`);
  }

  bar.innerHTML = html || '<span style="font-size:.82rem;color:var(--text-muted);">No filters for this report.</span>';
}

function fieldWrap(label, controlHtml) {
  return `<div style="min-width:150px;"><label class="form-label" style="font-size:.72rem;margin-bottom:4px;">${label}</label>${controlHtml}</div>`;
}

async function loadBuildingOptions() {
  try {
    const res = await API.get(APP_URL + '/api/buildings/index.php');
    const sel = document.getElementById('rf_building');
    if (!sel) return;
    res.data.forEach(b => sel.insertAdjacentHTML('beforeend', `<option value="${b.id}">${esc(b.name)}</option>`));
  } catch (e) { /* non-fatal */ }
}

async function loadKeyTypeOptions() {
  try {
    const res = await API.get(APP_URL + '/api/key-types/index.php');
    const sel = document.getElementById('rf_key_type');
    if (!sel) return;
    res.data.forEach(t => sel.insertAdjacentHTML('beforeend', `<option value="${t.id}">${esc(t.name)}</option>`));
  } catch (e) { /* non-fatal */ }
}

function currentFilterParams() {
  const params = new URLSearchParams();
  const preset = (currentReport && currentReport.preset) || {};
  Object.entries(preset).forEach(([k, v]) => params.set(k, v));

  const map = {
    rf_status: 'status', rf_assignment_type: 'assignment_type', rf_building: 'building_id',
    rf_key_type: 'key_type_id', rf_date_from: 'date_from', rf_date_to: 'date_to',
    rf_months: 'months', rf_module: 'module', rf_action: 'action',
  };
  Object.entries(map).forEach(([id, param]) => {
    const el = document.getElementById(id);
    if (el && el.value) params.set(param, el.value);
  });
  const archived = document.getElementById('rf_include_archived');
  if (archived && archived.checked) params.set('include_archived', '1');

  return params;
}

function validateDateRange() {
  const from = document.getElementById('rf_date_from');
  const to = document.getElementById('rf_date_to');
  if (from && to && from.value && to.value && from.value > to.value) {
    showReportError('The start date must be on or before the end date.');
    return false;
  }
  return true;
}

let _reportDebounce = null;
function debounceRunReport() {
  clearTimeout(_reportDebounce);
  _reportDebounce = setTimeout(runReport, 400);
}

function showReportError(msg) {
  const errEl = document.getElementById('reportError');
  errEl.textContent = msg;
  errEl.style.display = msg ? 'block' : 'none';
}

async function runReport() {
  if (!currentReport) return;
  showReportError('');
  if (!validateDateRange()) {
    document.getElementById('reportTableBody').innerHTML = '';
    document.getElementById('reportViewerCount').textContent = '';
    return;
  }

  const params = currentFilterParams();
  params.set('format', 'json');
  const tbody = document.getElementById('reportTableBody');
  const thead = document.getElementById('reportTableHead');
  tbody.innerHTML = '<tr><td style="text-align:center;padding:30px;color:var(--text-muted);">Loading…</td></tr>';

  try {
    const res = await API.get(APP_URL + `/api/reports/${currentReport.endpoint}.php?` + params.toString());
    const rows = res.data || [];
    const cols = columnsFor(currentReport.key, currentReport.endpoint);
    thead.innerHTML = cols.map(c => `<th>${esc(c.label)}</th>`).join('');
    document.getElementById('reportViewerCount').textContent = `(${rows.length})`;
    document.getElementById('reportRowNote').textContent = rows.length ? `${rows.length} row(s)` : '';

    if (!rows.length) {
      tbody.innerHTML = `<tr><td colspan="${cols.length}"><div class="empty-state"><i class="bi bi-inbox empty-state-icon"></i><div class="empty-state-title">No records match these filters</div></div></td></tr>`;
      return;
    }
    tbody.innerHTML = rows.map(r => `<tr>${cols.map(c => `<td>${esc(fmtCell(r[c.key]))}</td>`).join('')}</tr>`).join('');
  } catch (e) {
    showReportError(e.message);
    thead.innerHTML = '';
    tbody.innerHTML = '';
    document.getElementById('reportViewerCount').textContent = '';
  }
}

function fmtCell(v) {
  if (v === null || v === undefined) return '—';
  if (typeof v === 'string' && /^\d{4}-\d{2}-\d{2}T/.test(v)) return v.substring(0, 10);
  return v;
}

function exportCurrentReport(format) {
  if (!currentReport) return;
  if (!validateDateRange()) return;
  const params = currentFilterParams();
  params.set('type', currentReport.endpoint === 'monthly-stats' ? 'monthly-stats' : currentReport.endpoint);
  params.set('format', format);
  window.open(`${APP_URL}/api/reports/export.php?` + params.toString(), '_blank');
}

function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

// ── Overview charts (shown when no report is open) ─────────────────────
let _reportsBuildingChart = null;
let _lastReportsBuildingRows = [];

async function loadCharts() {
  try {
    const buildings = (await API.get(APP_URL + '/api/reports/buildings.php')).data;
    _lastReportsBuildingRows = buildings;
    _reportsBuildingChart = renderBuildingUsageChart('buildingChart', 'buildingChartInner', buildings, _reportsBuildingChart);

    const stats = (await API.get(APP_URL + '/api/assignments/index.php?per_page=1')).meta.stats || {};
    new Chart(document.getElementById('statusChart'), {
      type: 'doughnut',
      data: {
        labels: ['Active', 'Overdue', 'Returned', 'Lost', 'Damaged'],
        datasets: [{
          data: [stats.active, stats.overdue, stats.returned, stats.lost, stats.damaged].map(v => Number(v ?? 0)),
          backgroundColor: ['#3b82f6', '#ef4444', '#10b981', '#f59e0b', '#8b5cf6'],
        }],
      },
      options: { responsive: true, plugins: { legend: { position: 'bottom' } } },
    });
  } catch (e) { /* non-fatal */ }
}

document.addEventListener('DOMContentLoaded', loadCharts);

window.addEventListener('resize', () => debounceRecalcChartWidths(() => {
  if (_lastReportsBuildingRows.length && document.getElementById('buildingChartInner')) {
    _reportsBuildingChart = renderBuildingUsageChart('buildingChart', 'buildingChartInner', _lastReportsBuildingRows, _reportsBuildingChart);
  }
}));
JS;

require_once __DIR__ . '/../partials/footer.php';
