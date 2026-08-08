<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';
use App\Helpers\{Auth, Csrf};
use App\Models\{Setting, Building, KeyType};

Auth::require(['system_admin']);

$pageTitle  = 'Settings';
$activePage = 'settings';

require_once __DIR__ . '/../partials/head.php';
require_once __DIR__ . '/../partials/sidebar.php';
require_once __DIR__ . '/../partials/topbar.php';

$settings  = Setting::all();
$buildings = Building::all();
$keyTypes  = KeyType::all();

function settingValue(array $settings, string $key, string $default = ''): string
{
    return $settings[$key]['value'] ?? $default;
}
?>

<main class="main-content">
  <div class="page-header">
    <div>
      <div class="page-title">Settings</div>
      <div class="page-subtitle">System configuration, lookups, and health — visible to System Administrators only.</div>
    </div>
  </div>

  <div class="module-tabs">
    <button class="module-tab active" onclick="showTab('general', this)">General</button>
    <button class="module-tab" onclick="showTab('lookups', this)">Buildings &amp; Key Types</button>
    <button class="module-tab" onclick="showTab('email', this)">Email</button>
    <button class="module-tab" onclick="showTab('health', this)">System Health</button>
  </div>

  <!-- General -->
  <div id="tab-general" class="card">
    <div class="card-header"><div class="card-title"><i class="bi bi-gear-fill"></i> General Settings</div></div>
    <div class="card-body">
      <?= Csrf::field() ?>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Application Name</label>
          <input class="form-control" type="text" id="sAppName" value="<?= htmlspecialchars(settingValue($settings, 'app_name', APP_NAME)) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Session Timeout (minutes)</label>
          <input class="form-control" type="number" id="sSessionTimeout" value="<?= htmlspecialchars(settingValue($settings, 'session_timeout_minutes', (string) (SESSION_LIFETIME / 60))) ?>" disabled>
          <p class="form-hint">Set via <code>SESSION_LIFETIME</code> in <code>.env</code> (seconds). Shown here for reference only.</p>
        </div>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">System Administrator Contact Name</label>
          <input class="form-control" type="text" id="sSysadminName" value="<?= htmlspecialchars(settingValue($settings, 'sysadmin_contact_name')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">System Administrator Contact Email</label>
          <input class="form-control" type="email" id="sSysadminEmail" value="<?= htmlspecialchars(settingValue($settings, 'sysadmin_contact_email')) ?>">
        </div>
      </div>
      <p class="form-hint" style="margin-bottom:10px;">Shown on the Access Not Authorized page to anyone whose SSO sign-in isn't provisioned.</p>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('app_name', document.getElementById('sAppName').value)">Save App Name</button>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('sysadmin_contact_name', document.getElementById('sSysadminName').value)">Save Contact Name</button>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('sysadmin_contact_email', document.getElementById('sSysadminEmail').value)">Save Contact Email</button>

      <hr style="margin:20px 0;border-color:var(--border-color);">

      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Pickup Hours</label>
          <input class="form-control" type="text" id="sPickupHours" value="<?= htmlspecialchars(settingValue($settings, 'pickup_hours')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Pickup Location</label>
          <input class="form-control" type="text" id="sPickupLocation" value="<?= htmlspecialchars(settingValue($settings, 'pickup_location', 'Facilities & Operations Front Desk')) ?>">
        </div>
      </div>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Default Due Days (temporary assignments)</label>
          <input class="form-control" type="number" min="1" max="365" id="sDefaultDueDays" value="<?= htmlspecialchars(settingValue($settings, 'default_due_days', '90')) ?>">
        </div>
      </div>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('pickup_hours', document.getElementById('sPickupHours').value)">Save Pickup Hours</button>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('pickup_location', document.getElementById('sPickupLocation').value)">Save Pickup Location</button>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('default_due_days', document.getElementById('sDefaultDueDays').value)">Save Due Days</button>
      <p class="form-hint" style="margin-top:14px;">App version: <?= htmlspecialchars(settingValue($settings, 'app_version', '2.0.0')) ?></p>
    </div>
  </div>

  <!-- Lookups -->
  <div id="tab-lookups" class="card" style="display:none;">
    <div class="grid-2">
      <div>
        <div class="card-header"><div class="card-title"><i class="bi bi-building"></i> Buildings</div></div>
        <div class="card-body">
          <ul id="buildingList" style="list-style:none;margin-bottom:14px;">
            <?php foreach ($buildings as $b): ?>
              <li style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border-color);<?= $b['is_active'] ? '' : 'opacity:.55;' ?>">
                <span><?= htmlspecialchars($b['name']) ?> <span style="color:var(--text-muted);">(<?= htmlspecialchars($b['code'] ?? '') ?>)</span><?= $b['is_active'] ? '' : ' <span class="badge badge-inactive">Inactive</span>' ?></span>
                <button class="btn btn-ghost btn-sm" onclick="toggleLookupActive('building','<?= htmlspecialchars($b['id']) ?>', <?= $b['is_active'] ? 'true' : 'false' ?>)"><?= $b['is_active'] ? 'Deactivate' : 'Activate' ?></button>
              </li>
            <?php endforeach; ?>
          </ul>
          <div style="display:flex;gap:8px;">
            <input class="form-control" type="text" id="newBuildingName" placeholder="Building name">
            <input class="form-control" type="text" id="newBuildingCode" placeholder="Code" style="width:90px;">
            <button class="btn btn-primary btn-sm" onclick="addBuilding()"><i class="bi bi-plus-lg"></i></button>
          </div>
        </div>
      </div>
      <div>
        <div class="card-header"><div class="card-title"><i class="bi bi-key-fill"></i> Key Types</div></div>
        <div class="card-body">
          <ul id="keyTypeList" style="list-style:none;margin-bottom:14px;">
            <?php foreach ($keyTypes as $t): ?>
              <li style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border-color);<?= $t['is_active'] ? '' : 'opacity:.55;' ?>">
                <span><?= htmlspecialchars($t['name']) ?><?= $t['is_active'] ? '' : ' <span class="badge badge-inactive">Inactive</span>' ?></span>
                <button class="btn btn-ghost btn-sm" onclick="toggleLookupActive('key_type','<?= htmlspecialchars($t['id']) ?>', <?= $t['is_active'] ? 'true' : 'false' ?>)"><?= $t['is_active'] ? 'Deactivate' : 'Activate' ?></button>
              </li>
            <?php endforeach; ?>
          </ul>
          <div style="display:flex;gap:8px;">
            <input class="form-control" type="text" id="newKeyType" placeholder="Key type name">
            <button class="btn btn-primary btn-sm" onclick="addKeyType()"><i class="bi bi-plus-lg"></i></button>
          </div>
        </div>
      </div>
    </div>
    <p class="form-hint" style="padding:0 22px 16px;">Deactivated buildings/key types no longer appear when adding new rooms or keys, but existing records that reference them are unaffected. There is no permanent delete — per Module 02, lookups in use can only be deactivated.</p>
  </div>

  <!-- Email -->
  <div id="tab-email" class="card" style="display:none;">
    <div class="card-header"><div class="card-title"><i class="bi bi-envelope-fill"></i> Email Settings</div></div>
    <div class="card-body">
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">From Address</label>
          <input class="form-control" type="email" id="sMailFrom" oninput="updateTestEmailButton()" value="<?= htmlspecialchars(settingValue($settings, 'mail_from_address')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">From Name</label>
          <input class="form-control" type="text" id="sMailFromName" oninput="updateTestEmailButton()" value="<?= htmlspecialchars(settingValue($settings, 'mail_from_name')) ?>">
        </div>
      </div>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('mail_from_address', document.getElementById('sMailFrom').value)">Save From Address</button>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('mail_from_name', document.getElementById('sMailFromName').value)">Save From Name</button>
      <hr style="margin:20px 0;border-color:var(--border-color);">
      <button class="btn btn-outline btn-sm" id="btnTestEmail" onclick="sendTestEmail()"><i class="bi bi-send"></i> Send Test Email to Myself</button>
      <p class="form-hint" id="testEmailHint" style="display:none;">Fill in and save the From Address and From Name above to enable this.</p>

      <hr style="margin:20px 0;border-color:var(--border-color);">

      <h4 style="font-size:.9rem;margin-bottom:12px;">Reminder Schedule</h4>
      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Return Reminder — days before due date</label>
          <input class="form-control" type="number" min="1" max="365" id="sReturnReminderDays" value="<?= htmlspecialchars(settingValue($settings, 'return_reminder_days_before', '3')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Overdue Reminder — repeat interval (days)</label>
          <input class="form-control" type="number" min="1" max="365" id="sOverdueReminderInterval" value="<?= htmlspecialchars(settingValue($settings, 'overdue_reminder_interval_days', '3')) ?>">
        </div>
      </div>
      <p class="form-hint">A Return Reminder queues once an assignment is within this many days of its due date. Overdue Reminders repeat at most once per interval, so holders aren't emailed daily.</p>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('return_reminder_days_before', document.getElementById('sReturnReminderDays').value)">Save Return Reminder</button>
      <button class="btn btn-primary btn-sm" onclick="saveSetting('overdue_reminder_interval_days', document.getElementById('sOverdueReminderInterval').value)">Save Overdue Interval</button>
    </div>
  </div>

  <!-- Health -->
  <div id="tab-health" class="card" style="display:none;">
    <div class="card-header"><div class="card-title"><i class="bi bi-heart-pulse-fill"></i> System Health</div></div>
    <div class="card-body" id="healthBody">Loading…</div>
  </div>
