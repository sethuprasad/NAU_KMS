<?php

declare(strict_types=1);

// ================================
// DEVELOPMENT ONLY - REMOVE BEFORE PRODUCTION
// Skips authentication entirely and logs in as a synthetic System
// Administrator so every role-gated feature can be exercised without
// Azure SSO. Delete this file, plus its button in login.php, once Azure
// SSO works. Retained per Module 00's instructions as a temporary
// development/testing auth path — will be replaced by real SSO later.
// ================================

require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Csrf;
use App\Models\AppUser;
use App\Models\AuditLog;

if (APP_ENV === 'production') {
    http_response_code(404);
    exit('Not found.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . APP_URL . '/login.php');
    exit;
}

Csrf::verify();

$devSsoSubject = 'dev-bypass-admin';
$user = AppUser::findBySsoSubject($devSsoSubject);

if (!$user) {
    $id = AppUser::create([
        'sso_subject'  => $devSsoSubject,
        'email'        => 'dev-admin@localhost.test',
        'display_name' => 'Dev Bypass Admin',
        'first_name'   => 'Dev',
        'last_name'    => 'Admin',
        'role'         => 'system_admin',
    ]);
    $user = AppUser::findById($id);
} else {
    AppUser::updateLastLogin($user['id'], $user['display_name']);
    $user = AppUser::findById($user['id']);
}

if (!$user) {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Could not provision dev admin user.'));
    exit;
}

session_regenerate_id(true);
$_SESSION['kms_user'] = [
    'id'           => $user['id'],
    'email'        => $user['email'],
    'display_name' => $user['display_name'],
    'first_name'   => $user['first_name'],
    'last_name'    => $user['last_name'],
    'initials'     => 'DA',
    'role'         => $user['role'],
    'logged_in_at' => time(),
    'dev_auth'     => 'bypass', // marks this session as issued via a dev-only path, no auth performed
];

AuditLog::record('LOGIN', 'Auth', $user['id'], null, null, 'DEV-ONLY bypass admin login — no authentication performed');

header('Location: ' . APP_URL . '/pages/dashboard.php');
exit;
