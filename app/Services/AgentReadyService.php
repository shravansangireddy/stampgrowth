<?php
namespace App\Services;

/**
 * Agent-ready public surfaces (build 20261228a): llms.txt, MCP Server
 * Card, Markdown representations and RFC 8288 Link headers.
 *
 * Everything here is public marketing information only — actual plan
 * prices, feature summaries and honest setup limits. No customer data,
 * telephone is the Twilio number Kalyani supplied 2026-12-28 and
 * street address supplied same day; no wallet/SMS/monitoring
 * claims beyond what is live.
 */
class AgentReadyService
{
    public const BASE = 'https://stampgrowth.com';

    /** Actual monthly plan prices, USD. */
    public const PLANS = [
        ['name' => 'REVIEWS', 'price_monthly' => 24.99, 'summary' => 'Google review QR, posters, NFC instructions, private feedback and review analytics for one location. Loyalty features locked.'],
        ['name' => 'LITE', 'price_monthly' => 9.99, 'summary' => 'Digital stamp cards, QR joining, staff PIN app, customer CSV export.'],
        ['name' => 'GROWTH', 'price_monthly' => 29.99, 'summary' => 'Everything in LITE plus campaigns, automations, 30-day win-back, review monitoring and AI drafts when Google approves access.'],
        ['name' => 'PREMIUM', 'price_monthly' => 79.99, 'summary' => 'Everything in GROWTH plus API, MCP server access and higher limits.'],
    ];

    public const HONESTY_LIMITS = [
        'Apple and Google Wallet pass signing is in demo mode; the customer card lives as a mobile web card today.',
        'SMS is Twilio-trial limited to verified numbers; customers join with an email code.',
        'Google review monitoring and AI reply drafts are built but switched off until Google approves API access.',
        'Website Site Audit is for subscribed members on every plan, enabled by our team on request (off by default).',
        'No POS sync: stamps are added with the staff PIN app or customer QR.',
    ];

    /** True when the client explicitly asks for Markdown. */
    public static function wantsMarkdown(?string $accept): bool
    {
        if ($accept === null || trim($accept) === '') return false;
        foreach (explode(',', $accept) as $part) {
            $type = strtolower(trim(explode(';', $part)[0]));
            if ($type === 'text/markdown' || $type === 'text/x-markdown') return true;
        }
        return false;
    }

    /** RFC 8288 Link header value advertising agent resources. */
    public static function linkHeader(): string
    {
        return '</llms.txt>; rel="describedby"; type="text/plain", '
            . '</>; rel="alternate"; type="text/markdown", '
            . '</.well-known/mcp/server-card.json>; rel="mcp-server-card"; type="application/json"';
    }

    public static function llmsTxt(): string
    {
        $lines = [
            '# StampGrowth',
            '',
            '> Digital stamp cards and Google review tools for independent local shops. Customers join by QR scan and collect stamps on a mobile web card — no app to download. Operated by VYOM LLC, 7157 Bentz St, Charlotte, NC 28269. Contact: stampgrowth@gmail.com, +1-737-232-4091 (SMS is Twilio-trial limited to verified numbers; email is the reliable route).',
            '',
            '## Plans (actual monthly prices, USD, 14-day card-upfront trial)',
            '',
        ];
        foreach (self::PLANS as $p) {
            $lines[] = '- ' . $p['name'] . ' $' . number_format($p['price_monthly'], 2) . '/month — ' . $p['summary'];
        }
        $lines = array_merge($lines, [
            '',
            '## Key pages',
            '',
            '- [Pricing](' . self::BASE . '/pricing): plan prices and what each plan includes',
            '- [Features](' . self::BASE . '/features): 86 merchant features',
            '- [Google Reviews plan](' . self::BASE . '/google-reviews): REVIEWS plan, $24.99/month, no hardware required',
            '- [Website Site Audit](' . self::BASE . '/site-audit): crawl up to 25 pages, 0-100 health score; subscribed members, enabled on request',
            '- [Review kits](' . self::BASE . '/review-kits): NFC and QR review kits (order requests, not instant checkout)',
            '- [FAQ](' . self::BASE . '/faq): trials, stamps, billing, cancellation',
            '- [About](' . self::BASE . '/about): what StampGrowth is and who operates it',
            '- [Contact](' . self::BASE . '/contact): message the team, usually a reply within one business day',
            '- [MCP docs](' . self::BASE . '/mcp-docs): read-only MCP server for PREMIUM shops',
            '- [API docs](' . self::BASE . '/api-docs): REST API, included with PREMIUM',
            '',
            '## Honest limits (what is still in setup)',
            '',
        ]);
        foreach (self::HONESTY_LIMITS as $limit) $lines[] = '- ' . $limit;
        $lines[] = '';
        $lines[] = 'Content-Signal: search=yes, ai-train=no';
        $lines[] = '';
        return implode("\n", $lines);
    }

