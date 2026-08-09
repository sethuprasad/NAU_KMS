<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Csrf, Sanitize, RateLimit, FileUpload};
use App\Models\{Request, AuditLog, NotificationLog, RequestApprovalToken};

/**
 * Public Request Portal submission (Requirement 2 Page 1 / Requirement 3
 * Step 1). Unauthenticated by design — anyone with a link can submit —
 * so this endpoint is deliberately conservative: CSRF-protected (the
 * portal page still issues a session-bound token even though there's no
 * login), rate-limited per session, and every write is a validated,
 * parameterized insert via App\Models\Request::create() (one transaction).
 *
 * Submitted as multipart/form-data (not JSON) because it may include file
 * attachments; `key_items` and `access_items` arrive as JSON-encoded
 * strings within the same form post.
 */
header('Content-Type: application/json');
Csrf::verify();
RateLimit::check('portal_submit', 10, 300); // 10 submissions per 5 minutes per session — generous for a real requester, punishing for a bot

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$data = Sanitize::clean($_POST);

$keyItems    = [];
$accessItems = [];
try {
    $keyItems    = !empty($data['key_items'])    ? json_decode((string) $data['key_items'], true, 8, JSON_THROW_ON_ERROR)    : [];
    $accessItems = !empty($data['access_items']) ? json_decode((string) $data['access_items'], true, 8, JSON_THROW_ON_ERROR) : [];
    if (!is_array($keyItems))    { $keyItems = []; }
    if (!is_array($accessItems)) { $accessItems = []; }
} catch (\Throwable $e) {
    http_response_code(422);
    $response['message'] = 'Malformed request items';
    echo json_encode($response);
    exit;
}

// ── Validation ───────────────────────────────────────────────────────
$errors = [];

$requestType = $data['request_type'] ?? '';
if (!in_array($requestType, ['key', 'card', 'both'], true)) {
    $errors[] = 'Please select what you are requesting (Physical Key, Access Card, or Both)';
}
foreach (['requester_name' => 'Name', 'requester_employee_id' => 'Employee ID', 'requester_email' => 'Email', 'supervisor_name' => 'Supervisor Name', 'supervisor_email' => 'Supervisor Email'] as $field => $label) {
    if (empty($data[$field])) {
        $errors[] = "{$label} is required";
    }
}
if (!empty($data['requester_email']) && !filter_var($data['requester_email'], FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Please enter a valid requester email address';
}
if (!empty($data['supervisor_email']) && !filter_var($data['supervisor_email'], FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Please enter a valid supervisor email address';
}
if (!empty($data['requester_email']) && !empty($data['supervisor_email'])
    && strtolower($data['requester_email']) === strtolower($data['supervisor_email'])) {
    $errors[] = 'Supervisor email must be different from your own email';
}
if (empty($data['agreement_accepted'])) {
    $errors[] = 'You must accept the acknowledgement to submit a request';
}
if (!Sanitize::isValidDateRange($data['required_start_date'] ?? null, $data['required_end_date'] ?? null)) {
    $errors[] = 'Required Start Date must be on or before Required End Date';
}
if (($requestType === 'key' || $requestType === 'both') && empty($keyItems)) {
    $errors[] = 'Please add at least one key/room request';
}
if (($requestType === 'card' || $requestType === 'both') && empty($accessItems)) {
    $errors[] = 'Please add at least one access area request';
}

if ($errors) {
    http_response_code(422);
    $response['errors']  = $errors;
    $response['message'] = 'Please correct the highlighted fields';
    echo json_encode($response);
    exit;
}

// ── Attachments (optional) ───────────────────────────────────────────
$attachments = [];
if (!empty($_FILES['attachments']) && is_array($_FILES['attachments']['name'] ?? null)) {
    $count = count($_FILES['attachments']['name']);
    for ($i = 0; $i < $count; $i++) {
        if (($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $file = [
            'name'     => $_FILES['attachments']['name'][$i],
            'type'     => $_FILES['attachments']['type'][$i],
            'tmp_name' => $_FILES['attachments']['tmp_name'][$i],
            'error'    => $_FILES['attachments']['error'][$i],
            'size'     => $_FILES['attachments']['size'][$i],
        ];
        $result = FileUpload::handle($file, 'requests');
        if (!empty($result['success'])) {
            $attachments[] = ['path' => $result['path'], 'name' => $result['name'], 'mime_type' => $result['mime_type'], 'size' => $result['size']];
        } else {
            $errors[] = 'Attachment "' . $file['name'] . '": ' . ($result['error'] ?? 'upload failed');
        }
    }
}
if ($errors) {
    http_response_code(422);
    $response['errors']  = $errors;
    $response['message'] = 'One or more attachments could not be uploaded';
    echo json_encode($response);
    exit;
}

try {
    $request = Request::create($data, $keyItems, $accessItems, $attachments);

    AuditLog::record('CREATE', 'requests', $request['id'], null, ['request_number' => $request['request_number'], 'request_type' => $request['request_type']], "Request {$request['request_number']} submitted via public portal");

    NotificationLog::queue('request_submitted', $request['id']);

    // Requirement 3 Step 2: automatically route to the supervisor and
    // email them an approve/reject link (no login required — see
    // App\Models\RequestApprovalToken).
    Request::transition($request['id'], 'pending_supervisor', 'system', 'Routed to supervisor for approval');
    $token = RequestApprovalToken::issue($request['id'], 'supervisor');
    NotificationLog::queue('supervisor_approval_needed', $request['id'], ['token' => $token]);

    $response['success'] = true;
    $response['data']    = ['request_number' => $request['request_number']];
    $response['message'] = 'Request submitted successfully';
} catch (\Throwable $e) {
    error_log('Portal submit error: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'We could not submit your request — please try again';
}

echo json_encode($response);
