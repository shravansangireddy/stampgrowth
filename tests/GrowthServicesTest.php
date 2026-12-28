<?php
namespace Tests;

use App\Services\AutomationService;
use App\Services\FeedbackService;
use App\Services\GeofenceService;
use App\Services\LoyaltyService;
use App\Services\ReferralService;
use App\Services\RetentionService;
use App\Services\RoiService;
use App\Services\TierService;
use PHPUnit\Framework\TestCase;

/**
 * Growth features (build 20261213b): rules-engine trigger evaluation,
 * business + customer referral credit logic, ROI math, tier calculation,
 * founding-seat counting, feedback routing, geofence slow hours.
 */
class GrowthServicesTest extends TestCase
{
    // ---------- ROI ----------
    public function testRoiMath(): void
    {
        $roi = RoiService::calculate(12.0, 800, 10.0, 29.99);
        $this->assertSame(80.0, $roi['extra_visits']);
        $this->assertSame(960.0, $roi['extra_revenue']);
        $this->assertSame(930.01, $roi['net_gain']);
        $this->assertSame(32.01, $roi['roi_multiple']);
        $this->assertSame(3, $roi['payback_visits']);
    }

    public function testRoiEdgeCases(): void
    {
        $this->assertSame(0.0, RoiService::calculate(12, 800, 10, 0)['roi_multiple']);
        $this->assertSame(0.0, RoiService::calculate(-5, -10, -3, -1)['extra_revenue']);
        $this->assertSame(200.0, RoiService::calculate(10, 100, 500, 10)['extra_visits']); // uplift clamped
    }

    // ---------- Founding seats ----------
    public function testFoundingSeatCounting(): void
    {
        $this->assertSame(38, ReferralService::seatsLeft(50, 12));
        $this->assertSame(0, ReferralService::seatsLeft(50, 50));
        $this->assertSame(0, ReferralService::seatsLeft(50, 60));
        $this->assertNull(ReferralService::seatsLeft(null, 999));
        $this->assertTrue(ReferralService::couponHasSeat(50, 49));
        $this->assertFalse(ReferralService::couponHasSeat(50, 50));
        $this->assertTrue(ReferralService::couponHasSeat(null, 999));
    }

    // ---------- Business referral credits ----------
    public function testBusinessReferralCreditAmount(): void
    {
        $this->assertSame(29.99, ReferralService::creditAmount(29.99)); // one free month
        $this->assertSame(9.99, ReferralService::creditAmount(9.99));
        $this->assertSame(0.0, ReferralService::creditAmount(-10));
    }

    public function testApplyCreditsToInvoice(): void
    {
        $this->assertSame([19.99, 10.0], ReferralService::applyCreditsToAmount(29.99, [10.0]));
        $this->assertSame([0.0, 29.99], ReferralService::applyCreditsToAmount(29.99, [29.99]));
        $this->assertSame([0.0, 20.0], ReferralService::applyCreditsToAmount(20.0, [15.0, 15.0]));
        $this->assertSame([9.99, 0.0], ReferralService::applyCreditsToAmount(9.99, []));
    }

    // ---------- Customer referral logic ----------
    public function testCustomerReferralBonus(): void
    {
        $this->assertSame(1, ReferralService::customerBonusStamps(null));
        $this->assertSame(2, ReferralService::customerBonusStamps(2));
        $this->assertSame(0, ReferralService::customerBonusStamps(-3));
        $this->assertSame(10, ReferralService::customerBonusStamps(99));
        $this->assertTrue(ReferralService::shouldRewardCustomerReferral('pending', 1));
        $this->assertFalse(ReferralService::shouldRewardCustomerReferral('rewarded', 1)); // idempotent
        $this->assertFalse(ReferralService::shouldRewardCustomerReferral('pending', 0));
    }

    // ---------- Automation rules engine ----------
    public function testNoVisitTrigger(): void
    {
        $now = strtotime('2026-12-13 15:00:00');
        $r = AutomationService::evaluate('no_visit_days', ['days' => 30], ['last_visit_at' => '2026-11-01 10:00:00'], $now);
        $this->assertTrue($r['fire']);
        $this->assertSame('w6', $r['bucket']); // weekly dedupe bucket
        $this->assertFalse(AutomationService::evaluate('no_visit_days', ['days' => 30], ['last_visit_at' => '2026-12-03 10:00:00'], $now)['fire']);
        $this->assertFalse(AutomationService::evaluate('no_visit_days', ['days' => 30], [], $now)['fire']);
    }

