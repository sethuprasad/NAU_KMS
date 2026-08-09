<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Models\{Key, KeyAssignment, KeyHolder, Request, AccessPermission};

/**
 * Module 04 §2/§5: dashboard card counts. Both roles. Computed live
 * (aggregate queries) — per §6, no caching layer is needed at this scale.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

try {
    $keyStats        = Key::stats();
    $assignmentStats = KeyAssignment::stats();

    $response['success'] = true;
    $response['data']    = [
        'total_keys'          => (int) ($keyStats['grand_total']     ?? 0),
        'assigned_keys'       => (int) ($keyStats['total_assigned']  ?? 0),
        'available_keys'      => (int) ($keyStats['total_available'] ?? 0),
        'overdue_assignments' => (int) ($assignmentStats['overdue']  ?? 0),
        'temporary_active'    => (int) ($assignmentStats['temporary_active'] ?? 0),
        'lost_keys'           => (int) ($keyStats['total_lost']      ?? 0),
        'due_today'           => (int) ($assignmentStats['due_today'] ?? 0),
        'key_holders'         => KeyHolder::count(['include_archived' => false]),
        'by_building'         => Key::byBuilding(10),
    ];

    // Access Card Module / Request Workflow additions — deliberately its
    // OWN try/catch. If migrations 015-024 haven't been run yet (or the
    // new tables are otherwise unavailable), this must never take down
    // the original dashboard data above; it just falls back to zeroed
    // widgets and logs the reason server-side.
    try {
        $response['data']['request_stats'] = Request::stats();
        $response['data']['access_stats']  = AccessPermission::stats();
    } catch (\Throwable $e) {
        error_log('Dashboard access-card stats failed (likely migrations 015-024 not yet run): ' . $e->getMessage());
        $response['data']['request_stats'] = ['supervisor_pending' => 0, 'admin_pending' => 0, 'open_total' => 0, 'rejected_total' => 0, 'emergency_open' => 0];
        $response['data']['access_stats']  = ['active_total' => 0, 'expiring_soon' => 0, 'revoked_total' => 0, 'expired_total' => 0];
    }
} catch (\Throwable $e) {
    error_log('Dashboard stats failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to load dashboard stats';
}

echo json_encode($response);
