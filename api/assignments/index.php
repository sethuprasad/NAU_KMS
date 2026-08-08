<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, Paginator};
use App\Models\KeyAssignment;

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($method === 'GET') {
    $filters = [
        'status'          => Sanitize::clean($_GET['status']    ?? ''),
        'search'          => Sanitize::clean($_GET['search']    ?? ''),
        'key_id'          => Sanitize::uuid((string) ($_GET['key_id'] ?? '')),
        'key_holder_id'   => Sanitize::uuid((string) ($_GET['key_holder_id'] ?? '')),
        'assignment_type' => Sanitize::clean($_GET['assignment_type'] ?? ''),
        'due_today'       => ($_GET['due_today'] ?? '') === '1',
        'date_from'       => Sanitize::clean($_GET['date_from'] ?? ''),
        'date_to'         => Sanitize::clean($_GET['date_to']   ?? ''),
    ];
    $page    = max(1, (int) ($_GET['page']     ?? 1));
    $perPage = min(100, (int) ($_GET['per_page'] ?? 25));

    if (!Sanitize::isValidDateRange($filters['date_from'], $filters['date_to'])) {
        http_response_code(422);
        $response['message'] = 'The start date must be on or before the end date';
        echo json_encode($response);
        exit;
    }

    $total       = KeyAssignment::count($filters);
    $pager       = new Paginator($total, $page, $perPage);
    $assignments = KeyAssignment::all($filters, $pager->perPage, $pager->offset);

    $response['success'] = true;
    $response['data']    = $assignments;
    $response['meta']    = $pager->meta() + ['stats' => KeyAssignment::stats()];

} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