    public function testBirthdayAndAnniversaryTriggers(): void
    {
        $now = strtotime('2026-12-13 15:00:00');
        $this->assertTrue(AutomationService::evaluate('birthday', [], ['birthday' => '1990-12-13'], $now)['fire']);
        $this->assertFalse(AutomationService::evaluate('birthday', [], ['birthday' => '1990-12-14'], $now)['fire']);
        $this->assertSame('2026', AutomationService::evaluate('birthday', [], ['birthday' => '1990-12-13'], $now)['bucket']);
        $this->assertTrue(AutomationService::evaluate('join_anniversary', [], ['joined_at' => '2024-12-13 09:00:00'], $now)['fire']);
        $this->assertFalse(AutomationService::evaluate('join_anniversary', [], ['joined_at' => '2026-12-13 09:00:00'], $now)['fire']);
    }

    public function testOneStampLeftAndRewardUnusedTriggers(): void
    {
        $now = strtotime('2026-12-13 15:00:00');
        $r = AutomationService::evaluate('one_stamp_left', [], ['stamps_count' => 9, 'stamps_required' => 10, 'card_id' => 7], $now);
        $this->assertTrue($r['fire']);
        $this->assertSame('card7-9', $r['bucket']);
        $this->assertFalse(AutomationService::evaluate('one_stamp_left', [], ['stamps_count' => 8, 'stamps_required' => 10], $now)['fire']);
        $r = AutomationService::evaluate('reward_unused_days', ['days' => 7], ['reward_available_since' => '2026-12-01 10:00:00', 'reward_id' => 5], $now);
        $this->assertTrue($r['fire']);
        $this->assertSame('reward5-w1', $r['bucket']);
        $this->assertSame('3:9:w6', AutomationService::dedupeKey(3, 9, 'w6'));
    }

    // ---------- Tiers ----------
    public function testTierCalculation(): void
    {
        $s = TierService::DEFAULTS;
        $this->assertSame('Bronze', TierService::tierForVisits90(0, $s));
        $this->assertSame('Bronze', TierService::tierForVisits90(5, $s));
        $this->assertSame('Silver', TierService::tierForVisits90(6, $s));
        $this->assertSame('Silver', TierService::tierForVisits90(11, $s));
        $this->assertSame('Gold', TierService::tierForVisits90(12, $s));
        $prog = TierService::progress(4, $s);
        $this->assertSame('Silver', $prog['next_tier']);
        $this->assertSame(2, $prog['visits_to_next']);
        $this->assertNull(TierService::progress(20, $s)['next_tier']);
        $this->assertSame(2, TierService::multiplierFor('Gold', $s));
        $this->assertSame(1, TierService::multiplierFor('Gold', array_merge($s, ['is_enabled' => 0])));
    }

    // ---------- Nudges / multiplier / feedback / geofence / retention ----------
    public function testProgressNudges(): void
    {
        $this->assertSame('1 stamp to your reward', LoyaltyService::progressNudge(9, 10));
        $this->assertSame('3 stamps to your reward (Free scoop)', LoyaltyService::progressNudge(7, 10, 'Free scoop'));
        $this->assertSame('Your reward is ready!', LoyaltyService::progressNudge(10, 10));
        $this->assertSame('20 points to your reward', LoyaltyService::pointsNudge(80, 100));
        $this->assertSame(2, LoyaltyService::stampMultiplier(true, 1));
        $this->assertSame(2, LoyaltyService::stampMultiplier(true, 2)); // max, not stacked
    }

    public function testFeedbackNoLongerRoutesByRating(): void
    {
        // Build 20261220a deleted the gating on purpose: every customer gets
        // the same screen, Google and private feedback side by side. The
        // engine that replaced it is covered in ReviewServiceTest.
        $this->assertFalse(method_exists(FeedbackService::class, 'routeForRating'));
    }

    public function testGeofenceSlowHours(): void
    {
        $sat3pm = strtotime('2026-12-12 15:00:00'); // Saturday
        $this->assertTrue(GeofenceService::inSlowHours(['sat' => [14, 17]], $sat3pm));
        $this->assertFalse(GeofenceService::inSlowHours(['sat' => [9, 12]], $sat3pm));
        $this->assertTrue(GeofenceService::inSlowHours(['sat' => [22, 2]], strtotime('2026-12-12 23:30:00')));
        $this->assertFalse(GeofenceService::inSlowHours(['sat' => [22, 2]], strtotime('2026-12-12 03:00:00')));
    }

    public function testRetentionMath(): void
    {
        $this->assertSame(25.0, RetentionService::percent(25, 100));
        $this->assertSame(0.0, RetentionService::percent(1, 0));
        $this->assertSame(480.0, RetentionService::attributedRevenue(40, 12.0));
    }
}
