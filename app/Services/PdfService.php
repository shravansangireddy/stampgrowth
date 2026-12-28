<?php
namespace App\Services;

/** Generates valid PDFs by hand (no library needed). */
class PdfService
{
    private static function escape($s): string
    {
        // PDF standard fonts are Latin-1. Transliterate the punctuation our
        // copy actually uses before stripping the rest, or an em dash in the
        // staff script would vanish and weld two sentences together.
        $s = str_replace(
            ['—', '–', '‘', '’', '“', '”', '…', '★', '✓', '·', ' '],
            ['-', '-', "'", "'", '"', '"', '...', '-star', '', '-', ' '],
            (string)$s);
        $s = preg_replace('/[^\x20-\x7E]/', '', $s);
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    /** Printable ASCII length, matching what escape() will leave behind. */
    private static function plain(string $s): string
    {
        $s = str_replace(['—', '–', '‘', '’', '“', '”', '…', '★', '·'],
            ['-', '-', "'", "'", '"', '"', '...', '-star', '-'], $s);
        return (string)preg_replace('/[^\x20-\x7E]/', '', $s);
    }

    /**
     * Assemble pages into one PDF (20261220f).
     *
     * The builder used to know about exactly one page and one image, which
     * was fine while every download was a poster. A starter kit is five
     * pages and a counter card needs the shop's logo beside its QR, so a
     * page now carries its own size and a named map of JPEGs. Fonts are
     * shared; image objects aren't, because two pages embedding the same
     * QR at different sizes is still one QR and deduplicating it isn't
     * worth the bookkeeping at this file size.
     *
     * Each page: ['content' => string, 'box' => [0,0,w,h],
     *             'images' => ['Im1' => jpegBytes, ...]]
     */
    private static function buildPages(array $pages): string
    {
        $objects = [];
        // 1 catalog, 2 pages, 3/4 fonts, then page and content objects.
        $pageIds = [];
        $next = 5;
        $plan = [];
        foreach ($pages as $page) {
            $pageId = $next++;
            $contentId = $next++;
            $imageIds = [];
            foreach (($page['images'] ?? []) as $name => $jpeg) {
                if ($jpeg !== null && $jpeg !== '') $imageIds[$name] = $next++;
            }
            $pageIds[] = $pageId;
            $plan[] = [$page, $pageId, $contentId, $imageIds];
        }
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids ["
            . implode(' ', array_map(fn($id) => "$id 0 R", $pageIds))
            . "] /Count " . count($pageIds) . " >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";
        foreach ($plan as [$page, $pageId, $contentId, $imageIds]) {
            $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >>';
            if ($imageIds) {
                $resources .= ' /XObject <<';
                foreach ($imageIds as $name => $id) $resources .= " /$name $id 0 R";
                $resources .= ' >>';
            }
            $resources .= ' >>';
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox ["
                . implode(' ', $page['box'] ?? [0, 0, 595, 842])
                . "] /Contents $contentId 0 R /Resources $resources >>";
            $objects[$contentId] = "<< /Length " . strlen($page['content'])
                . " >>\nstream\n" . $page['content'] . "\nendstream";
            foreach ($imageIds as $name => $id) {
                $jpeg = $page['images'][$name];
                $size = @getimagesizefromstring($jpeg);
                $w = $size[0] ?? 300; $h = $size[1] ?? 300;
                $objects[$id] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h "
                    . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "
                    . strlen($jpeg) . " >>\nstream\n$jpeg\nendstream";
            }
        }
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[$i] = strlen($pdf);
            $pdf .= "$i 0 obj\n$obj\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= str_pad((string)($offsets[$i] ?? 0), 10, '0', STR_PAD_LEFT) . " 00000 n \n";
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }

    private static function build(string $content, array $mediaBox = [0, 0, 595, 842], ?string $jpeg = null): string
    {
        return self::buildPages([[
            'content' => $content, 'box' => $mediaBox,
            'images' => $jpeg !== null ? ['Im1' => $jpeg] : [],
        ]]);
    }

    /**
     * The shop's logo as JPEG bytes plus its shape, or null.
     *
     * Uploads can be PNG, WebP or GIF with transparency, and PDF image
     * objects here are DCTDecode, so GD flattens the logo onto white.
     * A logo that won't decode costs the logo, never the download.
     */
    private static function logoJpeg(array $business): ?array
    {
        if (empty($business['logo_path']) || !function_exists('imagecreatefromstring')) return null;
        $file = dirname(__DIR__, 2) . '/storage/uploads/' . basename((string)$business['logo_path']);
        if (!is_file($file)) return null;
        $bytes = @file_get_contents($file);
        $src = $bytes ? @imagecreatefromstring($bytes) : false;
        if (!$src) return null;
        $w = imagesx($src); $h = imagesy($src);
        if ($w < 1 || $h < 1) { imagedestroy($src); return null; }
        // Cap the long side: a 4000px logo shouldn't make a poster 8 MB.
        $scale = min(1.0, 600 / max($w, $h));
        $tw = max(1, (int)round($w * $scale)); $th = max(1, (int)round($h * $scale));
        $canvas = imagecreatetruecolor($tw, $th);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 90);
        $jpeg = ob_get_clean();
        imagedestroy($src); imagedestroy($canvas);
        return $jpeg ? ['jpeg' => $jpeg, 'w' => $tw, 'h' => $th] : null;
    }

    /** Place a named image inside a box, keeping its shape, centred. */
    private static function imageInBox(string $name, array $image, float $x, float $y, float $w, float $h): string
    {
        $scale = min($w / max(1, $image['w']), $h / max(1, $image['h']));
        $dw = $image['w'] * $scale; $dh = $image['h'] * $scale;
        return sprintf("q %.1f 0 0 %.1f %.1f %.1f cm /%s Do Q\n",
            $dw, $dh, $x + ($w - $dw) / 2, $y + ($h - $dh) / 2, $name);
    }

    /** Word-wrap for the hand-built text pages. Long URLs break rather than run off. */
    public static function wrapPdfText(string $text, int $chars = 92): array
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', self::plain($text)) as $paragraph) {
            $paragraph = trim((string)$paragraph);
            if ($paragraph === '') { $lines[] = ''; continue; }
            $line = '';
            foreach (preg_split('/\s+/', $paragraph) as $word) {
                while (strlen($word) > $chars) {
                    if ($line !== '') { $lines[] = $line; $line = ''; }
                    $lines[] = substr($word, 0, $chars);
                    $word = substr($word, $chars);
                }
                if ($line === '') $line = $word;
                elseif (strlen($line) + 1 + strlen($word) <= $chars) $line .= ' ' . $word;
                else { $lines[] = $line; $line = $word; }
            }
            if ($line !== '') $lines[] = $line;
        }
        return $lines;
    }

