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
        return self::queueAndSendResult($to, $subject, $bodyHtml, $toName, $relatedType)['id'];
    }

    /**
     * Same as queueAndSend(), but the caller learns whether the mail server
     * actually accepted the message. Build 20261217d: the OTP page used to
     * flash "we sent your code" even when delivery had failed outright,
     * because the old helper swallowed the result. Urgent mail (OTP, reset)
     * gets one immediate second attempt, since the 5-minute cron plus
     * backoff could otherwise deliver a code after it had expired.
     * Returns ['id'=>int,'sent'=>bool,'error'=>?string] — error is the
     * transport message for logs/admin, never for showing to customers.
     */
    public static function queueAndSendResult(string $to, string $subject, string $bodyHtml, string $toName = '', ?string $relatedType = null): array
    {
        $id = self::queue($to, $subject, $bodyHtml, $toName, $relatedType);
        $urgent = in_array($relatedType, ['otp', 'password_reset'], true);
        $sent = false;
        $error = null;
        for ($try = 0; $try < ($urgent ? 2 : 1) && !$sent; $try++) {
            if ($try > 0) usleep(1000000);
            try {
                $row = DB::one('SELECT * FROM email_queue WHERE id=?', [$id]);
                if (!$row) break;
                $sent = self::sendRow($row);
                if (!$sent) {
                    $after = DB::one('SELECT last_error FROM email_queue WHERE id=?', [$id]);
                    $error = $after['last_error'] ?? 'delivery failed';
                }
            } catch (\Throwable $e) {
                $error = substr($e->getMessage(), 0, 300);
            }
        }
        if (!$sent) {
            // Type and queue id only — never the code, token or body.
            error_log('StampGrowth mail not accepted: queue #' . $id . ' type=' . ($relatedType ?? 'mail') . ' error=' . ($error ?? 'unknown'));
        }
        return ['id' => $id, 'sent' => $sent, 'error' => $sent ? null : $error];
    }

    /** Send one queued row. Returns true on success. */
    public static function sendRow(array $row): bool
    {
        [$from, $fromName] = self::sender();
        $fallbackNote = null;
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
            } elseif (Env::get('MAIL_HOST')) {
                // No PHPMailer on this host: vendor/ was never shipped in any
                // deploy zip, so until 20261217d this branch didn't exist and
                // every email silently fell through to mail() below, ignoring
                // MAIL_HOST/USERNAME/PASSWORD entirely. mail() sends unsigned
                // from the web server, whose IP isn't in rasasnap.com's SPF
                // (Titan only) and which Titan's DKIM doesn't sign — that's
                // why OTPs landed in Spam one day, the inbox the next, and
                // sometimes nowhere the customer could find. Authenticated
                // SMTP to Titan fixes SPF and DKIM alignment for real.
                try {
                    self::smtpSend($row, $from, $fromName);
                } catch (\Throwable $smtpError) {
                    // The Titan credentials in .env have never actually been
                    // exercised, so a wrong password or a blocked port must
                    // not take all email down with it. Fall back to mail()
                    // for this attempt, but keep the SMTP reason in
                    // last_error so the queue shows what really happened.
                    $fallbackNote = substr('SMTP failed, mail() fallback used: ' . $smtpError->getMessage(), 0, 500);
                    error_log('StampGrowth ' . $fallbackNote);
                    self::phpMailSend($row, $from, $fromName);
                }
            } else {
                self::phpMailSend($row, $from, $fromName);
            }
            DB::update('email_queue', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'), 'attempts' => (int)$row['attempts'] + 1, 'last_error' => $fallbackNote], 'id=?', [(int)$row['id']]);
            return true;
        } catch (\Throwable $e) {
            $attempts = (int)$row['attempts'] + 1;
            DB::update('email_queue', [
                'status' => $attempts >= 5 ? 'failed' : 'queued',
                'attempts' => $attempts,
                'last_error' => substr($e->getMessage(), 0, 500),
                // OTP/reset mail is useless after it expires, so it becomes
                // due again in a minute; ordinary mail backs off gently.
                'send_after' => date('Y-m-d H:i:s', time() + (in_array($row['related_type'] ?? '', ['otp', 'password_reset'], true)
                    ? 60
                    : min(3600, 60 * (2 ** $attempts)))),
            ], 'id=?', [(int)$row['id']]);
            return false;
        }
    }

    /** Drain up to $limit due emails. Used by cron. */
    public static function processQueue(int $limit = 100): array
    {
        $rows = DB::all("SELECT * FROM email_queue WHERE status='queued' AND send_after<=NOW() ORDER BY (related_type IN ('otp','password_reset')) DESC, id LIMIT " . (int)$limit);
        $sent = 0;
        foreach ($rows as $row) if (self::sendRow($row)) $sent++;
        return ['processed' => count($rows), 'sent' => $sent];
    }

    private static function phpMailSend(array $row, string $from, string $fromName): void
    {
        $message = self::mimeMessage($row, $from, $fromName);
        [$headers, $body] = explode("\r\n\r\n", $message, 2);
        // mail() adds To/Subject itself; duplicate headers upset filters.
        $headers = implode("\r\n", array_filter(
            explode("\r\n", $headers),
            static fn(string $h): bool => !preg_match('/^(To|Subject):/i', $h)
        ));
        if (!@mail((string)$row['to_email'], self::encodeHeader((string)$row['subject']), $body, $headers, '-f' . $from)) {
            throw new \RuntimeException('mail() returned false (no local MTA / SMTP not configured)');
        }
    }

    // ---------- Authenticated SMTP (no external dependency) ----------

    private static function headerSafe(string $v): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $v));
    }

    private static function encodeHeader(string $v): string
    {
        $v = self::headerSafe($v);
        return preg_match('/[^\x20-\x7e]/', $v)
            ? '=?UTF-8?B?' . base64_encode($v) . '?='
            : $v;
    }

    private static function mimeMessage(array $row, string $from, string $fromName): string
    {
        $boundary = 'sg_' . bin2hex(random_bytes(12));
        $text = $row['body_text'] ?? self::htmlToText($row['body_html']);
        $domain = strtolower(substr(strrchr($from, '@') ?: '@stampgrowth.com', 1));
        $headers = [
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'From: ' . self::encodeHeader($fromName) . ' <' . self::headerSafe($from) . '>',
            'To: ' . (!empty($row['to_name']) ? self::encodeHeader((string)$row['to_name']) . ' ' : '')
                . '<' . self::headerSafe((string)$row['to_email']) . '>',
        ];
        if (!empty($row['reply_to_email']) && filter_var($row['reply_to_email'], FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: ' . (!empty($row['reply_to_name']) ? self::encodeHeader((string)$row['reply_to_name']) . ' ' : '')
                . '<' . self::headerSafe((string)$row['reply_to_email']) . '>';
        }
        $headers[] = 'Subject: ' . self::encodeHeader((string)$row['subject']);
        $headers[] = 'MIME-Version: 1.0';
        if (!empty($row['list_unsubscribe']) && in_array($row['related_type'] ?? '', ['campaign', 'winback'], true)) {
            $headers[] = 'List-Unsubscribe: ' . self::headerSafe((string)$row['list_unsubscribe']);
            $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $part = static fn(string $type, string $body): string =>
            "--$boundary\r\nContent-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($body), 76, "\r\n");
        return implode("\r\n", $headers) . "\r\n\r\n"
            . $part('text/plain', $text)
            . $part('text/html', (string)$row['body_html'])
            . "--$boundary--\r\n";
    }

    /** Read one (possibly multi-line) SMTP reply. Returns [code, text]. */
    private static function smtpRead($fp): array
    {
        $text = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $text .= $line;
            if (preg_match('/^(\d{3}) /', $line, $m)) {
                return [(int)$m[1], trim($text)];
            }
            if (strlen($text) > 8192) break;
        }
        $meta = stream_get_meta_data($fp);
        throw new \RuntimeException(!empty($meta['timed_out'])
            ? 'SMTP timed out waiting for a reply'
            : 'SMTP connection closed unexpectedly');
    }

    private static function smtpExpect($fp, array $ok, string $step): string
    {
        [$code, $text] = self::smtpRead($fp);
        if (!in_array($code, $ok, true)) {
            // Server text only; commands (and credentials) never reach logs.
            throw new \RuntimeException("SMTP $step refused ($code): " . substr(preg_replace('/\s+/', ' ', $text), 0, 200));
        }
        return $text;
    }

    private static function smtpCommand($fp, string $command, array $ok, string $step): string
    {
        if (fwrite($fp, $command . "\r\n") === false) {
            throw new \RuntimeException("SMTP $step could not be sent");
        }
        return self::smtpExpect($fp, $ok, $step);
    }

    /**
     * Send one row through the configured SMTP server (Titan:
     * smtp.titan.email:587 with STARTTLS). Throws on any refusal so sendRow
     * records the real reason in email_queue.last_error.
     */
    private static function smtpSend(array $row, string $from, string $fromName): void
    {
        $host = trim((string)Env::get('MAIL_HOST', ''));
        $port = (int)Env::get('MAIL_PORT', 587);
        $enc = strtolower(trim((string)Env::get('MAIL_ENCRYPTION', 'tls')));
        $user = (string)Env::get('MAIL_USERNAME', '');
        $pass = (string)Env::get('MAIL_PASSWORD', '');
        $implicitTls = $enc === 'ssl' || $port === 465;
        $remote = ($implicitTls ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $errno = 0; $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("SMTP connect to $host:$port failed: " . substr($errstr ?: ('error ' . $errno), 0, 160));
        }
        stream_set_timeout($fp, 15);
        try {
            self::smtpExpect($fp, [220], 'greeting');
            $ehloHost = parse_url((string)Env::get('APP_URL', 'https://stampgrowth.com'), PHP_URL_HOST) ?: 'stampgrowth.com';
            $ehlo = 'EHLO ' . preg_replace('/[^A-Za-z0-9.-]/', '', $ehloHost);
            self::smtpCommand($fp, $ehlo, [250], 'EHLO');
            if (!$implicitTls && $enc === 'tls') {
                self::smtpCommand($fp, 'STARTTLS', [220], 'STARTTLS');
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('SMTP STARTTLS negotiation failed');
                }
                self::smtpCommand($fp, $ehlo, [250], 'EHLO after STARTTLS');
            }
            if ($user !== '') {
                self::smtpCommand($fp, 'AUTH LOGIN', [334], 'AUTH');
                self::smtpCommand($fp, base64_encode($user), [334], 'AUTH username');
                self::smtpCommand($fp, base64_encode($pass), [235], 'AUTH password');
            }
            self::smtpCommand($fp, 'MAIL FROM:<' . self::headerSafe($from) . '>', [250], 'MAIL FROM');
            self::smtpCommand($fp, 'RCPT TO:<' . self::headerSafe((string)$row['to_email']) . '>', [250, 251], 'RCPT TO');
            self::smtpCommand($fp, 'DATA', [354], 'DATA');
            $message = self::mimeMessage($row, $from, $fromName);
            // Dot-stuffing: a lone "." at line start would end DATA early.
            $message = preg_replace('/^\./m', '..', str_replace("\r\n", "\n", $message));
            $message = str_replace("\n", "\r\n", $message);
            if (!str_ends_with($message, "\r\n")) $message .= "\r\n";
            fwrite($fp, $message . ".\r\n");
            self::smtpExpect($fp, [250], 'message');
            @fwrite($fp, "QUIT\r\n");
        } finally {
            fclose($fp);
        }
    }
}
