<?php

declare(strict_types=1);

use App\Helpers\Auth;
use App\Models\Setting;

$currentUser = Auth::user();
$activePage  = $activePage ?? '';

$footerAppName = Setting::get('app_name', APP_NAME) ?? APP_NAME;
$footerVersion = Setting::get('app_version', '') ?? '';

// Module 00 simplifies to two roles (System Administrator, Key
// Administrator) with no per-module permission matrix, no approval
// workflow, and no self-service portal — every item below is visible to
// both roles except User Management and Settings (System Admin only).
$nav = [
    ['id' => 'dashboard',   'icon' => 'bi-grid-1x2-fill',           'label' => 'Dashboard',          'page' => 'dashboard',   'roles' => ['system_admin', 'key_admin']],
    ['id' => 'inventory',   'icon' => 'bi-archive-fill',            'label' => 'Key Inventory',       'page' => 'inventory',   'roles' => ['system_admin', 'key_admin']],
    ['id' => 'rooms',       'icon' => 'bi-building',                'label' => 'Rooms',               'page' => 'rooms',       'roles' => ['system_admin', 'key_admin']],
    ['id' => 'holders',     'icon' => 'bi-person-badge-fill',       'label' => 'Key Holders',         'page' => 'holders',     'roles' => ['system_admin', 'key_admin']],
    ['id' => 'assignments', 'icon' => 'bi-arrow-right-circle-fill', 'label' => 'Assignments',         'page' => 'assignments', 'roles' => ['system_admin', 'key_admin']],
    ['id' => 'returns',     'icon' => 'bi-arrow-return-left',       'label' => 'Returns',             'page' => 'returns',     'roles' => ['system_admin', 'key_admin']],
    // Access Card Module / Request Workflow (additive — Requirements 1-3).
    ['id' => 'requests',           'icon' => 'bi-inbox-fill',     'label' => 'Key & Access Requests', 'page' => 'requests',           'roles' => ['system_admin', 'key_admin']],
    ['id' => 'access-permissions', 'icon' => 'bi-door-open-fill', 'label' => 'Access Permissions',        'page' => 'access-permissions', 'roles' => ['system_admin', 'key_admin']],
    ['id' => 'my-approvals',       'icon' => 'bi-person-check-fill', 'label' => 'My Approvals',           'page' => 'my-approvals',       'roles' => ['supervisor']],
    ['id' => 'reports',     'icon' => 'bi-bar-chart-line-fill',     'label' => 'Reports & Analytics', 'page' => 'reports',     'roles' => ['system_admin', 'key_admin']],
    // Module 04 §6/§8: Audit Trail is System Admin only — Key Admin gets
    // the other reports but not this one. Kept out of $nav (which every
    // role in the list sees) rather than filtered per-item, so it can't
    // accidentally regress if $nav's default roles change later.
    ['id' => 'audit',       'icon' => 'bi-shield-check',            'label' => 'Audit Trail',         'page' => 'audit',       'roles' => ['system_admin']],
];

$adminNav = [
    ['id' => 'users',         'icon' => 'bi-people-fill',    'label' => 'User Management',      'page' => 'users',         'roles' => ['system_admin']],
    ['id' => 'archive',       'icon' => 'bi-box-seam-fill',  'label' => 'Archive Manager',       'page' => 'archive',       'roles' => ['system_admin']],
    ['id' => 'notifications', 'icon' => 'bi-envelope-fill',  'label' => 'Notification History', 'page' => 'notifications', 'roles' => ['system_admin']],
    ['id' => 'settings',      'icon' => 'bi-gear-fill',      'label' => 'Settings',              'page' => 'settings',      'roles' => ['system_admin']],
];

$initials = 'U';
if ($currentUser) {
    $parts    = preg_split('/\s+/', trim((string) $currentUser['display_name']));
    $initials = strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? '', 0, 1));
}
?>
<!--
  MOBILE & TABLET RESPONSIVE ENHANCEMENT
  Backdrop for the off-canvas sidebar drawer on tablet/mobile widths
  (see kms.css ".sidebar-backdrop" and app.js toggleSidebar()/
  closeMobileSidebar()). Hidden entirely on desktop widths via CSS, and
  hidden by default here (no "show" class) so it never intercepts clicks
  on desktop or before JS has run.
-->
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="closeMobileSidebar()"></div>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="sidebar-brand-logo">KMS</div>
    <div class="sidebar-brand-text">
      <div class="sidebar-brand-title">Key Management</div>
      <div class="sidebar-brand-sub">NAU Facilities &amp; Ops</div>
    </div>
    <!-- MOBILE & TABLET RESPONSIVE ENHANCEMENT: only rendered visible by
         CSS at ≤1024px — lets a touch user close the drawer without
         having to find/re-tap the topbar hamburger button behind it. -->
    <button type="button" class="sidebar-mobile-close" onclick="closeMobileSidebar()" aria-label="Close navigation menu">
      <i class="bi bi-x-lg"></i>
    </button>
  </div>

  <nav class="sidebar-nav">
    <p class="nav-section-label">Main Menu</p>
    <ul>
      <?php foreach ($nav as $item): ?>
        <?php if (!Auth::hasRole($item['roles'])) continue; ?>
        <li class="nav-item">
          <a class="nav-link<?= $activePage === $item['id'] ? ' active' : '' ?>" id="nav-<?= htmlspecialchars($item['id']) ?>" href="<?= APP_URL ?>/pages/<?= htmlspecialchars($item['page']) ?>.php">
            <i class="bi <?= htmlspecialchars($item['icon']) ?> nav-icon"></i>
            <span class="nav-text"><?= htmlspecialchars($item['label']) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>

    <?php $visibleAdmin = array_filter($adminNav, fn ($i) => Auth::hasRole($i['roles'])); ?>
    <?php if (!empty($visibleAdmin)): ?>
      <p class="nav-section-label" style="margin-top:12px;">Administration</p>
      <ul>
        <?php foreach ($visibleAdmin as $item): ?>
          <li class="nav-item">
            <a class="nav-link<?= $activePage === $item['id'] ? ' active' : '' ?>" href="<?= APP_URL ?>/pages/<?= htmlspecialchars($item['page']) ?>.php">
              <i class="bi <?= htmlspecialchars($item['icon']) ?> nav-icon"></i>
              <span class="nav-text"><?= htmlspecialchars($item['label']) ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </nav>

  <div class="sidebar-user">
    <div class="sidebar-avatar"><?= htmlspecialchars($initials) ?></div>
    <div class="sidebar-user-info">
      <div class="sidebar-user-name"><?= htmlspecialchars($currentUser['display_name'] ?? 'Guest') ?></div>
      <div class="sidebar-user-role"><?= htmlspecialchars(str_replace('_', ' ', $currentUser['role'] ?? '')) ?></div>
    </div>
  </div>
  <div class="sidebar-footer" style="padding:8px 16px 14px;font-size:.65rem;color:rgba(255,255,255,.35);text-align:center;">
    <?= htmlspecialchars($footerAppName) ?><?= $footerVersion ? ' &middot; v' . htmlspecialchars($footerVersion) : '' ?>
  </div>
</aside>