    public static function simplePdf(string $title, array $lines): string
    {
        $content = "BT /F2 20 Tf 56 780 Td (" . self::escape($title) . ") Tj ET\n";
        $y = 740;
        foreach ($lines as $line) {
            $size = str_starts_with((string)$line, '## ') ? 14 : 11;
            $text = str_starts_with((string)$line, '## ') ? substr((string)$line, 3) : (string)$line;
            $font = $size === 14 ? 'F2' : 'F1';
            $content .= "BT /$font $size Tf 56 $y Td (" . self::escape($text) . ") Tj ET\n";
            $y -= ($size + 8);
            if ($y < 56) break;
        }
        return self::build($content);
    }

    /** QR code as JPEG bytes: generated locally (QrService), colours + logo. */
    private static function qrJpeg(string $data, int $size = 600, string $fg = '#111827', string $bg = '#ffffff', ?string $logoPath = null, string $moduleStyle = 'classic'): ?string
    {
        $png = QrService::pngBytes($data, $size, $fg, $bg, $logoPath, $moduleStyle);
        if ($png === null || !function_exists('imagecreatefromstring')) return null;
        $img = @imagecreatefromstring($png);
        if (!$img) return null;
        ob_start();
        imagejpeg($img, null, 92);
        $jpeg = ob_get_clean();
        imagedestroy($img);
        return $jpeg ?: null;
    }

