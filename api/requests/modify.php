<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{Request, RequestKeyItem, RequestAccessItem, RequestApproval, AuditLog};

/**
 * Requirement 1 §2: "Modify requested access before approval / Grant
 * additional access areas / Remove requested access areas" and the
 * analogous key-item edits. Available any time before a request reaches
 * a terminal state (completed/closed/rejected) — Key Administrator or
 * System Administrator only.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('request_modify', 60, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$data   = Sanitize::clean($body);
$action = (string) ($data['action'] ?? '');
$requestId = (string) ($data['request_id'] ?? '');

if ($requestId === '') {
    http_response_code(400);
    $response['message'] = 'Missing request id';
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
    $response['message'] = 'This request has already been finalized and can no longer be modified';
    echo json_encode($response);
    exit;
}

$user = Auth::user();

try {
    switch ($action) {
        case 'add_access_item':
            $itemId = RequestAccessItem::addToRequest($requestId, $data['item'] ?? []);
            RequestApproval::record($requestId, 'admin', 'access_added', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['added_access_item' => $itemId], "Administrator added an access area to request {$request['request_number']}");
            $response['data'] = ['item_id' => $itemId];
            $response['message'] = 'Access area added';
            break;

        case 'remove_access_item':
            $itemId = (string) ($data['item_id'] ?? '');
            RequestAccessItem::remove($itemId);
            RequestApproval::record($requestId, 'admin', 'access_removed', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['removed_access_item' => $itemId], "Administrator removed an access area from request {$request['request_number']}");
            $response['message'] = 'Access area removed';
            break;

        case 'update_access_item':
            $itemId = (string) ($data['item_id'] ?? '');
            RequestAccessItem::update($itemId, $data['item'] ?? []);
            RequestApproval::record($requestId, 'admin', 'modified', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['updated_access_item' => $itemId], "Administrator modified an access area on request {$request['request_number']}");
            $response['message'] = 'Access area updated';
            break;

        case 'add_key_item':
            $itemId = RequestKeyItem::addToRequest($requestId, $data['item'] ?? []);
            RequestApproval::record($requestId, 'admin', 'modified', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['added_key_item' => $itemId], "Administrator added a key item to request {$request['request_number']}");
            $response['data'] = ['item_id' => $itemId];
            $response['message'] = 'Key item added';
            break;

        case 'cancel_key_item':
            RequestKeyItem::cancel((string) ($data['item_id'] ?? ''));
            RequestApproval::record($requestId, 'admin', 'modified', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['cancelled_key_item' => $data['item_id'] ?? null], "Administrator cancelled a key item on request {$request['request_number']}");
            $response['message'] = 'Key item cancelled';
            break;

        case 'update_key_item':
            $itemId = (string) ($data['item_id'] ?? '');
            RequestKeyItem::update($itemId, $data['item'] ?? []);
            RequestApproval::record($requestId, 'admin', 'modified', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['updated_key_item' => $itemId], "Administrator modified a key item on request {$request['request_number']}");
            $response['message'] = 'Key item updated';
            break;

        case 'extend':
            // Requirement 1 §2 "Extend temporary access" / "Shorten access
            // duration" applied to the request's own required_end_date
            // (extending/shortening individual GRANTED permissions after
            // approval is handled separately — see api/access-permissions/extend.php).
            $newEnd = (string) ($data['required_end_date'] ?? '');
            if ($newEnd === '') {
                throw new \InvalidArgumentException('A new end date is required');
            }
            \App\Database\DB::execute('UPDATE requests SET required_end_date = ?, updated_at = NOW() WHERE id = ?', [$newEnd, $requestId]);
            RequestApproval::record($requestId, 'admin', 'extended', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['required_end_date' => $newEnd], "Administrator extended request {$request['request_number']}");
            $response['message'] = 'Request extended';
            break;

        case 'shorten':
            $newEnd = (string) ($data['required_end_date'] ?? '');
            if ($newEnd === '') {
                throw new \InvalidArgumentException('A new end date is required');
            }
            \App\Database\DB::execute('UPDATE requests SET required_end_date = ?, updated_at = NOW() WHERE id = ?', [$newEnd, $requestId]);
            RequestApproval::record($requestId, 'admin', 'shortened', $user['email'], $user['id'], $user['role'], $data['comments'] ?? null);
            AuditLog::record('UPDATE', 'requests', $requestId, null, ['required_end_date' => $newEnd], "Administrator shortened request {$request['request_number']}");
            $response['message'] = 'Request shortened';
            break;

        default:
            http_response_code(400);
            $response['message'] = 'Unknown action';
            echo json_encode($response);
            exit;
    }

    $response['success'] = true;
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    $response['message'] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Request modify error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not modify this request — please try again';
}

echo json_encode($response);
