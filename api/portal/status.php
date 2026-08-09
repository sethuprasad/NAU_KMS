<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Csrf, Sanitize, RateLimit};
use App\Models\Request;

/**
 * Requirement 2 Page 2: "Request Status" lookup. Requires the Request
 * Number AND email AND Employee ID to all match — per the requirement
 * doc's own note, this is what prevents requester 1 from ever pulling up
 * requester 2's record (a request number alone is not treated as a
 * secret/bearer token). Any mismatch returns the same generic "not
 * found" message — never reveals which specific field was wrong.
 */
header('Content-Type: application/json');
Csrf::verify();
RateLimit::check('portal_status_lookup', 20, 300);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body           = json_decode(file_get_contents('php://input'), true) ?? [];
$data           = Sanitize::clean($body);
$requestNumber  = trim((string) ($data['request_number'] ?? ''));
$email          = trim((string) ($data['email'] ?? ''));
$employeeId     = trim((string) ($data['employee_id'] ?? ''));

if ($requestNumber === '' || $email === '' || $employeeId === '') {
    http_response_code(422);
    $response['message'] = 'Request Number, Email, and Employee ID are all required';
    echo json_encode($response);
    exit;
}

$request = Request::lookupForRequester($requestNumber, $email, $employeeId);

if (!$request) {
    // Deliberately generic — do not reveal whether the number, email, or
    // employee ID was the mismatch (prevents enumeration).
    http_response_code(404);
    $response['message'] = 'No matching request found. Please double-check your Request Number, Email, and Employee ID.';
    echo json_encode($response);
    exit;
}

// Public view only: header fields, item summaries, and the PUBLIC-SAFE
// status history (never request_approvals, which may contain internal
// reviewer comments) — see App\Models\Request::withItems() vs. this
// hand-picked projection.
$full = Request::withItems($request['id']);

$response['success'] = true;
$response['data'] = [
    'request_number'   => $full['request_number'],
    'request_type'     => $full['request_type'],
    'status'           => $full['status'],
    'submitted_at'     => $full['submitted_at'],
    'duration_type'    => $full['duration_type'],
    'urgency'          => $full['urgency'],
    'key_items'        => array_map(static fn ($i) => [
        'building_name' => $i['building_name'], 'room_number' => $i['room_number'],
        'key_type_name' => $i['key_type_name'], 'status' => $i['status'],
    ], $full['key_items']),
    'access_items'     => array_map(static fn ($i) => [
        'permission_type_name' => $i['permission_type_name'], 'building_name' => $i['building_name'],
        'room_number' => $i['room_number'], 'area_description' => $i['area_description'], 'status' => $i['status'],
    ], $full['access_items']),
    'status_history'   => array_map(static fn ($h) => [
        'to_status' => $h['to_status'], 'changed_by_role' => $h['changed_by_role'], 'note' => $h['note'], 'created_at' => $h['created_at'],
    ], $full['status_history']),
];
$response['message'] = '';

echo json_encode($response);
