<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, RateLimit};
use App\Models\{KeyAssignment, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);
Csrf::verify();
RateLimit::check('assignment', 30, 60);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$data = Sanitize::clean($body);

$assignmentId      = Sanitize::uuid((string) ($data['assignment_id'] ?? ''));
$notes             = trim((string) ($data['notes'] ?? ''));
$returnedToService = (bool) ($data['returned_to_service'] ?? false);

if ($assignmentId === '') {
    $response['errors'][] = 'Invalid assignment reference';
    echo json_encode($response);
    exit;
}
if ($notes === '') {
    $response['errors'][] = 'Notes are required when reporting a key damaged';
    echo json_encode($response);
    exit;
}

try {
    KeyAssignment::markDamaged($assignmentId, $notes, Auth::user()['id'], $returnedToService);

    AuditLog::record(
        'DAMAGED',
        'assignments',
        $assignmentId,
        null,
        ['notes' => $notes, 'returned_to_service' => $returnedToService],
        'Key reported damaged' . ($returnedToService ? ' (returned to service)' : ' (pulled from circulation)')
    );

    $response['success'] = true;
    $response['message'] = $returnedToService
        ? 'Key marked damaged and returned to available inventory.'
        : 'Key marked damaged and pulled from circulation.';

} catch (\RuntimeException $e) {
    http_response_code(409);
    $response['errors'][] = $e->getMessage();
} catch (\Throwable $e) {
    error_log('Damaged error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to record damaged key';
}

echo json_encode($response);
