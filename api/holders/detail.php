<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{KeyHolder, KeyAssignment, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$id       = Sanitize::clean($_GET['id'] ?? '');
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing key holder id';
    echo json_encode($response);
    exit;
}

$before = KeyHolder::findById($id);
if (!$before) {
    http_response_code(404);
    $response['message'] = 'Key holder not found';
    echo json_encode($response);
    exit;
}

if ($method === 'GET') {
    $response['success'] = true;
    $response['data']    = [
        'holder'      => $before,
        'assignments' => KeyAssignment::forHolder($id),
    ];

} elseif ($method === 'PUT') {
    Csrf::verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $errors = KeyHolder::validate($data, false, $id);
    if ($errors) {
        $isDuplicate = array_filter($errors, fn($e) => str_contains($e, 'already exists'));
        http_response_code($isDuplicate ? 409 : 422);
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $ok = KeyHolder::update($id, $data);
        if (!$ok) {
            throw new \RuntimeException('Update affected no rows (holder may be archived)');
        }
        AuditLog::record('UPDATE', 'holders', $id, $before, $data, 'Key holder updated: ' . $data['name']);
        $response['success'] = true;
        $response['message'] = 'Key holder updated successfully';
    } catch (\Throwable $e) {
        error_log('KeyHolder::update failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to update key holder';
    }

} elseif ($method === 'DELETE') {
    Csrf::verify();

    if (KeyHolder::hasActiveAssignments($id)) {
        http_response_code(422);
        $response['message'] = 'Cannot archive a key holder with active key assignments — process returns first';
        echo json_encode($response);
        exit;
    }

    try {
        $ok = KeyHolder::archive($id);
        if (!$ok) {
            throw new \RuntimeException('Archive affected no rows (already archived?)');
        }
        AuditLog::record('ARCHIVE', 'holders', $id, $before, ['is_archived' => true], 'Key holder archived: ' . $before['name']);
        $response['success'] = true;
        $response['message'] = 'Key holder archived';
    } catch (\Throwable $e) {
        error_log('KeyHolder::archive failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to archive key holder';
    }

} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
