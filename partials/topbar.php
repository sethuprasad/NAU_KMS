<?php

declare(strict_types=1);

use App\Helpers\Auth;

$currentUser = Auth::user();
$initials    = 'U';
if ($currentUser) {
    $parts    = preg_split('/\s+/', trim((string) $currentUser['display_name']));
    $initials = strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? '', 0, 1));
}
$notifications = $notifications ?? [];
?>
<header class="topbar" id="topbar">
  <button class="topbar-toggle" onclick="toggleSidebar()" aria-label="Toggle sidebar">
    <i class="bi bi-list" style="font-size:1.3rem;"></i>
  </button>

  <nav class="topbar-breadcrumb">
    <span class="crumb">KMS</span>
    <span style="margin:0 4px;"><i class="bi bi-chevron-right" style="font-size:.6rem;"></i></span>
    <span class="crumb active"><?= htmlspecialchars($pageTitle ?? 'Dashboard', ENT_QUOTES, 'UTF-8') ?></span>
  </nav>

  <div class="topbar-search" style="position:relative;flex:1;max-width:420px;margin:0 16px;">
    <div class="search-bar" style="width:100%;max-width:none;">
      <i class="bi bi-search"></i>
      <input type="text" id="globalSearchInput" placeholder="Search keys, rooms, buildings, holders…"
             autocomplete="off" style="width:100%;"
             oninput="handleGlobalSearchInput()" onkeydown="handleGlobalSearchKeydown(event)"
             onfocus="handleGlobalSearchFocus()">
    </div>
    <div id="globalSearchResults" style="display:none;position:absolute;top:calc(100% + 6px);left:0;right:0;background:#fff;border-radius:var(--radius-md);box-shadow:var(--shadow-lg);border:1px solid var(--border-color);max-height:70vh;overflow-y:auto;z-index:4000;"></div>
  </div>

  <div class="topbar-right">
    <div class="dropdown">
      <button class="topbar-btn" onclick="toggleDrop('notifDrop')" aria-label="Notifications">
        <i class="bi bi-bell-fill"></i>
        <?php if (!empty($notifications)): ?>
          <span class="notif-badge"><?= count($notifications) ?></span>
        <?php endif; ?>
      </button>
      <div class="dropdown-menu" id="notifDrop" style="min-width:300px;">
        <div class="dropdown-header">Notifications</div>
        <div style="padding:0 12px;">
          <?php if (empty($notifications)): ?>
            <div class="activity-item"><div class="activity-text" style="color:var(--text-muted);">You're all caught up.</div></div>
          <?php else: ?>
            <?php foreach ($notifications as $n): ?>
              <div class="activity-item">
                <i class="bi <?= htmlspecialchars($n['icon'] ?? 'bi-info-circle-fill') ?>" style="color:<?= htmlspecialchars($n['color'] ?? '#3b82f6') ?>;font-size:.95rem;margin-top:2px;"></i>
                <div>
                  <div class="activity-text"><?= htmlspecialchars($n['text']) ?></div>
                  <div class="activity-time"><?= htmlspecialchars($n['time']) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
        <div class="dropdown-divider"></div>
        <div style="padding:8px 16px;text-align:center;">
          <a href="#" style="font-size:.8rem;color:var(--nau-blue);font-weight:600;" onclick="event.preventDefault()">View all notifications</a>
        </div>
      </div>
    </div>

    <div class="dropdown">
      <button class="topbar-user-pill" onclick="toggleDrop('userDrop')">
        <div class="topbar-avatar"><?= htmlspecialchars($initials) ?></div>
        <span class="topbar-user-name"><?= htmlspecialchars(explode(' ', $currentUser['display_name'] ?? 'Guest')[0]) ?></span>
        <i class="bi bi-chevron-down" style="font-size:.65rem;color:var(--nau-blue);"></i>
      </button>
      <div class="dropdown-menu" id="userDrop">
        <div class="dropdown-header">Signed in as</div>
        <div style="padding:0 16px 12px;">
          <div style="font-size:.85rem;font-weight:600;"><?= htmlspecialchars($currentUser['display_name'] ?? 'Guest') ?></div>
          <div style="font-size:.75rem;color:var(--text-muted);"><?= htmlspecialchars($currentUser['email'] ?? '') ?></div>
          <div style="margin-top:4px;"><span class="badge badge-info"><?= htmlspecialchars(str_replace('_', ' ', $currentUser['role'] ?? '')) ?></span></div>
        </div>
        <div class="dropdown-divider"></div>
        <button class="dropdown-item" onclick="showToast('Profile page coming soon','info')"><i class="bi bi-person-fill"></i> My Profile</button>
        <button class="dropdown-item" onclick="showToast('Settings coming soon','info')"><i class="bi bi-gear-fill"></i> Settings</button>
        <div class="dropdown-divider"></div>
        <a class="dropdown-item" href="<?= APP_URL ?>/api/auth/logout.php" style="color:#ef4444;"><i class="bi bi-box-arrow-right"></i> Sign Out</a>
      </div>
    </div>
  </div>
</header>
