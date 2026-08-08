<?php

declare(strict_types=1);

// ================================
// DEVELOPMENT ONLY - REMOVE BEFORE PRODUCTION
// Authenticates against Supabase's own Auth (GoTrue) service, completely
// independent of the Microsoft Entra ID / SSO flow in sso_callback.php.
// Delete this file, plus its form in login.php, once Azure SSO works.
// Retained per Module 00's instructions as a temporary development/
// testing auth path.
//
// Supabase is used here strictly for Authentication (the /auth/v1
// password grant). Per project architecture, the local `app_users`
// profile/role table is still read and written exclusively through PDO
// (App\Database\DB) — never through a Supabase table/REST client.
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

$email    = strtolower(trim((string) ($_POST['email'] ?? '')));
$password = (string) ($_POST['password'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Email and password are required.'));
    exit;
}

if (SUPABASE_URL === '' || SUPABASE_ANON_KEY === '') {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('SUPABASE_URL / SUPABASE_ANON_KEY not configured.'));
    exit;
}

// Authenticate against Supabase Auth (GoTrue) — the only sanctioned use of
// Supabase in this project (Authentication / JWT). Local application data
// is never read from or written to via a Supabase table/REST client.
$ch = curl_init(SUPABASE_URL . '/auth/v1/token?grant_type=password');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode(['email' => $email, 'password' => $password]),
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'apikey: ' . SUPABASE_ANON_KEY,
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_TIMEOUT        => 10,
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);

if ($response === false || $httpCode !== 200) {
    error_log("Dev Supabase auth failed: {$curlErr} | HTTP {$httpCode} | {$response}");
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Invalid Supabase credentials.'));
    exit;
}

$authData  = json_decode((string) $response, true);
$supaUser  = $authData['user'] ?? null;
$supaEmail = strtolower((string) ($supaUser['email'] ?? $email));
$supaId    = (string) ($supaUser['id'] ?? '');

if ($supaId === '') {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Could not read Supabase identity.'));
    exit;
}

// Find or create the matching local `app_users` row, keyed by email since
// this dev path has no Entra `oid`. Deliberately kept local to this file
// rather than added to AppUser.php, so the permanent model has zero
// dev-only surface area to clean up later. Defaults to Key Administrator
// (the lower-privileged of the two roles) since this path is meant for
// exercising day-to-day inventory/assignment work, not admin functions —
// use the bypass-admin path for System Administrator testing instead.
$localUser = AppUser::findByEmail($supaEmail);
if (!$localUser) {
    $newId = AppUser::create([
        'sso_subject'  => 'dev-supabase:' . $supaId,
        'email'        => $supaEmail,
        'display_name' => $supaEmail,
        'first_name'   => 'Dev',
        'last_name'    => 'User',
        'role'         => 'key_admin',
    ]);
    $localUser = AppUser::findById($newId);
} else {
    AppUser::updateLastLogin($localUser['id'], $localUser['display_name']);
    $localUser = AppUser::findById($localUser['id']);
}

if (!$localUser || !$localUser['is_active']) {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Account inactive.'));
    exit;
}

session_regenerate_id(true);
$_SESSION['kms_user'] = [
    'id'           => $localUser['id'],
    'email'        => $localUser['email'],
    'display_name' => $localUser['display_name'],
    'first_name'   => $localUser['first_name'],
    'last_name'    => $localUser['last_name'],
    'initials'     => strtoupper(substr($localUser['first_name'] ?: 'U', 0, 1) . substr($localUser['last_name'] ?: '', 0, 1)),
    'role'         => $localUser['role'],
    'logged_in_at' => time(),
    'dev_auth'     => 'supabase', // marks this session as issued via a dev-only path
];

AuditLog::record('LOGIN', 'Auth', $localUser['id'], null, null, 'DEV-ONLY Supabase email/password login');

header('Location: ' . APP_URL . '/pages/dashboard.php');
exit;
