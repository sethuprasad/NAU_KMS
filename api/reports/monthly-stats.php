<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\{KeyAssignment, AuditLog};

/**
 * Monthly Statistics report (Module 04 §2 report list). Issued/returned/
 * lost/damaged counts per month, last 12 months by default. Per §3, this
 * is a table (source of truth) — any chart built on top of it later must
 * stay optional and additive.
 */
Auth::apiGuard(['system_admin', 'key_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$months = max(1, min(36, (int) ($_GET['months'] ?? 12)));
$format = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));

$rows = KeyAssignment::monthlyStats($months);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows, 'message' => '', 'errors' => []]);
    exit;
}

$header    = ['Month', 'Issued', 'Returned', 'Lost', 'Damaged'];
$tableRows = array_map(static function (array $r): array {
    return [$r['month'], $r['issued'], $r['returned'], $r['lost'], $r['damaged']];
}, $rows);

AuditLog::record('EXPORT', 'reports', null, null, ['months' => $months], 'Monthly statistics exported as ' . strtoupper($format));

$filename = 'kms-monthly-stats-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $tableRows, $filename, 'Monthly Stats');
        break;
    case 'pdf':
        ReportExport::pdfSummary('Monthly Statistics', "Last {$months} month(s)", [], $header, $tableRows, $filename);
        break;
    case 'csv':
    default:
        ReportExport::csv($header, $tableRows, $filename);
        break;
}