    private static function rgbOps(string $hex): string
    {
        if (!preg_match('/^#([0-9a-f]{6})$/i', $hex, $m)) { $m = [null, '6d28d9']; }
        $n = hexdec($m[1]);
        return sprintf('%.3f %.3f %.3f', (($n >> 16) & 255) / 255, (($n >> 8) & 255) / 255, ($n & 255) / 255);
    }

    private static function centered(string $text, float $y, int $size, string $font = 'F2', float $pageWidth = 595): string
    {
        $clean = self::plain($text);
        $width = strlen($clean) * $size * ($font === 'F2' ? 0.60 : 0.52);
        $x = max(36, ($pageWidth - $width) / 2);
        return sprintf("BT /%s %d Tf %.1f %.1f Td (%s) Tj ET\n", $font, $size, $x, $y, self::escape($text));
    }

    /**
     * Branded QR poster / table tent.
     * $format: 'a4' poster or 'tent' (two panels + fold line).
     */
    public static function posterPdf(array $business, ?array $program, string $joinUrl, string $format = 'a4'): string
    {
        $design = CardDesignService::design($business);
        $qr = CardDesignService::qrSettings($business);
        $color = self::rgbOps($design['bg']);
        $logoFile = !empty($business['logo_path'])
            ? dirname(__DIR__, 2) . '/storage/uploads/' . basename($business['logo_path']) : null;
        $jpeg = self::qrJpeg($joinUrl, 600, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null, $qr['module_style'] ?? 'classic');
        $reward = $program
            ? 'Collect ' . (int)$program['stamps_required'] . ' stamps, get: ' . $program['reward_description']
            : 'Join our loyalty program!';
        $welcome = $program && (int)($program['welcome_bonus'] ?? 0) > 0
            ? 'Plus ' . (int)$program['welcome_bonus'] . ' welcome stamp' . ((int)$program['welcome_bonus'] === 1 ? '' : 's') . ' when you join!'
            : 'No app download - your card lives in your phone browser.';

        $panel = function (float $top, float $height, bool $rotate) use ($business, $reward, $welcome, $joinUrl, $color, $jpeg, $design) {
            // $top = top edge y of the panel; content laid out downwards.
            $c = '';
            if ($rotate) {
                // Rotate 180 degrees around panel centre for the tent back.
                $cx = 595 / 2; $cy = $top - $height / 2;
                $c .= sprintf("q -1 0 0 -1 %.1f %.1f cm\n", 2 * $cx, 2 * $cy);
            }
            $c .= "$color rg 0 " . ($top - 92) . " 595 92 re f\n";
            $c .= "1 1 1 rg\n";
            $c .= self::centered($business['name'], $top - 58, 30);
            $c .= "0.1 0.1 0.15 rg\n";
            $c .= self::centered('Join our loyalty program!', $top - 132, 22);
            $c .= self::centered($reward, $top - 162, 15, 'F1');
            $qrSize = min(280, $height - 300);
            $qrY = $top - 190 - $qrSize;
            if ($jpeg !== null) {
                $x = (595 - $qrSize) / 2;
                $frame = self::rgbOps($design['stamp']);
                $c .= sprintf("%s RG 3 w %.1f %.1f %.1f %.1f re S\n", $frame, $x - 10, $qrY - 10, $qrSize + 20, $qrSize + 20);
                $c .= sprintf("q %.1f 0 0 %.1f %.1f %.1f cm /Im1 Do Q\n", $qrSize, $qrSize, $x, $qrY);
            } else {
                $c .= self::centered('Scan to join:', $qrY + $qrSize - 30, 16);
            }
            $c .= self::centered('Scan with your phone camera - Add to Apple / Google Wallet', $qrY - 34, 14);
            $c .= self::centered($welcome, $qrY - 58, 12, 'F1');
            $c .= self::centered($joinUrl, $qrY - 80, 11, 'F1');
            if ($rotate) $c .= "Q\n";
            return $c;
        };

        if ($format === 'tent') {
            $content = $panel(842, 421, true) . $panel(421, 421, false);
            // Dashed fold line across the middle.
            $content .= "0.6 0.6 0.6 RG 1 w [6 6] 0 d 24 421 m 571 421 l S [] 0 d\n";
            $content .= self::centered('- - fold here - -', 408, 9, 'F1');
        } else {
            $content = $panel(842, 842, false);
        }
        return self::build($content, [0, 0, 595, 842], $jpeg);
    }

