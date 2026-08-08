<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{KeyType, AuditLog};

/** Rename / activate / deactivate / delete a single key type. System Administrator only. */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$id       = Sanitize::clean($_GET['id'] ?? '');
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing key type id';
    echo json_encode($response);
    exit;
}

$before = KeyType::findById($id);
if (!$before) {
    http_response_code(404);
    $response['message'] = 'Key type not found';
    echo json_encode($response);
    exit;
}

if ($method === 'PUT') {
    Csrf::verify();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    try {
        if (($data['action'] ?? '') === 'set_active') {
            KeyType::setActive($id, (bool) ($data['is_active'] ?? true));
            AuditLog::record('UPDATE', 'key_types', $id, ['is_active' => $before['is_active']], ['is_active' => (bool) ($data['is_active'] ?? true)], (($data['is_active'] ?? true) ? 'Activated' : 'Deactivated') . " key type '{$before['name']}'");
            $response['message'] = 'Key type updated';
        } else {
            $errors = KeyType::validate($data);
            if ($errors) {
                http_response_code(422);
                $response['errors']  = $errors;
                $response['message'] = 'Validation failed';
                echo json_encode($response);
                exit;
            }
            KeyType::update($id, $data);
            AuditLog::record('UPDATE', 'key_types', $id, $before, $data, "Key type renamed to '{$data['name']}'");
            $response['message'] = 'Key type updated';
        }
        $response['success'] = true;
    } catch (\Throwable $e) {
        error_log('KeyType update failed: ' . $e->getMessage());
        http_response_code(409);
        $response['message'] = 'A key type with this name already exists';
    }
    echo json_encode($response);
    exit;
}

if ($method === 'DELETE') {
    Csrf::verify();

    if (KeyType::isInUse($id)) {
        http_response_code(422);
        $response['message'] = 'This key type is still in use by a key — deactivate it instead of deleting it';
        echo json_encode($response);
        exit;
    }

    try {
        KeyType::delete($id);
        AuditLog::record('DELETE', 'key_types', $id, $before, null, "Key type '{$before['name']}' removed");
        $response['success'] = true;
        $response['message'] = 'Key type removed';
    } catch (\Throwable $e) {
        error_log('KeyType delete failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = 'Failed to remove key type';
    }
    echo json_encode($response);
    exit;
}

http_response_code(405);
$response['message'] = 'Method not allowed';
echo json_encode($response);
