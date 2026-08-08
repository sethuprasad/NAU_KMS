<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, ReportExport};

/** Downloadable CSV template matching api/keys/import.php's expected headers exactly. */
Auth::apiGuard(['system_admin', 'key_admin']);

ReportExport::csv(
    ['key_number', 'description', 'building', 'room_number', 'key_type', 'storage_cabinet'],
    [['FSB-101-STD-02', 'Front Desk Office spare key', 'Facilities Services Building', '101', 'Standard', 'Cabinet A-1']],
    'keys_import_template'
);
