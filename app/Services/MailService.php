<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Email via queue. queue() is used everywhere; cron drains the queue.
 * Sending uses PHPMailer when installed, otherwise PHP mail().
 */
class MailService
{
    public static function queue(string $to, string $subject, string $bodyHtml, string $toName = '', ?string $relatedType = null, ?int $relatedId = null, ?string $sendAfter = null, ?string $listUnsubscribe = null): int
    {
        $row = [
            'to_email' => $to,
            'to_name' => $toName,
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'body_text' => trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $bodyHtml)))),
            'status' => 'queued',
            'send_after' => $sendAfter ?? date('Y-m-d H:i:s'),
            'related_type' => $relatedType,
            'related_id' => $relatedId,
        ];
        if ($listUnsubscribe !== null) {
            try {
                return DB::insert('email_queue', $row + ['list_unsubscribe' => $listUnsubscribe]);
            } catch (\Throwable $e) { /* pre-migration 007 column */ }
        }
        return DB::insert('email_queue', $row);
    }

    public static function template(string $slug, array $vars): array
    {
        $tpl = null;
        try { $tpl = DB::one('SELECT * FROM email_templates WHERE slug=?', [$slug]); } catch (\Throwable $e) {}
        $subject = $tpl['subject'] ?? ($vars['subject'] ?? 'LoyaltyStamp');
        $body = $tpl['body_html'] ?? ($vars['body'] ?? '');
        foreach ($vars as $k => $v) {
            $subject = str_replace('{{' . $k . '}}', (string)$v, $subject);
            $body = str_replace('{{' . $k . '}}', (string)$v, $body);
        }
        return [$subject, self::wrap($body)];
    }

    public static function wrap(string $inner): string
    {
        $app = e(Env::get('APP_NAME', 'LoyaltyStamp'));
        return "<!doctype html><html><body style=\"font-family:Arial,sans-serif;background:#f6f6f8;padding:24px\">"
            . "<div style=\"max-width:560px;margin:auto;background:#fff;border-radius:16px;padding:28px\">"
            . "<h2 style=\"color:#6d28d9;margin-top:0\">$app</h2>$inner"
            . "<hr style=\"border:none;border-top:1px solid #eee;margin:24px 0\">"
            . "<p style=\"color:#888;font-size:12px\">Sent by $app. If you did not expect this email, you can ignore it.</p>"
            . "</div></body></html>";
    }

    /** Send one queued row. Returns true on success. */
    public static function sendRow(array $row): bool
    {
        $from = Env::get('MAIL_FROM_ADDRESS', 'no-reply@loyaltystamp.test');
        $fromName = Env::get('MAIL_FROM_NAME', 'LoyaltyStamp');
        try {
            if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                if (Env::get('MAIL_HOST')) {
                    $mail->isSMTP();
                    $mail->Host = Env::get('MAIL_HOST');
                    $mail->Port = (int)Env::get('MAIL_PORT', 587);
                    $mail->SMTPAuth = (bool)Env::get('MAIL_USERNAME');
                    $mail->Username = Env::get('MAIL_USERNAME', '');
                    $mail->Password = Env::get('MAIL_PASSWORD', '');
                    $enc = Env::get('MAIL_ENCRYPTION', 'tls');
                    if ($enc) $mail->SMTPSecure = $enc;
                }
                $mail->setFrom($from, $fromName);
                $mail->addAddress($row['to_email'], $row['to_name'] ?? '');
                $mail->isHTML(true);
                $mail->Subject = $row['subject'];
                if (!empty($row['list_unsubscribe'])) {
                    $mail->addCustomHeader('List-Unsubscribe', $row['list_unsubscribe']);
                    $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                }
                $mail->Body = $row['body_html'];
                $mail->AltBody = $row['body_text'] ?? strip_tags($row['body_html']);
                $mail->send();
            } else {
                $headers = "MIME-Version: 1.0\r\nContent-type: text/html; charset=UTF-8\r\nFrom: $fromName <$from>\r\n";
                if (!empty($row['list_unsubscribe'])) {
                    $headers .= 'List-Unsubscribe: ' . $row['list_unsubscribe'] . "\r\n"
                        . "List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n";
                }
                if (!@mail($row['to_email'], $row['subject'], $row['body_html'], $headers)) {
                    throw new \RuntimeException('mail() returned false (no local MTA / SMTP not configured)');
                }
            }
            DB::update('email_queue', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'), 'attempts' => (int)$row['attempts'] + 1], 'id=?', [(int)$row['id']]);
            return true;
        } catch (\Throwable $e) {
            $attempts = (int)$row['attempts'] + 1;
            DB::update('email_queue', [
                'status' => $attempts >= 5 ? 'failed' : 'queued',
                'attempts' => $attempts,
                'last_error' => substr($e->getMessage(), 0, 500),
                'send_after' => date('Y-m-d H:i:s', time() + min(3600, 60 * (2 ** $attempts))),
            ], 'id=?', [(int)$row['id']]);
            return false;
        }
    }

    /** Drain up to $limit due emails. Used by cron. */
    public static function processQueue(int $limit = 100): array
    {
        $rows = DB::all("SELECT * FROM email_queue WHERE status='queued' AND send_after<=NOW() ORDER BY id LIMIT " . (int)$limit);
        $sent = 0;
        foreach ($rows as $row) if (self::sendRow($row)) $sent++;
        return ['processed' => count($rows), 'sent' => $sent];
    }
}
