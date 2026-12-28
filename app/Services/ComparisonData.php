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
                'their_price' => '$25 / $69 / $95 per month',
                'best_for_them' => 'You want a mature, wallet-first stamp card and push is the only channel you need.',
                'best_for_us' => 'You want win-back campaigns (GROWTH and PREMIUM), referrals and Google review requests included at a lower starting price.',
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
                    ['Automated win-back sequence', '8 steps over 30 days, with offers and A/B tests (GROWTH and PREMIUM)', 'Not offered'],
                    ['Google review requests', 'Every customer asked the same way, at most once every 90 days', 'Not offered'],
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
                'their_price' => '$49 / $79 / $199 per month',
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
                    ['Automated win-back sequence', '8 steps over 30 days, with offers and A/B tests (GROWTH and PREMIUM)', 'Campaigns, no equivalent sequence'],
                    ['Google review requests', 'Included', 'Not a headline feature'],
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
                'their_price' => 'Around $49 per month per location inside Square Plus',
                'best_for_them' => 'You already run everything on Square and want loyalty tied to every transaction automatically.',
                'best_for_us' => 'You are not on Square, or you want stamp cards and win-back (GROWTH and PREMIUM) without paying per location.',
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
                    ['Automated win-back sequence', '8 steps over 30 days, with offers and A/B tests (GROWTH and PREMIUM)', 'Marketing add-ons'],
                    ['Milestone alerts', '1-to-go and reward-ready push', 'By campaign'],
                    ['Google review requests', 'Included', 'Not offered'],
                    ['Referral program', '6 months free for you, 1 month for them', 'Not offered'],
                    ['Transaction-linked points', 'No POS sync (API available)', 'Yes, automatic'],
                    ['Free trial', '14 days, $0 today', 'Trial offered'],
                ],
            ],
            // Reviews competitor, not a loyalty one (20261220e). Figures are
            // from our own logged-in check of a TapFive account on
            // 2026-12-20, which is why this row carries its own dated note
            // and no public-page link claim. The check didn't record the
            // allowance period for their SMS alerts and AI drafts, so the
            // copy doesn't invent one.
            'tapfive' => [
                'name' => 'TapFive',
                'url' => null,
                'tagline' => 'NFC and QR review hardware with listing monitoring.',
                'their_price' => 'Starter $47 per month, or $39 a month on yearly billing, for one location',
                'checked_note' => 'We checked a real logged-in TapFive account on December 20, 2026 — Starter was $47 per month, or $39 a month on yearly billing, for one location, with hardware from $19.95+. Prices and allowances move, so confirm the current numbers with TapFive before you decide.',
                'us_label' => 'StampGrowth REVIEWS',
                'meta_price' => 'StampGrowth REVIEWS $24.99/mo',
                'best_for_them' => 'You want tap hardware shipped from stock today, SMS alerts when a review lands, and listing monitoring that works today.',
                'best_for_us' => 'You would rather print a QR first and order hardware only once the numbers justify it, you want private feedback and placement analytics for $24.99, and you might want a stamp card later without starting over.',
                'they_win' => [
                    'Their NFC and QR hardware is real, finished and shipped from stock. StampGrowth kits are order requests while supply is being set up — we confirm the final total before any payment and we won\'t quote a delivery date we haven\'t got — so if a stand in the post this week is the point, they win that today. The free route still exists either way: printable QR codes, plus instructions for writing a blank NTAG215 or NTAG216 tag yourself.',
                    'SMS owner alerts are included in Starter — 100 of them. Our owner alerts go by email and into the dashboard; SMS owner alerts are not live.',
                    'Listing monitoring works today. Google has not approved our Business Profile access yet, so our monitoring, dashboard replies and automatic count checks are included in the price but not switched on, and we cannot give you a date Google has not given us.',
                    'Their AI allowance is larger: 100 drafts against our 50 a month on REVIEWS.',
                ],
                'rows' => [
                    ['One location', '$24.99/mo, $67.99/quarter or $249.90/year', 'Starter $47/mo, or $39/mo on yearly billing'],
                    ['Hardware', 'None required — printable QR and blank-tag instructions included; cards, stands, stickers and plates by order request, total confirmed before payment', 'NFC and QR hardware from $19.95+, shipped from stock'],
                    ['Review page', 'Your own page, same Google link for every rating', 'NFC/QR redirect to Google'],
                    ['Private feedback', 'Beside the Google link, with 1–3★ alerts and an inbox', 'Monitoring-focused'],
                    ['Review gating', 'Never — Google link first, identical thank-you screen', 'Not something we can verify from the account'],
                    ['Owner alerts', 'Email and dashboard, quiet hours, digests, weekly report', '100 SMS owner alerts included'],
                    ['Google monitoring', 'Included, waiting on Google approval', 'Live'],
                    ['Replies from the dashboard', 'Included, waiting on the same approval', 'Available with monitoring'],
                    ['AI reply drafts', '50 a month, owner edits and approves', '100 AI drafts included'],
                    ['Analytics', 'Asks and clicks by placement, private notes, CSV of every ask', 'Attribution inferred'],
                    ['Loyalty, customers, campaigns', 'Not in REVIEWS; GROWTH adds them and keeps your reviews', 'Not offered'],
                    ['API', 'PREMIUM, not REVIEWS', 'Not offered'],
                    ['Free trial', '14 days, $0 today', 'Check current terms with TapFive'],
                ],
                'closing' => 'We would rather you know that now than after you have printed the posters. If hardware shipped from stock this week, SMS alerts and monitoring today are what you are buying, TapFive is the honest pick right now — our kits are order requests while supply is being set up, and we won\'t pretend otherwise. What REVIEWS offers instead is a lower price with no hardware required to start, a kit you can request once the free QR has proved people tap in your shop, private feedback beside the Google link rather than behind a rating screen, analytics built from asks and clicks we recorded ourselves, and a stamp card you can grow into without reprinting a single QR code.',
                'switching' => 'There is no hardware to return and no customer accounts to move, because a review page does not ask anyone who they are. Paste your Google review link or Place ID, print the new QR, and record today\'s rating and count as your baseline. If you already own blank or rewritable NFC tags, the dashboard walks you through writing your StampGrowth link to them. Your Google reviews belong to your Google listing either way — no tool, ours included, can take them with it or lose them for you.',
                'cta_url' => '/signup?plan=reviews&interval=monthly',
                'cta_label' => 'Start the REVIEWS trial',
                'extra_link' => ['/google-reviews', 'how the REVIEWS plan works'],
            ],
        ];
    }

    public static function get(string $slug): ?array
    {
        $all = self::all();
        return isset($all[$slug]) ? $all[$slug] + ['slug' => $slug] : null;
    }
}
