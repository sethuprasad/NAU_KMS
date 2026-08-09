<?php

declare(strict_types=1);

require_once __DIR__ . '/app/Config/config.php';

use App\Helpers\Auth;
use App\Helpers\Csrf;

// Already logged in — go straight to the app
if (Auth::isLoggedIn()) {
    header('Location: ' . APP_URL . '/pages/dashboard.php');
    exit;
}

// Build the Entra ID authorization URL. `state` is stored server-side and
// re-checked in sso_callback.php — this is the OAuth equivalent of a CSRF token.
$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state'] = $state;

$authUrl = 'https://login.microsoftonline.com/' . $_ENV['ENTRA_TENANT_ID'] . '/oauth2/v2.0/authorize?' . http_build_query([
    'client_id'     => $_ENV['ENTRA_CLIENT_ID'],
    'response_type' => 'code',
    'redirect_uri'  => $_ENV['ENTRA_REDIRECT_URI'],
    'response_mode' => 'query',
    'scope'         => 'openid profile email offline_access',
    'state'         => $state,
]);

$errorMsg = isset($_GET['error']) ? (string) $_GET['error'] : null;

// ================================
// DEVELOPMENT ONLY - REMOVE BEFORE PRODUCTION
// Gate for the two temporary auth options below. This checks APP_ENV itself
// (not just hiding markup) so a bookmarked/known URL still won't work if
// this file ever ships with APP_ENV=production left in .env.
// ================================
$devAuthEnabled = APP_ENV !== 'production';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign In — NAU Key Management System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/kms.css">
</head>
<body style="margin:0;">
<div class="login-wrapper">
  <div style="position:absolute;top:-120px;left:-80px;width:500px;height:500px;border-radius:50%;background:rgba(255,196,37,.06);pointer-events:none"></div>
  <div style="position:absolute;bottom:-100px;right:-60px;width:380px;height:380px;border-radius:50%;background:rgba(255,255,255,.04);pointer-events:none"></div>

  <div class="login-card">
    <div class="login-logo">
      <div class="login-logo-mark">KMS</div>
      <div class="login-logo-text">
        <h1>NAU Key Management</h1>
        <p>Department of Facilities &amp; Operations</p>
      </div>
    </div>

    <?php if ($devAuthEnabled): ?>
    <!-- ================================
         DEVELOPMENT ONLY - REMOVE BEFORE PRODUCTION
         Visible banner so dev mode is obvious in the browser, not just in code.
         ================================ -->
    <div class="alert alert-info" style="margin-bottom:16px;">
      <i class="bi bi-cone-striped alert-icon"></i>
      <div><strong>Development mode</strong> — temporary sign-in options are enabled (<code>APP_ENV=<?= htmlspecialchars(APP_ENV, ENT_QUOTES, 'UTF-8') ?></code>).</div>
    </div>
    <?php endif; ?>

    <?php if ($errorMsg): ?>
    <div class="alert alert-warning" style="margin-bottom:20px;">
      <i class="bi bi-exclamation-triangle-fill alert-icon"></i>
      <div><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <?php endif; ?>

    <h2 style="font-size:1.35rem;margin-bottom:6px;">Welcome back</h2>
    <p style="color:var(--text-secondary);font-size:.875rem;margin-bottom:20px;line-height:1.5">
      Sign in with your NAU Microsoft account to continue. Your access level is determined by your assigned role.
    </p>

    <!-- Production auth path — untouched by the dev block below. -->
    <a href="<?= htmlspecialchars($authUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-azure">
      <svg width="20" height="20" viewBox="0 0 21 21" fill="none" xmlns="http://www.w3.org/2000/svg">
        <rect x="1" y="1" width="9" height="9" fill="#f25022"/>
        <rect x="11" y="1" width="9" height="9" fill="#7fba00"/>
        <rect x="1" y="11" width="9" height="9" fill="#00a4ef"/>
        <rect x="11" y="11" width="9" height="9" fill="#ffb900"/>
      </svg>
      Sign in with SSO
    </a>

    <!--
      Requirement 2: Public Request Portal entry point. Unlike the SSO/
      dev-auth options above and below, this deliberately does NOT log
      the person in — it links straight to the unauthenticated public
      portal (portal/index.php) for employees who only need to request a
      key or access card, without needing (or being granted) any KMS
      account.
    -->
    <div class="login-divider"><span>or</span></div>
    <a href="<?= APP_URL ?>/portal/index.php" class="btn btn-outline" style="width:100%;justify-content:center;">
      <i class="bi bi-send-fill"></i>&nbsp; Request Access (Key or Access Card)
    </a>
    <a href="<?= APP_URL ?>/portal/status.php" class="portal-nav-link" style="display:block;text-align:center;margin-top:10px;color:var(--nau-blue);">
      <i class="bi bi-search"></i> Check an Existing Request's Status
    </a>

    <?php if ($devAuthEnabled): ?>
    <!-- ================================
         DEVELOPMENT ONLY - REMOVE BEFORE PRODUCTION
         Temporary authentication options — delete this entire block plus
         api/auth/dev_supabase_login.php and api/auth/dev_bypass_login.php
         once Azure App Registration is confirmed working. The SSO button
         above is untouched by any of this.
         ================================ -->
    <div class="login-divider">or, for local development</div>

    <form method="POST" action="<?= APP_URL ?>/api/auth/dev_supabase_login.php" style="display:flex;flex-direction:column;gap:10px;margin-bottom:12px;">
      <?= Csrf::field() ?>
      <input class="form-control" type="email" name="email" placeholder="dev email" required autocomplete="username">
      <input class="form-control" type="password" name="password" placeholder="dev password" required autocomplete="current-password">
      <button type="submit" class="btn btn-outline" style="width:100%;justify-content:center;">
        <i class="bi bi-database-fill-lock"></i> Authenticate using Supabase
      </button>
    </form>

    <form method="POST" action="<?= APP_URL ?>/api/auth/dev_bypass_login.php">
      <?= Csrf::field() ?>
      <button type="submit" class="btn btn-ghost" style="width:100%;justify-content:center;border-style:dashed;">
        <i class="bi bi-unlock-fill"></i> Bypass / Admin (dev only)
      </button>
    </form>
    <?php endif; ?>

    <p style="font-size:.72rem;color:var(--text-muted);text-align:center;margin-top:16px;">
      Protected by Microsoft SSO &middot; Single Sign-On &middot; Zero Trust Architecture
    </p>
  </div>
</div>
</body>
</html>
