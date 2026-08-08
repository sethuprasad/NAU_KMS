<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Models\{Key, KeyAssignment, Building, KeyType};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

try {
    $stats = Key::stats();
    $stats['by_building']       = Key::byBuilding();
    $stats['assignment_stats']  = KeyAssignment::stats();
    $stats['buildings']         = Building::all();
    $stats['key_types']         = KeyType::all();

    $response['success'] = true;
    $response['data']    = $stats;
} catch (\Throwable $e) {
    error_log('Key stats failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to load stats';
}

echo json_encode($response);
