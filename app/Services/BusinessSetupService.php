<?php
namespace App\Services;

/**
 * Business profile setup helpers (20261228d): website URL validation
 * and clean location-hours normalising/rendering.
 *
 * Hours are stored per day (mon..sun). Legacy shapes still in the wild:
 * {mon_fri, sat, sun} from onboarding/locations, and ad-hoc keys such
 * as {mon_thu, fri, sat_sun, hours} written by hand. normalizeHours()
 * folds all of them into per-day values; formatHours() groups
 * consecutive days with identical hours so the public page reads
 * "Mon–Thu 1–9pm · Fri 12–10pm · Sat–Sun 8am–10pm" with no duplication.
 */
class BusinessSetupService
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    private const DAY_LABELS = [
        'mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu',
        'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun',
    ];

    /**
     * Normalise a website URL. Returns null for empty input, the
     * normalised https URL, or false when invalid. Scheme is optional
     * on input; only http/https with a dotted host are accepted.
     */
    public static function normalizeWebsiteUrl(?string $input): string|false|null
    {
        $url = trim((string)$input);
        if ($url === '') return null;
        if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
        if (strlen($url) > 255 || preg_match('/\s/', $url)) return false;
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) return false;
        $host = strtolower($parts['host']);
        if (!str_contains($host, '.') || !preg_match('/^[a-z0-9.\-]+$/', $host)) return false;
        if (!empty($parts['user']) || !empty($parts['pass'])) return false;
        $scheme = strtolower($parts['scheme'] ?? 'https');
        if (!in_array($scheme, ['http', 'https'], true)) return false;
        $out = $scheme . '://' . $host;
        if (!empty($parts['port'])) $out .= ':' . (int)$parts['port'];
        $path = $parts['path'] ?? '';
        if ($path !== '' && $path !== '/') $out .= $path;
        if (!empty($parts['query'])) $out .= '?' . $parts['query'];
        return $out;
    }

    /** Fold any stored hours shape into per-day mon..sun values (null = unset). */
    public static function normalizeHours(array|string|null $hours): array
    {
        if (is_string($hours)) $hours = json_decode($hours, true) ?: [];
        $hours = is_array($hours) ? $hours : [];
        $get = fn(string $k) => isset($hours[$k]) && trim((string)$hours[$k]) !== ''
            ? self::cleanHoursValue((string)$hours[$k]) : null;
        $out = array_fill_keys(self::DAYS, null);
        // Broad legacy ranges first, narrower keys override them.
        if ($v = $get('mon_fri')) foreach (['mon','tue','wed','thu','fri'] as $d) $out[$d] = $v;
        if ($v = $get('mon_thu')) foreach (['mon','tue','wed','thu'] as $d) $out[$d] = $v;
        if ($v = $get('sat_sun')) { $out['sat'] = $v; $out['sun'] = $v; }
        if ($v = $get('fri')) $out['fri'] = $v;
        if ($v = $get('sat')) $out['sat'] = $v;
        if ($v = $get('sun')) $out['sun'] = $v;
        foreach (self::DAYS as $d) if ($v = $get($d)) $out[$d] = $v;
        return $out;
    }

    /** Clean display string, grouping consecutive identical days. */
    public static function formatHours(array|string|null $hours): string
    {
        $days = self::normalizeHours($hours);
        $groups = [];
        $start = null; $prev = null; $value = null;
        foreach (self::DAYS as $day) {
            $v = $days[$day];
            if ($v === null) {
                if ($start !== null) $groups[] = [$start, $prev, $value];
                $start = $prev = $value = null;
                continue;
            }
            if ($start !== null && $v === $value) { $prev = $day; continue; }
            if ($start !== null) $groups[] = [$start, $prev, $value];
            $start = $prev = $day; $value = $v;
        }
        if ($start !== null) $groups[] = [$start, $prev, $value];
        $parts = [];
        foreach ($groups as [$a, $b, $v]) {
            $label = $a === $b ? self::DAY_LABELS[$a]
                : self::DAY_LABELS[$a] . '–' . self::DAY_LABELS[$b];
            $parts[] = $label . ' ' . $v;
        }
        return implode(' · ', $parts);
    }

    /** Canonical hours_json to store: per-day keys only, unset days omitted. */
    public static function hoursJson(array|string|null $hours): string
    {
        return json_encode(array_filter(self::normalizeHours($hours), fn($v) => $v !== null), JSON_UNESCAPED_UNICODE);
    }

    private static function cleanHoursValue(string $v): string
    {
        $v = trim(preg_replace('/\s+/', ' ', $v));
        // "1-9pm" / "8am-10pm" -> en dash, matching site typography.
        return preg_replace('/(?<=\d|am|pm)\s*-\s*(?=\d)/i', '–', $v);
    }
}
