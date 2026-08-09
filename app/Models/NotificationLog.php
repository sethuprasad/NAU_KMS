<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\DB;

/**
 * Notification queue, repointed at the new simplified assignment-based
 * triggers (Module 00 §2 "Retained": pickup/issued, return/overdue
 * reminders, lost key, summaries — no more approval-workflow events).
 * Per project architecture, all reads/writes go through App\Database\DB.
 *
 * Never throws: a notification failure must not make an otherwise-
 * successful action (issue a key, process a return…) look like it failed
 * to the person who just did it — same reasoning as AuditLog::record().
 */
class NotificationLog
{
    public static function queue(string $eventType, ?string $referenceId, array $extraData = []): void
    {
        try {
            $notifications = self::buildNotifications($eventType, $referenceId, $extraData);
        } catch (\Throwable $e) {
            error_log("NotificationLog::queue() failed to build [{$eventType}]: " . $e->getMessage());
            return;
        }

        foreach ($notifications as $n) {
            try {
                DB::execute(
                    'INSERT INTO notifications_log (id, event_type, recipient_email, subject, body_html, reference_id, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [DB::uuid(), $eventType, $n['recipient_email'], $n['subject'], $n['body_html'], $referenceId, 'queued']
                );
            } catch (\Throwable $e) {
                error_log("NotificationLog::queue() insert failed [{$eventType} -> {$n['recipient_email']}]: " . $e->getMessage());
            }
        }
    }

