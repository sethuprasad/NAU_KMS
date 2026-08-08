<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\{Key, AuditLog};

Auth::apiGuard(['system_admin', 'key_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$filters = [
    'status'           => Sanitize::clean($_GET['status']      ?? ''),
    'building_id'      => Sanitize::uuid((string) ($_GET['building_id'] ?? '')),
    'key_type_id'      => Sanitize::uuid((string) ($_GET['key_type_id'] ?? '')),
    'search'           => Sanitize::clean($_GET['search']      ?? ''),
    'include_archived' => ($_GET['include_archived'] ?? '') === '1',
];
$format = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));

$keys = Key::all($filters, 100000, 0);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $keys, 'message' => '', 'errors' => []]);
    exit;
}

$header = ['Key ID', 'Key Number', 'Type', 'Room', 'Building', 'Status', 'Current Holder', 'Notes'];
$rows   = array_map(static function (array $k): array {
    return [
        $k['id'],
        $k['key_number'],
        $k['key_type_name'] ?? '',
        $k['room_number'] ?? '',
        $k['building_name'] ?? '',
        $k['status'],
        $k['current_holder_name'] ?? '',
        $k['notes'] ?? '',
    ];
}, $keys);

AuditLog::record('EXPORT', 'reports', null, null, $filters, 'Inventory report exported as ' . strtoupper($format) . ' (' . count($rows) . ' rows)');

$filename = 'kms-inventory-report-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $rows, $filename, 'Key Inventory');
        break;

    case 'pdf':
        $stats = Key::stats();
        ReportExport::pdfSummary(
            'Inventory Report',
            count($rows) . ' key' . (count($rows) === 1 ? '' : 's') . ' matching current filters',
            [
                'Total Keys' => $stats['grand_total']     ?? 0,
                'Available'  => $stats['total_available'] ?? 0,
                'Assigned'   => $stats['total_assigned']  ?? 0,
                'Lost'       => $stats['total_lost']      ?? 0,
                'Damaged'    => $stats['total_damaged']   ?? 0,
                'Retired'    => $stats['total_retired']   ?? 0,
            ],
            $header,
            $rows,
            $filename
        );
        break;

    case 'csv':
    default:
        ReportExport::csv($header, $rows, $filename);
        break;
}
