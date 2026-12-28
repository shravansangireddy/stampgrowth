<?php
namespace App\Services;

use App\Core\DB;

/**
 * Website Site Audit (build 20261227a, migration 021).
 *
 * Adapted from Kalyani's Next.js/Postgres/Redis sprint spec to the stack
 * StampGrowth actually runs: PHP/MySQL on shared hosting, no Redis, no
 * worker. The crawl is therefore a bounded synchronous job (25 pages,
 * depth 3, per-request timeouts, a delay between requests) that runs
 * inside the owner's "Run audit" request and records queued -> running
 * -> completed/failed on the run row. That keeps the sprint's user
 * outcome — add a site, run a crawl, see a score and issues — without
 * new infrastructure.
 *
 * Access rule (Kalyani, 2026-12-27): subscribed members only, and
 * Super Admin enables Site Audit per business (default OFF for every
 * business, migration 022). Both conditions must hold: latest
 * subscription trialing (the 14-day card-upfront trial counts as
 * subscribed) or active on a paid plan, AND
 * businesses.site_audit_enabled=1, which only the Super Admin panel
 * can set. Past-due/canceled/no-subscription businesses get the
 * upgrade locked page; subscribed-but-not-enabled businesses get the
 * "ask us to switch it on" locked page. Enforced in
 * PlanAccessService (write routes), the controller and here
 * (service), never by hiding UI alone. Missing column (pre-migration)
 * reads as not enabled: fail closed.
 *
 * Score: starts at 100, deductions per issue type with caps so one
 * repeated mistake cannot zero a site. Weights are public (shown on
 * /site-audit and in the dashboard) and pinned by tests:
 *   broken internal link (4xx/5xx)  -5 per URL,  cap -25  critical
 *   site not on HTTPS               -10 flat               critical
 *   missing title                   -4 per page, cap -12  warning
 *   duplicate title                 -3 per page, cap -9   warning
 *   missing H1                      -3 per page, cap -9   warning
 *   missing meta description        -2 per page, cap -8   warning
 *   duplicate meta description      -2 per page, cap -6   warning
 *   missing sitemap.xml             -5 flat               warning
 *   missing robots.txt              -3 flat               notice
 *   multiple H1s                    -1 per page, cap -3   notice
 * Floor is 0. The score is a checklist summary, not a ranking promise.
 */
class SiteAuditService
{
    public const MAX_PAGES = 25;
    public const MAX_DEPTH = 3;
    public const MAX_SITES_PER_BUSINESS = 5;
    public const MAX_RUNS_PER_DAY = 5;
    public const RUN_COOLDOWN_SECONDS = 60;
    public const REQUEST_DELAY_MS = 200;
    public const REQUEST_TIMEOUT = 8;
    public const MAX_REDIRECTS = 5;
    public const MAX_BODY_BYTES = 1048576; // 1 MB of HTML is plenty
    public const USER_AGENT = 'StampGrowthSiteAudit/1.0 (+https://stampgrowth.com/site-audit)';

    /** issue_key => [severity, label, points each, cap] */
    public const WEIGHTS = [
        'broken_link' => ['critical', 'Broken internal links (4xx/5xx)', 5, 25],
        'non_https' => ['critical', 'Site is not served over HTTPS', 10, 10],
        'missing_title' => ['warning', 'Missing page title', 4, 12],
        'duplicate_title' => ['warning', 'Duplicate page titles', 3, 9],
        'missing_h1' => ['warning', 'Missing H1 heading', 3, 9],
        'missing_meta' => ['warning', 'Missing meta description', 2, 8],
        'duplicate_meta' => ['warning', 'Duplicate meta descriptions', 2, 6],
        'missing_sitemap' => ['warning', 'Missing sitemap.xml', 5, 5],
        'missing_robots' => ['notice', 'Missing robots.txt', 3, 3],
        'multiple_h1' => ['notice', 'Multiple H1 headings', 1, 3],
    ];

    // ---------------------------------------------------------------
    // Subscription gate
    // ---------------------------------------------------------------

