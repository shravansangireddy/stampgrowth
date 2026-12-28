# Website Site Audit (build 20261227a, admin-enable 20261227b)

Adapted from the Next.js/Postgres/Redis monorepo sprint spec to the stack
StampGrowth actually runs (PHP/MySQL on Hostinger shared hosting). No new
infrastructure: no Redis, no worker, no Vercel. The crawl is a bounded
synchronous job inside the owner's "Run audit" request.

## Access rule

Subscribed members only, enabled per business by Super Admin (Kalyani,
2026-12-27). The `site_audit` plan feature is on every paid plan
(REVIEWS $24.99, LITE $9.99, GROWTH $29.99, PREMIUM $79.99), but access
needs BOTH conditions: latest subscription `trialing` (the 14-day
card-upfront trial counts) or `active`, AND
`businesses.site_audit_enabled=1`. The switch defaults OFF for every
existing and new business (migration 022) and only the Super Admin
panel can set it (businesses list + business detail, POST + CSRF,
audit-logged as `admin.site_audit_enabled`/`admin.site_audit_disabled`).
Not-subscribed businesses see the locked page with billing/pricing CTAs;
subscribed-but-not-enabled businesses see "isn't enabled yet — contact
support" with no upgrade push. Enforced in `PlanAccessService` (write
routes), `SiteAuditController` and `SiteAuditService::runAudit`
(service); a missing column reads as off (fail closed). Super admin
also gets a read-only cross-business view at `/dashboard/site-audit`.

## Routes

- Public: `GET /site-audit` (marketing, FAQ schema, in nav More, footer,
  sitemap, live-vs-setup block, feature catalog, pricing lists)
- Member: `GET /dashboard/site-audit`,
  `POST /dashboard/site-audit/sites`,
  `POST /dashboard/site-audit/sites/{id}/run`,
  `POST /dashboard/site-audit/sites/{id}/delete`

## Crawl

- Same-domain BFS, max 25 pages, depth 3, 200 ms between requests,
  8 s per-request timeout, 1 MB body cap, max 5 redirects.
- robots.txt honoured (Disallow for `*` / our agent); absence is a finding.
- sitemap.xml existence checked.
- Limits: 5 sites per business, 5 runs/day, 60 s cooldown.
- Run row records queued/running/completed/failed with friendly errors.

## Checks and score weights

Start 100, floor 0, caps per issue type:

| Issue | Severity | Deduction |
|---|---|---|
| Broken internal links (4xx/5xx) | critical | −5/page, cap −25 |
| Not served over HTTPS | critical | −10 |
| Missing title | warning | −4/page, cap −12 |
| Duplicate titles | warning | −3/page, cap −9 |
| Missing H1 | warning | −3/page, cap −9 |
| Missing meta description | warning | −2/page, cap −8 |
| Duplicate meta descriptions | warning | −2/page, cap −6 |
| Missing sitemap.xml | warning | −5 |
| Missing robots.txt | notice | −3 |
| Multiple H1s | notice | −1/page, cap −3 |

The score is a checklist summary, not a ranking guarantee. Keyword
tracking, backlinks and Google Search Console are later sprints and are
not claimed anywhere.

## Security (SSRF)

- http/https only, no URL credentials, ports 80/443/8080/8443 only.
- localhost / `.local` / `.internal` / metadata hostnames blocked.
- Host resolved first; every DNS answer must be a public IP
  (no private/reserved/loopback/link-local, incl. 169.254.169.254).
- Connection pinned to the validated IP via `CURLOPT_RESOLVE`
  (DNS-rebinding defence; TLS SNI/cert still use the real hostname).
- Redirects followed manually, each hop re-validated.
- Tenant isolation: every query carries `business_id`.

## Data (migration 021)

`site_audit_sites`, `site_audit_runs`, `site_audit_pages`,
`site_audit_issues`, plus `site_audit` plan_features rows for all four
plans. Migration 022 adds `businesses.site_audit_enabled` (default 0)
and updates the pricing label. Schema.sql and seed.sql synced.
Idempotent migrations.
