<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, Paginator, RateLimit};
use App\Models\{Key, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($method === 'GET') {
    $filters = [
        'status'           => Sanitize::clean($_GET['status']      ?? ''),
        'building_id'      => Sanitize::uuid((string) ($_GET['building_id'] ?? '')),
        'key_type_id'      => Sanitize::uuid((string) ($_GET['key_type_id'] ?? '')),
        'search'           => Sanitize::clean($_GET['search']      ?? ''),
        'include_archived' => ($_GET['include_archived'] ?? '') === '1',
    ];
    $page    = max(1, (int) ($_GET['page']      ?? 1));
    $perPage = min(100, (int) ($_GET['per_page'] ?? 25));

    $total = Key::count($filters);
    $pager = new Paginator($total, $page, $perPage);
    $keys  = Key::all($filters, $pager->perPage, $pager->offset);

    $response['success'] = true;
    $response['data']    = $keys;
    $response['meta']    = $pager->meta();

} elseif ($method === 'POST') {
    Csrf::verify();
    RateLimit::check('create_key', 30, 60);

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $errors = Key::validate($data, true);
    if ($errors) {
        $isDuplicate = array_filter($errors, fn($e) => str_contains($e, 'already exists'));
        http_response_code($isDuplicate ? 409 : 422);
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $id = Key::create($data);
        AuditLog::record('CREATE', 'keys', $id, null, $data, 'Key created: ' . $data['key_number']);
        $response['success'] = true;
        $response['data']    = ['id' => $id];
        $response['message'] = 'Key added to inventory';
    } catch (\Throwable $e) {
        error_log('Key::create failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to create key';
    }
} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
