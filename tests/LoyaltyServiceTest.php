<?php
namespace Tests;

use App\Services\LoyaltyService;
use PHPUnit\Framework\TestCase;

class LoyaltyServiceTest extends TestCase
{
    public function testCooldownBlocksRecentStamp(): void
    {
        $now = 1_700_000_000;
        $this->assertTrue(LoyaltyService::cooldownActive($now - 600, 60, $now));   // 10m ago, 60m cooldown
        $this->assertFalse(LoyaltyService::cooldownActive($now - 3601, 60, $now)); // just past cooldown
        $this->assertFalse(LoyaltyService::cooldownActive(null, 60, $now));
        $this->assertFalse(LoyaltyService::cooldownActive($now - 60, 0, $now));    // cooldown disabled
    }

    public function testDailyCap(): void
    {
        $this->assertFalse(LoyaltyService::exceedsDailyCap(2, 1, 3));
        $this->assertTrue(LoyaltyService::exceedsDailyCap(3, 1, 3));
        $this->assertTrue(LoyaltyService::exceedsDailyCap(2, 2, 3));
        $this->assertFalse(LoyaltyService::exceedsDailyCap(100, 5, 0)); // 0 = unlimited
    }

    public function testFullCardIssuesRewardAndRemainder(): void
    {
        $this->assertSame(['rewards' => 0, 'remainder' => 9], LoyaltyService::cardMath(8, 1, 10));
        $this->assertSame(['rewards' => 1, 'remainder' => 0], LoyaltyService::cardMath(9, 1, 10));
        $this->assertSame(['rewards' => 1, 'remainder' => 3], LoyaltyService::cardMath(8, 5, 10));
        $this->assertSame(['rewards' => 2, 'remainder' => 1], LoyaltyService::cardMath(0, 21, 10));
    }

    public function testPointsForAmount(): void
    {
        $this->assertSame(12, LoyaltyService::pointsForAmount(12.99, 1));
        $this->assertSame(25, LoyaltyService::pointsForAmount(12.99, 2));
        $this->assertSame(0, LoyaltyService::pointsForAmount(-5, 1));
    }

    public function testTierForVisits(): void
    {
        $tiers = LoyaltyService::defaultTiers();
        $this->assertSame('Bronze', LoyaltyService::tierForVisits(0, $tiers));
        $this->assertSame('Silver', LoyaltyService::tierForVisits(10, $tiers));
        $this->assertSame('Gold', LoyaltyService::tierForVisits(49, $tiers));
        $this->assertSame('Platinum', LoyaltyService::tierForVisits(50, $tiers));
    }
}
