<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{KeyAssignment, AuditLog, NotificationLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('assignment', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$data = Sanitize::clean($body);

$assignmentId = Sanitize::uuid((string) ($data['assignment_id'] ?? ''));
if ($assignmentId === '') {
    $response['errors'][] = 'Invalid assignment reference';
    echo json_encode($response);
    exit;
}

try {
    KeyAssignment::renew($assignmentId, $data['due_date'] ?? null);

    AuditLog::record('RENEW', 'assignments', $assignmentId, null, ['due_date' => $data['due_date'] ?? null], 'Assignment renewed');

    NotificationLog::queue('key_renewed', $assignmentId);

    $response['success'] = true;
    $response['message'] = 'Assignment renewed';

} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    $response['message'] = $e->getMessage();
} catch (\RuntimeException $e) {
    http_response_code(409);
    $response['errors'][] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Renew error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Renewal failed';
}

echo json_encode($response);
