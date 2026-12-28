<?php
namespace App\Services;

/**
 * Card designer: templates, icons, QR styles and the effective design for a
 * business. Design is stored in dedicated businesses.card_* / qr_* columns
 * (migration 003) so it can be queried/validated column by column; when a
 * column is null we fall back to the business primary/secondary colours so
 * pre-designer businesses keep their existing look.
 */
class CardDesignService
{
    /** Template presets: slug => label + design values. */
    public const TEMPLATES = [
        'paper' => [
            'label' => 'Paper', 'bg' => '#f7f2e7', 'stamp' => '#b45309',
            'reward' => '#92400e', 'text' => '#292524',
            'stamp_icon' => 'check', 'reward_icon' => 'gift',
            'font' => 'Georgia, serif',
        ],
        'cafe' => [
            'label' => 'Cafe', 'bg' => '#3b2314', 'stamp' => '#d97706',
            'reward' => '#f59e0b', 'text' => '#fff7ed',
            'stamp_icon' => 'coffee', 'reward_icon' => 'coffee',
            'font' => 'system-ui, sans-serif',
        ],
        'restaurant' => [
            'label' => 'Restaurant', 'bg' => '#7f1d1d', 'stamp' => '#fbbf24',
            'reward' => '#fde68a', 'text' => '#fffbeb',
            'stamp_icon' => 'star', 'reward_icon' => 'gift',
            'font' => 'Georgia, serif',
        ],
        'beauty' => [
            'label' => 'Beauty', 'bg' => '#fdf2f8', 'stamp' => '#db2777',
            'reward' => '#be185d', 'text' => '#500724',
            'stamp_icon' => 'heart', 'reward_icon' => 'sparkle',
            'font' => 'system-ui, sans-serif',
        ],
        'ice-cream' => [
            'label' => 'Ice Cream', 'bg' => '#db2777', 'stamp' => '#f59e0b',
            'reward' => '#fde68a', 'text' => '#ffffff',
            'stamp_icon' => 'scoop', 'reward_icon' => 'scoop',
            'font' => 'system-ui, sans-serif',
        ],
        'salon' => [
            'label' => 'Salon', 'bg' => '#111827', 'stamp' => '#e5e7eb',
            'reward' => '#fbbf24', 'text' => '#f9fafb',
            'stamp_icon' => 'scissors', 'reward_icon' => 'sparkle',
            'font' => 'system-ui, sans-serif',
        ],
        'bakery' => [
            'label' => 'Bakery', 'bg' => '#fff7ed', 'stamp' => '#c2410c',
            'reward' => '#9a3412', 'text' => '#431407',
            'stamp_icon' => 'gift', 'reward_icon' => 'star',
            'font' => 'Georgia, serif',
        ],
        'car-wash' => [
            'label' => 'Car Wash', 'bg' => '#0c4a6e', 'stamp' => '#38bdf8',
            'reward' => '#bae6fd', 'text' => '#f0f9ff',
            'stamp_icon' => 'car', 'reward_icon' => 'sparkle',
            'font' => 'system-ui, sans-serif',
        ],
        'fitness' => [
            'label' => 'Fitness', 'bg' => '#14532d', 'stamp' => '#4ade80',
            'reward' => '#bbf7d0', 'text' => '#f0fdf4',
            'stamp_icon' => 'bolt', 'reward_icon' => 'star',
            'font' => 'system-ui, sans-serif',
        ],
        'generic' => [
            'label' => 'Generic', 'bg' => '#6d28d9', 'stamp' => '#f59e0b',
            'reward' => '#fde68a', 'text' => '#ffffff',
            'stamp_icon' => 'star', 'reward_icon' => 'gift',
            'font' => 'system-ui, sans-serif',
        ],
    ];

