<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Sanitize, ReportExport};
use App\Models\{Key, AuditLog};

Auth::apiGuard(['system_admin', 'key_admin']);

$filters = [
    'status'      => Sanitize::clean($_GET['status']      ?? ''),
    'building_id' => Sanitize::uuid((string) ($_GET['building_id'] ?? '')),
    'key_type_id' => Sanitize::uuid((string) ($_GET['key_type_id'] ?? '')),
    'search'      => Sanitize::clean($_GET['search']      ?? ''),
];
$format = Sanitize::clean($_GET['format'] ?? 'csv');

// No pagination — export everything matching the filters.
$keys = Key::all($filters, 100000, 0);

$header = ['Key ID', 'Key Number', 'Type', 'Room', 'Building', 'Status', 'Current Holder', 'Storage Cabinet'];
$rows   = array_map(static function (array $k) {
    return [
        $k['id'],
        $k['key_number'],
        $k['key_type_name'] ?? '',
        $k['room_number'] ?? '',
        $k['building_name'] ?? '',
        $k['status'],
        $k['current_holder_name'] ?? '',
        $k['storage_cabinet'] ?? '',
    ];
}, $keys);

AuditLog::record('EXPORT', 'keys', null, null, $filters, 'Inventory exported as ' . strtoupper($format) . ' (' . count($rows) . ' rows)');

if ($format === 'excel') {
    if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
        header('Content-Type: application/json');
        http_response_code(501);
        echo json_encode([
            'success' => false,
            'message' => 'Excel export requires phpoffice/phpspreadsheet — run "composer install" to enable it. Use CSV export in the meantime.',
        ]);
        exit;
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Key Inventory');
    $sheet->fromArray($header, null, 'A1');
    $sheet->fromArray($rows, null, 'A2');
    foreach (range('A', 'H') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
    $sheet->getStyle('A1:H1')->getFont()->setBold(true);
    $sheet->getStyle('A1:H1')->getFill()
        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setRGB('E8F0F8');

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="key-inventory-' . date('Ymd-His') . '.xlsx"');
    header('Cache-Control: max-age=0');
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
    exit;
}

// Default: CSV
$csv = ReportExport::csvWriter();
$csv->insertOne($header);
$csv->insertAll($rows);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="key-inventory-' . date('Ymd-His') . '.csv"');
echo $csv->toString();
