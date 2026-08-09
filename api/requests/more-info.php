<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{Request, RequestApproval, AuditLog, NotificationLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('request_more_info', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body     = json_decode(file_get_contents('php://input'), true) ?? [];
$data     = Sanitize::clean($body);
$id       = (string) ($data['request_id'] ?? '');
$comments = trim((string) ($data['comments'] ?? ''));

if ($id === '' || $comments === '') {
    http_response_code(422);
    $response['message'] = 'Please describe what additional information is needed';
    echo json_encode($response);
    exit;
}

$request = Request::findById($id);
if (!$request) {
    http_response_code(404);
    $response['message'] = 'Request not found';
    echo json_encode($response);
    exit;
}
if (!in_array($request['status'], ['pending_admin', 'pending_supervisor'], true)) {
    http_response_code(409);
    $response['message'] = 'This request is not at a step where more information can be requested';
    echo json_encode($response);
    exit;
}

try {
    $user = Auth::user();
    Request::transition($id, 'more_info_requested', $user['role'], 'More information requested by administrator');
    RequestApproval::record($id, 'admin', 'more_info_requested', $user['email'], $user['id'], $user['role'], $comments);
    AuditLog::record('UPDATE', 'requests', $id, ['status' => $request['status']], ['status' => 'more_info_requested'], "Administrator requested more information on request {$request['request_number']}");
    NotificationLog::queue('request_more_info', $id, ['comments' => $comments]);

    $response['success'] = true;
    $response['message'] = 'The requester has been asked for more information';
} catch (\Throwable $e) {
    error_log('Request more-info error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not update this request — please try again';
}

echo json_encode($response);
