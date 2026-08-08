<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize, Paginator};
use App\Models\{AppUser, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

if ($method === 'GET') {
    $search   = Sanitize::clean($_GET['search'] ?? '');
    $role     = Sanitize::clean($_GET['role']   ?? '');
    $isActive = isset($_GET['is_active']) ? $_GET['is_active'] === '1' : null;
    $page     = max(1, (int) ($_GET['page']     ?? 1));
    $perPage  = min(100, (int) ($_GET['per_page'] ?? 25));

    $total = AppUser::count($search, $role ?: null, $isActive);
    $pager = new Paginator($total, $page, $perPage);
    $users = AppUser::all($pager->perPage, $pager->offset, $search, $role ?: null, $isActive);

    $response['success'] = true;
    $response['data']    = $users;
    $response['meta']    = $pager->meta() + ['stats' => AppUser::stats()];

} elseif ($method === 'POST') {
    Csrf::verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $data = Sanitize::clean($body);

    // Admin-provisioned account creation (Module 00 §3 — no self-registration).
    // sso_subject is a placeholder until the person's first real SSO
    // sign-in overwrites it — matches how sso_callback.php looks accounts
    // up by email as a fallback when sso_subject hasn't been set yet.
    $data['sso_subject'] = 'pending-sso:' . bin2hex(random_bytes(16));

    $errors = AppUser::validate($data, true);
    if ($errors) {
        $response['errors']  = $errors;
        $response['message'] = 'Validation failed';
        echo json_encode($response);
        exit;
    }

    try {
        $id = AppUser::create($data);
        AuditLog::record('CREATE', 'users', $id, null, ['email' => $data['email'], 'role' => $data['role']], "User {$data['display_name']} provisioned");
        $response['success'] = true;
        $response['data']    = ['id' => $id];
        $response['message'] = 'User created';
    } catch (\Throwable $e) {
        error_log('AppUser::create failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to create user';
    }
} else {
    http_response_code(405);
    $response['message'] = 'Method not allowed';
}

echo json_encode($response);
