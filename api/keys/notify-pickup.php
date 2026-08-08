<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Key, KeyHolder, Setting, NotificationLog, AuditLog};

/**
 * Module 05 §2/§9: "Key Ready for Pickup — used when staff pre-stage a key
 * for pickup rather than same-visit issuance." This does NOT create an
 * assignment or change the key's status — it only emails the holder that
 * a key is waiting for them. The actual Issue Key action (Module 03) is
 * still what happens when they physically pick it up.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
    echo json_encode($response);
    exit;
}

Csrf::verify();

$body     = json_decode(file_get_contents('php://input'), true) ?? [];
$data     = Sanitize::clean($body);
$keyId    = $data['key_id'] ?? '';
$holderId = $data['key_holder_id'] ?? '';

$key = $keyId ? Key::findById($keyId) : null;
if (!$key || $key['is_archived']) {
    http_response_code(404);
    $response['message'] = 'Key not found';
    echo json_encode($response);
    exit;
}
if ($key['status'] !== 'available') {
    http_response_code(422);
    $response['message'] = "This key isn't available to stage for pickup (current status: {$key['status']})";
    echo json_encode($response);
    exit;
}

$holder = $holderId ? KeyHolder::findById($holderId) : null;
if (!$holder || $holder['is_archived']) {
    http_response_code(422);
    $response['message'] = 'This key holder is archived; restore them first';
    echo json_encode($response);
    exit;
}
if (empty($holder['email'])) {
    http_response_code(422);
    $response['message'] = 'This key holder has no email on file — cannot send a pickup notification';
    echo json_encode($response);
    exit;
}

try {
    $expiresDays = 3;
    NotificationLog::queue('key_ready_for_pickup', $key['id'], [
        'holder_email'     => $holder['email'],
        'holder_name'      => $holder['name'],
        'key_number'       => $key['key_number'],
        'pickup_location'  => Setting::get('pickup_location', '') ?? '',
        'pickup_hours'     => Setting::get('pickup_hours', '') ?? '',
        'expires_on'       => date('Y-m-d', strtotime("+{$expiresDays} days")),
        'contact_name'     => Setting::get('sysadmin_contact_name', '') ?? '',
        'contact_email'    => Setting::get('sysadmin_contact_email', '') ?? '',
    ]);

    AuditLog::record('NOTIFY', 'keys', $key['id'], null, ['key_holder_id' => $holderId], "Pickup-ready notification queued for key {$key['key_number']} to {$holder['name']}");

    $response['success'] = true;
    $response['message'] = "Pickup notification queued for {$holder['name']}";
} catch (\Throwable $e) {
    error_log('notify-pickup failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to queue notification';
}

echo json_encode($response);