    private static function buildNotifications(string $eventType, ?string $referenceId, array $extraData): array
    {
        $notifications = [];

        switch ($eventType) {
            case 'key_ready_for_pickup':
                // Staff pre-stages a key for pickup rather than same-visit
                // issuance — no assignment exists yet, so the caller passes
                // holder + key details directly via $extraData.
                if (empty($extraData['holder_email'])) {
                    break;
                }
                $notifications[] = self::make(
                    $extraData['holder_email'],
                    "Key Ready for Pickup — {$extraData['key_number']} — NAU KMS",
                    self::render('key_ready_for_pickup', [
                        'holder_name'     => $extraData['holder_name']     ?? '',
                        'key_number'      => $extraData['key_number']      ?? '',
                        'pickup_location' => $extraData['pickup_location'] ?? '',
                        'pickup_hours'    => $extraData['pickup_hours']    ?? '',
                        'expires_on'      => $extraData['expires_on']      ?? '',
                        'contact_name'    => $extraData['contact_name']    ?? '',
                        'contact_email'   => $extraData['contact_email']   ?? '',
                    ])
                );
                break;

            case 'key_issued':
                $assignment = $referenceId ? KeyAssignment::findById($referenceId) : null;
                if (!$assignment || empty($assignment['holder_email'])) {
                    break;
                }
                $notifications[] = self::make(
                    $assignment['holder_email'],
                    "Key Issued — {$assignment['key_number']} — NAU KMS",
                    self::render('key_issued', [
                        'holder_name'   => $assignment['holder_name'],
                        'key_number'    => $assignment['key_number'],
                        'condition_out' => $assignment['condition_out'] ?? 'good',
                        'due_date'      => $assignment['due_date'] ?: 'No due date (permanent assignment)',
                        'issued_by'     => $assignment['issued_by_name'] ?? '',
                    ])
                );
                break;

            case 'key_returned':
                $assignment = $referenceId ? KeyAssignment::findById($referenceId) : null;
                if (!$assignment || empty($assignment['holder_email'])) {
                    break;
                }
                $notifications[] = self::make(
                    $assignment['holder_email'],
                    "Key Return Confirmed — {$assignment['key_number']} — NAU KMS",
                    self::render('key_returned', [
                        'holder_name'  => $assignment['holder_name'],
                        'key_number'   => $assignment['key_number'],
                        'condition_in' => $assignment['condition_in'] ?? 'good',
                        'received_by' => $assignment['received_by_name'] ?? '',
                    ])
                );
                break;

            case 'key_renewed':
                $assignment = $referenceId ? KeyAssignment::findById($referenceId) : null;
                if (!$assignment || empty($assignment['holder_email'])) {
                    break;
                }
                $notifications[] = self::make(
                    $assignment['holder_email'],
                    "Key Renewed — {$assignment['key_number']} — NAU KMS",
                    self::render('key_renewed', [
                        'holder_name' => $assignment['holder_name'],
                        'key_number'  => $assignment['key_number'],
                        'due_date'    => $assignment['due_date'] ?? '',
                    ])
                );
                break;

            case 'key_lost':
                $assignment = $referenceId ? KeyAssignment::findById($referenceId) : null;
                if (!$assignment) {
                    break;
                }
                foreach (self::getKeyAdmins() as $admin) {
                    $notifications[] = self::make(
                        $admin['email'],
                        "Lost Key Reported — {$assignment['key_number']} — NAU KMS",
                        self::render('key_lost', [
                            'admin_name'  => $admin['display_name'],
                            'key_number'  => $assignment['key_number'],
                            'holder_name' => $assignment['holder_name'] ?? '',
                            'notes'       => $extraData['notes'] ?? '',
                        ])
                    );
                }
                break;

            case 'overdue_reminder':
                $assignment = $referenceId ? KeyAssignment::findById($referenceId) : null;
                if (!$assignment || empty($assignment['holder_email'])) {
                    break;
                }
                $notifications[] = self::make(
                    $assignment['holder_email'],
                    "Overdue Key Return — {$assignment['key_number']} — NAU KMS",
                    self::render('overdue_reminder', [
                        'holder_name'  => $assignment['holder_name'],
                        'key_number'   => $assignment['key_number'],
                        'due_date'     => $assignment['due_date'] ?? '',
                        'days_overdue' => $assignment['days_overdue'] ?? '',
                    ])
                );
                break;

            case 'return_reminder':
                $assignment = $referenceId ? KeyAssignment::findById($referenceId) : null;
                if (!$assignment || empty($assignment['holder_email'])) {
                    break;
                }
                $notifications[] = self::make(
                    $assignment['holder_email'],
                    "Reminder: Key Due Soon — {$assignment['key_number']} — NAU KMS",
                    self::render('return_reminder', [
                        'holder_name' => $assignment['holder_name'],
                        'key_number'  => $assignment['key_number'],
                        'due_date'    => $assignment['due_date'] ?? '',
                    ])
                );
                break;

            // ── Access Card Module / Public Request Portal workflow events
            //    (Requirement 1 §"Notifications" / Requirement 3). $referenceId
            //    is a requests.id for every case below — never a key_assignments.id.
            case 'request_submitted':
                $request = $referenceId ? Request::findById($referenceId) : null;
                if (!$request) {
                    break;
                }
                $notifications[] = self::make(
                    $request['requester_email'],
                    "Request Received — {$request['request_number']} — NAU KMS",
                    self::render('request_submitted', [
                        'requester_name'  => $request['requester_name'],
                        'request_number'  => $request['request_number'],
                        'request_type'    => ucfirst($request['request_type']),
                        'status_url'      => (defined('APP_URL') ? APP_URL : '') . '/portal/status.php',
                    ])
                );
                break;

            case 'supervisor_approval_needed':
                $request = $referenceId ? Request::findById($referenceId) : null;
                if (!$request) {
                    break;
                }
                $baseUrl = (defined('APP_URL') ? APP_URL : '');
                $notifications[] = self::make(
                    $request['supervisor_email'],
                    "Approval Needed — {$request['request_number']} — NAU KMS",
                    self::render('supervisor_approval_needed', [
                        'supervisor_name' => $request['supervisor_name'],
                        'requester_name'  => $request['requester_name'],
                        'request_number'  => $request['request_number'],
                        'request_type'    => ucfirst($request['request_type']),
                        'reason'          => $request['reason'] ?? '',
                        'approve_url'     => $baseUrl . '/portal/action.php?token=' . ($extraData['token'] ?? ''),
                    ])
                );
                // Requester is CC'd per Requirement 3 Step 2.
                $notifications[] = self::make(
                    $request['requester_email'],
                    "Sent to Your Supervisor for Approval — {$request['request_number']} — NAU KMS",
                    self::render('request_submitted', [
                        'requester_name'  => $request['requester_name'],
                        'request_number'  => $request['request_number'],
                        'request_type'    => ucfirst($request['request_type']),
                        'status_url'      => $baseUrl . '/portal/status.php',
                    ])
                );
                break;

            case 'admin_approval_needed':
                $request = $referenceId ? Request::findById($referenceId) : null;
                if (!$request) {
                    break;
                }
                foreach (self::getKeyAdmins() as $admin) {
                    $notifications[] = self::make(
                        $admin['email'],
                        "Admin Review Needed — {$request['request_number']} — NAU KMS",
                        self::render('admin_approval_needed', [
                            'admin_name'     => $admin['display_name'],
                            'requester_name' => $request['requester_name'],
                            'request_number' => $request['request_number'],
                            'request_type'   => ucfirst($request['request_type']),
                            'urgency'        => ucfirst($request['urgency']),
                        ])
                    );
                }
                break;

            case 'request_more_info':
                $request = $referenceId ? Request::findById($referenceId) : null;
                if (!$request) {
                    break;
                }
                $notifications[] = self::make(
                    $request['requester_email'],
                    "More Information Needed — {$request['request_number']} — NAU KMS",
                    self::render('request_more_info', [
                        'requester_name' => $request['requester_name'],
                        'request_number' => $request['request_number'],
                        'comments'       => $extraData['comments'] ?? '',
                    ])
                );
                break;

            case 'request_rejected':
                $request = $referenceId ? Request::findById($referenceId) : null;
                if (!$request) {
                    break;
                }
                $notifications[] = self::make(
                    $request['requester_email'],
                    "Request Not Approved — {$request['request_number']} — NAU KMS",
                    self::render('request_rejected', [
                        'requester_name' => $request['requester_name'],
                        'request_number' => $request['request_number'],
                        'comments'       => $extraData['comments'] ?? '',
                    ])
                );
                break;

            case 'request_approved':
                $request = $referenceId ? Request::findById($referenceId) : null;
                if (!$request) {
                    break;
                }
                $notifications[] = self::make(
                    $request['requester_email'],
                    "Request Approved — {$request['request_number']} — NAU KMS",
                    self::render('request_approved', [
                        'requester_name'   => $request['requester_name'],
                        'request_number'   => $request['request_number'],
                        'pickup_location'  => $extraData['pickup_location']  ?? 'Facilities & Operations Front Desk',
                        'business_hours'   => $extraData['business_hours']   ?? 'Mon–Fri, 8:00 AM – 5:00 PM',
                        'contact_person'   => $extraData['contact_person']   ?? '',
                        'pickup_instructions' => $extraData['pickup_instructions'] ?? 'Bring a valid photo ID.',
                    ])
                );
                break;

            case 'access_expiring_soon':
                if (empty($extraData['holder_email'])) {
                    break;
                }
                $notifications[] = self::make(
                    $extraData['holder_email'],
                    "Access Expiring Soon — NAU KMS",
                    self::render('access_expiring_soon', [
                        'holder_name'  => $extraData['holder_name']  ?? '',
                        'building'     => $extraData['building']     ?? '',
                        'room'         => $extraData['room']         ?? '',
                        'end_date'     => $extraData['end_date']     ?? '',
                    ])
                );
                break;

            case 'daily_summary':
                foreach (self::getKeyAdmins() as $admin) {
                    $notifications[] = self::make(
                        $admin['email'],
                        'Daily Key Management Summary — NAU KMS',
                        self::render('daily_summary', array_merge(['admin_name' => $admin['display_name']], $extraData))
                    );
                }
                break;

            case 'weekly_summary':
                foreach (self::getKeyAdmins() as $admin) {
                    $notifications[] = self::make(
                        $admin['email'],
                        'Weekly Key Management Summary — NAU KMS',
                        self::render('weekly_summary', array_merge(['admin_name' => $admin['display_name']], $extraData))
                    );
                }
                break;

            case 'monthly_summary':
                foreach (self::getKeyAdmins() as $admin) {
                    $notifications[] = self::make(
                        $admin['email'],
                        'Monthly Key Management Summary — NAU KMS',
                        self::render('monthly_summary', array_merge(['admin_name' => $admin['display_name']], $extraData))
                    );
                }
                break;
        }

        return $notifications;
    }

