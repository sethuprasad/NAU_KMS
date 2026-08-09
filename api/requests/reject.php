<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{Request, RequestApproval, AuditLog, NotificationLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('request_reject', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body     = json_decode(file_get_contents('php://input'), true) ?? [];
$data     = Sanitize::clean($body);
$id       = (string) ($data['request_id'] ?? '');
$comments = trim((string) ($data['comments'] ?? ''));

if ($id === '' || $comments === '') {
    http_response_code(422);
    $response['message'] = 'A reason is required to reject a request';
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
if ($request['status'] !== 'pending_admin') {
    http_response_code(409);
    $response['message'] = 'This request is not awaiting administrator review';
    echo json_encode($response);
    exit;
}

try {
    $user = Auth::user();
    Request::transition($id, 'rejected', 'key_admin', 'Rejected by administrator');
    RequestApproval::record($id, 'admin', 'rejected', $user['email'], $user['id'], $user['role'], $comments);
    AuditLog::record('REJECT', 'requests', $id, ['status' => $request['status']], ['status' => 'rejected'], "Administrator rejected request {$request['request_number']}");
    NotificationLog::queue('request_rejected', $id, ['comments' => $comments]);

    $response['success'] = true;
    $response['message'] = 'Request rejected';
} catch (\Throwable $e) {
    error_log('Request reject error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not reject this request — please try again';
}

echo json_encode($response);
