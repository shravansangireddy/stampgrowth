<?php
namespace App\Services;

/**
 * StampGrowth's own kit mockups (20261220g), drawn as SVG.
 *
 * There's no stock to photograph, so these are labelled design mockups
 * wherever they appear, and they deliberately show nothing a supplier
 * hasn't confirmed: no materials, no finishes, no shop branding printed on
 * the piece, and no Google logo (plain words only). The ask on the artwork
 * is the same one the software makes — "How did we do?", everyone, no
 * rating mentioned and nothing offered in return.
 *
 * The QR in the mockups is a real code for /review-kits rather than random
 * squares. Somebody will point a phone at the screen eventually, and
 * landing on the kit page beats landing nowhere.
 */
class ReviewKitMockup
{
    private const PURPLE = '#6d28d9';
    private const DEEP = '#2a1657';
    private const AMBER = '#f59e0b';
    private const INK = '#17112b';

    private static ?string $qrPath = null;
    private static int $qrModules = 25;

    public static function svg(string $kind, string $label): string
    {
        $id = 'sgk' . substr(md5($kind . $label . uniqid('', true)), 0, 8);
        $body = match ($kind) {
            'stand' => self::stand($id),
            'sticker' => self::sticker($id),
            'plate' => self::plate($id),
            'bundle' => self::bundle($id),
            default => self::card($id),
        };
        return '<svg viewBox="0 0 360 260" role="img" aria-label="' . e($label) . ' design mockup" '
            . 'style="width:100%;height:auto;display:block" xmlns="http://www.w3.org/2000/svg">'
            . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1">'
            . '<stop offset="0" stop-color="' . self::PURPLE . '"/><stop offset="1" stop-color="' . self::DEEP . '"/>'
            . '</linearGradient></defs>'
            . '<rect width="360" height="260" rx="18" fill="#f4f1fd"/>'
            . $body
            . '<text x="346" y="250" text-anchor="end" font-family="Arial,sans-serif" font-size="9" '
            . 'letter-spacing="1.5" fill="#8b84ad">DESIGN MOCKUP</text></svg>';
    }

    private static function qr(float $x, float $y, float $size): string
    {
        if (self::$qrPath === null) {
            $matrix = null;
            try { $matrix = QrEncoderService::matrix(app_url('review-kits')); } catch (\Throwable $e) {}
            $path = '';
            if ($matrix) {
                self::$qrModules = count($matrix);
                // Horizontal runs, not one rect per module: the same code
                // renders six times on the catalogue page.
                foreach ($matrix as $r => $row) {
                    $row = array_values((array)$row);
                    for ($c = 0; $c < count($row); $c++) {
                        if (!$row[$c]) continue;
                        $start = $c;
                        while ($c + 1 < count($row) && $row[$c + 1]) $c++;
                        $path .= 'M' . $start . ' ' . $r . 'h' . ($c - $start + 1) . 'v1H' . $start . 'z';
                    }
                }
            }
            self::$qrPath = $path;
        }
        $pad = $size * 0.07;
        $scale = ($size - 2 * $pad) / max(1, self::$qrModules);
        return '<rect x="' . $x . '" y="' . $y . '" width="' . $size . '" height="' . $size . '" rx="8" fill="#fff"/>'
            . '<g transform="translate(' . ($x + $pad) . ' ' . ($y + $pad) . ') scale(' . round($scale, 4) . ')" fill="' . self::INK . '">'
            . '<path d="' . self::$qrPath . '"/></g>';
    }