    /** A5 counter stand graphic PDF with QR style + wallet badges text. */
    /** One-page QR PDF: shop name, styled code, scan instructions, link. */
    public static function qrPdf(array $business, string $joinUrl, array $qr, ?string $logoFile = null): string
    {
        $jpeg = self::qrJpeg($joinUrl, 900, $qr['color'], $qr['bg'],
            !empty($qr['center_logo']) ? $logoFile : null, $qr['module_style'] ?? 'classic');
        $c = self::centered($business['name'], 760, 28, 'F2');
        $c .= self::centered('Scan to join our loyalty program', 724, 16, 'F1');
        if ($jpeg !== null) {
            $size = 380; $x = (595 - $size) / 2; $y = 300;
            $c .= sprintf("q %.1f 0 0 %.1f %.1f %.1f cm /Im1 Do Q\n", $size, $size, $x, $y);
        }
        $c .= self::centered('Point your phone camera at the code - no app to download.', 262, 14, 'F1');
        $c .= self::centered($joinUrl, 232, 12, 'F1');
        return self::build($c, [0, 0, 595, 842], $jpeg);
    }

    public static function standPdf(array $business, ?array $program, string $joinUrl): string
    {
        $design = CardDesignService::design($business);
        $qr = CardDesignService::qrSettings($business);
        $logoFile = !empty($business['logo_path'])
            ? dirname(__DIR__, 2) . '/storage/uploads/' . basename($business['logo_path']) : null;
        $jpeg = self::qrJpeg($joinUrl, 600, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null, $qr['module_style'] ?? 'classic');
        $w = 420; $h = 595; // A5 portrait points
        $bg = self::rgbOps($design['bg']);
        $stamp = self::rgbOps($design['stamp']);
        $reward = $program
            ? 'Collect ' . (int)$program['stamps_required'] . ' stamps - ' . $program['reward_description']
            : 'Join our loyalty program!';
        $c = "$bg rg 0 " . ($h - 120) . " $w 120 re f\n";
        $c .= "1 1 1 rg\n";
        $c .= self::centered($business['name'], $h - 62, 26, 'F2', $w);
        $c .= self::centered('Collect stamps', $h - 96, 16, 'F1', $w);
        $c .= "0.1 0.1 0.15 rg\n";
        $c .= self::centered($reward, $h - 156, 14, 'F1', $w);
        $qrSize = 260;
        $qrY = $h - 190 - $qrSize;
        if ($jpeg !== null) {
            $x = ($w - $qrSize) / 2;
            $c .= sprintf("%s RG 3 w %.1f %.1f %.1f %.1f re S\n", $stamp, $x - 10, $qrY - 10, $qrSize + 20, $qrSize + 20);
            $c .= sprintf("q %.1f 0 0 %.1f %.1f %.1f cm /Im1 Do Q\n", $qrSize, $qrSize, $x, $qrY);
        }
        $c .= self::centered('Scan to join in 10 seconds', $qrY - 40, 16, 'F2', $w);
        $c .= self::centered('No app. No account.', $qrY - 64, 13, 'F1', $w);
        $c .= self::centered('Digital card on your phone - no app to download', $qrY - 96, 12, 'F2', $w);
        $c .= self::centered($joinUrl, 42, 11, 'F1', $w);
        return self::build($c, [0, 0, $w, $h], $jpeg);
    }

