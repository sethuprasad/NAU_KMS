<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Sanitize, RateLimit};
use App\Models\{Building, Room, KeyType, AccessPermissionType};

/**
 * Read-only reference data for the Public Request Portal (Requirement 2
 * Page 1's dynamic fields). Deliberately unauthenticated — same trust
 * level as the login page itself — but rate-limited and limited to
 * lookup/display data only (names, not anything sensitive).
 */
header('Content-Type: application/json');
RateLimit::check('portal_lookups', 120, 60);

$response = ['success' => true, 'data' => [], 'message' => '', 'errors' => []];

$what = Sanitize::clean($_GET['what'] ?? '');

switch ($what) {
    case 'buildings':
        $response['data'] = Building::activeList();
        break;

    case 'rooms':
        $buildingId = Sanitize::uuid((string) ($_GET['building_id'] ?? ''));
        if ($buildingId === '') {
            $response['data'] = [];
            break;
        }
        $response['data'] = Room::all(['building_id' => $buildingId], 500, 0);
        break;

    case 'key_types':
        $response['data'] = KeyType::activeList();
        break;

    case 'access_permission_types':
        $response['data'] = AccessPermissionType::all(true);
        break;

    default:
        // Convenience: return everything except rooms (which need a building_id) in one call.
        $response['data'] = [
            'buildings'               => Building::activeList(),
            'key_types'               => KeyType::activeList(),
            'access_permission_types' => AccessPermissionType::all(true),
        ];
        break;
}

echo json_encode($response);
