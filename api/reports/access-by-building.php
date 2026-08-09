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
$data   = AccessPermission::all(['status' => 'active'], 100000, 0);
$counts = [];
foreach ($data as $p) {
    $b = $p['building_name'] ?: 'Unspecified';
    $counts[$b] = ($counts[$b] ?? 0) + 1;
}
arsort($counts);
$rows = [];
foreach ($counts as $building => $count) {
    $rows[] = ['building' => $building, 'count' => $count];
}

if ($format === 'json') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows, 'message' => '', 'errors' => []]);
    exit;
}
$header = ['Building', 'Active Permissions'];
$exportRows = array_map(static fn ($r) => [$r['building'], $r['count']], $rows);
$filename = 'kms-access-by-building-' . date('Ymd-His');
switch ($format) {
    case 'excel': ReportExport::excel($header, $exportRows, $filename, 'Access by Building'); break;
    case 'pdf': ReportExport::pdfSummary('Access by Building', count($exportRows) . ' building(s)', [], $header, $exportRows, $filename); break;
    case 'csv': default: ReportExport::csv($header, $exportRows, $filename); break;
}
