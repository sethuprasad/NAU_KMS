<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Key, AuditLog};

/**
 * Module 03 §5/§6: manually return a lost/damaged key to the available
 * pool once it's been recovered or repaired. Both roles per §8. This is
 * distinct from Module 02's archive/restore (is_archived) — this only
 * ever touches keys.status/current_holder_id and never resurrects an
 * archived key.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$id = Sanitize::uuid((string) ($_GET['id'] ?? ''));
if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing or invalid key id';
    echo json_encode($response);
    exit;
}

$key = Key::findById($id);
if (!$key) {
    http_response_code(404);
    $response['message'] = 'Key not found';
    echo json_encode($response);
    exit;
}

if (!in_array($key['status'], ['lost', 'damaged'], true)) {
    http_response_code(422);
    $response['message'] = "Only a lost or damaged key can be restored to available (current status: {$key['status']})";
    echo json_encode($response);
    exit;
}

try {
    Key::restoreToAvailable($id);
    AuditLog::record(
        'RESTORE_AVAILABLE',
        'keys',
        $id,
        ['status' => $key['status']],
        ['status' => 'available'],
        "Key {$key['key_number']} manually restored to available from {$key['status']}"
    );
    $response['success'] = true;
    $response['message'] = 'Key restored to available';
} catch (\Throwable $e) {
    error_log('Key restore-available failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to restore key';
}

echo json_encode($response);