    /** Inline SVG path data (24x24 viewBox, fill) — no emoji, no webfont. */
    public const ICONS = [
        'star' => 'M12 2l2.9 6.26 6.6.57-5 4.36 1.5 6.45L12 16.9 5.99 19.64l1.5-6.45-5-4.36 6.6-.57L12 2z',
        'coffee' => 'M4 8h13v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V8zm13 1h1.5a2.5 2.5 0 0 1 0 5H17v-2h1.5a.5.5 0 0 0 0-1H17V9zM7 2c0 1.2-1 1.6-1 2.8M11 2c0 1.2-1 1.6-1 2.8',
        'scissors' => 'M6 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm0 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm2.2-9.4L20 4l-1-1.6L8 8.2M8 15.8L19 20l1-1.6-11.8-5.8',
        'scoop' => 'M12 2a5 5 0 0 1 5 5c0 1.2-.4 2.2-1.1 3H8.1A5 5 0 0 1 12 2zM8 11h8l-3.2 9.2a1 1 0 0 1-1.9 0L8 11z',
        'heart' => 'M12 21s-7.5-4.7-10-9.3C.4 8.6 2.3 5 5.7 5c2 0 3.4 1.1 4.3 2.4h4C15 6.1 16.4 5 18.3 5c3.4 0 5.3 3.6 3.7 6.7C19.5 16.3 12 21 12 21z',
        'check' => 'M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z',
        'gift' => 'M20 7h-2.2A3.5 3.5 0 0 0 14 3.6C12.6 3.6 12 5 12 6c0-1-.6-2.4-2-2.4A3.5 3.5 0 0 0 6.2 7H4v4h7V9h2v2h7V7zM5 13v8h6v-8H5zm8 8h6v-8h-6v8z',
        'sparkle' => 'M12 2l1.8 6.2L20 10l-6.2 1.8L12 18l-1.8-6.2L4 10l6.2-1.8L12 2zm7 11l.9 3.1L23 17l-3.1.9L19 21l-.9-3.1L15 17l3.1-.9L19 13z',
        'car' => 'M5 11l1.5-4.5A2 2 0 0 1 8.4 5h7.2a2 2 0 0 1 1.9 1.5L19 11h1a1 1 0 0 1 1 1v5h-2v2h-3v-2H8v2H5v-2H3v-5a1 1 0 0 1 1-1h1zm2.2 0h9.6l-1-3H8.2l-1 3zM7 15.5A1.5 1.5 0 1 0 7 12.5a1.5 1.5 0 0 0 0 3zm10 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z',
        'bolt' => 'M13 2L4 14h6l-1 8 9-12h-6l1-8z',
    ];

    /** QR frame styles for poster / stand graphic. */
    public const QR_STYLES = [
        'elegant' => ['label' => 'Elegant', 'radius' => 4, 'border' => '2px solid', 'pattern' => 'none', 'font' => 'Georgia, serif', 'letter_spacing' => '.08em'],
        'simple' => ['label' => 'Simple', 'radius' => 12, 'border' => '1px solid', 'pattern' => 'none', 'font' => 'system-ui, sans-serif', 'letter_spacing' => '0'],
        'dotted' => ['label' => 'Dotted', 'radius' => 16, 'border' => '3px dotted', 'pattern' => 'dots', 'font' => 'system-ui, sans-serif', 'letter_spacing' => '.02em'],
        'rounded' => ['label' => 'Rounded', 'radius' => 28, 'border' => '2px solid', 'pattern' => 'none', 'font' => 'system-ui, sans-serif', 'letter_spacing' => '0'],
        'boho' => ['label' => 'Boho', 'radius' => 24, 'border' => '3px double', 'pattern' => 'dots', 'font' => 'Georgia, serif', 'letter_spacing' => '.04em'],
        'artistic' => ['label' => 'Artistic', 'radius' => 6, 'border' => '4px solid', 'pattern' => 'stripes', 'font' => 'system-ui, sans-serif', 'letter_spacing' => '.12em'],
    ];

    public static function validColor(?string $color, string $fallback): string
    {
        return $color && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : $fallback;
    }

    public static function validIcon(?string $icon, string $fallback = 'star'): string
    {
        return $icon && isset(self::ICONS[$icon]) ? $icon : $fallback;
    }

    public static function validTemplate(?string $slug): string
    {
        return $slug && isset(self::TEMPLATES[$slug]) ? $slug : 'paper';
    }

    public static function validQrStyle(?string $slug): string
    {
        return $slug && isset(self::QR_STYLES[$slug]) ? $slug : 'simple';
    }

    /** QR module (dot) shapes, independent of the frame style above. */
    public const QR_MODULE_STYLES = [
        'classic' => 'Classic squares',
        'rounded' => 'Rounded',
        'dots' => 'Dots',
        'elegant' => 'Elegant',
        'boho' => 'Boho',
        'artistic' => 'Artistic',
    ];

    public static function validQrModuleStyle(?string $slug): string
    {
        return $slug && isset(self::QR_MODULE_STYLES[$slug]) ? $slug : 'classic';
    }

    /**
     * Scannability guard: QR modules must be clearly darker than the
     * background. Inverted or low-contrast codes fail on real phone
     * cameras in shop lighting, so we require dark-on-light at >= 4:1.
     */
    public static function qrContrastOk(string $fg, string $bg): bool
    {
        return self::luminance($fg) < self::luminance($bg)
            && self::contrastRatio($fg, $bg) >= 4.0;
    }

    /** Safe fallback colours when a saved/picked pair would not scan. */
    public static function qrSafeColors(string $fg, string $bg): array
    {
        return self::qrContrastOk($fg, $bg) ? [$fg, $bg] : ['#111827', '#ffffff'];
    }

