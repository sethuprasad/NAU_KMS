<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{AppUser, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$id       = Sanitize::clean($_GET['id'] ?? '');
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($id === '') {
    http_response_code(400);
    $response['message'] = 'Missing user id';
    echo json_encode($response);
    exit;
}

$before = AppUser::findById($id);
if (!$before) {
    http_response_code(404);
    $response['message'] = 'User not found';
    echo json_encode($response);
    exit;
}

if ($method === 'GET') {
    $response['success'] = true;
    $response['data']    = $before;

} elseif ($method === 'PUT') {
    Csrf::verify();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    $isSelf = (Auth::user()['id'] ?? null) === $id;

    // Module 01 §6: a System Administrator can never disable or demote
    // their own account, even if other active admins exist (prevents an
    // admin from accidentally locking themselves out mid-session).
    if ($isSelf && ($data['action'] ?? '') === 'set_active' && !($data['is_active'] ?? true)) {
        $response['message'] = 'You cannot deactivate your own account';
        echo json_encode($response);
        exit;
    }
    if ($isSelf && ($data['action'] ?? '') === 'set_role' && ($data['role'] ?? '') !== $before['role']) {
        $response['message'] = 'You cannot change your own role';
        echo json_encode($response);
        exit;
    }

    // Block demoting/deactivating the last active System Administrator —
    // the system must always retain at least one.
    if (($data['action'] ?? '') === 'set_active' && !($data['is_active'] ?? true) && $before['role'] === 'system_admin') {
        if (AppUser::countActiveByRole('system_admin', $id) === 0) {
            $response['message'] = 'Cannot deactivate the last active System Administrator';
            echo json_encode($response);
            exit;
        }
    }
    if (($data['action'] ?? '') === 'set_role' && $before['role'] === 'system_admin' && ($data['role'] ?? '') !== 'system_admin') {
        if (AppUser::countActiveByRole('system_admin', $id) === 0) {
            $response['message'] = 'Cannot change the role of the last active System Administrator';
            echo json_encode($response);
            exit;
        }
    }

    try {
        switch ($data['action'] ?? '') {
            case 'set_role':
                if (!in_array($data['role'] ?? '', AppUser::ROLES, true)) {
                    throw new \InvalidArgumentException('Invalid role');
                }
                AppUser::updateRole($id, $data['role']);
                AuditLog::record('UPDATE', 'users', $id, ['role' => $before['role']], ['role' => $data['role']], "Role changed for {$before['display_name']}");
                $response['message'] = 'Role updated';
                break;

            case 'set_active':
                AppUser::setActive($id, (bool) ($data['is_active'] ?? true));
                AuditLog::record('UPDATE', 'users', $id, ['is_active' => $before['is_active']], ['is_active' => (bool) ($data['is_active'] ?? true)], (($data['is_active'] ?? true) ? 'Activated' : 'Deactivated') . " {$before['display_name']}");
                $response['message'] = 'User status updated';
                break;

            default:
                $errors = AppUser::validate(['display_name' => $data['display_name'] ?? '', 'email' => $before['email'], 'role' => $before['role']], false);
                if ($errors) {
                    throw new \InvalidArgumentException(implode(', ', $errors));
                }
                AppUser::updateProfile($id, $data);
                AuditLog::record('UPDATE', 'users', $id, $before, $data, "Profile updated for {$before['display_name']}");
                $response['message'] = 'Profile updated';
                break;
        }
        $response['success'] = true;
    } catch (\InvalidArgumentException $e) {
        $response['errors'][] = $e->getMessage();
    } catch (\Throwable $e) {
        error_log('AppUser update failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to update user';
    }

} elseif ($method === 'DELETE') {
    Csrf::verify();

    // Module 01 §6: a System Administrator can never remove their own account.
    if ((Auth::user()['id'] ?? null) === $id) {
        $response['message'] = 'You cannot remove your own account';
        echo json_encode($response);
        exit;
    }

    if ($before['role'] === 'system_admin' && AppUser::countActiveByRole('system_admin', $id) === 0) {
        $response['message'] = 'Cannot deactivate the last active System Administrator';
        echo json_encode($response);
        exit;
    }

    try {
        AppUser::setActive($id, false);
        AuditLog::record('UPDATE', 'users', $id, ['is_active' => true], ['is_active' => false], "Deactivated {$before['display_name']}");
        $response['success'] = true;
        $response['message'] = 'User deactivated';
    } catch (\Throwable $e) {
        error_log('AppUser deactivate failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to deactivate user';
    }

} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
