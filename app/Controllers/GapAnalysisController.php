<?php
namespace App\Controllers;

use App\Core\DB;
use App\Core\Env;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\CryptoService;
use App\Services\GoogleBusinessService;
use App\Services\AiReplyService;
use App\Services\WalletPassService;
use App\Services\SmsService;

/**
 * Gap Analysis admin dashboard (build 20261229e).
 *
 * Tracks the 11 gap items from the StampGrowth vs TapFive competitive
 * analysis with live status checks against the actual codebase and
 * configuration. This is the operator's single-glance answer to "where
 * do we stand against TapFive right now?"
 *
 * The page is read-only: it checks env vars, database tables, and file
 * presence, then reports. No settings are changed from here. Each item
 * links to the admin page where the operator can act on it.
 */
class GapAnalysisController
{
    private function guard(): array { return Middleware::requireRole(['super_admin']); }

    public function index(): void
    {
        $this->guard();

        $items = [
            $this->checkGoogleApiApproval(),
            $this->checkWalletPasses(),
            $this->checkSmsProduction(),
            $this->checkHardwarePricing(),
            $this->checkFreeTier(),
            $this->checkResellerEngine(),
            $this->checkPublicApiDocs(),
            $this->checkLoyaltyRetention(),
            $this->checkCustomBranding(),
            $this->checkComplianceGuardrails(),
            $this->checkComparisonPage(),
        ];

        // Summary counts
        $ready = 0; $inProgress = 0; $blocked = 0;
        foreach ($items as $item) {
            if ($item['status'] === 'ready') $ready++;
            elseif ($item['status'] === 'in_progress') $inProgress++;
            else $blocked++;
        }

        View::render('admin/gap_analysis', [
            'title' => 'Gap Analysis — StampGrowth vs TapFive',
            'items' => $items,
            'ready' => $ready,
            'inProgress' => $inProgress,
            'blocked' => $blocked,
            'total' => count($items),
        ], 'layouts/admin');
    }

    // ─── Individual gap checks ───────────────────────────────────

