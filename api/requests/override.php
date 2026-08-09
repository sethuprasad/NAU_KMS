<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{Request, RequestApproval, AuditLog, RequestWorkflow, AlreadyAssignedException};

/**
 * Requirement 3 Step 5: "Approve without supervisor approval (Emergency
 * Override)". System Administrator ONLY — a Key Administrator cannot
 * bypass the supervisor step, only a System Administrator can (per the
 * requirement doc's role list, and this project's existing convention of
 * reserving the most sensitive actions for the higher of the two admin
 * roles, e.g. Users/Settings). Every override is logged to BOTH
 * request_approvals (step='override') and the existing generic
 * audit_log, per Requirement 3's "All overrides must be logged in the
 * audit history."
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);
Csrf::verify();
RateLimit::check('request_override', 15, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body            = json_decode(file_get_contents('php://input'), true) ?? [];
$data            = Sanitize::clean($body);
$requestId       = (string) ($data['request_id'] ?? '');
$keyAllocations  = is_array($data['key_allocations'] ?? null) ? $data['key_allocations'] : [];
$accessItemIds   = is_array($data['access_item_ids'] ?? null) ? $data['access_item_ids'] : [];
$comments        = trim((string) ($data['comments'] ?? ''));

if ($requestId === '' || $comments === '') {
    http_response_code(422);
    $response['message'] = 'A justification comment is required for an Emergency Override';
    echo json_encode($response);
    exit;
}

$request = Request::findById($requestId);
if (!$request) {
    http_response_code(404);
    $response['message'] = 'Request not found';
    echo json_encode($response);
    exit;
}
if (in_array($request['status'], ['completed', 'closed', 'rejected'], true)) {
    http_response_code(409);
    $response['message'] = 'This request has already been finalized';
    echo json_encode($response);
    exit;
}

try {
    $user = Auth::user();

    // Force the request into pending_admin regardless of where it
    // currently sits in the supervisor step, logging the skip itself as
    // its own timeline entry before finalizing.
    if ($request['status'] !== 'pending_admin') {
        Request::transition($requestId, 'pending_admin', 'system_admin', 'Supervisor step bypassed via Emergency Override');
        RequestApproval::record($requestId, 'override', 'override', $user['email'], $user['id'], $user['role'], 'Supervisor approval bypassed: ' . $comments);
        AuditLog::record('OVERRIDE', 'requests', $requestId, ['status' => $request['status']], ['status' => 'pending_admin'], "Emergency Override: supervisor step bypassed on request {$request['request_number']}");
    }

    $result = RequestWorkflow::adminApprove($requestId, $keyAllocations, $accessItemIds, $user['id'], $user['email'], $comments, true);

    $response['success'] = true;
    $response['data']    = $result;
    $response['message'] = 'Emergency Override applied — ' . ($result['status'] === 'completed' ? 'request completed' : 'request approved, some items still pending allocation');
} catch (AlreadyAssignedException $e) {
    http_response_code(409);
    $response['message'] = $e->getMessage();
} catch (\RuntimeException|\InvalidArgumentException $e) {
    http_response_code(422);
    $response['message'] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Request override error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not process the override — please try again';
}

echo json_encode($response);
