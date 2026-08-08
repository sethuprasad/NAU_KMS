<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Building, AuditLog};

/**
 * Buildings lookup endpoint (Module 02 §5): View is available to both
 * roles (Key Admin needs this for Room/Key dropdowns and filters);
 * create/rename/activate/deactivate is System Administrator only, per
 * §2/§8 ("Key Admin can view but not edit lookups").
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($method === 'GET') {
    $activeOnly = ($_GET['active_only'] ?? '') === '1';
    $response['success'] = true;
    $response['data']    = $activeOnly ? Building::activeList() : Building::all();
    echo json_encode($response);
    exit;
}

// Everything past this point mutates lookup data — System Admin only.
Auth::apiGuard(['system_admin']);

if ($method === 'POST') {
    Csrf::verify();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $errors = Building::validate($data);
    if ($errors) {
        http_response_code(422);
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $id = Building::create($data);
        AuditLog::record('CREATE', 'buildings', $id, null, $data, "Building '{$data['name']}' added");
        $response['success'] = true;
        $response['data']    = ['id' => $id];
        $response['message'] = 'Building added';
    } catch (\Throwable $e) {
        error_log('Building::create failed: ' . $e->getMessage());
        http_response_code(409);
        $response['message'] = 'A building with this name already exists';
    }
    echo json_encode($response);
    exit;
}

http_response_code(405);
$response['message'] = 'Method not allowed';
echo json_encode($response);
