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

$days   = max(1, (int) ($_GET['days'] ?? 14));
$format = strtolower(Sanitize::clean($_GET['format'] ?? 'json'));
$rows   = AccessPermission::expiringSoon($days);

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows, 'message' => '', 'errors' => []]);
    exit;
}
$header = ['Holder', 'Employee ID', 'Building', 'Room/Area', 'End Date'];
$exportRows = array_map(static fn ($p) => [$p['holder_name'], $p['holder_employee_id'], $p['building_name'] ?? '', $p['room_number'] ?? $p['area_description'] ?? '', $p['end_date'] ?? ''], $rows);
$filename = 'kms-expiring-access-' . date('Ymd-His');
switch ($format) {
    case 'excel': ReportExport::excel($header, $exportRows, $filename, 'Expiring Access'); break;
    case 'pdf': ReportExport::pdfSummary("Temporary Access Expiring Soon ({$days} days)", count($exportRows) . ' permission(s)', [], $header, $exportRows, $filename); break;
    case 'csv': default: ReportExport::csv($header, $exportRows, $filename); break;
}
