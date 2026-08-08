<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Key, KeyAssignment, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$id       = Sanitize::clean($_GET['id'] ?? '');
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing key id';
    echo json_encode($response);
    exit;
}

$before = Key::findById($id);
if (!$before) {
    http_response_code(404);
    $response['message'] = 'Key not found';
    echo json_encode($response);
    exit;
}

if ($method === 'GET') {
    $response['success'] = true;
    $response['data']    = [
        'key'         => $before,
        'assignments' => KeyAssignment::forKey($id),
    ];

} elseif ($method === 'PUT') {
    Csrf::verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $errors = Key::validate($data, false, $id);
    if ($errors) {
        $isDuplicate = array_filter($errors, fn($e) => str_contains($e, 'already exists'));
        http_response_code($isDuplicate ? 409 : 422);
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $ok = Key::update($id, $data);
        if (!$ok) {
            throw new \RuntimeException('Update affected no rows (key may be archived)');
        }
        AuditLog::record('UPDATE', 'keys', $id, $before, $data, 'Key updated: ' . $data['key_number']);
        $response['success'] = true;
        $response['message'] = 'Key updated successfully';
    } catch (\Throwable $e) {
        error_log('Key::update failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to update key';
    }

} elseif ($method === 'DELETE') {
    Csrf::verify();

    if ($before['status'] === 'assigned') {
        http_response_code(422);
        $response['message'] = 'Cannot archive a key that is currently assigned — process a return first';
        echo json_encode($response);
        exit;
    }

    try {
        $ok = Key::archive($id);
        if (!$ok) {
            throw new \RuntimeException('Archive affected no rows (already archived?)');
        }
        AuditLog::record('ARCHIVE', 'keys', $id, $before, ['is_archived' => true], 'Key archived: ' . $before['key_number']);
        $response['success'] = true;
        $response['message'] = 'Key archived';
    } catch (\Throwable $e) {
        error_log('Key::archive failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to archive key';
    }

} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
