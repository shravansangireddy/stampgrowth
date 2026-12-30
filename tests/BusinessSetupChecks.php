<?php
use App\Services\BusinessSetupService as BS;

echo "Business setup: website, hours, checklist\n";
check('website: bare domain gets https', BS::normalizeWebsiteUrl('mochascoops.com') === 'https://mochascoops.com');
check('website: full url kept, trailing slash dropped', BS::normalizeWebsiteUrl('https://mochascoops.com/') === 'https://mochascoops.com');
check('website: empty is null', BS::normalizeWebsiteUrl('  ') === null);
check('website: javascript scheme refused', BS::normalizeWebsiteUrl('javascript:alert(1)') === false);
check('website: no dot refused', BS::normalizeWebsiteUrl('localhost') === false);
check('website: credentials refused', BS::normalizeWebsiteUrl('https://user:pass@example.com') === false);

$mocha = ['mon_thu' => '1-9pm', 'fri' => '12-10pm', 'sat_sun' => '8am-10pm',
          'mon_fri' => 'Mon-Thu 1-9pm, Fri 12-10pm', 'sat' => '8am-10pm', 'sun' => '8am-10pm',
          'hours' => 'Mon-Thu 1-9pm, Fri 12-10pm, Sat-Sun 8am-10pm'];
check('hours: Mochascoops messy shape renders clean, no duplication',
    BS::formatHours($mocha) === 'Mon–Thu 1–9pm · Fri 12–10pm · Sat–Sun 8am–10pm');
check('hours: legacy mon_fri/sat/sun shape',
    BS::formatHours(['mon_fri' => '9:00–18:00', 'sat' => '10:00–16:00', 'sun' => 'Closed'])
    === 'Mon–Fri 9:00–18:00 · Sat 10:00–16:00 · Sun Closed');
check('hours: per-day canonical json',
    BS::hoursJson($mocha) === '{"mon":"1–9pm","tue":"1–9pm","wed":"1–9pm","thu":"1–9pm","fri":"12–10pm","sat":"8am–10pm","sun":"8am–10pm"}');
check('hours: empty renders empty', BS::formatHours([]) === '' && BS::formatHours(null) === '');

$read = fn($p) => file_get_contents(__DIR__ . '/../' . $p);
check('migration 023 idempotent website_url',
    str_contains($read('database/migrations/023_business_website.sql'), 'website_url VARCHAR(255) NULL')
    && str_contains($read('database/schema.sql'), 'website_url VARCHAR(255) NULL'));
check('branding form has labelled website field',
    str_contains($read('app/Views/dashboard/branding.php'), 'for="website-url"')
    && str_contains($read('app/Views/dashboard/branding.php'), 'name="website_url"'));
check('public page shows website link + LocalBusiness schema + clean hours',
    str_contains($read('app/Views/customer/business.php'), "website_url")
    && str_contains($read('app/Views/customer/business.php'), 'LocalBusiness')
    && str_contains($read('app/Views/customer/business.php'), 'formatHours'));
check('checklist covers website, location details, Google Place ID',
    str_contains($read('app/Services/OnboardingService.php'), "'key' => 'website'")
    && str_contains($read('app/Services/OnboardingService.php'), "'key' => 'location_details'")
    && str_contains($read('app/Services/OnboardingService.php'), "'key' => 'google_place'"));
check('build bumped to 20261230a', str_contains($read('public/version.json'), '20261230a'));
