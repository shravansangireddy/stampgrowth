<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\Env;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\AutomationService;
use App\Services\CaseStudyService;
use App\Services\FeedbackService;
use App\Services\GeofenceService;
use App\Services\LoyaltyService;
use App\Services\MailService;
use App\Services\OnboardingService;
use App\Services\PlanService;
use App\Services\ReferralService;
use App\Services\RetentionService;
use App\Services\SmsService;
use App\Services\TierService;
use App\Services\TwilioVerifyService;
use App\Services\UpgradePromptService;

/**
 * Growth features: referrals, upgrade prompts, onboarding checklist,
 * case studies, automations, tiers, feedback, geofence settings,
 * retention dashboard, fast SMS join, business referral landing.
 */
class GrowthController
{
    private function biz(): array { return Middleware::requireOwner(); }
    private function writable(array $biz): void { Middleware::guardWritable((int)$biz['id']); }

    // ---------- Public: business referral landing ----------
    public function referralLanding(array $params): void
    {
        $referrer = DB::one(
            "SELECT * FROM businesses WHERE referral_code=? AND status='active'",
            [strtoupper($params['code'])]
        );
        if (!$referrer) { http_response_code(404); View::render('errors/404', ['title' => 'Referral link not found']); return; }
        ReferralService::recordClick($referrer);
        $_SESSION['referral_code'] = $referrer['referral_code'];
        setcookie('ls_ref', $referrer['referral_code'], [
            'expires' => time() + 30 * 86400, 'path' => '/',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        View::render('marketing/referral', [
            'title' => $referrer['name'] . ' invited you to StampGrowth',
            'metaDescription' => 'Start your free 14-day trial of StampGrowth.',
            'referrer' => $referrer,
        ]);
    }

    // ---------- Owner: upgrade prompt page ----------
    public function upgrade(): void
    {
        $biz = $this->biz();
        $feature = (string)input('feature', 'advanced_stats');
        if (!isset(UpgradePromptService::FEATURE_LABEL[$feature])) $feature = 'advanced_stats';
        UpgradePromptService::logShown((int)$biz['id'], $feature, 'upgrade_page');
        $plans = DB::all('SELECT * FROM plans WHERE is_active=1 ORDER BY sort_order');
        $subscription = PlanService::subscription((int)$biz['id']);
        $usage = PlanService::usage((int)$biz['id']);
        $currentPlanId = (int)($subscription['plan_id'] ?? $usage['plan']['id'] ?? 0);
        $suggested = UpgradePromptService::suggestedPlan($plans, $feature, $currentPlanId);
        View::render('dashboard/upgrade', [
            'title' => 'Upgrade to unlock ' . UpgradePromptService::FEATURE_LABEL[$feature],
            'business' => $biz, 'feature' => $feature,
            'label' => UpgradePromptService::FEATURE_LABEL[$feature],
            'blurb' => UpgradePromptService::FEATURE_BLURB[$feature] ?? null,
            'suggestedPlan' => $suggested,
            'plans' => $plans,
            'subscription' => $subscription, 'usage' => $usage,
        ], 'layouts/app');
    }

    public function upgradeClick(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        $feature = (string)input('feature', 'advanced_stats');
        UpgradePromptService::logClick((int)$biz['id'], $feature);
        $plans = DB::all('SELECT * FROM plans WHERE is_active=1 ORDER BY sort_order');
        $sub = PlanService::subscription((int)$biz['id']);
        $suggested = UpgradePromptService::suggestedPlan($plans, $feature, (int)($sub['plan_id'] ?? 0));
        $planSlug = $suggested['slug'] ?? UpgradePromptService::suggestedPlanSlug($feature);
        redirect('/dashboard/billing?plan=' . urlencode($planSlug) . '&from=upgrade_prompt');
    }

    // ---------- Owner: referrals ----------
    public function referrals(): void
    {
        $biz = $this->biz();
        $code = ReferralService::ensureBusinessCode($biz);
        View::render('dashboard/referrals', [
            'title' => 'Referrals', 'business' => $biz,
            'referralCode' => $code,
            'referralUrl' => app_url('r/' . $code),
            'stats' => ReferralService::businessStats((int)$biz['id']),
            'tracking' => ReferralService::tracking((int)$biz['id']),
            'referredBonus' => ReferralService::referredBonus((int)$biz['id']),
            'credits' => self::safeAll(
                'SELECT rc.*, b.name AS referred_name FROM referral_credits rc
                 JOIN businesses b ON b.id=rc.referred_business_id
                 WHERE rc.referrer_business_id=? ORDER BY rc.id DESC',
                [(int)$biz['id']]
            ),
            'referred' => DB::all(
                "SELECT b.name, b.created_at, s.status AS sub_status
                 FROM businesses b LEFT JOIN subscriptions s ON s.business_id=b.id
                 WHERE b.referred_by_business_id=? ORDER BY b.created_at DESC",
                [(int)$biz['id']]
            ),
            'customerReferrals' => self::safeAll(
                "SELECT cr.*, r.name AS referrer_name, f.name AS referred_name
                 FROM customer_referrals cr
                 JOIN customers r ON r.id=cr.referrer_customer_id
                 JOIN customers f ON f.id=cr.referred_customer_id
                 WHERE cr.business_id=? ORDER BY cr.id DESC LIMIT 50",
                [(int)$biz['id']]
            ),
        ], 'layouts/app');
    }

    // ---------- Owner: onboarding checklist ----------
    public function checklist(): void
    {
        $biz = $this->biz();
        View::render('dashboard/checklist', [
            'title' => 'Getting started', 'business' => $biz,
            'checklist' => OnboardingService::checklist($biz),
            'drip' => self::safeAll(
                'SELECT * FROM drip_emails WHERE business_id=? ORDER BY day_offset',
                [(int)$biz['id']]
            ),
        ], 'layouts/app');
    }

    public function checklistDismiss(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        OnboardingService::ensureChecklist((int)$biz['id']);
        try {
            DB::update('onboarding_checklist', ['dismissed_at' => date('Y-m-d H:i:s')], 'business_id=?', [(int)$biz['id']]);
        } catch (\Throwable $e) {}
        flash('success', 'Checklist hidden. You can reopen it from Getting started in the menu.');
        redirect('/dashboard');
    }

    // ---------- Owner: case study ----------
    public function caseStudy(): void
    {
        $biz = $this->biz();
        $metrics = CaseStudyService::metrics((int)$biz['id']);
        $existing = null;
        try {
            $existing = DB::one('SELECT * FROM case_studies WHERE business_id=? ORDER BY id DESC LIMIT 1', [(int)$biz['id']]);
        } catch (\Throwable $e) {}
        View::render('dashboard/case_study', [
            'title' => 'Your results story', 'business' => $biz,
            'metrics' => $metrics,
            'summary' => $existing['summary'] ?? CaseStudyService::summaryText($biz, $metrics),
            'caseStudy' => $existing,
        ], 'layouts/app');
    }

    public function caseStudySave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $metrics = CaseStudyService::metrics((int)$biz['id']);
        $summary = trim((string)input('summary')) ?: CaseStudyService::summaryText($biz, $metrics);
        $title = trim((string)input('title')) ?: ('How ' . $biz['name'] . ' grew repeat visits');
        $approve = (bool)input('approve');
        $existing = DB::one('SELECT * FROM case_studies WHERE business_id=? ORDER BY id DESC LIMIT 1', [(int)$biz['id']]);
        $data = [
            'title' => $title, 'summary' => $summary,
            'metrics_json' => json_encode($metrics),
            'status' => $approve ? 'pending' : 'draft',
            'owner_approved_at' => $approve ? date('Y-m-d H:i:s') : null,
        ];
        if ($existing && $existing['status'] !== 'published') {
            DB::update('case_studies', $data, 'id=?', [(int)$existing['id']]);
        } elseif (!$existing) {
            $slug = slugify($biz['name']) . '-results';
            $base = $slug; $i = 2;
            while (DB::one('SELECT id FROM case_studies WHERE slug=?', [$slug])) $slug = $base . '-' . $i++;
            DB::insert('case_studies', array_merge($data, [
                'business_id' => (int)$biz['id'], 'slug' => $slug,
            ]));
        }
        flash('success', $approve
            ? 'Thanks! Your results story was sent for approval and may appear as a testimonial.'
            : 'Draft saved.');
        redirect('/dashboard/case-study');
    }

    // ---------- Owner: automations (GROWTH+) ----------
    public function automations(): void
    {
        $biz = $this->biz();
        Middleware::guardFeature((int)$biz['id'], 'automations', 'Automation rules');
        AutomationService::seedForBusiness((int)$biz['id']);
        View::render('dashboard/automations', [
            'title' => 'Automations', 'business' => $biz,
            'rules' => DB::all('SELECT * FROM automation_rules WHERE business_id=? ORDER BY id', [(int)$biz['id']]),
            'runs' => DB::all(
                "SELECT ar.*, c.name AS customer_name, r.name AS rule_name
                 FROM automation_runs ar
                 LEFT JOIN customers c ON c.id=ar.customer_id
                 JOIN automation_rules r ON r.id=ar.rule_id
                 WHERE ar.business_id=? ORDER BY ar.id DESC LIMIT 50",
                [(int)$biz['id']]
            ),
            'triggers' => AutomationService::TRIGGERS,
            'actions' => AutomationService::ACTIONS,
            'smsDemo' => SmsService::isDemo(),
        ], 'layouts/app');
    }

    public function automationSave(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        Middleware::guardFeature((int)$biz['id'], 'automations', 'Automation rules');
        $rule = DB::one('SELECT * FROM automation_rules WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        if (!$rule) { flash('danger', 'Rule not found.'); redirect('/dashboard/automations'); }
        $triggerConfig = json_decode($rule['trigger_config'] ?? '', true) ?: [];
        $actionConfig = json_decode($rule['action_config'] ?? '', true) ?: [];
        if (input('days') !== null && input('days') !== '') $triggerConfig['days'] = max(1, int_input('days'));
        if (input('stamps') !== null && input('stamps') !== '') $actionConfig['stamps'] = max(1, int_input('stamps'));
        if (input('hours') !== null && input('hours') !== '') $actionConfig['hours'] = max(1, int_input('hours'));
        foreach (['subject', 'body', 'title'] as $field) {
            if (input($field) !== null && trim((string)input($field)) !== '') {
                $actionConfig[$field] = trim((string)input($field));
            }
        }
        // Action channel can be switched between sms/email/push.
        $actionType = (string)input('action_type', $rule['action_type']);
        if (!isset(AutomationService::ACTIONS[$actionType])) $actionType = $rule['action_type'];
        try {
            DB::update('automation_rules', [
                'is_enabled' => input('is_enabled') ? 1 : 0,
                'action_type' => $actionType,
                'trigger_config' => json_encode($triggerConfig),
                'action_config' => json_encode($actionConfig),
            ], 'id=?', [(int)$rule['id']]);
            flash('success', 'Automation updated.');
        } catch (\Throwable $e) {
            flash('danger', 'Could not save: another rule already uses that trigger + action combination.');
        }
        redirect('/dashboard/automations');
    }

    // ---------- Owner: tiers ----------
    public function tiers(): void
    {
        $biz = $this->biz();
        TierService::ensureSettings((int)$biz['id']);
        $distribution = ['Bronze' => 0, 'Silver' => 0, 'Gold' => 0];
        try {
            foreach (DB::all('SELECT tier, COUNT(*) AS n FROM customer_tiers WHERE business_id=? GROUP BY tier', [(int)$biz['id']]) as $row) {
                $distribution[$row['tier']] = (int)$row['n'];
            }
        } catch (\Throwable $e) {}
        View::render('dashboard/tiers', [
            'title' => 'Customer tiers', 'business' => $biz,
            'settings' => TierService::settings((int)$biz['id']),
            'distribution' => $distribution,
            'topCustomers' => self::safeAll(
                "SELECT c.name, ct.tier, ct.visits_90d FROM customer_tiers ct
                 JOIN customers c ON c.id=ct.customer_id
                 WHERE ct.business_id=? ORDER BY ct.visits_90d DESC LIMIT 20",
                [(int)$biz['id']]
            ),
        ], 'layouts/app');
    }

    public function tiersSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        TierService::ensureSettings((int)$biz['id']);
        $silver = max(1, int_input('silver_visits', 6));
        $gold = max($silver + 1, int_input('gold_visits', 12));
        DB::update('tier_settings', [
            'silver_visits' => $silver, 'gold_visits' => $gold,
            'bronze_perk' => trim((string)input('bronze_perk')) ?: 'Member stamp card',
            'silver_perk' => trim((string)input('silver_perk')) ?: 'Silver member treats',
            'gold_perk' => trim((string)input('gold_perk')) ?: 'Double stamps for Gold members',
            'silver_multiplier' => max(1, min(3, int_input('silver_multiplier', 1))),
            'gold_multiplier' => max(1, min(3, int_input('gold_multiplier', 2))),
            'is_enabled' => input('is_enabled') ? 1 : 0,
        ], 'business_id=?', [(int)$biz['id']]);
        flash('success', 'Tier settings saved. Tiers recalculate on each stamp and nightly.');
        redirect('/dashboard/tiers');
    }

    // ---------- Owner: feedback ----------
    public function feedback(): void
    {
        $biz = $this->biz();
        $rows = self::safeAll(
            "SELECT f.*, c.name AS customer_name FROM feedback f
             LEFT JOIN customers c ON c.id=f.customer_id
             WHERE f.business_id=? AND f.status='submitted' ORDER BY f.submitted_at DESC LIMIT 100",
            [(int)$biz['id']]
        );
        $rated = array_filter($rows, fn($r) => $r['rating'] !== null);
        $avg = $rated ? round(array_sum(array_column($rated, 'rating')) / count($rated), 2) : 0;
        View::render('dashboard/feedback', [
            'title' => 'Customer feedback', 'business' => $biz,
            'feedback' => $rows, 'avgRating' => $avg,
            'googleReviewUrl' => FeedbackService::googleReviewUrl($biz),
        ], 'layouts/app');
    }

    // ---------- Owner: geofence settings (PREMIUM) ----------
    public function geofence(): void
    {
        $biz = $this->biz();
        Middleware::guardFeature((int)$biz['id'], 'geofence', 'Nearby-customer notifications');
        View::render('dashboard/geofence', [
            'title' => 'Nearby notifications', 'business' => $biz,
            'settings' => GeofenceService::settings((int)$biz['id']),
            'locations' => DB::all('SELECT * FROM locations WHERE business_id=? AND is_active=1', [(int)$biz['id']]),
            'pushes30d' => (int)(function () use ($biz) {
                try {
                    return DB::scalar('SELECT COUNT(*) FROM geofence_push_log WHERE business_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)', [(int)$biz['id']]);
                } catch (\Throwable $e) { return 0; }
            })(),
        ], 'layouts/app');
    }

    public function geofenceSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        Middleware::guardFeature((int)$biz['id'], 'geofence', 'Nearby-customer notifications');
        $slow = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
            if (input($day . '_enabled')) {
                $slow[$day] = [
                    max(0, min(23, int_input($day . '_start', 14))),
                    max(0, min(23, int_input($day . '_end', 17))),
                ];
            }
        }
        $data = [
            'is_enabled' => input('is_enabled') ? 1 : 0,
            'radius_m' => max(50, min(5000, int_input('radius_m', 500))),
            'slow_hours_json' => json_encode($slow),
            'message' => trim((string)input('message')) ?: 'You are nearby — pop in and collect a stamp!',
        ];
        $existing = GeofenceService::settings((int)$biz['id']);
        if ($existing) DB::update('geofence_settings', $data, 'business_id=?', [(int)$biz['id']]);
        else DB::insert('geofence_settings', array_merge($data, ['business_id' => (int)$biz['id']]));
        flash('success', 'Nearby notification settings saved. Customers get at most 1 push per week, only in slow hours.');
        redirect('/dashboard/geofence');
    }

    // ---------- Owner: retention dashboard (GROWTH+) ----------
    public function retention(): void
    {
        $biz = $this->biz();
        Middleware::guardFeature((int)$biz['id'], 'retention_dashboard', 'Retention dashboard');
        View::render('dashboard/retention', [
            'title' => 'Retention', 'business' => $biz,
            'retention' => RetentionService::dashboard((int)$biz['id'], max(7, int_input('churn_days', 30))),
            'churnDays' => max(7, int_input('churn_days', 30)),
        ], 'layouts/app');
    }

    public function retentionCsv(): void
    {
        $biz = $this->biz();
        Middleware::guardFeature((int)$biz['id'], 'retention_dashboard', 'Retention dashboard');
        $data = RetentionService::dashboard((int)$biz['id'], max(7, int_input('churn_days', 30)));
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="retention-churn-risk.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Name', 'Email', 'Phone', 'Last visit', 'Days quiet', 'Total visits']);
        foreach ($data['churn_risk'] as $row) {
            fputcsv($out, [$row['name'], $row['email'], $row['phone'], $row['last_visit_at'], $row['days_quiet'], $row['total_visits']]);
        }
        fclose($out);
        exit;
    }

    // ---------- Public: post-redemption feedback ----------
    public function feedbackForm(array $params): void
    {
        $feedback = self::feedbackByToken($params['token']);
        if (!$feedback) { http_response_code(404); View::render('errors/404', ['title' => 'Link not found']); return; }
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$feedback['business_id']]);
        View::render('customer/feedback', [
            'title' => 'How was your visit?', 'business' => $biz, 'feedback' => $feedback,
        ], 'layouts/wallet');
    }

    public function feedbackSubmit(array $params): void
    {
        Csrf::guard();
        $feedback = self::feedbackByToken($params['token']);
        if (!$feedback) { http_response_code(404); echo 'Link not found.'; return; }
        if ($feedback['status'] === 'submitted') {
            flash('info', 'Thanks — you already rated this visit.');
            redirect('/wallet');
        }
        $rating = max(1, min(5, int_input('rating', 5)));
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$feedback['business_id']]);
        $route = FeedbackService::routeForRating($rating);
        DB::update('feedback', [
            'rating' => $rating,
            'comment' => trim((string)input('comment')) ?: null,
            'status' => 'submitted',
            'is_private' => $route === 'private' ? 1 : 0,
            'submitted_at' => date('Y-m-d H:i:s'),
        ], 'id=?', [(int)$feedback['id']]);
        $feedback = array_merge($feedback, ['rating' => $rating, 'comment' => trim((string)input('comment'))]);
        if ($route === 'private') {
            FeedbackService::alertOwner($feedback, $biz);
            View::render('customer/feedback_thanks', [
                'title' => 'Thanks for telling us', 'business' => $biz, 'rating' => $rating, 'googleUrl' => null,
            ], 'layouts/wallet');
            return;
        }
        $googleUrl = FeedbackService::googleReviewUrl($biz);
        if ($googleUrl) {
            DB::update('feedback', ['redirected_to_google' => 1], 'id=?', [(int)$feedback['id']]);
        }
        View::render('customer/feedback_thanks', [
            'title' => 'Thank you!', 'business' => $biz, 'rating' => $rating, 'googleUrl' => $googleUrl,
        ], 'layouts/wallet');
    }

    private static function feedbackByToken(string $token): ?array
    {
        try {
            return DB::one('SELECT * FROM feedback WHERE token=?', [$token]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ---------- Public: 10-second SMS join ----------
    public function fastJoin(array $params): void
    {
        $biz = DB::one("SELECT * FROM businesses WHERE slug=? AND status='active'", [$params['slug']]);
        if (!$biz) { http_response_code(404); View::render('errors/404', ['title' => 'Business not found']); return; }
        if (!empty($_GET['ref'])) $_SESSION['customer_ref_code'] = strtoupper((string)$_GET['ref']);
        $program = LoyaltyService::program((int)$biz['id']);
        $card = null;
        $customer = Auth::customer();
        if ($customer && $program) {
            $card = DB::one("SELECT * FROM cards WHERE business_id=? AND customer_id=? AND program_id=? AND status='active' ORDER BY id DESC LIMIT 1",
                [(int)$biz['id'], (int)$customer['id'], (int)$program['id']]);
        }
        View::render('customer/fast_join', [
            'title' => 'Join ' . $biz['name'] . ' in 10 seconds',
            'business' => $biz,
            'program' => $program,
            'design' => \App\Services\CardDesignService::design($biz),
            'card' => $card,
            'step' => (($_SESSION['sms_join']['business_id'] ?? null) === (int)$biz['id']) ? 'verify' : 'phone',
            'phone' => $_SESSION['sms_join']['phone'] ?? '',
            'smsDemo' => SmsService::isDemo() && !TwilioVerifyService::configured(),
            // Verify codes live 10 minutes, ours 15 — say the true one.
            'codeMinutes' => (($_SESSION['sms_join']['provider'] ?? (TwilioVerifyService::configured() ? 'verify' : 'sms')) === 'verify')
                ? TwilioVerifyService::CODE_MINUTES : 15,
        ], 'layouts/wallet');
    }

    public function fastJoinSend(array $params): void
    {
        Csrf::guard();
        $biz = DB::one("SELECT * FROM businesses WHERE slug=? AND status='active'", [$params['slug']]);
        if (!$biz) { http_response_code(404); echo 'Business not found.'; return; }
        $phone = SmsService::normalizePhone((string)input('phone'));
        if (!SmsService::isValidPhone($phone)) {
            flash('danger', 'Please enter a valid mobile number.');
            redirect('/join/' . $biz['slug']);
        }
        if (!input('consent')) {
            flash('danger', 'Please tick the box so we can text your code and stamp updates.');
            redirect('/join/' . $biz['slug']);
        }
        // Rate limit: max 3 codes per phone per hour, plus a 45-second
        // resend cooldown so the code already in flight gets a chance.
        // Age is computed in SQL so DB and PHP timezones can't disagree.
        $recent = DB::one(
            "SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS last_age
             FROM otp_codes WHERE phone=? AND purpose='sms_join' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$phone]
        );
        $provider = TwilioVerifyService::configured() ? 'verify' : 'sms';
        $lastAge = isset($recent['last_age']) && $recent['last_age'] !== null ? (int)$recent['last_age'] : PHP_INT_MAX;
        if ($lastAge < 45) {
            $_SESSION['sms_join'] = [
                'business_id' => (int)$biz['id'], 'phone' => $phone,
                'name' => trim((string)input('name')) ?: ($_SESSION['sms_join']['name'] ?? ''),
                'provider' => $_SESSION['sms_join']['provider'] ?? $provider,
            ];
            flash('info', 'A code for ' . $phone . ' was just sent. Give it a moment — you can ask for another in ' . max(1, 45 - $lastAge) . ' seconds.');
            redirect('/join/' . $biz['slug']);
        }
        if ((int)($recent['n'] ?? 0) >= 3) {
            flash('danger', 'Too many codes requested. Please wait an hour and try again, or join with email below.');
            redirect('/join/' . $biz['slug']);
        }

        if ($provider === 'verify') {
            // Twilio Verify (20261218b): Twilio generates and texts the
            // code under its own template, which is what makes this work
            // on a trial account at all — custom bodies get 572006.
            $result = TwilioVerifyService::start($phone);
            AuditService::log('sms_join.verify_' . (!empty($result['sent']) ? 'sent' : 'refused'),
                (int)$biz['id'], null, null, [
                    'phone_last4' => substr($phone, -4), 'kind' => $result['kind'],
                    'error_code' => $result['error_code'], 'status' => $result['status'],
                ]);
            if (empty($result['sent'])) {
                // No marker row: a refusal shouldn't burn one of the
                // customer's three codes an hour. Twilio's own send caps
                // still bound anyone hammering this.
                unset($_SESSION['sms_join']);
                flash('danger', TwilioVerifyService::customerMessage((string)$result['kind'], $phone));
                redirect('/join/' . $biz['slug']);
            }
            // Marker only, so the rate limit above can count it. The hash
            // is of random bytes, not a code — we never see the code.
            DB::insert('otp_codes', [
                'phone' => $phone, 'code_hash' => hash('sha256', random_bytes(32)), 'purpose' => 'sms_join',
                'expires_at' => date('Y-m-d H:i:s', time() + TwilioVerifyService::CODE_MINUTES * 60),
            ]);
            $_SESSION['sms_join'] = [
                'business_id' => (int)$biz['id'], 'phone' => $phone,
                'name' => trim((string)input('name')), 'provider' => 'verify', 'sent_at' => time(),
            ];
            flash('success', 'We texted a 6-digit code to ' . $phone . '. It works for '
                . TwilioVerifyService::CODE_MINUTES . ' minutes.');
            redirect('/join/' . $biz['slug']);
        }

        // Fallback: no Verify Service configured, so our own code goes
        // through sms_queue exactly as before.
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::insert('otp_codes', [
            'phone' => $phone, 'code_hash' => hash('sha256', $code), 'purpose' => 'sms_join',
            'expires_at' => date('Y-m-d H:i:s', time() + 900),
        ]);
        $sms = SmsService::queueAndSendResult($phone,
            'Your ' . $biz['name'] . ' loyalty code is ' . $code . ' (valid 15 minutes).',
            (int)$biz['id'], null, 'sms_join', null);
        $_SESSION['sms_join'] = [
            'business_id' => (int)$biz['id'], 'phone' => $phone,
            'name' => trim((string)input('name')), 'provider' => 'sms', 'sent_at' => time(),
        ];
        if (SmsService::isDemo() && is_demo_mode()) {
            flash('info', "Demo mode (no Twilio keys): your code is $code — it was queued in the SMS log.");
        } elseif (SmsService::isDemo()) {
            flash('info', 'SMS is in demo mode on this site; your code was logged. Ask staff for help joining.');
        } elseif (!empty($sms['sent'])) {
            flash('success', 'We texted a 6-digit code to ' . $phone . '. It works for 15 minutes.');
        } elseif ((int)($sms['error_code'] ?? 0) === 21608) {
            unset($_SESSION['sms_join']);
            flash('danger', 'Our texting service is still in trial mode and can only message verified numbers, so it cannot text ' . $phone . ' yet. Please join with email below instead — the shop needs to verify numbers or upgrade Twilio to enable SMS for everyone.');
        } elseif ((int)($sms['error_code'] ?? 0) === 572006) {
            unset($_SESSION['sms_join']);
            flash('danger', 'Our texting service is still in trial mode, and Twilio trials only send Twilio\'s own sample texts — not a code we can check. Please join with email below instead.');
        } elseif (!empty($sms['permanent'])) {
            unset($_SESSION['sms_join']);
            flash('danger', 'Our texting service could not message that number. Please check the number, or join with email below.');
        } else {
            flash('danger', 'Your code is ready, but the texting service did not accept it just now. We will retry automatically for a few minutes; joining with email is faster if it does not arrive.');
        }
        redirect('/join/' . $biz['slug']);
    }

    public function fastJoinVerify(array $params): void
    {
        Csrf::guard();
        $biz = DB::one("SELECT * FROM businesses WHERE slug=? AND status='active'", [$params['slug']]);
        if (!$biz) { http_response_code(404); echo 'Business not found.'; return; }
        $phone = SmsService::normalizePhone((string)input('phone', $_SESSION['sms_join']['phone'] ?? ''));
        $code = trim((string)input('code'));
        $provider = $_SESSION['sms_join']['provider']
            ?? (TwilioVerifyService::configured() ? 'verify' : 'sms');
        if ($provider === 'verify' && TwilioVerifyService::configured()) {
            // Twilio holds the code, the expiry and the guess cap. Only an
            // explicit 'approved' gets past here; a wrong code comes back
            // 200 'pending', which is exactly the trap to avoid.
            $check = TwilioVerifyService::check($phone, $code);
            AuditService::log('sms_join.verify_check', (int)$biz['id'], null, null, [
                'phone_last4' => substr($phone, -4), 'kind' => $check['kind'],
                'error_code' => $check['error_code'], 'status' => $check['status'],
            ]);
            if (empty($check['approved'])) {
                flash('danger', TwilioVerifyService::customerMessage((string)$check['kind'], $phone));
                redirect('/join/' . $biz['slug']);
            }
        } else {
            $rows = DB::all("SELECT * FROM otp_codes WHERE phone=? AND purpose='sms_join' AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 5", [$phone]);
            $row=null; foreach($rows as $r){ if((int)$r['attempts']<5 && hash_equals((string)$r['code_hash'],hash('sha256',$code))){$row=$r;break;} }
            if (!$row) {
                if ($rows) DB::query('UPDATE otp_codes SET attempts=attempts+1 WHERE id=?', [(int)$rows[0]['id']]);
                flash('danger', $rows ? 'That code does not match. Check the newest text, or ask for a new code.' : 'That code has expired. Please ask for a new code.');
                redirect('/join/' . $biz['slug']);
            }
        }
        DB::query("UPDATE otp_codes SET used_at=NOW() WHERE phone=? AND purpose='sms_join' AND used_at IS NULL", [$phone]);

        // Find-or-create customer by phone, then a linked user for the wallet.
        $customer = DB::one('SELECT * FROM customers WHERE phone=? ORDER BY id LIMIT 1', [$phone]);
        $name = trim((string)($_SESSION['sms_join']['name'] ?? '')) ?: 'Loyalty member';
        if (!$customer) {
            $id = DB::insert('customers', [
                'name' => $name, 'phone' => $phone, 'consent' => 1, 'sms_consent' => 1,
                'unsubscribe_token' => bin2hex(random_bytes(24)),
            ]);
            $customer = DB::one('SELECT * FROM customers WHERE id=?', [$id]);
        } else {
            DB::update('customers', ['sms_consent' => 1, 'consent' => 1], 'id=?', [(int)$customer['id']]);
        }
        ReferralService::ensureCustomerCode($customer);
        $user = $customer['user_id']
            ? DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [(int)$customer['user_id']])
            : null;
        if (!$user) {
            $roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='customer'");
            $email = $customer['email'] ?: ('sms-' . preg_replace('/\D/', '', $phone) . '@loyaltystamp.local');
            $existingUser = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=?', [$email]);
            if ($existingUser) {
                $user = $existingUser;
            } else {
                $userId = DB::insert('users', [
                    'role_id' => $roleId, 'name' => $customer['name'], 'email' => $email, 'phone' => $phone,
                ]);
                $user = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$userId]);
            }
            DB::update('customers', ['user_id' => (int)$user['id']], 'id=?', [(int)$customer['id']]);
        }
        Auth::login($user);
        LoyaltyService::ensureMembership((int)$biz['id'], (int)$customer['id']);
        if (!empty($_SESSION['customer_ref_code'])) {
            ReferralService::attributeCustomerJoin((int)$biz['id'], (int)$customer['id'], $_SESSION['customer_ref_code']);
            unset($_SESSION['customer_ref_code']);
        }
        unset($_SESSION['sms_join']);
        $program = LoyaltyService::program((int)$biz['id']);
        $welcome = $program ? (int)$program['welcome_bonus'] : 0;
        flash('success', 'Welcome to ' . $biz['name'] . '! Your card is ready'
            . ($welcome > 0 ? ' with ' . $welcome . ' welcome stamp' . ($welcome === 1 ? '' : 's') : '') . '.');
        redirect('/join/' . $biz['slug'] . '/done');
    }

    /** After phone verify: card preview + Add to Wallet buttons. */
    public function joinDone(array $params): void
    {
        $biz = DB::one("SELECT * FROM businesses WHERE slug=? AND status='active'", [$params['slug']]);
        if (!$biz) { http_response_code(404); View::render('errors/404', ['title' => 'Business not found']); return; }
        $customer = Auth::customer();
        if (!$customer) redirect('/join/' . $biz['slug']);
        $program = LoyaltyService::program((int)$biz['id']);
        $card = $program ? LoyaltyService::activeCard((int)$biz['id'], (int)$customer['id'], $program) : null;
        View::render('customer/join_done', [
            'title' => 'Your ' . $biz['name'] . ' card is ready',
            'business' => $biz,
            'program' => $program,
            'design' => \App\Services\CardDesignService::design($biz),
            'card' => $card,
            'customer' => $customer,
            'vapidPublicKey' => Env::get('VAPID_PUBLIC_KEY', ''),
        ], 'layouts/wallet');
    }

    private static function safeAll(string $sql, array $params = []): array
    {
        try {
            return DB::all($sql, $params);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
