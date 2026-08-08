<?php

declare(strict_types=1);

namespace App\Mail;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Thin PHPMailer wrapper. Config comes from the same .env vars config.php
 * already requires (MAIL_HOST/PORT/USER/PASS/FROM/FROM_NAME) — see
 * .env.example under "Mail".
 */
class Mailer
{
    private static function build(): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host        = $_ENV['MAIL_HOST'];
        $mail->SMTPAuth    = true;
        $mail->Username    = $_ENV['MAIL_USER'];
        $mail->Password    = $_ENV['MAIL_PASS'];
        $mail->SMTPSecure  = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port        = (int) ($_ENV['MAIL_PORT'] ?? 587);
        $mail->SMTPOptions = [
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false],
        ];
        $mail->setFrom($_ENV['MAIL_FROM'], $_ENV['MAIL_FROM_NAME'] ?? 'NAU Key Management System');
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        return $mail;
    }

    /**
     * Send a single email. Returns true on success, false on failure —
     * never throws, so callers (Notification queue processor) can treat
     * this as a plain success/fail signal without their own try/catch.
     */
    public static function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody = ''
    ): bool {
        try {
            $mail = self::build();
            $mail->addAddress($toEmail, $toName);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody ?: strip_tags($htmlBody);
            $mail->send();
            return true;
        } catch (PHPMailerException $e) {
            error_log('Mailer error for ' . $toEmail . ': ' . $e->getMessage());
            return false;
        } catch (\Throwable $e) {
            // Anything else (missing MAIL_* env vars, DNS failure, etc.)
            // should degrade to "failed to send", not a fatal 500 for
            // whatever cron or endpoint is trying to send mail.
            error_log('Mailer unexpected error for ' . $toEmail . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Send the same email to multiple recipients individually (one SMTP
     * send per recipient, not BCC) so each person's own {{approver_name}}
     * -style personalization in body_html is only ever seen by them.
     */
    public static function sendBulk(array $recipients, string $subject, string $htmlBody): int
    {
        $sent = 0;
        foreach ($recipients as $r) {
            if (self::send($r['email'], $r['name'] ?? $r['email'], $subject, $htmlBody)) {
                $sent++;
            }
        }
        return $sent;
    }
}
