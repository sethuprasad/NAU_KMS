<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Database\DB;
use App\Helpers\{Auth, Sanitize};

/**
 * Global search (Module 00 §4) — a first-class feature across keys,
 * rooms, buildings, and key holders. Each result carries enough context
 * for the UI to link straight to the right record.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

$q = Sanitize::clean($_GET['q'] ?? '');
if (strlen($q) < 2) {
    $response['success'] = true;
    $response['data']    = [];
    echo json_encode($response);
    exit;
}

$like = '%' . $q . '%';

$results = [];

$results['keys'] = DB::fetchAll(
    "SELECT k.id, k.key_number, k.status, b.name AS building_name, r.room_number
     FROM keys k
     LEFT JOIN buildings b ON b.id = k.building_id
     LEFT JOIN rooms r ON r.id = k.room_id
     WHERE k.is_archived = false AND (k.key_number ILIKE ? OR k.barcode_value ILIKE ? OR k.description ILIKE ?)
     ORDER BY k.key_number LIMIT 10",
    [$like, $like, $like]
);

$results['rooms'] = DB::fetchAll(
    "SELECT r.id, r.room_number, r.room_description, b.name AS building_name
     FROM rooms r LEFT JOIN buildings b ON b.id = r.building_id
     WHERE r.is_archived = false AND (r.room_number ILIKE ? OR r.room_description ILIKE ? OR b.name ILIKE ?)
     ORDER BY r.room_number LIMIT 10",
    [$like, $like, $like]
);

$results['buildings'] = DB::fetchAll(
    "SELECT id, name, code FROM buildings WHERE is_active = true AND (name ILIKE ? OR code ILIKE ?) ORDER BY name LIMIT 10",
    [$like, $like]
);

$results['holders'] = DB::fetchAll(
    "SELECT id, nau_id, name, email, classification FROM key_holders
     WHERE is_archived = false AND (name ILIKE ? OR nau_id ILIKE ? OR email ILIKE ?)
     ORDER BY name LIMIT 10",
    [$like, $like, $like]
);

$results['assignments'] = DB::fetchAll(
    "SELECT ka.id, ka.status, k.key_number, kh.name AS holder_name
     FROM key_assignments ka
     JOIN keys k ON k.id = ka.key_id
     JOIN key_holders kh ON kh.id = ka.key_holder_id
     WHERE k.key_number ILIKE ? OR kh.name ILIKE ?
     ORDER BY ka.issued_at DESC LIMIT 10",
    [$like, $like]
);

$response['success'] = true;
$response['data']    = $results;

echo json_encode($response);