    /**
     * Pure decision so the gate is testable without a database.
     * Trialing counts: the trial is card-upfront, so a trialing shop is
     * a subscribed member. A trial whose end has passed without the
     * status flipping yet is not.
     */
    public static function subscriptionAllowsAudit(?array $sub, ?int $now = null): bool
    {
        if (!$sub) return false;
        $slug = strtolower((string)($sub['plan_slug'] ?? ''));
        if (!in_array($slug, ['reviews', 'lite', 'growth', 'premium'], true)) return false;
        $status = strtolower((string)($sub['status'] ?? ''));
        if ($status === 'active') return true;
        if ($status === 'trialing') {
            $ends = $sub['trial_ends_at'] ?? null;
            if ($ends && strtotime((string)$ends) < ($now ?? time())) return false;
            return true;
        }
        return false; // past_due, canceled, read_only, anything else
    }

    public static function isSubscribedMember(int $businessId): bool
    {
        return self::subscriptionAllowsAudit(PlanService::subscription($businessId));
    }

    /**
     * Pure two-condition decision so the full gate matrix is testable
     * without a database. Returns 'allowed', 'not_subscribed' or
     * 'not_enabled' — the locked page and error messages differ by
     * reason, so they must never be collapsed into one boolean.
     * Not-subscribed wins when both fail: billing is the first fix.
     */
    public static function accessState(?array $sub, bool $enabled, ?int $now = null): string
    {
        if (!self::subscriptionAllowsAudit($sub, $now)) return 'not_subscribed';
        return $enabled ? 'allowed' : 'not_enabled';
    }

    /** Super-Admin switch for this business. Absent column/row = off. */
    public static function isEnabledForBusiness(int $businessId): bool
    {
        try {
            return (int)DB::scalar(
                'SELECT site_audit_enabled FROM businesses WHERE id=?', [$businessId]
            ) === 1;
        } catch (\Throwable $e) {
            return false; // pre-migration or DB hiccup: fail closed
        }
    }

    /** 'allowed' | 'not_subscribed' | 'not_enabled' for a business. */
    public static function accessForBusiness(int $businessId): string
    {
        try {
            return self::accessState(
                PlanService::subscription($businessId),
                self::isEnabledForBusiness($businessId)
            );
        } catch (\Throwable $e) {
            return 'not_subscribed'; // fail closed, billing wording is safe
        }
    }

    public static function canUse(int $businessId): bool
    {
        return self::accessForBusiness($businessId) === 'allowed';
    }

    // ---------------------------------------------------------------
    // URL handling + SSRF protection
    // ---------------------------------------------------------------

