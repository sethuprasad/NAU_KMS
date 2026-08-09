<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize};
use App\Models\Request;

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin', 'supervisor']);

$id = Sanitize::clean($_GET['id'] ?? '');
if ($id === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Missing request id', 'errors' => []]);
    exit;
}

$request = Request::withItems($id);
if (!$request) {
    http_response_code(404);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Request not found', 'errors' => []]);
    exit;
}

$user = Auth::user();
if (($user['role'] ?? '') === 'supervisor' && strtolower($request['supervisor_email']) !== strtolower((string) $user['email'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'You do not have access to this request', 'errors' => []]);
    exit;
}

echo json_encode(['success' => true, 'data' => $request, 'message' => '', 'errors' => []]);
