<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;

header('Content-Type: application/json');

if (!Auth::isLoggedIn()) {
    echo json_encode(['authenticated' => false, 'redirect' => APP_URL . '/login.php']);
    exit;
}

// Loading config.php above already refreshed `_last_activity`, which is
// what keeps the session alive — nothing further to do here.
echo json_encode(['authenticated' => true, 'user' => Auth::user()['display_name']]);
