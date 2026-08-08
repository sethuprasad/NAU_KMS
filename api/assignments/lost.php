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
$notes        = trim((string) ($data['notes'] ?? ''));

if ($assignmentId === '') {
    $response['errors'][] = 'Invalid assignment reference';
    echo json_encode($response);
    exit;
}
if ($notes === '') {
    $response['errors'][] = 'Notes are required when reporting a key lost';
    echo json_encode($response);
    exit;
}

try {
    KeyAssignment::markLost($assignmentId, $notes, Auth::user()['id']);

    AuditLog::record('LOST', 'assignments', $assignmentId, null, ['notes' => $notes], 'Key reported lost');

    NotificationLog::queue('key_lost', $assignmentId, ['notes' => $notes]);

    $response['success'] = true;
    $response['message'] = 'Key marked as lost. The key record has been retired.';

} catch (\RuntimeException $e) {
    http_response_code(409);
    $response['errors'][] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Lost error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to record lost key';
}

echo json_encode($response);