    private static function make(string $email, string $subject, string $html): array
    {
        return ['recipient_email' => $email, 'subject' => $subject, 'body_html' => $html];
    }

    private static function getKeyAdmins(): array
    {
        return DB::fetchAll(
            "SELECT display_name, email FROM app_users WHERE role IN ('key_admin', 'system_admin') AND is_active = true"
        );
    }

    /** Render an HTML email template with {{variable}} substitution. */
    public static function render(string $template, array $vars = []): string
    {
        $path = __DIR__ . '/../Mail/templates/' . $template . '.html';
        if (!file_exists($path)) {
            return '<p>Notification template not found: ' . htmlspecialchars($template) . '</p>';
        }
        $html = file_get_contents($path);
        $vars['app_url'] = $vars['app_url'] ?? (defined('APP_URL') ? APP_URL : '');

        foreach ($vars as $key => $value) {
            if (is_scalar($value)) {
                $html = str_replace('{{' . $key . '}}', htmlspecialchars((string) $value), $html);
            }
        }
        $html = preg_replace('/\{\{[^}]+\}\}/', '', $html);
        return $html;
    }

    // ── Queue processing (api/notifications/process_queue.php) ─────────

    public static function getQueued(int $limit = 50): array
    {
        return DB::fetchAll(
            "SELECT * FROM notifications_log WHERE status = 'queued' AND attempts < 3 ORDER BY created_at ASC LIMIT ?",
            [$limit]
        );
    }

