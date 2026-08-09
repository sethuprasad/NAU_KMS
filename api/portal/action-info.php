<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\RateLimit;
use App\Models\{RequestApprovalToken, Request};

/**
 * Backs pages/../portal/action.php (Requirement 3 Step 2/3 — the
 * supervisor's emailed Approve/Reject link, no login required). Read-only:
 * validates the token and returns a display-safe summary. The actual
 * decision is submitted separately by api/portal/action.php, which
 * re-validates and then atomically consumes the token.
 */
header('Content-Type: application/json');
RateLimit::check('portal_action_info', 60, 300);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$token = (string) ($_GET['token'] ?? '');
if ($token === '') {
    http_response_code(400);
    $response['message'] = 'Missing token';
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

$full = Request::withItems($tokenRow['request_id']);
if (!$full) {
    http_response_code(404);
    $response['message'] = 'Request not found';
    echo json_encode($response);
    exit;
}

if (!in_array($full['status'], ['pending_supervisor', 'more_info_requested'], true)) {
    http_response_code(409);
    $response['message'] = 'This request has already moved past the supervisor approval step (current status: ' . $full['status'] . ').';
    echo json_encode($response);
    exit;
}

$response['success'] = true;
$response['data'] = [
    'request_number'         => $full['request_number'],
    'request_type'           => $full['request_type'],
    'status'                 => $full['status'],
    'requester_name'         => $full['requester_name'],
    'requester_department'   => $full['requester_department'],
    'requester_job_title'    => $full['requester_job_title'],
    'reason'                 => $full['reason'],
    'business_justification' => $full['business_justification'],
    'duration_type'          => $full['duration_type'],
    'required_start_date'    => $full['required_start_date'],
    'required_end_date'      => $full['required_end_date'],
    'urgency'                => $full['urgency'],
    'key_items'    => array_map(static fn ($i) => ['building_name' => $i['building_name'], 'room_number' => $i['room_number'], 'key_type_name' => $i['key_type_name']], $full['key_items']),
    'access_items' => array_map(static fn ($i) => ['permission_type_name' => $i['permission_type_name'], 'building_name' => $i['building_name'], 'room_number' => $i['room_number'], 'area_description' => $i['area_description']], $full['access_items']),
];

echo json_encode($response);
