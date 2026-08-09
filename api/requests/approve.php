<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{RequestWorkflow, AlreadyAssignedException};

/**
 * Administrator final approval (Requirement 3 Step 5-8). Key Administrator
 * or System Administrator only — a Supervisor's approval already happened
 * upstream (or was bypassed via override.php).
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('request_approve', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$data = Sanitize::clean($body);

$requestId       = (string) ($data['request_id'] ?? '');
$keyAllocations  = is_array($data['key_allocations'] ?? null) ? $data['key_allocations'] : [];
$accessItemIds   = is_array($data['access_item_ids'] ?? null) ? $data['access_item_ids'] : [];
$comments        = $data['comments'] ?? null;

if ($requestId === '') {
    http_response_code(400);
    $response['message'] = 'Missing request id';
    echo json_encode($response);
    exit;
}

try {
    $user   = Auth::user();
    $result = RequestWorkflow::adminApprove($requestId, $keyAllocations, $accessItemIds, $user['id'], $user['email'], $comments, false);

    $response['success'] = true;
    $response['data']    = $result;
    $response['message'] = $result['status'] === 'completed'
        ? 'Request fully approved and completed'
        : 'Request approved — remaining items are still awaiting allocation';
} catch (AlreadyAssignedException $e) {
    http_response_code(409);
    $response['message'] = $e->getMessage();
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    $response['message'] = $e->getMessage();
} catch (\RuntimeException $e) {
    http_response_code(422);
    $response['message'] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Request approve error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not approve this request — please try again';
}

echo json_encode($response);
