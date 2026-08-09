<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Sanitize;

/**
 * Module 04 §5/§12: shared export dispatcher —
 * GET /api/reports/export.php?type=<report>&format=pdf|xlsx|csv
 *
 * Every individual report file (inventory.php, assignments.php, etc.) is
 * also directly callable with its own ?format= param (kept for the
 * in-page filter/table view, which fetches format=json from them
 * directly); this dispatcher is the single named entry point the spec's
 * API table describes, and is what the Reports page's export buttons
 * call. It validates type/format up front (§7: format must be exactly
 * pdf/xlsx/csv, else 422) and then hands off to the matching report file,
 * translating "xlsx" to that file's internal "excel" query value.
 */
$type   = strtolower(Sanitize::clean($_GET['type']   ?? ''));
$format = strtolower(Sanitize::clean($_GET['format'] ?? ''));

$validTypes = [
    'inventory'     => 'inventory.php',
    'assignments'   => 'assignments.php',
    'overdue'       => 'overdue.php',
    'lost'          => 'lost.php',
    'rooms'         => 'rooms.php',
    'buildings'     => 'buildings.php',
    'audit'         => 'audit.php',
    'monthly-stats' => 'monthly-stats.php',
    // Access Card Module (Requirement 1 §5) — additive.
    'access-pending'       => 'access-pending.php',
    'access-approved'      => 'access-approved.php',
    'access-rejected'      => 'access-rejected.php',
    'access-active'        => 'access-active.php',
    'access-expiring'      => 'access-expiring.php',
    'access-by-department' => 'access-by-department.php',
    'access-by-building'   => 'access-by-building.php',
    'access-by-room'       => 'access-by-room.php',
    'access-user-activity' => 'access-user-activity.php',
];

if (!in_array($format, ['pdf', 'xlsx', 'csv'], true)) {
    header('Content-Type: application/json');
    http_response_code(422);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'format must be one of: pdf, xlsx, csv', 'errors' => []]);
    exit;
}

if (!isset($validTypes[$type])) {
    header('Content-Type: application/json');
    http_response_code(422);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Unknown report type: ' . $type, 'errors' => []]);
    exit;
}

$_GET['format'] = $format === 'xlsx' ? 'excel' : $format;

require __DIR__ . '/' . $validTypes[$type];
