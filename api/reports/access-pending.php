<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\Request;

Auth::apiGuard(['system_admin', 'key_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$filters = [
    'pending_only' => true,
    'search'       => Sanitize::clean($_GET['search']    ?? ''),
    'date_from'    => Sanitize::clean($_GET['date_from'] ?? ''),
    'date_to'      => Sanitize::clean($_GET['date_to']   ?? ''),
];
if (!Sanitize::isValidDateRange($filters['date_from'], $filters['date_to'])) {
    header('Content-Type: application/json');
    http_response_code(422);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'The start date must be on or before the end date', 'errors' => []]);
    exit;
}

$format = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));
$rows   = Request::all($filters, 100000, 0);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows, 'message' => '', 'errors' => []]);
    exit;
}

$header   = ['Request #', 'Type', 'Status', 'Requester', 'Department', 'Submitted'];
$exportRows = array_map(static fn ($r) => [$r['request_number'], $r['request_type'], $r['status'], $r['requester_name'], $r['requester_department'] ?? '', $r['submitted_at']], $rows);
$filename = 'kms-pending-requests-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $exportRows, $filename, 'Pending Requests');
        break;
    case 'pdf':
        ReportExport::pdfSummary('Pending Key & Access Requests', count($exportRows) . ' request(s)', [], $header, $exportRows, $filename);
        break;
    case 'csv':
    default:
        ReportExport::csv($header, $exportRows, $filename);
        break;
}
