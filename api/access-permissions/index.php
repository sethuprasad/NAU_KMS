<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize};
use App\Models\AccessPermission;

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$filters = [
    'status'               => Sanitize::clean($_GET['status'] ?? ''),
    'building_id'          => Sanitize::uuid((string) ($_GET['building_id'] ?? '')),
    'room_id'              => Sanitize::uuid((string) ($_GET['room_id'] ?? '')),
    'department'           => Sanitize::clean($_GET['department'] ?? ''),
    'permission_type_id'   => Sanitize::uuid((string) ($_GET['permission_type_id'] ?? '')),
    'is_permanent'         => isset($_GET['is_permanent']) && $_GET['is_permanent'] !== '' ? (bool) $_GET['is_permanent'] : '',
    'search'               => Sanitize::clean($_GET['search'] ?? ''),
    'expiring_within_days' => (int) ($_GET['expiring_within_days'] ?? 0),
];

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 25)));
$offset  = ($page - 1) * $perPage;

$rows  = AccessPermission::all($filters, $perPage, $offset);
$total = AccessPermission::count($filters);
$stats = AccessPermission::stats();

echo json_encode([
    'success' => true,
    'data'    => $rows,
    'message' => '',
    'errors'  => [],
    'meta'    => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => (int) ceil($total / $perPage), 'stats' => $stats],
]);
