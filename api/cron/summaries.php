<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\Auth;
use App\Models\{Key, KeyAssignment, Room, NotificationLog, AuditLog};

/**
 * Module 05 §5/§6/§9: weekly/monthly summary email queuing. Reuses Module
 * 04's report/stat queries directly (KeyAssignment::stats(), Key::stats(),
 * Room::mostBorrowed()) rather than duplicating logic, per §6.
 *
 * ?type=weekly|monthly selects which summary to send — actual cadence is
 * controlled by the crontab entry (one weekly, one monthly), not by this
 * endpoint guessing the date, which keeps it simple and testable on demand.
 */
header('Content-Type: application/json');
Auth::cronGuard();

$response = ['success' => false, 'data' => null, 'message' => '', 'errors' => []];
$type = strtolower($_GET['type'] ?? '');

if (!in_array($type, ['weekly', 'monthly'], true)) {
    http_response_code(422);
    $response['message'] = 'type must be "weekly" or "monthly"';
    echo json_encode($response);
    exit;
}

try {
    $assignmentStats = KeyAssignment::stats();

    if ($type === 'weekly') {
        $periodStart = date('Y-m-d', strtotime('-7 days'));
        $periodEnd   = date('Y-m-d');
        $dueThisWeek = count(KeyAssignment::dueWithin(7));
        $returnedThisWeek = KeyAssignment::count(['status' => 'returned', 'returned_date_from' => $periodStart, 'returned_date_to' => $periodEnd]);
        $lostThisWeek     = KeyAssignment::count(['status' => 'lost', 'returned_date_from' => $periodStart, 'returned_date_to' => $periodEnd]);

        NotificationLog::queue('weekly_summary', null, [
            'period_start'   => $periodStart,
            'period_end'     => $periodEnd,
            'active_count'   => $assignmentStats['active']  ?? 0,
            'due_this_week'  => $dueThisWeek,
            'overdue_count'  => $assignmentStats['overdue'] ?? 0,
            'returned_count' => $returnedThisWeek,
            'lost_count'     => $lostThisWeek,
        ]);

        AuditLog::record('CRON', 'notifications', null, null, [], 'Weekly summary queued');
        $response['message'] = 'Weekly summary queued';
    } else {
        $keyStats   = Key::stats();
        $monthStart = date('Y-m-01');
        $issuedThisMonth = KeyAssignment::count(['date_from' => $monthStart, 'date_to' => date('Y-m-d')]);
        $mostBorrowed = Room::mostBorrowed(5);
        $mostBorrowedText = $mostBorrowed
            ? implode('; ', array_map(
                static fn (array $r): string => "{$r['room_number']} ({$r['building_name']}) — {$r['assignment_count']}",
                $mostBorrowed
            ))
            : 'No assignment history yet';

        NotificationLog::queue('monthly_summary', null, [
            'period_label'      => date('F Y'),
            'total_keys'        => $keyStats['grand_total']     ?? 0,
            'active_count'      => $assignmentStats['active']   ?? 0,
            'available_keys'    => $keyStats['total_available'] ?? 0,
            'lost_keys'         => $keyStats['total_lost']      ?? 0,
            'issued_this_month' => $issuedThisMonth,
            'most_borrowed_rooms' => $mostBorrowedText,
        ]);

        AuditLog::record('CRON', 'notifications', null, null, [], 'Monthly summary queued');
        $response['message'] = 'Monthly summary queued';
    }

    $response['success'] = true;
} catch (\Throwable $e) {
    error_log('Summaries cron failed: ' . $e->getMessage());
    http_response_code(500);
    $response['message'] = APP_DEBUG ? $e->getMessage() : 'Summaries cron failed';
}

echo json_encode($response);
