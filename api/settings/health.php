<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Database\DB;
use App\Helpers\Auth;
use App\Models\Setting;

header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

try {
    $dbOk = false;
    try {
        $dbOk = (int) (DB::fetchOne('SELECT 1 AS ok')['ok'] ?? 0) === 1;
    } catch (\Throwable $e) {
        $dbOk = false;
    }

    $notifCounts = DB::fetchOne(
        "SELECT COUNT(*) FILTER (WHERE status = 'queued') AS queued,
                COUNT(*) FILTER (WHERE status = 'failed') AS failed,
                COUNT(*) FILTER (WHERE status = 'sent')   AS sent
         FROM notifications_log"
    ) ?? ['queued' => 0, 'failed' => 0, 'sent' => 0];

    $settings = Setting::all();

    $uploadPath = defined('UPLOAD_PATH') ? UPLOAD_PATH : null;
    $diskFree   = ($uploadPath && is_dir($uploadPath)) ? disk_free_space($uploadPath) : null;
    $diskTotal  = ($uploadPath && is_dir($uploadPath)) ? disk_total_space($uploadPath) : null;

    $response['success'] = true;
    $response['data']    = [
        'db_connected'                => $dbOk,
        'php_version'                 => PHP_VERSION,
        'app_env'                     => APP_ENV,
        'app_debug'                   => APP_DEBUG,
        'app_version'                 => $settings['app_version']['value'] ?? '2.0.0',
        'upload_max_size'             => UPLOAD_MAX_SIZE,
        'upload_max_ini'              => ini_get('upload_max_filesize'),
        'post_max_ini'                => ini_get('post_max_size'),
        'notifications'               => $notifCounts,
        'cron_reminders_last_run'     => $settings['cron_reminders_last_run']['value'] ?? null,
        'disk_free_bytes'             => $diskFree,
        'disk_total_bytes'            => $diskTotal,
        'excel_export_available'      => class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class),
        'pdf_export_available'        => class_exists(\Mpdf\Mpdf::class),
    ];
} catch (\Throwable $e) {
    error_log('settings/health.php failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to load system health';
}

echo json_encode($response);