    /**
     * MCP Server Card (SEP-1649 style) for the real read-only server at
     * POST /mcp. Tool names come from McpController::tools() so the card
     * cannot drift from the server.
     */
    public static function serverCard(string $version): array
    {
        $tools = array_map(
            fn(array $t) => ['name' => $t['name'], 'description' => $t['description']],
            \App\Controllers\McpController::tools()
        );
        return [
            'name' => 'StampGrowth',
            'version' => $version,
            'description' => 'Read-only MCP server for a StampGrowth shop: KPIs, churn risk, busiest hours, programs, customer search, segments, retention and review stats. Tenant-scoped to the API key\'s business.',
            'endpoint' => self::BASE . '/mcp',
            'transport' => 'streamable-http (stateless JSON, POST only)',
            'protocolVersions' => \App\Controllers\McpController::VERSIONS,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'tools' => $tools,
            'auth' => [
                'type' => 'bearer',
                'description' => 'Scoped API key created in Dashboard -> API & webhooks. PREMIUM plan, analytics scope required. Customer contact details are masked unless the key has the customers_pii scope. ChatGPT OAuth is not supported yet.',
            ],
            'documentation' => self::BASE . '/mcp-docs',
            'website' => self::BASE . '/',
        ];
    }

    /** Concise Markdown representation of a public page, or null. */
    public static function markdownFor(string $path): ?string
    {
        $plans = '';
        foreach (self::PLANS as $p) {
            $plans .= '- **' . $p['name'] . ' $' . number_format($p['price_monthly'], 2) . '/month** — ' . $p['summary'] . "\n";
        }
        $limits = '';
        foreach (self::HONESTY_LIMITS as $limit) $limits .= '- ' . $limit . "\n";
        $footer = "\n---\n\n[StampGrowth](" . self::BASE . "/) · [Pricing](" . self::BASE . "/pricing) · "
            . "[Features](" . self::BASE . "/features) · [About](" . self::BASE . "/about) · "
            . "[Contact](" . self::BASE . "/contact) · stampgrowth@gmail.com\n";

        switch ($path) {
            case '/':
                return "# StampGrowth\n\nTurn every first visit into a regular — no app to download. "
                    . "Customers scan a QR at the counter, get a digital stamp card on their phone, and collect stamps toward a reward. "
                    . "Google review requests and private feedback sit beside the card, and a 30-day win-back sequence (GROWTH+) brings quiet customers back.\n\n"
                    . "## Plans\n\n" . $plans . "\n14-day free trial, card upfront, charged only if you stay.\n\n"
                    . "## What is still in setup\n\n" . $limits . $footer;
            case '/pricing':
                return "# StampGrowth pricing\n\nActual monthly prices (USD). Quarterly saves 10%, yearly gives 2 months free. "
                    . "14-day trial with \$0 today.\n\n" . $plans . "\n"
                    . "Website Site Audit is available to subscribed members on every plan, enabled by our team on request.\n" . $footer;
            case '/features':
                return "# StampGrowth features\n\n86 merchant features: QR stamp cards with no app download, card designer, "
                    . "staff PIN app, milestone reminders, Google review requests (same link for everyone, at most once every 90 days), "
                    . "private feedback, referrals, campaigns, automations, 30-day win-back on GROWTH+, customer CSV export, "
                    . "Website Site Audit for subscribed members (enabled on request), API and MCP on PREMIUM.\n\n"
                    . "## What is still in setup\n\n" . $limits . $footer;
            case '/about':
                return "# About StampGrowth\n\nStampGrowth is a digital stamp-card and Google review platform for independent local shops, "
                    . "operated by VYOM LLC, 7157 Bentz St, Charlotte, NC 28269. Phone +1-737-232-4091. It replaces paper punch cards with a QR-joined mobile web card, and asks every customer for a "
                    . "Google review the same way, with private feedback beside it — no gating, no incentives.\n\n"
                    . "## Plans\n\n" . $plans . "\n## What is still in setup\n\n" . $limits . $footer;
            case '/site-audit':
                return "# Website Site Audit\n\nFor subscribed members on every StampGrowth plan (trial included), enabled by our team on request — off by default. "
                    . "Add your website, crawl up to 25 pages on your domain (robots.txt respected), and get a 0-100 health score with issues grouped "
                    . "critical/warning/notice: broken internal links, missing or duplicate titles and meta descriptions, missing H1, HTTPS, sitemap.xml and robots.txt. "
                    . "Keyword tracking, backlinks and Search Console are later work, not part of Site Audit today.\n\n## Plans\n\n" . $plans . $footer;
            case '/google-reviews':
                return "# Google Reviews plan — \$24.99/month\n\nA Google review QR, counter posters, NFC instructions, private feedback and review analytics "
                    . "for one location. Everyone gets the same Google link; no gating, no incentives. Monitoring and 50 AI reply drafts a month are included "
                    . "and switch on when Google approves API access.\n" . $footer;
            case '/faq':
                return "# StampGrowth FAQ\n\n- **Do customers need an app?** No. They scan a QR and the card lives on their phone as a mobile web card.\n"
                    . "- **How does the trial work?** 14 days free, card upfront, \$0 today; charged only if you stay.\n"
                    . "- **What does it cost?** REVIEWS \$24.99, LITE \$9.99, GROWTH \$29.99, PREMIUM \$79.99 a month.\n"
                    . "- **Is SMS live?** Not for everyone yet — Twilio trial, verified numbers only; joining is by email code.\n"
                    . "- **Are Wallet passes live?** Signing is in demo mode; the mobile web card works today.\n" . $footer;
            case '/contact':
                return "# Contact StampGrowth\n\nStampGrowth, operated by VYOM LLC, 7157 Bentz St, Charlotte, NC 28269. Email stampgrowth@gmail.com, phone +1-737-232-4091 (SMS trial-limited to verified numbers), or use the form at " . self::BASE . "/contact. "
                    . "We usually reply within one business day.\n" . $footer;
            default:
                return null;
        }
    }
}
