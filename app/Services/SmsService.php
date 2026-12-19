<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * SMS via Twilio when TWILIO_SID/TWILIO_TOKEN/TWILIO_FROM are set.
 * Demo mode (no credentials): messages are queued in sms_queue with
 * status 'demo' and logged — nothing is sent, flows still work.
 */
class SmsService
{
    public static function isDemo(): bool
    {
        return !Env::get('TWILIO_SID') || !Env::get('TWILIO_TOKEN') || !Env::get('TWILIO_FROM');
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/[^\d+]/', '', trim($phone));
        if (str_starts_with($digits, '+')) return $digits;
        $digits = preg_replace('/\D/', '', $digits);
        if (strlen($digits) === 10) return '+1' . $digits;
        if (strlen($digits) === 11 && str_starts_with($digits, '1')) return '+' . $digits;
        return $digits !== '' ? '+' . $digits : '';
    }

    public static function isValidPhone(string $phone): bool
    {
        return (bool)preg_match('/^\+[1-9]\d{7,14}$/', self::normalizePhone($phone));
    }

    /** Queue an SMS; cron (sms_queue job) sends due rows via Twilio. */
    public static function queue(string $toPhone, string $body, ?int $businessId = null, ?int $customerId = null, ?string $relatedType = null, ?int $relatedId = null): int
    {
        $id = DB::insert('sms_queue', [
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'to_phone' => self::normalizePhone($toPhone),
            'body' => substr($body, 0, 1000),
            'status' => self::isDemo() ? 'demo' : 'queued',
            'send_after' => date('Y-m-d H:i:s'),
            'related_type' => $relatedType,
            'related_id' => $relatedId,
        ]);
        if (self::isDemo()) {
            error_log("[SMS demo] to $toPhone: $body");
            DB::update('sms_queue', ['sent_at' => date('Y-m-d H:i:s')], 'id=?', [$id]);
        }
        return $id;
    }

    /** Queue and try to send now (OTP cannot wait for the 5-minute cron). */
    public static function queueAndSendResult(string $toPhone,string $body,?int $businessId=null,?int $customerId=null,?string $relatedType=null,?int $relatedId=null): array
    {
        $id=self::queue($toPhone,$body,$businessId,$customerId,$relatedType,$relatedId);
        if(self::isDemo()) return ['id'=>$id,'sent'=>false,'demo'=>true,'error_code'=>0,'error'=>'SMS demo mode','permanent'=>false];
        $row=DB::one('SELECT * FROM sms_queue WHERE id=?',[$id]);
        return ['id'=>$id,'demo'=>false]+self::sendRowResult($row?:['id'=>$id,'to_phone'=>self::normalizePhone($toPhone),'body'=>$body,'attempts'=>0]);
    }
    public static function sendRow(array $row): bool { return self::sendRowResult($row)['sent']; }
    /** Send one queued row through the Twilio REST API. */
    public static function sendRowResult(array $row): array
    {
        if (self::isDemo()) {
            DB::update('sms_queue', ['status' => 'demo', 'sent_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
            return ['sent'=>true,'error_code'=>0,'error'=>'','permanent'=>false];
        }
        $sid = (string)Env::get('TWILIO_SID');
        $ch = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . urlencode($sid) . '/Messages.json');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_POST => true,
            CURLOPT_USERPWD => $sid . ':' . Env::get('TWILIO_TOKEN'),
            CURLOPT_POSTFIELDS => http_build_query([
                'From' => self::normalizePhone((string)Env::get('TWILIO_FROM')),
                'To' => $row['to_phone'],
                'Body' => $row['body'],
            ]),
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $data = json_decode((string)$body, true) ?: [];
        $attempts = (int)$row['attempts'] + 1;
        if ($code >= 200 && $code < 300 && !empty($data['sid'])) {
            DB::update('sms_queue', [
                'status' => 'sent', 'provider_sid' => $data['sid'],
                'sent_at' => date('Y-m-d H:i:s'), 'attempts' => $attempts,
            ], 'id=?', [(int)$row['id']]);
            return ['sent'=>true,'error_code'=>0,'error'=>'','permanent'=>false,'provider_sid'=>$data['sid']];
        }
        $twilioCode=(int)($data['code']??0);
        // 21608 = trial can only text verified numbers; 572006 = trial
        // refuses custom bodies altogether. Retrying
        // these only delivers an expired OTP later / burns attempts.
        $permanent=in_array($twilioCode,[20003,21211,21212,21408,21608,21610,21614,572006],true);
        $message=substr(($twilioCode?"Twilio $twilioCode: ":'').(string)($data['message'] ?? $err ?: "HTTP $code"),0,500);
        DB::update('sms_queue', [
            'status' => ($permanent || $attempts >= 5) ? 'failed' : 'queued',
            'attempts' => $attempts,
            'last_error' => $message,
            'send_after' => date('Y-m-d H:i:s', time() + min(3600, 60 * (2 ** $attempts))),
        ], 'id=?', [(int)$row['id']]);
        return ['sent'=>false,'error_code'=>$twilioCode,'error'=>$message,'permanent'=>$permanent,'http'=>$code];
    }

    public static function processQueue(int $limit = 100): array
    {
        $rows = DB::all("SELECT * FROM sms_queue WHERE status='queued' AND send_after<=NOW() ORDER BY id LIMIT " . (int)$limit);
        $sent = 0;
        foreach ($rows as $row) if (self::sendRow($row)) $sent++;
        return ['processed' => count($rows), 'sent' => $sent, 'demo_mode' => self::isDemo()];
    }
}
