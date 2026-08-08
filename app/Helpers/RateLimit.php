<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Protects sensitive API endpoints from abuse (rapid-fire request
 * submission, brute-force approval clicking, etc.).
 *
 * Session-based counting — this project's session is already
 * cookie-backed, `session.use_strict_mode`d, and (per default PHP session
 * file locking) effectively serializes concurrent requests from the same
 * session, so this doesn't race under normal load. It is, by design,
 * per-logged-in-session rather than per-IP/global — swap for Redis/APCu
 * at higher scale, per the original spec's own caveat.
 */
class RateLimit
{
    /**
     * Check the rate limit for an action and halt with HTTP 429 if it's
     * been exceeded. Call this after Auth::apiGuard() so $_SESSION is
     * already the authenticated user's session.
     *
     * @param string $key     Unique action identifier (e.g. 'create_request')
     * @param int    $maxHits Maximum allowed hits per window
     * @param int    $window  Time window in seconds
     */
    public static function check(string $key, int $maxHits = 60, int $window = 60): void
    {
        $sessionKey = 'rl_' . $key;
        $now        = time();

        if (!isset($_SESSION[$sessionKey]) || $now > $_SESSION[$sessionKey]['reset_at']) {
            $_SESSION[$sessionKey] = ['count' => 0, 'reset_at' => $now + $window];
        }

        $_SESSION[$sessionKey]['count']++;

        if ($_SESSION[$sessionKey]['count'] > $maxHits) {
            http_response_code(429);
            header('Content-Type: application/json');
            header('Retry-After: ' . ($_SESSION[$sessionKey]['reset_at'] - $now));
            echo json_encode([
                'success' => false,
                'data'    => null,
                'message' => 'Too many requests. Please wait and try again.',
                'errors'  => [],
            ]);
            exit;
        }
    }
}
