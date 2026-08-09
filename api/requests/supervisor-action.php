<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{Request, RequestApproval, AuditLog, NotificationLog};

/**
 * Alternative to api/portal/action.php's token-based flow, for a
 * Supervisor who is logged in and using pages/my-approvals.php directly
 * rather than clicking the emailed link. Scoped strictly to requests
 * where the authenticated user's email matches requests.supervisor_email
 * — a Supervisor can never act on someone else's approval queue.
 */
header('Content-Type: application/json');
Auth::apiGuard(['supervisor']);
Csrf::verify();
RateLimit::check('supervisor_session_action', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body     = json_decode(file_get_contents('php://input'), true) ?? [];
$data     = Sanitize::clean($body);
$id       = (string) ($data['request_id'] ?? '');
$action   = (string) ($data['action'] ?? '');
$comments = trim((string) ($data['comments'] ?? ''));

$user = Auth::user();

$request = Request::findById($id);
if (!$request) {
    http_response_code(404);
    $response['message'] = 'Request not found';
    echo json_encode($response);
    exit;
}
if (strtolower($request['supervisor_email']) !== strtolower((string) $user['email'])) {
    http_response_code(403);
    $response['message'] = 'You are not the supervisor for this request';
    echo json_encode($response);
    exit;
}
if (!in_array($request['status'], ['pending_supervisor', 'more_info_requested'], true)) {
    http_response_code(409);
    $response['message'] = 'This request is not awaiting your approval';
    echo json_encode($response);
    exit;
}
if ($action === 'reject' && $comments === '') {
    http_response_code(422);
    $response['message'] = 'Please provide a reason for rejecting this request';
    echo json_encode($response);
    exit;
}

try {
    switch ($action) {
        case 'approve':
            Request::transition($id, 'pending_admin', 'supervisor', 'Approved by supervisor');
            RequestApproval::record($id, 'supervisor', 'approved', $user['email'], $user['id'], 'supervisor', $comments ?: null);
            AuditLog::record('APPROVE', 'requests', $id, ['status' => $request['status']], ['status' => 'pending_admin'], "Supervisor approved request {$request['request_number']}");
            NotificationLog::queue('admin_approval_needed', $id);
            $response['message'] = 'Request approved and sent for administrator review';
            break;

        case 'reject':
            Request::transition($id, 'rejected', 'supervisor', 'Rejected by supervisor');
            RequestApproval::record($id, 'supervisor', 'rejected', $user['email'], $user['id'], 'supervisor', $comments);
            AuditLog::record('REJECT', 'requests', $id, ['status' => $request['status']], ['status' => 'rejected'], "Supervisor rejected request {$request['request_number']}");
            NotificationLog::queue('request_rejected', $id, ['comments' => $comments]);
            $response['message'] = 'Request rejected';
            break;

        case 'more_info':
            Request::transition($id, 'more_info_requested', 'supervisor', 'More information requested');
            RequestApproval::record($id, 'supervisor', 'more_info_requested', $user['email'], $user['id'], 'supervisor', $comments ?: null);
            AuditLog::record('UPDATE', 'requests', $id, ['status' => $request['status']], ['status' => 'more_info_requested'], "Supervisor requested more information on request {$request['request_number']}");
            NotificationLog::queue('request_more_info', $id, ['comments' => $comments]);
            $response['message'] = 'The requester has been asked for more information';
            break;

        default:
            http_response_code(400);
            $response['message'] = 'Unknown action';
            echo json_encode($response);
            exit;
    }
    $response['success'] = true;
} catch (\Throwable $e) {
    error_log('Supervisor session action error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not process your decision — please try again';
}

echo json_encode($response);