    /** Add https:// when missing, lowercase host, strip fragment/default port. Null when unusable. */
    public static function normalizeUrl(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '' || strlen($raw) > 500) return null;
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $raw)) $raw = 'https://' . $raw;
        $parts = parse_url($raw);
        if (!$parts || empty($parts['host'])) return null;
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) return null;
        if (isset($parts['user']) || isset($parts['pass'])) return null; // no credentials in URLs
        $host = strtolower(rtrim($parts['host'], '.'));
        if (!preg_match('/^[a-z0-9.-]+$/', $host) && !filter_var($host, FILTER_VALIDATE_IP)) return null;
        $port = $parts['port'] ?? null;
        if ($port !== null && (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80))) $port = null;
        if ($port !== null && !in_array($port, [80, 443, 8080, 8443], true)) return null;
        $path = $parts['path'] ?? '/';
        if ($path === '') $path = '/';
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        return $scheme . '://' . $host . ($port ? ':' . $port : '') . $path . $query;
    }

    /** Hostnames that must never be fetched, before DNS is even asked. */
    public static function hostBlocked(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal')
            || str_ends_with($host, '.intranet') || str_ends_with($host, '.home')
            || $host === 'metadata.google.internal') return true;
        if (!str_contains($host, '.') && !filter_var($host, FILTER_VALIDATE_IP)) return true; // bare intranet name
        return false;
    }

    /** Public unicast only: no private, reserved, loopback or link-local (incl. cloud metadata 169.254.169.254). */
    public static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * Resolve a host and return one public IP to pin the connection to,
     * or null when the host is blocked / resolves anywhere non-public.
     * Every resolved address must be public — a host answering with one
     * public and one private address is a rebinding attempt, not a site.
     * $resolver is injectable for tests.
     */
    public static function resolvePublicIp(string $host, ?callable $resolver = null): ?string
    {
        $host = strtolower(rtrim($host, '.'));
        if (self::hostBlocked($host)) return null;
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host) ? $host : null;
        }
        $ips = $resolver ? (array)$resolver($host) : self::dnsLookup($host);
        if (!$ips) return null;
        foreach ($ips as $ip) {
            if (!self::isPublicIp((string)$ip)) return null;
        }
        return (string)$ips[0];
    }

    private static function dnsLookup(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        if (function_exists('dns_get_record')) {
            foreach ((array)@dns_get_record($host, DNS_AAAA) as $r) {
                if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
            }
        }
        return array_values(array_unique($ips));
    }

    /** Full pre-flight for a URL we are about to fetch. Returns pinned IP or null. */
    public static function fetchableIp(string $url, ?callable $resolver = null): ?string
    {
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) return null;
        return self::resolvePublicIp((string)($parts['host'] ?? ''), $resolver);
    }

    // ---------------------------------------------------------------
    // HTML parsing + checks (pure, fixture-tested)
    // ---------------------------------------------------------------

    /** @return array{title:?string,meta:?string,h1:int,links:string[]} */
    public static function parsePage(string $html, string $pageUrl): array
    {
        $title = null;
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
            if ($title === '') $title = null;
        }
        $meta = null;
        if (preg_match_all('#<meta\b[^>]*>#is', $html, $tags)) {
            foreach ($tags[0] as $tag) {
                if (!preg_match('#name\s*=\s*["\']description["\']#i', $tag)) continue;
                if (preg_match('#content\s*=\s*["\'](.*?)["\']#is', $tag, $m)) {
                    $meta = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
                    if ($meta === '') $meta = null;
                }
                break;
            }
        }
        $h1 = (int)preg_match_all('#<h1\b#i', $html);
        $links = [];
        if (preg_match_all('#<a\b[^>]*href\s*=\s*["\']([^"\']+)["\']#is', $html, $m)) {
            foreach ($m[1] as $href) {
                $abs = self::absoluteUrl(html_entity_decode(trim($href), ENT_QUOTES, 'UTF-8'), $pageUrl);
                if ($abs !== null) $links[] = $abs;
            }
        }
        return ['title' => $title, 'meta' => $meta, 'h1' => $h1, 'links' => array_values(array_unique($links))];
    }

    /** Resolve a possibly-relative href against the page URL; null for mailto/tel/javascript/#anchors. */
    public static function absoluteUrl(string $href, string $base): ?string
    {
        if ($href === '' || $href[0] === '#') return null;
        if (preg_match('#^(mailto|tel|sms|javascript|data):#i', $href)) return null;
        $b = parse_url($base);
        if (!$b || empty($b['host'])) return null;
        if (preg_match('#^https?://#i', $href)) return self::normalizeUrl($href);
        if (str_starts_with($href, '//')) return self::normalizeUrl(($b['scheme'] ?? 'https') . ':' . $href);
        $origin = ($b['scheme'] ?? 'https') . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($href, '/')) return self::normalizeUrl($origin . $href);
        if (str_starts_with($href, '?')) return self::normalizeUrl($origin . ($b['path'] ?? '/') . $href);
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');
        // Resolve ./ and ../ segments.
        $path = $dir . $href;
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '.' ) continue;
            if ($seg === '..') { array_pop($out); continue; }
            $out[] = $seg;
        }
        return self::normalizeUrl($origin . implode('/', $out));
    }

    /** Same site = same host, treating www. and the bare host as one. */
    public static function sameSite(string $a, string $b): bool
    {
        $ha = preg_replace('/^www\./', '', strtolower((string)parse_url($a, PHP_URL_HOST)));
        $hb = preg_replace('/^www\./', '', strtolower((string)parse_url($b, PHP_URL_HOST)));
        return $ha !== '' && $ha === $hb;
    }

    public static function isCrawlablePath(string $url): bool
    {
        $path = strtolower((string)parse_url($url, PHP_URL_PATH));
        return !preg_match('/\.(png|jpe?g|gif|svg|webp|ico|css|js|mjs|pdf|zip|gz|mp4|mp3|woff2?|ttf|eot|xml|json|txt)$/', $path);
    }

    /** robots.txt Disallow prefixes that apply to us (* or our agent). */
    public static function robotsDisallowed(string $robotsTxt): array
    {
        $rules = [];
        $applies = false;
        foreach (preg_split('/\r\n|\r|\n/', $robotsTxt) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '') continue;
            if (preg_match('/^user-agent\s*:\s*(.+)$/i', $line, $m)) {
                $agent = strtolower(trim($m[1]));
                $applies = $agent === '*' || str_contains('stampgrowthsiteaudit', $agent) || str_contains($agent, 'stampgrowth');
                continue;
            }
            if ($applies && preg_match('/^disallow\s*:\s*(\S.*)?$/i', $line, $m)) {
                $path = trim($m[1] ?? '');
                if ($path !== '') $rules[] = $path;
            }
        }
        return $rules;
    }

    public static function robotsAllows(array $disallowed, string $url): bool
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        if ($path === '') $path = '/';
        foreach ($disallowed as $rule) {
            $rule = rtrim($rule, '*');
            if ($rule !== '' && str_starts_with($path, $rule)) return false;
        }
        return true;
    }

    /**
     * Turn crawled pages into issues + score.
     * $pages: list of ['url','status','title','meta','h1'] (HTML pages that
     * answered; broken targets carry their 4xx/5xx status).
     * $site: ['https'=>bool,'sitemap'=>bool,'robots'=>bool]
     * @return array{score:int,issues:array<int,array{key:string,severity:string,title:string,url:?string,detail:string}>}
     */
    public static function analyze(array $pages, array $site): array
    {
        $issues = [];
        $add = static function (string $key, ?string $url, string $detail) use (&$issues): void {
            $issues[] = ['key' => $key, 'severity' => self::WEIGHTS[$key][0],
                'title' => self::WEIGHTS[$key][1], 'url' => $url, 'detail' => $detail];
        };

        if (empty($site['https'])) $add('non_https', null, 'The site answered over plain HTTP. Browsers warn visitors, and logins or forms are not encrypted.');
        if (empty($site['sitemap'])) $add('missing_sitemap', null, 'No sitemap.xml was found, so search engines have to discover every page by following links.');
        if (empty($site['robots'])) $add('missing_robots', null, 'No robots.txt was found. It is optional, but it is where crawlers look first.');

        $titles = [];
        $metas = [];
        foreach ($pages as $p) {
            $status = (int)($p['status'] ?? 0);
            if ($status >= 400) {
                $add('broken_link', $p['url'], 'Linked from your own pages but answered HTTP ' . $status . '.');
                continue;
            }
            if ($status < 200 || $status >= 300) continue;
            if (empty($p['title'])) $add('missing_title', $p['url'], 'No <title> tag, so search results and browser tabs have nothing to show.');
            else $titles[mb_strtolower(trim((string)$p['title']))][] = $p['url'];
            if (empty($p['meta'])) $add('missing_meta', $p['url'], 'No meta description, so search engines invent the snippet under your link.');
            else $metas[mb_strtolower(trim((string)$p['meta']))][] = $p['url'];
            $h1 = (int)($p['h1'] ?? 0);
            if ($h1 === 0) $add('missing_h1', $p['url'], 'No H1 heading telling visitors (and search engines) what the page is about.');
            if ($h1 > 1) $add('multiple_h1', $p['url'], $h1 . ' H1 headings on one page; one clear main heading reads better.');
        }
        foreach ($titles as $urls) {
            if (count($urls) > 1) {
                foreach ($urls as $u) $add('duplicate_title', $u, 'Shares its title with ' . (count($urls) - 1) . ' other page(s), so search results look identical.');
            }
        }
        foreach ($metas as $urls) {
            if (count($urls) > 1) {
                foreach ($urls as $u) $add('duplicate_meta', $u, 'Shares its meta description with ' . (count($urls) - 1) . ' other page(s).');
            }
        }

        return ['score' => self::score($issues), 'issues' => $issues];
    }

    /** Weighted score with per-type caps. */
    public static function score(array $issues): int
    {
        $counts = [];
        foreach ($issues as $i) $counts[$i['key']] = ($counts[$i['key']] ?? 0) + 1;
        // Duplicate title/meta issues are stored and charged per affected
        // page, up to the cap — documented on /site-audit.
        $deduction = 0;
        foreach ($counts as $key => $n) {
            [, , $each, $cap] = self::WEIGHTS[$key] ?? ['notice', $key, 0, 0];
            $deduction += min($cap, $each * $n);
        }
        return max(0, 100 - $deduction);
    }

    // ---------------------------------------------------------------
    // Fetching (SSRF-pinned, redirect-revalidating)
    // ---------------------------------------------------------------

    /**
     * GET a URL with the connection pinned to a validated public IP.
     * Redirects are followed manually (max MAX_REDIRECTS) and every hop
     * is re-validated, so an open redirect cannot bounce us inside.
     * @return array{status:int,body:string,final_url:string,content_type:string}|array{error:string}
     */
    public static function fetch(string $url): array
    {
        $current = $url;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $ip = self::fetchableIp($current);
            if ($ip === null) return ['error' => 'blocked_address'];
            $res = self::fetchOnce($current, $ip);
            if (isset($res['error'])) return $res;
            if (in_array($res['status'], [301, 302, 303, 307, 308], true) && !empty($res['location'])) {
                $next = self::absoluteUrl($res['location'], $current);
                if ($next === null) return ['error' => 'bad_redirect'];
                $current = $next;
                continue;
            }
            $res['final_url'] = $current;
            unset($res['location']);
            return $res;
        }
        return ['error' => 'too_many_redirects'];
    }

    private static function fetchOnce(string $url, string $ip): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (!function_exists('curl_init')) return ['error' => 'no_curl'];
        $ch = curl_init($url);
        $body = '';
        $location = null;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => self::REQUEST_TIMEOUT,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,text/plain,*/*;q=0.5'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            // Pin DNS to the validated address (rebinding defence); TLS
            // SNI and certificate checks still use the real hostname.
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ip],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BODY_BYTES) {
                    $body .= substr($chunk, 0, self::MAX_BODY_BYTES - strlen($body));
                    return 0; // stop; we have enough HTML to audit
                }
                $body .= $chunk;
                return strlen($chunk);
            },
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$location): int {
                if (preg_match('/^location\s*:\s*(\S+)\s*$/i', trim($line), $m)) $location = $m[1];
                return strlen($line);
            },
        ]);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($ok === false && $body === '' && $status === 0) {
            return ['error' => $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'unreachable'];
        }
        return ['status' => $status, 'body' => $body, 'content_type' => $type, 'location' => $location];
    }

    // ---------------------------------------------------------------
    // Crawl + persistence
    // ---------------------------------------------------------------

    /**
     * Run one audit synchronously and persist pages/issues.
     * Caller (controller) has already checked membership + rate limits;
     * the service re-checks membership so no other caller can skip it.
     * @return array{run_id:int,status:string,score:?int,error:?string}
     */
    public static function runAudit(int $businessId, int $siteId): array
    {
        $access = self::accessForBusiness($businessId);
        if ($access !== 'allowed') {
            return ['run_id' => 0, 'status' => 'failed', 'score' => null,
                'error' => $access === 'not_enabled'
                    ? "Site Audit isn't enabled for your business yet. Contact support and ask us to switch it on."
                    : 'Site Audit is available to subscribed members. Start or resume a plan to run an audit.'];
        }
        $site = DB::one('SELECT * FROM site_audit_sites WHERE id=? AND business_id=?', [$siteId, $businessId]);
        if (!$site) {
            return ['run_id' => 0, 'status' => 'failed', 'score' => null, 'error' => 'That site was not found on your account.'];
        }
        $runId = DB::insert('site_audit_runs', [
            'site_id' => $siteId, 'business_id' => $businessId, 'status' => 'running',
            'started_at' => date('Y-m-d H:i:s'),
        ]);
        try {
            $result = self::crawl((string)$site['url']);
            if (isset($result['error'])) {
                DB::query('UPDATE site_audit_runs SET status=?, error_message=?, finished_at=NOW() WHERE id=?',
                    ['failed', $result['error'], $runId]);
                return ['run_id' => $runId, 'status' => 'failed', 'score' => null, 'error' => $result['error']];
            }
            foreach ($result['pages'] as $p) {
                DB::insert('site_audit_pages', [
                    'run_id' => $runId, 'url' => mb_substr($p['url'], 0, 500),
                    'status_code' => (int)$p['status'],
                    'title' => $p['title'] !== null ? mb_substr((string)$p['title'], 0, 500) : null,
                    'meta_description' => $p['meta'] !== null ? mb_substr((string)$p['meta'], 0, 500) : null,
                    'h1_count' => (int)$p['h1'], 'depth' => (int)$p['depth'],
                ]);
            }
            foreach ($result['issues'] as $i) {
                DB::insert('site_audit_issues', [
                    'run_id' => $runId, 'severity' => $i['severity'], 'issue_key' => $i['key'],
                    'title' => $i['title'], 'detail' => $i['detail'],
                    'affected_url' => $i['url'] !== null ? mb_substr((string)$i['url'], 0, 500) : null,
                ]);
            }
            DB::query('UPDATE site_audit_runs SET status=?, score=?, pages_crawled=?, finished_at=NOW() WHERE id=?',
                ['completed', $result['score'], count($result['pages']), $runId]);
            return ['run_id' => $runId, 'status' => 'completed', 'score' => $result['score'], 'error' => null];
        } catch (\Throwable $e) {
            error_log('SiteAudit run ' . $runId . ': ' . $e->getMessage());
            try {
                DB::query('UPDATE site_audit_runs SET status=?, error_message=?, finished_at=NOW() WHERE id=?',
                    ['failed', 'The audit could not finish. Please try again in a few minutes.', $runId]);
            } catch (\Throwable $ignored) {}
            return ['run_id' => $runId, 'status' => 'failed', 'score' => null,
                'error' => 'The audit could not finish. Please try again in a few minutes.'];
        }
    }

    /**
     * Bounded same-site crawl. Returns pages + issues + score, or
     * ['error' => friendly message] when the start page cannot be read.
     */
    public static function crawl(string $startUrl): array
    {
        $start = self::normalizeUrl($startUrl);
        if ($start === null || self::fetchableIp($start) === null) {
            return ['error' => 'That website address could not be checked. Enter a public website URL, like https://yourshop.com.'];
        }
        $origin = parse_url($start);
        $base = $origin['scheme'] . '://' . $origin['host'] . (isset($origin['port']) ? ':' . $origin['port'] : '');

        // robots.txt first: honour it, and its absence is itself a finding.
        $robots = self::fetch($base . '/robots.txt');
        $hasRobots = !isset($robots['error']) && (int)$robots['status'] === 200;
        $disallowed = $hasRobots ? self::robotsDisallowed((string)$robots['body']) : [];
        self::pause();

        $sitemap = self::fetch($base . '/sitemap.xml');
        $hasSitemap = !isset($sitemap['error']) && (int)$sitemap['status'] === 200;
        self::pause();

        $queue = [[$start, 0]];
        $seen = [self::dedupeKey($start) => true];
        $pages = [];
        $finalHttps = strtolower((string)$origin['scheme']) === 'https';

        while ($queue && count($pages) < self::MAX_PAGES) {
            [$url, $depth] = array_shift($queue);
            if (!self::robotsAllows($disallowed, $url)) continue;
            $res = self::fetch($url);
            self::pause();
            if (isset($res['error'])) {
                if ($depth === 0 && !$pages) {
                    return ['error' => self::friendlyFetchError($res['error'])];
                }
                $pages[] = ['url' => $url, 'status' => 0, 'title' => null, 'meta' => null, 'h1' => 0, 'depth' => $depth];
                continue;
            }
            $final = (string)($res['final_url'] ?? $url);
            if ($depth === 0) $finalHttps = str_starts_with(strtolower($final), 'https://');
            $status = (int)$res['status'];
            $isHtml = $status >= 200 && $status < 300
                && (str_contains(strtolower((string)$res['content_type']), 'html') || $res['content_type'] === '');
            $parsed = $isHtml ? self::parsePage((string)$res['body'], $final)
                : ['title' => null, 'meta' => null, 'h1' => 0, 'links' => []];
            $pages[] = ['url' => $final, 'status' => $status, 'title' => $parsed['title'],
                'meta' => $parsed['meta'], 'h1' => $parsed['h1'], 'depth' => $depth];

            if ($isHtml && $depth < self::MAX_DEPTH) {
                foreach ($parsed['links'] as $link) {
                    if (!self::sameSite($link, $start) || !self::isCrawlablePath($link)) continue;
                    $key = self::dedupeKey($link);
                    if (isset($seen[$key])) continue;
                    $seen[$key] = true;
                    if (count($pages) + count($queue) < self::MAX_PAGES) $queue[] = [$link, $depth + 1];
                }
            }
        }

        if (!$pages) {
            return ['error' => 'We could not read that website. Check the address and try again.'];
        }
        $analysis = self::analyze($pages, [
            'https' => $finalHttps, 'sitemap' => $hasSitemap, 'robots' => $hasRobots,
        ]);
        return ['pages' => $pages, 'issues' => $analysis['issues'], 'score' => $analysis['score']];
    }

    private static function dedupeKey(string $url): string
    {
        $p = parse_url($url);
        $host = preg_replace('/^www\./', '', strtolower((string)($p['host'] ?? '')));
        $path = rtrim((string)($p['path'] ?? '/'), '/');
        return $host . ($path === '' ? '/' : $path);
    }

    private static function pause(): void
    {
        if (self::REQUEST_DELAY_MS > 0) usleep(self::REQUEST_DELAY_MS * 1000);
    }

    public static function friendlyFetchError(string $code): string
    {
        return match ($code) {
            'timeout' => 'Your website took too long to answer. Try again, or check with your host if it keeps timing out.',
            'blocked_address' => 'That address points somewhere we cannot crawl (a private or internal address). Enter your public website URL.',
            'too_many_redirects', 'bad_redirect' => 'Your website redirected too many times for us to follow. Check your redirect settings and try again.',
            default => 'We could not reach that website. Check the address is public and the site is up, then try again.',
        };
    }

    // ---------------------------------------------------------------
    // Tenant-scoped reads (every query carries business_id)
    // ---------------------------------------------------------------

    public static function sitesFor(int $businessId): array
    {
        return DB::all(
            'SELECT s.*, (SELECT r.score FROM site_audit_runs r WHERE r.site_id=s.id AND r.status=\'completed\' ORDER BY r.id DESC LIMIT 1) AS last_score,
                    (SELECT r.created_at FROM site_audit_runs r WHERE r.site_id=s.id ORDER BY r.id DESC LIMIT 1) AS last_run_at,
                    (SELECT r.status FROM site_audit_runs r WHERE r.site_id=s.id ORDER BY r.id DESC LIMIT 1) AS last_status
             FROM site_audit_sites s WHERE s.business_id=? ORDER BY s.id',
            [$businessId]
        );
    }

    public static function runFor(int $businessId, int $runId): ?array
    {
        return DB::one(
            'SELECT r.*, s.url AS site_url FROM site_audit_runs r
             JOIN site_audit_sites s ON s.id=r.site_id
             WHERE r.id=? AND r.business_id=?',
            [$runId, $businessId]
        );
    }

    public static function issuesFor(int $businessId, int $runId): array
    {
        return DB::all(
            'SELECT i.* FROM site_audit_issues i
             JOIN site_audit_runs r ON r.id=i.run_id
             WHERE i.run_id=? AND r.business_id=?
             ORDER BY FIELD(i.severity,\'critical\',\'warning\',\'notice\'), i.issue_key, i.affected_url',
            [$runId, $businessId]
        );
    }

    public static function pagesFor(int $businessId, int $runId): array
    {
        return DB::all(
            'SELECT p.* FROM site_audit_pages p
             JOIN site_audit_runs r ON r.id=p.run_id
             WHERE p.run_id=? AND r.business_id=? ORDER BY p.depth, p.url',
            [$runId, $businessId]
        );
    }

    /** Runs started today + seconds since the last one, for rate limits. */
    public static function runRateState(int $businessId): array
    {
        $today = (int)DB::scalar(
            'SELECT COUNT(*) FROM site_audit_runs WHERE business_id=? AND created_at >= CURDATE()',
            [$businessId]
        );
        $last = DB::scalar('SELECT MAX(created_at) FROM site_audit_runs WHERE business_id=?', [$businessId]);
        $since = $last ? max(0, time() - strtotime((string)$last)) : PHP_INT_MAX;
        return ['today' => $today, 'seconds_since_last' => $since];
    }

    public static function rateLimitError(array $state): ?string
    {
        if ((int)$state['today'] >= self::MAX_RUNS_PER_DAY) {
            return 'You have run ' . self::MAX_RUNS_PER_DAY . ' audits today, which is the daily limit. Try again tomorrow.';
        }
        if ((int)$state['seconds_since_last'] < self::RUN_COOLDOWN_SECONDS) {
            return 'Please wait a minute between audits so we do not hammer your website.';
        }
        return null;
    }
}
