<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/Config/config.php';

use App\Models\AppUser;
use App\Models\AuditLog;

function base64UrlDecode(string $data): string
{
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    return (string) base64_decode(strtr($data, '-_', '+/'));
}

// 1. Validate state — the OAuth equivalent of a CSRF check on this redirect
$state = $_GET['state'] ?? '';
if (!hash_equals($_SESSION['oauth_state'] ?? '', (string) $state)) {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Invalid or expired login attempt. Please try again.'));
    exit;
}
unset($_SESSION['oauth_state']);

// 2. Entra returned an error (user cancelled, consent denied, tenant blocked, etc.)
if (isset($_GET['error'])) {
    $desc = $_GET['error_description'] ?? $_GET['error'];
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode((string) $desc));
    exit;
}

$code = (string) ($_GET['code'] ?? '');
if ($code === '') {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('No authorization code returned.'));
    exit;
}

// 3. Exchange the authorization code for tokens
$tenantId = $_ENV['ENTRA_TENANT_ID'];
$tokenUrl = "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token";

$ch = curl_init($tokenUrl);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'client_id'     => $_ENV['ENTRA_CLIENT_ID'],
        'client_secret' => $_ENV['ENTRA_CLIENT_SECRET'],
        'code'          => $code,
        'redirect_uri'  => $_ENV['ENTRA_REDIRECT_URI'],
        'grant_type'    => 'authorization_code',
        'scope'         => 'openid profile email offline_access',
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_TIMEOUT        => 15,
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);

if ($response === false || $httpCode !== 200) {
    error_log("Entra token exchange failed: {$curlErr} | HTTP {$httpCode} | {$response}");
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Sign-in failed. Please try again.'));
    exit;
}

$tokens  = json_decode((string) $response, true);
$idToken = $tokens['id_token'] ?? '';
$parts   = explode('.', (string) $idToken);

if (count($parts) !== 3) {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Invalid identity token received.'));
    exit;
}

$claims = json_decode(base64UrlDecode($parts[1]), true) ?: [];

$ssoSubject  = (string) ($claims['oid'] ?? '');
$email       = strtolower(trim((string) ($claims['email'] ?? $claims['preferred_username'] ?? '')));
$displayName = (string) ($claims['name'] ?? $email);

if ($ssoSubject === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: ' . APP_URL . '/login.php?error=' . urlencode('Could not read your identity from Microsoft. Please try again.'));
    exit;
}

// 4. Look up the local staff account. Per Module 00 §3, access is
// admin-provisioned only — there is no self-registration path, so an
// identity that isn't already in app_users is sent to the "Access Not
// Authorized" page instead of being auto-created.
$user = AppUser::findBySsoSubject($ssoSubject) ?? AppUser::findByEmail($email);

// Module 01 §2: "not found OR is_active = false" both resolve to the same
// Access Not Authorized page, with no session established either way — a
// disabled account should not be distinguishable from an unprovisioned one.
if (!$user || !$user['is_active']) {
    header('Location: ' . APP_URL . '/pages/unauthorized.php?email=' . urlencode($email));
    exit;
}

AppUser::updateLastLogin($user['id'], $displayName);
$user = AppUser::findById($user['id']);

// 5. Establish the session
session_regenerate_id(true);
$_SESSION['kms_user'] = [
    'id'           => $user['id'],
    'email'        => $user['email'],
    'display_name' => $user['display_name'],
    'first_name'   => $user['first_name'],
    'last_name'    => $user['last_name'],
    'initials'     => strtoupper(substr($user['first_name'] ?: 'U', 0, 1) . substr($user['last_name'] ?: '', 0, 1)),
    'role'         => $user['role'],
    'logged_in_at' => time(),
];

AuditLog::record('LOGIN', 'Auth', $user['id'], null, null, 'SSO login via Microsoft Entra ID');

$redirect = $_SESSION['redirect_after_login'] ?? (APP_URL . '/pages/dashboard.php');
unset($_SESSION['redirect_after_login']);

header('Location: ' . $redirect);
exit;
