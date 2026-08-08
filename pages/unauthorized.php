<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';

use App\Helpers\Auth;
use App\Helpers\Sanitize;

// If someone with an active session somehow lands here, sign them out first
// so "Continue Without Access" below always starts from a clean slate.
if (Auth::isLoggedIn()) {
    $_SESSION = [];
    session_destroy();
    session_start();
}

$attemptedEmail = Sanitize::clean($_GET['email'] ?? '');

// Module 01 §2 — System Administrator contact info is pulled from `settings`.
$contactName  = '';
$contactEmail = '';
try {
    $contactName  = \App\Models\Setting::get('sysadmin_contact_name', '') ?? '';
    $contactEmail = \App\Models\Setting::get('sysadmin_contact_email', '') ?? '';
} catch (\Throwable $e) {
    // settings unavailable — page still renders with the generic message below
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Access Not Authorized — NAU KMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/kms.css">
</head>
<body style="margin:0;">
<div class="login-wrapper">
  <div class="login-card" style="max-width:520px;text-align:center;">
    <div style="width:64px;height:64px;border-radius:50%;background:#fee2e2;color:#b91c1c;display:flex;align-items:center;justify-content:center;font-size:1.8rem;margin:0 auto 20px;">
      <i class="bi bi-shield-lock-fill"></i>
    </div>
    <h2 style="font-size:1.3rem;margin-bottom:10px;">Access Not Authorized</h2>
    <p style="color:var(--text-secondary);font-size:.9rem;line-height:1.6;margin-bottom:18px;">
      <?php if ($attemptedEmail): ?>
        The account <strong><?= htmlspecialchars($attemptedEmail) ?></strong> signed in successfully with the
        university SSO, but it has not been provisioned in the NAU Key Management System.
      <?php else: ?>
        Your account signed in successfully with the university SSO, but it has not been provisioned in the
        NAU Key Management System.
      <?php endif; ?>
    </p>
    <p style="color:var(--text-secondary);font-size:.9rem;line-height:1.6;margin-bottom:22px;">
      Access to this system is granted by a System Administrator. If you believe you should have access,
      please contact one of the System Administrators below and reference the email address shown.
    </p>

    <?php if ($contactName || $contactEmail): ?>
    <div class="card" style="text-align:left;margin-bottom:22px;">
      <div class="card-header"><div class="card-title"><i class="bi bi-person-fill"></i> System Administrator Contact</div></div>
      <div class="card-body" style="padding:14px 22px;">
        <div style="padding:4px 0;">
          <?php if ($contactName): ?>
            <div style="font-weight:600;font-size:.85rem;"><?= htmlspecialchars($contactName) ?></div>
          <?php endif; ?>
          <?php if ($contactEmail): ?>
            <div style="font-size:.8rem;color:var(--text-muted);">
              <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail) ?></a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="alert alert-info" style="text-align:left;">
      <i class="bi bi-info-circle-fill alert-icon"></i>
      <div>
        You are currently in <strong>informational-only mode</strong> — no key management actions can be
        performed until an administrator grants you access.
      </div>
    </div>

    <div style="display:flex;gap:10px;margin-top:10px;">
      <a href="<?= APP_URL ?>/login.php" class="btn btn-outline" style="flex:1;justify-content:center;">
        <i class="bi bi-arrow-left"></i> Try Signing In Again
      </a>
      <a href="<?= APP_URL ?>/pages/continue-without-access.php" class="btn btn-ghost" style="flex:1;justify-content:center;">
        Continue Without Access <i class="bi bi-arrow-right"></i>
      </a>
    </div>
  </div>
</div>
</body>
</html>
