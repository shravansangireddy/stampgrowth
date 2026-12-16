<?php
namespace Tests;

use App\Services\StripeService;
use App\Services\TotpService;
use PHPUnit\Framework\TestCase;

class TotpAndStripeTest extends TestCase
{
    public function testTotpVerifyWithDriftWindow(): void
    {
        $secret = TotpService::generateSecret();
        $now = 1_700_000_000;
        $code = TotpService::codeAt($secret, $now);
        $this->assertTrue(TotpService::verify($secret, $code, $now));
        $this->assertTrue(TotpService::verify($secret, $code, $now + 30)); // ±1 step
        $this->assertFalse(TotpService::verify($secret, '000000', $now) && $code === '000000');
        $wrong = $code === '123456' ? '654321' : '123456';
        $this->assertFalse(TotpService::verify($secret, $wrong, $now));
    }

    public function testStripeWebhookSignature(): void
    {
        $payload = '{"type":"invoice.paid"}';
        $secret = 'whsec_test';
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        $header = "t=$timestamp,v1=$signature";
        $this->assertTrue(StripeService::verifyWebhookSignature($payload, $header, $secret));
        $this->assertFalse(StripeService::verifyWebhookSignature($payload, $header, 'wrong-secret'));
        $this->assertFalse(StripeService::verifyWebhookSignature('{"type":"tampered"}', $header, $secret));
        $old = $timestamp - 3600;
        $oldSig = hash_hmac('sha256', $old . '.' . $payload, $secret);
        $this->assertFalse(StripeService::verifyWebhookSignature($payload, "t=$old,v1=$oldSig", $secret));
    }
}
