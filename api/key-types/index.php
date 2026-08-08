<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{KeyType, AuditLog};

/**
 * Key types lookup endpoint (Module 02 §5). View: both roles. Create is
 * System Administrator only.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($method === 'GET') {
    $activeOnly = ($_GET['active_only'] ?? '') === '1';
    $response['success'] = true;
    $response['data']    = $activeOnly ? KeyType::activeList() : KeyType::all();
    echo json_encode($response);
    exit;
}

Auth::apiGuard(['system_admin']);

if ($method === 'POST') {
    Csrf::verify();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $errors = KeyType::validate($data);
    if ($errors) {
        http_response_code(422);
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $id = KeyType::create($data);
        AuditLog::record('CREATE', 'key_types', $id, null, $data, "Key type '{$data['name']}' added");
        $response['success'] = true;
        $response['data']    = ['id' => $id];
        $response['message'] = 'Key type added';
    } catch (\Throwable $e) {
        error_log('KeyType::create failed: ' . $e->getMessage());
        http_response_code(409);
        $response['message'] = 'A key type with this name already exists';
    }
    echo json_encode($response);
    exit;
}

http_response_code(405);
$response['message'] = 'Method not allowed';
echo json_encode($response);