</main>

<?php
$inlineScript = <<<'JS'
function showTab(name, btn) {
  document.querySelectorAll('.module-tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');
  ['general', 'lookups', 'email', 'health'].forEach(t => {
    document.getElementById('tab-' + t).style.display = t === name ? 'block' : 'none';
  });
  if (name === 'health') loadHealth();
  if (name === 'email') updateTestEmailButton();
}

function updateTestEmailButton() {
  const from = document.getElementById('sMailFrom').value.trim();
  const fromName = document.getElementById('sMailFromName').value.trim();
  const ready = from.length > 0 && fromName.length > 0;
  document.getElementById('btnTestEmail').disabled = !ready;
  document.getElementById('testEmailHint').style.display = ready ? 'none' : 'block';
}

async function saveSetting(key, value) {
  try {
    await API.post(APP_URL + '/api/settings/index.php', { resource: 'setting', key, value });
    showToast('Setting saved', 'success');
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function addBuilding() {
  const name = document.getElementById('newBuildingName').value.trim();
  const code = document.getElementById('newBuildingCode').value.trim();
  if (!name) return showToast('Building name is required', 'warning');
  try {
    await API.post(APP_URL + '/api/buildings/index.php', { name, code: code || null });
    showToast('Building added', 'success');
    location.reload();
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function addKeyType() {
  const name = document.getElementById('newKeyType').value.trim();
  if (!name) return showToast('Key type name is required', 'warning');
  try {
    await API.post(APP_URL + '/api/key-types/index.php', { name });
    showToast('Key type added', 'success');
    location.reload();
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function toggleLookupActive(resource, id, isActive) {
  const endpoint = resource === 'building' ? '/api/buildings/detail.php' : '/api/key-types/detail.php';
  try {
    await API.put(APP_URL + endpoint + `?id=${id}`, { action: 'set_active', is_active: !isActive });
    showToast(isActive ? 'Deactivated' : 'Activated', 'success');
    location.reload();
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function sendTestEmail() {
  try {
    const res = await API.post(APP_URL + '/api/notifications/test_send.php', {});
    showToast(res.message, 'success');
  } catch (e) {
    showToast(e.message, 'warning');
  }
}

async function loadHealth() {
  const el = document.getElementById('healthBody');
  el.textContent = 'Loading…';
  try {
    const res = await API.get(APP_URL + '/api/settings/health.php');
    const h = res.data;
    el.innerHTML = `
      <div class="grid-2">
        <div><strong>Database:</strong> ${h.db_connected ? '<span class="badge badge-active">Connected</span>' : '<span class="badge badge-danger">Disconnected</span>'}</div>
        <div><strong>PHP Version:</strong> ${h.php_version}</div>
        <div><strong>App Environment:</strong> ${h.app_env}</div>
        <div><strong>App Version:</strong> ${h.app_version}</div>
        <div><strong>Excel Export:</strong> ${h.excel_export_available ? '<span class="badge badge-active">Available</span>' : '<span class="badge badge-warning">Not installed</span>'}</div>
        <div><strong>PDF Export:</strong> ${h.pdf_export_available ? '<span class="badge badge-active">Available</span>' : '<span class="badge badge-warning">Not installed</span>'}</div>
        <div><strong>Notifications Queued:</strong> ${h.notifications.queued}</div>
        <div><strong>Notifications Failed:</strong> ${h.notifications.failed}</div>
      </div>`;
  } catch (e) {
    el.innerHTML = `<span style="color:var(--status-danger);">${e.message}</span>`;
  }
}
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

document.addEventListener('DOMContentLoaded', updateTestEmailButton);
JS;

require_once __DIR__ . '/../partials/footer.php';
