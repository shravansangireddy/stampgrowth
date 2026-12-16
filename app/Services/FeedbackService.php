<?php
namespace App\Services;

use App\Core\DB;

/**
 * Post-redemption feedback: 4–5 stars route to the Google review link,
 * 1–3 stars stay private and alert the owner.
 */
class FeedbackService
{
    /** Pure routing decision for a rating. */
    public static function routeForRating(int $rating): string
    {
        return $rating >= 4 ? 'google' : 'private';
    }

    /** Create a pending feedback request for a redemption; returns token. */
    public static function createForRedemption(array $reward, ?int $locationId = null): ?string
    {
        try {
            $token = bin2hex(random_bytes(24));
            $redemption = DB::one(
                'SELECT id FROM redemptions WHERE reward_id=? ORDER BY id DESC LIMIT 1',
                [(int)$reward['id']]
            );
            DB::insert('feedback', [
                'business_id' => (int)$reward['business_id'],
                'customer_id' => (int)$reward['customer_id'],
                'redemption_id' => $redemption ? (int)$redemption['id'] : null,
                'reward_id' => (int)$reward['id'],
                'token' => $token,
            ]);
            PushService::notify((int)$reward['customer_id'], (int)$reward['business_id'], 'feedback',
                'How was your reward?', 'Tap to rate your visit: ' . app_url('feedback/' . $token));
            return $token;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function googleReviewUrl(array $business, ?int $locationId = null): ?string
    {
        if ($locationId) {
            $loc = DB::one('SELECT google_review_url FROM locations WHERE id=? AND business_id=?', [$locationId, (int)$business['id']]);
            if (!empty($loc['google_review_url'])) return $loc['google_review_url'];
        }
        if (!empty($business['google_review_url'])) return $business['google_review_url'];
        $loc = DB::one(
            'SELECT google_review_url FROM locations WHERE business_id=? AND google_review_url IS NOT NULL AND google_review_url<>"" ORDER BY id LIMIT 1',
            [(int)$business['id']]
        );
        return $loc['google_review_url'] ?? null;
    }

    /** Alert the owner about a private (1–3 star) rating. */
    public static function alertOwner(array $feedback, array $business): void
    {
        try {
            DB::insert('notifications', [
                'business_id' => (int)$business['id'],
                'user_id' => (int)$business['owner_id'],
                'type' => 'feedback_low',
                'title' => 'New ' . (int)$feedback['rating'] . '-star feedback (private)',
                'body' => substr((string)($feedback['comment'] ?: 'No comment left.'), 0, 300),
            ]);
        } catch (\Throwable $e) { /* notifications optional */ }
        StripeService::emailOwner((int)$business['id'], 'feedback_low', [
            'rating' => (string)(int)$feedback['rating'],
            'comment' => e($feedback['comment'] ?? ''),
        ]);
    }
}