    /** WCAG relative luminance of a #rrggbb colour. */
    public static function luminance(string $hex): float
    {
        $hex = ltrim(strtolower($hex), '#');
        if (!preg_match('/^[0-9a-f]{6}$/', $hex)) return 0.0;
        $lin = static function (int $v): float {
            $c = $v / 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $lin(hexdec(substr($hex, 0, 2)))
             + 0.7152 * $lin(hexdec(substr($hex, 2, 2)))
             + 0.0722 * $lin(hexdec(substr($hex, 4, 2)));
    }

    /** WCAG contrast ratio between two #rrggbb colours (1.0–21.0). */
    public static function contrastRatio(string $a, string $b): float
    {
        $la = self::luminance($a); $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * Foreground colour guaranteed readable on $bg (WCAG 1.4.3, >= 4.5:1):
     * keep the preferred colour when it passes, otherwise black or white,
     * whichever contrasts more. Brand colours stay; unreadable text does not
     * (20261224h: purple card bg + dark preset text was 2.14:1).
     */
    public static function readableOn(string $bg, string $preferred): string
    {
        if (self::contrastRatio($bg, $preferred) >= 4.5) return strtolower($preferred);
        return self::contrastRatio($bg, '#ffffff') >= self::contrastRatio($bg, '#000000')
            ? '#ffffff' : '#000000';
    }

    /** Effective design for a business row (designer columns over brand colours). */
    public static function design(array $business): array
    {
        $template = self::validTemplate($business['card_template'] ?? null);
        $preset = self::TEMPLATES[$template];
        $hasCustom = !empty($business['card_bg_color']);
        $bg = self::validColor($business['card_bg_color'] ?? null, $hasCustom ? $preset['bg'] : ($business['primary_color'] ?? $preset['bg']));
        $stamp = self::validColor($business['card_stamp_color'] ?? null, $business['secondary_color'] ?? $preset['stamp']);
        $text = self::readableOn($bg, self::validColor($business['card_text_color'] ?? null, $preset['text']));
        return [
            'template' => $template,
            'template_label' => $preset['label'],
            'bg' => $bg,
            'stamp' => $stamp,
            'stamp_text' => self::readableOn($stamp, $text),
            'reward' => self::readableOn($bg, self::validColor($business['card_reward_color'] ?? null, $preset['reward'])),
            'text' => $text,
            'stamp_icon' => self::validIcon($business['card_stamp_icon'] ?? null, $preset['stamp_icon']),
            'reward_icon' => self::validIcon($business['card_reward_icon'] ?? null, $preset['reward_icon']),
            'header_image' => $business['card_header_image'] ?? null,
            'font' => $preset['font'],
            'logo' => $business['logo_path'] ?? null,
        ];
    }

    /** QR presentation settings for a business row. */
    public static function qrSettings(array $business): array
    {
        $style = self::validQrStyle($business['qr_style'] ?? null);
        $color = self::validColor($business['qr_color'] ?? null, '#111827');
        $bg = self::validColor($business['qr_bg_color'] ?? null, '#ffffff');
        [$color, $bg] = self::qrSafeColors($color, $bg);
        return [
            'style' => $style,
            'style_def' => self::QR_STYLES[$style],
            'module_style' => self::validQrModuleStyle($business['qr_module_style'] ?? null),
            'color' => $color,
            'bg' => $bg,
            'center_logo' => !empty($business['qr_center_logo']),
        ];
    }

    /** Inline SVG icon markup (currentColor fill). */
    public static function iconSvg(string $icon, int $size = 20): string
    {
        $path = self::ICONS[self::validIcon($icon)];
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . e($path) . '"/></svg>';
    }

    /** Quarterly price = monthly x 3 minus 10%, rounded to .99. */
    public static function quarterlyPrice(float $monthly): float
    {
        if ($monthly <= 0) return 0.0;
        return max(0.99, floor($monthly * 3 * 0.9) + 0.99);
    }

    /** Monthly-equivalent cost for a billing interval. */
    public static function monthlyEquivalent(array $plan, string $interval): float
    {
        return match ($interval) {
            'yearly' => round((float)($plan['price_yearly'] ?? 0) / 12, 2),
            'quarterly' => round(self::intervalPrice($plan, 'quarterly') / 3, 2),
            default => (float)($plan['price_monthly'] ?? 0),
        };
    }

    /** Amount charged per billing period for an interval. */
    public static function intervalPrice(array $plan, string $interval): float
    {
        return match ($interval) {
            'yearly' => (float)($plan['price_yearly'] ?? 0),
            'quarterly' => isset($plan['price_quarterly']) && (float)$plan['price_quarterly'] > 0
                ? (float)$plan['price_quarterly']
                : self::quarterlyPrice((float)($plan['price_monthly'] ?? 0)),
            default => (float)($plan['price_monthly'] ?? 0),
        };
    }

    public static function normalizeInterval(?string $interval): string
    {
        return in_array($interval, ['monthly', 'quarterly', 'yearly'], true) ? $interval : 'monthly';
    }
}
