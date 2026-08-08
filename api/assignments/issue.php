<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{KeyAssignment, AuditLog, NotificationLog, AlreadyAssignedException};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('assignment', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$data = Sanitize::clean($body);

$isUuid = static fn (string $v): bool => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v);

$errors = KeyAssignment::validateIssue($data);
if (!empty($data['key_id']) && !$isUuid((string) $data['key_id'])) {
    $errors[] = 'Invalid key reference';
}
if (!empty($data['key_holder_id']) && !$isUuid((string) $data['key_holder_id'])) {
    $errors[] = 'Invalid key holder reference';
}
if ($errors) {
    $response['errors']  = $errors;
    $response['message'] = 'Validation failed';
    echo json_encode($response);
    exit;
}

try {
    $assignmentId = KeyAssignment::issue($data, Auth::user()['id']);
    $assignment   = KeyAssignment::findById($assignmentId);

    AuditLog::record(
        'ISSUE',
        'assignments',
        $assignmentId,
        null,
        ['key_id' => $data['key_id'], 'key_holder_id' => $data['key_holder_id'], 'assignment_type' => $data['assignment_type']],
        'Key ' . ($assignment['key_number'] ?? '') . ' issued to ' . ($assignment['holder_name'] ?? '')
    );

    NotificationLog::queue('key_issued', $assignmentId);

    $response['success'] = true;
    $response['data']    = $assignment;
    $response['message'] = 'Key issued successfully';

} catch (AlreadyAssignedException $e) {
    http_response_code(409);
    $response['message'] = $e->getMessage();
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    $response['message'] = $e->getMessage();
} catch (\RuntimeException $e) {
    http_response_code(422);
    $response['errors'][] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Issue error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Issuance failed — please try again';
}

echo json_encode($response);
