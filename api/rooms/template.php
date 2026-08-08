<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, ReportExport};

/** Downloadable CSV template matching api/rooms/import.php's expected headers exactly. */
Auth::apiGuard(['system_admin', 'key_admin']);

ReportExport::csv(
    ['building', 'floor', 'room_number', 'room_description', 'department', 'room_owner_name', 'room_owner_contact'],
    [['Facilities Services Building', '1', '101', 'Front Desk Office', 'Facilities & Operations', 'Pat Frontdesk', 'pat.frontdesk@nau.edu']],
    'rooms_import_template'
);