    /**
     * Counter poster for the public review page (Phase 2).
     *
     * Same hand-built PDF and branded QR as posterPdf(), different ask: how
     * the visit went, with Google and a private note both named on the
     * paper. Nothing here asks for five stars or promises anything in
     * return, because the poster is where that temptation usually shows up
     * first. The QR carries ?src=qr, so the owner can tell poster scans
     * from receipts and tags.
     */
    public static function reviewPosterPdf(array $business, ?array $location, string $reviewUrl): string
    {
        return self::buildPages([self::reviewPosterPage($business, $location, $reviewUrl)]);
    }

    private static function reviewPosterPage(array $business, ?array $location, string $reviewUrl): array
    {
        $design = CardDesignService::design($business);
        $qr = CardDesignService::qrSettings($business);
        $color = self::rgbOps($design['bg']);
        $logoFile = !empty($business['logo_path'])
            ? dirname(__DIR__, 2) . '/storage/uploads/' . basename($business['logo_path']) : null;
        $jpeg = self::qrJpeg($reviewUrl, 600, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null, $qr['module_style'] ?? 'classic');
        $logo = self::logoJpeg($business);
        $place = $business['name'] . ($location ? ' - ' . $location['name'] : '');

        $c = "$color rg 0 750 595 92 re f\n";
        if ($logo) {
            // White plate, because a transparent logo flattened to white
            // would otherwise show its corners against the brand band.
            $c .= "1 1 1 rg 22 761 70 70 re f\n";
            $c .= self::imageInBox('Im2', $logo, 26, 765, 62, 62);
        }
        $c .= "1 1 1 rg\n";
        $c .= self::centered('How did we do?', 784, 32);
        $c .= "0.1 0.1 0.15 rg\n";
        $c .= self::centered($place, 706, 20);
        $c .= self::centered('Scan to leave us a Google review,', 672, 15, 'F1');
        $c .= self::centered('or to tell the owner privately. Your choice, either way.', 650, 15, 'F1');
        $qrSize = 300;
        $qrY = 610 - $qrSize;
        if ($jpeg !== null) {
            $x = (595 - $qrSize) / 2;
            $frame = self::rgbOps($design['stamp']);
            $c .= sprintf("%s RG 3 w %.1f %.1f %.1f %.1f re S\n", $frame, $x - 10, $qrY - 10, $qrSize + 20, $qrSize + 20);
            $c .= sprintf("q %.1f 0 0 %.1f %.1f %.1f cm /Im1 Do Q\n", $qrSize, $qrSize, $x, $qrY);
        } else {
            $c .= self::centered('Open this address on your phone:', $qrY + $qrSize - 30, 16);
        }
        $c .= self::centered('Point your phone camera at the code', $qrY - 40, 16);
        $c .= self::centered('No app, no account, about half a minute.', $qrY - 66, 12, 'F1');
        $c .= self::centered($reviewUrl, $qrY - 90, 11, 'F1');
        if ($location && !empty($location['address'])) {
            $c .= self::centered($location['address']
                . (!empty($location['city']) ? ', ' . $location['city'] : ''), 64, 11, 'F1');
        }
        $images = [];
        if ($jpeg !== null) $images['Im1'] = $jpeg;
        if ($logo) $images['Im2'] = $logo['jpeg'];
        return ['content' => $c, 'box' => [0, 0, 595, 842], 'images' => $images];
    }

