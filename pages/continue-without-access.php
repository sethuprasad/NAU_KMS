<?php

declare(strict_types=1);
require_once __DIR__ . '/../app/Config/config.php';

// Module 01 §2/§3: this page must show ONLY static informational content —
// never application data or navigation, and it must never establish or use
// a session even if one exists. No models, no API calls, nothing that
// touches app_users/keys/rooms/etc. If a logged-in session somehow exists,
// clear it so this page can never be used as a side-door into the app.
use App\Helpers\Auth;

if (Auth::isLoggedIn()) {
    $_SESSION = [];
    session_destroy();
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NAU Key Management System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/kms.css">
</head>
<body style="margin:0;">
<div class="login-wrapper">
  <div class="login-card" style="max-width:520px;text-align:center;">
    <div class="login-logo" style="justify-content:center;margin-bottom:18px;">
      <div class="login-logo-mark">KMS</div>
      <div class="login-logo-text">
        <h1>NAU Key Management</h1>
        <p>Department of Facilities &amp; Operations</p>
      </div>
    </div>

    <h2 style="font-size:1.15rem;margin-bottom:10px;">Informational Page</h2>
    <p style="color:var(--text-secondary);font-size:.9rem;line-height:1.65;">
      The NAU Key Management System is used by Facilities &amp; Operations staff to track building keys,
      key holders, and key issuance. Access is provisioned by a System Administrator — there is no
      self-registration.
    </p>
    <p style="color:var(--text-secondary);font-size:.9rem;line-height:1.65;">
      If you need a key issued or returned, please visit the Facilities &amp; Operations front desk during
      normal business hours. This page does not contain, load, or link to any key, room, or user data.
    </p>

    <a href="<?= APP_URL ?>/login.php" class="btn btn-outline" style="width:100%;justify-content:center;margin-top:14px;">
      <i class="bi bi-arrow-left"></i> Back to Sign In
    </a>
  </div>
</div>
</body>
</html>
