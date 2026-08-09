<?php

declare(strict_types=1);

require_once __DIR__ . '/app/Config/config.php';

use App\Helpers\Auth;

if (!Auth::isLoggedIn()) {
    header('Location: ' . APP_URL . '/login.php');
    exit;
}

// Supervisors have no access to the admin Dashboard's underlying APIs
// (Auth::apiGuard(['system_admin','key_admin']) on those endpoints) — send
// them straight to their own queue instead (Access Card Module addition).
if ((Auth::user()['role'] ?? '') === 'supervisor') {
    header('Location: ' . APP_URL . '/pages/my-approvals.php');
    exit;
}

header('Location: ' . APP_URL . '/pages/dashboard.php');
exit;