    /**
     * The counter card (20261220f): one card on an A4/Letter sheet, with a
     * dashed cut line, sized for a 5x7 acrylic holder once trimmed.
     *
     * Deliberately not a table tent. The loyalty tent folds in half and
     * works because both panels carry the same join QR; a review card
     * lives at the till facing one direction, and a folded sheet of office
     * paper looks tired within a week. Trim it, slide it into a holder or
     * tape it to the counter edge, and reprint it whenever it gets grubby.
     *
     * The shop's logo sits above its name when there is one. When there
     * isn't, the name simply gets bigger — a placeholder box reading
     * "your logo" on a real counter would be worse than no logo at all.
     */
    public static function reviewCounterCardPdf(array $business, ?array $location, string $reviewUrl): string
    {
        return self::buildPages([self::reviewCounterCardPage($business, $location, $reviewUrl)]);
    }

    private static function reviewCounterCardPage(array $business, ?array $location, string $reviewUrl): array
    {
        $design = CardDesignService::design($business);
        $qr = CardDesignService::qrSettings($business);
        $color = self::rgbOps($design['bg']);
        $frame = self::rgbOps($design['stamp']);
        $logoFile = !empty($business['logo_path'])
            ? dirname(__DIR__, 2) . '/storage/uploads/' . basename($business['logo_path']) : null;
        $jpeg = self::qrJpeg($reviewUrl, 600, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null, $qr['module_style'] ?? 'classic');
        $logo = self::logoJpeg($business);

        // Card: 360 x 504 points (5 x 7 inches), centred on the sheet.
        $x = 117.5; $y = 169.0; $w = 360.0; $h = 504.0; $top = $y + $h;
        $c = "0.45 0.45 0.45 rg\n";
        $c .= self::centered('Counter card - print at 100%, trim on the dashed line,', 790, 11, 'F1');
        $c .= self::centered('then use a 5x7 holder or tape it where people wait.', 774, 11, 'F1');
        $c .= "1 1 1 rg $x $y $w $h re f\n";
        $c .= sprintf("%s rg %.1f %.1f %.1f 78 re f\n", $color, $x, $top - 78, $w);

        $images = [];
        if ($logo) {
            $c .= sprintf("1 1 1 rg %.1f %.1f 64 64 re f\n", $x + 14, $top - 71);
            $c .= self::imageInBox('Im2', $logo, $x + 17, $top - 68, 58, 58);
            $images['Im2'] = $logo['jpeg'];
        }
        $c .= "1 1 1 rg\n";
        // Name sits right of the logo when there is one, centred when not.
        $name = (string)$business['name'];
        $nameSize = strlen(self::plain($name)) > 22 ? 18 : (strlen(self::plain($name)) > 15 ? 21 : 24);
        if ($logo) {
            $c .= sprintf("BT /F2 %d Tf %.1f %.1f Td (%s) Tj ET\n",
                $nameSize, $x + 92, $top - 48, self::escape($name));
        } else {
            $c .= self::centered($name, $top - 48, $nameSize + 3);
        }

        $c .= "0.1 0.1 0.15 rg\n";
        $cursor = $top - 116;
        $c .= self::centered('How did we do?', $cursor, 27);
        $cursor -= 30;
        if ($location && !empty($location['name'])) {
            $c .= self::centered((string)$location['name'], $cursor, 13, 'F1');
            $cursor -= 22;
        }
        $c .= self::centered('Scan to review us on Google,', $cursor, 14, 'F1');
        $c .= self::centered('or tell the owner privately.', $cursor - 19, 14, 'F1');
        $c .= self::centered('Your choice, either way.', $cursor - 38, 14, 'F1');

        $qrSize = 182.0;
        $qrY = $cursor - 58 - $qrSize;
        if ($jpeg !== null) {
            $qx = (595 - $qrSize) / 2;
            $c .= sprintf("%s RG 3 w %.1f %.1f %.1f %.1f re S\n", $frame, $qx - 9, $qrY - 9, $qrSize + 18, $qrSize + 18);
            $c .= sprintf("q %.1f 0 0 %.1f %.1f %.1f cm /Im1 Do Q\n", $qrSize, $qrSize, $qx, $qrY);
            $images['Im1'] = $jpeg;
        } else {
            $c .= self::centered('Open this address on your phone:', $qrY + $qrSize - 30, 14);
        }
        $c .= self::centered('Point your phone camera at the code', $qrY - 36, 14);
        $c .= self::centered('No app, no account, about half a minute.', $qrY - 57, 11, 'F1');
        foreach (self::wrapPdfText($reviewUrl, 58) as $i => $line) {
            $c .= self::centered($line, $y + 18 - $i * 11, 9, 'F1');
        }
        // Dashed trim line last, so nothing paints over it.
        $c .= sprintf("0.55 0.55 0.55 RG 1 w [7 5] 0 d %.1f %.1f %.1f %.1f re S [] 0 d\n", $x, $y, $w, $h);
        $c .= "0.45 0.45 0.45 rg\n";
        $c .= self::centered('Scan the trimmed card yourself before it goes on the counter.', 128, 11, 'F1');
        return ['content' => $c, 'box' => [0, 0, 595, 842], 'images' => $images];
    }

