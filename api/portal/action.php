<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Csrf, Sanitize, RateLimit};
use App\Models\{RequestApprovalToken, Request, RequestApproval, AuditLog, NotificationLog};

/**
 * Processes a Supervisor's decision submitted from the token-authenticated
 * action page (Requirement 3 Step 3). No login session — the signed,
 * single-use token IS the authentication for this one action, consumed
 * atomically so a link can't be replayed (see
 * App\Models\RequestApprovalToken::consume()).
 */
header('Content-Type: application/json');
Csrf::verify();
RateLimit::check('portal_action_submit', 20, 300);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$data   = Sanitize::clean($body);
$token  = (string) ($data['token'] ?? '');
$action = (string) ($data['action'] ?? '');
$comments = (string) ($data['comments'] ?? '');

if ($token === '' || !in_array($action, ['approve', 'reject', 'more_info'], true)) {
    http_response_code(400);
    $response['message'] = 'Invalid request';
    echo json_encode($response);
    exit;
}

$tokenRow = RequestApprovalToken::verify($token);
if (!$tokenRow) {
    http_response_code(410);
    $response['message'] = 'This link is invalid, expired, or has already been used.';
    echo json_encode($response);
    exit;
}

$request = Request::findById($tokenRow['request_id']);
if (!$request || !in_array($request['status'], ['pending_supervisor', 'more_info_requested'], true)) {
    http_response_code(409);
    $response['message'] = 'This request is no longer awaiting supervisor approval.';
    echo json_encode($response);
    exit;
}

if (($action === 'reject') && trim($comments) === '') {
    http_response_code(422);
    $response['message'] = 'Please provide a reason for rejecting this request.';
    echo json_encode($response);
    exit;
}

try {
    switch ($action) {
        case 'approve':
            RequestApprovalToken::consume($token);
            Request::transition($request['id'], 'pending_admin', 'supervisor', 'Approved by supervisor');
            RequestApproval::record($request['id'], 'supervisor', 'approved', $request['supervisor_email'], null, 'supervisor', $comments ?: null);
            AuditLog::record('APPROVE', 'requests', $request['id'], ['status' => $request['status']], ['status' => 'pending_admin'], "Supervisor approved request {$request['request_number']}");
            NotificationLog::queue('admin_approval_needed', $request['id']);
            $response['message'] = 'Request approved and sent to the Key/Access administrators for final review.';
            break;

        case 'reject':
            RequestApprovalToken::consume($token);
            Request::transition($request['id'], 'rejected', 'supervisor', 'Rejected by supervisor');
            RequestApproval::record($request['id'], 'supervisor', 'rejected', $request['supervisor_email'], null, 'supervisor', $comments);
            AuditLog::record('REJECT', 'requests', $request['id'], ['status' => $request['status']], ['status' => 'rejected'], "Supervisor rejected request {$request['request_number']}");
            NotificationLog::queue('request_rejected', $request['id'], ['comments' => $comments]);
            $response['message'] = 'Request rejected. The requester has been notified.';
            break;

        case 'more_info':
            // Token intentionally NOT consumed here — the supervisor may
            // need to revisit the same link once the requester follows up.
            Request::transition($request['id'], 'more_info_requested', 'supervisor', 'More information requested');
            RequestApproval::record($request['id'], 'supervisor', 'more_info_requested', $request['supervisor_email'], null, 'supervisor', $comments ?: null);
            AuditLog::record('UPDATE', 'requests', $request['id'], ['status' => $request['status']], ['status' => 'more_info_requested'], "Supervisor requested more information on request {$request['request_number']}");
            NotificationLog::queue('request_more_info', $request['id'], ['comments' => $comments]);
            $response['message'] = 'The requester has been asked for more information.';
            break;
    }

    $response['success'] = true;
} catch (\Throwable $e) {
    error_log('Supervisor action error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not process your decision — please try again';
}

echo json_encode($response);