    /**
     * 1. Google API approval — live review monitoring + AI replies.
     * Gap: "Production integrations pending (Google API approval)"
     */
    private function checkGoogleApiApproval(): array
    {
        $status = GoogleBusinessService::configuration();
        $aiConfigured = AiReplyService::isConfigured();
        $cryptoReady = CryptoService::keyConfigured();

        $migrationOk = true;
        $connections = 0;
        try {
            $connections = (int)DB::scalar('SELECT COUNT(*) FROM gbp_connections');
        } catch (\Throwable $e) { $migrationOk = false; }

        $enabled = !empty($status['enabled']);
        $clientIdSet = !empty($status['client_id_set']);
        $clientSecretSet = !empty($status['client_secret_set']);

        if ($enabled && $clientIdSet && $clientSecretSet && $cryptoReady && $migrationOk) {
            $state = 'ready';
            $summary = 'Google Business Profile monitoring is live. AI replies: ' . ($aiConfigured ? 'configured' : 'not configured yet');
        } elseif ($clientIdSet && $clientSecretSet) {
            $state = 'in_progress';
            $summary = 'Credentials set. Waiting for Google approval (GOOGLE_GBP_ENABLED=false). ' . ($aiConfigured ? 'AI replies configured.' : 'AI replies not configured.');
        } elseif ($migrationOk && ($clientIdSet || $clientSecretSet)) {
            $state = 'in_progress';
            $summary = 'Partial credentials. Complete GOOGLE_GBP_CLIENT_ID and GOOGLE_GBP_CLIENT_SECRET.';
        } else {
            $state = 'blocked';
            $summary = 'No Google Business Profile credentials configured.';
        }

        return [
            'id' => 'google-api',
            'icon' => '🔗',
            'title' => 'Google API approval — review monitoring + AI replies',
            'gap' => 'StampGrowth lag: Production integrations pending',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'GOOGLE_GBP_ENABLED' => $enabled ? 'true' : 'false',
                'Client ID' => $clientIdSet ? 'Set' : 'Missing',
                'Client Secret' => $clientSecretSet ? 'Set' : 'Missing',
                'APP_KEY (crypto)' => $cryptoReady ? 'Valid' : 'Missing/invalid',
                'Migration 014' => $migrationOk ? 'Run' : 'Not run',
                'AI replies' => $aiConfigured ? 'Configured' : 'Not configured',
                'Connected shops' => (string)$connections,
            ],
            'action_url' => '/admin/google-setup',
            'action_label' => 'Open Google & AI setup',
            'tapfive_advantage' => 'TapFive has live Google review collection via NFC/QR hardware (no API approval needed for collection).',
        ];
    }

    /**
     * 2. Wallet passes — Apple/Google signed passes.
     * Gap: "Wallet Passes — TapFive edge (StampGrowth demo only)"
     */
    private function checkWalletPasses(): array
    {
        $appleReady = WalletPassService::appleConfigured();
        $googleReady = WalletPassService::googleConfigured();

        if ($appleReady && $googleReady) {
            $state = 'ready';
            $summary = 'Both Apple and Google Wallet passes are signed and live.';
        } elseif ($appleReady || $googleReady) {
            $state = 'in_progress';
            $summary = ($appleReady ? 'Apple' : 'Google') . ' Wallet is live. ' . ($appleReady ? 'Google' : 'Apple') . ' is still in demo mode.';
        } else {
            $state = 'blocked';
            $summary = 'Both wallet passes are in demo mode. Signing credentials not configured.';
        }

        return [
            'id' => 'wallet-passes',
            'icon' => '📱',
            'title' => 'Wallet passes — Apple & Google signed',
            'gap' => 'StampGrowth lag: Demo mode only (TapFive has live passes)',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Apple Wallet' => $appleReady ? 'Signed & live' : 'Demo mode (needs APPLE_PASS_TYPE_ID, APPLE_TEAM_ID, APPLE_CERT_PATH)',
                'Google Wallet' => $googleReady ? 'Signed & live' : 'Demo mode (needs GOOGLE_WALLET service account)',
            ],
            'action_url' => '/dashboard/branding',
            'action_label' => 'Wallet config (see .env.example)',
            'tapfive_advantage' => 'TapFive ships live wallet passes with their hardware kits.',
        ];
    }

    /**
     * 3. SMS production — Twilio out of trial mode.
     * Gap: "SMS/Texting — TapFive edge (StampGrowth on trial mode)"
     */
    private function checkSmsProduction(): array
    {
        $isDemo = SmsService::isDemo();
        $verifySid = trim((string)Env::get('TWILIO_VERIFY_SID', ''));

        if (!$isDemo) {
            $state = 'in_progress';
            $summary = 'Twilio credentials are set, but the account is trial-limited: SMS only reaches verified numbers until upgraded.' . ($verifySid ? ' Verify API enabled for join codes.' : '');
        } else {
            $state = 'in_progress';
            $summary = 'Twilio is in demo mode (messages queued, not sent). Set TWILIO_SID, TWILIO_TOKEN, and TWILIO_FROM in .env.';
        }

        // Count queued demo messages
        $queuedDemo = 0;
        try {
            $queuedDemo = (int)DB::scalar("SELECT COUNT(*) FROM sms_queue WHERE status='demo'");
        } catch (\Throwable $e) {}

        return [
            'id' => 'sms-production',
            'icon' => '💬',
            'title' => 'SMS production — Twilio out of trial',
            'gap' => 'StampGrowth lag: SMS on trial/demo mode',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Twilio mode' => $isDemo ? 'Demo (not sending)' : 'Trial-limited (verified numbers only)',
                'TWILIO_SID' => Env::get('TWILIO_SID') ? 'Set' : 'Missing',
                'TWILIO_TOKEN' => Env::get('TWILIO_TOKEN') ? 'Set' : 'Missing',
                'TWILIO_FROM' => Env::get('TWILIO_FROM') ? 'Set' : 'Missing',
                'TWILIO_VERIFY_SID' => $verifySid ? 'Set (recommended)' : 'Missing (join codes use fallback)',
                'Queued demo messages' => (string)$queuedDemo,
            ],
            'action_url' => '/admin/settings',
            'action_label' => 'System settings',
            'tapfive_advantage' => 'TapFive has production SMS for review prompts.',
        ];
    }

    /**
     * 4. Hardware pricing transparency.
     * Gap: "Hardware readiness/pricing — TapFive edge (full Shopify catalog)"
     */
    private function checkHardwarePricing(): array
    {
        $kitsEnabled = trim((string)Env::get('REVIEW_KITS_STRIPE_ENABLED', 'false')) === 'true';

        // Check if review kit products exist
        $productCount = 0;
        try {
            $productCount = (int)DB::scalar('SELECT COUNT(*) FROM review_kit_products');
        } catch (\Throwable $e) {}

        $orderCount = 0;
        try {
            $orderCount = (int)DB::scalar('SELECT COUNT(*) FROM review_kit_orders');
        } catch (\Throwable $e) {}

        if ($kitsEnabled && $productCount > 0) {
            $state = 'ready';
            $summary = "Review kits are live with {$productCount} products. Stripe payment enabled. {$orderCount} orders.";
        } elseif ($productCount > 0) {
            $state = 'in_progress';
            $summary = "{$productCount} kit products defined. Payment is order-request only (REVIEW_KITS_STRIPE_ENABLED=false).";
        } else {
            $state = 'in_progress';
            $summary = 'Review kit ordering exists but no products are defined yet. Customers can request orders.';
        }

        return [
            'id' => 'hardware-pricing',
            'icon' => '📲',
            'title' => 'Hardware & kit pricing transparency',
            'gap' => 'StampGrowth lag: No published hardware pricing (TapFive has full Shopify catalog)',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Kit ordering' => 'Available (order request flow)',
                'Stripe payment' => $kitsEnabled ? 'Enabled' : 'Disabled (order requests only)',
                'Products defined' => (string)$productCount,
                'Orders placed' => (string)$orderCount,
                'Public pricing page' => 'Live at /review-kits (order requests)',
            ],
            'action_url' => '/admin/review-kit-products',
            'action_label' => 'Manage kit products',
            'tapfive_advantage' => 'TapFive has a full Shopify hardware catalog with transparent pricing (cards, stands, lanyards, plates, stickers).',
        ];
    }

    /**
     * 5. Free tier.
     * Gap: "No free tier — TapFive has $0/mo basic"
     */
    private function checkFreeTier(): array
    {
        // Check if a free plan exists in the database
        $freePlan = null;
        try {
            $freePlan = DB::one("SELECT * FROM plans WHERE price_monthly = 0 AND status = 'active' LIMIT 1");
        } catch (\Throwable $e) {}

        if ($freePlan) {
            $state = 'ready';
            $summary = "Free plan exists: {$freePlan['name']} at $0/mo.";
        } else {
            $state = 'blocked';
            $summary = 'No free plan in the database. TapFive offers a $0/mo basic tier.';
        }

        // Count plans
        $planCount = 0;
        try {
            $planCount = (int)DB::scalar("SELECT COUNT(*) FROM plans WHERE status='active'");
        } catch (\Throwable $e) {}

        return [
            'id' => 'free-tier',
            'icon' => '🆓',
            'title' => 'Free tier',
            'gap' => 'StampGrowth lag: No free tier (TapFive has $0/mo basic)',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Free plan' => $freePlan ? "Yes ({$freePlan['name']})" : 'None',
                'Active plans' => (string)$planCount,
                'Lowest paid' => '$9.99/mo (LITE)',
                'Trial period' => '14 days',
            ],
            'action_url' => '/admin/plans',
            'action_label' => 'Manage plans',
            'tapfive_advantage' => 'TapFive offers a $0/mo basic tier alongside paid SaaS plans.',
        ];
    }

    /**
     * 6. Reseller engine.
     * Gap: "No reseller engine — TapFive has full reseller channel"
     */
    private function checkResellerEngine(): array
    {
        $applicationCount = 0;
        $approvedCount = 0;
        try {
            $applicationCount = (int)DB::scalar('SELECT COUNT(*) FROM reseller_applications');
            $approvedCount = (int)DB::scalar("SELECT COUNT(*) FROM reseller_applications WHERE status='accepted'");
        } catch (\Throwable $e) {}

        // Check if reseller routes exist (they do in routes.php)
        $hasRoutes = true; // Manual status: routes in config/routes.php

        if ($hasRoutes && $approvedCount > 0) {
            $state = 'ready';
            $summary = "Reseller program is live with {$approvedCount} accepted reseller(s).";
        } elseif ($hasRoutes) {
            $state = 'in_progress';
            $summary = "Reseller program infrastructure exists. {$applicationCount} application(s), {$approvedCount} accepted.";
        } else {
            $state = 'blocked';
            $summary = 'Reseller program not built.';
        }

        return [
            'id' => 'reseller-engine',
            'icon' => '🤝',
            'title' => 'Reseller / channel engine',
            'gap' => 'StampGrowth lag: No reseller engine (TapFive has full reseller channel)',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Public apply page' => $hasRoutes ? '/reseller-program/apply' : 'Missing',
                'Applications' => (string)$applicationCount,
                'Accepted resellers' => (string)$approvedCount,
                'Admin review' => $hasRoutes ? '/admin/resellers' : 'Missing',
            ],
            'action_url' => '/admin/resellers',
            'action_label' => 'Manage resellers',
            'tapfive_advantage' => 'TapFive has a full reseller/channel program with branded hardware kits.',
        ];
    }

    /**
     * 7. Public API documentation.
     * Gap: "Missing public documentation"
     */
    private function checkPublicApiDocs(): array
    {
        $openApiExists = is_file(__DIR__ . '/../../docs/openapi.yaml');
        $apiDocsRoute = true; // Manual status
        $mcpDocsRoute = true; // Manual status

        if ($openApiExists && $apiDocsRoute) {
            $state = 'ready';
            $summary = 'Public API docs page and OpenAPI spec exist.';
        } elseif ($apiDocsRoute) {
            $state = 'in_progress';
            $summary = 'API docs route exists but OpenAPI spec may be incomplete.';
        } else {
            $state = 'blocked';
            $summary = 'No public API documentation.';
        }

        // Count API key scopes
        $apiKeyCount = 0;
        try {
            $apiKeyCount = (int)DB::scalar('SELECT COUNT(*) FROM api_keys WHERE revoked_at IS NULL');
        } catch (\Throwable $e) {}

        return [
            'id' => 'api-docs',
            'icon' => '📚',
            'title' => 'Public API & developer documentation',
            'gap' => 'StampGrowth lag: Missing public documentation',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                '/api-docs page' => $apiDocsRoute ? 'Live' : 'Missing',
                '/mcp-docs page' => $mcpDocsRoute ? 'Live' : 'Missing',
                'openapi.yaml' => $openApiExists ? 'Present' : 'Missing',
                'Active API keys' => (string)$apiKeyCount,
                'Webhook endpoints' => '5 (Stripe, PayPal, Google Pub/Sub, SMS inbound, cron)',
            ],
            'action_url' => '/api-docs',
            'action_label' => 'View API docs',
            'tapfive_advantage' => 'TapFive does not offer a public API — this is a StampGrowth advantage once docs are promoted.',
        ];
    }

    /**
     * 8. Loyalty & retention loop.
     * Gap: "TapFive lag: No retention/loyalty loop" — this is a StampGrowth EDGE.
     */
    private function checkLoyaltyRetention(): array
    {
        $stampCards = 0;
        $campaigns = 0;
        $winbackActive = false;
        try {
            $stampCards = (int)DB::scalar('SELECT COUNT(*) FROM cards WHERE is_active=1');
            $campaigns = (int)DB::scalar('SELECT COUNT(*) FROM campaigns');
        } catch (\Throwable $e) {}

        $state = 'ready';
        $summary = "Loyalty engine is live: {$stampCards} active stamp cards, {$campaigns} campaigns. Win-back sequence, tiers, referrals all built.";

        return [
            'id' => 'loyalty-retention',
            'icon' => '🎯',
            'title' => 'Loyalty & retention loop',
            'gap' => 'StampGrowth EDGE (TapFive has no retention/loyalty)',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Stamp cards' => (string)$stampCards,
                'Campaigns' => (string)$campaigns,
                'Win-back sequence' => 'Manual status: 8-step over 30 days (GROWTH+)',
                'Tiers' => 'Available',
                'Referral program' => '6 months free / 1 month for them',
                'Google review requests' => '90-day frequency cap',
            ],
            'action_url' => '/dashboard/retention',
            'action_label' => 'View retention dashboard',
            'tapfive_advantage' => 'N/A — this is a StampGrowth advantage. TapFive has no loyalty/retention features.',
        ];
    }

    /**
     * 9. Custom branding.
     * Gap: "TapFive lag: No branding" — this is a StampGrowth EDGE.
     */
    private function checkCustomBranding(): array
    {
        $state = 'ready';
        $summary = 'Full custom branding: card designer, QR styles, poster generator, wallet pass branding.';

        return [
            'id' => 'custom-branding',
            'icon' => '🎨',
            'title' => 'Custom branding',
            'gap' => 'StampGrowth EDGE (TapFive has no branding)',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Card designer' => 'Live (/dashboard/designer)',
                'QR code styles' => 'Live (/dashboard/qr)',
                'Poster generator' => 'Live (PDF export)',
                'Counter card PDF' => 'Live (/dashboard/review-counter-card.pdf)',
                'Email branding' => 'Templates in /admin/email-templates',
            ],
            'action_url' => '/dashboard/designer',
            'action_label' => 'Open card designer',
            'tapfive_advantage' => 'N/A — StampGrowth advantage. TapFive offers no custom branding on hardware.',
        ];
    }

    /**
     * 10. Compliance guardrails — 2026 Google policy.
     * Gap: "Both platforms share structural limitations"
     */
    private function checkComplianceGuardrails(): array
    {
        // Check if the feedback form shows Google link equally (non-gating)
        $feedbackFormExists = true; // Manual status
        $reviewPageExists = true; // Manual status

        $state = 'in_progress';
        $summary = 'Review page and feedback form exist. Verify equal display of Google link + private feedback (no gating). Add dedicated Google policy section to ToS.';

        return [
            'id' => 'compliance',
            'icon' => '⚖️',
            'title' => 'Compliance guardrails (2026 Google policy)',
            'gap' => 'Shared gap: Both platforms need compliance verification',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                'Review page (no gating)' => $reviewPageExists ? 'Exists — verify equal display' : 'Missing',
                'Feedback form' => $feedbackFormExists ? 'Exists (/feedback/{token})' : 'Missing',
                'Frequency cap' => '90 days per customer',
                'Google policy in ToS' => 'Needs dedicated section',
                '6 prohibited practices' => 'Review gating, incentives, staff quotas, scripted content, on-prem pressure, insider reviews',
            ],
            'action_url' => '/terms',
            'action_label' => 'View terms',
            'tapfive_advantage' => 'TapFive also lacks dedicated Google policy section in ToS. Shared risk.',
        ];
    }

    /**
     * 11. Public comparison page.
     * Gap: "Public Comparison & Trust — shared gap"
     */
    private function checkComparisonPage(): array
    {
        $compareRoute = true; // Manual status
        $comparisonData = true; // Manual status

        // Count existing comparisons
        $comparisonCount = 0;
        try {
            $comparisonCount = (int)DB::scalar('SELECT COUNT(*) FROM niche_pages WHERE type="comparison"');
        } catch (\Throwable $e) {}

        if ($compareRoute && $comparisonData) {
            $state = 'in_progress';
            $summary = 'Comparison infrastructure exists. Has Loopy Loyalty + Stamp Me comparisons. TapFive comparison page not yet added.';
        } else {
            $state = 'blocked';
            $summary = 'No comparison page infrastructure.';
        }

        return [
            'id' => 'comparison-page',
            'icon' => '📊',
            'title' => 'Public comparison & trust page',
            'gap' => 'Shared gap: No public comparison vs TapFive',
            'status' => $state,
            'summary' => $summary,
            'details' => [
                '/compare route' => $compareRoute ? 'Live' : 'Missing',
                'ComparisonData service' => $comparisonData ? 'Exists' : 'Missing',
                'Existing comparisons' => 'Manual status: Loopy Loyalty, Stamp Me',
                'TapFive comparison' => 'Not yet added',
            ],
            'action_url' => '/compare',
            'action_label' => 'View comparison pages',
            'tapfive_advantage' => 'TapFive also lacks a public comparison page. Shared gap.',
        ];
    }
}
