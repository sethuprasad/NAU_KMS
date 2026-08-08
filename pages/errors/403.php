<?php

declare(strict_types=1);

use App\Helpers\Auth;

// This file is `require`d by Auth::require() after headers may already be
// partially sent by the calling page, so it deliberately does NOT re-include
// app/Config/config.php — the including context has already loaded it.
$backUrl = Auth::isLoggedIn() ? APP_URL . '/pages/dashboard.php' : APP_URL . '/login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>403 Forbidden — NAU KMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/kms.css">
</head>
<body style="margin:0;">
<div class="login-wrapper">
  <div class="login-card" style="text-align:center;">
    <div style="font-size:3.2rem;color:var(--nau-gold-dark);margin-bottom:12px;"><i class="bi bi-shield-lock-fill"></i></div>
    <h2 style="margin-bottom:8px;">403 — Access Denied</h2>
    <p style="color:var(--text-secondary);font-size:.875rem;margin-bottom:24px;line-height:1.5;">
      You don't have permission to access this page. If you believe this is a mistake, contact your Key Administrator.
    </p>
    <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-azure" style="text-decoration:none;justify-content:center;">
      <i class="bi bi-house-fill"></i> Back to Dashboard
    </a>
  </div>
</div>
</body>
</html>
