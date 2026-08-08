<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Database\DB;
use App\Helpers\{Auth, Csrf, ImportReader};
use App\Models\{Room, Building, AuditLog};

/**
 * Bulk room import (Module 02 §6/§10):
 *  - Header row must match the template exactly, or the whole file is
 *    rejected before any row is read.
 *  - Every row is validated first; if ANY row is invalid, nothing is
 *    committed (per-row error report returned instead).
 *  - Otherwise every row is inserted inside a single transaction.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

const EXPECTED_HEADERS = ['building', 'floor', 'room_number', 'room_description', 'department', 'room_owner_name', 'room_owner_contact'];

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
    echo json_encode($response);
    exit;
}

Csrf::verify();

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $response['message'] = 'No file uploaded or upload error';
    echo json_encode($response);
    exit;
}

try {
    $parsed          = ImportReader::read($_FILES['file']['tmp_name'], $_FILES['file']['name']);
    $receivedHeaders = $parsed['headers'];

    if ($receivedHeaders !== EXPECTED_HEADERS) {
        http_response_code(422);
        $response['message'] = 'Import file does not match the expected template headers';
        $response['data']    = ['expected' => EXPECTED_HEADERS, 'received' => $receivedHeaders];
        echo json_encode($response);
        exit;
    }

    $buildingsByName = array_column(Building::activeList(), null, 'name');

    // Pass 1: validate every row before committing anything.
    $rows       = [];
    $rowErrors  = [];
    $seenInFile = []; // "building_id|room_number" => row number, to catch in-file duplicates too

    foreach ($parsed['rows'] as $i => $record) {
        $rowNum       = $i + 2; // +1 for zero-index, +1 for header row
        $buildingName = trim((string) ($record['building'] ?? ''));
        $roomNumber   = trim((string) ($record['room_number'] ?? ''));

        if ($roomNumber === '') {
            $rowErrors[] = "Row {$rowNum}: room_number is required";
            continue;
        }
        if (!isset($buildingsByName[$buildingName])) {
            $rowErrors[] = "Row {$rowNum}: unknown building '{$buildingName}'";
            continue;
        }

        $buildingId = $buildingsByName[$buildingName]['id'];
        $dupKey     = $buildingId . '|' . $roomNumber;

        if (isset($seenInFile[$dupKey])) {
            $rowErrors[] = "Row {$rowNum}: duplicate room_number '{$roomNumber}' in this building (also row {$seenInFile[$dupKey]})";
            continue;
        }
        if (Room::findByBuildingAndNumber($buildingId, $roomNumber)) {
            $rowErrors[] = "Row {$rowNum}: room '{$roomNumber}' already exists in this building";
            continue;
        }
        $seenInFile[$dupKey] = $rowNum;

        $rows[] = [
            'building_id'       => $buildingId,
            'floor'              => trim((string) ($record['floor'] ?? '')) ?: null,
            'room_number'        => $roomNumber,
            'room_description'   => trim((string) ($record['room_description'] ?? '')) ?: null,
            'department'         => trim((string) ($record['department'] ?? '')) ?: null,
            'room_owner_name'    => trim((string) ($record['room_owner_name'] ?? '')) ?: null,
            'room_owner_contact' => trim((string) ($record['room_owner_contact'] ?? '')) ?: null,
        ];
    }

    if (empty($rows) && empty($rowErrors)) {
        $response['message'] = 'The file contains no data rows';
        echo json_encode($response);
        exit;
    }

    if ($rowErrors) {
        http_response_code(422);
        $response['message'] = count($rowErrors) . ' row(s) failed validation — nothing was imported';
        $response['errors']  = $rowErrors;
        echo json_encode($response);
        exit;
    }

    // Pass 2: everything validated — commit all rows atomically.
    DB::begin();
    try {
        foreach ($rows as $row) {
            Room::create($row);
        }
        DB::commit();
    } catch (\Throwable $e) {
        DB::rollback();
        throw $e;
    }

    AuditLog::record('IMPORT', 'rooms', null, null, ['created' => count($rows)], 'Imported ' . count($rows) . ' room(s) via bulk import');

    $response['success'] = true;
    $response['data']    = ['created' => count($rows)];
    $response['message'] = count($rows) . ' room(s) imported';
} catch (\Throwable $e) {
    error_log('Room import failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Import failed — check the file format';
}

echo json_encode($response);
