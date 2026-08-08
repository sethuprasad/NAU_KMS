<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Room, Key, KeyHolder, AuditLog};

/**
 * Restores a previously archived room, key, or key holder — the
 * counterpart to each model's own DELETE (archive) endpoint. Module 00 §4:
 * "Archive/Restore pattern replacing hard deletes, applied uniformly to
 * rooms, keys, and key holders."
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);
Csrf::verify();

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
    echo json_encode($response);
    exit;
}

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$entity = Sanitize::clean($body['entity'] ?? '');
$id     = Sanitize::clean($body['id'] ?? '');

$map = [
    'rooms'   => [Room::class, 'rooms'],
    'keys'    => [Key::class, 'keys'],
    'holders' => [KeyHolder::class, 'holders'],
];

if ($id === '' || !isset($map[$entity])) {
    $response['message'] = 'Invalid entity or id';
    echo json_encode($response);
    exit;
}

[$modelClass, $module] = $map[$entity];

// Module 05 §10: defensive check — a restore whose parent record was
// hard-removed elsewhere should fail cleanly with 422, not a raw FK
// error. In practice Module 02's rules (buildings/key types can only be
// deactivated while in use) make this unreachable, but the check is
// cheap and matches the spec's explicit guidance.
$before = $modelClass::findById($id);
if ($before) {
    if ($entity === 'rooms' && !empty($before['building_id']) && !\App\Models\Building::findById($before['building_id'])) {
        http_response_code(422);
        $response['message'] = 'This room\'s building no longer exists — cannot restore';
        echo json_encode($response);
        exit;
    }
    if ($entity === 'keys') {
        if (!empty($before['building_id']) && !\App\Models\Building::findById($before['building_id'])) {
            http_response_code(422);
            $response['message'] = 'This key\'s building no longer exists — cannot restore';
            echo json_encode($response);
            exit;
        }
        if (!empty($before['room_id']) && !Room::findById($before['room_id'])) {
            http_response_code(422);
            $response['message'] = 'This key\'s room no longer exists — cannot restore';
            echo json_encode($response);
            exit;
        }
    }
}

try {
    $ok = $modelClass::restore($id);
    if (!$ok) {
        http_response_code(409);
        $response['message'] = 'Restore affected no rows (record may not be archived)';
        echo json_encode($response);
        exit;
    }
    AuditLog::record('RESTORE', $module, $id, null, ['is_archived' => false], ucfirst($entity) . ' record restored');
    $response['success'] = true;
    $response['message'] = 'Record restored';
} catch (\Throwable $e) {
    error_log('Archive restore failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to restore record';
}

echo json_encode($response);
