<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Building, AuditLog};

/**
 * Rename / activate / deactivate / delete a single building. System
 * Administrator only (Module 02 §2/§8 — Key Admin can view lookups but
 * not edit them).
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$id       = Sanitize::clean($_GET['id'] ?? '');
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing building id';
    echo json_encode($response);
    exit;
}

$before = Building::findById($id);
if (!$before) {
    http_response_code(404);
    $response['message'] = 'Building not found';
    echo json_encode($response);
    exit;
}

if ($method === 'PUT') {
    Csrf::verify();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    try {
        if (($data['action'] ?? '') === 'set_active') {
            Building::setActive($id, (bool) ($data['is_active'] ?? true));
            AuditLog::record('UPDATE', 'buildings', $id, ['is_active' => $before['is_active']], ['is_active' => (bool) ($data['is_active'] ?? true)], (($data['is_active'] ?? true) ? 'Activated' : 'Deactivated') . " building '{$before['name']}'");
            $response['message'] = 'Building updated';
        } else {
            $errors = Building::validate($data);
            if ($errors) {
                http_response_code(422);
                $response['errors']  = $errors;
                $response['message'] = 'Validation failed';
                echo json_encode($response);
                exit;
            }
            Building::update($id, $data);
            AuditLog::record('UPDATE', 'buildings', $id, $before, $data, "Building renamed to '{$data['name']}'");
            $response['message'] = 'Building updated';
        }
        $response['success'] = true;
    } catch (\Throwable $e) {
        error_log('Building update failed: ' . $e->getMessage());
        http_response_code(409);
        $response['message'] = 'A building with this name already exists';
    }
    echo json_encode($response);
    exit;
}

if ($method === 'DELETE') {
    Csrf::verify();

    if (Building::isInUse($id)) {
        http_response_code(422);
        $response['message'] = 'This building is still in use by a room or key — deactivate it instead of deleting it';
        echo json_encode($response);
        exit;
    }

    try {
        Building::delete($id);
        AuditLog::record('DELETE', 'buildings', $id, $before, null, "Building '{$before['name']}' removed");
        $response['success'] = true;
        $response['message'] = 'Building removed';
    } catch (\Throwable $e) {
        error_log('Building delete failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = 'Failed to remove building';
    }
    echo json_encode($response);
    exit;
}

http_response_code(405);
$response['message'] = 'Method not allowed';
echo json_encode($response);
