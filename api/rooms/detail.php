<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Room, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$id       = Sanitize::clean($_GET['id'] ?? '');
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing room id';
    echo json_encode($response);
    exit;
}

$room = Room::findById($id);
if (!$room) {
    http_response_code(404);
    $response['message'] = 'Room not found';
    echo json_encode($response);
    exit;
}

if ($method === 'GET') {
    $response['success'] = true;
    $response['data']    = [
        'room' => $room,
        'keys' => Room::keysForRoom($id),
    ];

} elseif ($method === 'PUT') {
    Csrf::verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $errors = Room::validate($data, $id);
    if ($errors) {
        $isDuplicate = array_filter($errors, fn($e) => str_contains($e, 'already exists'));
        http_response_code($isDuplicate ? 409 : 422);
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $ok = Room::update($id, $data);
        if (!$ok) {
            throw new \RuntimeException('Update affected no rows (room may be archived)');
        }
        AuditLog::record('UPDATE', 'rooms', $id, $room, $data, "Room {$room['room_number']} updated");
        $response['success'] = true;
        $response['message'] = 'Room updated successfully';
    } catch (\Throwable $e) {
        error_log('Room::update failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to update room';
    }

} elseif ($method === 'DELETE') {
    Csrf::verify();

    $blockingKeys = Room::keysForRoom($id);
    if ($blockingKeys) {
        http_response_code(422);
        $response['message'] = 'Cannot archive this room — it still has key(s) attached: '
            . implode(', ', array_column($blockingKeys, 'key_number'));
        $response['data'] = ['blocking_keys' => $blockingKeys];
        echo json_encode($response);
        exit;
    }

    try {
        $ok = Room::archive($id);
        if (!$ok) {
            throw new \RuntimeException('Archive affected no rows (already archived?)');
        }
        AuditLog::record('ARCHIVE', 'rooms', $id, $room, ['is_archived' => true], "Room {$room['room_number']} archived");
        $response['success'] = true;
        $response['message'] = 'Room archived';
    } catch (\Throwable $e) {
        error_log('Room::archive failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to archive room';
    }

} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
