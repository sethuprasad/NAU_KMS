<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, ReportExport};
use App\Models\{Key, AuditLog};

/**
 * Building-wise Report (Module 04 §2 report list). Key usage per building —
 * the same aggregate that feeds the dashboard/reports-page chart, but now
 * also exportable as CSV/Excel/PDF like every other report, per §2/§11.
 */
Auth::apiGuard(['system_admin', 'key_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$format = strtolower(\App\Helpers\Sanitize::clean($_GET['format'] ?? 'json'));
$rows   = Key::byBuilding(null);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows, 'message' => '', 'errors' => []]);
    exit;
}

$header    = ['Building', 'Assigned Keys', 'Available Keys'];
$tableRows = array_map(static fn (array $r): array => [$r['building'], $r['assigned'], $r['available']], $rows);

AuditLog::record('EXPORT', 'reports', null, null, [], 'Buildings report exported as ' . strtoupper($format) . ' (' . count($tableRows) . ' rows)');

$filename = 'kms-buildings-report-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $tableRows, $filename, 'Buildings');
        break;
    case 'pdf':
        ReportExport::pdfSummary('Building-wise Report', count($tableRows) . ' building(s)', [], $header, $tableRows, $filename);
        break;
    case 'csv':
    default:
        ReportExport::csv($header, $tableRows, $filename);
        break;
}
