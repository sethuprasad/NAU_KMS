<?php

declare(strict_types=1);

// ── Autoload (must come first — Dotenv and every other Composer class
//    used below is only available once this runs) ──────────────────────────
require_once __DIR__ . '/../../vendor/autoload.php';

use Dotenv\Dotenv;

// ── Load .env ──────────────────────────────────────────────────────────────
$dotenv = Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->load();

// Required variables — fail fast if missing (Supabase REST keys are optional,
// since a deployment may run PDO-only against MS Fabric SQL instead).
$dotenv->required([
    'DB_DRIVER', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS',
    'ENTRA_TENANT_ID', 'ENTRA_CLIENT_ID', 'ENTRA_CLIENT_SECRET', 'ENTRA_REDIRECT_URI',
    'MAIL_HOST', 'MAIL_USER', 'MAIL_PASS',
]);

// ── App constants ────────────────────────────────────────────────────────
define('APP_NAME',     $_ENV['APP_NAME']     ?? 'NAU Key Management System');
define('APP_URL',      rtrim($_ENV['APP_URL'] ?? '', '/'));
define('APP_ENV',      $_ENV['APP_ENV']       ?? 'production');
define('APP_DEBUG',    filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN));
define('APP_TIMEZONE', $_ENV['APP_TIMEZONE']  ?? 'America/Phoenix');

define('SESSION_LIFETIME', (int) ($_ENV['SESSION_LIFETIME'] ?? 3600));
define('UPLOAD_MAX_SIZE',  (int) ($_ENV['UPLOAD_MAX_SIZE']  ?? 10485760));
define('UPLOAD_PATH',      $_ENV['UPLOAD_PATH'] ?? __DIR__ . '/../../uploads');

// ── BUG FIX: Reports & Analytics — PDF Summary export ────────────────────
// mPDF defaults to writing its working files under
// vendor/mpdf/mpdf/tmp, which is NOT reliable across environments: it can
// be unwritable on Windows/OneDrive-synced project folders (the reported
// bug — "Temporary files directory ... is not writable"), it can be wiped
// or permission-reset on every `composer update`/`composer install`
// (vendor/ is regenerated), and different hosts lock down vendor/ to
// read-only for the web server user entirely. MPDF_TEMP_DIR is a stable,
// app-level directory outside vendor/ instead — see
// app/Helpers/ReportExport.php's pdfSummary(), which creates this
// directory on demand if it's missing and verifies it's writable before
// ever instantiating Mpdf.
define('MPDF_TEMP_DIR', $_ENV['MPDF_TEMP_DIR'] ?? __DIR__ . '/../../storage/tmp/mpdf');

// Module 05 §5/§7/§10: shared secret for the cron-only endpoints
// (api/cron/reminders.php, summaries.php). Intentionally NOT in the
// required() list above — existing deployments shouldn't hard-fail on
// upgrade — but left blank means the cron guard fails closed (rejects
// every request) rather than accepting an empty token as a match.
define('CRON_SECRET', $_ENV['CRON_SECRET'] ?? '');

// Supabase connection details — used only for Authentication (SSO/token
// exchange support, dev password-grant login, JWT/session handling). All
// application data access goes through PDO (App\Database\DB), never
// through a Supabase table/REST client.
define('SUPABASE_URL',         rtrim($_ENV['SUPABASE_URL'] ?? '', '/'));
define('SUPABASE_ANON_KEY',    $_ENV['SUPABASE_ANON_KEY'] ?? '');
define('SUPABASE_SERVICE_KEY', $_ENV['SUPABASE_SERVICE_KEY'] ?? '');

date_default_timezone_set(APP_TIMEZONE);

// ── Session security ─────────────────────────────────────────────────────
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
// Note: session.cookie_secure must be set to 1 in production, otherwise
// browsers will not send the session cookie over HTTPS, and the user will be logged out immediately after login.
//ini_set('session.cookie_secure',   APP_ENV === 'production' ? '1' : '0');
ini_set('session.cookie_secure',   APP_ENV === 'production' ? '1' : '0');
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime',  (string) SESSION_LIFETIME);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enforce inactivity timeout (session content itself is trusted only after
// Module 02 populates $_SESSION['kms_user'] via Entra ID SSO).
if (isset($_SESSION['_last_activity']) && (time() - $_SESSION['_last_activity']) > SESSION_LIFETIME) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    session_start();
}
$_SESSION['_last_activity'] = time();

// ── Error reporting ──────────────────────────────────────────────────────
// APP_DEBUG (not APP_ENV directly) is the flag every model/API endpoint in
// this codebase already checks to decide whether to show a real exception
// message or a generic one (e.g. `APP_DEBUG ? $e->getMessage() : '...'`
// throughout api/*.php) — kept as the single source of truth here rather
// than introducing a second, potentially-inconsistent APP_ENV-based switch.
//
// IMPORTANT: display_errors is ALWAYS off, in both debug and non-debug
// mode. This used to be `ini_set('display_errors', '1')` whenever
// APP_DEBUG was true, which meant any stray PHP warning/notice/deprecation
// (e.g. a library's own internal deprecation notice on a newer PHP/Composer
// version) got echoed as raw HTML into the response body — silently
// corrupting every JSON, CSV, and XLSX endpoint in the app (the symptom:
// "headers already sent", or a JSON.parse error like `Unexpected token
// '<'... is not valid JSON` on the frontend, because the warning's HTML
// was prepended before the real payload). Real errors are never lost —
// they're always logged server-side (php.ini's configured error_log, or
// PHP's default log destination), and APP_DEBUG still controls whether a
// *caught* exception's message is shown to the user via each endpoint's own
// `APP_DEBUG ? $e->getMessage() : '...'` pattern, and whether an *uncaught*
// exception's message is shown below.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

// Catch anything that slips past a page/endpoint's own try/catch (a raw
// PHP fatal, a stray uncaught exception, or a warning/deprecation from a
// library) so a user never sees a raw stack trace, file path, or bare
// warning text mixed into a JSON/CSV/XLSX response — logged server-side
// instead, with a generic (or, in debug mode, detailed) response matching
// whichever content type the request actually expects. Active in both
// debug and non-debug mode, since display_errors is off in both.
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    error_log("[KMS Error] {$errno}: {$errstr} in {$errfile}:{$errline}");
    return true; // suppress the default PHP handler (which would otherwise still print in some SAPI configs)
});

set_exception_handler(function (\Throwable $e) {
    error_log('[KMS Exception] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/');
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'data'    => null,
            'message' => APP_DEBUG ? $e->getMessage() : 'An internal error occurred',
            'errors'  => [],
        ]);
    } else {
        $errorPage = __DIR__ . '/../../pages/errors/500.php';
        if (APP_DEBUG) {
            echo '<pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>';
        } elseif (file_exists($errorPage)) {
            include $errorPage;
        } else {
            echo 'An internal error occurred.';
        }
    }
    exit;
});
