<?php

declare(strict_types=1);

require_once __DIR__ . '/app/Config/config.php';

use App\Helpers\Auth;

if (!Auth::isLoggedIn()) {
    header('Location: ' . APP_URL . '/login.php');
    exit;
}

header('Location: ' . APP_URL . '/pages/dashboard.php');
exit;