    /**
     * A text page for the kit: [style, text] blocks, wrapped and laid out
     * from the top. Blocks that wouldn't fit are dropped rather than
     * printed over the margin, so callers keep pages honestly sized.
     */
    private static function textPage(string $title, string $subtitle, array $blocks, string $color): array
    {
        $c = "$color rg 0 776 595 66 re f\n1 1 1 rg\n";
        $c .= sprintf("BT /F2 20 Tf 48 812 Td (%s) Tj ET\n", self::escape($title));
        $c .= sprintf("BT /F1 11 Tf 48 792 Td (%s) Tj ET\n", self::escape($subtitle));
        $c .= "0.1 0.1 0.15 rg\n";
        $y = 748.0;
        foreach ($blocks as [$style, $text]) {
            if ($style === 'gap') { $y -= 8; continue; }
            [$size, $font, $chars, $leading, $before] = match ($style) {
                'h' => [13, 'F2', 72, 17, 9],
                'label' => [10, 'F2', 84, 13, 6],
                'mono' => [9, 'F1', 104, 12, 1],
                'small' => [9, 'F1', 108, 12, 2],
                default => [10, 'F1', 96, 13, 1],
            };
            $y -= $before;
            foreach (self::wrapPdfText((string)$text, $chars) as $line) {
                if ($line === '') { $y -= 7; continue; }
                if ($y < 52) break 2;
                $c .= sprintf("BT /%s %d Tf 48 %.1f Td (%s) Tj ET\n", $font, $size, $y, self::escape($line));
                $y -= $leading;
            }
        }
        return ['content' => $c, 'box' => [0, 0, 595, 842], 'images' => []];
    }

