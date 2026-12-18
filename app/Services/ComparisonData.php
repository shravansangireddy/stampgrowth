<?php
namespace App\Services;

/**
 * Competitor comparison content (build 20261217a).
 *
 * Honesty rules, enforced by hand here:
 *  - competitor prices/features are what their public pages showed when we
 *    checked in December 2026; every page tells readers to confirm current
 *    pricing on the competitor's own site, and links to it;
 *  - where a competitor is genuinely better today (live native wallet
 *    passes, POS integration, hardware, track record) the page says so;
 *  - StampGrowth's own gaps are stated, not hidden — native Apple/Google
 *    Wallet signing is still in setup, and SMS runs on a Twilio trial
 *    account, so it reaches verified numbers until we upgrade.
 * No invented reviews, ratings, customer counts or benchmarks anywhere.
 */
class ComparisonData
{
    public static function all(): array
    {
        return [
            'loopy-loyalty' => [
                'name' => 'Loopy Loyalty',
                'url' => 'https://loopyloyalty.com',
                'tagline' => 'A polished wallet stamp card with push notifications.',
                'their_price' => '$25 / $69 / $95 per month when we checked',
                'best_for_them' => 'You want a mature, wallet-first stamp card and push is the only channel you need.',
                'best_for_us' => 'You want win-back campaigns, referrals and Google review routing included at a lower starting price.',
                'they_win' => [
                    'Native Apple and Google Wallet passes are live today. Ours are still in setup, so StampGrowth customers use an installable web card for now.',
                    'Longer track record and a larger existing customer base.',
                    'Very focused product — if a stamp card is all you want, there is less to learn.',
                ],
                'rows' => [
                    ['Starting price', '$9.99/mo (LITE)', '$25/mo'],
                    ['Customer app download', 'Not needed — QR join, web card', 'Not needed — wallet pass'],
                    ['Native wallet passes', 'In setup, not live yet', 'Live'],
                    ['Push notifications', 'Milestone alerts at 1-to-go and reward-ready', 'Included'],
                    ['Email campaigns', 'Included', 'Limited by plan'],
                    ['SMS', 'Built in (Twilio trial, verified numbers for now)', 'Not offered'],
                    ['Automated win-back sequence', '8 steps over 30 days, with offers and A/B tests', 'Not offered'],
                    ['Google review routing', 'Happy customers to Google, unhappy ones to you privately', 'Not offered'],
                    ['Referral program', '6 months free for you, 1 month for them', 'Not offered'],
                    ['Stamp count', 'Any count from 2 to 50, plus points and tiers', 'Stamp cards'],
                    ['Multiple stores', 'My Stores switcher included', 'By plan'],
                    ['Free trial', '14 days, $0 today', 'Trial offered'],
                ],
            ],
            'stamp-me' => [
                'name' => 'Stamp Me',
                'url' => 'https://www.stampme.com',
                'tagline' => 'An established loyalty platform with games and tap hardware.',
                'their_price' => '$49 / $79 / $199 per month when we checked',
                'best_for_them' => 'You want gamification, tap hardware at the counter, or an enterprise-style rollout.',
                'best_for_us' => 'You run one to a few shops and want the retention automation without enterprise pricing.',
                'they_win' => [
                    'Games and gamified rewards that StampGrowth does not have.',
                    'Tap/NFC hardware options for the counter.',
                    'Bigger company, longer history, more support coverage.',
                ],
                'rows' => [
                    ['Starting price', '$9.99/mo (LITE)', '$49/mo'],
                    ['Customer app download', 'Not needed — QR join, web card', 'App or web options by plan'],
                    ['Games / gamification', 'Not offered', 'Included'],
                    ['Counter hardware', 'None needed — any phone or tablet', 'Tap hardware available'],
                    ['SMS', 'Built in (Twilio trial, verified numbers for now)', 'Higher plans'],
                    ['Automated win-back sequence', '8 steps over 30 days, with offers and A/B tests', 'Campaigns, no equivalent sequence'],
                    ['Google review routing', 'Included', 'Not a headline feature'],
                    ['Referral program', '6 months free for you, 1 month for them', 'Referral tools by plan'],
                    ['Card designer', '6 templates, live preview', 'Included'],
                    ['Multiple stores', 'My Stores switcher included', 'By plan'],
                    ['Free trial', '14 days, $0 today', 'Trial offered'],
                ],
            ],
            'square-loyalty' => [
                'name' => 'Square Loyalty',
                'url' => 'https://squareup.com/us/en/software/loyalty',
                'tagline' => 'Loyalty built into the Square point of sale.',
                'their_price' => 'Around $49 per month per location inside Square Plus when we checked',
                'best_for_them' => 'You already run everything on Square and want loyalty tied to every transaction automatically.',
                'best_for_us' => 'You are not on Square, or you want stamp cards and win-back without paying per location.',
                'they_win' => [
                    'Real POS integration: points accrue from actual Square transactions. StampGrowth is QR and staff-confirmed, with an API but no Square sync.',
                    'One bill and one dashboard if Square is already your till.',
                    'Square\'s scale, support and payments ecosystem.',
                ],
                'rows' => [
                    ['Starting price', '$9.99/mo (LITE), not per location on GROWTH', 'About $49/mo per location'],
                    ['Requires a specific POS', 'No — works with any till, or none', 'Yes, Square'],
                    ['Customer app download', 'Not needed — QR join, web card', 'Phone-number based at checkout'],
                    ['Stamp cards', 'Any count 2–50, plus points and tiers', 'Points-based'],
                    ['Automated win-back sequence', '8 steps over 30 days, with offers and A/B tests', 'Marketing add-ons'],
                    ['Milestone alerts', '1-to-go and reward-ready push', 'By campaign'],
                    ['Google review routing', 'Included', 'Not offered'],
                    ['Referral program', '6 months free for you, 1 month for them', 'Not offered'],
                    ['Transaction-linked points', 'No POS sync (API available)', 'Yes, automatic'],
                    ['Free trial', '14 days, $0 today', 'Trial offered'],
                ],
            ],
        ];
    }

    public static function get(string $slug): ?array
    {
        $all = self::all();
        return isset($all[$slug]) ? $all[$slug] + ['slug' => $slug] : null;
    }
}