    /** Five outline stars — the shape of a review, not a rating being asked for. */
    private static function stars(float $cx, float $y, float $r = 9, string $color = self::AMBER): string
    {
        $out = '';
        for ($i = 0; $i < 5; $i++) {
            $x = $cx + ($i - 2) * $r * 2.4;
            $points = [];
            for ($k = 0; $k < 10; $k++) {
                $radius = $k % 2 === 0 ? $r : $r * 0.45;
                $angle = -M_PI / 2 + $k * M_PI / 5;
                $points[] = round($x + $radius * cos($angle), 1) . ',' . round($y + $radius * sin($angle), 1);
            }
            $out .= '<polygon points="' . implode(' ', $points) . '" fill="none" stroke="' . $color
                . '" stroke-width="1.8" stroke-linejoin="round"/>';
        }
        return $out;
    }

    private static function waves(float $x, float $y, float $s = 1.0, string $color = '#fff'): string
    {
        $out = '<circle cx="' . $x . '" cy="' . $y . '" r="' . (2.6 * $s) . '" fill="' . $color . '"/>';
        foreach ([8, 14, 20] as $r) {
            $r *= $s;
            $out .= '<path d="M' . ($x + $r * 0.55) . ' ' . ($y - $r * 0.84) . ' A' . $r . ' ' . $r
                . ' 0 0 1 ' . ($x + $r * 0.55) . ' ' . ($y + $r * 0.84) . '" fill="none" stroke="' . $color
                . '" stroke-width="' . (2.4 * $s) . '" stroke-linecap="round"/>';
        }
        return $out;
    }

    private static function text(float $x, float $y, string $s, int $size, string $fill = '#fff',
                                 string $anchor = 'middle', bool $bold = true, float $spacing = 0): string
    {
        return '<text x="' . $x . '" y="' . $y . '" text-anchor="' . $anchor . '" font-family="Arial,Helvetica,sans-serif"'
            . ' font-size="' . $size . '"' . ($bold ? ' font-weight="bold"' : '')
            . ($spacing ? ' letter-spacing="' . $spacing . '"' : '') . ' fill="' . $fill . '">' . e($s) . '</text>';
    }

    private static function card(string $id): string
    {
        return '<g transform="rotate(-3 180 130)">'
            . '<rect x="38" y="52" width="284" height="168" rx="16" fill="rgba(23,17,43,.18)"/>'
            . '<rect x="34" y="46" width="284" height="168" rx="16" fill="url(#' . $id . ')"/>'
            . '<circle cx="300" cy="46" r="70" fill="rgba(255,255,255,.08)"/>'
            . self::text(58, 82, 'StampGrowth', 11, '#cbbcf5', 'start', true, 1.6)
            . self::text(58, 116, 'How did', 27, '#fff', 'start')
            . self::text(58, 146, 'we do?', 27, '#fff', 'start')
            . self::stars(112, 172, 8)
            . self::text(58, 200, 'Review us on Google', 12, '#e7dfff', 'start', false)
            . self::qr(216, 72, 82)
            . self::waves(218, 182, 0.8)
            . self::text(242, 187, 'Tap or scan', 11, '#fff', 'start')
            . self::text(216, 204, 'No app needed', 9, '#cbbcf5', 'start', false)
            . '</g>';
    }

    private static function stand(string $id): string
    {
        return '<ellipse cx="180" cy="232" rx="92" ry="9" fill="rgba(23,17,43,.14)"/>'
            . '<path d="M112 232 L146 208 L214 208 L248 232 Z" fill="' . self::DEEP . '"/>'
            . '<rect x="108" y="14" width="144" height="200" rx="14" fill="url(#' . $id . ')"/>'
            . '<circle cx="252" cy="14" r="56" fill="rgba(255,255,255,.08)"/>'
            . self::text(180, 42, 'StampGrowth', 10, '#cbbcf5', 'middle', true, 1.6)
            . self::text(180, 72, 'How did', 24)
            . self::text(180, 98, 'we do?', 24)
            . self::stars(180, 118, 7)
            . self::qr(143, 130, 74)
            . self::waves(132, 200, 0.65)
            . self::text(160, 204, 'Tap or scan', 11, '#fff', 'start')
            . self::text(180, 210, '', 9);
    }

