<?php
namespace Tests;

use App\Services\PlanService;
use PHPUnit\Framework\TestCase;

class PlanServiceTest extends TestCase
{
    public function testLocationAndSellerLimits(): void
    {
        // LITE: 1 location, 3 sellers.
        $this->assertTrue(PlanService::withinLimit(0, 1));
        $this->assertFalse(PlanService::withinLimit(1, 1));
        $this->assertTrue(PlanService::withinLimit(2, 3));
        $this->assertFalse(PlanService::withinLimit(3, 3));
        // GROWTH: 3 locations, 10 sellers.
        $this->assertTrue(PlanService::withinLimit(2, 3));
        $this->assertFalse(PlanService::withinLimit(10, 10));
        // PREMIUM: unlimited (-1).
        $this->assertTrue(PlanService::withinLimit(10_000, -1));
    }
}
