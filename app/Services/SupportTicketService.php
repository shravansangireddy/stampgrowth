<?php
namespace App\Services;

use App\Core\Env;

/**
 * Support ticket categories + numbers (20261224i). Numbers are derived
 * from the ticket id and creation date, so they are stable without a
 * separate sequence table: SG-20261224-0007.
 */
class SupportTicketService
{
    public const CATEGORIES = [
        'general' => 'General inquiry',
        'billing' => 'Billing & plans',
        'technical' => 'Technical problem',
        'reviews' => 'Google reviews',
        'account' => 'Account & login',
        'feature' => 'Feature request',
    ];

    public static function validCategory(?string $category): string
    {
        return $category && isset(self::CATEGORIES[$category]) ? $category : 'general';
    }

    public static function categoryLabel(?string $category): string
    {
        return self::CATEGORIES[self::validCategory($category)];
    }

    public static function number(array $ticket): string
    {
        $date = !empty($ticket['created_at']) ? date('Ymd', strtotime((string)$ticket['created_at'])) : date('Ymd');
        return 'SG-' . $date . '-' . str_pad((string)(int)$ticket['id'], 4, '0', STR_PAD_LEFT);
    }

    /** Where new-ticket notifications go (contact inbox, else platform inbox). */
    public static function notifyAddress(): string
    {
        $env = trim((string)Env::get('CONTACT_EMAIL', ''));
        return filter_var($env, FILTER_VALIDATE_EMAIL) ? $env : 'stampgrowth@gmail.com';
    }

    public static function notifyNewTicket(array $ticket, array $biz, string $ownerEmail): void
    {
        $number = self::number($ticket);
        MailService::queue(
            self::notifyAddress(),
            '[' . $number . '] New support ticket: ' . $ticket['subject'],
            MailService::wrap(
                '<p>New support ticket <strong>' . e($number) . '</strong> from '
                . e($biz['name']) . ' (' . e($ownerEmail) . '), category '
                . e(self::categoryLabel($ticket['category'] ?? 'general')) . '.</p>'
                . '<p><strong>' . e($ticket['subject']) . '</strong></p>'
                . '<p>' . nl2br(e((string)$ticket['body'])) . '</p>'
                . '<p><a href="' . e(app_url('admin/tickets/' . (int)$ticket['id'])) . '">Open in admin</a></p>'
            )
        );
    }
}
