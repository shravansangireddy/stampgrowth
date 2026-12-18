<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\Env;
use App\Core\View;
use App\Services\MailService;
use App\Services\CaseStudyService;
use App\Services\CrmService;
use App\Services\GrowthData;
use App\Services\ReferralService;
use App\Services\RoiService;
use App\Services\ComparisonData;

class HomeController
{
    private function plans(): array
    {
        try {
            $plans = DB::all('SELECT * FROM plans WHERE is_active=1 ORDER BY sort_order, price_monthly');
            foreach ($plans as &$plan) {
                $plan['features'] = DB::all('SELECT * FROM plan_features WHERE plan_id=? AND feature_value<>\'0\' ORDER BY id', [(int)$plan['id']]);
            }
            return $plans;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function home(): void
    {
        View::render('marketing/home', [
            'title' => 'StampGrowth — Digital stamp cards, no app download',
            'metaDescription' => 'StampGrowth turns paper punch cards into a mobile web loyalty card. Customers collect stamps with a QR scan — no app to download. 14-day free trial.',
            'plans' => $this->plans(),
            'testimonials' => CaseStudyService::published(3),
            'nichePages' => GrowthData::nichePages(),
        ]);
    }

    public function features(): void
    {
        View::render('marketing/features', [
            'title' => 'Digital Loyalty Card Features — Win-Back, Referrals, Reviews | StampGrowth',
            'metaDescription' => '94 features: QR stamp cards with no app download, milestone alerts, an 8-step win-back sequence, Google review routing, referrals, campaigns and an API.',
            'nichePages' => GrowthData::nichePages(),
        ]);
    }

    /** Public referral program page: they get 1 month free, you get 6. */
    public function referralProgram(): void
    {
        $growthPrice = 29.99;
        try {
            $growth = DB::one("SELECT price_monthly FROM plans WHERE slug='growth' AND is_active=1");
            if ($growth && (float)$growth['price_monthly'] > 0) {
                $growthPrice = (float)$growth['price_monthly'];
            }
        } catch (\Throwable $e) { /* marketing page must render without DB */ }
        $examples = array_map(
            fn(int $n) => ReferralService::bonusExample($n, $growthPrice),
            [1, 2, 4]
        );
        View::render('marketing/referral_program', [
            'title' => 'Referral Program — Get 6 Months Free | StampGrowth',
            'metaDescription' => 'Refer a business to StampGrowth: they get 1 month free (44-day trial), you get 6 months free after their first package payment. Track every bonus in your dashboard.',
            'growthPrice' => $growthPrice,
            'examples' => $examples,
            'isOwner' => Auth::role() === 'owner',
        ]);
    }

    /** Honest Google Maps positioning page (review flow, no ranking claims). */
    public function googleMaps(): void
    {
        View::render('marketing/google_maps', [
            'title' => 'Google Maps positioning — StampGrowth',
            'metaDescription' => 'Turn happy regulars into Google reviews: post-reward feedback routing, Maps links and nearby notifications. No ranking guarantees — just more genuine reviews.',
        ]);
    }

    public function pricing(): void
    {
        View::render('marketing/pricing', [
            'title' => 'Stamp Card App Pricing from $9.99/mo | StampGrowth',
            'metaDescription' => 'LITE $9.99, GROWTH $29.99, PREMIUM $79.99 a month. 14-day trial with $0 today — your card is charged only if you stay. Quarterly saves 10%, yearly gives 2 months free.',
            'plans' => $this->plans(),
            'founding' => GrowthData::foundingOffer(),
        ]);
    }

    /** ROI calculator JSON (server-side math mirrors the pricing-page JS). */
    public function roi(): void
    {
        $plan = DB::one('SELECT * FROM plans WHERE slug=? AND is_active=1', [(string)input('plan', 'growth')])
            ?? DB::one("SELECT * FROM plans WHERE slug='growth'");
        $interval = \App\Services\CardDesignService::normalizeInterval((string)input('interval'));
        $cost = $plan ? \App\Services\CardDesignService::monthlyEquivalent($plan, $interval) : 0;
        json_response([
            'plan' => $plan['slug'] ?? null,
            'interval' => $interval,
            'plan_cost_monthly' => round($cost, 2),
            'result' => RoiService::calculate(
                (float)input('avg_order', 12), int_input('visits', 800),
                (float)input('uplift', 15), $cost
            ),
        ]);
    }

    /** DB-driven niche landing page /for/{slug}. */
    public function niche(array $params): void
    {
        $page = GrowthData::nichePage($params['slug']);
        if (!$page) { http_response_code(404); View::render('errors/404', ['title' => 'Page not found']); return; }
        View::render('marketing/niche', [
            'title' => $page['title'] . ' — StampGrowth',
            'metaDescription' => $page['subheadline'] ?: $page['headline'],
            'page' => $page,
            'plans' => $this->plans(),
            'founding' => GrowthData::foundingOffer(),
        ]);
    }

    public function faq(): void
    {
        View::render('marketing/faq', ['title' => 'Digital Stamp Card FAQ — Trials, Stamps, Billing | StampGrowth', 'metaDescription' => 'Do customers need an app? How do stamps, the 14-day trial, referrals and cancellation work? Straight answers about StampGrowth.']);
    }

    public function contact(): void
    {
        View::render('marketing/contact', ['title' => 'Contact StampGrowth — Talk to a Human', 'metaDescription' => 'Questions about digital stamp cards for your shop? Message the StampGrowth team; we usually reply within one business day.']);
    }

    public function contactSubmit(): void
    {
        Csrf::guard();
        $name = trim((string)input('name'));
        $email = trim((string)input('email'));
        $subject = trim((string)input('subject'));
        $message = trim((string)input('message'));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
            flash('danger', 'Please fill in your name, a valid email and a message.');
            redirect('/contact');
        }
        DB::insert('contact_messages', ['name' => $name, 'email' => $email, 'subject' => $subject, 'message' => $message]);
        CrmService::upsertLead([
            'name' => $name, 'email' => $email, 'source' => 'contact_form', 'status' => 'lead',
            'notes' => ($subject ? $subject . ': ' : '') . $message,
        ]);
        $admin = trim((string)Env::get('CONTACT_EMAIL', ''));
        if (!filter_var($admin, FILTER_VALIDATE_EMAIL)) $admin = 'stampgrowth@gmail.com';
        $subj = $subject ?: 'New message';
        // Admin copy: Reply-To is the submitter so Reply goes to them, not to us.
        MailService::queue($admin, 'Contact form: ' . $subj,
            MailService::wrap('<p><strong>' . e($name) . '</strong> (' . e($email) . ') wrote:</p><p>' . nl2br(e($message)) . '</p>'),
            'StampGrowth', 'contact', null, null, null, $email, $name);
        // Submitter confirmation copy (previously missing — a test submitted
        // as stampgrowth@gmail.com therefore never arrived there).
        if (strcasecmp($email, $admin) !== 0) {
            MailService::queue($email, 'We received your message — StampGrowth',
                MailService::wrap('<p>Hi ' . e($name) . ',</p><p>Thanks for contacting StampGrowth. We received your message'
                    . ($subject ? ' about &ldquo;' . e($subject) . '&rdquo;' : '')
                    . ' and usually reply within one business day.</p><p>Your message:</p><blockquote>' . nl2br(e($message)) . '</blockquote>'),
                $name, 'contact', null, null, null, $admin, 'StampGrowth');
        }
        flash('success', 'Thanks! Your message has been sent — we usually reply within one business day.');
        redirect('/contact');
    }

    public function terms(): void
    {
        View::render('marketing/terms', ['title' => 'Terms of Service | StampGrowth', 'metaDescription' => 'The terms that govern StampGrowth subscriptions, trials, billing, referrals and acceptable use.']);
    }

    public function privacy(): void
    {
        View::render('marketing/privacy', ['title' => 'Privacy Policy | StampGrowth', 'metaDescription' => 'What customer and business data StampGrowth holds, why, and how to export or delete it.']);
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');
        $urls = ['', 'features', 'pricing', 'compare', 'referral-program', 'google-maps', 'faq', 'contact', 'signup', 'terms', 'privacy', 'api-docs', 'mcp-docs'];
        foreach (array_keys(ComparisonData::all()) as $slug) $urls[] = 'compare/' . $slug;
        try {
            // Store join pages (/b/{slug}) are QR destinations carrying
            // noindex, so listing them here would contradict the page.
            foreach (GrowthData::nichePages() as $n) $urls[] = 'for/' . $n['slug'];
        } catch (\Throwable $e) {}
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $prio = $u === '' ? '1.0' : (in_array($u, ['pricing','features','signup'], true) ? '0.9' : (str_starts_with($u, 'for/') || str_starts_with($u, 'compare') ? '0.8' : '0.6'));
            echo '  <url><loc>' . e($u === '' ? rtrim(app_url(''), '/') . '/' : app_url($u)) . '</loc><lastmod>' . date('Y-m-d') . '</lastmod><changefreq>weekly</changefreq><priority>' . $prio . '</priority></url>' . "\n";
        }
        echo '</urlset>';
    }

