<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\AuditLog;

Auth::apiGuard(['system_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$filters = [
    'module'    => Sanitize::clean($_GET['module']    ?? ''),
    'action'    => Sanitize::clean($_GET['action']    ?? ''),
    'search'    => Sanitize::clean($_GET['search']    ?? ''),
    'date_from' => Sanitize::clean($_GET['date_from'] ?? ''),
    'date_to'   => Sanitize::clean($_GET['date_to']   ?? ''),
];

if (!Sanitize::isValidDateRange($filters['date_from'], $filters['date_to'])) {
    header('Content-Type: application/json');
    http_response_code(422);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'The start date must be on or before the end date', 'errors' => []]);
    exit;
}

$format = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));

$logs = AuditLog::all($filters, 100000, 0);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $logs, 'message' => '', 'errors' => []]);
    exit;
}

$header = ['Date', 'User', 'Action', 'Module', 'Record ID', 'Description', 'IP Address'];
$rows   = array_map(static function (array $l): array {
    return [$l['created_at'], $l['user_email'] ?? '', $l['action'], $l['module'], $l['record_id'] ?? '', $l['description'] ?? '', $l['ip_address'] ?? ''];
}, $logs);

$filename = 'kms-audit-report-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $rows, $filename, 'Audit Trail');
        break;

    case 'pdf':
        ReportExport::pdfSummary(
            'Audit Trail Report',
            count($rows) . ' log entr' . (count($rows) === 1 ? 'y' : 'ies') . ' matching current filters',
            [],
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
