<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, Sanitize};
use App\Models\{Setting, Building, KeyType, AuditLog};

/**
 * Settings endpoint. Module 05 §5: "GET Both (read own-role-relevant
 * subset) / System Admin (full)", "PUT System Admin". Buildings and
 * key_types lookups live in their own api/buildings and api/key-types
 * endpoints (Module 02 §5); this endpoint is plain key/value settings only.
 */
header('Content-Type: application/json');
Auth::apiGuard(['system_admin', 'key_admin']);

$method   = $_SERVER['REQUEST_METHOD'];
$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];

// Settings a Key Admin is allowed to read — operationally relevant values
// surfaced elsewhere in the app (Issue Key defaults, pickup info) but not
// mail credentials, reminder schedule, or sysadmin contact internals.
const KEY_ADMIN_VISIBLE_SETTINGS = ['default_due_days', 'pickup_hours', 'pickup_location', 'app_name', 'app_version'];

if ($method === 'GET') {
    $isSysAdmin = Auth::hasRole(['system_admin']);
    $allSettings = Setting::all();

    if ($isSysAdmin) {
        $response['data'] = [
            'settings'  => $allSettings,
            'buildings' => Building::all(),
            'key_types' => KeyType::all(),
        ];
    } else {
        $response['data'] = [
            'settings' => array_intersect_key($allSettings, array_flip(KEY_ADMIN_VISIBLE_SETTINGS)),
        ];
    }
    $response['success'] = true;
    echo json_encode($response);
    exit;
}

// Everything past this point writes settings — System Admin only (§8).
Auth::apiGuard(['system_admin']);

if ($method === 'POST' || $method === 'PUT') {
    Csrf::verify();
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $data     = Sanitize::clean($body);
    $resource = $data['resource'] ?? 'setting';

    try {
        switch ($resource) {
            case 'setting':
                $key   = (string) ($data['key'] ?? '');
                $value = (string) ($data['value'] ?? '');
                if ($key === '') {
                    throw new \InvalidArgumentException('Setting key is required');
                }

                // Module 05 §7: numeric fields must be positive integers
                // 1-365; email fields must be a valid address.
                $numericKeys = ['default_due_days', 'return_reminder_days_before', 'overdue_reminder_interval_days'];
                $emailKeys   = ['mail_from_address', 'sysadmin_contact_email'];

                if (in_array($key, $numericKeys, true)) {
                    if (!preg_match('/^\d+$/', $value) || (int) $value < 1 || (int) $value > 365) {
                        throw new \InvalidArgumentException(ucwords(str_replace('_', ' ', $key)) . ' must be a whole number between 1 and 365');
                    }
                }
                if (in_array($key, $emailKeys, true) && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    throw new \InvalidArgumentException(ucwords(str_replace('_', ' ', $key)) . ' must be a valid email address');
                }

                Setting::set($key, $value, Auth::user()['id']);
                AuditLog::record('UPDATE', 'settings', null, null, $data, "Setting '{$key}' updated");
                $response['success'] = true;
                $response['message'] = 'Setting saved';
                break;

            default:
                throw new \InvalidArgumentException('Unknown resource');
        }
    } catch (\InvalidArgumentException $e) {
        http_response_code(422);
        $response['errors'][] = $e->getMessage();
        $response['message']  = $e->getMessage();
    } catch (\Throwable $e) {
        error_log('Settings save failed: ' . $e->getMessage());
        http_response_code(500);
        $response['message'] = APP_DEBUG ? $e->getMessage() : 'Failed to save';
    }
    echo json_encode($response);
    exit;
}

http_response_code(405);
$response['message'] = 'Method not allowed';
echo json_encode($response);
