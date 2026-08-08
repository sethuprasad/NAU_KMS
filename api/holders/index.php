<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, Paginator};
use App\Models\{KeyHolder, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($method === 'GET') {
    // Lightweight "quick pick" mode for the issuance modal — bypasses pagination.
    if (($_GET['quick'] ?? '') === '1') {
        $response['success'] = true;
        $response['data']    = KeyHolder::activeList(Sanitize::clean($_GET['search'] ?? ''));
        echo json_encode($response);
        exit;
    }

    $filters = [
        'search'           => Sanitize::clean($_GET['search']         ?? ''),
        'classification'   => Sanitize::clean($_GET['classification'] ?? ''),
        'include_archived' => ($_GET['include_archived'] ?? '') === '1',
    ];
    $page    = max(1, (int) ($_GET['page']     ?? 1));
    $perPage = min(100, (int) ($_GET['per_page'] ?? 25));

    $total   = KeyHolder::count($filters);
    $pager   = new Paginator($total, $page, $perPage);
    $holders = KeyHolder::all($filters, $pager->perPage, $pager->offset);

    $response['success'] = true;
    $response['data']    = $holders;
    $response['meta']    = $pager->meta();

} elseif ($method === 'POST') {
    Csrf::verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $errors = KeyHolder::validate($data, true);
    if ($errors) {
        $isDuplicate = array_filter($errors, fn($e) => str_contains($e, 'already exists'));
        http_response_code($isDuplicate ? 409 : 422);
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $id = KeyHolder::create($data);
        AuditLog::record('CREATE', 'holders', $id, null, $data, 'Key holder created: ' . $data['name']);
        $response['success'] = true;
        $response['data']    = ['id' => $id];
        $response['message'] = 'Key holder added';
    } catch (\Throwable $e) {
        error_log('KeyHolder::create failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to create key holder';
    }
} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