    /**
     * The one-click starter kit (20261220f): five pages an owner can print
     * in one go and be done.
     *
     *   1  the 15-minute checklist, their links, and the honesty limits
     *   2  the counter card, logo and QR already on it
     *   3  the full-page poster
     *   4  what staff can say
     *   5  the rules behind the script, receipt copy and NFC notes
     *
     * $urls carries qr/nfc/receipt/link and receipt_text, built by the
     * controller from ReviewService so the paper and the dashboard can't
     * disagree about an address. $googleConnected decides one honest
     * warning on page 1: printing before the listing is connected gives a
     * card whose page has no Google button, and the owner should read that
     * on the paper too, not only in the dashboard.
     */
    public static function starterKitPdf(array $business, ?array $location, array $urls, bool $googleConnected): string
    {
        $design = CardDesignService::design($business);
        $color = self::rgbOps($design['bg']);
        $place = $business['name'] . ($location ? ' - ' . $location['name'] : '');
        $honesty = ReviewsStarterKitService::honestyLines();
        $script = ReviewsStarterKitService::staffScript();

        $blocks = [];
        if (!$googleConnected) {
            $blocks[] = ['label', 'BEFORE YOU PRINT: no Google listing is connected yet.'];
            $blocks[] = ['p', 'Your review page takes private notes today, but it has no Google button until you add your Google review link or Place ID in the starter kit. Do that first, then print. The QR address itself never changes, so nothing here goes to waste either way.'];
        }
        $blocks[] = ['h', 'Your 15-minute setup'];
        foreach (ReviewsStarterKitService::STEPS as $i => $step) {
            $blocks[] = ['label', ($i + 1) . '. ' . $step['label'] . '  (' . $step['minutes'] . ' min'
                . ($step['kind'] === 'manual' ? ', you tick this one' : '') . ')'];
            $blocks[] = ['p', $step['why']];
        }
        $blocks[] = ['h', 'Your links'];
        $blocks[] = ['p', 'Each address records where it was used, so your dashboard can tell a counter scan from a receipt.'];
        foreach (['qr' => 'Counter card and poster', 'nfc' => 'NFC tag',
                  'receipt' => 'Receipt footer', 'link' => 'Bio, email signature, anywhere else'] as $key => $label) {
            if (!empty($urls[$key])) {
                $blocks[] = ['label', $label];
                $blocks[] = ['mono', (string)$urls[$key]];
            }
        }
        $blocks[] = ['h', 'What this does and doesn\'t do'];
        foreach (['today', 'waiting', 'clicks', 'promise'] as $key) $blocks[] = ['p', $honesty[$key]];

        $sayBlocks = [['p', 'One honest line, offered to everyone the same way. Nobody has to memorise all of this - the first two cover almost every shift, and the unhappy-customer line is the one worth practising.']];
        foreach ($script['say'] as [$label, $line]) {
            $sayBlocks[] = ['label', $label];
            $sayBlocks[] = ['p', $line];
        }

        $ruleBlocks = [['h', 'The rules behind the script']];
        foreach ($script['rules'] as $rule) $ruleBlocks[] = ['p', '-  ' . $rule];
        $ruleBlocks[] = ['h', 'Lines to never use'];
        foreach ($script['never'] as $line) $ruleBlocks[] = ['p', '-  ' . $line];
        $ruleBlocks[] = ['p', 'Google can remove reviews and penalise a listing for screening or incentives, so this protects the shop as much as the customer.'];
        $ruleBlocks[] = ['h', 'Receipt copy, ready to paste'];
        $ruleBlocks[] = ['mono', (string)($urls['receipt_text'] ?? '')];
        $ruleBlocks[] = ['h', 'If you want tap-to-review as well'];
        $ruleBlocks[] = ['p', 'You don\'t need our hardware. A blank NTAG215 or NTAG216 tag costs a few dollars, and the NFC page in your dashboard walks you through writing this address to one with a free phone app. If you\'d rather we did it, review kits - cards, stands, stickers and plates programmed to this same page - are in your dashboard under Order a review kit. They\'re order requests for now, so the final total is confirmed before any payment. The address for a tag you write yourself:'];
        $ruleBlocks[] = ['mono', (string)($urls['nfc'] ?? '')];
        $ruleBlocks[] = ['p', 'Test the tag with your own phone before it goes on the counter, and keep the printed card beside it. Plenty of phones still scan more happily than they tap.'];
        $ruleBlocks[] = ['h', 'After setup'];
        $ruleBlocks[] = ['p', 'Check the dashboard once a week: asks and Google-link clicks by placement, private notes, and any alert waiting for you. Reprint the card when it gets grubby. The QR address stays the same, so your history keeps adding up.'];

        return self::buildPages([
            self::textPage('Your starter kit', $place . '  -  StampGrowth REVIEWS', $blocks, $color),
            self::reviewCounterCardPage($business, $location, (string)$urls['qr']),
            self::reviewPosterPage($business, $location, (string)$urls['qr']),
            self::textPage('What staff can say', $place . '  -  keep this by the till', $sayBlocks, $color),
            self::textPage('Rules, receipts and tags', $place, $ruleBlocks, $color),
        ]);
    }

    public static function download(string $filename, string $title, array $lines): void
    {
        self::downloadBytes($filename, self::simplePdf($title, $lines));
    }

    public static function downloadBytes(string $filename, string $pdf): void
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
}
