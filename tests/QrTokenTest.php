<?php
namespace Tests;

use App\Services\QrService;
use PHPUnit\Framework\TestCase;

class QrTokenTest extends TestCase
{
    public function testSignedTokenRoundTrip(): void
    {
        $token = QrService::signedToken(['type' => 'customer', 'customer_id' => 42], 60);
        $payload = QrService::verifyToken($token);
        $this->assertSame('customer', $payload['type']);
        $this->assertSame(42, $payload['customer_id']);
    }

    public function testExpiredTokenRejected(): void
    {
        $token = QrService::signedToken(['type' => 'location', 'location_id' => 1], 60);
        $this->assertNull(QrService::verifyToken($token, time() + 61));
    }

    public function testTamperedTokenRejected(): void
    {
        $token = QrService::signedToken(['type' => 'customer', 'customer_id' => 42], 60);
        [$body, $sig] = explode('.', $token);
        $forged = rtrim(strtr(base64_encode(json_encode(['type' => 'customer', 'customer_id' => 1, 'exp' => time() + 60])), '+/', '-_'), '=');
        $this->assertNull(QrService::verifyToken($forged . '.' . $sig));
        $this->assertNull(QrService::verifyToken('not-a-token'));
        $this->assertNull(QrService::verifyToken($body . '.invalidsignature'));
    }
}