    private static function sticker(string $id): string
    {
        return '<circle cx="183" cy="133" r="104" fill="rgba(23,17,43,.15)"/>'
            . '<circle cx="180" cy="128" r="104" fill="url(#' . $id . ')"/>'
            . '<circle cx="180" cy="128" r="94" fill="none" stroke="rgba(255,255,255,.35)" stroke-width="1.6" stroke-dasharray="4 5"/>'
            . self::text(180, 58, 'How did we do?', 19)
            . self::stars(180, 78, 7)
            . self::qr(141, 90, 78)
            . self::waves(138, 188, 0.65)
            . self::text(172, 192, 'Tap or scan', 12, '#fff', 'start')
            . self::text(180, 212, 'Review us on Google · No app', 9, '#cbbcf5', 'middle', false);
    }

    private static function plate(string $id): string
    {
        $screws = '';
        foreach ([[96, 36], [264, 36], [96, 224], [264, 224]] as [$x, $y]) {
            $screws .= '<circle cx="' . $x . '" cy="' . $y . '" r="5" fill="#d8d2ee"/>'
                . '<line x1="' . ($x - 3) . '" y1="' . $y . '" x2="' . ($x + 3) . '" y2="' . $y . '" stroke="#8b84ad" stroke-width="1.6"/>';
        }
        return '<rect x="84" y="26" width="196" height="212" rx="14" fill="rgba(23,17,43,.16)"/>'
            . '<rect x="80" y="20" width="196" height="212" rx="14" fill="#fff"/>'
            . '<rect x="80" y="20" width="196" height="66" rx="14" fill="url(#' . $id . ')"/>'
            . '<rect x="80" y="66" width="196" height="20" fill="url(#' . $id . ')"/>'
            . self::text(178, 52, 'How did we do?', 20)
            . self::stars(178, 72, 7)
            . self::qr(104, 102, 86)
            . self::waves(212, 126, 1.0, self::PURPLE)
            . self::text(178, 206, 'Tap or scan', 14, self::INK)
            . self::text(178, 224, 'Review us on Google · No app needed', 9, '#6b6489', 'middle', false)
            . $screws;
    }

    private static function bundle(string $id): string
    {
        return '<ellipse cx="180" cy="234" rx="130" ry="9" fill="rgba(23,17,43,.13)"/>'
            // stand at the back
            . '<path d="M58 228 L84 208 L140 208 L166 228 Z" fill="' . self::DEEP . '"/>'
            . '<rect x="62" y="34" width="104" height="178" rx="12" fill="url(#' . $id . ')"/>'
            . self::text(114, 68, 'How did', 17)
            . self::text(114, 88, 'we do?', 17)
            . self::stars(114, 104, 5.5)
            . self::qr(84, 116, 60)
            . self::text(114, 196, 'Tap or scan', 10)
            // card leaning in front
            . '<g transform="rotate(-6 232 176)">'
            . '<rect x="150" y="128" width="168" height="100" rx="12" fill="rgba(23,17,43,.18)"/>'
            . '<rect x="147" y="124" width="168" height="100" rx="12" fill="#fff"/>'
            . '<rect x="147" y="124" width="168" height="30" rx="12" fill="url(#' . $id . ')"/>'
            . '<rect x="147" y="140" width="168" height="14" fill="url(#' . $id . ')"/>'
            . self::text(163, 145, 'Review us on Google', 11, '#fff', 'start')
            . self::qr(163, 162, 50)
            . self::waves(232, 182, 0.8, self::PURPLE)
            . self::text(232, 212, 'No app', 10, '#6b6489', 'start', false)
            . '</g>'
            // sticker
            . '<circle cx="286" cy="74" r="46" fill="rgba(23,17,43,.15)"/>'
            . '<circle cx="284" cy="71" r="46" fill="' . self::AMBER . '"/>'
            . self::qr(262, 42, 44)
            . self::text(284, 104, 'Tap or scan', 9, self::INK);
    }
}
