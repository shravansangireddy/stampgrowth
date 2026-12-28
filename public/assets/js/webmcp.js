/*
 * WebMCP tools for in-browser agents (build 20261228d).
 * Public marketing information only — actual prices, feature summary,
 * Site Audit terms and contact details. No customer data, no actions
 * that change anything. Guarded so unsupported browsers are unaffected.
 */
(function () {
  'use strict';
  try {
    var mc = window.navigator && window.navigator.modelContext;
    if (!mc || typeof mc.registerTool !== 'function') return;

    var plans = [
      { name: 'REVIEWS', price_monthly_usd: 24.99, summary: 'Google review QR, posters, NFC instructions, private feedback and review analytics for one location. Loyalty features locked.' },
      { name: 'LITE', price_monthly_usd: 9.99, summary: 'Digital stamp cards, QR joining, staff PIN app, customer CSV export.' },
      { name: 'GROWTH', price_monthly_usd: 29.99, summary: 'Everything in LITE plus campaigns, automations, 30-day win-back; review monitoring and AI drafts when Google approves access.' },
      { name: 'PREMIUM', price_monthly_usd: 79.99, summary: 'Everything in GROWTH plus API, MCP server access and higher limits.' }
    ];

    function register(tool) {
      try { mc.registerTool(tool); } catch (e) { /* one bad tool must not break the page */ }
    }

    register({
      name: 'get_pricing',
      description: 'Get StampGrowth plan names and actual monthly prices in USD, plus trial terms.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      execute: function () {
        return {
          plans: plans,
          trial: '14-day free trial, card upfront, $0 today, charged only if you stay.',
          pricing_url: 'https://stampgrowth.com/pricing'
        };
      }
    });

    register({
      name: 'get_features',
      description: 'Summarise what StampGrowth does and what is still in setup.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      execute: function () {
        return {
          summary: 'Digital stamp cards customers join by QR with no app download, Google review requests with private feedback beside them, referrals, campaigns, automations and 30-day win-back on GROWTH+.',
          merchant_features: 86,
          still_in_setup: [
            'Apple/Google Wallet pass signing is in demo mode; the card is a mobile web card today.',
            'SMS is Twilio-trial limited to verified numbers; joining is by email code.',
            'Google review monitoring and AI reply drafts are off until Google approves API access.',
            'No POS sync.'
          ],
          features_url: 'https://stampgrowth.com/features'
        };
      }
    });

    register({
      name: 'site_audit_info',
      description: 'Explain the StampGrowth Website Site Audit: who can use it, what it checks and its limits.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      execute: function () {
        return {
          availability: 'Subscribed members on every plan, trial included, enabled by our team on request (off by default).',
          checks: 'Up to 25 pages on your domain: broken internal links, missing or duplicate titles and meta descriptions, missing H1, HTTPS, sitemap.xml and robots.txt. 0-100 health score, issues by severity.',
          not_included_yet: 'Keyword tracking, backlinks and Search Console are later work.',
          url: 'https://stampgrowth.com/site-audit'
        };
      }
    });

    register({
      name: 'contact_info',
      description: 'How to contact StampGrowth.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      execute: function () {
        return {
          email: 'stampgrowth@gmail.com',
          contact_url: 'https://stampgrowth.com/contact',
          about_url: 'https://stampgrowth.com/about',
          operator: 'VYOM LLC',
          address: '7157 Bentz St, Charlotte, NC 28269',
          telephone: '+1-737-232-4091',
          note: 'SMS to/from this number is Twilio-trial limited to verified numbers; email is the reliable route.'
        };
      }
    });
  } catch (e) { /* WebMCP is progressive enhancement only */ }
})();
