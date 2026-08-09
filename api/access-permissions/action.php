<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{AccessPermission, AuditLog};

/**
 * Requirement 1 §2: "Extend temporary access / Shorten access duration /
 * Revoke previously approved access" — applied to an already-GRANTED
 * access_permissions row (as opposed to api/requests/modify.php's
 * extend/shorten, which edits the still-pending request before approval).
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('access_permission_action', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$data   = Sanitize::clean($body);
$id     = (string) ($data['id'] ?? '');
$action = (string) ($data['action'] ?? '');

if ($id === '' || !in_array($action, ['extend', 'shorten', 'revoke'], true)) {
    http_response_code(400);
    $response['message'] = 'Invalid request';
    echo json_encode($response);
    exit;
}

$before = AccessPermission::findById($id);
if (!$before) {
    http_response_code(404);
    $response['message'] = 'Access permission not found';
    echo json_encode($response);
    exit;
}

try {
    $user = Auth::user();

    switch ($action) {
        case 'extend':
            $newEnd = (string) ($data['end_date'] ?? '');
            if ($newEnd === '') {
                throw new \InvalidArgumentException('A new end date is required');
            }
            AccessPermission::extend($id, $newEnd, $user['id']);
            AuditLog::record('UPDATE', 'access_permissions', $id, ['end_date' => $before['end_date']], ['end_date' => $newEnd], "Extended access for {$before['holder_name']} to {$newEnd}");
            $response['message'] = 'Access extended';
            break;

        case 'shorten':
            $newEnd = (string) ($data['end_date'] ?? '');
            if ($newEnd === '') {
                throw new \InvalidArgumentException('A new end date is required');
            }
            AccessPermission::shorten($id, $newEnd, $user['id']);
            AuditLog::record('UPDATE', 'access_permissions', $id, ['end_date' => $before['end_date']], ['end_date' => $newEnd], "Shortened access for {$before['holder_name']} to {$newEnd}");
            $response['message'] = 'Access shortened';
            break;

        case 'revoke':
            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '') {
                throw new \InvalidArgumentException('A reason is required to revoke access');
            }
            AccessPermission::revoke($id, $reason, $user['id']);
            AuditLog::record('REVOKE', 'access_permissions', $id, ['status' => 'active'], ['status' => 'revoked', 'reason' => $reason], "Revoked access for {$before['holder_name']}: {$reason}");
            $response['message'] = 'Access revoked';
            break;
    }

    $response['success'] = true;
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    $response['message'] = $e->getMessage();
} catch (\RuntimeException $e) {
    http_response_code(409);
    $response['message'] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Access permission action error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Could not process this action — please try again';
}

echo json_encode($response);
