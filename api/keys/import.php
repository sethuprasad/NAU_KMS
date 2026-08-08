<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Database\DB;
use App\Helpers\{Auth, Csrf, ImportReader};
use App\Models\{Key, Building, KeyType, Room, AuditLog};

/**
 * Bulk key import (Module 02 §6/§10) — same template-match + validate-all-
 * before-commit pattern as api/rooms/import.php.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

const EXPECTED_HEADERS = ['key_number', 'description', 'building', 'room_number', 'key_type', 'storage_cabinet'];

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
    $typesByName      = array_column(KeyType::activeList(), null, 'name');

    $rows      = [];
    $rowErrors = [];
    $seenInFile = []; // key_number => row number

    foreach ($parsed['rows'] as $i => $record) {
        $rowNum       = $i + 2;
        $keyNumber    = trim((string) ($record['key_number'] ?? ''));
        $buildingName = trim((string) ($record['building'] ?? ''));
        $typeName     = trim((string) ($record['key_type'] ?? ''));
        $roomNumber   = trim((string) ($record['room_number'] ?? ''));

        if ($keyNumber === '') {
            $rowErrors[] = "Row {$rowNum}: key_number is required";
            continue;
        }
        if (!isset($typesByName[$typeName])) {
            $rowErrors[] = "Row {$rowNum}: unknown key_type '{$typeName}'";
            continue;
        }
        if ($buildingName !== '' && !isset($buildingsByName[$buildingName])) {
            $rowErrors[] = "Row {$rowNum}: unknown building '{$buildingName}'";
            continue;
        }

        $buildingId = $buildingName !== '' ? $buildingsByName[$buildingName]['id'] : null;
        $roomId     = null;
        if ($buildingId && $roomNumber !== '') {
            $room = Room::findByBuildingAndNumber($buildingId, $roomNumber);
            if (!$room) {
                $rowErrors[] = "Row {$rowNum}: room '{$roomNumber}' not found in building '{$buildingName}'";
                continue;
            }
            $roomId = $room['id'];
        }

        if (isset($seenInFile[$keyNumber])) {
            $rowErrors[] = "Row {$rowNum}: duplicate key_number '{$keyNumber}' in this file (also row {$seenInFile[$keyNumber]})";
            continue;
        }
        if (Key::findByKeyNumber($keyNumber)) {
            $rowErrors[] = "Row {$rowNum}: key_number '{$keyNumber}' already exists";
            continue;
        }
        $seenInFile[$keyNumber] = $rowNum;

        $rows[] = [
            'key_number'      => $keyNumber,
            'description'     => trim((string) ($record['description'] ?? '')) ?: null,
            'building_id'     => $buildingId,
            'room_id'         => $roomId,
            'key_type_id'     => $typesByName[$typeName]['id'],
            'storage_cabinet' => trim((string) ($record['storage_cabinet'] ?? '')) ?: null,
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

    DB::begin();
    try {
        foreach ($rows as $row) {
            Key::create($row);
        }
        DB::commit();
    } catch (\Throwable $e) {
        DB::rollback();
        throw $e;
    }

    AuditLog::record('IMPORT', 'keys', null, null, ['created' => count($rows)], 'Imported ' . count($rows) . ' key(s) via bulk import');

    $response['success'] = true;
    $response['data']    = ['created' => count($rows)];
    $response['message'] = count($rows) . ' key(s) imported';
} catch (\Throwable $e) {
    error_log('Key import failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Import failed — check the file format';
}

echo json_encode($response);
