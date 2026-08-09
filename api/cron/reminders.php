<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Models\{KeyAssignment, NotificationLog, Setting, AuditLog, AccessPermission};

/**
 * Module 05 §5/§6: daily reminders job.
 *   1. Flip active temporary assignments past due_date to status='overdue'.
 *   2. Queue a Return Reminder for assignments due within the configured
 *      lookahead window (still active) — once per assignment per day.
 *   3. Queue an Overdue Reminder for overdue assignments, at most once per
 *      configured interval (avoid daily spam).
 *
 * Token-protected (or an authenticated System Admin session) — see
 * Auth::cronGuard(). Safe to re-run: every step is idempotent / dedupes
 * against notifications_log, so running it twice in one day sends nothing
 * twice.
 */
header('Content-Type: application/json');
Auth::cronGuard();

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];
$today    = date('Y-m-d');

try {
    // Step 1: flip active -> overdue.
    $flipped = KeyAssignment::flipOverdueAssignments();

    // Step 2: Return Reminders for assignments due within the lookahead window.
    $lookaheadDays = max(1, min(365, (int) (Setting::get('return_reminder_days_before', '3') ?? '3')));
    $dueSoon       = KeyAssignment::dueWithin($lookaheadDays);
    $returnQueued  = 0;
    foreach ($dueSoon as $a) {
        if (NotificationLog::existsSince('return_reminder', $a['id'], $today)) {
            continue; // already reminded today
        }
        NotificationLog::queue('return_reminder', $a['id']);
        $returnQueued++;
    }

    // Step 3: Overdue Reminders, at most once per configured interval.
    $intervalDays  = max(1, min(365, (int) (Setting::get('overdue_reminder_interval_days', '3') ?? '3')));
    $sinceDate     = date('Y-m-d', strtotime("-{$intervalDays} days"));
    $overdue       = KeyAssignment::currentlyOverdue();
    $overdueQueued = 0;
    foreach ($overdue as $a) {
        if (NotificationLog::existsSince('overdue_reminder', $a['id'], $sinceDate)) {
            continue; // reminded within the configured interval already
        }
        NotificationLog::queue('overdue_reminder', $a['id']);
        $overdueQueued++;
    }

    // Step 4 (Access Card Module addition — Requirement 1 §5 "Temporary
    // Access Expiring Soon" / notifications list "Expiring Temporary
    // Access"): remind holders of temporary access ending within the
    // configured lookahead window, at most once per day per permission —
    // same dedupe pattern as Step 2 above.
    $accessLookaheadDays = max(1, min(365, (int) (Setting::get('access_expiring_reminder_days_before', '14') ?? '14')));
    $expiringAccess       = AccessPermission::expiringSoon($accessLookaheadDays);
    $accessRemindersQueued = 0;
    foreach ($expiringAccess as $perm) {
        if (empty($perm['holder_email']) || NotificationLog::existsSince('access_expiring_soon', $perm['id'], $today)) {
            continue; // no email on file, or already reminded today
        }
        NotificationLog::queue('access_expiring_soon', $perm['id'], [
            'holder_email' => $perm['holder_email'],
            'holder_name'  => $perm['holder_name'],
            'building'     => $perm['building_name'] ?? '',
            'room'         => $perm['room_number'] ?? $perm['area_description'] ?? '',
            'end_date'     => $perm['end_date'] ?? '',
        ]);
        $accessRemindersQueued++;
    }

    // Step 5: flip any access permission whose end_date has already
    // passed to 'expired' — mirrors Step 1's flip for key assignments.
    $accessFlipped = AccessPermission::flipExpired();

    AuditLog::record(
        'CRON',
        'notifications',
        null,
        null,
        ['flipped' => $flipped, 'return_reminders' => $returnQueued, 'overdue_reminders' => $overdueQueued, 'access_reminders' => $accessRemindersQueued, 'access_flipped_expired' => $accessFlipped],
        "Reminders cron: {$flipped} flipped to overdue, {$returnQueued} return reminder(s) queued, {$overdueQueued} overdue reminder(s) queued, {$accessRemindersQueued} access-expiring reminder(s) queued, {$accessFlipped} access permission(s) flipped to expired"
    );
    Setting::touch('cron_reminders_last_run');

    $response['success'] = true;
    $response['data']    = [
        'flipped_to_overdue'        => $flipped,
        'return_reminders_queued'   => $returnQueued,
        'overdue_reminders_queued'  => $overdueQueued,
        'access_reminders_queued'   => $accessRemindersQueued,
        'access_flipped_expired'    => $accessFlipped,
    ];
    $response['message'] = 'Reminders processed';
} catch (\Throwable $e) {
    error_log('Reminders cron failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Reminders cron failed';
}

echo json_encode($response);
