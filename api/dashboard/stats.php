<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Models\{Key, KeyAssignment, KeyHolder};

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
} catch (\Throwable $e) {
    error_log('Dashboard stats failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to load dashboard stats';
}

echo json_encode($response);
