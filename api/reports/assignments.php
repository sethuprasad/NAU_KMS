<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\{KeyAssignment, AuditLog};

Auth::apiGuard(['system_admin', 'key_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$filters = [
    'status'          => Sanitize::clean($_GET['status']          ?? ''),
    'assignment_type' => Sanitize::clean($_GET['assignment_type'] ?? ''),
    'date_from'       => Sanitize::clean($_GET['date_from']       ?? ''),
    'date_to'         => Sanitize::clean($_GET['date_to']         ?? ''),
];

if (!Sanitize::isValidDateRange($filters['date_from'], $filters['date_to'])) {
    header('Content-Type: application/json');
    http_response_code(422);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'The start date must be on or before the end date', 'errors' => []]);
    exit;
}

$format = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));

$assignments = KeyAssignment::all($filters, 100000, 0);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $assignments, 'message' => '', 'errors' => []]);
    exit;
}

$header = ['Key Number', 'Holder', 'NAU ID', 'Type', 'Status', 'Issued At', 'Due Date', 'Returned At', 'Issued By'];
$rows   = array_map(static function (array $a): array {
    return [
        $a['key_number'],
        $a['holder_name'],
        $a['holder_nau_id'],
        $a['assignment_type'],
        $a['status'],
        $a['issued_at'],
        $a['due_date'] ?? '',
        $a['returned_at'] ?? '',
        $a['issued_by_name'] ?? '',
    ];
}, $assignments);

AuditLog::record('EXPORT', 'reports', null, null, $filters, 'Assignments report exported as ' . strtoupper($format) . ' (' . count($rows) . ' rows)');

$filename = 'kms-assignments-report-' . date('Ymd-His');

switch ($format) {
    case 'excel':
        ReportExport::excel($header, $rows, $filename, 'Assignments');
        break;

    case 'pdf':
        $stats = KeyAssignment::stats();
        ReportExport::pdfSummary(
            'Assignments Report',
            count($rows) . ' assignment' . (count($rows) === 1 ? '' : 's') . ' matching current filters',
            [
                'Active'   => $stats['active']   ?? 0,
                'Returned' => $stats['returned'] ?? 0,
                'Overdue'  => $stats['overdue']  ?? 0,
                'Lost'     => $stats['lost']     ?? 0,
                'Damaged'  => $stats['damaged']  ?? 0,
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
