<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize};
use App\Models\Request;

/**
 * Requirement 1 §4 (Search & Filtering) / Admin Dashboard "Pending
 * Requests" and "Pending Approvals" queues. System Administrator and Key
 * Administrator see everything; a Supervisor is scoped server-side to
 * only requests where they are the listed supervisor (their emailed
 * token link is the primary channel, but this lets them also see their
 * queue if they choose to log in — Requirement 3's role matrix).
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin', 'supervisor']);

$user = Auth::user();

$filters = [
    'status'           => Sanitize::clean($_GET['status'] ?? ''),
    'request_type'      => Sanitize::clean($_GET['request_type'] ?? ''),
    'department'        => Sanitize::clean($_GET['department'] ?? ''),
    'duration_type'      => Sanitize::clean($_GET['duration_type'] ?? ''),
    'search'            => Sanitize::clean($_GET['search'] ?? ''),
    'date_from'         => Sanitize::clean($_GET['date_from'] ?? ''),
    'date_to'           => Sanitize::clean($_GET['date_to'] ?? ''),
    'pending_only'      => !empty($_GET['pending_only']),
];

// A Supervisor can only ever see their own queue — never someone else's
// (this filter overrides anything the client might otherwise send).
if (($user['role'] ?? '') === 'supervisor') {
    $filters['supervisor_email'] = $user['email'];
    $filters['status'] = $filters['status'] ?: 'pending_supervisor';
}

if (!Sanitize::isValidDateRange($filters['date_from'], $filters['date_to'])) {
    http_response_code(422);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'The start date must be on or before the end date', 'errors' => []]);
    exit;
}

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 25)));
$offset  = ($page - 1) * $perPage;

$rows  = Request::all($filters, $perPage, $offset);
$total = Request::count($filters);
$stats = Request::stats();

echo json_encode([
    'success' => true,
    'data'    => $rows,
    'message' => '',
    'errors'  => [],
    'meta'    => [
        'page' => $page, 'per_page' => $perPage, 'total' => $total,
        'total_pages' => (int) ceil($total / $perPage),
        'stats' => $stats,
    ],
]);
