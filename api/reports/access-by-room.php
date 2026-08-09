<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\AccessPermission;

Auth::apiGuard(['system_admin', 'key_admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Content-Type: application/json');
    http_response_code(405);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'Method not allowed', 'errors' => []]);
    exit;
}

$format = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));
$rows   = AccessPermission::all(['status' => 'active'], 100000, 0);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows, 'message' => '', 'errors' => []]);
    exit;
}
$header = ['Building', 'Room/Area', 'Holder', 'End Date'];
$exportRows = array_map(static fn ($p) => [$p['building_name'] ?? '', $p['room_number'] ?? $p['area_description'] ?? '', $p['holder_name'], $p['end_date'] ?? 'Permanent'], $rows);
$filename = 'kms-access-by-room-' . date('Ymd-His');
switch ($format) {
    case 'excel': ReportExport::excel($header, $exportRows, $filename, 'Access by Room'); break;
    case 'pdf': ReportExport::pdfSummary('Access by Room', count($exportRows) . ' record(s)', [], $header, $exportRows, $filename); break;
    case 'csv': default: ReportExport::csv($header, $exportRows, $filename); break;
}
