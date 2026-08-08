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

$errors = KeyAssignment::validateReturn($data);
if ($errors) {
    $response['errors']  = $errors;
    $response['message'] = 'Validation failed';
    echo json_encode($response);
    exit;
}

$assignmentId = Sanitize::uuid((string) ($data['assignment_id'] ?? ''));
if ($assignmentId === '') {
    $response['errors'][] = 'Invalid assignment reference';
    echo json_encode($response);
    exit;
}

try {
    KeyAssignment::processReturn($assignmentId, $data, Auth::user()['id']);

    AuditLog::record(
        'RETURN',
        'assignments',
        $assignmentId,
        ['status' => 'active'],
        ['status' => 'returned', 'condition_in' => $data['condition_in'] ?? null],
        'Key returned'
    );

    NotificationLog::queue('key_returned', $assignmentId);

    $response['success'] = true;
    $response['message'] = 'Return processed. Key is available again.';

} catch (\RuntimeException $e) {
    http_response_code(409);
    $response['errors'][] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Return error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Return processing failed';
}

echo json_encode($response);
