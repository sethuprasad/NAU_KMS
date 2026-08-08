<?php

declare(strict_types=1);

// Module 05 §5: "System Admin / cron". Three ways in: (1) the real
// crontab entry runs this from the CLI or localhost, unauthenticated by
// necessity; (2) a logged-in System Administrator triggers it manually
// from the Notification History page; (3) an external scheduler calls it
// over HTTP with the shared X-Cron-Token header. Anything else is 401.
$isCliOrLocalhost = PHP_SAPI === 'cli' || ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1';

require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Mail\Mailer;
use App\Models\{NotificationLog, Setting};

if (!$isCliOrLocalhost) {
    Auth::cronGuard();
}

$queued = NotificationLog::getQueued(50);
$sent   = 0;
$failed = 0;

echo date('[Y-m-d H:i:s]') . ' Processing ' . count($queued) . " queued notifications...\n";

foreach ($queued as $notif) {
    // body_html already has {{app_url}} (and every other placeholder)
    // fully resolved by NotificationLog::render() at queue time — nothing
    // left to substitute here.
    $success = Mailer::send(
        $notif['recipient_email'],
        $notif['recipient_email'],
        $notif['subject'],
        $notif['body_html']
    );

    if ($success) {
        NotificationLog::markSent($notif['id']);
        $sent++;
        echo "  [OK] Sent to {$notif['recipient_email']} [{$notif['event_type']}]\n";
    } else {
        NotificationLog::markFailed($notif['id'], 'Mailer::send returned false');
        $failed++;
        echo "  [FAIL] {$notif['recipient_email']} [{$notif['event_type']}]\n";
    }
}

echo date('[Y-m-d H:i:s]') . " Done. Sent: {$sent}, Failed: {$failed}\n";

Setting::touch('cron_reminders_last_run');
