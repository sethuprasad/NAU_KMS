<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Full RBAC + session auth helper (replaces the Module 01 stub).
 *
 * Session inactivity timeout is already enforced globally by
 * app/Config/config.php (it clears $_SESSION when `_last_activity`
 * exceeds SESSION_LIFETIME, on every request). Auth intentionally does
 * NOT duplicate that logic — it only reads/writes the `kms_user` key.
 */
class Auth
{
    private const SESSION_KEY = 'kms_user';

    public static function user(): ?array
    {
        return $_SESSION[self::SESSION_KEY] ?? null;
    }

    public static function isLoggedIn(): bool
    {
        return isset($_SESSION[self::SESSION_KEY]);
    }

    /** Guard a page to any authenticated user; redirects to login otherwise. */
    public static function requireLogin(): void
    {
        if (!self::isLoggedIn()) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? null;
            header('Location: ' . APP_URL . '/login.php');
            exit;
        }
    }

    /** Guard a page to a specific set of roles; renders 403 if role doesn't match. */
    public static function require(array $roles): void
    {
        self::requireLogin();
        if (!self::hasRole($roles)) {
            http_response_code(403);
            $errorPage = __DIR__ . '/../../pages/errors/403.php';
            if (is_file($errorPage)) {
                require $errorPage;
            }
            exit;
        }
    }

    public static function hasRole(array $roles): bool
    {
        $userRole = self::user()['role'] ?? '';
        return in_array($userRole, $roles, true);
    }

    /** Guard an api/*.php endpoint. Returns a JSON error and halts on failure. */
    public static function apiGuard(array $roles = []): void
    {
        if (!self::isLoggedIn()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'data' => null, 'message' => 'Unauthenticated', 'errors' => []]);
            exit;
        }
        if ($roles && !self::hasRole($roles)) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'data' => null, 'message' => 'Insufficient permissions', 'errors' => []]);
            exit;
        }
    }

    /**
     * Guard a cron-only endpoint (api/cron/reminders.php, summaries.php).
     * Module 05 §5/§7/§10: "System Admin / cron" — accepts EITHER a valid
     * X-Cron-Token header matching CRON_SECRET, OR an authenticated System
     * Administrator session (so a human can trigger it manually from the
     * app without needing the server-side secret). Anything else is a 401,
     * not a silent no-op, so a misconfigured cron job is visible in logs.
     * Fails closed if CRON_SECRET was never configured — an empty secret
     * never matches an empty/missing header.
     */
    public static function cronGuard(): void
    {
        if (self::isLoggedIn() && self::hasRole(['system_admin'])) {
            return;
        }

        $provided = $_SERVER['HTTP_X_CRON_TOKEN'] ?? '';
        if (CRON_SECRET !== '' && $provided !== '' && hash_equals(CRON_SECRET, $provided)) {
            return;
        }

        http_response_code(401);
        header('Content-Type: application/json');
        error_log('Cron endpoint called without a valid token or System Admin session: ' . ($_SERVER['REQUEST_URI'] ?? ''));
        echo json_encode(['success' => false, 'data' => null, 'message' => 'Unauthorized', 'errors' => []]);
        exit;
    }
}
