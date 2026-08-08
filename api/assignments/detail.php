<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize};
use App\Models\KeyAssignment;

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$id       = Sanitize::uuid((string) ($_GET['id'] ?? ''));
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing or invalid assignment id';
    echo json_encode($response);
    exit;
}

if ($method !== 'GET') {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
    echo json_encode($response);
    exit;
}

$assignment = KeyAssignment::findById($id);
if (!$assignment) {
    http_response_code(404);
    $response['message'] = 'Assignment not found';
} else {
    $response['success'] = true;
    $response['data']    = $assignment;
}

echo json_encode($response);
