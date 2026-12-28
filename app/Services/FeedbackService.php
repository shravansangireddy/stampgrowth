<?php
namespace App\Services;

use App\Core\DB;

/**
 * Private feedback after a redemption.
 *
 * This used to route by rating — 4–5 stars saw the Google link, 1–3 stars
 * were kept private — and routeForRating() is gone on purpose (build
 * 20261220a). Every customer now gets the same screen with both choices on
 * it, whatever they rated: gating the Google link by score breaks Google's
 * review policy and, more to the point, it isn't an honest way to run a
 * listing. The rating still matters to the owner, who gets alerted about a
 * private comment either way.
 *
 * ReviewService owns the Google side (which listing, whether we're allowed
 * to ask again yet, and the click). This class owns the private comment.
 */
class FeedbackService
{
    /**
     * Create a pending feedback request for a redemption; returns token.
     *
     * The location is stored now, while we still know it. Without it the
     * feedback page had to guess which shop's Google listing to offer, and
     * it guessed the first one with a URL.
     */
    public static function createForRedemption(array $reward, ?int $locationId = null): ?string
    {
        try {
            $token = bin2hex(random_bytes(24));
            $redemption = DB::one(
                'SELECT id, location_id FROM redemptions WHERE reward_id=? ORDER BY id DESC LIMIT 1',
                [(int)$reward['id']]
            );
            // The redemption row is the record of where it actually happened;
            // the argument is only a fallback for a caller that hasn't got
            // one. Either way, drop an id that isn't this business's, since
            // the foreign key would reject the whole feedback row over it.
            $locationId = $redemption && $redemption['location_id'] ? (int)$redemption['location_id'] : $locationId;
            if ($locationId && !DB::one('SELECT id FROM locations WHERE id=? AND business_id=?',
                    [$locationId, (int)$reward['business_id']])) {
                $locationId = null;
            }
            $row = [
                'business_id' => (int)$reward['business_id'],
                'customer_id' => (int)$reward['customer_id'],
                'redemption_id' => $redemption ? (int)$redemption['id'] : null,
                'reward_id' => (int)$reward['id'],
                'token' => $token,
            ];
            try {
                $feedbackId = DB::insert('feedback', $row + ['location_id' => $locationId]);
            } catch (\Throwable $e) {
                // Pre-migration 011: no location_id column. Feedback without
                // a location beats no feedback, and the page falls back to
                // the business listing rather than another shop's.
                $feedbackId = DB::insert('feedback', $row);
            }
            // Same moment, same ask, so it goes through the shared cooldown:
            // someone asked at a milestone last month won't be asked again
            // here, and this ask holds off the next milestone one. push=false
            // because the notification below already covers this visit — two
            // lock-screen alerts for one redemption reads as nagging.
            ReviewService::createIfEligible(
                (int)$reward['business_id'], (int)$reward['customer_id'], $locationId,
                'redemption', (int)$reward['id'], 'wallet', $feedbackId, false
            );
            // Only offer Google in the wording when a listing is actually
            // connected; otherwise the page has the private form alone and
            // the push shouldn't promise more than it can show.
            $business = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$reward['business_id']]);
            $hasGoogle = $business && ReviewService::reviewUrl($business, $locationId);
            PushService::notify((int)$reward['customer_id'], (int)$reward['business_id'], 'feedback',
                'How was your visit?',
                ($hasGoogle
                    ? 'Leave a Google review or share feedback privately, whichever you prefer: '
                    : 'Tap to rate your visit: ')
                    . app_url('feedback/' . $token),
                '/feedback/' . $token);
            return $token;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The Google listing for this business/location. Kept as the name older
     * callers know; ReviewService decides it, and never borrows another
     * location's listing when this one has none.
     */
    public static function googleReviewUrl(array $business, ?int $locationId = null): ?string
    {
        return ReviewService::reviewUrl($business, $locationId);
    }

    /**
     * Alert the owner about a private comment. "Private" describes the
     * comment, not a promise about Google: the customer saw the Google
     * option on the same screen and may well have used it too.
     *
     * Since build 20261220c the note also lands in the review alerts inbox,
     * so a bad visit and a falling Google count sit in one list the owner can
     * snooze and mark handled. The immediate email below doesn't change at
     * all — an owner who picked a morning digest for listing changes still
     * shouldn't learn about an unhappy customer tomorrow — and
     * recordPrivateFeedback() stamps its delivery fields so cron never mails
     * the same note twice. It's fail-soft and plan-blind: before migration
     * 013 it does nothing, and a LITE shop's notes are kept for the day it
     * upgrades.
     */
    public static function alertOwner(array $feedback, array $business): void
    {
        ReviewAlertService::recordPrivateFeedback($feedback, $business);
        try {
            DB::insert('notifications', [
                'business_id' => (int)$business['id'],
                'user_id' => (int)$business['owner_id'],
                'type' => 'feedback_low',
                'title' => 'New ' . (int)$feedback['rating'] . '-star private feedback',
                'body' => substr((string)($feedback['comment'] ?: 'No comment left.'), 0, 300),
            ]);
        } catch (\Throwable $e) { /* notifications optional */ }
        StripeService::emailOwner((int)$business['id'], 'feedback_low', [
            'rating' => (string)(int)$feedback['rating'],
            'comment' => e($feedback['comment'] ?? ''),
        ]);
    }
}
