<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Models\AuditLog;

if (Auth::isLoggedIn()) {
    $user = Auth::user();
    AuditLog::record('LOGOUT', 'Auth', $user['id'] ?? null, null, null, 'User signed out');
}

// Destroy the local session completely
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

// Also end the Entra ID session, then return to the login page
$logoutUrl = 'https://login.microsoftonline.com/' . $_ENV['ENTRA_TENANT_ID'] . '/oauth2/v2.0/logout'
    . '?post_logout_redirect_uri=' . urlencode(APP_URL . '/login.php');

header('Location: ' . $logoutUrl);
exit;
