<?php
namespace App\Services;

/**
 * REVIEWS marketing copy that appears in more than one place (20261220e).
 *
 * The landing page and the FAQ page answer the same objections, and the
 * landing page's TapFive summary has to agree with /compare/tapfive. Keeping
 * both here means the visible text and the FAQ schema can't drift apart,
 * which is the usual way FAQ markup ends up lying.
 *
 * TapFive figures come from our own logged-in check of a TapFive account on
 * 2026-12-20. The check didn't record the allowance period for their SMS
 * alerts and AI drafts, so this copy doesn't invent one.
 */
class ReviewsPlanContent
{
    public const TAPFIVE_CHECKED = 'December 20, 2026';

    /** [question, answer] pairs, in the order people actually ask them. */
    public static function faqs(): array
    {
        return [
            ['Do I need to buy any hardware for REVIEWS?',
             'No. Your review page comes with a counter QR, printable posters and cards, and copy for receipts, and that is enough to start today. If you want tap-to-review as well, you have two honest options: the dashboard walks you through writing your review link to a blank NTAG215 or NTAG216 tag, which costs a few dollars from any marketplace, or you can request one of our review kits — cards, stands, stickers and plates programmed for you. Kits are order requests while supply is being set up, so we confirm the final total including shipping before any payment, and we don\'t quote delivery dates we haven\'t got. Either way the link isn\'t locked to hardware we supplied.'],
            ['Is this review gating?',
             'No, and it never will be. Everyone who opens your review page sees the same Google review link, whatever rating they leave with us first, and the thank-you screen is identical for one star and five. The private feedback option sits beside the Google link rather than replacing it for unhappy customers. Google bans screening and incentives, so we don\'t offer either, and nothing in the plan pays anyone for a review.'],
            ['When does Google monitoring start?',
             'When Google approves our Business Profile access and the keys are in place — we applied in December 2026 and Google hasn\'t given us a date, so we won\'t give you one either. Monitoring, replies from your dashboard, 50 AI reply drafts a month and automatic rating and count checks are included in the $24.99, and they switch on for existing shops without a plan change. What works today is the collecting half: the review page, QR and posters, NFC instructions, private feedback with alerts, snapshots you record, and the analytics.'],
            ['Can I upgrade to a stamp card later and keep my data?',
             'Yes. Move to GROWTH and your review page, printed QR codes, private notes, alerts and history all come with you, because it\'s the same shop on a different plan. Nothing resets and you don\'t reprint anything. GROWTH is the one we\'d pick rather than LITE: LITE is cheaper, but it has no review alerts, monitoring, analytics or AI drafts, so it would take things away.'],
            ['What exactly isn\'t in REVIEWS?',
             'The loyalty product. There are no stamp cards or programs, no customers or wallet passes, no stamps or rewards, no campaigns, win-back or automations, no referrals or tiers, no staff counter app, no nearby push, and no API, webhooks or MCP. The plan also covers one location. Those areas are locked on the server rather than just hidden in the menu, and your review page doesn\'t quietly collect members in the background.'],
            ['Will this get me to the top of Google Maps?',
             'We can\'t promise that, and you should be careful with anyone who does. Reviews are one input among many, and Google doesn\'t publish the recipe. What we can show you honestly is how many people were asked, how many opened the Google link, which placement earned the tap, and what your listing\'s rating and count did over the same period. Clicks aren\'t reviews, and our reports never call them that.'],
            ['What happens to my stamp card if I move down to REVIEWS?',
             'It\'s kept, not deleted. Once REVIEWS is active, your programs, customers, stamps, rewards, API keys and webhooks lock, campaigns and win-back pause, and customers see their card as paused rather than gone. Nothing expires while it\'s locked. Move back to GROWTH or PREMIUM and everything unlocks where you left it.'],
        ];
    }

    /**
     * Short TapFive table for the landing page. The full comparison lives in
     * ComparisonData; these rows are a subset, worded identically where they
     * overlap.
     */
    public static function tapfiveSummary(): array
    {
        return [
            ['One location', '$24.99/mo, or $249.90/year', 'Starter $47/mo, or $39/mo on yearly billing'],
            ['Hardware', 'None required — printable QR and blank-tag instructions free; programmed kits by order request, total confirmed before payment', 'NFC and QR hardware from $19.95+, shipped to you'],
            ['Owner alerts', 'Email and in-dashboard alerts; SMS owner alerts aren\'t live', '100 SMS owner alerts included'],
            ['AI reply drafts', '50 a month, once Google approves our access', '100 AI drafts included'],
            ['Google monitoring today', 'Not live yet — approval pending', 'Live'],
            ['Private feedback', 'Beside the Google link, same screen for every rating', 'Review redirect and monitoring'],
            ['Loyalty later', 'Move to GROWTH and keep your reviews', 'No loyalty, customers, campaigns or API'],
            ['Attribution', 'Asks and clicks we recorded ourselves', 'Inferred'],
        ];
    }
}