    public function compareIndex(): void
    {
        View::render('marketing/compare_index', [
            'title' => 'StampGrowth vs Loopy Loyalty, Stamp Me & Square Loyalty',
            'metaDescription' => 'Honest comparisons of digital stamp card tools: pricing, wallet passes, POS integration, win-back automation and referrals — including where competitors win.',
            'comparisons' => ComparisonData::all(),
        ]);
    }

    public function compare(array $params): void
    {
        $c = ComparisonData::get($params['slug']);
        if (!$c) { http_response_code(404); View::render('errors/404', ['title' => 'Page not found']); return; }
        $others = ComparisonData::all();
        unset($others[$params['slug']]);
        View::render('marketing/compare', [
            'title' => 'StampGrowth vs ' . $c['name'] . ' — Pricing & Features Compared',
            'metaDescription' => 'StampGrowth from $9.99/mo vs ' . $c['name'] . ' (' . $c['their_price'] . '). Feature-by-feature, with an honest list of where ' . $c['name'] . ' is better today.',
            'c' => $c, 'others' => $others,
        ]);
    }

    public function apiDocs(): void
    {
        View::render('marketing/api_docs', ['title' => 'Loyalty API Documentation | StampGrowth', 'metaDescription' => 'REST API for customers, stamps, rewards and programs, with hashed keys, rate limits and webhooks. Included with PREMIUM.']);
    }

    public function mcpDocs(): void
    {
        View::render('marketing/mcp_docs', ['title' => 'Ask Your Loyalty Data Questions — MCP Server | StampGrowth', 'metaDescription' => 'Connect Claude or Muse to your StampGrowth shop and ask who is going quiet, which hours are slowest, and how regulars are returning. Read-only, included with PREMIUM.']);
    }
}
