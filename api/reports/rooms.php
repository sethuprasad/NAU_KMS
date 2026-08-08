<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\{Room, AuditLog};

Auth::apiGuard(['system_admin', 'key_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$filters = [
    'search'           => Sanitize::clean($_GET['search'] ?? ''),
    'building_id'      => Sanitize::uuid((string) ($_GET['building_id'] ?? '')),
    'include_archived' => ($_GET['include_archived'] ?? '') === '1',
];
$format  = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));

$rooms = Room::all($filters, 100000, 0);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rooms, 'message' => '', 'errors' => []]);
    exit;
}

$header = ['Building', 'Room Number', 'Description', 'Department', 'Owner Contact', 'Key Count'];
$rows   = array_map(static function (array $r): array {
    return [$r['building_name'] ?? '', $r['room_number'], $r['room_description'] ?? '', $r['department'] ?? '', $r['room_owner_contact'] ?? '', $r['key_count'] ?? 0];
}, $rooms);

AuditLog::record('EXPORT', 'reports', null, null, $filters, 'Rooms report exported as ' . strtoupper($format) . ' (' . count($rows) . ' rows)');

$filename = 'kms-rooms-report-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $rows, $filename, 'Rooms');
        break;
    case 'pdf':
        ReportExport::pdfSummary('Rooms Report', count($rows) . ' room(s) matching current filters', [], $header, $rows, $filename);
        break;
    case 'csv':
    default:
        ReportExport::csv($header, $rows, $filename);
        break;
}
