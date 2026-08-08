<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, Paginator};
use App\Models\NotificationLog;

/**
 * Module 05 §5: list the notification queue/history. System Admin only,
 * matching the API table. Backs the (optional but in-scope) Notification
 * History page.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$status  = Sanitize::clean($_GET['status'] ?? '');
$page    = max(1, (int) ($_GET['page']     ?? 1));
$perPage = min(100, (int) ($_GET['per_page'] ?? 25));

$total  = NotificationLog::count($status);
$pager  = new Paginator($total, $page, $perPage);
$rows   = NotificationLog::all($pager->perPage, $pager->offset, $status);

echo json_encode([
    'success' => true,
    'data'    => $rows,
    'message' => '',
    'errors'  => [],
    'meta'    => $pager->meta() + [
        'counts' => [
            'queued' => NotificationLog::count('queued'),
            'sent'   => NotificationLog::count('sent'),
            'failed' => NotificationLog::count('failed'),
        ],
    ],
]);
