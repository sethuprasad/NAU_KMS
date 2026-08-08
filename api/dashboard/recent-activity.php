<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize};
use App\Models\AuditLog;

/**
 * Module 04 §2/§5: last ~10 audit/assignment events for the dashboard's
 * Recent Activity list. Both roles — distinct from the full, System-Admin-
 * only Audit Report (api/reports/audit.php); this is a short teaser feed,
 * not the exportable complete trail.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$limit = max(1, min(50, (int) ($_GET['limit'] ?? 10)));

try {
    $response['success'] = true;
    $response['data']    = AuditLog::all([], $limit, 0);
} catch (\Throwable $e) {
    error_log('Recent activity failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to load recent activity';
}

echo json_encode($response);
