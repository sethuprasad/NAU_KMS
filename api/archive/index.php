<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Models\{Room, Key, KeyHolder};

/**
 * Module 05 §2/§5: list every archived room/key/holder in one place —
 * the data source for the Archive Manager page. System Admin only, per
 * §8 (Key Admin can archive from Module 02's pages but not view/restore
 * from this consolidated screen).
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

try {
    $rooms   = array_values(array_filter(Room::all(['include_archived' => true], 5000, 0), static fn (array $r): bool => $r['is_archived']));
    $keys    = array_values(array_filter(Key::all(['include_archived' => true], 5000, 0), static fn (array $k): bool => $k['is_archived']));
    $holders = array_values(array_filter(KeyHolder::all(['include_archived' => true], 5000, 0), static fn (array $h): bool => $h['is_archived']));

    $response['success'] = true;
    $response['data']    = [
        'rooms'   => $rooms,
        'keys'    => $keys,
        'holders' => $holders,
    ];
} catch (\Throwable $e) {
    error_log('Archive list failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to load archived records';
}

echo json_encode($response);
