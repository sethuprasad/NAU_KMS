<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\{KeyAssignment, AuditLog};

/** Lost Keys report (Module 04 §2 report list). */
Auth::apiGuard(['system_admin', 'key_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$filters = ['status' => 'lost'];
$format  = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));

$rows = KeyAssignment::all($filters, 100000, 0);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows, 'message' => '', 'errors' => []]);
    exit;
}

$header    = ['Key Number', 'Holder', 'NAU ID', 'Issued At', 'Reported Lost At', 'Notes'];
$tableRows = array_map(static function (array $a): array {
    return [$a['key_number'], $a['holder_name'], $a['holder_nau_id'], $a['issued_at'], $a['returned_at'] ?? '', $a['notes'] ?? ''];
}, $rows);

AuditLog::record('EXPORT', 'reports', null, null, $filters, 'Lost keys report exported as ' . strtoupper($format) . ' (' . count($tableRows) . ' rows)');

$filename = 'kms-lost-keys-report-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $tableRows, $filename, 'Lost Keys');
        break;
    case 'pdf':
        ReportExport::pdfSummary('Lost Keys Report', count($tableRows) . ' lost key(s)', [], $header, $tableRows, $filename);
        break;
    case 'csv':
    default:
        ReportExport::csv($header, $tableRows, $filename);
        break;
}
