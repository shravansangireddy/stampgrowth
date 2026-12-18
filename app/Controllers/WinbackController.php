<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\Env;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\SmsService;
use App\Services\WinbackService;

/**
 * 30-day win-back sequence (build 20261213l): owner settings + tracking
 * dashboard under /dashboard/automations/winback, promo-code validate /
 * redeem for owner + staff, and the inbound SMS webhook (STOP/HELP).
 */
class WinbackController
{
    private function biz(): array { return Middleware::requireOwner(); }

    // ---------- Owner: settings + tracking (GROWTH+) ----------
    public function index(): void
    {
        $biz = $this->biz();
        Middleware::guardFeature((int)$biz['id'], 'automations', 'Win-back sequence', 'winback');
        $settings = WinbackService::ensureSettings((int)$biz['id']);
        $promo = null;
        $code = trim((string)input('code'));
        if ($code !== '') $promo = WinbackService::lookupPromo((int)$biz['id'], $code);
        View::render('dashboard/winback', [
            'title' => 'Win-back sequence',
            'business' => $biz,
            'settings' => $settings,
            'stats' => WinbackService::stats((int)$biz['id']),
            'previews' => WinbackService::previewMessages($settings, $biz['name']),
            'smsDemo' => SmsService::isDemo(),
            'promo' => $promo,
            'promoCode' => $code,
        ], 'layouts/app');
    }

    public function settingsSave(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        Middleware::guardFeature((int)$biz['id'], 'automations', 'Win-back sequence', 'winback');
        $trigger = int_input('trigger_days', 30);
        if (!WinbackService::validTriggerDays($trigger)) {
            flash('danger', 'Trigger must be 21, 30 or 45 days without a visit.');
            redirect('/dashboard/automations/winback');
        }
        WinbackService::saveSettings((int)$biz['id'], [
            'is_enabled' => input('is_enabled') ? 1 : 0,
            'trigger_days' => $trigger,
            'discount_percent' => int_input('discount_percent', 20),
            'addon_text' => (string)input('addon_text'),
            'menu_item_1' => (string)input('menu_item_1'),
            'menu_item_2' => (string)input('menu_item_2'),
            'quiet_start_hour' => int_input('quiet_start_hour', 11),
            'quiet_end_hour' => int_input('quiet_end_hour', 19),
            'ab_enabled' => input('ab_enabled') ? 1 : 0,
        ]);
        flash('success', 'Win-back settings saved. Cron enrolls quiet customers and sends each step on schedule.');
        redirect('/dashboard/automations/winback');
    }

    // ---------- Promo codes: owner (dashboard) + staff ----------
    public function promoRedeemOwner(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        $this->redeem($biz, '/dashboard/automations/winback');
    }

    public function staffPromo(): void
    {
        Middleware::requireRole(['staff', 'owner']);
        $biz = Auth::business();
        if (!$biz) { flash('warning', 'No business assigned to your account.'); redirect('/login'); }
        $promo = null;
        $code = trim((string)input('code'));
        if ($code !== '') $promo = WinbackService::lookupPromo((int)$biz['id'], $code);
        View::render('staff/promo', [
            'title' => 'Redeem promo code',
            'business' => $biz,
            'promo' => $promo,
            'promoCode' => $code,
            'result' => $_SESSION['promo_result'] ?? null,
        ], 'layouts/staff');
        unset($_SESSION['promo_result']);
    }

    public function staffPromoRedeem(): void
    {
        Csrf::guard();
        Middleware::requireRole(['staff', 'owner']);
        $biz = Auth::business();
        if (!$biz) { flash('warning', 'No business assigned to your account.'); redirect('/login'); }
        Middleware::guardWritable((int)$biz['id']);
        $this->redeem($biz, '/staff/promo', true);
    }

    private function redeem(array $biz, string $backTo, bool $staffUi = false): void
    {
        $code = strtoupper(trim((string)input('code')));
        $redeemAs = (string)input('redeem_as', 'auto');
        if (!in_array($redeemAs, ['auto', 'discount', 'early_reward'], true)) $redeemAs = 'auto';
        try {
            if ($code === '') throw new \RuntimeException('Enter a promo code first.');
            $result = WinbackService::redeemPromo(
                (int)$biz['id'], $code, (int)Auth::user()['id'], $redeemAs
            );
            $message = $result['redeemed_as'] === 'early_reward'
                ? 'Early reward issued for ' . ($result['customer_name'] ?? 'customer')
                    . ': ' . ($result['reward']['description'] ?? 'reward')
                    . ' (reward code ' . ($result['reward']['code'] ?? '') . '). Code ' . $code . ' is now used.'
                : 'Code ' . $code . ' redeemed: give ' . (int)$result['discount_percent']
                    . '% off this order for ' . ($result['customer_name'] ?? 'the customer') . '.';
            if ($staffUi) $_SESSION['promo_result'] = ['type' => 'success', 'message' => $message];
            else flash('success', $message);
            redirect($backTo);
        } catch (\Throwable $e) {
            if ($staffUi) $_SESSION['promo_result'] = ['type' => 'danger', 'message' => $e->getMessage()];
            else flash('danger', $e->getMessage());
            redirect($backTo . '?code=' . urlencode($code));
        }
    }

    // ---------- Inbound SMS webhook (Twilio-style) ----------
    /**
     * POST /webhooks/sms/inbound with From/Body params. When
     * TWILIO_AUTH_TOKEN (or the existing TWILIO_TOKEN) is configured the
     * X-Twilio-Signature header is verified; otherwise the request is
     * accepted and logged (demo mode). Always answers empty TwiML -
     * HELP/START replies go out through the normal SMS queue.
     */
    public function smsInbound(): void
    {
        $from = (string)($_POST['From'] ?? '');
        $body = (string)($_POST['Body'] ?? '');
        $authToken = (string)(Env::get('TWILIO_AUTH_TOKEN') ?: Env::get('TWILIO_TOKEN') ?: '');
        if ($authToken !== '') {
            $url = app_url('webhooks/sms/inbound');
            $signature = (string)($_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? '');
            if (!WinbackService::twilioSignatureValid($url, $_POST, $signature, $authToken)) {
                error_log('[SMS inbound] rejected: bad Twilio signature from ' . $from);
                http_response_code(403);
                header('Content-Type: text/xml');
                echo '<?xml version="1.0" encoding="UTF-8"?><Response></Response>';
                return;
            }
        } else {
            error_log("[SMS inbound] accepted without signature check (no TWILIO_AUTH_TOKEN): $from: $body");
        }
        try {
            WinbackService::handleInboundSms($from, $body);
        } catch (\Throwable $e) {
            error_log('[SMS inbound] handler failed: ' . $e->getMessage());
        }
        header('Content-Type: text/xml');
        echo '<?xml version="1.0" encoding="UTF-8"?><Response></Response>';
    }
}
