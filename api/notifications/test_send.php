<?php

declare(strict_types=1);
require_once __DIR__ . '/../../app/Config/config.php';

use App\Helpers\{Auth, Csrf, RateLimit};
use App\Mail\Mailer;
use App\Models\{NotificationLog, AuditLog};

header('Content-Type: application/json');
Auth::apiGuard(['system_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

Csrf::verify();
RateLimit::check('test_email', 5, 60); // Max 5 test sends per minute — this hits real SMTP

$me = Auth::user();

$html = NotificationLog::render('daily_summary', [
    'admin_name'    => $me['display_name'],
    'active_count'  => '—',
    'overdue_count' => '—',
    'issued_today'  => '—',
]);

$sent = Mailer::send($me['email'], $me['display_name'], 'NAU KMS — Test Email', $html);

AuditLog::record('CREATE', 'settings', null, null, ['recipient' => $me['email']], 'Test email ' . ($sent ? 'sent' : 'failed') . ' to ' . $me['email']);

if ($sent) {
    echo json_encode(['success' => true, 'data' => null, 'message' => 'Test email sent to ' . $me['email'], 'errors' => []]);
} else {
    http_response_code(502);
    echo json_encode(['success' => false, 'data' => null, 'message' => 'SMTP send failed — check MAIL_* settings in .env', 'errors' => []]);
}
