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
    public static function queue(string $to, string $subject, string $bodyHtml, string $toName = '', ?string $relatedType = null, ?int $relatedId = null, ?string $sendAfter = null, ?string $listUnsubscribe = null, ?string $replyTo = null, string $replyToName = ''): int
    {
        $row = [
            'to_email' => $to,
            'to_name' => $toName,
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'body_text' => self::htmlToText($bodyHtml),
            'status' => 'queued',
            'send_after' => $sendAfter ?? date('Y-m-d H:i:s'),
            'related_type' => $relatedType,
            'related_id' => $relatedId,
        ];
        // Optional columns (list_unsubscribe: migration 007, reply_to_*: 008).
        // Try richest insert first, degrade gracefully pre-migration so mail
        // is never lost because a column is missing.
        $extra = [];
        if ($listUnsubscribe !== null) $extra['list_unsubscribe'] = $listUnsubscribe;
        if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $extra['reply_to_email'] = $replyTo;
            $extra['reply_to_name'] = $replyToName;
        }
        while ($extra) {
            try { return DB::insert('email_queue', $row + $extra); }
            catch (\Throwable $e) { array_pop($extra); }
        }
        return DB::insert('email_queue', $row);
    }

    public static function template(string $slug, array $vars): array
    {
        $tpl = null;
        try { $tpl = DB::one('SELECT * FROM email_templates WHERE slug=?', [$slug]); } catch (\Throwable $e) {}
        $subject = $tpl['subject'] ?? ($vars['subject'] ?? 'StampGrowth');
        $body = $tpl['body_html'] ?? ($vars['body'] ?? '');
        foreach ($vars as $k => $v) {
            $subject = str_replace('{{' . $k . '}}', (string)$v, $subject);
            $body = str_replace('{{' . $k . '}}', (string)$v, $body);
        }
        $subject = str_replace('LoyaltyStamp', 'StampGrowth', $subject);
        $body = str_replace('LoyaltyStamp', 'StampGrowth', $body);
        return [$subject, self::wrap($body)];
    }

    public static function wrap(string $inner): string
    {
        $app = e(Env::get('APP_NAME', 'StampGrowth'));
        return "<!doctype html><html><body style=\"font-family:Arial,sans-serif;background:#f6f6f8;padding:24px\">"
            . "<div style=\"max-width:560px;margin:auto;background:#fff;border-radius:16px;padding:28px\">"
            . "<h2 style=\"color:#6d28d9;margin-top:0\">$app</h2>$inner"
            . "<hr style=\"border:none;border-top:1px solid #eee;margin:24px 0\">"
            . "<p style=\"color:#888;font-size:12px\">Sent by $app. If you did not expect this email, you can ignore it.</p>"
            . "</div></body></html>";
    }


    public static function htmlToText(string $html): string
    {
        $text = preg_replace('/<a[^>]+href="([^"]+)"[^>]*>(.*?)<\/a>/is', '$2 ($1)', $html);
        $text = preg_replace('/<(br|\/p|\/div|\/h[1-6]|\/li)[^>]*>/i', "\n", (string)$text);
        $text = html_entity_decode(strip_tags((string)$text), ENT_QUOTES, 'UTF-8');
        return trim((string)preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Aligned sender: From must be on the SMTP-authenticated domain or
     * SPF/DKIM alignment fails and Gmail spams/rejects it. Current SMTP
     * mailbox is hello@rasasnap.com, so From is that address (display name
     * StampGrowth) until MAIL_USERNAME moves to a stampgrowth.com mailbox,
     * at which point a matching MAIL_FROM_ADDRESS is honoured automatically.
     */
    public static function sender(): array
    {
        $user = trim((string)Env::get('MAIL_USERNAME', ''));
        $from = trim((string)Env::get('MAIL_FROM_ADDRESS', ''));
        $domain = static fn(string $e): string => strtolower(substr(strrchr($e, '@') ?: '', 1));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)
            || (filter_var($user, FILTER_VALIDATE_EMAIL) && $domain($from) !== $domain($user))) {
            $from = filter_var($user, FILTER_VALIDATE_EMAIL) ? $user : 'hello@rasasnap.com';
        }
        $name = trim((string)Env::get('MAIL_FROM_NAME', 'StampGrowth')) ?: 'StampGrowth';
        return [$from, $name];
    }

    /** Queue then attempt immediate delivery (OTP/reset must not wait for cron). */
    public static function queueAndSend(string $to, string $subject, string $bodyHtml, string $toName = '', ?string $relatedType = null): int
    {
        $id = self::queue($to, $subject, $bodyHtml, $toName, $relatedType);
        try {
            $row = DB::one('SELECT * FROM email_queue WHERE id=?', [$id]);
            if ($row) self::sendRow($row);
        } catch (\Throwable $e) { /* cron will retry */ }
        return $id;
    }

    /** Send one queued row. Returns true on success. */
    public static function sendRow(array $row): bool
    {
        [$from, $fromName] = self::sender();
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
                $mail->Sender = $from; // envelope sender = aligned domain
                if (!empty($row['reply_to_email']) && filter_var($row['reply_to_email'], FILTER_VALIDATE_EMAIL)) {
                    $mail->addReplyTo($row['reply_to_email'], $row['reply_to_name'] ?? '');
                }
                $mail->addAddress($row['to_email'], $row['to_name'] ?? '');
                $mail->isHTML(true);
                $mail->Subject = $row['subject'];
                if (!empty($row['list_unsubscribe']) && in_array($row['related_type'] ?? '', ['campaign', 'winback'], true)) {
                    $mail->addCustomHeader('List-Unsubscribe', $row['list_unsubscribe']);
                    $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                }
                $mail->Body = $row['body_html'];
                $mail->AltBody = $row['body_text'] ?? strip_tags($row['body_html']);
                $mail->send();
            } else {
                $boundary = 'sg_' . bin2hex(random_bytes(12));
                $text = $row['body_text'] ?? self::htmlToText($row['body_html']);
                $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$text\r\n"
                    . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n" . $row['body_html'] . "\r\n--$boundary--";
                $headers = "MIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\nFrom: $fromName <$from>\r\n";
                if (!empty($row['reply_to_email']) && filter_var($row['reply_to_email'], FILTER_VALIDATE_EMAIL)) {
                    $headers .= 'Reply-To: ' . trim(($row['reply_to_name'] ?? '') . ' <' . $row['reply_to_email'] . '>') . "\r\n";
                }
                if (!empty($row['list_unsubscribe']) && in_array($row['related_type'] ?? '', ['campaign', 'winback'], true)) {
                    $headers .= 'List-Unsubscribe: ' . $row['list_unsubscribe'] . "\r\n"
                        . "List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n";
                }
                if (!@mail($row['to_email'], $row['subject'], $body, $headers, '-f' . $from)) {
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