    public static function markSent(string $id): void
    {
        DB::execute("UPDATE notifications_log SET status = 'sent', sent_at = NOW(), attempts = attempts + 1 WHERE id = ?", [$id]);
    }

    public static function markFailed(string $id, string $error): void
    {
        DB::execute(
            "UPDATE notifications_log SET attempts = attempts + 1, status = CASE WHEN attempts + 1 >= 3 THEN 'failed' ELSE 'queued' END WHERE id = ?",
            [$id]
        );
        error_log("Notification {$id} failed: {$error}");
    }

    public static function all(int $limit = 25, int $offset = 0, string $status = ''): array
    {
        $where  = $status !== '' ? 'WHERE status = ?' : '';
        $params = $status !== '' ? [$status] : [];
        $params[] = $limit;
        $params[] = $offset;
        return DB::fetchAll("SELECT * FROM notifications_log {$where} ORDER BY created_at DESC LIMIT ? OFFSET ?", $params);
    }

    public static function count(string $status = ''): int
    {
        $where  = $status !== '' ? 'WHERE status = ?' : '';
        $params = $status !== '' ? [$status] : [];
        $row = DB::fetchOne("SELECT COUNT(*) AS n FROM notifications_log {$where}", $params);
        return (int) ($row['n'] ?? 0);
    }

    /**
     * True if a notification of this event type for this reference_id was
     * already queued on or after $sinceDate (Y-m-d). Used by the reminders
     * cron to avoid double-queueing the same reminder (§6: return reminders
     * shouldn't repeat the same day; overdue reminders repeat at most once
     * per configured interval).
     */
    public static function existsSince(string $eventType, string $referenceId, string $sinceDate): bool
    {
        $row = DB::fetchOne(
            'SELECT 1 AS x FROM notifications_log
             WHERE event_type = ? AND reference_id = ? AND created_at >= ?::date
             LIMIT 1',
            [$eventType, $referenceId, $sinceDate]
        );
        return $row !== null;
    }
}
